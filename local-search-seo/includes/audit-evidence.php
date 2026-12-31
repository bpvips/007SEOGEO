<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

// Keep only unresolved codes after the private, short-lived HTML evidence expires.
function audit_pending_key(): string {
	return '_llq_public_pending_' . get_current_blog_id();
}

function audit_pending_public(): array {
	$rows = get_user_meta( get_current_user_id(), audit_pending_key(), true );
	return is_array( $rows ) ? $rows : array();
}

function audit_record_public( array $report ): void {
	$user = get_current_user_id();
	if ( ! $user || ! $report ) { return; }
	$pending = audit_pending_public();
	$recent = (array) get_transient( 'llq_inspection_status_' . $user );
	$before = $pending;
	foreach ( $report as $item ) {
		if ( ! inspection_report_has_content( $item ) || ! isset( $item['id'], $item['time'] ) || ! empty( $item['needs_recheck'] ) ) { continue; }
		$id = (int) $item['id'];
		$url = $id ? get_permalink( $id ) : home_url( '/' );
		if ( ! $url || ! same_url( $url, $item['requested_url'] ?? '' ) || ( $item['time'] < max( $recent[$id][0] ?? 0, $pending[$id][0] ?? 0 ) ) ) { continue; }
		$direct = direct_sample_url( $item['chain'] ?? null, $url );
		$parsed = $direct && ! empty( $item['observed_html'] );
		$verified = $parsed && '已验证' === ( $item['status'] ?? '' );
		if ( $verified && isset( $item['fields'] ) ) {
			foreach ( array( 'title', 'description' ) as $field ) {
				if ( empty( $item['fields'][$field][0]['value'] ) ) {
					$item['errors'][] = 'title' === $field ? '标题缺失或为空' : '描述缺失或为空';
				}
			}
		}
		$flags = $parsed ? public_audit_flags( $item ) : array();
		$errors = inspection_report_strings( $item['errors'] ?? array() );
		$labels = array();
		foreach ( array( '重复 description' => '描述重复', '多个 title' => '标题重复', '多个 canonical' => '规范网址重复', '标题缺失或为空' => '缺少标题', '描述缺失或为空' => '缺少描述' ) as $error => $label ) {
			if ( in_array( $error, $errors, true ) ) { $labels[] = $label; }
		}
		if ( in_array( 'public_h1', $flags, true ) ) { $labels[] = 'H1 待核对'; }
		if ( in_array( 'public_headings', $flags, true ) ) { $labels[] = '标题层级待核对'; }
		foreach ( $item['content_checks'] ?? array() as $check ) {
			if ( '公开图片' === ( $check['label'] ?? '' ) && '待核对' === $check['status'] ) { $labels[] = '图片 Alt 待核对'; }
		}
		if ( $flags ) {
			$pending[$id] = array( $item['time'], implode( '、', $labels ) ?: '公开输出待核对', $flags );
		} elseif ( $verified ) {
			unset( $pending[$id] );
		}
		$brief = '';
		foreach ( $item['content_checks'] ?? array() as $check ) {
			if ( 'public_brief' === ( $check['rule'] ?? '' ) ) { $brief = $check['detail']; }
		}
		$read = count( $item['chain'] ?? array() ) > 1 ? '发生跳转' : '未能读取';
		if ( $parsed ) {
			$read = 'cached' === ( $item['cache_state'] ?? '' ) ? '已读取 · 缓存副本' : '已读取 · 未说明是否回源';
		}
		unset( $recent[$id] );
		$recent[$id] = array( $item['time'], $verified ? '已实测' : $read, $brief );
	}
	if ( $before !== $pending ) { update_user_meta( $user, audit_pending_key(), $pending ); }
	set_transient( 'llq_inspection_status_' . $user, array_slice( $recent, -2000, null, true ), HOUR_IN_SECONDS );
}

function audit_merge_public( array &$rows ): void {
	$pending = audit_pending_public();
	$recent = (array) get_transient( 'llq_inspection_status_' . get_current_user_id() );
	$cutoff = time() - HOUR_IN_SECONDS;
	foreach ( $rows as $id => &$row ) {
		if ( ! isset( $row['basic'] ) ) { continue; }
		$sample = $row['sample'] ?? array();
		$seen = $recent[$id] ?? array();
		$fresh = ( $seen[0] ?? 0 ) > $cutoff && ( $seen[0] ?? 0 ) >= ( $row['checked'] ?? 0 ) && empty( $sample['needs_recheck'] ) && '待重查' !== $row['basic'];
		$row['public_time'] = $seen[0] ?? $pending[$id][0] ?? 0;
		$row['public_label'] = $fresh ? $seen[1] : ( $seen || $sample ? '待复检' : '未抽查' );
		if ( ! empty( $seen[0] ) && $seen[0] <= $cutoff && empty( $sample['needs_recheck'] ) && '待重查' !== $row['basic'] ) {
			$row['public_label'] = '样本已过期';
		}
		if ( $fresh && ! empty( $seen[2] ) && ! in_array( 'desc_brief', $row['issues'] ?? array(), true ) ) {
			$row['quality'] = '公开描述较短';
			$row['note'] = trim( ( $row['note'] ?? '' ) . ' ' . $seen[2] );
			if ( 'passed' === $row['status'] ) { $row['status'] = 'advice'; }
		}
		if ( ! isset( $pending[$id] ) ) {
			if ( ! $sample && $fresh && in_array( $seen[1], array( '未能读取', '发生跳转' ), true ) && in_array( $row['status'], array( 'passed', 'advice' ), true ) ) {
				$row['status'] = 'unknown';
				$row['note'] = $seen[1] . '，请重新复检。';
			}
			continue;
		}
		list( $time, $reason, $flags ) = $pending[$id];
		$current = $fresh && $time === $seen[0];
		$row['public_issue_time'] = $time;
		$row['public_issue_stale'] = ! $current;
		$row['public_label'] = $current ? $reason . ( '已实测' === $seen[1] ? '' : '（时效未确认）' ) : '待复检';
		$row['public_rules'] = array_unique( array_merge( $row['public_rules'] ?? array(), $flags ) );
		if ( ! in_array( $row['status'], array( 'action', 'unknown' ), true ) ) {
			$row['status'] = $current ? 'review' : 'unknown';
		}
		if ( ! $current ) {
			$note = $row['note'] ?? '';
			if ( $sample && ( $sample['time'] ?? 0 ) === $time && ( 0 === strpos( $note, '公开实测' ) || 0 === strpos( $note, '公开观测' ) ) ) { $note = ''; }
			$why = '尚无新的有效样本，请复检公开页面。';
			// A later failed read must not renew an older finding, or look like a timeout.
			if ( $fresh && $seen[0] > $time && '已实测' !== $seen[1] ) {
				$row['public_label'] = $seen[1];
				$why = '最近一次' . $seen[1] . '，请重新复检。';
			} elseif ( ! empty( $sample['needs_recheck'] ) || '待重查' === $row['basic'] ) {
				$why = '内容或设置已变更，请更新检查结果后复检。';
			} elseif ( $time > 0 && $time <= $cutoff ) {
				$row['public_label'] = '样本已过期';
				$row['public_expired'] = true;
				$why = '公开样本已过期（有效期 1 小时），请复检确认。';
			} elseif ( $time < ( $row['checked'] ?? 0 ) ) {
				$why = '上次采样早于站内检查，请复检公开页面。';
			}
			$row['note'] = '上次发现 ' . $reason . '。' . $why . $note;
		} elseif ( empty( $row['note'] ) ) {
			$row['note'] = $reason . ' · ' . $seen[1] . '，请查看公开复检。';
		}
	}
}

// Finishing a database scan must not wait for a request back to this same PHP pool.
function audit_queue_samples( array $state ): string {
	if ( empty( $state['snapshot'] ) || ! empty( $state['run'] ) || ! empty( $state['stale'] ) || ! get_option( 'blog_public' ) ) { return ''; }
	$token = wp_generate_uuid4();
	$value = array( 'token' => $token, 'run' => $state['snapshot'], 'position' => 0 );
	$key = 'llq_inspection_queue_' . get_current_user_id();
	return set_transient( $key, $value, 5 * MINUTE_IN_SECONDS ) ? $token : '';
}

function audit_sample_targets( int $run ): array {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 完成扫描后从同批有效报告中按类型选出抽样候选。
	$types = $wpdb->get_results( $wpdb->prepare(
		"SELECT content_type, MAX(post_id) AS id FROM {$wpdb->prefix}local_search_seo_audit_rows WHERE run_id=%d AND conflict='' GROUP BY content_type ORDER BY content_type",
		$run
	) );
	$ids = array( '0' );
	foreach ( $types as $row ) {
		if ( ! $row->id || is_layout_type( $row->content_type ) || is_homepage_id( (int) $row->id ) ) { continue; }
		if ( inferred_product_type( $row->content_type ) ) { array_unshift( $ids, (string) $row->id ); }
		else { $ids[] = (string) $row->id; }
	}
	return array_slice( $ids, 0, 3 );
}

function audit_sample_next( string $token, int $position ) {
	$key = 'llq_inspection_queue_' . get_current_user_id();
	$job = get_transient( $key );
	if ( ! is_array( $job ) || ! hash_equals( $job['token'], $token ) || $job['position'] !== $position ) {
		return new \WP_Error( 'expired', '抽查进度已变化。' );
	}
	$state = audit_state();
	if ( $state['snapshot'] !== $job['run'] || $state['run'] || $state['stale'] || ! get_option( 'blog_public' ) ) {
		delete_transient( $key );
		return new \WP_Error( 'changed', '检查范围已变化。' );
	}
	$ids = $job['ids'] ?? audit_sample_targets( $state['snapshot'] );
	if ( ! isset( $ids[$position] ) ) { return new \WP_Error( 'expired', '抽查已结束。' ); }
	$id = (int) $ids[$position];
	if ( $id && ! route_public_post( $id ) ) { return new \WP_Error( 'changed', '内容已不公开。' ); }
	$report = inspection_collect( array( (string) $id ), '', false, false, 3 );
	remember_public_audit( $report );
	foreach ( $report as $item ) {
		if ( ! empty( $item['link_sample'] ) ) { remember_link_sample( $item['requested_url'], $item['link_sample'] ); }
	}
	$more = isset( $ids[$position + 1] ) && ! empty( $report[0]['observed_html'] );
	if ( $token === ( get_transient( $key )['token'] ?? '' ) ) {
		if ( $more ) {
			$job['ids'] = $ids;
			$job['position']++;
			set_transient( $key, $job, 5 * MINUTE_IN_SECONDS );
		} else { delete_transient( $key ); }
	}
	return array( 'more' => $more, 'read' => ! empty( $report[0]['observed_html'] ) );
}

function audit_sample_ajax(): void {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== request_http_method() ) {
		wp_send_json_error( '没有抽查权限。', 403 );
	}
	check_ajax_referer( 'local_search_seo_audit', '_llq_audit_nonce' );
	$token = audit_screen_value( $_POST, 'token' );
	$position = audit_screen_value( $_POST, 'position' );
	if ( ! $token || ! in_array( $position, array( '0', '1', '2' ), true ) ) { wp_send_json_error( '抽查参数无效。', 400 ); }
	$lock = 'llq_audit_probe_lock';
	$now = time();
	$held = (int) get_option( $lock, 0 );
	if ( $held && $held < $now - 45 ) { delete_option( $lock ); }
	if ( ! add_option( $lock, $now, '', false ) ) { wp_send_json_error( '已有公开抽查正在进行。', 409 ); }
	try {
		$result = audit_sample_next( $token, (int) $position );
	} finally {
		if ( (int) get_option( $lock ) === $now ) { delete_option( $lock ); }
	}
	if ( is_wp_error( $result ) ) { wp_send_json_error( $result->get_error_message(), 409 ); }
	wp_send_json_success( $result );
}
