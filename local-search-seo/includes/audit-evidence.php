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
		$direct = ( $item['chain'] ?? array() ) === array( $url );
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
	foreach ( $rows as $id => &$row ) {
		if ( ! isset( $row['basic'] ) ) { continue; }
		$sample = $row['sample'] ?? array();
		$seen = $recent[$id] ?? array();
		$fresh = ( $seen[0] ?? 0 ) > time() - HOUR_IN_SECONDS && ( $seen[0] ?? 0 ) >= ( $row['checked'] ?? 0 ) && empty( $sample['needs_recheck'] ) && '待重查' !== $row['basic'];
		$row['public_time'] = $seen[0] ?? $pending[$id][0] ?? 0;
		$row['public_label'] = $fresh ? $seen[1] : ( $seen || $sample ? '待复检' : '未抽查' );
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
		$row['public_label'] = $current ? $reason . ( '已实测' === $seen[1] ? '' : '（时效未确认）' ) : '待复检';
		$row['public_rules'] = array_unique( array_merge( $row['public_rules'] ?? array(), $flags ) );
		if ( ! in_array( $row['status'], array( 'action', 'unknown' ), true ) ) {
			$row['status'] = $current ? 'review' : 'unknown';
		}
		if ( ! $current ) {
			$row['note'] = '上次发现' . $reason . '，尚无有效复检确认已解决。' . ( $row['note'] ?? '' );
		} elseif ( empty( $row['note'] ) ) {
			$row['note'] = $reason . ' · ' . $seen[1] . '，请查看公开复检。';
		}
	}
}

// Called only after an authorized administrator finishes a new scan. No frontend requests.
function audit_sample_completed( array $state ): void {
	global $wpdb;
	if ( empty( $state['snapshot'] ) || ! empty( $state['run'] ) || ! empty( $state['stale'] ) ) { return; }
	$types = $wpdb->get_results( $wpdb->prepare(
		"SELECT content_type, MAX(post_id) AS id FROM {$wpdb->prefix}local_search_seo_audit_rows WHERE run_id=%d AND conflict='' GROUP BY content_type ORDER BY content_type",
		$state['snapshot']
	) );
	$ids = array( '0' );
	foreach ( $types as $row ) {
		if ( ! $row->id || is_layout_type( $row->content_type ) || is_homepage_id( $row->id ) || ! route_public_post( $row->id ) ) { continue; }
		if ( inferred_product_type( $row->content_type ) ) { array_unshift( $ids, (string) $row->id ); }
		else { $ids[] = (string) $row->id; }
	}
	$report = inspection_collect( array_slice( $ids, 0, 3 ) );
	remember_public_audit( $report );
	foreach ( $report as $item ) {
		if ( ! empty( $item['link_sample'] ) ) { remember_link_sample( $item['requested_url'], $item['link_sample'] ); }
	}
}
