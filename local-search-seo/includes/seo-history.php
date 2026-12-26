<?php
namespace LocalSearchSEO;
defined( 'ABSPATH' ) || exit;

function seo_history_entries( int $id ): array {
	$all = get_post_meta( $id, meta_key( 'history' ), true );
	return is_array( $all ) ? array_filter( $all, 'is_array' ) : array();
}

function seo_history_values( int $id ): array {
	$data = array();
	foreach ( array_keys( transfer_fields() ) as $field ) { $data[$field] = meta_value( $id, $field ); }
	return $data;
}

function seo_history_add( int $id, array $old ): void {
	$after = seo_history_values( $id );
	$diff = array_diff_assoc( $after, $old );
	if ( ! $diff ) { return; }
	$items = seo_history_entries( $id );
	$record = array(
		'key' => wp_generate_uuid4(), 'user' => get_current_user_id(), 'time' => time(),
		'editor' => doing_action( 'wp_ajax_llq_builder_seo' ) ? '构造器' : '原生编辑器',
		'old' => array_intersect_key( $old, $diff ), 'new' => $diff,
	);
	if ( strlen( serialize( $record ) ) > 65536 ) { return; }
	array_unshift( $items, $record );
	update_post_meta( $id, meta_key( 'history' ), wp_slash( array_slice( $items, 0, 12 ) ) );
}

function seo_history_stamp( int $id, array $record ): string {
	$state = array();
	foreach ( $record['new'] as $field => $value ) {
		$state[$field] = array( meta_value( $id, $field ), meta_value( $id, $field . '_edit_stamp' ), editor_output_route( $id, $field ) );
	}
	return wp_hash( serialize( array( get_current_user_id(), get_current_blog_id(), $id, get_permalink( $id ), $record, $state ) ) );
}

function render_seo_history( int $id ): void {
	if ( ! $id || ! current_user_can( 'manage_options' ) || ! bulk_eligible( $id ) ) { wp_die( '当前内容不可用。', '', array( 'response' => 403 ) ); }
	$entries = seo_history_entries( $id );
	echo '<section class="llq-panel"><h2>' . esc_html( get_the_title( $id ) ) . ' · SEO 修改历史</h2>';
	echo '<p>保留最近 12 次编辑器修改（单次最多 64 KiB）。仅比较基础 SEO 字段。恢复结果可在批次历史中撤回。</p>';
	if ( ! $entries ) { echo '<p>暂无修改记录。仅记录升级后保存的变动。</p>'; }
	foreach ( $entries as $i => $entry ) {
		if ( empty( $entry['new'] ) || ! is_array( $entry['new'] ) || empty( $entry['key'] ) ) { continue; }
		$user = get_userdata( $entry['user'] );
		echo '<details class="llq-question"' . ( 0 === $i ? ' open' : '' ) . '><summary>' . esc_html( wp_date( 'Y-m-d H:i:s', $entry['time'] ) . ' · ' . ( $user ? $user->display_name : '已删除用户' ) . ' · ' . $entry['editor'] ) . '</summary>';
		maintenance_form( 'restore_preview', array( 'post_id' => $id, 'event' => $entry['key'], 'stamp' => seo_history_stamp( $id, $entry ) ) );
		$eligible = false;
		foreach ( array_intersect_key( transfer_fields(), $entry['new'] ) as $field => $label ) {
			$old = $entry['old'][$field] ?? '';
			$current = meta_value( $id, $field );
			$eligible = $eligible || $old !== $current;
			echo '<p><label><input type="checkbox" name="fields[]" value="' . esc_attr( $field ) . '" ' . disabled( $old, $current, false ) . '> <strong>' . esc_html( $label ) . '</strong></label> · 恢复到修改前</p>';
			foreach ( array( '修改前' => $old, '修改后' => $entry['new'][$field], '当前' => $current ) as $caption => $value ) {
				echo '<div>' . esc_html( $caption . '　' . ( '' === $value ? '（空）' : $value ) ) . '</div>';
			}
		}
		if ( $eligible ) { echo '<p><button class="button">预览恢复所选字段</button></p>'; }
		echo '</form></details>';
	}
	echo '<p><a href="' . esc_url( get_edit_post_link( $id, 'raw' ) ) . '">返回编辑</a></p></section>';
}

function history_preview( array $request ) {
	$id = absint( maintenance_input( $request, 'post_id' ) );
	$fields = array_map( 'sanitize_key', array_filter( (array) wp_unslash( $request['fields'] ?? array() ), 'is_string' ) );
	if ( $id && bulk_eligible( $id ) && $fields ) {
		foreach ( seo_history_entries( $id ) as $item ) {
			if ( $item['key'] !== maintenance_input( $request, 'event' ) ) { continue; }
			if ( ! hash_equals( seo_history_stamp( $id, $item ), maintenance_input( $request, 'stamp' ) ) ) { break; }
			$values = array_intersect_key( $item['old'], array_flip( $fields ), transfer_fields() );
			if ( count( $values ) !== count( $fields ) ) { break; }
			return transfer_plan( array( 'kind' => 'seo', 'rows' => array( array( 'id' => $id, 'url' => get_permalink( $id ), 'values' => $values ) ) ), false );
		}
	}
	return new \WP_Error( 'changed', '未选择字段，或数据已发生变化。请返回历史重新核对。' );
}
