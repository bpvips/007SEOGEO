<?php
/** One anonymous request, no query-string changes, no cache purge or frontend HTTP. */
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/core/url-identity.php';

/** Bind the question and response separately to this blog, address and request. */
function render_digest( string $target, string $ticket, string $purpose ): string {
	return wp_hash( implode( '|', array( 'llq-render-v1', get_current_blog_id(), $purpose, $ticket, request_target_key( $target ) ) ) );
}

function render_challenge( string $url ): array {
	if ( ! function_exists( 'wp_hash' ) || ! function_exists( 'wp_generate_uuid4' ) || ( ! current_user_can( 'manage_options' )
		&& ! ( function_exists( __NAMESPACE__ . '\monitor_permits_receipt' ) && monitor_permits_receipt( $url ) ) ) ) { return array(); }
	$parts = wp_parse_url( $url );
	$path = ( $parts['path'] ?? '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
	if ( strlen( $path ) > 4096 || ! inspection_scope( $url ) ) { return array(); }
	$ticket = time() . '.' . wp_generate_uuid4();
	return array(
		'ask'    => $ticket . '.' . render_digest( $path, $ticket, 'ask' ),
		'answer' => render_digest( $path, $ticket, 'answer' ),
	);
}

/** Only a signed, short-lived, logged-out GET can emit an inert proof inside wp_head. */
function print_render_evidence(): void {
	if ( 'GET' !== request_http_method() || is_user_logged_in() || is_preview() || is_feed() || is_404()
		|| ( is_singular() && post_password_required() ) ) { return; }
	$ask = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_LLQ_OBSERVE'] ?? '' ) );
	if ( ! preg_match( '/\A(\d{10}\.[a-f0-9-]{36})\.([a-f0-9]{32,128})\z/', $ask, $m ) || abs( time() - (int) substr( $m[1], 0, 10 ) ) > 60 ) { return; }
	$path = filter_var( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '~\A/[^\x00-\x20#]{0,4095}\z~D' ) ) );
	if ( ! $path || ! hash_equals( render_digest( $path, $m[1], 'ask' ), $m[2] ) ) { return; }
	echo '<!--llq-observe:' . esc_html( render_digest( $path, $m[1], 'answer' ) ) . "-->\n";
}

function render_evidence_state( string $html, array $headers, array $challenge ): string {
	if ( empty( $challenge['answer'] ) ) { return ''; }
	// Never infer freshness from the Date header, Age: 0, or repeated identical labels.
	foreach ( $headers['age'] ?? array() as $age ) {
		if ( ! preg_match( '/^0(?:\s*,\s*0)*$/D', trim( $age ) ) ) { return 'age'; }
	}
	if ( false === strpos( $html, '<!--llq-observe:' ) ) { return 'absent'; }
	if ( 1 !== substr_count( $html, '<!--llq-observe:' ) ) { return 'mismatch'; }
	// Stop at the head boundary. A script containing "</head>" is not a closing tag.
	$expected = 'llq-observe:' . $challenge['answer'];
	if ( class_exists( '\WP_HTML_Processor' ) ) {
		$parser = \WP_HTML_Processor::create_full_parser( $html );
		while ( $parser && $parser->next_token() ) {
			if ( 'BODY' === $parser->get_tag() ) { break; }
			if ( '#comment' === $parser->get_token_type() && array( 'HTML', 'HEAD', '#comment' ) === $parser->get_breadcrumbs()
				&& hash_equals( $expected, $parser->get_modifiable_text() ) ) { return 'matched'; }
		}
		return 'mismatch';
	}
	// Standalone DOM environments without the core HTML API.
	if ( ! class_exists( '\DOMDocument' ) ) { return 'mismatch'; }
	$doc = new \DOMDocument();
	if ( ! @$doc->loadHTML( '<?xml encoding="UTF-8"?>' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ) ) { return 'mismatch'; }
	$markers = ( new \DOMXPath( $doc ) )->query( '/html/head/comment()[starts-with(.,"llq-observe:")]' );
	if ( ! $markers || 1 !== $markers->length || ! hash_equals( $expected, $markers->item( 0 )->nodeValue ) ) {
		return 'mismatch';
	}
	return 'matched';
}

/** Diagnostic samples only. Do not change the visitor request used for a publication decision. */
function inspection_sample( string $url, float $deadline, bool $coverage = false, string $device = '' ): array {
	return inspection_fetch( $url, $deadline, false, $coverage, '', $device, false, true );
}

function freshness_note( array $trace ): string {
	$state = $trace['cache_state'] ?? 'unknown';
	if ( 'cached' === $state ) {
		return '检测到缓存命中或副本年龄信号。请在更新该页缓存后复检。';
	}
	$proof = $trace['render_evidence'] ?? '';
	if ( 'fresh' === $state ) {
		return 'matched' === $proof ? '已确认本站 WordPress 参与了本次页头渲染。' : '响应头提供了回源或不存储的线索。';
	}
	if ( 'age' === $proof ) { return '无法核实缓存年龄，请查看 Age 响应头。'; }
	if ( 'mismatch' === $proof ) { return '页头凭据与本次请求不符，可能是缓存副本。请刷新该页缓存再复检。'; }
	if ( 'absent' === $proof ) {
		return '没有明确的回源响应头，也未收到本次页头凭据。请检查代理是否转发 X-LLQ-Observe、主题是否调用 wp_head 或压缩工具是否移除 HTML 注释。';
	}
	return '响应头未提供足够的回源证据。请直接复检最终网址。';
}
