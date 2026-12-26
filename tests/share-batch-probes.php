<?php
// The HTTP and storage fixtures below never call the network or an installed site.
if ( PHP_SAPI !== 'cli' ) { exit( 2 ); }
use LocalSearchSEO as S;
define( 'ABSPATH', __DIR__ );
define( 'LocalSearchSEO\PLUGIN_NAME', 'Probe' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
$root = dirname( __DIR__ ) . '/local-search-seo/includes/';
require $root . 'share-cards.php';
require $root . 'share-admin.php';
require $root . 'share-group.php';

class WP_Error {
	public $message;
	function __construct( $code, $message ) { $this->message = $message; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function wp_generate_uuid4() { static $n = 0; return sprintf( '00000000-0000-4000-a000-%012d', ++$n ); }
function get_current_user_id() { return $GLOBALS['actor'] ?? 1; }
function get_current_blog_id() { return 2; }
function get_stylesheet() { return 'fixture'; }
function is_multisite() { return false; }
function wp_slash( $v ) { return $v; }
function wp_hash( $v ) { return hash( 'sha256', $v ); }
function absint( $id ) { return abs( (int) $id ); }
function bulk_eligible( $id ) { return empty( $GLOBALS['protected'][$id] ); }
function is_layout_type( $type ) { return false; }
function get_post_type( $id ) { return 'post'; }
function get_the_title( $id ) { return 'Page ' . $id; }
function home_url( $suffix ) { return 'https://example.test' . $suffix; }
function get_permalink( $id ) { return home_url( '/page/' . $id . '/' ); }
function meta_key( $name ) { return '_llq_' . $name; }
function get_post_meta( $id, $key, $single ) { return $GLOBALS['meta'][$id][$key] ?? ''; }
function get_option( $key, $default = false ) { return $GLOBALS['options'][$key] ?? $default; }
function get_transient( $key ) { return $GLOBALS['cache'][$key] ?? false; }
function set_transient( $key, $value, $ttl ) { $GLOBALS['cache'][$key] = $value; return true; }
function get_user_meta( $id, $key, $single ) { return $GLOBALS['history'][$id][$key] ?? ''; }
function update_user_meta( $id, $key, $v ) { $GLOBALS['history'][$id][$key] = $v; return true; }
function add_post_meta( $id, $key, $value, $unique ) {
	if ( isset( $GLOBALS['meta'][$id][$key] ) ) { return false; }
	$GLOBALS['meta'][$id][$key] = $value;
	return true;
}
function update_post_meta( $id, $key, $value, $old ) {
	if ( get_post_meta( $id, $key, true ) !== $old ) { return false; }
	$GLOBALS['meta'][$id][$key] = $value;
	return true;
}
function delete_post_meta( $id, $key, $old ) {
	if ( get_post_meta( $id, $key, true ) !== $old ) { return false; }
	unset( $GLOBALS['meta'][$id][$key] );
	return true;
}
function output_seo_provider() { return $GLOBALS['provider'] ?? ''; }
function output_owner( $field, $id ) { return $GLOBALS['owners'][$id][$field] ?? 'local'; }
function owns_output( $field, $id ) { return output_owner( $field, $id ) === 'local'; }
function canonical_input( $url ) { return $url; }
function same_url( $a, $b ) { return $a === $b; }
function resolve_canonical( $id ) { return get_permalink( $id ); }
function resolve_title( $id ) { return get_the_title( $id ); }
function resolve_description( $id ) { return 'Summary ' . $id; }
function get_post_thumbnail_id( $id ) { return 7; }
function schema_attachment_url( $id ) { return home_url( '/photo.jpg' ); }
function is_homepage_id( $id ) { return 0 === $id; }
function inspection_canonical_key( $url, $base ) { return $url; }
function maintenance_input( $data, $key ) { return $data[$key] ?? ''; }
function site_tag_sample( $dom ) { return array(); }

function inspection_fetch( $url, $deadline, $directory = false, $coverage = false, $ask = '' ) {
	++$GLOBALS['requests'];
	$id = (int) basename( $url );
	$token = substr( $ask, 0, strrpos( $ask, '.' ) ?: 0 );
	$receipt = $ask ? S\share_marker( $id, $token, 'answer' ) : '';
	$fields = array( 'canonical' => array( array( 'value' => $url ) ), 'Open Graph' => array(), 'X Card' => array() );
	foreach ( S\seo_card_values( $id ) as $key => $values ) {
		if ( S\social_enabled( $id, 'Open Graph' === $key ? 'og' : 'x' ) && empty( $GLOBALS['drop'][$id] ) ) {
			foreach ( $values as $name => $text ) {
				$fields[$key][] = array( 'value' => "$name: $text", 'owner' => S\PLUGIN_NAME );
			}
		}
	}
	if ( isset( $GLOBALS['multi'][$id] ) && ! $ask ) { $fields['canonical'][] = array( 'value' => $url ); }
	if ( isset( $GLOBALS['visitor'][$id] ) && ! $ask ) { $fields['Open Graph'][] = array( 'owner' => 'theme' ); }
	return array(
		'share_cache_clear' => empty( $GLOBALS['cached'][$id] ), 'chain' => array( $url ), 'status' => '未验证',
		'body' => json_encode( array( $fields, $receipt ) ), 'headers' => array(),
	);
}
function inspection_parse( $body, $headers, $base, &$dom ) {
	list( $values, $proof ) = json_decode( $body, true );
	$document = new DOMDocument();
	$document->loadHTML( '<html><head><meta name="llq-render" content="' . $proof . '"></head></html>' );
	$dom = new DOMXPath( $document );
	return array( $values );
}
function assert_batch( $ok, $label ) {
	if ( ! $ok ) { throw new RuntimeException( $label ); }
	++$GLOBALS['passed'];
}
function step_batch( $job, $stage, $extra = array() ) {
	return S\share_batch_step( array( 'stage' => $stage, 'token' => $job['token'] ?? '' ) + $extra );
}

$requests = $passed = 0;
$options = array( 'show_on_front' => 'posts' );
assert_batch( ! S\share_batch_ids( implode( ',', range( 1, 31 ) ) ), 'max count' );
assert_batch( ! S\share_batch_ids( '1,x' ) && ! S\share_batch_ids( '-5' ), 'reject malformed ID' );
assert_batch( array( 0, 5 ) === S\share_batch_ids( '0，5 5' ), 'deduplicate identifiers' );
$options = array( 'show_on_front' => 'page', 'page_on_front' => 7 );
assert_batch( array( 7, 5 ) === S\share_batch_ids( '0，5 7' ), 'static front page' );
$protected[2] = true;
$cached[3] = true;
$visitor[4] = true;
$owners[5]['open_graph'] = 'external';
$meta[6]['_llq_cards'] = $existing = S\share_grant( 6, array( 'X Card' ), array() );
$before = $meta;
$job = step_batch( array(), 'start', array( 'ids' => implode( ' ', range( 1, 21 ) ) ) );
assert_batch( 21 === count( $job['queue'] ) && 0 === $requests, 'no synchronous crawl on start' );
$first = $job;
for ( $i = 0; $i < 21; ++$i ) {
	$last = $requests;
	$job = step_batch( $job, 'next' );
	assert_batch( $requests - $last <= 2 && $job['cursor'] === $i + 1, 'each step bounded to a single page' );
}
assert_batch( $job === step_batch( $job, 'read' ), 'resume token' );
assert_batch( 'preview' === $job['phase'] && $meta === $before, 'preview is read-only' );
assert_batch( empty( $job['rows'][2]['values'] ) && empty( $job['rows'][3]['values'] ), 'protected and cached pages' );
assert_batch( ! isset( $job['rows'][4]['values']['Open Graph'] ) && ! isset( $job['rows'][5]['values']['Open Graph'] ), 'observer and field owner' );
assert_batch( is_wp_error( step_batch( $first, 'next' ) ), 'old token rejected' );
$selection = array( 'confirm' => 'yes', 'chosen' => array( '1:x', '5:x', '6:og', '7:og', '8:x', '9:x', '10:x' ) );
assert_batch( is_wp_error( step_batch( $job, 'apply', array( 'chosen' => array( '1:x' ) ) ) ), 'confirmation required' );
assert_batch( is_wp_error( step_batch( $job, 'apply', array( 'confirm' => 'yes', 'chosen' => array( '5:og' ) ) ) ), 'tamper rejection' );
$job = step_batch( $job, 'apply', $selection );
$drop[7] = true;
$owners[8]['x_card'] = 'external';
$protected[9] = true;
$meta[10]['_llq_social'] = array( 'x' => array( 'description' => 'Manual' ) );
while ( 'apply' === $job['phase'] ) { $job = step_batch( $job, 'next' ); }
assert_batch( 'done' === $job['phase'] && S\social_enabled( 1, 'x' ) && ! S\social_enabled( 1, 'og' ), 'selective grant' );
assert_batch( ! S\share_batch_raw( 7 ) && ! S\share_batch_raw( 8 ) && ! S\share_batch_raw( 9 ) && ! S\share_batch_raw( 10 ), 'rollback, changed routing, permission, metadata' );
assert_batch( S\social_enabled( 6, 'x' ) && S\social_enabled( 6, 'og' ), 'existing group preserved' );
$actor = 2;
assert_batch( ! S\share_batch_history() && is_wp_error( step_batch( $job, 'undo', array( 'batch' => $job['batch'], 'confirm' => 'yes' ) ) ), 'private history' );
$actor = 1;
$meta[1]['_llq_cards']['approvals']['x'] = 'edited';

$cache = array();
$job = step_batch( array(), 'undo', array( 'batch' => $job['batch'], 'confirm' => 'yes' ) );
while ( 'undo' === $job['phase'] ) { $job = step_batch( $job, 'next' ); }
assert_batch( S\share_batch_raw( 6 ) === $existing && ! S\share_batch_raw( 5 ), 'undo after clearing transient' );
assert_batch( S\share_batch_raw( 1 )['approvals']['x'] === 'edited', 'manual change not overwritten' );
$multi[11] = true;
assert_batch( empty( S\share_batch_preview( 11 )['values'] ), 'duplicate public canonical' );
$provider = 'Yoast SEO';
assert_batch( empty( S\share_batch_preview( 3 )['values'] ), 'third-party ownership' );
$cache['llq_preview_share_batch_1']['expires'] = time() - 1;
assert_batch( is_wp_error( step_batch( $job, 'next' ) ), 'expired token' );
// Request-level checks must happen before taking the lock or returning another job.
function current_user_can( $cap ) { return ! empty( $GLOBALS['allowed'] ) && $cap === 'manage_options'; }
function request_http_method() { return $GLOBALS['method'] ?? 'POST'; }
function wp_send_json_error( $message, $code ) { throw new Exception( $message, $code ); }
function wp_send_json_success( $data ) { throw new Exception( 'ok', 200 ); }
function wp_date( $format, $stamp ) { return gmdate( $format, $stamp ); }
function check_ajax_referer( $action, $key ) {
	if ( $action !== 'llq_share_batch' || ( $_POST[$key] ?? '' ) !== 'verified' ) { throw new Exception( 'nonce', 403 ); }
}
function add_option( $key, $value ) {
	if ( isset( $GLOBALS['options'][$key] ) ) { return false; }
	$GLOBALS['options'][$key] = $value;
	return true;
}
function delete_option( $key ) { unset( $GLOBALS['options'][$key] ); }
function ajax_code() {
	try { S\share_batch_ajax(); } catch ( Exception $e ) { return $e->getCode(); }
	return -1;
}
$_POST = array( 'stage' => 'read' );
assert_batch( 403 === ajax_code(), 'admin only' );
$allowed = true;
assert_batch( 403 === ajax_code(), 'nonce' );
$_POST['nonce'] = 'verified';
$method = 'GET';
assert_batch( 403 === ajax_code(), 'POST only' );
$method = 'POST';
$options['llq_share_batch_lock'] = array( 'until' => time() + 60 );
assert_batch( 409 === ajax_code(), 'concurrent lock' );
$options['llq_share_batch_lock']['until'] = time() - 61;
assert_batch( 200 === ajax_code() && ! isset( $options['llq_share_batch_lock'] ), 'expired lock and cleanup' );
echo "Share batch probes: $passed passed\n";
