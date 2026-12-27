<?php
/** CLI-only regression checks for listing discovery, with no external requests or WordPress writes. */
if ( PHP_SAPI !== 'cli' ) { exit( 2 ); }

use LocalSearchSEO as L;

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'LocalSearchSEO\PLUGIN_NAME', 'Fixture' );
function get_current_user_id() { return 19; }
function get_option( $key, $default = false ) { return $GLOBALS['options'][ $key ] ?? $default; }
function get_transient( $key ) { return $GLOBALS['samples'][ $key ] ?? false; }
function set_transient( $key, $data, $ttl ) { $GLOBALS['samples'][ $key ] = $data; return true; }
function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
function get_taxonomies() { return array(); }
function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
function esc_url_raw( $url, $protocols ) { return filter_var( $url, FILTER_VALIDATE_URL ) ? $url : ''; }
function home_url( $path ) { return 'https://example.test' . $path; }
function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
function untrailingslashit( $s ) { return rtrim( $s, '/' ); }
function apply_filters( $name, $value ) { return 'local_search_seo_pagination_keys' === $name ? array( 'course_pg' ) : $value; }
function is_multisite() { return false; }
function is_wp_error( $err ) { return false; }
function audit_state() { return array( 'snapshot' => 1, 'stale' => 0, 'pending' => 0, 'run' => 0 ); }
class WP_Http {
	public static function make_absolute_url( $url, $base ) {
		return '/' === $url[0] ? home_url( $url ) : $url;
	}
}
$wpdb = new class {
	public $prefix = 'lab_';
	public $last_error = '';
	public function prepare( $query, ...$args ) { return $query; }
	public function get_col( $query ) { return array( 42 ); }
};
$inc = dirname( __DIR__ ) . '/local-search-seo/includes/';
foreach ( array( 'metadata', 'content-checks', 'incoming', 'inspection', 'coverage', 'coverage-screen', 'site-links' ) as $file ) {
	require_once $inc . $file . '.php';
}
set_error_handler( static function ( $type, $msg, $path, $line ) {
	if ( error_reporting() & $type ) { throw new ErrorException( $msg, 0, $type, $path, $line ); }
} );

$checks = 0;
function expect_paging( $actual, $name ) {
	if ( ! $actual ) { throw new RuntimeException( $name ); }
	++$GLOBALS['checks'];
}
function fixture_dom( string $links ): DOMXPath {
	$doc = new DOMDocument();
	$doc->loadHTML( '<html><head><title>Demo</title></head><body>' . $links . '</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
	return new DOMXPath( $doc );
}
function fixture_row( string $path, string $links, string $object ): array {
	$url = home_url( $path );
	return array(
		'url' => $url, 'final' => $url, 'code' => 200, 'home' => '/' === $path, 'fresh' => true,
		'label' => 'sample', 'title' => array( 'value' => $path ), 'time' => time(), 'object' => $object, 'noindex' => false,
		'alternate' => false, 'anchors' => L\site_link_sample( fixture_dom( $links ), $url, array( 'kind' => 'page' ) ),
	);
}
function fixture_entry( string $path, string $links, string $cache = 'fresh' ): array {
	$url = home_url( $path );
	$fields = array( 'title' => array( array( 'value' => 'Catalogue' ) ), 'description' => array( array( 'value' => 'Seasonal products' ) ),
		'canonical' => array( array( 'value' => home_url( '/catalog/' ) ) ),
		'Open Graph' => array( array( 'value' => 'og:url: ' . home_url( '/catalog/' ) ) ) );
	$sample = L\public_link_sample( fixture_dom( $links ), $url, array(), 'fresh' === $cache, $fields, $cache );
	L\remember_link_sample( $url, $sample );
	return $sample;
}
function fixture_graph( string $pager, bool $connected = true ): array {
	$state = array( 'run' => 'demo', 'links_version' => 1, 'cursor' => 3, 'notes' => array() );
	$GLOBALS['samples'][ L\coverage_part( $state, 0 ) ] = array(
		fixture_row( '/', $connected ? '<a href="/catalog/">Catalog</a>' : 'No listing', 'home' ),
		fixture_row( '/catalog/', $pager, 'archive:products' ),
		fixture_row( '/item/', 'Item', 'content:42' ),
	);
	return L\site_link_report( $state );
}

$base = home_url( '/catalog/' );
$to_product = '<article><a href="/item/">Item</a><a href="/item/#details">Again</a></article>';
foreach ( array( 'llq_pg', 'page', 'paged', 'query-page', 'query-7-page', 'product-page', 'catalog_widget_page', 'list-2_paged', 'course_pg', '/' ) as $parameter ) {
	$GLOBALS['samples'] = array();
	$second = '/catalog/' . ( '/' === $parameter ? 'page/2/' : '?' . $parameter . '=2' );
	$third = '/catalog/' . ( '/' === $parameter ? 'page/3/' : '?' . $parameter . '=3' );
	$direct = '<a href="' . $second . '">Next</a>';
	expect_paging( L\public_next_page( $base, home_url( $second ) ), $parameter . ' next' );
	expect_paging( ! L\public_next_page( $base, home_url( $third ) ), $parameter . ' no auto jumping' );
	$s = fixture_entry( $second, '<a href="' . $third . '">Third</a>' );
	expect_paging( $s['next'] === home_url( $third ) && count( $s['pagination']['notes'] ) === 2, $parameter . ' metadata' );
	$partial = fixture_graph( $direct );
	expect_paging( $partial['paging']['incomplete'] && ! $partial['nodes'][2]['candidate'] && null === $partial['nodes'][2]['depth'], 'missing page' );
	fixture_entry( $third, $to_product );
	$r = fixture_graph( $direct );
	$item = $r['nodes'][2];
	expect_paging( false !== strpos( implode( ' ', $r['nodes'][ $item['parent'] ]['pagination']['notes'] ), '标题、描述与第 2 页样本相同' ), 'compare measured copy ' . $parameter );
	expect_paging( $item['depth'] === 4 && $item['in'] === 1 && ! $item['candidate'] && $r['paging']['added'] === 2 && ! $r['paging']['incomplete'], 'complete path ' . $parameter );
	expect_paging( $r['nodes'][ $item['parent'] ]['final'] === home_url( $third ) && isset( $item['sources'][ $item['parent'] ] ), 'source' );
	expect_paging( null === fixture_graph( '', true )['nodes'][2]['depth'], 'manual URL alone' );
	expect_paging( null === fixture_graph( $direct, false )['nodes'][2]['depth'], 'disconnected start' );
	expect_paging( fixture_graph( $direct . '<a href="' . $third . '">3</a>' )['nodes'][2]['depth'] === 3, 'real direct third page link' );
	L\remember_link_sample( home_url( $second ), array() );
	expect_paging( null === fixture_graph( $direct )['nodes'][2]['depth'], 'failed recheck' );
}
foreach ( array( '?llq_pg=2&filter=blue', '?llq_pg=02', '?llq_pg=0', '?llq_pg=1234567', '?llq_pg=2&page=3', '?token=x', '?query-admin-page=2', '?product-page=3&sort=a', '?query-7-page=2&query-8-page=3', 'page/2/?llq_pg=2' ) as $bad ) {
	expect_paging( ! L\public_source_url( $base . $bad ), 'reject ' . $bad );
}
expect_paging( ! L\public_next_page( $base, home_url( '/other/?llq_pg=2' ) ), 'different collection' );
expect_paging( ! L\public_next_page( $base, 'https://example.invalid/catalog/?llq_pg=2' ), 'external URL' );
expect_paging( ! L\public_next_page( $base . '?paged=2', $base . '?llq_pg=3' ), 'different pager' );
expect_paging( ! L\public_source_url( home_url( '/checkout/?paged=2' ) ), 'private path' );
expect_paging( ! L\site_link_probe_path( $base . '?paged=2' ), 'no automatic GET' );
$second = '/catalog/?llq_pg=2';
$direct = '<a href="?llq_pg=2">Next</a>';
$ambiguous = $direct . '<a href="?products_page=2">Other grid</a>';
$GLOBALS['samples'] = array();
fixture_entry( $second, $to_product );
$r = fixture_graph( $ambiguous );
expect_paging( $r['paging']['incomplete'] && null === $r['nodes'][2]['depth'], 'multiple grids' );
$s = fixture_entry( '/catalog/', $ambiguous );
expect_paging( $s['ambiguous'] && '' === $s['next'], 'stop serial traversal' );
$GLOBALS['samples'] = array();
fixture_entry( $second, $to_product, 'cached' );
expect_paging( null === fixture_graph( $direct )['nodes'][2]['depth'], 'cached' );
fixture_entry( $second, $to_product, 'unknown' );
$r = fixture_graph( $direct );
expect_paging( 3 === $r['nodes'][2]['depth'] && $r['paging']['uncertain'] === 1 && $r['paging']['incomplete'], 'observed only' );
$record = fixture_entry( $second, $to_product );
$key = L\audit_link_key( home_url( $second ), $base );
$GLOBALS['samples']['llq_inspection_links_19'][$key]['time'] -= HOUR_IN_SECONDS + 1;
expect_paging( null === fixture_graph( $direct )['nodes'][2]['depth'], 'expired entry' );
$GLOBALS['samples'] = array();
L\remember_link_sample( $base . '?llq_pg=3', $record );
expect_paging( null === fixture_graph( $direct )['nodes'][2]['depth'], 'redirect entry' );
$fields = array( 'title' => array( array( 'value' => 'Catalog' ) ), 'description' => array( array( 'value' => 'Browse today' ) ) );
$hashes = L\public_page_fingerprints( $fields );
$prior = array( 'url' => $base, 'fresh' => true, 'hashes' => $hashes );
$notes = L\public_page_repetition( $prior, $hashes, $base . '?llq_pg=2', true );
expect_paging( 1 === count( $notes ) && false !== strpos( $notes[0], '标题和描述' ), 'adjacent equals' );
expect_paging( ! L\public_page_repetition( $prior, $hashes, $base . '?llq_pg=3', true ), 'not adjacent' );
expect_paging( ! L\public_page_repetition( $prior, $hashes, home_url( '/other/page/2/' ), true ), 'different series' );
$fields['title'][] = array( 'value' => 'Catalog' );
$fields['description'][0]['value'] = '';
expect_paging( ! L\public_page_fingerprints( $fields ), 'no empty or ambiguous comparisons' );
$notes = L\public_page_repetition( $prior, $hashes, $base . '?llq_pg=2', false );
expect_paging( false !== strpos( $notes[0], '时效未确认' ), 'cached comparison advisory' );
echo "Paging probes: $checks passed\n";
