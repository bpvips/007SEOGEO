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
function get_post_thumbnail_id( $id ) { return $GLOBALS['pictures'][$id] ?? 7; }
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
	if ( isset( $GLOBALS['render_only'][$id] ) && $ask ) { $fields['X Card'][] = array( 'owner' => 'theme', 'value' => 'twitter:card: summary' ); }
	if ( isset( $GLOBALS['listener'][$id] ) && S\social_enabled( $id, 'og' ) ) { $fields['Open Graph'][] = array( 'owner' => 'theme', 'value' => 'og:title: Other' ); }
	if ( isset( $GLOBALS['visitor'][$id] ) && ! $ask ) { $fields['Open Graph'][] = array( 'owner' => 'theme' ); }
	return array(
		'share_cache_clear' => empty( $GLOBALS['cached'][$id] ), 'chain' => array( $url ), 'status' => $GLOBALS['status'][$id] ?? '未验证',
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
// Signing the origin alone does not prove the ordinary visitor is missing a tag.
$provider = '';
$owners[12] = array( 'title' => 'external', 'description' => 'external', 'canonical' => 'external' );
$before = $meta;
$sample = S\share_batch_public( 12 );
$preview = S\share_review( 12, $sample );
assert_batch( ! S\seo_card_candidates( $sample ) && count( $preview['values'] ) === 2, 'unknown freshness allows a signed preview only' );
assert_batch( false !== strpos( $preview['message'], '不会接管搜索字段' ) && false !== strpos( $preview['message'], '访客缓存时效未确认' ), 'delegated and cache notice' );
assert_batch( $before === $meta && '未验证' === $sample['status'], 'verification never changes visitor evidence or assignments' );
assert_batch( '本页尚未授权。' === S\share_group_reason( 12, 'og', $sample, $preview['values'] ), 'missing authorization explained' );
$bad = $sample;
$bad['fields']['canonical'] = array();
assert_batch( ! S\share_missing_groups( 12, $bad ) && false !== strpos( S\share_review( 12, $bad )['message'], 'Canonical' ), 'missing visitor canonical blocks extra signed probe' );
$bad['fields']['canonical'][] = array( 'value' => home_url( '/another/' ) );
assert_batch( ! S\share_missing_groups( 12, $bad ), 'canonical mismatch even with delegated owner' );
assert_batch( ! S\share_missing_groups( 13, $sample ), 'evidence tied to page' );
assert_batch( ! S\share_missing_groups( 12, array( 'time' => time() - HOUR_IN_SECONDS ) + $sample ), 'expired evidence blocked' );
$bad = array( 'needs_recheck' => true ) + $sample;
assert_batch( ! S\share_review( 12, $bad )['values'], 'changed settings require new inspection' );
$cached[12] = true;
assert_batch( ! S\share_review( 12, $sample )['values'], 'no preview without signed proof' );
unset( $cached[12] );
$owners[12]['open_graph'] = 'unknown';
$review = S\share_review( 12, $sample );
assert_batch( array_keys( $review['values'] ) === array( 'X Card' ) && false !== strpos( $review['message'], '分工未确认' ), 'unknown OG does not block independent X' );
unset( $owners[12]['open_graph'] );
$pictures[12] = 0;
$review = S\share_review( 12, $sample );
assert_batch( array_keys( $review['values'] ) === array( 'X Card' ) && false !== strpos( $review['message'], '默认图' ), 'missing OG media actionable while X remains available' );
unset( $pictures[12] );
$render_only[12] = true;
assert_batch( array( 'Open Graph' ) === array_keys( S\share_review( 12, $sample )['values'] ), 'existing origin X blocks X' );
unset( $render_only[12] );
$row = S\share_batch_preview( 12 );
$row['values'] = array( 'Open Graph' => $row['values']['Open Graph'] );
$visitor[12] = true;
$stale = S\share_batch_apply( 12, $row, 'batch12' );
assert_batch( ! S\share_batch_raw( 12 ) && false !== strpos( $stale, '未修改' ), 'visitor-only output introduced after preview aborts batch write' );
$ticket = S\share_ticket( $sample, array() );
$result = S\share_commit_verified( 12, $sample, $row['values'], $ticket );
assert_batch( ! $result['ok'] && ! S\share_batch_raw( 12 ), 'visitor-only output blocks single write' );
unset( $visitor[12] );
$owners[12]['title'] = 'local';
assert_batch( $ticket !== S\share_ticket( $sample, array() ) && $row['guard'] !== S\share_batch_preview_guard( 12, array() ), 'base routing changes invalidate pending previews' );
$owners[12]['title'] = 'external';
$listener[12] = true;
$status[12] = '已验证';
$result = S\share_commit_verified( 12, $sample, $row['values'], $ticket, true );
assert_batch( ! $result['ok'] && ! S\share_batch_raw( 12 ) && false !== strpos( $result['message'], '已恢复' ), 'verified ordinary check rolls back conflict' );
unset( $listener[12] );
$result = S\share_commit_verified( 12, $sample, $row['values'], $ticket, true );
assert_batch( $result['ok'] && S\social_enabled( 12, 'og' ) && ! S\social_enabled( 12, 'x' ), 'verified single opt-in respects individual formats' );
assert_batch( ! owns_output( 'canonical', 12 ) && ! owns_output( 'description', 12 ) && ! owns_output( 'title', 12 ), 'sharing leaves search routes untouched' );
$drop[12] = true;
$review = S\share_review( 12, S\share_batch_public( 12 ) );
assert_batch( ! isset( $review['values']['Open Graph'] ) && false !== strpos( $review['message'], '已有授权但未见' ), 'avoid repeated grant when output filtered' );
$provider = 'Rank Math';
assert_batch( ! S\share_review( 12, $sample )['values'] && false !== strpos( S\share_review( 12, $sample )['message'], 'Rank Math' ), 'provider pause explained' );
$provider = '';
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
