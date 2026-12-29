<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function share_grant( int $id, array $formats, array $previous ): array {
	$value = array( 'formats' => array(), 'environment' => seo_card_environment(), 'approvals' => array() );
	foreach ( social_formats() as $key => $name ) {
		if ( in_array( $name, $formats, true ) ) {
			$value['formats'][] = $name;
			$value['approvals'][$key] = social_approval( $key );
		} elseif ( in_array( $name, $previous['formats'] ?? array(), true ) ) {
			$value['formats'][] = $name;
			$value['approvals'][$key] = $previous['approvals'][$key] ?? ( social_enabled( $id, $key ) ? social_approval( $key ) : 'paused' );
		}
	}
	return $value;
}

// A private check of the current render. Never promote it into the ordinary inspection report.
function share_render_probe( int $id ): array {
	$url = $id ? get_permalink( $id ) : home_url( '/' );
	if ( ! $url || ( $id ? ! bulk_eligible( $id ) : 'page' === get_option( 'show_on_front' ) ) ) { return array(); }
	$token = time() . '.' . wp_generate_uuid4();
	$ask = $token . '.' . share_marker( $id, $token, 'ask' );
	$response = inspection_fetch( $url, microtime( true ) + 5, false, false, $ask );
	if ( empty( $response['share_cache_clear'] ) || array( $url ) !== $response['chain'] || empty( $response['body'] ) ) { return array(); }
	$dom = null;
	list( $fields ) = inspection_parse( $response['body'], $response['headers'], $url, $dom );
	if ( ! $dom || ! $fields ) { return array(); }
	$proof = $dom->query( '//head/meta[@name="llq-render"]' );
	if ( 1 !== $proof->length || ! hash_equals( share_marker( $id, $token, 'answer' ), $proof->item( 0 )->getAttribute( 'content' ) ) ) { return array(); }
	return array( 'fields' => $fields, 'site_tags' => site_tag_sample( $dom ), 'chain' => $response['chain'], 'id' => $id, 'standard' => true,
		'observed_html' => true, 'time' => time(), 'input_signature' => $token, 'status' => '已验证' );
}

function share_verify_form( int $id, string $ticket ): void {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="llq_share_verify">';
	wp_nonce_field( 'llq_share_verify' );
	echo '<input type="hidden" name="post_id" value="' . (int) $id . '"><input type="hidden" name="ticket" value="' . esc_attr( $ticket ) . '">';
}

function share_verify_controls( array $item ): void {
	$id = (int) $item['id'];
	if ( ( $id && ! bulk_eligible( $id ) ) || ! seo_card_values( $id ) ) { return; }
	share_verify_form( $id, share_ticket( $item, array() ) );
	echo '<button name="stage" value="check" class="button">验证并推荐分享标签</button> 只预览，确认后才开启。</form>';
}

function share_result_key(): string {
	return 'llq_inspection_cards_' . get_current_user_id();
}

function render_share_result(): void {
	$p = get_transient( share_result_key() );
	if ( ! is_array( $p ) || $p['token'] !== query_value( 'share_result' ) ) { workspace_message( '分享预览已失效，请重新验证。' ); return; }
	if ( empty( $p['values'] ) ) { workspace_message( $p['message'], ! empty( $p['ok'] ) ? 'success' : 'warning' ); return; }
	$id = $p['id'];
	if ( $id && ! bulk_eligible( $id ) ) { return; }
	echo '<section class="llq-panel"><h2>分享预览 · ' . esc_html( $id ? get_the_title( $id ) . ' #' . $id : '首页' ) . '</h2>';
	echo '<p>已确认本次匿名请求由本站重新渲染。仅补本页缺失组，10 分钟有效。其他访客仍可能看到旧缓存。</p>';
	echo '<p>' . esc_html( $p['message'] ) . '</p>';
	share_verify_form( $id, $p['token'] );
	foreach ( $p['values'] as $format => $tags ) {
		echo '<label><input type="checkbox" checked name="formats[]" value="' . esc_attr( $format ) . '"> ' . esc_html( $format ) . '</label><ul>';
		foreach ( $tags as $key => $value ) { echo '<li>' . esc_html( $key . ' · ' . $value ) . '</li>'; }
		echo '</ul>';
	}
	echo '<button name="stage" value="apply" class="button button-primary">确认开启所选标签并验证</button> <a href="' . esc_url( inspection_url() ) . '">取消</a></form></section>';
}

function share_result( array $data ): void {
	$data['token'] = wp_generate_uuid4();
	if ( ! set_transient( share_result_key(), $data, 10 * MINUTE_IN_SECONDS ) ) { wp_die( '未能保存验证结果，请重新复检。' ); }
	wp_safe_redirect( inspection_url( array( 'share_result' => $data['token'] ) ), 303 );
	exit;
}

function share_swap( int $id, array $before, array $after ): bool {
	if ( $id ) {
		$key = meta_key( 'cards' );
		if ( ! $before ) { return (bool) add_post_meta( $id, $key, $after, true ); }
		return $after ? (bool) update_post_meta( $id, $key, $after, $before ) : delete_post_meta( $id, $key, $before );
	}
	if ( ! $before ) { return add_option( 'llq_home_cards', $after, '', false ); }
	if ( get_option( 'llq_home_cards' ) !== $before ) { return false; }
	return $after ? update_option( 'llq_home_cards', $after, false ) : delete_option( 'llq_home_cards' );
}

function share_verified_output( array $probe, array $values ): bool {
	if ( ! $probe ) { return false; }
	if ( empty( $probe['chain'][0] ) || ! share_has_self_canonical( $probe, $probe['chain'][0] ) ) { return false; }
	foreach ( $values as $name => $tags ) {
		$rows = $probe['fields'][$name] ?? array();
		if ( count( $rows ) !== count( $tags ) ) { return false; }
		foreach ( $rows as $row ) {
			$pair = explode( ': ', $row['value'], 2 );
			if ( PLUGIN_NAME !== ( $row['owner'] ?? '' ) || ! isset( $pair[1] ) || ( $tags[$pair[0]] ?? null ) !== $pair[1] ) { return false; }
			unset( $tags[$pair[0]] );
		}
	}
	return true;
}

function share_verify_submit(): void {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== request_http_method() ) { wp_die( '无权限。', '', array( 'response' => 403 ) ); }
	check_admin_referer( 'llq_share_verify' );
	$id = maintenance_input( $_POST, 'post_id' );
	$stage = maintenance_input( $_POST, 'stage' );
	$ticket = maintenance_input( $_POST, 'ticket' );
	$fail = static function () { wp_die( '页面、分工或预览已变化，请重新复检。', '', array( 'response' => 409, 'back_link' => true ) ); };
	if ( ! ctype_digit( $id ) || (string) (int) $id !== $id || ( $id && ! bulk_eligible( (int) $id ) ) ) { $fail(); }
	$id = (int) $id;
	foreach ( output_recent_report() as $item ) {
		if ( empty( $item['standard'] ) || empty( $item['observed_html'] ) || ! empty( $item['needs_recheck'] ) || $item['id'] !== $id ) { continue; }
		$current = share_ticket( $item, array() );
		if ( 'check' === $stage && hash_equals( $current, $ticket ) ) {
			share_result( compact( 'id', 'current' ) + share_review( $id, $item ) );
		}
		$p = get_transient( share_result_key() );
		if ( 'apply' !== $stage || empty( $p['values'] ) || $p['id'] !== $id || ! hash_equals( $p['token'], $ticket ) || $p['current'] !== $current ) { $fail(); }
		$formats = filter_var( wp_unslash( $_POST['formats'] ?? array() ), FILTER_VALIDATE_REGEXP, REQUEST_FORMATS );
		if ( ! is_array( $formats ) || ! $formats || count( $formats ) > 2 ) { $fail(); }
		$wanted = array_intersect_key( $p['values'], array_flip( array_filter( $formats, 'is_string' ) ) );
		// Older clients may also echo formats already enabled. Never re-grant unoffered groups.
		if ( ! $wanted ) { $fail(); }
		$result = share_commit_verified( $id, $item, $wanted, $current );
		if ( empty( $result['written'] ) ) { $fail(); }
		$ok = $result['ok'];
		$message = $result['message'];
		inspection_save_report( inspection_collect( array( (string) $id ) ) );
		share_result( compact( 'message', 'ok' ) );
	}
	$fail();
}

function share_commit_verified( int $id, array $item, array $wanted, string $current, bool $direct = false ): array {
	$before = seo_card_settings( $id );
	// seo_card_settings normalizes format order. Compare and restore the exact persisted array,
	// including numeric keys when X Card was the only previously approved format.
	$stored = $id ? get_post_meta( $id, meta_key( 'cards' ), true ) : get_option( 'llq_home_cards', array() );
	if ( '' === $stored ) { $stored = array(); }
	if ( ! is_array( $stored ) || (bool) $stored !== (bool) $before ) { return array( 'ok' => false, 'message' => '设置、响应或候选已变化，请重新复检。' ); }
	$visitor = share_batch_public( $id );
	// A verified visitor response needs no extra receipt. Unknown freshness always requires a signed render.
	$direct = $direct && '已验证' === ( $visitor['status'] ?? '' );
	$now = $direct ? share_missing_groups( $id, $visitor ) : share_review( $id, $visitor )['values'];
	if ( ! $wanted || $wanted !== array_intersect_key( $now, $wanted ) || share_ticket( $item, array() ) !== $current ) { return array( 'ok' => false, 'message' => '设置、响应或候选已变化，请重新复检。' ); }
	$value = share_grant( $id, array_keys( $wanted ), $before );
	if ( ! share_swap( $id, $stored, $value ) ) { return array( 'ok' => false, 'message' => '设置、响应或候选已变化，请重新复检。' ); }
	$after = $direct ? share_batch_public( $id ) : share_render_probe( $id );
	$ok = '已验证' === ( $after['status'] ?? '' ) && share_verified_output( $after, $wanted );
	$message = '已开启 ' . implode( '、', array_keys( $wanted ) ) . '，本次渲染逐项核对通过。普通访客缓存请另行确认。可在本页分享卡片中停用。';
	if ( ! $ok ) {
		$message = share_swap( $id, $value, $stored ) ? '开启后未通过验证，已恢复原分工。' : '验证失败，无法安全回退。请立即核对本页分享分工。';
	}
	return compact( 'ok', 'message' ) + array( 'written' => true );
}
