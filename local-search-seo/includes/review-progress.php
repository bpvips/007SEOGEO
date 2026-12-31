<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Compare stable rule identities. Missing evidence must never turn into a fix. */
function review_changes( array $before, array $now ): array {
	$groups = array( '已解决' => array(), '仍存在' => array(), '新增' => array(), '待验证' => array() );
	$open = array( '待处理', '待核对' );
	foreach ( $before as $key => $old ) {
		if ( ! in_array( $old[0], $open, true ) ) { continue; }
		$state = $now[$key][0] ?? '';
		$group = in_array( $state, $open, true ) ? '仍存在' : ( in_array( $state, array( '通过', '一致' ), true ) ? '已解决' : '待验证' );
		$groups[$group][] = $old[1];
	}
	foreach ( $now as $key => $row ) {
		if ( ! in_array( $row[0], $open, true ) || in_array( $before[$key][0] ?? '', $open, true ) ) { continue; }
		$groups[ isset( $before[$key] ) && in_array( $before[$key][0], array( '通过', '一致' ), true ) ? '新增' : '待验证' ][] = $row[1];
	}
	return $groups;
}

/** Only compare local inputs. No HTTP calls or parsing the page on admin reads. */
function review_input_signature( array $item ): string {
	// Samples parsed under older robots and evidence rules need a fresh check before reuse.
	$data = array( '2.0.0-seo-r2', output_seo_providers(), site_profile(), home_options() );
	foreach ( array( 'blogname', 'blogdescription', 'blog_public', 'show_on_front', 'page_on_front', 'page_for_posts',
		'permalink_structure', 'stylesheet', 'llq_schema_policies', 'llq_output_settings', 'llq_foreign_home', 'llq_geo_brand', 'llq_seo_templates', 'llq_listing_rules', 'llq_archive_listing_rules', 'llq_home_cards', 'llq_social', 'llq_social_home', 'site_icon', 'llq_index_policy' ) as $key ) {
		$data[$key] = get_option( $key );
	}
	// Only the current type's active patterns affect this public observation.
	$ctx = $item['context'] ?? array();
	if ( is_array( $data['llq_seo_templates'] ) ) {
		$key = ! empty( $ctx['taxonomy'] ) ? 'term:' . $ctx['taxonomy'] : ( ! empty( $item['id'] ) ? 'post:' . get_post_type( $item['id'] ) : '' );
		$pattern = $data['llq_seo_templates'][$key] ?? array();
		$active = $pattern && is_array( $pattern ) ? array_filter( array_diff_key( $pattern, seo_template_delegated( $key ) ) ) : array();
		$data['llq_seo_templates'] = $active ? array( $key => $active ) : false;
	}
	if ( in_array( $ctx['kind'] ?? '', array( 'category', 'tag', 'taxonomy' ), true ) && ! empty( $ctx['object_id'] ) ) {
		$term = get_term( $ctx['object_id'] );
		$data['term'] = array( $term->name ?? '', $term->slug ?? '', $term->description ?? '', get_term_meta( $ctx['object_id'], '_llq_term_search', true ) );
	}
	$id = $item['id'];
	if ( $id && inspection_report_has_content( $item ) ) {
		$post = get_post( $id );
		if ( 'product' === entity_kind( $id ) ) {
			$data['product'] = product_record( $post );
			if ( meta_value( $id, 'schema_group_id' ) ) { $data['variant_group'] = product_group_data( $id ); }
		}
		if ( $post ) {
			$builder = get_post_meta( $id, '_elementor_data', true );
			$data['builder'] = array( get_post_meta( $id, '_elementor_edit_mode', true ), is_string( $builder ) ? hash( 'sha256', $builder ) : '' );
			$data['post'] = array( $post->post_title, $post->post_content, $post->post_excerpt, $post->post_author, $post->post_status,
				$post->post_password, $post->post_modified_gmt, get_permalink( $id ) );
		}
		foreach ( array( 'title', 'description', 'canonical', 'noindex', 'schema_kind', 'schema_model', 'entity_key', 'facts', 'social', 'cards', 'directives' ) as $key ) {
			$data[$key] = get_post_meta( $id, meta_key( $key ), true );
		}
		if ( $post ) {
			foreach ( get_post_meta( $id ) as $key => $value ) {
				if ( preg_match( '/^(?:_local_search_seo_schema_|_llq_|_thumbnail_id$|_yoast_wpseo_(?:title|metadesc|canonical|meta-robots)|rank_math_(?:title|description|canonical_url|robots)$)/', $key ) ) {
					$data[$key] = $value;
				}
			}
		}
	}
	return output_settings_signature( $data );
}

/** Keep the original request (including a literal 0 for home) separate from the final URL. */
function review_request( array $items ): array {
	$ids = array();
	foreach ( $items as $item ) {
		$raw = $item['requested_ids'] ?? '';
		if ( ! is_string( $raw ) || ! preg_match( '/^(?:0|[1-9][0-9]*)$/D', $raw ) ) { return array(); }
		$ids[] = $raw;
	}
	return $ids && count( $ids ) <= 3 ? array( 'ids' => implode( ',', $ids ) ) : array();
}

function review_observations( array $item ): array {
	$states = array();
	foreach ( inspection_comparison( $item ) as $field => $row ) {
		$states['seo:' . $field] = array( $row['state'], $row['label'] );
	}
	foreach ( $item['content_checks'] ?? array() as $row ) {
		if ( isset( $row['target'] ) ) {
			$states['link:' . hash( 'sha256', $row['target'] )] = array( $row['status'], '链接 · ' . wp_html_excerpt( $row['label'], 60, '…' ) . ' · ' . wp_html_excerpt( (string) wp_parse_url( $row['target'], PHP_URL_PATH ), 120, '…' ) );
		} elseif ( 'public_h1' === ( $row['rule'] ?? '' ) ) {
			$states['public_h1'] = array( '提示' === $row['status'] ? '通过' : $row['status'], '公开页 H1' );
		} elseif ( 'public_headings' === ( $row['rule'] ?? '' ) ) {
			$states['public_headings'] = array( $row['status'], '公开正文标题层级' );
		} elseif ( '公开图片' === $row['label'] ) {
			$states['alt'] = array( '提示' === $row['status'] ? '通过' : $row['status'], '图片 Alt 属性' );
		}
	}
	foreach ( $item['geo_findings'] ?? array() as $row ) {
		if ( ! isset( $row['rule'] ) ) { continue; }
		$key = 'geo:' . $row['rule'];
		if ( isset( $states[$key] ) && '通过' !== $states[$key][0] ) { continue; }
		$states[$key] = array( $row['status'], 'GEO · ' . wp_html_excerpt( $row['label'], 80, '…' ) );
	}
	return $states + ( $item['model_check'] ?? array() ) + ( $item['pair_checks'] ?? array() );
}

function review_public_key( array $item ): string {
	$chain = inspection_report_strings( $item['chain'] ?? null );
	$group = explode( ',', is_string( $item['group_ids'] ?? null ) ? $item['group_ids'] : '' );
	sort( $group );
	return output_settings_signature( array( $group, $item['id'], $item['requested_url'] ?? '', end( $chain ), $item['context']['key'] ?? '' ) );
}

function review_public_history(): array {
	$history = get_transient( 'llq_inspection_progress_' . get_current_user_id() );
	return is_array( $history ) ? array_filter( $history, static function ( $entry ) {
		return is_array( $entry ) && isset( $entry['time'], $entry['states'] ) && is_array( $entry['states'] ) && $entry['time'] > time() - 720 * HOUR_IN_SECONDS;
	} ) : array();
}

/** One bounded per-user report cache, without raw HTML or stored answers. */
function review_public_update( array $items ): void {
	$history = review_public_history();
	$changed = false;
	foreach ( $items as $item ) {
		if ( '已验证' !== ( $item['status'] ?? '' ) || empty( $item['requested_url'] ) ) { continue; }
		$key = review_public_key( $item );
		$last = $history[$key] ?? array();
		$now = review_observations( $item );
		$old = $last['states'] ?? array();
		$changes = $old ? review_changes( $old, $now ) : array();
		// A failed or skipped link sample keeps the last open observation for the next retry.
		foreach ( $old as $rule => $entry ) {
			if ( in_array( $entry[0], array( '待处理', '待核对' ), true ) && ! in_array( $now[$rule][0] ?? '', array( '通过', '一致', '待核对', '待处理' ), true ) ) {
				$now[$rule] = $entry;
			}
		}
		unset( $history[$key] );
		$history[$key] = array(
			'time' => $item['time'], 'previous' => $last['time'] ?? 0, 'states' => array_slice( $now, 0, 300, true ),
			'changes' => $changes, 'group' => $item['group_ids'] ?? '', 'links' => ! empty( $item['check_links'] ),
			'id' => $item['id'], 'manual' => empty( $item['group_ids'] ) && empty( wp_parse_url( $item['requested_url'], PHP_URL_QUERY ) ) ? $item['requested_url'] : '', 'stamp' => $item['sample_stamp'] ?? '',
		);
		$changed = true;
	}
	if ( $changed ) { set_transient( 'llq_inspection_progress_' . get_current_user_id(), array_slice( $history, -24, null, true ), 720 * HOUR_IN_SECONDS ); }
}

function render_review_changes( array $changes, int $previous, string $title ): void {
	if ( ! $previous ) { return; }
	$counts = array();
	foreach ( $changes as $status => $labels ) { if ( $labels ) { $counts[] = $status . ' ' . count( $labels ) . ' 项'; } }
	echo '<details class="llq-review-changes"><summary>' . esc_html( $title . ' · ' . ( $counts ? implode( '，', $counts ) : '可对照的待办没有变化' ) ) . '</summary>';
	echo '<p class="description">' . esc_html( '对照记录来自 ' . wp_date( 'Y-m-d H:i:s T', $previous ) ) . '</p>';
	foreach ( $changes as $status => $labels ) {
		if ( ! $labels ) { continue; }
		echo '<div>' . wp_kses_post( workspace_status( $status ) ) . '<span>' . esc_html( implode( '、', $labels ) ) . '</span></div>';
	}
	if ( ! empty( $changes['待验证'] ) ) { echo '<p>两次证据不全，无法确认变化。请按原范围复检，涉及链接时勾选抽查。</p>'; }
	echo '</details>';
}

function render_public_progress( array $item, array $history ): void {
	if ( empty( $item['sample_stamp'] ) || ! empty( $item['needs_recheck'] ) || '已验证' !== $item['status'] ) { return; }
	$record = $history[ review_public_key( $item ) ] ?? array();
	if ( empty( $record['stamp'] ) || $record['stamp'] !== ( $item['sample_stamp'] ?? '' ) ) { return; }
	if ( ! $record['previous'] ) {
		echo '<p class="description">已记录首次样本。修改保存后按原范围复检，即可查看变化。</p>';
		return;
	}
	render_review_changes( $record['changes'], $record['previous'], '公开复检变化' );
}

/** Compare only pages present in both complete local reports, never count disappearing URLs as fixed. */
require_once __DIR__ . '/tasks.php';

function audit_review_snapshot( array $report, array $state ): array {
	if ( ! $state['snapshot'] || $state['run'] || $state['stale'] || $state['pending'] || count( $report ) > TASK_REPORT_LIMIT ) { return array(); }
	$key = 'llq_inspection_local_' . get_current_user_id();
	$last = task_report_read( $key );
	$current = array();
	foreach ( $report as $id => $row ) {
		$current[$id] = in_array( 'conflict', $row['issues'], true ) ? 'conflict' : implode( ',', audit_task_codes( $row['issues'] ) );
	}
	$stamp = output_settings_signature( array( $state['snapshot'], $state['updated'], $current ) );
	if ( ! empty( $last['series'] ) && ( $last['stamp'] ?? '' ) === $stamp ) { return $last; }
	$before = (array) ( $last['current'] ?? array() );
	$counts = array( '已解决' => 0, '仍存在' => 0, '新增' => 0, '范围变化' => 0 );
	foreach ( $current as $id => $codes ) {
		if ( ! isset( $before[$id] ) ) { continue; }
		$delta = audit_review_delta( $before[$id], $codes );
		foreach ( $delta as $group => $labels ) { $counts[$group] += count( $labels ); }
	}
	$summary = array( 'current' => $current, 'before' => $before, 'counts' => $counts, 'stamp' => $stamp, 'time' => time(), 'previous' => $last['time'] ?? 0 );
	$summary['revision'] = task_revision( $state );
	$summary['series'] = task_series( is_array( $last ) && isset( $last['current'] ) ? $last : array(), $current, $counts, $summary['time'] );
	return task_report_store( $key, $summary ) ? $summary : array();
}

function audit_review_delta( string $before, string $now ): array {
	static $labels;
	if ( ! isset( $labels ) ) { $labels = audit_rule_labels(); }
	$a = array_intersect_key( $labels, array_flip( explode( ',', $before ) ) );
	$b = array_intersect_key( $labels, array_flip( explode( ',', $now ) ) );
	$removed = array_diff_key( $a, $b );
	if ( isset( $a['conflict'] ) && ! isset( $b['conflict'] ) ) { return array( '已解决' => $removed, '范围变化' => $b ); }
	if ( isset( $b['conflict'] ) ) { return array( '范围变化' => $removed, '仍存在' => array_intersect_key( $a, $b ), '新增' => array_diff_key( $b, $a ) ); }
	return array( '已解决' => $removed, '仍存在' => array_intersect_key( $a, $b ), '新增' => array_diff_key( $b, $a ) );
}

function render_audit_changes( array $summary, int $size ): void {
	if ( ! $summary ) {
		if ( $size > TASK_REPORT_LIMIT ) { echo '<p class="description">超过三万页，仅展示当前结果，不缓存全站前后对照。</p>'; }
		return;
	}
	if ( ! $summary['previous'] ) { return; }
	$parts = array();
	foreach ( $summary['counts'] as $label => $count ) {
		if ( $count || '范围变化' !== $label ) { $parts[] = $label . ' ' . number_format_i18n( $count ) . ' 项'; }
	}
	echo '<details class="llq-review-changes"><summary>待办变化</summary><p><strong>' . esc_html( implode( '，', $parts ) ) . '</strong></p>';
	echo '<p class="description">' . esc_html( '对照 ' . wp_date( 'Y-m-d H:i:s T', $summary['previous'] ) . ' 的记录。按规则比较两次都检查的页面。超出范围不算解决，公开结果另行复检。' ) . '</p>';
	$shown = 0;
	foreach ( $summary['current'] as $id => $value ) {
		if ( ! isset( $summary['before'][$id] ) || $summary['before'][$id] === $value ) { continue; }
		if ( ++$shown > 12 ) { echo '<p>仅展示前 12 个变动页面。其余页面可点开检查详情核对。</p>'; break; }
		$labels = array();
		foreach ( audit_review_delta( $summary['before'][$id], $value ) as $group => $issues ) {
			if ( $issues && '仍存在' !== $group ) { $labels[] = $group . ' · ' . implode( '、', $issues ); }
		}
		echo '<div><a href="' . esc_url( audit_screen_url( array( 'audit_item' => $id ) ) ) . '">' . esc_html( $id ? '#' . $id . ' ' . get_the_title( $id ) : '网站首页' ) . '</a><span>' . esc_html( implode( '，', $labels ) ) . '</span></div>';
	}
	echo '</details>';
}

function render_review_history( array $history ): void {
	if ( ! $history ) { return; }
	echo '<h3>最近核对过的页面</h3><p class="description">仅自己可见。最多保留 24 份页面摘要，最长 30 天。清缓存可能提前移除。带查询参数的手工网址请重新输入。</p>';
	foreach ( array_reverse( $history ) as $record ) {
		$group = $record['group'] ?? '';
		$url = $record['manual'] ?? '';
		if ( '' === $group && ! $url ) { continue; }
		$description = '' !== $group ? '编号 ' . $group : $url;
		$label = $record['id'] ? '#' . $record['id'] : '页面';
		$links = ! empty( $record['links'] );
		echo '<div class="llq-review-history"><div><strong>' . esc_html( $label . ' · ' . wp_date( 'm-d H:i', $record['time'] ) ) . '</strong>';
		echo '<p>' . esc_html( $description . ( $links ? ' · 含链接抽查，最多额外请求 5 次' : '' ) ) . '</p>';
		render_review_changes( $record['changes'] ?? array(), $record['previous'] ?? 0, '当次变化' );
		echo '</div><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'llq_inspect' );
		echo '<input type="hidden" name="action" value="llq_inspect">';
		if ( $links ) { echo '<input type="hidden" name="check_links" value="1">'; }
		echo '<input type="hidden" name="' . ( '' !== $group ? 'ids' : 'url' ) . '" value="' . esc_attr( '' !== $group ? $group : $url ) . '">';
		echo '<button class="button">按当时范围复检</button></form></div>';
	}
}
