<?php
/** php tests/headings118-probes.php [local WordPress root] — no HTTP or database access. */
namespace LocalSearchSEO {
	function owns_output( $field, $id ) { return false; }
	function audit_link_key( $url, $base ) { return $url; }
	function topic_analysis( $options, $parts, $slug ) { return $parts; }
}
namespace {
	use LocalSearchSEO as L;
	if ( PHP_SAPI !== 'cli' ) { exit( 2 ); }
	define( 'ABSPATH', isset( $argv[1] ) ? rtrim( $argv[1], '/\\' ) . '/' : __DIR__ . '/' );
	define( 'WPINC', 'wp-includes' );
	function get_option( $name, $default = false ) { return $default; }
	function get_permalink( $id ) { return 'https://example.test/guide/'; }
	class WP_Post { public $ID = 17, $post_content = ''; }
	if ( ! empty( $argv[1] ) ) {
		$core = rtrim( $argv[1], '/\\' ) . '/wp-includes/';
		function _canonical_charset( $charset ) { return 'UTF-8'; }
		function is_utf8_charset( $charset = null ) { return true; }
		foreach ( array( 'compat', 'compat-utf8', 'utf8', 'formatting', 'kses', 'http', 'class-wp-token-map', 'html-api/html5-named-character-references' ) as $file ) {
			if ( is_file( $core . $file . '.php' ) ) { require $core . $file . '.php'; }
		}
		foreach ( array( 'span', 'text-replacement', 'attribute-token', 'decoder', 'tag-processor' ) as $type ) {
			require $core . 'html-api/class-wp-html-' . $type . '.php';
		}
	} else {
		function wp_html_excerpt( $v, $n, $suffix = '' ) { return mb_substr( $v, 0, $n ) . ( mb_strlen( $v ) > $n ? $suffix : '' ); }
	}
	foreach ( array( 'content-checks', 'geo-detection', 'public-content', 'audit-screen', 'editor-check' ) as $name ) {
		require_once dirname( __DIR__ ) . '/local-search-seo/includes/' . $name . '.php';
	}
	set_error_handler( static function ( $type, $msg, $path, $line ) {
		if ( error_reporting() & $type ) { throw new ErrorException( $msg, 0, $type, $path, $line ); }
	} );
	$passed = 0;
	function check_heading( $condition, $why ) {
		if ( ! $condition ) { throw new RuntimeException( $why ); }
		++$GLOBALS['passed'];
	}
	function heading_doc( $body ) {
		$dom = new DOMDocument();
		@$dom->loadHTML( '<?xml encoding="UTF-8"?><html><body><main>' . $body . '</main></body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		return new DOMXPath( $dom );
	}
	function body_jump( $html ) {
		$doc = heading_doc( $html );
		return L\public_outline_check( $doc, $doc->query( '//main' )->item( 0 ) );
	}

	$title = '<h1 class="wp-block-post-title">Guide</h1>';
	$builder = '<div class="elementor-widget-heading"><h1>GUIDE<span hidden>private</span></h1></div>';
	$pair = L\public_heading_check( heading_doc( $title . $builder ) );
	check_heading( 2 === $pair['count'] && '待核对' === $pair['status'], 'two visible headings' );
	check_heading( false !== strpos( $pair['detail'], '同名' ) && false !== strpos( $pair['detail'], '仅在本页' ), 'specific per-page advice' );
	check_heading( false === strpos( $pair['detail'], 'private' ), 'hidden heading decoration omitted' );
	check_heading( false !== strpos( $pair['detail'], '未计算' ), 'no computed-css claim' );
	$plain = L\public_heading_check( heading_doc( $title . str_replace( 'GUIDE', 'Support', $builder ) ) );
	check_heading( false === strpos( $plain['detail'], '同名' ) && false === strpos( $plain['detail'], '仅在本页' ), 'do not equate different headings' );
	$toc = '<aside><h3>On this page</h3><a href="#a">A</a><a href="#b">B</a></aside>';
	$story = '<article>' . $title . $toc . '<h2 id="a">Start</h2><h2 id="b">Finish</h2></article>';
	$hint = L\public_heading_check( heading_doc( $story ) );
	check_heading( '提示' === $hint['status'] && false !== strpos( $hint['detail'], '侧栏' ) && ! body_jump( $story ), 'article toc not a jump' );
	check_heading( 'Guide' === $hint['single'], 'retain original heading case' );
	$hidden = '<div aria-hidden="true">' . $builder . '</div><h1 style="DISPLAY:none !important">Hidden</h1><template><h1>Placeholder</h1></template>';
	check_heading( 1 === L\public_heading_check( heading_doc( $title . $hidden ) )['count'], 'hidden titles excluded' );
	$nav = '<nav><h5>Nav</h5></nav><div role="navigation"><h4>Nav</h4></div><div class="wp-block-comments"><h6>A</h6></div>';
	check_heading( ! body_jump( $title . $nav . $hidden . '<h2>Test</h2>' ), 'exclude auxiliary and hidden markup' );
	$jump = body_jump( $title . $nav . '<h3>Setup</h3>' );
	check_heading( 1 === $jump['count'] && false !== strpos( $jump['detail'], 'H1 → H3「Setup」' ) && false !== strpos( $jump['detail'], 'H2' ), 'first correction label' );
	$card = '<article class="story-card"><h3><a href="/one/">First</a></h3></article>';
	$list = L\archive_outline_check( heading_doc( $title . str_repeat( $card, 12 ) ) );
	check_heading( 1 === $list['count'] && 'archive_headings' === $list['rule'] && ! empty( $list['pattern'] ), 'one shared template fix' );
	check_heading( false !== strpos( $list['detail'], '卡片' ), 'direct to list component' );
	$different = L\archive_outline_check( heading_doc( $title . str_replace( 'story-card', 'news-card', $card ) ) );
	$other = L\archive_outline_check( heading_doc( $title . str_replace( 'First', 'Another', $card ) ) );
	check_heading( $different['pattern'] !== $list['pattern'] && $other['pattern'] === $list['pattern'], 'group by structure, not text' );
	check_heading( ! L\archive_outline_check( heading_doc( $title . '<h2>Stories</h2>' . $card ) ), 'valid hierarchy' );
	check_heading( 1 === L\archive_outline_check( heading_doc( str_repeat( '<h2>Articles</h2>' . str_replace( 'h3', 'h4', $card ), 4 ) ) )['count'], 'group recurring identical gaps' );
	$rows = array();
	foreach ( array( $list, $other, $different, $list ) as $i => $check ) {
		$rows[] = array( 'object' => 'test:' . $i, 'noindex' => 3 === $i, 'review' => array(
			'taxonomy' => $i ? 'topic' : '', 'archive_gap' => true, 'archive_pattern' => $check['pattern'], 'heading' => $check['detail'],
		) );
	}
	$groups = L\coverage_archive_groups( $rows, array_keys( $rows ) );
	check_heading( 1 === count( $groups ) && array( 0, 1 ) === $groups[0]['members'], 'cross archive correlation excludes noindex and unrelated cards' );
	check_heading( false !== strpos( $groups[0]['label'], 'H1 → H3' ) && false !== strpos( $rows[1]['review']['heading'], 'Another' ), 'preserve concrete evidence' );
	$terms = array(
		array( 'object' => 'term:region:8', 'review' => array( 'taxonomy' => 'region', 'term_heading' => 'District' ) ),
		array( 'object' => 'term:region:8:page:2', 'review' => array( 'taxonomy' => 'region', 'term_heading' => 'District' ) ),
	);
	check_heading( ! L\coverage_archive_groups( $terms, array_keys( $terms ) ), 'a single term paged is not duplicate H1' );
	$terms[] = array( 'object' => 'term:region:12', 'review' => $terms[0]['review'] );
	$shared = L\coverage_archive_groups( $terms, array_keys( $terms ) );
	check_heading( array( 0, 2 ) === $shared[0]['members'], 'distinct term duplicates retained' );
	if ( class_exists( 'WP_HTML_Tag_Processor' ) ) {
		$article = new WP_Post();
		$article->post_content = $title . $toc . '<div>' . str_repeat( '文', 640 ) . '</div>';
		$codes = array();
		$metrics = L\editor_content_review( $article, '', '', '', array( 'title' => 'local', 'description' => 'local' ), static function ( $code ) use ( &$codes ) { $codes[] = $code; } );
		check_heading( 1 === $metrics['headings'] && in_array( 'no_subheads', $codes, true ), 'toc alone cannot satisfy long article subheads' );
		$cases = array( $toc, $hidden, $nav, '<div class="sidebar"><div><h6>Nested</h6></div></div>', '<svg><h4>Label</h4></svg>', '<div hidden><h2>Skip</h2><img src="no-alt.png"></div>' );
		foreach ( $cases as $markup ) {
			$post = (object) array( 'ID' => 1, 'post_content' => $title . $markup . '<h2>First</h2>' );
			$bits = L\content_findings( $post, 'Guide', '', '' );
			check_heading( ! ( $bits & 12 ), 'no hidden or auxiliary heading warning' );
			check_heading( empty( L\audit_current_body_evidence( $post )['headings'] ), 'no erroneous saved evidence' );
			check_heading( empty( L\editor_check_locations( $post->post_content )['headings'] ), 'no erroneous draft evidence' );
			if ( false !== strpos( $markup, 'no-alt' ) ) { check_heading( 2 === $bits, 'leave image scanning intact' ); }
			$post->post_content .= '<h4>Unsafe</h4>';
			$bits = L\content_findings( $post, 'Guide', '', '' );
			$draft = L\editor_check_locations( $post->post_content )['headings'];
			$stored = L\audit_current_body_evidence( $post )['headings'];
			check_heading( 4 === ( $bits & 12 ) && 1 === $draft['count'] && 1 === count( $stored ), 'visible jump remains' );
			check_heading( false !== strpos( $stored[0], '第 ' . $draft['index'] . ' 个标题 · H2 → H4' ), 'consistent ordinals' );
		}
	} else {
		echo "SKIP: pass a WordPress core directory for the saved-body and editor parity checks\n";
	}
	echo "Headings: $passed passed\n";
}
