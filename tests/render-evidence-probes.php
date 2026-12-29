<?php
/** Run with php tests/inspection-probes.php local-search-seo --render-evidence. No public requests. */
use LocalSearchSEO as L;
if ( 'cli' !== PHP_SAPI || ! defined( 'ABSPATH' ) ) { exit( 2 ); }
require_once $root . '/includes/request.php';

function wp_hash( $message ) { return substr( hash( 'sha256', $message ), 0, 32 ); }
function wp_generate_uuid4() {
	static $i = 0;
	return sprintf( '8059633c-c415-43d1-9e85-%012d', ++$i );
}
function is_user_logged_in() { return ! empty( $GLOBALS['logged_in'] ); }
function is_preview() { return ! empty( $GLOBALS['preview_mode'] ); }
function is_feed() { return ! empty( $GLOBALS['feed_mode'] ); }
function is_404() { return false; }
function post_password_required() { return true; }
function evidence_expect( $ok, $what ) {
	if ( ! $ok ) { throw new RuntimeException( $what ); }
	++$GLOBALS['count'];
}
function evidence_html( $ask, $path, $method = 'GET' ) {
	$_SERVER['REQUEST_URI']        = $path;
	$_SERVER['HTTP_X_LLQ_OBSERVE'] = $ask;
	$_SERVER['REQUEST_METHOD']     = $method;
	ob_start();
	L\print_render_evidence();
	return ob_get_clean();
}

$count = 0;
$admin = true;
$path  = '/site/news/?page=2';
$url   = home_url( $path );
$c     = L\render_challenge( $url );
$proof = evidence_html( $c['ask'], $path );
evidence_expect( '<!--llq-observe:' . $c['answer'] . '-->' === trim( $proof ), 'anonymous bound receipt' );
evidence_expect( ! L\render_challenge( 'https://unrelated.invalid/site/' ), 'external refused' );
evidence_expect( ! L\render_challenge( home_url( '/wp-admin/' ) ), 'admin target refused' );
$admin = false;
evidence_expect( ! L\render_challenge( $url ), 'permission check' );
$admin = true;
foreach ( array( '', 'abc', $c['ask'] . '1', $c['answer'] ) as $bad ) {
	evidence_expect( '' === evidence_html( $bad, $path ), 'no invalid challenge' );
}
foreach ( array( -70, 70 ) as $offset ) {
	$expired = ( time() + $offset ) . '.' . wp_generate_uuid4();
	evidence_expect( '' === evidence_html( $expired . '.' . L\render_digest( $path, $expired, 'ask' ), $path ), 'clock window' );
}
evidence_expect( '' === evidence_html( $c['ask'], '/site/news/?page=3' ), 'pagination isolated' );
evidence_expect( '' === evidence_html( $c['ask'], $path, 'POST' ), 'no POST' );
foreach ( array( 'logged_in', 'preview_mode', 'singular_id', 'feed_mode' ) as $flag ) {
	$GLOBALS[$flag] = true;
	evidence_expect( '' === evidence_html( $c['ask'], $path ), 'refuse ' . $flag );
	unset( $GLOBALS[$flag] );
}
$wrap = static function ( $text ) { return '<html><head><title>Public page</title>' . $text . '</head><body></body></html>'; };
evidence_expect( 'matched' === L\render_evidence_state( $wrap( $proof ), array(), $c ), 'request verified' );
evidence_expect( 'absent' === L\render_evidence_state( $wrap( '' ), array(), $c ), 'stripped comment' );
evidence_expect( 'mismatch' === L\render_evidence_state( $wrap( $proof ), array(), L\render_challenge( $url ) ), 'old cache receipt' );
evidence_expect( 'mismatch' === L\render_evidence_state( $wrap( $proof . $proof ), array(), $c ), 'multiple receipts' );
evidence_expect( 'mismatch' === L\render_evidence_state( $wrap( '' ) . $proof, array(), $c ), 'outside head' );
evidence_expect( 'mismatch' === L\render_evidence_state( $proof . $wrap( '' ), array(), $c ), 'comment in preamble' );
evidence_expect( 'mismatch' === L\render_evidence_state( $wrap( '<script>const s="' . $proof . '";</script>' ), array(), $c ), 'comment in script' );
// The supported WordPress HTML5 parser is tested with a literal </head> in live rendering tests.
evidence_expect( 'matched' === L\render_evidence_state( $wrap( '<script>const s="<\/head>";</script>' . $proof ), array(), $c ), 'escaped head string in script' );
evidence_expect( 'unknown' === L\inspection_cache_state( array( 'age' => array( '0' ) ) ), 'age zero alone' );
evidence_expect( 'cached' === L\inspection_cache_state( array( 'cache-status' => array( 'edge; hit; ttl=23' ) ) ), 'cache-status hit' );
evidence_expect( 'unknown' === L\inspection_cache_state( array( 'cache-status' => array( 'edge; hit=?0' ) ) ), 'non-hit not proof' );

$archive = array(
	'status' => '已验证', 'owners' => array( 'description' => 'local' ),
	'context' => array( 'kind' => 'post_type_archive', 'content_id' => null, 'archive_listing' => array( 'url' => $url, 'description' => 'Page two' ) ),
);
foreach ( array( 'Page two' => '一致', 'First page' => '待核对', '' => '待处理' ) as $text => $state ) {
	$observed = $text ? array( array( 'value' => $text ) ) : array();
	$verdict = L\inspection_field_conclusion( 'description', 'Page two', $observed, $archive, array() );
	evidence_expect( $state === $verdict['state'], 'approved archive description ' . $state );
}
unset( $archive['context']['archive_listing']['description'] );
$verdict = L\inspection_field_conclusion( 'description', '', array( array( 'value' => 'Original' ) ), $archive, array() );
evidence_expect( '已观测' === $verdict['state'], 'unassigned description is observational only' );

if ( ! function_exists( 'curl_init' ) || ! defined( 'CURLOPT_RESOLVE' ) ) {
	echo "SKIP: cURL required for mock transport\n";
} else {
	$transport_calls = $business_writes = array();
	$reply_headers   = array();
	$mode = 'live';
	$archive_transport = static function ( $here, $args ) use ( $path, $wrap, $proof ) {
		$challenge = $args['headers']['X-LLQ-Observe'] ?? '';
		if ( 'redirect' === $GLOBALS['mode'] && ! empty( $challenge ) ) {
			return array( 'status' => 302, 'headers' => array( 'location' => home_url( '/new/' ) ) );
		}
		$tmp = 'old' === $GLOBALS['mode'] ? $proof : ( 'absent' === $GLOBALS['mode'] ? '' : evidence_html( $challenge, $path ) );
		return array( 'headers' => array( 'content-type' => 'text/html' ) + $GLOBALS['reply_headers'], 'body' => $wrap( $tmp ) );
	};
	foreach ( array(
		array( 'live', array(), 'fresh' ),
		array( 'live', array( 'age' => '0' ), 'fresh' ),
		array( 'live', array( 'age' => '45' ), 'cached' ),
		array( 'live', array( 'x-cache' => 'HIT', 'cf-cache-status' => 'MISS' ), 'cached' ),
		array( 'live', array( 'age' => 'abc' ), 'unknown' ),
		array( 'live', array( 'cache-status' => 'cdn; hit' ), 'cached' ),
		array( 'absent', array( 'date' => 'Thu, 01 Jan 2026 02:10:07 GMT' ), 'unknown' ),
		array( 'absent', array( 'cache-control' => 'no-store' ), 'fresh' ),
		array( 'absent', array( 'age' => '0' ), 'unknown' ),
		array( 'old', array( 'x-cache' => 'MISS' ), 'unknown' ),
		array( 'redirect', array(), 'unknown' ),
	) as list( $mode, $reply_headers, $result ) ) {
		$transport_calls = array();
		$actual = L\inspection_sample( $url, microtime( true ) + 6 );
		evidence_expect( ( $actual['cache_state'] ?? '' ) === $result && ( '已验证' === $actual['status'] ) === ( 'fresh' === $result ), $mode . ' ' . $result );
		$args = $transport_calls[0][1];
		evidence_expect( empty( $args['cookies'] ) && ! empty( $args['headers']['X-LLQ-Observe'] ) && empty( $args['headers']['X-LLQ-Check'] ) && $transport_calls[0][0] === $url, 'anonymous unchanged URL' );
		evidence_expect( count( $transport_calls ) === ( 'redirect' === $mode ? 2 : 1 ) && empty( $transport_calls[1][1]['headers']['X-LLQ-Observe'] ), 'no extra calls, no forwarding' );
	}
	$mode = 'live';
	$transport_calls = array();
	L\inspection_fetch( $url, microtime( true ) + 6 );
	L\inspection_fetch( $url, microtime( true ) + 6, false, false, 'separate' );
	evidence_expect( empty( $transport_calls[0][1]['headers']['X-LLQ-Observe'] ) && empty( $transport_calls[1][1]['headers']['X-LLQ-Observe'] ) && 'separate' === $transport_calls[1][1]['headers']['X-LLQ-Check'], 'no receipt in share or ordinary visitor probe' );
	$mode = 'old';
	$reply_headers = array( 'cache-control' => 'no-store', 'x-cache' => 'MISS' );
	$old = L\inspection_fetch( $url, microtime( true ) + 6, false, false, 'separate' );
	evidence_expect( '未验证' === $old['status'] && empty( $old['share_cache_clear'] ), 'unrequested receipt cannot prove a new share grant' );
	evidence_expect( ! L\restore_visitor_clear( array( $url ), array( 'schema' ) ), 'unrequested receipt blocks handoff' );
	$archive_transport = static function ( $here, $args ) use ( $wrap ) {
		evidence_expect( empty( $args['headers']['X-LLQ-Observe'] ) && empty( $args['headers']['X-LLQ-Check'] ), 'plain visitor check' );
		return array( 'headers' => array( 'content-type' => 'text/html' ) + $GLOBALS['reply_headers'], 'body' => $wrap( $GLOBALS['extra'] ) );
	};
	$extra = '<script type="application/ld+json">{"@type":"WebSite"}</script>';
	evidence_expect( ! L\restore_visitor_clear( array( $url ), array( 'schema' ) ), 'visitor schema blocks global handoff' );
	evidence_expect( L\restore_visitor_clear( array( $url ), array( 'dateUpdate' ) ), 'unselected schema allowed' );
	$extra = '<meta name="dateUpdate" content="2026-01-01">';
	evidence_expect( ! L\restore_visitor_clear( array( $url ), array( 'dateUpdate', 'schema' ) ), 'one conflict aborts whole selection' );
	$extra = '';
	$reply_headers = array();
	evidence_expect( L\restore_visitor_clear( array( $url ), array( 'dateUpdate', 'schema' ) ), 'current signed evidence paired with plain empty tags' );
	$reply_headers = array( 'x-cache' => 'HIT' );
	evidence_expect( ! L\restore_visitor_clear( array( $url ), array( 'schema' ) ), 'known hit blocks handoff' );
	evidence_expect( ! L\restore_visitor_clear( array_fill( 0, 4, $url ), array( 'schema' ) ), 'visitor limit' );
	evidence_expect( ! $business_writes, 'no configuration changes' );
}
echo "Render evidence: $count passed\n";
