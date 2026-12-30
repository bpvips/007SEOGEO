<?php
/** Disk-only image diagnostics and opt-in vision controls. Pass a WordPress source directory for HTML edits. */
namespace LocalSearchSEO {
	function canonical_input( $url ) { return 0 === strpos( $url, 'https://example.test/' ) ? $url : ''; }
	function schema_attachment_url( $id ) { return 7 === $id ? $GLOBALS['original'] : ''; }
	function seo_plain_text( $v ) { return trim( strip_tags( $v ) ); }
	function url_origin( $url ) { return array( $url['scheme'], strtolower( $url['host'] ), $url['port'] ?? 443 ); }
	function bulk_content_eligible( $id ) { return 4 === $id && $GLOBALS['allowed']; }
	function request_http_method() { return $GLOBALS['method']; }
}
namespace LocalSearchSEO\AI {
	const OPTION = 'fixture_connection';
	const USAGE = 'fixture_usage';
	const IMAGE_TOKENS = 256;
	function operator_enabled( $task ) { return 'alt' === $task && $GLOBALS['active']; }
	function settings() { return $GLOBALS['config']; }
	function stamp( $cfg ) { return wp_hash( json_encode( $cfg ) ); }
	function usage_today() { return array( 'calls' => $GLOBALS['calls'] ); }
	function can_analyze( $post ) { return ! $post->post_password; }
	function unseal( $cfg ) { return 'fixture-only'; }
	function acquire_slot() { return $GLOBALS['busy'] ? '' : 'test-lock'; }
	function release_slot( $slot ) { ++$GLOBALS['released']; }
	function reserve_analysis( $limit, $chars ) {
		if ( $GLOBALS['calls'] >= $limit ) { return new \WP_Error( 'limit', 'daily limit' ); }
		++$GLOBALS['calls'];
		return array();
	}
	function record_tokens( $u, $n ) { $GLOBALS['counted'] = $n; }
	function api_request( $base, $key, $model, $messages, $limit, $purpose ) {
		$GLOBALS['sent'][] = $messages;
		$GLOBALS['image_request'] = array( $limit, $purpose );
		return array( 'body' => 'fixture', 'limit' => 65536, 'code' => 200 );
	}
	function checked_response( $code, $body, $list, $bytes, $tokens ) {
		$GLOBALS['response_tokens'] = $tokens;
		return $GLOBALS['response'];
	}
}
namespace {
	use LocalSearchSEO as L;
	use LocalSearchSEO\AI as AI;
	if ( 'cli' !== PHP_SAPI ) { exit( 2 ); }
	define( 'ABSPATH', isset( $argv[1] ) ? rtrim( $argv[1], '/\\' ) . '/' : __DIR__ . '/' );
	define( 'MINUTE_IN_SECONDS', 60 );
	class WP_Error {
		private $code, $message, $data;
		function __construct( $code, $message, $data = null ) {
			$this->code = $code; $this->message = $message; $this->data = $data;
		}
		function get_error_code() { return $this->code; }
		function get_error_message() { return $this->message; }
		function get_error_data() { return $this->data; }
	}
	class WP_Post {
		public $post_status = 'publish', $post_password = '', $post_content = '';
	}
	function is_wp_error( $v ) { return $v instanceof WP_Error; }
	function wp_get_upload_dir() { return $GLOBALS['uploads']; }
	function wp_getimagesize( $p ) { return @getimagesize( $p ); }
	function get_post_type( $id ) { return 'attachment'; }
	function get_attached_file( $id, $unfiltered ) { return $GLOBALS['root'] . '/original.jpg'; }
	function attachment_url_to_postid( $u ) { return $GLOBALS['original'] === $u ? 7 : 0; }
	function current_user_can( $role, $id = 0 ) { return $GLOBALS['allowed']; }
	function wp_get_attachment_metadata( $id ) { return $GLOBALS['meta']; }
	function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
	function wp_hash( $s ) { return hash( 'sha256', $s ); }
	function get_current_user_id() { return $GLOBALS['uid']; }
	function get_current_blog_id() { return 1; }
	function get_post( $id ) { return $GLOBALS['post']; }
	function get_option( $name, $fallback = false ) { return $fallback; }
	function wp_generate_uuid4() { return 'test-' . ++$GLOBALS['tickets']; }
	function wp_is_uuid( $v, $version ) { return 0 === strpos( $v, 'test-' ); }
	function wp_cache_delete() {}
	function get_transient( $key ) { return $GLOBALS['cache'][$key] ?? false; }
	function set_transient( $key, $value, $expires ) {
		if ( 600 !== $expires ) { throw new RuntimeException( 'preview ttl' ); }
		$GLOBALS['cache'][$key] = $value;
		return true;
	}
	function delete_transient( $key ) { unset( $GLOBALS['cache'][$key] ); return true; }
	function wp_send_json_error( $payload, $code ) { throw new RuntimeException( 'denied', $code ); }
	function check_ajax_referer() { return $GLOBALS['nonce']; }

	function number_format_i18n( $value, $n ) { return number_format( $value, $n ); }
	function apply_filters( $name, $v ) { return $v; }
	if ( isset( $argv[1] ) ) {
		define( 'WPINC', 'wp-includes' );
		$core = ABSPATH . WPINC . '/';
		function _canonical_charset( $charset ) { return 'UTF-8'; }
		function is_utf8_charset( $charset = null ) { return true; }
		foreach ( array( 'compat', 'compat-utf8', 'utf8', 'formatting', 'kses', 'http', 'class-wp-token-map', 'html-api/html5-named-character-references' ) as $file ) {
			if ( is_file( $core . $file . '.php' ) ) { require $core . $file . '.php'; }
		}
		foreach ( array( 'span', 'text-replacement', 'attribute-token', 'decoder', 'tag-processor' ) as $type ) {
			require $core . 'html-api/class-wp-html-' . $type . '.php';
		}
	} else {
		function wp_parse_url( $s, $part = -1 ) { return parse_url( $s, $part ); }
		function wp_unslash( $s ) { return $s; }
		function sanitize_text_field( $s ) { return trim( $s ); }
		function sanitize_key( $s ) { return $s; }
	}
	foreach ( array( 'inspection-comparison', 'public-links', 'image-report', 'image-bulk', 'ai-seo-model' ) as $file ) {
		require_once dirname( __DIR__ ) . '/local-search-seo/includes/' . $file . '.php';
	}
	$tests = $released = $calls = $tickets = 0;
	$allowed = $active = $nonce = true;
	$method = 'POST';
	$uid = 1;
	$busy = false;
	$config = array( 'base' => 'https://example.invalid/v1', 'model' => 'fixture', 'daily_limit' => 1 );
	$sent = $cache = array();
	function image_check( $ok, $label ) {
		if ( ! $ok ) { throw new RuntimeException( 'FAIL ' . $label ); }
		++$GLOBALS['tests'];
	}
	function read_120( $html ) {
		$dom = new DOMDocument();
		$dom->loadHTML( '<html><body>' . $html . '</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		return L\public_image_report( new DOMXPath( $dom ), 'https://example.test/' );
	}
	$root = sys_get_temp_dir() . '/llq-image-' . bin2hex( random_bytes( 8 ) );
	if ( ! mkdir( $root, 0700 ) ) { throw new RuntimeException( 'no temporary folder' ); }
	$base = 'https://example.test/media/';
	$uploads = array( 'baseurl' => $base, 'basedir' => $root );
	$original = $base . 'original.jpg';
	$meta = array( 'sizes' => array( 'medium' => array( 'file' => 'small.jpg', 'width' => 160, 'height' => 100 ) ) );
	try {
		file_put_contents( $root . '/original.jpg', str_repeat( 'a', 1048576 ) );
		file_put_contents( $root . '/empty.png', '' );
		foreach ( array( '../file.jpg', 'data:image/png', '%2f...jpg', 'nested/%2e%2e/file.png', '.hidden', 'x.svg', 'image.php', 'original.jpg?token=private', 'original.jpg#id', 'file%5Cname.jpg' ) as $unsafe ) {
			image_check( ! L\local_image_location( $base . $unsafe, $uploads ), 'no unsuitable files' );
		}
		image_check( ! L\local_image_location( 'https://cdn.example.test/media/other.png', $uploads ), 'no external' );
		image_check( ! L\local_image_location( 'https://example.test/media2/other.png', $uploads ), 'prefix boundary' );
		$report = read_120( '<img alt="A" src="/media/original.jpg"><img alt="B" src="/media/new.jpg"><img alt="C" src="/media/original.jpg"><img alt="D" src="/media/empty.png"><img alt="E" src="/media/new.jpg?token=private">' );
		$resources = $report['resources'];
		image_check( 1 === $resources['large'] && 2 === $resources['unavailable'] && 1 === $resources['repeated'], 'local disc evidence' );
		image_check( 1 === $resources['checked'] && 3 === count( $resources['notes'] ) && $resources['review'], 'deduplicated notes' );
		image_check( false === strpos( serialize( $report ), 'private' ) && false === strpos( serialize( $report ), $root ), 'no path or secret' );
		image_check( false !== strpos( L\public_image_summary( $report ), 'MiB' ), 'resource label' );
		$deco = read_120( '<button aria-label="Next"><img src="/media/next.jpg"></button><img role="none" src="/media/line.jpg"><img role="presentation" src="/media/shape.jpg">' );
		image_check( 0 === $deco['missing'] && 3 === $deco['redundant'] && ! $deco['resources']['review'], 'named operation and decoration' );
		$unknown = read_120( '<button><img src="/media/next.jpg"></button>' );
		image_check( 1 === $unknown['unnamed_controls'], 'unlabeled operation' );
		$lots = read_120( implode( '', array_map( static function ( $i ) { return '<img alt="a" src="/media/' . $i . '.png">'; }, range( 1, 35 ) ) ) );
		image_check( 24 === $lots['resources']['unavailable'] && 4 === count( $lots['resources']['notes'] ), 'bounded resources' );
		$answer = static function ( $alt ) { return array( 'choices' => array( array( 'message' => array( 'content' => json_encode( array( 'alt' => $alt ) ) ) ) ), 'usage' => array( 'total_tokens' => 42 ) ); };
		$response = $answer( '白色仪器放在木桌上' );
		image_check( '白色仪器放在木桌上' === L\image_suggestion_answer( $response, 'fixture-only' ), 'safe answer' );
		foreach ( array( '', '产品售价100元', '免费试用', '<a>html</a>', 'fixture-only', 'data:image/png', 'https://example.invalid', 'MODEL-24S', 'user@example.test', str_repeat( '文', 121 ), array( 'alt' => 'a' ) ) as $bad ) {
			image_check( '' === L\image_suggestion_answer( $answer( $bad ), 'fixture-only' ), 'unsafe answer' );
		}
		$bad = $response;
		$bad['choices'][0]['message']['content'] = '{"alt":"one","alt":"other"}';
		image_check( '' === L\image_suggestion_answer( $bad, 'fixture-only' ), 'reject repeated member' );
		$bad = $response;
		$bad['choices'][0]['finish_reason'] = 'length';
		image_check( '' === L\image_suggestion_answer( $bad, 'fixture-only' ), 'reject truncated answer even if JSON parses' );

		// These are offline calls into the actual send path, stopping at the transport stub.
		$parameters = array( 'daily_limit' => 6, 'output_tokens' => 3131 ) + $config;
		foreach ( array( null, 0, 16, 2000, 8192 ) as $tokens ) {
			if ( null !== $tokens ) { $parameters['image_tokens'] = $tokens; }
			$alt = L\image_suggestion_send( 'fixture', $parameters );
			$expected = $tokens ?? 256;
			image_check( ! is_wp_error( $alt ) && array( $expected, 'image' ) === $image_request, 'independent image cap and request type' );
			image_check( $expected === $response_tokens, 'response validation receives actual image budget' );
		}
		$response = new WP_Error( 'incomplete', '图片输出已截断', array( 'tokens' => 53 ) );
		$fail = L\image_suggestion_send( 'fixture', $parameters );
		image_check( is_wp_error( $fail ) && $response === $fail && 53 === $counted && 6 === count( $sent ), 'preserve truncation reason and account for usage once' );
		$parameters['image_tokens'] = 0;
		$fail = L\image_suggestion_send( 'fixture', $parameters );
		image_check( is_wp_error( $fail ) && 'limit' === $fail->get_error_code() && 6 === count( $sent ), 'model defaults do not disable daily quota' );
		$calls = 0;
		$sent = array();
		$response = $answer( '白色仪器放在木桌上' );
		foreach ( array( 'allowed', 'active', 'nonce', 'method', 'consent' ) as $name ) {
			$allowed = 'allowed' !== $name;
			$active = 'active' !== $name;
			$nonce = 'nonce' !== $name;
			$method = 'method' === $name ? 'GET' : 'POST';
			$_POST = array( 'post_id' => '4', 'index' => '1', 'operation' => 'send' );
			try { L\image_suggestion_ajax(); throw new RuntimeException( 'unauthorized' ); }
			catch ( RuntimeException $error ) { image_check( $error->getCode() === ( 'consent' === $name ? 400 : 403 ), $name ); }
		}
		if ( isset( $argv[1] ) ) {
			$post = new WP_Post();
			$post->post_content = '<div hidden><img src="never"></div><button aria-label="Next"><img src="never"></button><img role="presentation" src="never"><img src="empty" alt=""><img class="wp-image-7" src="' . $original . '">';
			$hash = hash( 'sha256', $post->post_content );
			$stamp = AI\stamp( $config );
			$preview = static function () use ( $hash, $stamp ) { return L\image_suggestion_process( 4, 5, $hash, $stamp, 'preview' ); };
			$send = static function ( $ticket ) use ( $hash, $stamp ) { return L\image_suggestion_process( 4, 5, $hash, $stamp, 'send', $ticket ); };
			image_check( array( 5 ) === array_keys( L\image_bulk_list( $post->post_content ) ), 'only eligible ordinal' );
			image_check( ! L\image_bulk_patch( $post->post_content, array( 1 => 'Wrong' ) ), 'no hidden edits' );
			image_check( is_wp_error( $preview() ), 'no thumbnail no upload' );
			$post->post_password = 'x';
			image_check( is_wp_error( $preview() ), 'password protected' );
			$post->post_password = '';
			$post->post_status = 'draft';
			image_check( is_wp_error( $preview() ), 'draft' );
			$post->post_status = 'publish';
			if ( function_exists( 'imagejpeg' ) ) {
				$make = static function ( $red ) use ( $root ) {
					$img = imagecreatetruecolor( 160, 100 );
					imagefill( $img, 0, 0, imagecolorallocate( $img, $red, 122, 11 ) );
					imagejpeg( $img, $root . '/small.jpg', 82 );
					file_put_contents( $root . '/small.jpg', 'private-metadata', FILE_APPEND );
				};
				$make( 120 );
				$sample = $preview();
				image_check( is_array( $sample ) && 0 === $calls && empty( $sent ), 'local preview' );
				image_check( 0 === strpos( $sample['preview'], 'data:image/jpeg;base64,' ) && false === strpos( base64_decode( substr( $sample['preview'], 23 ) ), 'private-metadata' ), 're-encoded pixels only' );
				$make( 255 );
				image_check( is_wp_error( $send( $sample['ticket'] ) ) && ! $sent, 'changed image' );
				$sample = $preview();
				$config['image_tokens'] = 0;
				$invalidated = $send( $sample['ticket'] );
				image_check( is_wp_error( $invalidated ) && 'stale' === $invalidated->get_error_code() && ! $sent, 'changed image limit invalidates existing consent' );
				unset( $config['image_tokens'] );
				$uid = 2;
				image_check( is_wp_error( $send( $sample['ticket'] ) ) && ! $sent, 'different user' );
				$uid = 1;
				$busy = true;
				image_check( is_wp_error( $send( $sample['ticket'] ) ) && ! $sent, 'lease' );
				$busy = false;
				$result = $send( $sample['ticket'] );
				image_check( '白色仪器放在木桌上' === $result['alt'] && 42 === $counted && 1 === $calls, 'analysis metered' );
				image_check( $sample['preview'] === $sent[0][0]['content'][1]['image_url']['url'] && false === strpos( serialize( $sent ), $original ) && false === strpos( serialize( $sent ), 'original.jpg' ), 'exact pixels without location' );
				image_check( is_wp_error( $send( $sample['ticket'] ) ) && 1 === $calls, 'no replay' );
				$more = $preview();
				image_check( is_wp_error( $send( $more['ticket'] ) ) && count( $sent ) === 1, 'daily limit' );
				image_check( $hash === hash( 'sha256', $post->post_content ), 'analysis never writes' );
			} else { echo "SKIP: GD for vision preflight\n"; }
		} else { echo "SKIP: pass WordPress core for saved HTML and vision preflight\n"; }
	} finally {
		foreach ( array( 'original.jpg', 'small.jpg', 'empty.png' ) as $name ) { if ( is_file( $root . '/' . $name ) ) { unlink( $root . '/' . $name ); } }
		rmdir( $root );
	}
	echo "Image resources and suggestions: $tests passed\n";
}
