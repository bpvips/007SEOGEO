<?php
// Offline protocol and integrity tests. No network or WordPress database.
use LocalSearchSEO\Updates as U;

if ( 'cli' !== PHP_SAPI ) {
	exit;
}
define( 'ABSPATH', __DIR__ );
define( 'LocalSearchSEO\PLUGIN_VERSION', '1.9.8' );
define( 'LocalSearchSEO\PLUGIN_NAME', 'Test' );
define( 'KB_IN_BYTES', 1024 );
define( 'MB_IN_BYTES', 1048576 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
require dirname( __DIR__ ) . '/local-search-seo/includes/updates.php';

class WP_Error {
	public $code;
	function __construct( $code, $message ) { $this->code = $code; }
}
function wp_unslash( $value ) { return $value; }
function is_wp_error( $result ) { return $result instanceof WP_Error; }
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
function esc_html( $s ) { return htmlspecialchars( $s ); }
function get_site_transient( $k ) { return $GLOBALS['cache'][ $k ] ?? false; }
function set_site_transient( $k, $value, $ttl = 0 ) { $GLOBALS['cache'][ $k ] = $value; }
function wp_doing_cron() { return ! empty( $GLOBALS['in_cron'] ); }
function current_user_can( $cap ) { return 'update_plugins' === $cap && ! empty( $GLOBALS['can_update'] ); }
function add_action( $hook, $callback, $priority = 10 ) { $GLOBALS['actions'][ $hook ] = $callback; }
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['filters'][ $hook ] = $callback; }
function check_admin_referer( $action ) {
	if ( 'llq_check_update' !== $action || empty( $GLOBALS['nonce_valid'] ) ) { throw new RuntimeException( 'bad nonce' ); }
}
function wp_die( $message, $title, $args ) { throw new RuntimeException( 'denied', $args['response'] ); }
function network_admin_url( $page ) { return $page; }
function add_query_arg( $key, $value, $url ) { return $url . '?' . $key . '=' . $value; }
function wp_safe_redirect( $url ) { throw new RuntimeException( $url ); }
function wp_remote_retrieve_response_code( $r ) { return $r['status']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
function wp_tempnam( $name ) { return tempnam( sys_get_temp_dir(), 'llq' ); }
function wp_delete_file( $name ) { unlink( $name ); }
function is_php_version_compatible( $version ) { return version_compare( '7.4', $version, '>=' ); }
function is_wp_version_compatible( $version ) { return version_compare( '6.8', $version, '>=' ); }
function trailingslashit( $path ) { return rtrim( $path, '/' ) . '/'; }
function check_update_probe( $ok, $name ) {
	if ( ! $ok ) {
		throw new RuntimeException( $name );
	}
	++$GLOBALS['passed'];
}
function wp_safe_remote_get( $url, $args ) {
	global $calls, $status, $fixture, $bytes, $temp;
	++$calls;
	if ( U\API === $url ) {
		return array( 'status' => $status, 'body' => json_encode( $fixture ) );
	}
	check_update_probe( U\package_url( '1.9.9' ) === $url, 'download URL' );
	$temp = $args['filename'];
	file_put_contents( $temp, $bytes );
	return array( 'status' => $status );
}

$passed  = 0;
$calls   = 0;
$status  = 200;
$bytes   = 'sample';
$fixture = array(
	'tag_name'   => 'v1.9.9',
	'draft'      => false,
	'prerelease' => false,
	'body'       => "Requires PHP: 7.4\r\nRequires WordPress: 6.8\n<script>sample</script>",
	'assets'     => array(
		array(
			'name'                 => '007SEOGEO-1.9.9.zip',
			'browser_download_url' => 'https://github.com/bpvips/007SEOGEO/releases/download/v1.9.9/007SEOGEO-1.9.9.zip',
			'state'                => 'uploaded',
			'size'                 => strlen( $bytes ),
			'digest'               => 'sha256:' . hash( 'sha256', $bytes ),
		),
	),
);
foreach ( array( null, array(), array( 'draft' => true ), array( 'prerelease' => true ), array( 'tag_name' => 'v1.9.9-beta' ), array( 'assets' => array() ) ) as $case ) {
	check_update_probe( ! U\parse_release( $case ? $case + $fixture : $case ), 'invalid release' );
}
foreach ( array( 'state' => 'new', 'name' => 'source.zip', 'browser_download_url' => 'https://example.invalid/plugin.zip', 'digest' => 'sha256:', 'size' => 0 ) as $key => $value ) {
	$bad = $fixture;
	$bad['assets'][0][ $key ] = $value;
	check_update_probe( ! U\parse_release( $bad ), 'reject asset ' . $key );
}
$data = array( 'UpdateURI' => U\REPO );
U\register( U\FILE );
check_update_probe( is_callable( $actions['wp_update_plugins'] ) && is_callable( $actions['load-update-core.php'] ), 'native refresh hooks' );
check_update_probe( 'other' === U\offer( 'other', $data, 'other/other.php' ) && 0 === $calls, 'unrelated GitHub plugin' );
check_update_probe( false === U\offer( false, array(), U\FILE ) && 0 === $calls, 'foreign update URI' );
$pagenow = 'plugins.php';
$can_update = true;
foreach ( array( 'plugins.php', 'index.php', 'edit.php', 'update-core.php', 'admin-ajax.php' ) as $pagenow ) {
	check_update_probe( false === U\offer( false, $data, U\FILE ) && 0 === $calls, 'cold admin: ' . $pagenow );
}
$actions['wp_update_plugins']();
$actions['load-update-core.php']();
check_update_probe( 0 === $calls && empty( $cache ), 'no network or cache writes on ordinary requests' );
$in_cron = true;
$offer = U\offer( false, $data, U\FILE );
check_update_probe( '1.9.9' === $offer['new_version'] && '6.8' === $offer['requires'] && '7.4' === $offer['requires_php'], 'offer' );
$actions['wp_update_plugins']();
$in_cron = false;
check_update_probe( 1 === $calls && $offer === U\offer( false, $data, U\FILE ), 'cron, hook and warm admin share one fetch' );
unset( $cache[ U\CACHE ] );
check_update_probe( 1 === $calls && $offer === U\offer( false, $data, U\FILE ) && 1 === $calls, 'retain valid update after expiry' );
$cache['update_plugins']->response[ U\FILE ]->package = 'https://example.invalid/unrelated.zip';
check_update_probe( false === U\offer( false, $data, U\FILE ) && 1 === $calls, 'ignore stale third-party package' );
$cache[ U\CACHE ] = U\parse_release( $fixture );
$details = U\details( false, 'plugin_information', (object) array( 'slug' => U\SLUG ) );
check_update_probe( false === strpos( $details->sections['changelog'], '<script>' ) && 1 === $calls, 'safe cached details' );
check_update_probe( false === U\details( false, 'query_plugins', (object) array() ), 'other plugin APIs' );

$extra = array( 'plugin' => U\FILE, 'type' => 'plugin', 'action' => 'update' );
$cache['update_plugins'] = (object) array( 'response' => array( U\FILE => (object) $offer ) );
check_update_probe( false === U\download( false, 'other', null, array() ), 'other download' );
check_update_probe( is_wp_error( U\download( false, 'https://example.invalid/plugin.zip', null, $extra ) ) && 1 === $calls, 'unexpected package' );
$path = U\download( false, $offer['package'], null, $extra );
check_update_probe( is_string( $path ) && file_get_contents( $path ) === $bytes, 'correct hash' );
unlink( $path );
$bytes = 'edited';
check_update_probe( 'llq_integrity' === U\download( false, $offer['package'], null, $extra )->code && ! file_exists( $temp ), 'altered bytes and cleanup' );
$ajax = array( 'plugin' => U\FILE, 'temp_backup' => array( 'slug' => U\SLUG ) );
check_update_probe( 'llq_integrity' === U\download( false, $offer['package'], null, $ajax )->code && ! file_exists( $temp ), 'AJAX bulk upgrade rejects changed digest' );
check_update_probe( ! U\our_upgrade( array( 'type' => 'plugin', 'action' => 'install' ) ), 'manual upload' );
check_update_probe( ! U\our_upgrade( array( 'action' => 'install' ) + $ajax ), 'explicit install action' );
$cache[ U\CACHE ]['requires_php'] = '9.0';
check_update_probe( 'llq_incompatible' === U\download( false, $offer['package'], null, $extra )->code, 'incompatible update' );
$cache[ U\CACHE ]['version'] = '1.9.8';
check_update_probe( is_wp_error( U\download( false, U\package_url( '1.9.8' ), null, $extra ) ), 'stale package' );
$wp_filesystem = new class {
	function is_file( $entry ) { return true; }
	function get_contents( $entry ) { return " * Plugin Name: Example\n * Version: 1.9.9\n * Update URI: " . U\REPO . "\n * Requires PHP: 7.4\n * Requires at least: 6.8\n"; }
};
check_update_probe( 'local-search-seo/' === U\validate_source( 'local-search-seo/', '', null, $extra ), 'plugin root' );
check_update_probe( is_wp_error( U\validate_source( '007SEOGEO-main/', '', null, $extra ) ), 'reject repository archive' );
check_update_probe( is_wp_error( U\validate_source( '007SEOGEO-main/', '', null, $ajax ) ), 'AJAX rejects wrong root' );
$status = 403;
check_update_probe( ! U\latest( true ) && ! U\latest(), 'failed refresh and cooldown' );
$before = $calls;
$in_cron = true;
$actions['wp_update_plugins']();
check_update_probe( $before === $calls, 'negative cache prevents duplicate scheduled requests' );
$status = 200;
unset( $cache[ U\CACHE ] );
$cache['update_plugins'] = (object) array( 'last_checked' => 123, 'response' => array( 'another' => true ) );
$actions['wp_update_plugins']();
check_update_probe( $before + 1 === $calls && 123 === $cache['update_plugins']->last_checked
	&& $cache['update_plugins']->response['another'] && '1.9.9' === $cache['update_plugins']->response[ U\FILE ]->new_version, 'native cron fills a missing offer without touching peers' );
$in_cron = false;
$before = $calls;
$_GET['force-check'] = '1';
$pagenow = 'update-core.php';
$can_update = false;
$actions['load-update-core.php']();
check_update_probe( $before === $calls, 'core refresh needs capability' );
$can_update = true;
$pagenow = 'plugins.php';
U\offer( false, $data, U\FILE );
check_update_probe( $before === $calls, 'unrelated query does not force a check' );
$pagenow = 'update-core.php';
U\offer( false, $data, U\FILE );
$actions['load-update-core.php']();
check_update_probe( $before + 1 === $calls, 'core force-check bypasses cache exactly once' );
unset( $_GET['force-check'] );
$pagenow = 'admin-post.php';
$before = $calls;
foreach ( array( 'denied', 'bad nonce', 'plugins.php?llq_update=available' ) as $expected ) {
	$can_update = 'denied' !== $expected;
	$nonce_valid = 'bad nonce' !== $expected;
	try {
		$actions['admin_post_llq_check_update']();
	} catch ( RuntimeException $error ) {
		check_update_probe( $expected === $error->getMessage() && $before + ( $can_update && $nonce_valid ? 1 : 0 ) === $calls, 'manual refresh ' . $expected );
	}
}
$bytes = 'sample';
unset( $cache[ U\CACHE ] );
$before = $calls;
$path = U\download( false, $offer['package'], null, $ajax );
check_update_probe( $before + 2 === $calls && is_string( $path ) && $bytes === file_get_contents( $path ), 'cold AJAX download refreshes and verifies digest' );
unlink( $path );
define( 'WP_CLI', true );
unset( $cache[ U\CACHE ] );
$before = $calls;
check_update_probe( $offer === U\offer( false, $data, U\FILE ) && $before + 1 === $calls, 'WP-CLI can refresh' );
echo "Update probes: $passed passed\n";
