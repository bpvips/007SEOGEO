<?php
/** php tests/ai-explanations-probes.php [WordPress core directory]. No site bootstrap, DB, HTTP, or credentials. */
namespace LocalSearchSEO {
	function audit_state() { return $GLOBALS['snapshot']; }
	function audit_page_issues( $id ) {
		if ( 17 !== $id ) { throw new \RuntimeException( 'Unexpected page' ); }
		++$GLOBALS['reads'];
		return $GLOBALS['flags'];
	}
	function audit_issue_advice( $key ) { return 'Never expose this advice'; }
	function audit_link_key( $url, $base ) { return $url; }
	function is_homepage_id( $id ) { return false; }
	function resolve_title( $id, $ignore, $name ) { return $name; }
	function optional_module( $key ) { return true; }
}
namespace {
	use LocalSearchSEO\AI as AI;
	if ( 'cli' !== PHP_SAPI ) { exit( 2 ); }
	define( 'ABSPATH', isset( $argv[1] ) ? rtrim( $argv[1], '/\\' ) . '/' : __DIR__ . '/' );
	class WP_Post {
		public $ID = 17, $post_title = 'Reading guide', $post_content = '', $post_excerpt = '';
		public $post_status = 'publish', $post_password = '', $post_type = 'post', $post_name = 'reading-guide';
	}
	function get_option( $key, $fallback = false ) { return $GLOBALS['options'][ $key ] ?? $fallback; }
	function get_post_meta( $id, $key ) { return $GLOBALS['meta'][ $key ] ?? ''; }
	function get_permalink( $id ) { return home_url( '/private-slug/' ); }
	function home_url( $path = '' ) { return 'https://example.invalid' . $path; }
	function apply_filters( $key, $value ) { return $value; }
	function strip_shortcodes( $text ) { return $text; }
	function expect_check( $ok, $label ) {
		if ( ! $ok ) { throw new RuntimeException( $label ); }
		++$GLOBALS['checks'];
	}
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
		// Only the empty body is exercised in the core-free tests.
		class WP_HTML_Tag_Processor {
			function __construct( $text ) { if ( '' !== $text ) { throw new RuntimeException( 'Core HTML processor required' ); } }
			function next_token() { return false; }
		}
		function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
		function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
		function wp_strip_all_tags( $value ) { return trim( strip_tags( $value ) ); }
		function esc_url_raw( $value ) { return $value; }
		function trailingslashit( $value ) { return rtrim( $value, '/' ) . '/'; }
		function untrailingslashit( $value ) { return rtrim( $value, '/' ); }
	}
	foreach ( array( 'metadata', 'output', 'content-checks', 'excerpt', 'editor-check', 'ai-explanations' ) as $file ) {
		require_once dirname( __DIR__ ) . '/local-search-seo/includes/' . $file . '.php';
	}
	$checks = $reads = 0;
	$post = new WP_Post();
	$options = array( 'blog_public' => 1 );
	$snapshot = array( 'snapshot' => 0, 'run' => 0, 'pending' => 0, 'stale' => false );
	$meta = array();
	$flags = array( 'shared_desc', 'duplicate', 'same_body', 'no_incoming', 'private-slug' );
	expect_check( array( 'missing' ) === array_keys( AI\local_checks( $post ) ), 'missing local description' );
	$post->post_excerpt = 'This is the actual article excerpt, not a missing field.';
	expect_check( ! AI\local_checks( $post ), 'automatic excerpt counts' );
	$post->post_title = '';
	expect_check( isset( AI\local_checks( $post )['empty_title'] ), 'empty title' );
	$post->post_title = 'Reading guide';
	$meta['_local_search_seo_title'] = 'Secret phrase | Secret phrase';
	$meta['_local_search_seo_description'] = 'A short description';
	$meta['_local_search_seo_focus'] = 'Not in title';
	$local = AI\local_checks( $post );
	expect_check( isset( $local['title_repeat'], $local['desc_brief'], $local['focus_title'] ), 'local saved fields' );
	expect_check( false === strpos( implode( '', $local ), 'Secret phrase' ), 'no saved text in labels' );
	$meta['_local_search_seo_description'] = 'Reading guide';
	$local = AI\local_checks( $post );
	expect_check( isset( $local['desc_title'] ) && ! isset( $local['desc_brief'] ), 'match takes priority over brevity' );
	$options['llq_output_settings'] = array( 'external' => array( 'title', 'description', 'robots', 'canonical' ) );
	$meta['_local_search_seo_priority'] = $meta['_local_search_seo_noindex'] = '1';
	$meta['_local_search_seo_canonical'] = home_url( '/other/' );
	expect_check( ! AI\local_checks( $post ), 'delegated fields' );
	$options['llq_output_settings'] = array();
	$local = AI\local_checks( $post );
	expect_check( isset( $local['conflict'], $local['alternate'] ) && 5 === count( $local ), 'priority and cap' );
	expect_check( false === strpos( implode( '', $local ), 'example.invalid' ), 'no canonical URL' );
	$meta = array( '_local_search_seo_priority' => '1' );
	expect_check( ! $reads, 'no incomplete snapshot lookup' );
	$snapshot['snapshot'] = 9;
	foreach ( array( 'pending', 'stale', 'run' ) as $field ) {
		$snapshot[$field] = 1;
		expect_check( ! AI\local_checks( $post ) && ! $reads, 'skip invalid snapshot ' . $field );
		$snapshot[$field] = 0;
	}
	$post->post_status = 'draft';
	expect_check( ! AI\local_checks( $post ) && ! $reads, 'draft excludes cross-page findings' );
	$post->post_status = 'publish';
	$local = AI\local_checks( $post );
	expect_check( 1 === $reads && 2 === count( $local ) && isset( $local['shared_desc'], $local['no_incoming'] ), 'only verified snapshot flags' );
	$options['llq_output_settings']['external'] = array( 'description' );
	$meta = array();
	expect_check( ! AI\local_checks( $post ), 'external description and non-priority' );
	$post->post_password = '0';
	expect_check( ! AI\local_checks( $post ) && 2 === $reads, 'password protected' );
	$post->post_password = '';
	$post->post_content = str_repeat( 'x', LocalSearchSEO\EDITOR_CHECK_LIMIT + 1 );
	expect_check( ! AI\local_checks( $post ) && 2 === $reads, 'large bodies skipped' );
	if ( isset( $argv[1] ) ) {
		$snapshot['snapshot'] = 0;
		$post->post_content = '<h2>Good</h2><h3>Level three</h3><img alt="" src="photo.jpg">';
		expect_check( ! AI\local_checks( $post ), 'valid hierarchy and explicit empty Alt' );
		$post->post_content = '<h3>Secret heading</h3><h1>Name</h1><h1>Again</h1><img src="https://example.invalid/a"><p>' .
			str_repeat( 'Private original paragraph ', 8 ) . '</p><p>' . str_repeat( 'Private original paragraph ', 8 ) . '</p>';
		$local = AI\local_checks( $post );
		expect_check( isset( $local['image_alt'], $local['headings'], $local['many_h1'], $local['repeat_paragraph'] ), 'core tags and repeated paragraphs' );
		expect_check( ! preg_match( '/Secret heading|Private original|example.invalid/', implode( '', $local ) ), 'no original evidence' );
	} else {
		echo "SKIP: pass a local WordPress core directory for HTML parser cases\n";
	}
	echo "AI explanations: $checks passed\n";
}
