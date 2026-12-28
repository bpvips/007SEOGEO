<?php
/** Offline checks for private recommendation history and field-level verification. */
namespace LocalSearchSEO {
	function meta_value( $id, $field ) { return $GLOBALS['values'][ $field ] ?? ''; }
	function audit_content_types() { return array( 'post' ); }
	function route_public_post( $id ) { return true; }
	function review_input_signature( $item ) { return 'current'; }
	function inspection_title_sample( $id ) { return $GLOBALS['sample']; }
	function inspection_url( $args ) { return 'inspect/' . $args['ids']; }
}

namespace {
	use LocalSearchSEO\AI as AI;
	if ( PHP_SAPI !== 'cli' ) { exit; }
	define( 'ABSPATH', __DIR__ );
	define( 'HOUR_IN_SECONDS', 3600 );
	define( 'DAY_IN_SECONDS', 86400 );
	require __DIR__ . '/../local-search-seo/includes/ai-connection.php';
	require __DIR__ . '/../local-search-seo/includes/ai-analysis.php';
	class WP_Post {
		public $ID = 17, $post_status = 'publish', $post_type = 'post', $post_password = '';
	}
	class WP_Error {
		public $code;
		function __construct( $code, $message ) { $this->code = $code; }
	}
	function wp_salt( $k ) { return 'local fixture'; }
	function wp_generate_uuid4() { return 'event-' . ++$GLOBALS['sequence']; }
	function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
	function get_current_blog_id() { return $GLOBALS['site']; }
	function get_current_user_id() { return $GLOBALS['actor']; }
	function get_option( $k, $default = false ) { return $GLOBALS['config']; }
	function is_ssl() { return true; }
	function wp_parse_url( $url, $part ) { return parse_url( $url, $part ); }
	function admin_url( $path = '' ) { return 'https://acme.invalid/' . $path; }
	function get_permalink( $id ) { return 'https://acme.invalid/story/'; }
	function wp_date( $fmt, $t = 0 ) { return gmdate( $fmt, $t ); }
	function current_user_can() { return $GLOBALS['allowed']; }
	function get_post( $id ) { return new WP_Post(); }
	function get_transient( $k ) { return $GLOBALS['cache'][ $k ] ?? false; }
	function set_transient( $k, $v, $ttl ) {
		if ( 30 * DAY_IN_SECONDS !== $ttl ) { throw new Exception( 'TTL' ); }
		$GLOBALS['cache'][ $k ] = $v;
		return true;
	}
	function expect_history( $condition, $why ) {
		if ( ! $condition ) { throw new Exception( $why ); }
		++$GLOBALS['count'];
	}
	$site = 1;
	$actor = 2;
	$count = $sequence = 0;
	$allowed = true;
	$config = array( 'enabled' => true, 'secret' => 'fixture', 'model' => 'fixture', 'features' => array( 'title', 'links', 'overlap' ) );
	$values = array( 'title' => 'New title' );
	$cache = array();
	$rows = array( array( 'linked' => true ), array( 'linked' => false ), array( 'linked' => false ) );
	foreach ( array( '', '0', '2,2', '7', '4', '1', '2,1,0', '1x', '1.1' ) as $bad ) {
		expect_history( AI\selected_candidates( $rows, $bad, true ) instanceof WP_Error, 'rejected positions: ' . $bad );
	}
	expect_history( AI\selected_candidates( $rows, '1', false ) === array( $rows[0] ), 'linked comparison' );
	expect_history( AI\selected_candidates( $rows, '3,1', true ) === array( $rows[2], $rows[0] ), 'preserve selection order' );
	$sample = array( 'id' => 17, 'time' => time(), 'standard' => true, 'status' => '已验证', 'chain' => array( get_permalink( 17 ) ), 'fields' => array( 'title' => array( array( 'value' => 'New title' ) ) ) );
	$saved = array( 'value' => 'New title', 'time' => time() - 10 );
	$state = static function ( $s, $current = 'New title', $key = 'title' ) use ( $saved ) {
		return AI\adoption_state( $key, $saved, $current, $s, 17, get_permalink( 17 ) );
	};
	expect_history( '公开实测一致' === $state( $sample ), 'match after saving' );
	expect_history( '已保存 · 待复检' === $state( null ), 'absent' );
	expect_history( '已保存 · 待复检' === $state( array( 'time' => $saved['time'] ) + $sample ), 'sampling before save' );
	expect_history( '已保存 · 待复检' === $state( array( 'id' => 18 ) + $sample ), 'object isolation' );
	expect_history( '已保存，后续已变更' === $state( $sample, 'Edited again' ), 'human override' );
	expect_history( '已保存 · 站内字段' === $state( $sample, 'New title', 'focus' ), 'internal field' );
	foreach ( array( 'status' => '未验证', 'needs_recheck' => true, 'chain' => array( 'https://acme.invalid/other/' ), 'standard' => false ) as $k => $v ) {
		expect_history( '已保存 · 实测未验证' === $state( array( $k => $v ) + $sample ), $k );
	}
	foreach ( array( '公开字段缺失' => array(), '公开字段重复' => array( array(), array() ), '公开实测不同' => array( array( 'value' => 'Other' ) ) ) as $label => $entries ) {
		expect_history( $label === $state( array( 'fields' => array( 'title' => $entries ) ) + $sample ), $label );
	}
	if ( function_exists( 'sodium_crypto_secretbox' ) ) {
		$result = array( 'cached' => false, 'tokens' => 123, 'results' => array(
			'title' => array( 'New title' ), 'diagnosis' => array( array( 'issue' => 'Clarify', 'quote' => 'omit-body' ) ),
		) );
		for ( $i = 0; $i < 10; $i++ ) { $ref = AI\record_analysis( 17, 'v' . $i, 0, $result ); }
		expect_history( count( AI\history_rows( 17 ) ) === 8, 'bounded history' );
		expect_history( false === strpos( reset( $cache ), 'New title' ), 'encrypted data' );
		expect_history( false === strpos( json_encode( AI\history_rows( 17 ) ), 'omit-body' ), 'does not retain quotes' );
		expect_history( $ref === AI\record_analysis( 17, 'v9', 0, array( 'cached' => true ) + $result ) && 10 === $sequence, 'cache hit reuses event' );
		$actor++;
		expect_history( ! AI\history_rows( 17 ), 'administrator isolation' );
		$actor--;
		$site++;
		expect_history( ! AI\history_rows( 17 ), 'site isolation' );
		$site--;
		$old = array( 'title' => 'Earlier' );
		$mail = array( 'title' => $ref );
		$allowed = false;
		AI\record_adoption( 17, $mail, $old );
		$allowed = true;
		AI\record_adoption( 17, $mail, $values );
		AI\record_adoption( 17, array( 'title' => 'invalid' ), $old );
		expect_history( ! AI\history_rows( 17 )[ $ref ]['saved'], 'requires permission, change and valid ID' );
		$values['title'] = 'Manual';
		AI\record_adoption( 17, $mail, $old );
		expect_history( ! AI\history_rows( 17 )[ $ref ]['saved'], 'manual save does not match' );
		$values['title'] = 'New title';
		AI\record_adoption( 17, $mail, $old );
		expect_history( AI\history_rows( 17 )[ $ref ]['saved']['title']['value'] === 'New title', 'confirmed editor save' );
		$sample['time'] = time() + 2;
		foreach ( array( null, 'stale' ) as $digest ) {
			$sample['input_signature'] = $digest;
			$report = AI\history_summary( new WP_Post() );
			expect_history( $report['entries'][0]['details'][0]['state'] === '已保存 · 待复检', 'unknown or changed page signature' );
		}
		$sample['input_signature'] = 'current';
		$report = AI\history_summary( new WP_Post() );
		expect_history( $report['entries'][0]['details'][0]['state'] === '公开实测一致' && $report['url'] === 'inspect/17', 'associate post-save sample' );
		$events = AI\history_rows( 17 );
		$events[ $ref ]['time'] = time() - 31 * DAY_IN_SECONDS;
		AI\store_history( 17, $events );
		expect_history( ! isset( AI\history_rows( 17 )[ $ref ] ), 'expiry' );
	} else {
		echo "SKIP: run with sodium or WordPress sodium_compat to verify history storage\n";
	}
	echo "AI history: $count passed\n";
}
