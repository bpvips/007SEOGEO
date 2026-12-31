<?php
/** Offline observations with a controlled clock. Never accesses a live site or a real cache. */
namespace LocalSearchSEO {
	function time() { return $GLOBALS['now']; }
}

namespace {
	if ( PHP_SAPI !== 'cli' ) { exit( 2 ); }
	use LocalSearchSEO as L;
	define( 'ABSPATH', __DIR__ . '/' );
	define( 'HOUR_IN_SECONDS', 3600 );
	define( 'LocalSearchSEO\PLUGIN_NAME', 'Fixture' );
	function get_current_user_id() { return $GLOBALS['user']; }
	function current_user_can( $cap ) { return $GLOBALS['admin'] && 'manage_options' === $cap; }
	function get_current_blog_id() { return $GLOBALS['blog']; }
	function get_transient( $key ) { return $GLOBALS['cache'][$key] ?? false; }
	function set_transient( $key, $value, $ttl ) {
		if ( HOUR_IN_SECONDS !== $ttl || 0 !== strpos( $key, 'llq_inspection_repeat_' ) ) { throw new RuntimeException( 'unexpected cache write' ); }
		$GLOBALS['cache'][$key] = $value;
		return true;
	}
	function wp_date( $format, $time ) { return gmdate( $format, $time ); }
	function esc_html( $s ) { return htmlspecialchars( $s, ENT_QUOTES, 'UTF-8' ); }
	function home_url( $path ) { return 'https://example.test' . $path; }
	function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
	function esc_url_raw( $url, $protocols ) { return filter_var( $url, FILTER_VALIDATE_URL ) ? $url : ''; }
	function is_multisite() { return false; }
	function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
	function get_option( $k, $v = false ) { return $v; }
	function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
	$inc = dirname( __DIR__ ) . '/local-search-seo/includes/';
	foreach ( array( 'metadata', 'output', 'output-status', 'inspection', 'schema-fields' ) as $module ) {
		require_once $inc . $module . '.php';
	}
	set_error_handler( static function ( $type, $msg, $path, $line ) {
		if ( error_reporting() & $type ) { throw new ErrorException( $msg, 0, $type, $path, $line ); }
	} );
	$user = 7;
	$blog = 2;
	$admin = true;
	$cache = array();
	$now = 1777777777;
	$checks = 0;
	function expect_repeat( $ok, $label ) {
		if ( ! $ok ) { throw new RuntimeException( $label ); }
		++$GLOBALS['checks'];
	}
	$url = home_url( '/testing/?query-7-page=2' );
	$html = '<html><head><title>FixtureTitle</title><meta name="description" content="Private sample">'
		. '<meta name="robots" content="max-image-preview:large"><link rel="canonical" href="' . $url . '"></head><body>Unstored body</body></html>';
	list( $fields, $errors ) = L\inspection_parse( $html, array(), $url, $document );
	expect_repeat( ! $errors && $document instanceof DOMXPath, 'parse anonymous HTML' );
	$fetch = array( 'http_status' => 200, 'body' => $html, 'chain' => array( $url ), 'status' => '未验证', 'cache_state' => 'unknown' );
	$observe = static function ( $values, $response = array(), $profile = 'default', $issues = array() ) use ( $url, $fetch ) {
		return L\public_repeat_sample( $url, $response + $fetch, $values, $profile, $issues );
	};
	$upper = home_url( '/' . rawurlencode( '资料页' ) . '/' );
	$lower = strtolower( $upper );
	$first = L\public_repeat_sample( $lower, array( 'chain' => array( $lower ) ) + $fetch, $fields );
	$now += 2;
	$second = L\public_repeat_sample( $upper, array( 'chain' => array( $upper ) ) + $fetch, $fields );
	expect_repeat( ! $first && ! empty( $second ), 'equivalent percent casing reuses recent observations' );
	expect_repeat( ! $observe( $fields ), 'first visit' );
	expect_repeat( ! $observe( $fields ), 'same second is not independent evidence' );
	$now += 5;
	$pair = $observe( $fields );
	$settings = array( 'external' => array( 'schema' ), 'schema' => true );
	$item = array(
		'id' => 12, 'time' => $now, 'requested_url' => $url, 'standard' => true, 'chain' => array( $url ),
		'preview' => array( 'title' => 'FixtureTitle', 'schema' => '{"@type":"WebPage"}' ),
		'config_signature' => L\output_settings_signature( $settings ), 'owners' => array( 'title' => 'local' ),
		'status' => '未验证', 'observed_html' => true, 'fields' => $fields, 'repeat' => $pair,
	);
	expect_repeat( 'same' === L\public_repeat_state( $item ), 'same observations' );
	expect_repeat( 'uncertain' === L\public_read_state( $item ), 'never mark as verified' );
	expect_repeat( 'same' === L\public_repeat_state( array( 'title' => array( 'count' => 1 ), 'fresh' => false, 'repeat' => $pair ) ), 'same on coverage rows' );
	expect_repeat( '未验证' === L\inspection_comparison( $item )['title']['state'], 'comparison remains unverified' );
	expect_repeat( ! L\output_restore_candidates( array( $item ), $settings ), 'cannot restore responsibility' );
	$before = $cache;
	L\review_public_update( array( $item ) );
	expect_repeat( $cache === $before, 'does not close any history issue' );
	foreach ( array( 'FixtureTitle', 'Private sample', 'Unstored body', 'example.test', 'query-7-page', 'robots: max' ) as $private ) {
		expect_repeat( false === strpos( serialize( $cache ), $private ), 'only digests stored' );
	}
	expect_repeat( ! L\public_repeat_state( array( 'needs_recheck' => true ) + $item ), 'stale local inputs' );
	expect_repeat( ! L\public_repeat_state( array( 'observed_html' => false ) + $item ), 'failed request' );
	$bad = array( 'changed' => array( '<script>' ) ) + $pair;
	expect_repeat( ! L\public_repeat_state( array( 'repeat' => $bad ) + $item ), 'unexpected label' );
	$now += 10;
	foreach ( array( 'desktop', 'mobile' ) as $profile ) { expect_repeat( ! $observe( $fields, array(), $profile ), 'no device mixing' ); }
	++$user;
	expect_repeat( ! $observe( $fields ), 'isolated by user' );
	--$user;
	++$blog;
	expect_repeat( ! $observe( $fields ), 'isolated by blog' );
	--$blog;
	$second = home_url( '/testing/?query-7-page=3' );
	expect_repeat( ! L\public_repeat_sample( $second, array( 'chain' => array( $second ) ) + $fetch, $fields ), 'exact URL including page' );
	$before = $cache;
	$admin = false;
	expect_repeat( ! $observe( $fields ), 'unauthorized' );
	$admin = true;
	foreach ( array( array( 'http_status' => 404 ), array( 'body' => '' ), array( 'chain' => array( $url, $second ) ) ) as $invalid ) {
		expect_repeat( ! $observe( $fields, $invalid ), 'no invalid samples' );
	}
	expect_repeat( ! $observe( $fields, array(), 'default', array( 'Robots 声明超出解析上限，请人工核对。' ) ), 'truncated robots' );
	expect_repeat( ! $observe( array( 'title' => array( array( 'value' => 'a …（展示已截断，解析使用完整字段）' ) ) ) + $fields ), 'truncated title' );
	expect_repeat( ! $observe( array( 'schema' => array( array( 'value' => '{}', 'partial' => 'limit' ) ) ) + $fields ), 'partial schema' );
	expect_repeat( ! $observe( array() ), 'no fields' );
	expect_repeat( $cache === $before, 'invalid samples do not replace baseline' );
	$hit = $observe( $fields, array( 'cache_state' => 'cached' ) );
	expect_repeat( 'same' === L\public_repeat_state( array( 'repeat' => $hit ) + $item ), 'cache hit remains an observation' );
	$now += 40;
	$changed = $fields;
	$changed['X-Robots-Tag'][] = array( 'value' => 'noindex' );
	$changed['title'][] = $fields['title'][0];
	$diff = $observe( $changed );
	expect_repeat( array( 'title', 'X-Robots-Tag' ) === $diff['changed'], 'count and header changes' );
	ob_start();
	L\render_public_repeat( array( 'repeat' => $diff ) + $item );
	$content = ob_get_clean();
	expect_repeat( false !== strpos( $content, '标题、响应头索引指令' ) && false === strpos( $content, '通过' ), 'text describes change, not score' );
	$now += HOUR_IN_SECONDS;
	expect_repeat( ! $observe( $fields ) && ! L\public_repeat_state( $item ), 'old evidence expires' );
	$cache = array();
	for ( $i = 1; $i <= 6000; ++$i ) {
		$test = home_url( '/samples/' . $i . '/' );
		L\public_repeat_sample( $test, array( 'chain' => array( $test ) ) + $fetch, $fields );
	}
	expect_repeat( count( $cache ) <= 64 && max( array_map( 'count', $cache ) ) <= 80, 'bounded per-user storage' );
	echo "Repeat evidence: $checks passed\n";
}
