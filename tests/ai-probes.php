<?php
/** Offline contract tests. The fake HTTP boundary cannot make a network request. */
use LocalSearchSEO\AI as AI;

if ( 'cli' !== PHP_SAPI ) { exit; }
define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../local-search-seo/includes/ai-connection.php';

final class WP_Error {
	public $code;
	public $message;
	public function __construct( $code, $message = '' ) {
		$this->code = $code;
		$this->message = $message;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}
class TestReply extends Exception {}
function wp_send_json_error( $data, $status ) { throw new TestReply( $data['message'], $status ); }
function wp_send_json_success( $data ) { throw new TestReply( $data['message'], 200 ); }
function wp_parse_url( $url, $part ) { return parse_url( $url, $part ); }
function wp_generate_uuid4() { return 'fixture-only-request'; }
function get_current_blog_id() { return $GLOBALS['blog']; }
function wp_salt( $key ) { return $GLOBALS['salt']; }
function wp_hash( $v ) { return hash_hmac( 'sha256', $v, wp_salt( 'nonce' ) ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_unslash( $v ) { return $v; }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function get_option( $key, $default = false ) { return $GLOBALS['options'][ $key ] ?? $default; }
function update_option( $k, $v, $autoload ) {
	if ( AI\OPTION !== $k || false !== $autoload ) { throw new Exception( 'unrelated or autoloaded write' ); }
	$GLOBALS['options'][ $k ] = $v;
}
function delete_option( $key ) { unset( $GLOBALS['options'][ $key ] ); }
function current_user_can( $cap ) { return 'manage_options' === $cap && $GLOBALS['admin']; }
function admin_url( $path = '' ) { return 'https://admin.example.invalid/' . $path; }
function wp_get_environment_type() { return 'production'; }
function is_ssl() { return $GLOBALS['secure']; }
function check_ajax_referer( $action, $key, $die ) {
	return 'llq_ai_connection' === $action && 'nonce' === $key && ! $die && $GLOBALS['nonce'];
}
function add_action( $hook, $fn ) { $GLOBALS['hooks'][ $hook ] = $fn; }
function remove_action( $hook, $fn ) {
	if ( $GLOBALS['hooks'][ $hook ] !== $fn ) { throw new Exception( 'unexpected hook removal' ); }
	unset( $GLOBALS['hooks'][ $hook ] );
}
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
function wp_safe_remote_request( $url, $args ) {
	test_ai( ! isset( $args['headers']['Authorization'] ), 'WP debug args exclude credential' );
	$type = $args['method'];
	$body = $args['body'] ?? null;
	$options = array();
	$GLOBALS['hooks']['requests-requests.before_request']( $url, $args['headers'], $body, $type, $options );
	test_ai( ! isset( $args['headers']['X-LLQ-Request'] ), 'internal marker removed' );
	$GLOBALS['calls'][] = array( $url, $args );
	if ( $GLOBALS['throw'] ) { throw new RuntimeException( 'remote failure' ); }
	return $GLOBALS['reply'];
}
require __DIR__ . '/../local-search-seo/includes/request.php';

$admin = $secure = $nonce = true;
$throw = false;
$blog = 1;
$salt = 'fixture-only';
$calls = $options = $hooks = array();
$checks = 0;
function test_ai( $ok, $message ) {
	if ( ! $ok ) { throw new RuntimeException( $message ); }
	++$GLOBALS['checks'];
}
function rejected( $result, $code ) { return is_wp_error( $result ) && $result->code === $code; }
function response_status( $fields ) {
	$_POST = $fields;
	try { AI\ajax(); } catch ( TestReply $exit ) { return $exit->getCode(); }
	throw new Exception( 'No AJAX response' );
}
$defaults = AI\settings();
test_ai( ! $defaults['enabled'] && 'https://newapi.bpvips.com/v1' === $defaults['base'], 'default off, official' );
foreach ( array( '', 'http://test.example', 'https://localhost', 'https://127.0.0.1', 'https://[::1]', 'https://192.168.0.1', 'https://test.local', 'https://test.example:8000', 'https://user@host.example/', 'https://test.example/a/../b', 'https://test.example/%2e/', 'https://test.example/?key=bad', 'https://test.example#x' ) as $bad ) {
	test_ai( '' === AI\base_url( $bad ), 'invalid base ' . $bad );
}
foreach ( array( 'https://TEST.example:443/', 'https://test.example/v1/', 'https://test.example/v1/models', 'https://test.example/v1/chat/completions' ) as $url ) {
	test_ai( 'https://test.example/v1' === AI\base_url( $url ), 'normalisation' );
}
test_ai( 'https://test.example/api/compat' === AI\base_url( 'https://test.example/api/compat/' ), 'compatible custom path' );
test_ai( AI\valid_model( '示例/model-v2.1:2026' ) && ! AI\valid_model( '<script>' ) && ! AI\valid_model( "a\nb" ), 'model validation' );
$key = 'fixture-secret-token';
$fields = array( 'stamp' => AI\stamp( $defaults ), 'provider' => 'official', 'base' => 'https://other.example', 'enabled' => 'yes', 'key' => $key, 'model' => 'example-chat', 'confirmed' => 'yes', 'operation' => 'test' );
$_SERVER['REQUEST_METHOD'] = 'POST';
$admin = false;
test_ai( 403 === response_status( $fields ), 'admin required' );
$admin = true;
$nonce = false;
test_ai( 403 === response_status( $fields ), 'nonce required' );
$nonce = true;
$secure = false;
test_ai( 403 === response_status( $fields ), 'HTTP admin blocked' );
$secure = true;
$_SERVER['REQUEST_METHOD'] = 'GET';
test_ai( 403 === response_status( $fields ), 'POST required' );
$_SERVER['REQUEST_METHOD'] = 'POST';
test_ai( 400 === response_status( array( 'key' => array( 'invalid' ) ) + $fields ), 'scalar key' );
foreach ( array( 'confirmed' => '', 'provider' => 'external', 'model' => '', 'operation' => 'write', 'enabled' => '', 'key' => "bad\r\nheader" ) as $name => $bad ) {
	test_ai( is_wp_error( AI\process( array( $name => $bad ) + $fields ) ), 'invalid ' . $name );
}
test_ai( ! $calls && ! $options, 'denied actions have no side effects' );
$sample = json_encode( array( 'data' => array_map( static function ( $id ) { return array( 'id' => $id ); }, array( 'a', 'a', '示例/通用模型', $key, '<svg>', '', array() ) ) ) );
$answer = '{"choices":[{"message":{"role":"assistant","content":"OK"}}]}';
$models = AI\parse_response( 200, $sample, true, $key, 1000 );
test_ai( array( 'a', '示例/通用模型' ) === $models['models'], 'deduplicate, validate, no credential echo' );
$big = wp_json_encode( array( 'data' => array_map( static function ( $id ) { return array( 'id' => 'model-' . $id ); }, range( 0, 1200 ) ) ) );
test_ai( 1000 === count( AI\parse_response( 200, $big, true, $key, 65536 )['models'] ), 'bounded list' );
test_ai( rejected( AI\parse_response( 200, $answer, false, $key, 5 ), 'size' ), 'max bytes' );
foreach ( array( 301, 307, 400, 401, 402, 403, 404, 429, 500 ) as $code ) {
	$r = AI\parse_response( $code, $key, false, $key, 999 );
	test_ai( rejected( $r, 'response' ) && false === strpos( $r->message, $key ), 'no echo on HTTP ' . $code );
}
foreach ( array( 'invalid', '{}', '{"choices":[{"message":{"content":" "}}]}', '{"choices":[{"message":{"role":"user","content":"OK"}}]}', '{"error":{"message":"private"}}' ) as $bad ) {
	test_ai( is_wp_error( AI\parse_response( 200, $bad, false, $key, 4096 ) ), 'invalid success' );
}
test_ai( ! is_wp_error( AI\parse_response( 200, $answer, false, $key, 4096 ) ), 'real text required' );
if ( function_exists( 'curl_init' ) && defined( 'CURLOPT_RESOLVE' ) && defined( 'CURLOPT_HTTP_CONTENT_DECODING' ) ) {
	$reply = array( 'code' => 200, 'body' => $sample );
	$r = AI\process( array( 'operation' => 'models', 'model' => '' ) + $fields );
	test_ai( $models === $r && 1 === count( $calls ) && ! $options, 'read models once without saving' );
	list( $url, $args ) = $calls[0];
	test_ai( AI\OFFICIAL . '/models' === $url && 'GET' === $args['method'] && ! isset( $args['body'] ), 'official pinned, no body' );
	test_ai( 'Bearer ' . $key === $args['headers']['Authorization'] && ! $args['cookies'] && 0 === $args['redirection'] && $args['sslverify'], 'transport protections' );
	$reply['body'] = $answer;
	$r = AI\process( array( 'provider' => 'custom' ) + $fields );
	list( $url, $args ) = $calls[1];
	test_ai( 'https://other.example/v1/chat/completions' === $url && 'POST' === $args['method'], 'custom POST' );
	test_ai( json_decode( $args['body'], true ) === array( 'model' => 'example-chat', 'messages' => array( array( 'role' => 'user', 'content' => 'Reply with OK.' ) ), 'max_tokens' => 16, 'stream' => false ), 'no site payload' );
	test_ai( ! $options && ! $hooks && ! is_wp_error( $r ), 'probe does not persist anything' );
	$throw = true;
	test_ai( rejected( AI\process( $fields ), 'transport' ) && ! $hooks && 3 === count( $calls ), 'cleanup hooks even on failure, no retries' );
}
$save = array( 'operation' => 'save' ) + $fields;
$before = count( $calls );
$result = AI\process( $save );
if ( function_exists( 'sodium_crypto_secretbox' ) ) {
	test_ai( ! is_wp_error( $result ) && false === strpos( json_encode( array( $result, $options ) ), $key ), 'never persist or return plaintext' );
	$config = AI\settings();
	test_ai( $key === AI\unseal( $config ), 'key works on saved connection' );
	test_ai( '' === AI\unseal( array( 'base' => 'https://other.example/v1' ) + $config ), 'credential binding' );
	$blog++;
	test_ai( '' === AI\unseal( $config ), 'site isolation' );
	$blog--;
	$salt .= 'changed';
	test_ai( '' === AI\unseal( $config ), 'salt rotation fails closed' );
	$salt = 'fixture-only';
	test_ai( rejected( AI\process( $save ), 'stale' ), 'stale save rejected' );
	$updated = array( 'stamp' => AI\stamp( $config ), 'key' => '' ) + $save;
	test_ai( rejected( AI\process( array( 'provider' => 'custom' ) + $updated ), 'key' ), 'no old secret reuse' );
	test_ai( ! is_wp_error( AI\process( array( 'model' => 'manual' ) + $updated ) ), 'change model only' );
	AI\process( array( 'operation' => 'disable', 'stamp' => AI\stamp( AI\settings() ) ) + $fields );
	test_ai( ! AI\settings()['enabled'] && AI\settings()['secret'] === $config['secret'], 'disable retains key' );
	AI\process( array( 'operation' => 'reset', 'stamp' => AI\stamp( AI\settings() ) ) + $fields );
	test_ai( ! $options, 'explicit reset' );
} else {
	test_ai( rejected( $result, 'encrypt' ) && ! $options, 'no plaintext fallback' );
}
test_ai( count( $calls ) === $before, 'save operations never contact provider' );
echo 'AI connection: ' . $checks . " checks passed\n";
