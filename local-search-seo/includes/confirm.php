<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Call only after the endpoint's normal capability, method and nonce checks. */
function confirm_write( string $message, string $back, array $data ): void {
	// Hash the same unslashed fields the nonce-checked handler will use.
	$token = is_string( $data['_llq_approved'] ?? null ) ? trim( $data['_llq_approved'] ) : '';
	$prepare = '1' === ( $data['_llq_prepare'] ?? '' );
	unset( $data['_llq_approved'], $data['_llq_prepare'], $data['_wp_http_referer'], $data['submit'] );
	ksort( $data );
	$binding = wp_hash( serialize( array( get_current_blog_id(), get_current_user_id(), wp_get_session_token(), $data ) ) );
	$prefix = 'llq_preview_confirm_' . get_current_user_id() . '_';
	if ( $prepare && $token ) { wp_die( '无法重复确认。', '', array( 'response' => 409 ) ); }
	if ( $token && ! $prepare ) {
		$key = $prefix . $token;
		if ( ! wp_is_uuid( $token ) || get_transient( $key ) !== $binding || ! delete_transient( $key ) ) {
			wp_die( '确认已失效或操作内容有变化，请返回原页面重新核对。', '', array( 'response' => 409, 'back_link' => true ) );
		}
		return;
	}
	$token = wp_generate_uuid4();
	if ( ! set_transient( $prefix . $token, $binding, 5 * MINUTE_IN_SECONDS ) ) {
		wp_die( '无法建立确认，未执行操作。', '', array( 'response' => 503 ) );
	}
	if ( $prepare ) { wp_send_json_success( array( 'token' => $token ) ); }
	// A slow or disabled script must still lead to a distinct, explicit second POST.
	nocache_headers();
	$form = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="llq-server-confirm">';
	foreach ( $data as $name => $value ) {
		$form .= confirmation_inputs( (string) $name, $value );
	}
	$form .= '<input type="hidden" name="_llq_approved" value="' . esc_attr( $token ) . '">';
	$form .= '<button type="submit" class="button">确认继续</button>　<a href="' . esc_url( $back ) . '">取消并返回</a></form>';
	wp_die( '<h1>请确认操作</h1><p>' . esc_html( $message ) . '</p><p>尚未执行。确认仅本次有效，5 分钟后过期。</p>' . wp_kses( $form, array(
		'form' => array( 'method' => true, 'action' => true, 'id' => true ),
		'input' => array( 'type' => true, 'name' => true, 'value' => true ),
		'button' => array( 'type' => true, 'class' => true ), 'a' => array( 'href' => true ),
	) ), '请确认操作', array( 'response' => 200 ) );
}

function confirmation_inputs( string $name, $value ): string {
	if ( is_array( $value ) ) {
		$out = '';
		foreach ( $value as $i => $child ) { $out .= confirmation_inputs( $name . '[' . $i . ']', $child ); }
		return $out;
	}
	return '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
}
