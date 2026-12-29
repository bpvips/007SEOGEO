<?php
/** php tests/batch-verification120-probes.php — fixed HTML samples, real parser, no live HTTP or database. */
namespace LocalSearchSEO {
	function gethostbynamel( $host ) { return array( '93.184.216.34' ); }
	function maintenance_path( $path ) { return $path; }
	function link_probe_stamp( $path, $minute ) { return 'local'; }
	function is_layout_type( $type ) { return 'layout' === $type; }
	function route_public_post( $id ) { return empty( $GLOBALS['private'][ $id ] ); }
	function resolve_canonical( $id ) { return meta_value( $id, 'canonical' ) ?: get_permalink( $id ); }
	function resolve_title( $id ) { return 'Sample title'; }
	function resolve_description( $id ) { return $GLOBALS['fallback']; }
	function text_override( $id, $key ) { return meta_value( $id, $key ); }
	function maintenance_input( array $args, string $key ) { return is_string( $args[ $key ] ?? null ) ? $args[ $key ] : ''; }
}
namespace {
	use LocalSearchSEO as SEO;
	if ( PHP_SAPI !== 'cli' ) { exit( 2 ); }
	define( 'ABSPATH', __DIR__ );
	define( 'ARRAY_A', 'ARRAY_A' );
	define( 'HOUR_IN_SECONDS', 3600 );
	define( 'LocalSearchSEO\ASSET_VERSION', 'test' );
	define( 'LocalSearchSEO\PLUGIN_NAME', 'Fixture' );
	$inc = dirname( __DIR__ ) . '/local-search-seo/includes/';
	foreach ( array( 'metadata', 'output', 'bulk', 'inspection', 'batch-verification' ) as $file ) { require_once $inc . $file . '.php'; }

	function expect_batch( $pass, $why ) {
		if ( ! $pass ) { throw new RuntimeException( $why ); }
		++$GLOBALS['count'];
	}
	class WP_Error {
		public $message;
		function __construct( $code, $message ) { $this->message = $message; }
		function get_error_message() { return $this->message; }
	}
	class FixtureReply extends RuntimeException {}
	function wp_is_uuid( $str, $version ) { return (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $str ); }
	function wp_generate_uuid4() { static $counter = 0; return sprintf( 'ca21005b-bf97-459d-829e-%012d', ++$counter ); }
	function wp_hash( $str ) { return substr( hash( 'sha256', $str ), 0, 32 ); }
	function get_current_blog_id() { return 2; }
	function get_current_user_id() { return $GLOBALS['account']; }
	function current_user_can( $cap, $id = 0 ) { return 'manage_options' === $cap ? $GLOBALS['admin'] : 'edit_post' === $cap && empty( $GLOBALS['denied'][ $id ] ); }
	function get_post_type( $id ) { return $GLOBALS['types'][ $id ] ?? 'post'; }
	function home_url( $p ) { return 'https://example.test' . $p; }
	function get_permalink( $id ) { return $GLOBALS['urls'][ $id ] ?? home_url( '/page-' . $id . '/' ); }
	function get_post_meta( $id, $key, $single ) { return $GLOBALS['meta'][ $id ][ $key ] ?? ''; }
	function get_option( $key, $fallback = false ) { return $GLOBALS['options'][ $key ] ?? $fallback; }
	function add_option( $key, $value, ...$unused ) {
		if ( 'llq_batch_verify_lock' !== $key || isset( $GLOBALS['options'][ $key ] ) ) { return false; }
		$GLOBALS['options'][ $key ] = $value;
		return true;
	}
	function delete_option( $key ) { if ( 'llq_batch_verify_lock' !== $key ) { throw new RuntimeException( 'settings write' ); } unset( $GLOBALS['options'][ $key ] ); }
	function get_transient( $key ) { return $GLOBALS['transients'][ $key ] ?? false; }
	function set_transient( $key, $value, $ttl ) {
		if ( 0 !== strpos( $key, 'llq_inspection_batch_' ) || $ttl < 1 || $ttl > 3600 ) { throw new RuntimeException( 'non-report write' ); }
		$GLOBALS['transients'][ $key ] = $value;
		return true;
	}
	function wp_date( $format, $time ) { return gmdate( $format, $time ); }
	function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
	function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
	function esc_url_raw( $url, $protocols ) { return $url; }
	function is_multisite() { return false; }
	function apply_filters( $hook, $default, ...$args ) { return $GLOBALS['filters'][ $hook ] ?? $default; }
	function add_action( ...$args ) {}
	function remove_action( ...$args ) {}
	function add_filter( ...$args ) {}
	function remove_filter( ...$args ) {}
	function wp_unslash( $value ) { return $value; }
	function admin_url( $path ) { return home_url( '/wp-admin/' . $path ); }
	function add_query_arg( $args, $path ) { return $path . '&' . http_build_query( $args ); }
	function wp_send_json_success( $value ) { throw new FixtureReply( json_encode( $value ), 200 ); }
	function wp_send_json_error( $message, $code ) { throw new FixtureReply( $message, $code ); }
	function check_ajax_referer( $action, $field ) { if ( 'llq_batch_verify' !== $action || ( $_POST[ $field ] ?? '' ) !== 'valid' ) { throw new FixtureReply( 'invalid', 403 ); } }
	function is_wp_error( $e ) { return $e instanceof WP_Error; }
	function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
	function wp_remote_retrieve_body( $r ) { return $r['body']; }
	function wp_remote_retrieve_header( $r, $key ) { return $r['headers'][ $key ] ?? ''; }
	function wp_safe_remote_get( $url, $args ) {
		if ( ! isset( $GLOBALS['response'][ $url ] ) || ! empty( $args['cookies'] ) || ! isset( $args['headers']['X-LLQ-Observe'] ) || $args['redirection'] ) {
			throw new RuntimeException( 'unexpected URL or transport' );
		}
		$GLOBALS['calls'][] = $url;
		if ( ! empty( $GLOBALS['interrupt'] ) ) { $GLOBALS['record']['undone'] = time(); }
		return $GLOBALS['response'][ $url ];
	}
	$wpdb = new class {
		public $prefix = 'test_';
		function prepare( $sql, $id ) { return $id; }
		function get_row( $id, $mode ) { return $GLOBALS['record']['id'] === $id ? $GLOBALS['record'] : null; }
	};
	set_error_handler( static function ( $type, $message, $file, $line ) {
		if ( error_reporting() & $type ) { throw new ErrorException( $message, 0, $type, $file, $line ); }
	} );
	$account = 1;
	$admin = true;
	$count = 0;
	$fallback = '';
	$types = $denied = $private = $meta = $response = $filters = $calls = array();
	$transients = array( 'llq_inspection_1' => array( 'untouched' ) );
	$options = array( 'blog_public' => '1' );
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$setup = static function ( $id, $key, $after, $before = '' ) {
		$mark = wp_generate_uuid4();
		$GLOBALS['meta'][ $id ][ SEO\meta_key( $key ) ] = $after;
		$GLOBALS['meta'][ $id ][ SEO\meta_key( $key . '_edit_stamp' ) ] = $mark;
		return array( 'post' => $id, 'field' => $key, 'after' => $after, 'before' => $before, 'status' => 'applied', 'will' => $after, 'was' => $before, 'route' => '', 'undo_stamp' => $mark );
	};
	$record = array( 'id' => wp_generate_uuid4(), 'undone' => 0 );
	$rows = array(
		$setup( 4, 'title', 'Sea & sky', 'Original' ), $setup( 4, 'description', 'Useful text' ),
		$setup( 4, 'canonical', get_permalink( 4 ) ), $setup( 4, 'keywords', 'Sea, Sky' ), $setup( 4, 'noindex', '1' ),
		$setup( 8, 'title', 'Better title' ),
		array( 'field' => 'description', 'post' => 11, 'status' => 'conflict' ),
		array( 'field' => 'image_alt', 'status' => 'applied', 'post' => 12 ),
		array( 'field' => 'internal_link', 'status' => 'applied', 'post' => 13 ),
		array( 'field' => 'focus', 'status' => 'applied', 'post' => 14 ),
	);
	$record['payload'] = json_encode( $rows );
	$plan = SEO\verification_plan( $record );
	$data = array( 'batch' => $record['id'], 'nonce' => 'valid', 'revision' => $plan['revision'] );
	$ajax = static function ( $stage, $token = '', $expected = 200, $extra = array() ) use ( &$data ) {
		$_POST = $extra + $data + array( 'stage' => $stage, 'token' => $token );
		try { SEO\batch_verification_ajax(); }
		catch ( FixtureReply $reply ) {
			expect_batch( $expected === $reply->getCode(), 'ajax ' . $stage . ' ' . $reply->getMessage() );
			return 200 === $expected ? json_decode( $reply->getMessage(), true ) : null;
		}
		throw new RuntimeException( 'AJAX did not return' );
	};
	expect_batch( 1 === $plan['skipped'] && 3 === $plan['other'] && array( 4, 8 ) === array_keys( $plan['pages'] ), 'exclude skipped, image, focus and links' );
	expect_batch( ! SEO\verification_plan( array( 'payload' => 'bad' ) + $record ), 'invalid record' );
	expect_batch( ! SEO\verification_plan( array( 'payload' => json_encode( array( $rows[0], $rows[0] ) ) ) + $record ), 'duplicate raw row' );
	$large = array();
	for ( $i=1; $i<=21; ++$i ) { $large[] = array( 'post' => $i ) + $rows[0]; }
	expect_batch( ! SEO\verification_plan( array( 'payload' => json_encode( $large ) ) + $record ), '20 pages only' );
	$admin = false;
	$ajax( 'start', '', 403 );
	$admin = true;
	$_SERVER['REQUEST_METHOD'] = 'GET';
	$ajax( 'read', '', 403 );
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$ajax( 'start', '', 403, array( 'nonce' => 'invalid' ) );
	$ajax( 'next', 'old', 409 );
	$ajax( 'start', '', 409, array( 'batch' => 'other' ) );
	$ajax( 'start', '', 409, array( 'revision' => 'old' ) );
	$options['llq_batch_verify_lock'] = array( 'until' => time() + 15 );
	$ajax( 'start', '', 409 );
	unset( $options['llq_batch_verify_lock'] );
	$job = $ajax( 'read' );
	expect_batch( '' === $job['token'] && ! $calls, 'opening report is local only' );
	$job = $ajax( 'start' );
	expect_batch( ! $calls && 2 === $job['total'], 'start is local only' );
	$target = SEO\verification_target( 4, $plan['pages'][4], false );
	expect_batch( 5 === count( $target ), 'all changed fields' );
	$denied[4] = true;
	expect_batch( ! SEO\verification_target( 4, $plan['pages'][4], false ), 'role changed' );
	$denied = array();
	$private[4] = true;
	expect_batch( ! SEO\verification_target( 4, $plan['pages'][4], false ), 'unpublished' );
	$private = array();
	$urls[4] = 'https://other.invalid/';
	expect_batch( ! SEO\verification_target( 4, $plan['pages'][4], false ), 'offsite rejected' );
	unset( $urls[4] );
	$types[4] = 'layout';
	expect_batch( ! SEO\verification_target( 4, $plan['pages'][4], false ), 'layout excluded' );
	$types = array();
	$old = $meta[4][ SEO\meta_key('title_edit_stamp') ];
	$meta[4][ SEO\meta_key('title_edit_stamp') ] = wp_generate_uuid4();
	expect_batch( ! isset( SEO\verification_target( 4, $plan['pages'][4], false )['title'] ), 'manual re-entry blocked' );
	$meta[4][ SEO\meta_key('title_edit_stamp') ] = $old;
	$form = static function ( $tags, $headers = array(), $fresh = true ) {
		return array( 'code' => 200, 'body' => '<html><head>' . $tags . '</head><body>Fixture</body></html>', 'headers' => $headers + array( 'content-type' => 'text/html' ) + ( $fresh ? array( 'cache-control' => 'no-store' ) : array() ) );
	};
	$tags = '<title>Sea &amp; sky</title><meta name="description" content="Useful text"><link rel="canonical" href="/page-4/"><meta name="KEYWORDS" content="Sea, Sky">';
	$valid = $form( $tags, array( 'x-robots-tag' => 'noindex' ) );
	$response[ get_permalink( 4 ) ] = $valid;
	$response[ get_permalink( 8 ) ] = $form( '<title>Before</title>' );
	if ( ! function_exists( 'curl_init' ) || ! defined( 'CURLOPT_RESOLVE' ) ) { echo "SKIP: curl required for simulated transport; $count passed\n"; exit; }
	$first = $ajax( 'next', $job['token'], 200, array( 'url' => 'https://other.invalid/' ) );
	expect_batch( array( get_permalink( 4 ) ) === $calls && 1 === $first['cursor'], 'one page per user click' );
	$ajax( 'next', $job['token'], 409 );
	$paused = $ajax( 'read' );
	expect_batch( 1 === count( $calls ) && 5 === $paused['counts']['符合预期'] && 1 === $paused['counts']['待验收'], 'pause/read preserves cursor and noindex header' );
	$account = 2;
	expect_batch( ! $ajax( 'read' )['token'], 'personal report' );
	$account = 1;
	$done = $ajax( 'next', $first['token'] );
	expect_batch( array( 8 ) === $done['retry'] && 1 === $done['counts']['未生效'], 'retry only the unmatched page' );
	$response[ get_permalink( 8 ) ] = $form( '<title>Better title</title>' );
	$retry = $ajax( 'retry', $done['token'] );
	$again = $ajax( 'next', $retry['token'] );
	expect_batch( 6 === $again['counts']['符合预期'] && 3 === count( $calls ) && get_permalink( 8 ) === $calls[2], 'retry keeps verified pages' );
	$meta[8][ SEO\meta_key('title') ] = 'Changed';
	$changed = $ajax( 'read' );
	expect_batch( 1 === $changed['counts']['已失效'] && ! $changed['retry'], 'edited field not retried' );
	$meta[8][ SEO\meta_key('title') ] = 'Better title';
	$denied[4] = true;
	$masked = $ajax( 'read' );
	expect_batch( 5 === $masked['counts']['已失效'] && false === strpos( json_encode( $masked ), 'Useful text' ), 'permission revoked hides evidence' );
	$denied = array();
	$opts = $options;
	$options['llq_output_settings'] = array( 'external' => array( 'description' ) );
	$delegated = SEO\verification_target( 4, $plan['pages'][4], false );
	$foreign = SEO\verification_sample( $delegated );
	expect_batch( '外部负责' === $foreign['description']['status'], 'no false local success after delegation' );
	$options = $opts;
	foreach ( array(
		array( $form( $tags . '<title>Another</title>' ), 'title', '输出冲突' ),
		array( $form( $tags . '<meta name="keywords" content="Sea, Sky">' ), 'keywords', '输出冲突' ),
		array( $form( $tags . '<meta name="description" content="External">' ), 'description', '输出冲突' ),
		array( $form( $tags . '<link rel="canonical" href="/other/">' ), 'canonical', '输出冲突' ),
		array( $form( $tags, array( 'x-robots-tag' => 'noindex', 'link' => array( '</page-4/>; rel=canonical' ) ) ), 'canonical', '符合预期' ),
		array( $form( $tags . '<meta name="robots" content="index">', array( 'x-robots-tag' => 'noindex' ) ), 'noindex', '输出冲突' ),
		array( $form( $tags . '<meta name="robots" content="noindex">' ), 'noindex', '符合预期' ),
		array( $form( $tags, array( 'x-robots-tag' => 'googlebot: noindex' ) ), 'noindex', '待核对' ),
		array( $form( $tags ), 'noindex', '未生效' ),
		array( $form( $tags, array(), false ), 'title', '未验证' ),
		array( $form( $tags, array( 'age' => '56' ) ), 'title', '未验证' ),
		array( $form( '<title>' . str_repeat( 'Long', 5000 ) . '</title>' ), 'title', '未验证' ),
		array( array( 'code' => 302, 'headers' => array( 'location' => home_url( '/new/' ) ) ), 'title', '未验证' ),
		array( array( 'code' => 404, 'body' => '', 'headers' => array() ), 'title', '未验证' ),
		array( new WP_Error( 'timeout', 'Timed out' ), 'title', '未验证' ),
	) as list( $fixture, $key, $status ) ) {
		$response[ get_permalink( 4 ) ] = $fixture;
		$result = SEO\verification_sample( $target );
		expect_batch( $status === $result[ $key ]['status'], $key . ' expected ' . $status . ' got ' . $result[ $key ]['status'] );
		expect_batch( mb_strlen( $result[ $key ]['actual'] ) <= 129, 'bounded result' );
	}
	$response[ get_permalink( 4 ) ] = $valid;
	$initial = $ajax( 'start', $again['token'] );
	$transients['llq_inspection_batch_1_' . $record['id']]['expires'] = time() - 1;
	$ajax( 'next', $initial['token'], 409 );
	$initial = $ajax( 'start' );
	$interrupt = true;
	$ajax( 'next', $initial['token'], 409 );
	$interrupt = false;
	$ajax( 'read', '', 409 );
	$row = array( 'status' => 'reverted' ) + $rows[0];
	$meta[4][SEO\meta_key('title')] = $row['before'];
	expect_batch( ! SEO\verification_target( 4, array( 'title' => $row ), true ), 'legacy undo missing marker' );
	$row['revert_stamp'] = wp_generate_uuid4();
	$meta[4][SEO\meta_key('title_edit_stamp')] = $row['revert_stamp'];
	$record['payload'] = json_encode( array( $row, array( 'status' => 'undo_conflict' ) + $rows[1] ) );
	$undo_plan = SEO\verification_plan( $record );
	$data['revision'] = $undo_plan['revision'];
	$response[ get_permalink( 4 ) ] = $form( '<title>Original</title>' );
	$initial = $ajax( 'start' );
	$undo = $ajax( 'next', $initial['token'] );
	expect_batch( 'Original' === $undo['rows'][0]['expected'] && '符合预期' === $undo['rows'][0]['status'] && 1 === count( $undo['rows'] ), 'undo checks prior value only' );
	expect_batch( array( 'untouched' ) === $transients['llq_inspection_1'] && $options === $opts, 'ordinary report and settings unchanged' );
	echo "Batch verification: $count passed\n";
}
