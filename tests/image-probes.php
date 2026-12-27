<?php
// php tests/image-probes.php [path-to-wordpress] — local DOM and XML, no HTTP or database.
namespace LocalSearchSEO {
	function output_seo_provider() { return $GLOBALS['delegated_provider'] ?? ''; }
	function url_origin( $url ) { return array( $url['scheme'], strtolower( $url['host'] ), $url['port'] ?? 443 ); }
	function inspection_scope( $url ) { return 0 === strpos( $url, 'https://example.test/' ); }
	function seo_plain_text( $text ) { return trim( strip_tags( $text ) ); }
	function route_public_post( $id ) { return true; }
	function is_layout_type( $type ) { return false; }
	function social_profile( $id ) { return $GLOBALS['social'] ?? array(); }
	function has_local_noindex( $id ) { return false; }
	function has_local_alternate_canonical( $id, $url ) { return false; }
}
namespace {
	use LocalSearchSEO as L;

	if ( 'cli' !== PHP_SAPI ) { exit( 2 ); }
	define( 'ABSPATH', isset( $argv[1] ) ? rtrim( $argv[1], '/\\' ) . '/' : __DIR__ . '/' );
	define( 'HOUR_IN_SECONDS', 3600 );
	$options = array( 'llq_image_map' => array( 'enabled' => true ), 'blog_public' => 1 );
	class WP_Post { public $post_type = 'page'; public $post_content = ''; }
	function get_option( $k, $default = false ) { return $GLOBALS['options'][$k] ?? $default; }
	function get_current_user_id() { return 7; }
	function get_transient( $key ) { return 'llq_sitemap_7' === $key ? $GLOBALS['record'] : false; }
	function get_post( $id ) { return new WP_Post(); }
	function get_permalink( $id ) { return 'https://example.test/page/'; }
	function get_post_thumbnail_id( $post ) { return 0; }
	function apply_filters( $key, $value ) { return $value; }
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
		function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
	}
	foreach ( array( 'inspection-comparison', 'sitemap-inspection', 'image-sitemap', 'image-report', 'public-links', 'coverage-screen', 'sample-state', 'image-bulk' ) as $file ) {
		require_once dirname( __DIR__ ) . '/local-search-seo/includes/' . $file . '.php';
	}
	set_error_handler( static function ( $severity, $msg ) {
		if ( error_reporting() & $severity ) { throw new RuntimeException( $msg ); }
	} );
	$count = 0;
	function verify_image_test( bool $condition, string $label ) {
		if ( ! $condition ) { throw new RuntimeException( 'FAIL ' . $label ); }
		++$GLOBALS['count'];
	}
	function read_images( string $html, string $url = '' ) {
		$dom = new DOMDocument();
		$dom->loadHTML( '<html><body>' . $html . '</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		return L\public_image_report( new DOMXPath( $dom ), $url );
	}
	$gallery = read_images( '<div class="product-gallery">' . str_repeat( '<button aria-label="Switch variant"><img src="thumb.jpg" width="44" height="44" alt=""></button>', 184 ) . '</div>' );
	verify_image_test( 184 === $gallery['groups']['gallery'] && 0 === $gallery['missing'] && 0 === $gallery['unnamed_controls'], 'named gallery is one group' );
	verify_image_test( ! $gallery['content_images'] && ! $gallery['examples'] && 'passed' === L\coverage_priority( array( 'fresh' => true, 'title' => array(), 'images' => $gallery ) ), 'gallery does not imply missing main image' );
	$linked = read_images( '<figure class="wp-block-gallery"><figure class="wp-block-image"><a href="/full.jpg"><img alt="Workshop" src="/workshop.jpg"></a></figure></figure>', 'https://example.test/page/' );
	verify_image_test( 1 === $linked['content_images'] && '' !== $linked['keys'], 'a linked WordPress gallery image can be a content image' );
	$cases = read_images( '<a href="/demo"><img alt=""><img alt=""><span hidden>hidden caption</span></a><button aria-labelledby="caption"><img alt=""></button><span id="caption">Next</span><button><img alt="">Show</button><img alt="" role="presentation"><img alt="" src="/page.jpg"><img src="logo.png?token=private"><button hidden><img alt=""></button>' );
	verify_image_test( 1 === $cases['unnamed_controls'] && 2 === $cases['groups']['unnamed'] && 2 === $cases['groups']['named'], 'label reference, text and unnamed link deduplication' );
	verify_image_test( 1 === $cases['groups']['decorative'] && 1 === $cases['groups']['other'] && 1 === $cases['missing'] && 6 === $cases['empty'], 'distinguish no attribute, empty and decorative' );
	verify_image_test( false === strpos( serialize( $cases ), 'token=' ), 'no image query in evidence' );
	$empty_button = read_images( '<button aria-labelledby="missing"><img alt=""></button>' );
	verify_image_test( 1 === $empty_button['unnamed_controls'] && 'review' === L\coverage_priority( array( 'fresh' => true, 'title' => array(), 'images' => $empty_button ) ), 'broken label is not a control name' );
	$url = 'https://example.test/';
	$d = read_images( '<img alt="A" data-src="/a.jpg"><img alt="B" data-srcset="b.jpg 2x"><picture><source srcset="c.jpg"><img alt="C"></picture><img alt="D" src="https://cdn.example.test/d.jpg?token=secret"><img loading="lazy" src="/ok.jpg" srcset="/ok.jpg 1x" alt="E">', $url );
	verify_image_test( 3 === $d['discovery']['fallback'] && 2 === $d['discovery']['lazy'] && 3 === $d['discovery']['responsive'], 'native lazy fallback and responsive markup' );
	verify_image_test( 1 === $d['discovery']['external'] && 1 === $d['discovery']['unmatched'] && 128 === strlen( $d['keys'] ) && false === strpos( serialize( $d ), 'secret' ), 'only distinct unsigned image URLs can match the map' );
	verify_image_test( 0 === $gallery['discovery']['fallback'] && false !== strpos( L\public_image_summary( $d ), 'CDN' ), 'image source evidence hints' );
	$index = $url . 'wp-sitemap.xml';
	$map = $url . 'wp-sitemap-llqimages-page-1.xml';
	$attrs = 'xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:pic="http://www.google.com/schemas/sitemap-image/1.1"';
	$pic = '<pic:image><pic:loc>https://cdn.example.test/item.jpg?token=secret</pic:loc></pic:image>';
	$leaf = L\sitemap_parse_xml( "<urlset $attrs><url><loc>{$url}materials/</loc>$pic$pic</url></urlset>" );
	$root = L\sitemap_parse_xml( "<sitemapindex $attrs><sitemap><loc>$map</loc></sitemap></sitemapindex>" );
	verify_image_test( 1 === $leaf['locations'][ $url . 'materials/' ]['image_data'] && false === strpos( serialize( $leaf ), 'secret' ), 'real namespace, unique locations and no retained image URLs' );
	$bad = L\sitemap_parse_xml( "<urlset $attrs><url><loc>{$url}materials/</loc><pic:image><pic:loc>/invalid</pic:loc></pic:image></url></urlset>" );
	verify_image_test( -1 === $bad['locations'][ $url . 'materials/' ]['image_data'], 'invalid image XML cannot prove coverage' );
	verify_image_test( array( 'page', 2 ) === L\image_child_parts( $url . '?sitemap=llqimages&sitemap-subtype=page&paged=2' ), 'plain permalinks' );
	verify_image_test( array( 'taxonomies-tag', 'llqimages-page' ) === L\image_map_preferences( array( 'taxonomies-tag' ) ), 'image child requested within budget' );
	$source = array( 'core' => array( 'url' => $index, 'enabled' => true ) );
	$inventory = array( $index => $root, $map => $leaf );
	$digest = L\image_map_digest( $inventory, $source );
	verify_image_test( 1 === $digest['sampled'] && ! empty( $digest['complete']['page'] ) && false === strpos( serialize( $digest ), 'https:' ), 'digest excludes URLs' );
	$base = array( 'title' => array( 'count' => 1 ), 'fresh' => true, 'images' => array( 'content_images' => 1, 'eligibility' => L\image_coverage_context( array( 'content_id' => 1 ) ) ) );
	$rows = array();
	foreach ( array( 'materials', 'about', 'craft', 'uncertain', 'about' ) as $name ) {
		$rows[] = array( 'url' => $url . $name . '/', 'final' => $url . $name . '/' ) + $base;
	}
	$rows[2]['images']['eligibility']['reason'] = 'Excluded';
	$rows[3]['fresh'] = false;
	$record = array( 'time' => time(), 'image_map' => $digest );
	$summary = L\image_coverage_enrich( $rows );
	verify_image_test( array( 1, 1, 1, 1 ) === array_slice( array_values( $summary ), 0, 4 ), 'direct URLs deduplicated, separate listed, gap, exclusion, unknown' );
	verify_image_test( ! empty( $rows[4]['image_map']['gap'] ) && false !== strpos( $rows[4]['image_map']['label'], '主图' ), 'specific recovery advice for template-only images' );
	verify_image_test( 50.0 === $summary['percent'], 'coverage denominator excludes unavailable and excluded pages' );
	$third_party = L\sitemap_parse_xml( "<urlset $attrs><url><loc>{$url}materials/</loc><pic:image><pic:loc>{$url}photo.jpg</pic:loc></pic:image></url></urlset>" );
	$source_xml = $url . 'other.xml';
	$combined = $inventory + array( $source_xml => $third_party );
	$record['image_map'] = L\image_map_digest( $combined, $source );
	$pair = read_images( '<img src="/photo.jpg"><img data-src="/photo-320.jpg"><img src="/signed.jpg?private=1">', $url . 'materials/' );
	$rows[0]['images']['keys'] = $pair['keys'];
	$exact = L\image_coverage_enrich( $rows );
	verify_image_test( 1 === $exact['listed'] && 1 === $exact['matched'] && 2 === $exact['tested'], 'third-party XML combines evidence without page duplication or thumbnail guessing' );
	verify_image_test( '' === L\image_url_key( $url . 'photo.jpg?token=abc' ) && '' === L\image_url_key( 'data:image/jpeg,foo', $url ), 'no signed or inline URL fingerprint' );
	$partial = $rows;
	$record['image_map'] = L\image_map_digest( array( $source_xml => $third_party ), array() );
	$other = L\image_coverage_enrich( $partial );
	verify_image_test( 1 === $other['listed'] && 0 === $other['missing'] && 2 === $other['unknown'], 'third-party absence never implies full sitemap coverage' );
	$empty = array( $rows[3] );
	verify_image_test( null === L\image_coverage_enrich( $empty )['percent'], 'zero denominator unavailable' );
	$inventory[$index]['locations'][ $url . 'wp-sitemap-llqimages-page-2.xml' ] = array( 'count' => 1 );
	$record['image_map'] = L\image_map_digest( $inventory, $source );
	verify_image_test( 0 === L\image_coverage_enrich( $rows )['missing'] && 'unknown' === $rows[4]['image_map']['state'], 'partial XML cannot prove missing' );
	$inventory[$url . 'wp-sitemap-llqimages-page-2.xml'] = $third_party;
	$combined = L\image_map_digest( $inventory, $source );
	verify_image_test( ! empty( $combined['complete']['page'] ) && 2 === $combined['sampled'], 'all image partitions actually read' );
	$inventory[$index]['invalid'] = 1;
	verify_image_test( ! L\image_map_digest( $inventory, $source )['complete'], 'invalid core index cannot prove absence' );
	$record['image_map'] = $digest;
	$record['time'] -= 3700;
	verify_image_test( 0 === L\image_coverage_enrich( $rows )['missing'], 'expired report is not current evidence' );
	$record['time'] = time();
	$GLOBALS['delegated_provider'] = 'third-party';
	verify_image_test( 0 === L\image_coverage_enrich( $rows )['missing'], 'delegation cannot prove missing' );
	$GLOBALS['delegated_provider'] = '';
	$options['llq_image_map'] = array();
	$record['image_map'] = array();
	$unknown_rows = $rows;
	$off = L\image_coverage_enrich( $unknown_rows );
	verify_image_test( 'off' === $off['mode'] && !$off['unknown'] && !$off['missing'] && 3 === $off['skipped'] && null === $off['percent'], 'disabled map creates no coverage errors' );
	$record['image_map'] = L\image_map_digest( array( $source_xml => $third_party ), array() );
	$elsewhere = L\image_coverage_enrich( $unknown_rows );
	verify_image_test( $elsewhere['other_evidence'] && 1 === $elsewhere['listed'] && 0 === $elsewhere['missing'], 'external positive evidence survives disabled switch' );
	$options['llq_image_map'] = array( 'enabled' => true );
	$GLOBALS['social'] = array( 'omit' => '1' );
	verify_image_test( ! empty( L\image_coverage_context( array( 'content_id' => 1 ) )['reason'] ), 'manual image omission distinguished' );
	if ( isset( $argv[1] ) ) {
		$html = '<button aria-label="View"><img src="thumb.jpg"></button><img alt="" src="decorative.jpg"><img src="body.jpg"><a aria-label="Next" href="/next"><img src="x.jpg"></a><img src="last.jpg">';
		verify_image_test( array( 3, 5 ) === array_keys( L\image_bulk_list( $html ) ), 'skip control images and explicit empty alt without renumbering' );
		verify_image_test( ! L\image_bulk_patch( $html, array( 1 => 'old selection' ) ) && ! L\image_bulk_patch( $html, array( 2 => 'empty' ) ), 'reject unsafe targets' );
		$updated = L\image_bulk_patch( $html, array( 3 => 'Body', 5 => 'Last' ) );
		verify_image_test( 2 === count( $updated[1] ) && ! L\image_bulk_list( $updated[0] ), 'multi-image update preserves indices' );
	}
	echo "Image coverage and controls: $count passed\n";
}
