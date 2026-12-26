<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function seo_filter_choices(): array {
	$choices = array( 'urgent' => '红灯 · 待处理', 'review' => '黄灯 · 待核对', 'advice' => '蓝灯 · 编辑建议', 'good' => '绿灯 · 站内通过', 'neutral' => '灰灯 · 未验证或不适用' );
	if ( current_user_can( 'manage_options' ) ) { $choices['sample'] = '仅我的公开样本'; }
	return $choices;
}

function seo_filter_control( $type, $which = 'top' ): void {
	if ( 'top' !== $which || ! in_array( $type, audit_content_types(), true ) ) { return; }
	$value = query_value( 'llq_seo_light' );
	echo '<label class="screen-reader-text" for="llq-seo-filter">凌凌漆 SEO 状态</label><select name="llq_seo_light" id="llq-seo-filter"><option value="">全部 SEO 状态</option>';
	foreach ( seo_filter_choices() as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '" ' . selected( $key, $value, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select>';
}

/** Restrict the main list query before LIMIT, without overwriting other plugins' query clauses. */
function seo_filter_where( $where, $query ) {
	global $wpdb;
	if ( ! is_admin() || ! $query->is_main_query() || ! function_exists( 'get_current_screen' ) ) { return $where; }
	$screen = get_current_screen();
	$filter = query_value( 'llq_seo_light' );
	if ( ! $screen || 'edit' !== $screen->base || ! isset( seo_filter_choices()[$filter] )
		|| ! in_array( $screen->post_type, audit_content_types(), true ) ) { return $where; }
	$type = get_post_type_object( $screen->post_type );
	if ( ! $type || ! current_user_can( $type->cap->edit_posts ) ) { return $where . ' AND 1=0'; }
	$posts = $wpdb->posts;
	if ( ! current_user_can( $type->cap->edit_others_posts ) ) { $where .= $wpdb->prepare( ' AND %i.post_author=%d', $wpdb->posts, get_current_user_id() ); }
	$state = audit_state();
	$samples = current_user_can( 'manage_options' ) ? public_audit_samples( output_recent_report() ) : array();
	$ids = array();
	if ( 'sample' === $filter ) {
		foreach ( $samples as $sample ) {
			if ( inspection_report_has_content( $sample ) && ! empty( $sample['id'] ) && current_user_can( 'edit_post', $sample['id'] ) ) {
				$ids[] = (int) $sample['id'];
			}
		}
	} elseif ( $state['snapshot'] && ! $state['stale'] ) {
		// Only read the snapshot's indexed IDs and flags. Never scan or render post bodies here.
		$cursor = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 按游标只读取自有快照中的当前编号，避免按过期状态错误筛选。
			$chunk = $wpdb->get_col( $wpdb->prepare(
				"SELECT post_id FROM {$wpdb->prefix}local_search_seo_audit_rows WHERE run_id=%d AND content_type=%s AND post_id>%d ORDER BY post_id LIMIT 500",
				$state['snapshot'], $type->name, $cursor
			) );
			if ( $wpdb->last_error ) { return $where . ' AND 1=0'; }
			if ( ! $chunk ) { break; }
			$cursor = (int) end( $chunk );
			$rows = item_status_rows( $chunk, $state, $samples );
			if ( is_wp_error( $rows ) ) { return $where . ' AND 1=0'; }
			foreach ( $rows as $id => $row ) {
				if ( ! is_numeric( $id ) ) { continue; }
				$tone = item_status_result( (int) $id, $state, $rows )[0];
				if ( 'neutral' === $filter ? 'neutral' !== $tone : $filter === $tone ) { $ids[] = (int) $id; }
			}
		} while ( count( $chunk ) === 500 );
	}
	$public = "{$posts}.post_status='publish' AND {$posts}.post_password=''";
	$match = $ids ? "{$posts}.ID IN (" . implode( ',', array_map( 'absint', $ids ) ) . ')' : '1=0';
	return $where . ( 'neutral' === $filter ? ' AND NOT ' : ' AND ' ) . "($public AND $match)";
}
