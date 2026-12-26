<?php
namespace LocalSearchSEO;
defined( 'ABSPATH' ) || exit;

function editor_link_controls( int $id ): void {
	if ( ! $id || ! current_user_can( 'edit_post', $id ) || ! route_public_post( $id ) ) { return; }
	echo '<details class="llq-editor-group llq-link-guide" data-links-id="' . (int) $id . '" data-link-nonce="' . esc_attr( wp_create_nonce( 'llq_matches_' . $id ) ) . '">';
	echo '<summary>内链建议 · 已保存正文</summary><p>根据标题、已有目标词和原文对照。检查最近 60 个公开对象，并优先考虑重点页。不会自动插入。</p>';
	echo '<button type="button" class="button" data-find-links>查找可链接页面</button><div data-matches role="status"></div>';
	if ( current_user_can( 'manage_options' ) ) {
		echo '<p><a target="_blank" rel="noopener" href="' . esc_url( audit_screen_url( array( 'audit_item' => $id ) ) . '#llq-link-advice' ) . '">查找指向本页的来源与原句 ↗</a></p>';
	}
	echo '</details>';
}

function editor_link_matches(): void {
	if ( 'post' !== sanitize_key( wp_unslashrequest_http_method() ) ) { wp_send_json_error( null, 405 ); }
	$id = isset( $_POST['id'] ) && is_string( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	check_ajax_referer( 'llq_matches_' . $id, 'nonce' );
	if ( ! $id || ! bulk_eligible( $id ) || ! in_array( get_post_type( $id ), audit_content_types(), true ) ) { wp_send_json_error( null, 403 ); }
	$html = get_post_field( 'post_content', $id, 'raw' );
	if ( strlen( $html ) > EDITOR_CHECK_LIMIT ) { wp_send_json_error( '正文超过 512 KiB，请人工核对。', 413 ); }
	$text = entity_text( $html );
	$list = get_posts( array( 'post_type' => audit_content_types(), 'post_status' => 'publish', 'has_password' => false,
		'numberposts' => 61, 'orderby' => 'modified', 'order' => 'DESC', 'fields' => 'ids' ) );
	$list = array_slice( array_diff( $list, array( $id ) ), 0, 60 );
	if ( $list ) { _prime_post_caches( $list, false, false ); }
	$matches = array();
	$budget = 12;
	foreach ( $list as $target ) {
		if ( ! bulk_eligible( $target ) || has_local_noindex( $target ) || has_local_alternate_canonical( $target, get_permalink( $target ) ) ) { continue; }
		$name = get_post_field( 'post_title', $target, 'raw' );
		$url = route_destination( $target );
		if ( ! $url ) { continue; }
		$words = relation_phrases( $name, meta_value( $target, 'focus' ), topic_related( meta_value( $target, 'related' ) ) );
		foreach ( $words as $word ) {
			if ( ! entity_contains( $text, $word ) ) { continue; }
			if ( --$budget < 0 ) { break 2; }
			$snippet = relation_snippet( $html, $word );
			if ( ! $snippet || ! seo_link_patch( $html, $word, $url, get_permalink( $id ), $target ) ) { continue; }
			$priority = '1' === meta_value( $target, 'priority' );
			$matches[] = compact( 'target', 'name', 'url', 'word', 'snippet', 'priority' );
			break;
		}
	}
	usort( $matches, static function ( $a, $b ) { return (int) $b['priority'] <=> (int) $a['priority']; } );
	$admin = current_user_can( 'manage_options' );
	wp_send_json_success( array(
		'items' => array_slice( $matches, 0, 5 ),
		'endpoint' => $admin ? admin_url( 'admin-post.php' ) : '',
		'ticket' => $admin ? wp_create_nonce( 'llq_maintenance_link_preview' ) : '',
	) );
}
