<?php
/** Offline exercise of the real analysis, cache, quota and response paths. No WordPress installation required. */
namespace LocalSearchSEO {
	const PLUGIN_VERSION = 'fixture';
	function resolve_title( $id ) { return 'Local preview title'; }
	function resolve_description( $id ) { return 'Local preview description'; }
	function route_public_post( $id ) { return true; }
	function inspection_title_sample( $id ) { return $GLOBALS['last_public'] ?? null; }
	function review_input_signature( $sample ) { return 'current'; }
	function audit_content_types() { return array( 'post', 'page' ); }
	function meta_value( $id, $field ) { return $GLOBALS['meta'][ $field ] ?? ''; }
}

namespace {
use LocalSearchSEO\AI as AI;
if ( 'cli' !== PHP_SAPI ) { exit; }
define( 'ABSPATH', __DIR__ );
define( 'MINUTE_IN_SECONDS', 60 );
require __DIR__ . '/../local-search-seo/includes/request.php';
require __DIR__ . '/../local-search-seo/includes/ai-connection.php';
require __DIR__ . '/../local-search-seo/includes/ai-analysis.php';

function probe( $ok, $label ) {
	if ( ! $ok ) { throw new RuntimeException( $label ); }
	++$GLOBALS['checks'];
}
class WP_Post {
	public $ID = 7, $post_type = 'post', $post_status = 'publish', $post_password = '';
	public $post_modified_gmt = '2026-01-01 00:00:00', $post_title = 'Field guide', $post_content = '';
}
class WP_Error {
	public $code, $data;
	function __construct( $code, $message = '', $data = null ) { $this->code = $code; $this->data = $data; }
	function get_error_code() { return $this->code; }
	function get_error_message() { return $this->code; }
	function get_error_data() { return $this->data; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function wp_unslash( $v ) { return $v; }
function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
function wp_hash( $v ) { return hash( 'sha256', $v ); }
function wp_salt() { return 'offline-only'; }
function wp_generate_uuid4() { return 'offline'; }
function wp_date() { return $GLOBALS['day']; }
function is_ssl() { return $GLOBALS['secure']; }
function admin_url() { return 'https://example.invalid/wp-admin/'; }
function wp_parse_url( $url, $part ) { return parse_url( $url, $part ); }
function wp_get_environment_type() { return 'production'; }
function get_current_user_id() { return $GLOBALS['user']; }
function get_current_blog_id() { return 1; }
function get_post( $id ) { return 7 === $id ? $GLOBALS['post'] : null; }
function absint( $v ) { return abs( (int) $v ); }
function wp_strip_all_tags( $v ) { return trim( strip_tags( $v ) ); }
function strip_shortcodes( $v ) { return str_replace( '[private]', '', $v ); }
function current_user_can( $cap, $id = 0 ) {
	return 'manage_options' === $cap ? $GLOBALS['admin'] : ( 'edit_post' === $cap && 7 === $id && $GLOBALS['edit'] );
}
function check_ajax_referer( $action, $field, $die ) { return ! $die && 'llq_ai_seo_7' === $action && 'ok' === ( $_POST[ $field ] ?? '' ); }
class AjaxReply extends Exception {}
function wp_send_json_error( $data, $status ) { throw new AjaxReply( 'error', $status ); }
function wp_send_json_success( $data ) { $GLOBALS['qa_reply'] = $data; throw new AjaxReply( 'success', 200 ); }
function ajax_status( $params ) {
	$_POST = $params + array( 'post_id' => '7', 'nonce' => 'ok', 'operation' => 'preview' );
	try { AI\seo_ajax(); } catch ( AjaxReply $r ) { return $r->getCode(); }
	throw new Exception( 'No AJAX response' );
}
function get_option( $key, $default = false ) { return $GLOBALS['options'][ $key ] ?? $default; }
function update_option( $key, $value, $autoload ) {
	if ( AI\USAGE !== $key || false !== $autoload ) { throw new Exception( 'Unexpected option write' ); }
	$GLOBALS['options'][ $key ] = $value;
	return true;
}
function wp_cache_delete() {}
function get_transient( $key ) {
	if ( ! $GLOBALS['wpdb']->busy ) { throw new Exception( 'Cache checked before acquiring the analysis lease' ); }
	return $GLOBALS['cache'][ $key ] ?? false;
}
function set_transient( $key, $value, $ttl ) {
	probe( 1800 === $ttl && 0 === strpos( $key, 'llq_preview_ai_' ), 'bounded private cache' );
	$GLOBALS['cache'][ $key ] = $value;
	return true;
}
// Simulate the occupied and unoccupied lease, without parsing SQL.
$wpdb = new class {
	public $options = 'test_options', $busy = false;
	function prepare( $sql, ...$args ) { return $args; }
	function query( $args ) {
		if ( $this->busy ) { return 0; }
		$this->busy = $args[2];
		return 1;
	}
	function delete( $table, $where ) {
		if ( $this->busy === $where['option_value'] ) { $this->busy = false; }
	}
};
function add_action() {}
function remove_action() {}
function wp_remote_retrieve_response_code( $r ) { return 200; }
function wp_remote_retrieve_body( $r ) { return $r; }
function wp_safe_remote_request( $url, $args ) {
	$GLOBALS['calls'][] = json_decode( $args['body'], true );
	return wp_json_encode( array(
		'choices' => array( array( 'message' => array( 'role' => 'assistant', 'content' => $GLOBALS['answer'] ) ) ),
		'usage'   => array( 'total_tokens' => 19 ),
	) );
}

$checks = 0;
$options = $calls = $cache = array();
$admin = $edit = $secure = true;
$user = 1;
$day = '2026-01-01';
$post = new WP_Post();
$post->post_content = '<!--hidden--><script>hidden</script><form>hidden</form><code>hidden</code>[private]<p>Guide &amp; tips</p> https://example.invalid';
$meta = array( 'title' => 'T', 'description' => 'Editor&#64;example.invalid', 'focus' => 'Keyword' );
$preview = array( 'operation' => 'preview' );
$run = array( 'operation' => 'run', 'confirmed' => 'yes', 'force' => '', 'body' => 'Reviewed text', 'features' => 'title,description' );
$_SERVER['REQUEST_METHOD'] = 'POST';
function reject( $params, $code ) {
	$r = AI\analyze( $GLOBALS['post'], $params + $GLOBALS['run'] );
	probe( is_wp_error( $r ) && $r->get_error_code() === $code, 'Expected ' . $code );
}
probe( ! AI\active_features(), 'new sites disabled' );
$config = array( 'enabled' => true, 'provider' => 'custom', 'base' => 'https://model.example.invalid/v1', 'secret' => 'placeholder', 'model' => 'fixture', 'daily_limit' => 2 );
$options[ AI\OPTION ] = $config;
probe( ! AI\active_features(), '1.13 connection grants no analysis permission' );
$config['features'] = array( 'title', 'description' );
foreach ( array( 'enabled' => false, 'model' => '', 'secret' => '', 'features' => array() ) as $k => $v ) {
	$options[ AI\OPTION ] = array( $k => $v ) + $config;
	reject( $preview, 'denied' );
}
$options[ AI\OPTION ] = $config;
probe( AI\can_analyze( $post ) && array_keys( AI\active_features() ) === $config['features'], 'enabled controls' );
foreach ( array( 'post_password' => 'protected', 'post_status' => 'private', 'post_type' => 'attachment' ) as $k => $v ) {
	$old = $post->$k;
	$post->$k = $v;
	probe( ! AI\can_analyze( $post ), 'blocked ' . $k );
	reject( $preview, 'denied' );
	$post->$k = $old;
}
foreach ( array( 'admin', 'edit', 'secure' ) as $gate ) {
	$GLOBALS[ $gate ] = false;
	probe( 403 === ajax_status( array() ), 'blocked AJAX ' . $gate );
	reject( $preview, 'denied' );
	$GLOBALS[ $gate ] = true;
}
$_SERVER['REQUEST_METHOD'] = 'GET';
probe( 403 === ajax_status( array() ), 'POST required' );
$_SERVER['REQUEST_METHOD'] = 'POST';
probe( 403 === ajax_status( array( 'nonce' => 'invalid' ) ), 'invalid nonce' );
probe( 403 === ajax_status( array( 'post_id' => array( '7' ) ) ), 'bad id rejected' );
probe( 400 === ajax_status( array( 'body' => array() ) ), 'non-scalar request' );
probe( 200 === ajax_status( array() ), 'valid preview' );
probe( 'Local preview title' === $qa_reply['reference']['preview']['title'] && ! $qa_reply['reference']['public'], 'separate preview, no public evidence' );
probe( ! isset( $qa_reply['sample']['reference'] ) && ! $calls, 'references never sent with the sample' );
$report = AI\analyze( $post, $preview );
$run['stamp'] = $report['stamp'];
probe( $report['redacted'] && ! $report['truncated'] && 2 === $report['remaining'], 'preview flags' );
probe( 'Guide & tips 【已隐藏】' === $report['sample']['body'] && '【已隐藏】' === $report['sample']['description'], 'filtered markup and metadata' );
foreach ( array( 'www.example.invalid', 'a@example.invalid', '+1 234 567 8901', '密码：测试', 'Bearer dummyfixture' ) as $text ) {
	probe( false === strpos( AI\mask_text( $text ), $text ), 'mask sensitive text' );
}
probe( 0 === $report['part'] && 1 === $report['parts'] && ! $report['checks'], 'old permissions default to one excerpt without checks' );
foreach ( array( '01', '-1', '1.2', array( '0' ), '10000' ) as $invalid_part ) {
	reject( array( 'operation' => 'preview', 'part' => $invalid_part ), 'part' );
}
reject( array( 'part' => '1' ), 'stale' );
reject( array( 'features' => 'explain' ), 'denied' );
reject( array( 'features' => 'rewrite' ), 'denied' );
$story = clone $post;
$first_part = str_repeat( '叙', 2750 ) . '。';
$second_part = str_repeat( '文', 790 ) . '请在借阅期限内归还图书。';
$story->post_content = $first_part . $second_part;
$segment_one = AI\analyze( $story, $preview );
$segment_two = AI\analyze( $story, array( 'part' => '1' ) + $preview );
probe( 2 === $segment_one['parts'] && $segment_one['sample']['body'] === $first_part, 'long text breaks at a sentence' );
probe( 1 === $segment_two['part'] && $segment_two['sample']['body'] === $second_part, 'second preview returns only the requested part' );
probe( $segment_one['stamp'] !== $segment_two['stamp'], 'stamp covers chosen segment' );
$swapped = AI\analyze( $story, array( 'part' => '1', 'stamp' => $segment_one['stamp'] ) + $run );
probe( is_wp_error( $swapped ) && 'stale' === $swapped->code, 'cross-segment confirmation rejected' );
$long = clone $post;
$long->post_content = str_repeat( '界', AI\BODY_CHARS + 1 );
$truncated = AI\analyze( $long, $preview );
probe( $truncated['truncated'] && AI\BODY_CHARS === mb_strlen( $truncated['sample']['body'], 'UTF-8' ), 'character limit' );
$tail = AI\analyze( $long, array( 'part' => '1' ) + $preview );
probe( '界' === $tail['sample']['body'], 'last character remains accessible without punctuation' );
$long->post_content .= 'tail';
$stale = AI\analyze( $long, array( 'stamp' => $truncated['stamp'] ) + $run );
probe( is_wp_error( $stale ) && 'stale' === $stale->code, 'bind beyond truncated sample' );
$long->post_content = str_repeat( 'a', 524288 );
$edge = AI\analyze( $long, array( 'part' => '163' ) + $preview );
probe( is_array( $edge ) && 164 === $edge['parts'] && 2688 === strlen( $edge['sample']['body'] ), '512 KiB boundary including last chunk' );
$long->post_content = str_repeat( 'x', 524289 );
probe( '' === AI\analyze( $long, $preview )['sample']['body'], 'skip oversized raw body' );
foreach ( array( '', 'unknown', 'title,title', 'title,keywords' ) as $tasks ) { reject( array( 'features' => $tasks ), 'denied' ); }
reject( array( 'confirmed' => '' ), 'denied' );
reject( array( 'operation' => 'save' ), 'denied' );
reject( array( 'stamp' => 'forged' ), 'stale' );
foreach ( array( '', '<b>tag</b>', str_repeat( 'x', AI\BODY_CHARS + 1 ) ) as $text ) { reject( array( 'body' => $text ), 'sample' ); }
reject( array(), 'key' );
probe( ! $calls && ! $cache && ! get_option( AI\USAGE ), 'no side effects before approval' );

AI\reserve_analysis( 2, 6 );
AI\reserve_analysis( 2, 9 );
probe( is_wp_error( AI\reserve_analysis( 2, 2 ) ) && 0 === AI\analyze( $post, $preview )['remaining'], 'daily limit' );
$day = '2026-01-02';
probe( ! AI\usage_today()['calls'] && 2 === AI\analyze( $post, $preview )['remaining'], 'site day rollover' );
if ( ! function_exists( 'sodium_crypto_secretbox' ) || ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
	echo "SKIP: Sodium unavailable, encrypted analysis and cache tests skipped\n";
} elseif ( ! function_exists( 'curl_init' ) || ! defined( 'CURLOPT_RESOLVE' ) || ! defined( 'CURLOPT_HTTP_CONTENT_DECODING' ) ) {
	echo "SKIP: cURL prerequisites unavailable, mock transport and cache tests skipped\n";
} else {
	$config['secret'] = AI\seal( 'dummy-only', $config );
	$options[ AI\OPTION ] = $config;
	reject( array(), 'stale' );
	$run['stamp'] = AI\analyze( $post, $preview )['stamp'];
	foreach ( array( 'www.example.invalid', 'dummy-only', 'editor@example.invalid' ) as $text ) { reject( array( 'body' => $text ), 'sample' ); }
	$wpdb->busy = 'other-request';
	reject( array(), 'busy' );
	probe( ! $calls && ! AI\usage_today()['calls'] && 'other-request' === $wpdb->busy, 'busy cannot send or unlock' );
	$wpdb->busy = false;
	$answer = '{"title":["Example title"],"description":["Example description"]}';
	$first = AI\analyze( $post, $run );
	probe( ! is_wp_error( $first ) && ! $first['cached'] && 1 === $first['remaining'] && 19 === $first['tokens'], 'first analysis' );
	$sample = $report['sample'];
	$sample['body'] = $run['body'];
	probe( $sample === json_decode( $calls[0]['messages'][1]['content'], true ), 'only reviewed fields sent' );
	probe( 1 === count( $cache ) && false === strpos( reset( $cache ), 'Example title' ), 'encrypted suggestions' );
	$hit = AI\analyze( $post, array( 'features' => 'description,title' ) + $run );
	probe( $hit['cached'] && $first['results'] === $hit['results'] && ! $hit['tokens'] && 1 === count( $calls ), 'same user, same selection' );
	$options[ AI\OPTION ]['features'] = array( 'description' );
	reject( array(), 'denied' );
	reject( array( 'features' => 'description' ), 'stale' );
	$options[ AI\OPTION ] = $config;
	++$user;
	reject( array(), 'stale' );
	$other = array( 'stamp' => AI\analyze( $post, $preview )['stamp'] ) + $run;
	probe( ! AI\analyze( $post, $other )['cached'] && 2 === count( $calls ), 'separate user cache' );
	--$user;
	reject( array( 'force' => 'yes' ), 'limit' );
	reject( array( 'body' => 'Changed input' ), 'limit' );
	probe( AI\analyze( $post, $run )['cached'] && 38 === AI\usage_today()['tokens'] && ! $wpdb->busy, 'free cache at limit' );
	$options[ AI\OPTION ]['output_tokens'] = 8192;
	reject( array(), 'stale' );
	$new_preview = AI\analyze( $post, $preview );
	probe( 8192 === $new_preview['max_tokens'] && $new_preview['stamp'] !== $run['stamp'], 'new output cap invalidates old sample' );
	reject( array( 'stamp' => $new_preview['stamp'] ), 'limit' );
	probe( 2 === count( $calls ), 'old cached reply cannot bypass a changed budget' );
	$options[ AI\OPTION ] = $config;
	$day = '2026-01-03';
	$options[ AI\OPTION ]['output_tokens'] = 0;
	$automatic = AI\analyze( $post, $preview );
	$uncapped = AI\analyze( $post, array( 'stamp' => $automatic['stamp'] ) + $run );
	probe( 0 === $automatic['max_tokens'] && ! $uncapped['cached'] && ! array_key_exists( 'max_tokens', $calls[2] ), 'automatic mode omits max_tokens for real analysis' );
	$options[ AI\OPTION ]['output_tokens'] = 8192;
	$custom = AI\analyze( $post, array( 'stamp' => $new_preview['stamp'] ) + $run );
	probe( ! $custom['cached'] && 8192 === $calls[3]['max_tokens'], 'custom mode forwards selected limit to SEO' );
	$options[ AI\OPTION ] = $config;
	$day = '2026-01-04';
	$answer = '{}';
	reject( array( 'force' => 'yes' ), 'suggestions' );
	probe( 5 === count( $calls ) && ! $wpdb->busy && 1 === AI\usage_today()['calls'] && 19 === AI\usage_today()['tokens'], 'failed parse counts returned usage and releases lock' );
}
echo 'AI analysis: ' . $checks . " passed\n";
}
