<?php
/** Offline monitoring tests. All transport, clocks, roles and scheduling are local fixtures. */
namespace LocalSearchSEO {
	function time() { return $GLOBALS['now']; }
	function gethostbynamel( $host ) { return 'site.test' === $host ? array( '93.184.216.34' ) : false; }
	function audit_content_types() { return array( 'post', 'page' ); }
	function audit_screen_url( $args = array() ) { return admin_url( 'admin.php?' . http_build_query( $args ) ); }
	function render_seo_navigation( $key ) {}
	function render_workspace_header( $kind, $title ) { echo $title; }
}
namespace {
	use LocalSearchSEO as L;
	if ( PHP_SAPI !== 'cli' ) { exit( 2 ); }
	define( 'ABSPATH', __DIR__ . '/' );
	define( 'MINUTE_IN_SECONDS', 60 );
	define( 'HOUR_IN_SECONDS', 3600 );
	define( 'LocalSearchSEO\PLUGIN_NAME', 'Sample' );
	$now = 1780000000;
	$checks = $requests = $instance = $events = 0;
	$admin = $manager = $privileged = $nonce = true;
	$cron = $hook = $locked = $scheduled = $schedule_fail = false;
	$options = array();
	$fixture = array();
	class WP_Error {
		public $code;
		public $message;
		public function __construct( $code, $message ) { $this->code = $code; $this->message = $message; }
		public function get_error_message() { return $this->message; }
	}
	class WP_Upgrader {
		public static function create_lock( $key, $seconds ) {
			if ( $GLOBALS['locked'] ) { return false; }
			$GLOBALS['locked'] = true;
			return true;
		}
		public static function release_lock( $key ) { $GLOBALS['locked'] = false; }
	}
	function is_wp_error( $v ) { return $v instanceof WP_Error; }
	function wp_unslash( $v ) { return $v; }
	function wp_hash( $text ) { return substr( hash( 'sha256', $text ), 0, 32 ); }
	function wp_generate_uuid4() { return sprintf( '8059633c-c415-43d1-9e85-%012d', ++$GLOBALS['instance'] ); }
	function absint( $v ) { return abs( (int) $v ); }
	function add_action( ...$args ) { $GLOBALS['hooks'][] = $args[0]; }
	function remove_action( ...$args ) {}
	function check_admin_referer( $key ) { if ( ! $GLOBALS['nonce'] ) { throw new \RuntimeException( 'nonce' ); } }
	function wp_die( $msg, $title, $args ) { throw new \RuntimeException( (string) $args['response'] ); }
	function current_user_can( $cap ) { return $GLOBALS['manager']; }
	function user_can( $user, $cap ) { return 3 === $user && 'manage_options' === $cap && $GLOBALS['privileged']; }
	function get_current_user_id() { return $GLOBALS['manager'] ? 3 : 0; }
	function is_admin() { return $GLOBALS['admin']; }
	function wp_doing_cron() { return $GLOBALS['cron']; }
	function doing_action( $action ) { return $GLOBALS['hook'] && L\MONITOR_HOOK === $action; }
	function wp_next_scheduled( $hook ) { return $GLOBALS['scheduled']; }
	function wp_schedule_event( $ts, $freq, $hook ) {
		if ( $GLOBALS['schedule_fail'] || 'hourly' !== $freq || $hook !== L\MONITOR_HOOK ) { return false; }
		++$GLOBALS['events'];
		$GLOBALS['scheduled'] = $ts;
		return true;
	}
	function wp_unschedule_hook( $hook ) { $GLOBALS['scheduled'] = false; }
	function get_option( $name, $default = false ) { return $GLOBALS['options'][ $name ] ?? $default; }
	function update_option( $name, $value, $autoload ) {
		if ( L\MONITOR_OPTION !== $name || $autoload || ! empty( $GLOBALS['fail_write'] ) ) { return false; }
		$GLOBALS['options'][ $name ] = $value;
		return true;
	}
	function delete_option( $name ) { unset( $GLOBALS['options'][ $name ] ); }
	function home_url( $path = '/' ) { return 'https://site.test' . $path; }
	function admin_url( $path ) { return home_url( '/wp-admin/' . $path ); }
	function get_permalink( $id ) { return $GLOBALS['urls'][ $id ] ?? home_url( '/page-' . $id . '/' ); }
	function get_post_type( $id ) { return 22 === $id ? 'layout' : 'post'; }
	function get_post( $id ) { return $id > 99 ? null : (object) array( 'ID' => $id, 'post_type' => get_post_type( $id ), 'post_status' => 23 === $id ? 'draft' : 'publish', 'post_password' => 21 === $id ? 'hidden' : '' ); }
	function get_post_types() { return array( 'post' => 'post', 'page' => 'page' ); }
	function is_post_publicly_viewable( $post ) { return true; }
	function wp_parse_url( $v, $part = -1 ) { return parse_url( $v, $part ); }
	function is_multisite() { return false; }
	function get_current_blog_id() { return $GLOBALS['site'] ?? 1; }
	function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
	function wp_html_excerpt( $s, $cap, $more ) { return mb_substr( strip_tags( $s ), 0, $cap ); }
	function esc_url_raw( $s, $schemes ) { return $s; }
	function esc_html( $s ) { return htmlspecialchars( $s, ENT_QUOTES, 'UTF-8' ); }
	function esc_url( $s ) { return esc_html( $s ); }
	function esc_attr( $s ) { return esc_html( $s ); }
	function wp_nonce_field( $key ) { echo 'nonce'; }
	function wp_date( $fmt, $when ) { return gmdate( $fmt, $when ); }
	function get_the_title( $id ) { return '<img onload=alert(1)>'; }
	function get_edit_post_link( $id, $context = '' ) { return admin_url( 'edit.php?id=' . $id ); }
	function add_query_arg( $a, $b ) { return $b . '?' . http_build_query( $a ); }
	function sanitize_text_field( $v ) { return trim( strip_tags( $v ) ); }
	function sanitize_textarea_field( $v ) { return trim( strip_tags( $v ) ); }
	function sanitize_key( $v ) { return strtolower( $v ); }
	function wp_remote_retrieve_header( $resp, $key ) { return $resp['headers'][ $key ] ?? ''; }
	function wp_remote_retrieve_response_code( $resp ) { return $resp['status'] ?? 200; }
	function wp_remote_retrieve_body( $resp ) { return $resp['body'] ?? ''; }
	function wp_safe_remote_get( $url, $args ) {
		++$GLOBALS['requests'];
		$GLOBALS['transport'] = compact( 'url', 'args' );
		if ( is_wp_error( $GLOBALS['fixture'] ) ) { return $GLOBALS['fixture']; }
		$page = $GLOBALS['fixture'];
		if ( ! empty( $page['receipt'] ) && ! empty( $args['headers']['X-LLQ-Observe'] ) ) {
			$ticket = substr( $args['headers']['X-LLQ-Observe'], 0, 47 );
			$proof = L\render_digest( wp_parse_url( $url, PHP_URL_PATH ), $ticket, 'answer' );
			$page['body'] = str_replace( '</head>', '<!--llq-observe:' . $proof . '--></head>', $page['body'] );
		}
		return $page;
	}
	function check_monitor( $test, $reason ) {
		if ( ! $test ) { throw new \RuntimeException( 'Failed ' . $reason ); }
		++$GLOBALS['checks'];
	}
	function fixture_page( $extra = '', $custom = array() ) {
		return array(
			'http_status' => 200, 'chain' => array( get_permalink( 1 ) ), 'status' => '已验证', 'cache_state' => 'fresh',
			'headers' => $custom + array( 'content-type' => 'text/html', 'x-cache' => 'MISS' ),
			'body' => '<html><head><title>Original title</title><meta name="description" content="Original description"><link rel="canonical" href="' . get_permalink( 1 ) . '">' . $extra . '</head><body>PRIVATE BODY</body></html>',
		);
	}
	function run_monitor( $cmd, $input = '', $ok = true ) { return L\monitor_run( $cmd, L\monitor_stamp( L\monitor_state() ), $input, $ok ); }
	set_error_handler( static function ( $type, $msg, $path, $line ) {
		if ( error_reporting() & $type ) { throw new \ErrorException( $msg, 0, $type, $path, $line ); }
	} );
	$inc = dirname( __DIR__ ) . '/local-search-seo/includes/';
	foreach ( array( 'metadata', 'maintenance', 'monitor', 'monitor-sample' ) as $unit ) { require_once $inc . $unit . '.php'; }
	L\register_monitor();
	check_monitor( in_array( L\MONITOR_HOOK, $hooks, true ) && in_array( 'admin_post_llq_monitor', $hooks, true ), 'cron and admin hooks' );
	check_monitor( ! in_array( 'admin_post_nopriv_llq_monitor', $hooks, true ) && ! in_array( 'wp_ajax_nopriv_llq_monitor', $hooks, true ), 'no anonymous endpoint' );
	L\monitor_activate();
	L\monitor_tick();
	check_monitor( ! $scheduled && ! $requests && ! $options, 'disabled by default' );
	foreach ( array( '', '21', '22', '23', '100', '001', '1;2', '-1', '1,1', '1.0', implode( ',', range( 1, 13 ) ), 'https://site.test/', '999999999999999999999999' ) as $bad ) {
		check_monitor( ! L\monitor_targets( $bad ), 'refuse ' . $bad );
	}
	$urls[1] = 'https://unrelated.invalid/';
	check_monitor( ! L\monitor_targets( '1' ), 'no external host' );
	$urls[1] = admin_url( 'admin.php' );
	check_monitor( ! L\monitor_targets( '1' ), 'no backend' );
	unset( $urls[1] );
	$options['show_on_front'] = 'page';
	$options['page_on_front'] = 21;
	check_monitor( ! L\monitor_targets( '0' ), 'protected static front' );
	$options['page_on_front'] = 1;
	$urls[1] = home_url();
	check_monitor( ! L\monitor_targets( '0,1' ), 'no front alias' );
	unset( $urls[1] );
	$options = array();
	check_monitor( array( 0, 2, 3 ) === L\monitor_targets( '0，2、3' ), 'targets' );
	foreach ( array( 'permission', 'nonce', 'method', 'operation' ) as $case ) {
		$manager = 'permission' !== $case;
		$nonce = 'nonce' !== $case;
		$_SERVER['REQUEST_METHOD'] = 'method' === $case ? 'GET' : 'POST';
		$_POST = array( 'operation' => 'scheduled' );
		try { L\monitor_submit(); check_monitor( false, 'denial ' . $case ); }
		catch ( \RuntimeException $e ) { check_monitor( ( 'nonce' === $case ? 'nonce' : ( 'operation' === $case ? '400' : '403' ) ) === $e->getMessage(), $case ); }
	}
	check_monitor( is_wp_error( run_monitor( 'enable', '0,1', false ) ) && ! $scheduled, 'requires confirmation' );
	$schedule_fail = true;
	check_monitor( is_wp_error( run_monitor( 'enable', '0,1' ) ) && ! $scheduled, 'scheduler failure' );
	$schedule_fail = false;
	$fail_write = true;
	check_monitor( is_wp_error( run_monitor( 'enable', '0,1' ) ) && ! $scheduled, 'failed storage unschedules' );
	$fail_write = false;
	$old = L\monitor_stamp( L\monitor_state() );
	check_monitor( true === run_monitor( 'enable', '1,2' ) && $scheduled > $now, 'enable' );
	$initial = L\monitor_state();
	check_monitor( ! $requests && 2 === $events, 'enable never fetches' );
	L\monitor_activate();
	check_monitor( 2 === $events, 'idempotent schedule' );
	check_monitor( is_wp_error( L\monitor_run( 'pause', $old ) ) && L\monitor_state()['running'], 'stale stamp' );
	$locked = true;
	check_monitor( is_wp_error( run_monitor( 'check', '1' ) ) && ! $requests, 'busy' );
	$locked = false;
	$manager = false;
	check_monitor( ! L\monitor_permits_receipt( get_permalink( 1 ) ) && is_wp_error( run_monitor( 'check', '1' ) ), 'blocked on frontend' );
	$cron = true;
	check_monitor( ! L\monitor_permits_receipt( get_permalink( 1 ) ), 'wrong cron hook' );
	$hook = true;
	check_monitor( L\monitor_permits_receipt( get_permalink( 1 ) ) && ! L\monitor_permits_receipt( get_permalink( 2 ) ), 'only current target' );
	if ( function_exists( 'curl_init' ) && defined( 'CURLOPT_RESOLVE' ) ) {
		$fixture = fixture_page( '', array( 'x-cache' => '' ) );
		$fixture['receipt'] = true;
		$fixture['status'] = 200;
		L\monitor_tick();
		check_monitor( 1 === $requests && get_permalink( 1 ) === $transport['url'], 'one target per tick' );
		$args = $transport['args'];
		check_monitor( empty( $args['cookies'] ) && $args['timeout'] <= 4 && 0 === $args['redirection'] && 1048577 === $args['limit_response_size'], 'anonymous bounded request' );
		check_monitor( ! empty( $args['headers']['X-LLQ-Observe'] ) && ! empty( $args['headers']['X-LLQ-Link-Check'] ), 'receipt and excluded 404' );
		check_monitor( 'stable' === L\monitor_state()['pages'][1]['status'] && 1 === L\monitor_state()['cursor'], 'baseline after receipt' );
		$fixture = array( 'status' => 302, 'headers' => array( 'location' => get_permalink( 1 ) ) );
		L\monitor_tick();
		check_monitor( 2 === $requests && get_permalink( 2 ) === $transport['url'] && 'failed' === L\monitor_state()['pages'][2]['status'], 'redirect never followed' );
		$fixture = new WP_Error( 'network', 'offline' );
		L\monitor_tick();
		check_monitor( 3 === $requests && 'failed' === L\monitor_state()['pages'][1]['status'], 'fetch failure' );
		$manager = true;
		$fixture = fixture_page( '<meta name="robots" content="noindex">' );
		$fixture['status'] = 200;
		check_monitor( true === run_monitor( 'check', '1' ) && 'changed' === L\monitor_state()['pages'][1]['status'], 'manual check' );
		check_monitor( is_wp_error( run_monitor( 'accept', '1', false ) ), 'do not accept silently' );
		check_monitor( true === run_monitor( 'accept', '1' ) && 'known' === L\monitor_state()['pages'][1]['status'], 'accepted not green' );
		$fixture = fixture_page( '', array( 'age' => '30' ) );
		$fixture['status'] = 200;
		run_monitor( 'check', '1' );
		check_monitor( 'uncertain' === L\monitor_state()['pages'][1]['status'] && is_wp_error( run_monitor( 'accept', '1' ) ), 'uncertain cannot advance' );
		check_monitor( ! strpos( serialize( L\monitor_state() ), 'PRIVATE BODY' ), 'no body retention' );
		ob_start();
		L\render_monitor();
		$ui = ob_get_clean();
		check_monitor( false !== strpos( $ui, '时效未验证' ) && false === strpos( $ui, '<img onload=' ), 'escaped panel' );
	} else { echo "SKIP: cURL required for transport checks\n"; }
	$manager = false;
	$privileged = false;
	$prior = $requests;
	L\monitor_tick();
	check_monitor( ! $scheduled && $prior === $requests, 'permission revoked' );
	$manager = $privileged = true;
	$cron = $hook = false;
	run_monitor( 'enable', '1,2' );
	check_monitor( is_wp_error( run_monitor( 'check', '3' ) ) && $prior === $requests, 'manual only selected' );
	check_monitor( true === run_monitor( 'pause' ) && ! $scheduled && ! L\monitor_state()['running'], 'paused' );
	L\monitor_activate();
	check_monitor( ! $scheduled, 'no implicit restart' );
	$first = L\monitor_extract( get_permalink( 1 ), fixture_page() );
	$base = L\monitor_compare( array(), $first );
	check_monitor( 'stable' === $base['status'] && $base['base'] === $first, 'first trusted copy' );
	$now += 2;
	foreach ( array( 'title' => 'Original title', 'description' => 'Original description', 'canonical' => get_permalink( 1 ) ) as $field => $before ) {
		$page = fixture_page();
		$page['body'] = str_replace( $before, 'canonical' === $field ? get_permalink( 3 ) : 'New', $page['body'] );
		$test = L\monitor_compare( $base, L\monitor_extract( get_permalink( 1 ), $page ) );
		check_monitor( 'changed' === $test['status'] && in_array( L\monitor_labels()[$field], $test['changes'], true ) && $base['base'] === $test['base'], 'field ' . $field );
	}
	foreach ( array(
		'<title>More</title>' => '标题重复',
		'<meta name="description" content="more">' => '描述重复',
		'<link rel="canonical" href="/elsewhere/">' => '规范网址重复',
		'<meta name="robots" content="none">' => '禁止索引',
		'<meta name="robots" content="index"><meta name="robots" content="noindex">' => '指令冲突',
		'<meta name="baiduspider" content="noindex">' => '部分爬虫',
	) as $fragment => $reason ) {
		$o = L\monitor_extract( get_permalink( 1 ), fixture_page( $fragment ) );
		check_monitor( false !== strpos( implode( ',', $o['issues'] ), $reason ) && 'attention' === L\monitor_compare( array(), $o )['status'], $reason );
	}
	$blocked = L\monitor_extract( get_permalink( 1 ), fixture_page( '', array( 'x-robots-tag' => array( 'noindex' ) ) ) );
	check_monitor( in_array( 'X-Robots-Tag', L\monitor_compare( $base, $blocked )['changes'], true ) && $blocked['issues'], 'noindex header' );
	$bad = fixture_page();
	$bad['body'] = '<html><head><meta charset="utf-8"></head><body>OK</body></html>';
	$missing = L\monitor_extract( get_permalink( 1 ), $bad );
	check_monitor( 3 === count( $missing['issues'] ), 'core missing tags only' );
	$stale = L\monitor_compare( $base, array( 'verified' => false ) + $blocked );
	check_monitor( $stale['base'] === $first && 'uncertain' === $stale['status'] && ! L\monitor_accept( $stale, 1 ), 'do not overwrite baseline' );
	$unverified = L\monitor_extract( get_permalink( 1 ), array( 'cache_state' => 'unknown' ) + fixture_page() );
	check_monitor( ! $unverified['verified'] && ! L\monitor_compare( array(), $unverified )['base'], 'uncertain first copy' );
	$changed = L\monitor_compare( $base, $blocked );
		$following = L\monitor_compare( $changed, $unverified );
	check_monitor( 'uncertain' === $following['status'] && ! empty( $following['pending'] ), 'unverified cannot resolve a change' );
	check_monitor( ! empty( L\monitor_compare( $following, $unverified )['pending'] ), 'keep pending through repeated failures' );
	check_monitor( empty( L\monitor_compare( $following, $first )['pending'] ), 'verified response replaces pending status' );
	$now += HOUR_IN_SECONDS;
	check_monitor( ! L\monitor_accept( $changed, 1 ), 'old proof' );
	$many = $initial;
	for ( $n = 0; $n < 30; ++$n ) {
		$many = L\monitor_record( $many, 1, $n % 2 ? $changed : $base );
	}
	check_monitor( 24 === count( $many['events'] ), 'bounded records' );
	check_monitor( count( L\monitor_record( $many, 1, $base )['events'] ) === count( $many['events'] ), 'history bounded even after repeating' );
	$options[L\MONITOR_OPTION] = $many;
	run_monitor( 'enable', '2' );
	check_monitor( ! L\monitor_state()['events'] && ! L\monitor_state()['pages'], 'removed targets pruned' );
	L\monitor_deactivate();
	check_monitor( ! $scheduled, 'deactivation' );
	L\monitor_activate();
	check_monitor( (bool) $scheduled, 'activation restores opt-in' );
	L\monitor_uninstall( false );
	check_monitor( ! $scheduled && L\monitor_state()['targets'] && ! L\monitor_state()['running'], 'uninstall keep' );
	check_monitor( is_wp_error( run_monitor( 'clear', '', false ) ) && true === run_monitor( 'clear' ) && ! L\monitor_state()['targets'], 'clear confirmation' );
	run_monitor( 'enable', '0' );
	L\monitor_uninstall( true );
	check_monitor( ! $scheduled && empty( $options ), 'uninstall purge only monitor data' );
	echo "Page monitoring: $checks passed\n";
}
