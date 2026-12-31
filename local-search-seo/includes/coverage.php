<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/public-comparison.php';

require_once __DIR__ . '/coverage-evidence.php';

/** Only enqueue WP objects. The browser can advance a cursor, never supply a fetch URL. */
function coverage_inventory( int $window = 0 ): array {
	global $wpdb;
	$queue = $notes = array();
	$window = min( 10000, max( 0, $window ) );
	$more = false;
	$types = audit_content_types();
	$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
	if ( ! $front || route_public_post( $front ) ) { $queue[] = array( 'home', $front ); }
	foreach ( $types as $type ) {
		$obj = get_post_type_object( $type );
		if ( $obj && $obj->has_archive && ! empty( wp_count_posts( $type )->publish ) && get_post_type_archive_link( $type ) ) {
			$queue[] = array( 'archive', $type );
		}
	}

	$taxonomies = array_filter( get_object_taxonomies( $types ), 'is_taxonomy_viewable' );
	if ( $taxonomies ) {
		$terms = get_terms( array(
			'taxonomy' => array_values( $taxonomies ), 'hide_empty' => true, 'hierarchical' => false,
			'orderby' => 'term_id', 'order' => 'ASC', 'number' => 1001, 'offset' => $window * 1000, 'fields' => 'ids',
		) );
		if ( is_wp_error( $terms ) ) {
			$notes[] = '分类清单读取失败，未覆盖分类与标签。';
		} else {
			if ( count( $terms ) > 1000 ) { $more = true; $notes[] = '分类与标签还有下一段。'; }
			foreach ( array_slice( $terms, 0, 1000 ) as $id ) { $queue[] = array( 'term', (int) $id ); }
		}
	}
	// Use the same exclusions as the saved-content audit, without loading post bodies.
	$types = audit_content_types() ?: array( '' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 每段仅读取当前可公开的内容编号，避免预载正文或误采刚设为受保护的页面。
	$ids = $wpdb->get_col( $wpdb->prepare(
		"SELECT ID FROM {$wpdb->posts} WHERE post_status='publish' AND post_password='' AND post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') AND ID<>%d ORDER BY ID LIMIT 2001 OFFSET %d',
		array_merge( $types, array( $front, $window * 2000 ) )
	) );
	if ( $wpdb->last_error ) { $notes[] = '内容清单读取失败，请稍后重新检查。'; }
	$ids = array_diff( array_map( 'intval', $ids ), array( $front ) );
	if ( count( $ids ) > 2000 ) { $more = true; $notes[] = '公开内容还有下一段。'; }
	foreach ( array_slice( $ids, 0, 2000 ) as $id ) { $queue[] = array( 'post', $id ); }
	return compact( 'queue', 'notes', 'window', 'more' );
}

/** Apply the same-site guard to every hop. Permit only plain public permalink arguments. */
function coverage_safe_url( string $url ): bool {
	if ( ! inspection_scope( $url ) || strlen( $url ) > 2048 ) { return false; }
	$path = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
	if ( preg_match( '~/(?:wp-content|wp-includes|feed|trackback)(?:/|$)|\.(?:xml|rss|pdf|json|zip|gz|jpg|svg|png|webp)/?$~i', $path ) ) { return false; }
	$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
	if ( '' === $query ) { return true; }
	if ( preg_match( '/^(?:p|page_id|cat|tag_id)=[1-9]\d*$/D', $query ) ) { return true; }
	if ( ! preg_match( '/^([a-zA-Z0-9_-]+)=([^&;]+)$/D', $query, $match ) ) { return false; }
	$name = $match[1];
	if ( 'post_type' === $name ) { return in_array( $match[2], audit_content_types(), true ); }
	if ( ! preg_match( '/^[\pL\pN_.-]+$/uD', rawurldecode( $match[2] ) ) ) { return false; }
	foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) {
		if ( $taxonomy->query_var === $name && is_taxonomy_viewable( $taxonomy ) ) { return true; }
	}
	return false;
}

/** Resolve again right before sampling, in case the content was unpublished or protected. */
function coverage_target( array $entry ): array {
	list( $kind, $id ) = $entry;
	if ( 'term' === $kind ) {
		$term = get_term( $id );
		if ( ! ( $term instanceof \WP_Term ) || ! is_taxonomy_viewable( $term->taxonomy ) || ! $term->count ) { return array(); }
		$url = get_term_link( $term );
		if ( ! is_string( $url ) ) { return array(); }
		$labels = array( 'category' => '分类归档', 'post_tag' => '标签归档' );
		$label = $labels[$term->taxonomy] ?? ( '分类目录 · ' . $term->taxonomy );
		$context = inspection_context( 'taxonomy', $label, $id, null, 'term:' . $term->taxonomy . ':' . $id )
			+ array( 'taxonomy' => $term->taxonomy );
	} elseif ( 'archive' === $kind ) {
		if ( ! in_array( $id, audit_content_types(), true ) ) { return array(); }
		$url = get_post_type_archive_link( $id );
		$context = inspection_context( 'post_type_archive', ( inferred_product_type( $id ) ? '商品目录' : '类型目录' ) . ' · ' . $id, null, null, 'archive:' . $id );
	} else {
		if ( $id && ( ! route_public_post( $id ) || is_layout_type( get_post_type( $id ) ) ) ) { return array(); }
		if ( 'home' === $kind && $id !== ( 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0 ) ) { return array(); }
		$url = $id ? get_permalink( $id ) : home_url( '/' );
		$context = inspection_content_context( $id );
		if ( $id && inferred_product_type( get_post_type( $id ) ) ) { $context['label'] = '商品页'; }
	}
	return $url ? array( $url, $context ) : array();
}

function coverage_responsibility( array $context, string $field ): string {
	if ( isset( $context['content_id'] ) ) {
		$owner = output_owner( $field, $context['content_id'] );
		return array( 'local' => '本站插件', 'external' => '其他组件', 'unknown' => '未确认' )[$owner] ?? $owner;
	}
	if ( ! empty( $context['taxonomy'] ) && optional_module( 'taxonomies' ) ) {
		return term_owns_output( $field, $context['taxonomy'] ) ? '本站可管理' : '其他组件';
	}
	return '未确认';
}

/** Optional observations are separate from tag errors and retain the sample's freshness. */
function coverage_review( \DOMXPath $document, array $fields, array $context, array $checks = array() ): array {
	$review = array();
	$headings = array_column( $checks, null, 'rule' );
	$heading = $headings['public_h1'] ?? public_heading_check( $document );
	if ( '待核对' === $heading['status'] ) {
		$review['heading'] = $heading['detail'];
	} elseif ( ! empty( $context['taxonomy'] ) && '' !== $heading['single'] ) {
		$review['term_heading'] = $heading['single'];
		$review['taxonomy'] = $context['taxonomy'];
	}
	if ( ! empty( $context['taxonomy'] ) ) { $review['taxonomy'] = $context['taxonomy']; }
	if ( isset( $headings['archive_headings'] ) ) {
		$review['archive_gap'] = true;
		$review['archive_pattern'] = $headings['archive_headings']['pattern'] ?? '';
		$review['heading_label'] = '归档模板标题层级';
		$review['heading'] = ( $review['heading'] ?? '' ) . $headings['archive_headings']['detail'];
	}
	if ( isset( $headings['public_headings'] ) ) {
		// Keep the established heading key so priority and the coverage filter agree.
		$review['heading_label'] = isset( $review['heading'] ) ? '主标题和层级待核对' : '标题层级待核对';
		$review['heading'] = ( isset( $review['heading'] ) ? $review['heading'] . ' ' : '' ) . $headings['public_headings']['detail'];
	}
	if ( isset( $context['content_id'] ) ) {
		$missing = share_missing_fields( $fields );
		if ( $missing ) { $review['sharing'] = implode( '、', $missing ); }
		$help = public_schema_help( $fields, $context, (array) get_option( 'llq_output_settings' ) );
		$labels = coverage_fact_labels();
		$notes = array_intersect_key( $labels, $help );
		if ( $notes ) {
			$review['facts'] = implode( '、', $notes );
			$review['fields'] = array_keys( $notes );
		}
		if ( empty( $fields['schema'] ) && in_array( $context['kind'], array( 'page', 'post', 'static_home', 'home' ), true ) ) {
			$review['facts'] = '未见 JSON-LD，先核对开关、输出方及规范网址';
		}
	}
	return $review;
}

function coverage_sample( array $entry, float $deadline ): array {
	$target = coverage_target( $entry );
	$row = array( 'time' => time(), 'url' => '', 'final' => '', 'fresh' => false, 'label' => '未采样', 'note' => '' );
	if ( ! $target ) {
		$row['note'] = '对象已变化、不可公开或地址不可用，已跳过。';
		return $row;
	}
	list( $url, $context ) = $target;
	$row['label'] = $context['label'];
	if ( ! coverage_safe_url( $url ) ) {
		$row['note'] = '地址超出本站安全采样范围，已跳过。';
		return $row;
	}
	$row['url'] = $url;
	$row['map_context'] = array_intersect_key( $context, array_flip( array( 'object_id', 'content_id', 'taxonomy' ) ) );
	if ( ! empty( $context['content_id'] ) ) { $row['map_context']['type'] = get_post_type( $context['content_id'] ); }
	$fetch = inspection_sample( $url, $deadline, true );
	$row['note'] = $fetch['note'];
	$row['chain'] = $fetch['chain'];
	$row['code'] = $fetch['http_status'] ?? 0;
	$row['first_code'] = $fetch['hops'][0]['status'] ?? $row['code'];
	if ( ! isset( $fetch['body'] ) ) { return $row; }
	$final = end( $fetch['chain'] );
	$row['final'] = $final;
	if ( $url !== $final ) {
		$context = inspection_context_for_url( $final );
		$row['label'] = $context['label'];
	}
	$row['object'] = $context['key'];
	$document = null;
	list( $fields, $errors ) = inspection_parse( $fetch['body'], $fetch['headers'], $final, $document );
	if ( array_intersect( $errors, array( '服务器缺少 PHP DOM 扩展。', 'HTML 解析失败。' ) ) ) {
		$row['note'] = '无法解析 HTML，请核对响应或 PHP DOM 扩展。';
		return $row;
	}
	$row['fresh'] = '已验证' === $fetch['status'];
	$row['repeat'] = public_repeat_sample( $url, $fetch, $fields, 'default', $errors );
	$row['images'] = public_image_report( $document, $final );
	$row['images']['eligibility'] = image_coverage_context( $context );
	// Use server-rendered anchors, including catalog grids and recommendations.
	// Keep only the transient sample here, not a second copy in coverage blocks.
	$row['public_links'] = public_link_sample( $document, $final, $context, $row['fresh'], $fields, $fetch['cache_state'] ?? '' );
	$row['public_checks'] = public_content_report( $document, $fields, $final, $context, $row['images'] )['checks'];
	$row['cache_state'] = $fetch['cache_state'] ?? 'unknown';
	coverage_quality_record( $row, $row['public_checks'] );
	foreach ( $row['public_checks'] as $check ) {
		if ( 'quality_term' === ( $check['rule'] ?? '' ) ) { $row['empty_term'] = mb_substr( $check['detail'], 0, 220 ); }
		if ( 'public_brief' === ( $check['rule'] ?? '' ) ) { $row['description_advice'] = $check['detail']; }
	}
	$row['anchors'] = site_link_sample( $document, $final, $context );
	$row['review'] = coverage_review( $document, $fields, $context, $row['public_checks'] );
	$row['crawl'] = crawl_observations( $document, $fields, $final, $row['chain'] );
	$row['home'] = same_url( $url, home_url( '/' ) );
	$row['alternate'] = false;
	foreach ( $fields['canonical'] as $canonical ) {
		if ( inspection_canonical_key( $canonical['value'], $final ) !== inspection_canonical_key( $final, '' ) ) {
			$row['alternate'] = true;
		}
	}
	$scope_note = inspection_scoped_note( $fields );
	if ( $scope_note ) { $errors[] = $scope_note; }
	if ( ( $context['paged'] ?? 1 ) > 1 ) { $row['map_context']['paged'] = true; }
	if ( ! empty( $context['content_id'] ) && meta_value( (int) $context['content_id'], 'schema_group_id' ) ) {
		$row['map_context']['variant'] = true;
	}
	$row['critical'] = public_critical_errors( $errors );
	$row['errors'] = array_slice( array_unique( array_merge(
		array_filter( $errors, static function ( $error ) { return public_critical_errors( array( $error ) ); } ), $errors
	) ), 0, 6 );
	$row['noindex'] = inspection_robot_limits( array_merge( $fields['robots'], $fields['X-Robots-Tag'] ) )[0];
	if ( ! empty( $fields['schema'][0]['product_evidence'] ) && ! preg_grep( '/JSON-LD|图谱/u', $errors ) ) {
		$row['product'] = coverage_product_sample( $row, $fields );
	}
	foreach ( array( 'title', 'description' ) as $field ) {
		$values = $fields[$field];
		$value = $values[0]['value'] ?? '';
		$key = seo_title_key( $value );
		$cut = false !== strpos( $value, '（展示已截断' );
		$row[$field] = array(
			'count' => count( $values ), 'value' => mb_strlen( $value ) > 2048 ? mb_substr( $value, 0, 2048 ) . '…（查看单页复检）' : $value,
			'key' => 1 === count( $values ) && '' !== $key && ! $cut ? hash( 'sha256', $key ) : '',
			'owner' => coverage_responsibility( $context, $field ), 'source' => $values[0]['owner'] ?? '来源未确认',
		);
		if ( ! $values || '' === $key || $cut ) {
			$row['errors'][] = ( 'title' === $field ? '标题' : '描述' ) . ( $cut ? '采样不完整' : '缺失或为空' );
		}
	}
	return $row;
}

/** The per-user manifest holds identifiers only. Save bounded result pages, never raw HTML. */
function coverage_cache_key(): string {
	return 'llq_inspection_coverage_' . get_current_user_id();
}

/** Keep only an expiry time beyond the report window, never its URLs or totals. */
function coverage_empty_label( string $initial = '暂无有效报告' ): string {
	$until = get_transient( coverage_cache_key() . '_until' );
	if ( ! is_numeric( $until ) || $until <= 0 ) { return $initial; }
	return $until <= time() ? '上次报告已过期（有效期 1 小时），请重新检查' : '上次报告已不可用，请重新检查';
}

function coverage_state(): array {
	$state = get_transient( coverage_cache_key() );
	return is_array( $state ) && isset( $state['run'], $state['queue'], $state['cursor'], $state['expires'] )
		&& $state['expires'] > time() ? $state : array();
}

// Older title-only reports used larger blocks. Keep their cursors readable across upgrades.
function coverage_block_size( array $state ): int {
	return empty( $state['links_version'] ) ? 32 : 8;
}

function coverage_part( array $state, int $offset ): string {
	return coverage_cache_key() . '_' . $state['run'] . '_' . intdiv( $offset, coverage_block_size( $state ) );
}

/** Prime at most 16 stored parts. Core still handles expiry, filters and missing rows in get_transient(). */
function coverage_prime_parts( array $state, int $offset ): void {
	$size = coverage_block_size( $state );
	$span = 16 * $size;
	if ( $offset % $span || $offset + $size >= $state['cursor'] ) { return; }
	if ( ! function_exists( 'wp_prime_option_caches' ) || ! function_exists( 'wp_using_ext_object_cache' )
		|| ! function_exists( 'wp_installing' ) || wp_using_ext_object_cache() || wp_installing() ) { return; }

	// Match the DB-backed branch of get_transient(). Do not collect or unserialize the entire report here.
	$options = array();
	$end = min( $state['cursor'], $offset + $span );
	for ( $i = $offset; $i < $end; $i += $size ) {
		$key = coverage_part( $state, $i );
		$options[] = '_transient_' . $key;
		$options[] = '_transient_timeout_' . $key;
	}
	wp_prime_option_caches( $options );
}

function coverage_step( string $command, string $run, int $cursor ) {
	$state = coverage_state();
	if ( $run !== ( $state['run'] ?? '' ) || $cursor !== ( $state['cursor'] ?? 0 ) ) {
		return new \WP_Error( 'changed', '报告已过期或另一窗口已推进检查。请刷新页面。' );
	}
	if ( 'start' === $command || 'advance' === $command ) {
		if ( 'advance' === $command && ( empty( $state['more'] ) || count( $state['queue'] ) !== $cursor ) ) {
			return new \WP_Error( 'changed', '当前没有可继续的下一段，请重新打开报告。' );
		}
		$window = 'advance' === $command ? 1 + (int) $state['window'] : 0;
		$state = coverage_inventory( $window ) + array( 'comparison_version' => 1, 'links_version' => 1, 'run' => wp_generate_uuid4(), 'cursor' => 0, 'expires' => time() + HOUR_IN_SECONDS );
	} elseif ( 'next' === $command && isset( $state['queue'][$cursor] ) ) {
		$key = coverage_part( $state, $cursor );
		$rows = get_transient( $key );
		if ( $cursor % coverage_block_size( $state ) && ( ! is_array( $rows ) || ! isset( $rows[$cursor - 1] ) ) ) {
			return new \WP_Error( 'missing', '本轮部分记录已过期，请重新开始。' );
		}
		if ( ! $rows ) { $rows = array(); }
		$deadline = microtime( true ) + 9;
		$observations = $links = array();
		do {
			$entry = $state['queue'][$cursor];
			$row = coverage_sample( $entry, $deadline );
			if ( ! empty( $row['public_links'] ) ) {
				// Do not evict useful directory evidence for a stream of navigation-only detail pages.
				$keep = in_array( $entry[0], array( 'home', 'archive', 'term' ), true );
				foreach ( $row['public_links']['links'] as $regions ) {
					if ( isset( $regions['列表'] ) || isset( $regions['相关推荐'] ) || isset( $regions['正文'] ) ) { $keep = true; break; }
				}
				if ( $keep ) { $links[$row['url']] = $row['public_links']; }
			}
			if ( in_array( $entry[0], array( 'post', 'home' ), true ) && $row['url'] ) {
				$observations[] = array(
					'id' => (int) $entry[1], 'time' => $row['time'], 'requested_url' => $row['url'],
					'chain' => $row['chain'] ?? array(), 'observed_html' => isset( $row['title'] ),
					'status' => $row['fresh'] ? '已验证' : '未验证', 'errors' => $row['errors'] ?? array(),
					'content_checks' => $row['public_checks'] ?? array(), 'cache_state' => $row['cache_state'] ?? 'unknown',
				);
			}
			unset( $row['public_links'], $row['public_checks'] );
			if ( empty( $state['links_version'] ) ) {
				unset( $row['anchors'] );
			} elseif ( isset( $row['anchors'] ) ) {
				$bytes = ( $state['link_bytes'] ?? 0 ) + strlen( (string) $row['anchors']['data'] );
				if ( $bytes > 8388608 ) {
					$row['anchors'] = array( 'data' => '[]', 'limited' => true );
				} else {
					$state['link_bytes'] = $bytes;
				}
			}
			$rows[$cursor] = $row;
			++$cursor;
		} while ( $cursor % coverage_block_size( $state ) && $cursor - $state['cursor'] < 2 && isset( $state['queue'][$cursor] ) && microtime( true ) + 4 < $deadline );
		$current = coverage_state();
		if ( $run !== ( $current['run'] ?? '' ) || $current['cursor'] !== $state['cursor'] ) {
			return new \WP_Error( 'changed', '检查记录已变化。请刷新页面。' );
		}
		if ( ! set_transient( $key, $rows, max( 1, $state['expires'] - time() ) ) && get_transient( $key ) !== $rows ) {
			return new \WP_Error( 'storage', '未能保存采样，本批可重试。' );
		}
		foreach ( $links as $url => $sample ) { remember_link_sample( $url, $sample ); }
		if ( $observations ) { audit_record_public( $observations ); }
		$state['cursor'] = $cursor;
	} else {
		return new \WP_Error( 'invalid', '无效操作或检查已经结束。' );
	}
	if ( $state['cursor'] === count( $state['queue'] ) ) { $state['finished_at'] = time(); }
	if ( ! set_transient( coverage_cache_key(), $state, max( 1, $state['expires'] - time() ) ) ) {
		return new \WP_Error( 'storage', '无法保存进度，请重新打开检查。' );
	}
	if ( 'start' === $command || 'advance' === $command ) {
		set_transient( coverage_cache_key() . '_until', $state['expires'], 7 * DAY_IN_SECONDS );
	}
	return array( 'run' => $state['run'], 'cursor' => $state['cursor'], 'total' => count( $state['queue'] ) );
}

function coverage_submit(): void {
	if ( 'POST' !== request_http_method() || ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( '需要站点管理员权限。', 403 );
	}
	check_admin_referer( 'llq_coverage', '_llq_coverage_nonce' );
	$command = '1' === audit_screen_value( $_POST, 'restart' ) ? 'start' : audit_screen_value( $_POST, 'command' );
	if ( '1' === audit_screen_value( $_POST, 'advance' ) ) { $command = 'advance'; }
	$run = audit_screen_value( $_POST, 'run' );
	$cursor = audit_screen_value( $_POST, 'cursor' );
	if ( ! ctype_digit( $cursor ) ) { wp_send_json_error( '检查进度无效。', 400 ); }
	$result = coverage_step( $command, $run, (int) $cursor );
	if ( wp_doing_ajax() ) {
		if ( is_wp_error( $result ) ) { wp_send_json_error( $result->get_error_message(), 409 ); }
		wp_send_json_success( $result );
	}
	if ( is_wp_error( $result ) ) { wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 409, 'back_link' => true ) ); }
	wp_safe_redirect( '1' === audit_screen_value( $_POST, 'links' ) ? site_links_url() : coverage_url(), 303 );
	exit;
}
