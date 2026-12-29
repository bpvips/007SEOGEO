<?php
/** Run with php tests/inspection-probes.php local-search-seo --comparison. */
use LocalSearchSEO as SEO;
if ( 'cli' !== PHP_SAPI || ! defined( 'ABSPATH' ) ) { exit( 2 ); }
require_once $root . '/includes/coverage.php';
require_once $root . '/includes/coverage-screen.php';

function get_object_taxonomies( $type, $output ) {
	return array(
		(object) array( 'name' => 'instruments', 'hierarchical' => true ),
		(object) array( 'name' => 'private', 'hierarchical' => true ),
		(object) array( 'name' => 'tags', 'hierarchical' => false ),
	);
}
function is_taxonomy_viewable( $tax ) { return 'private' !== $tax->name; }
function wp_get_object_terms( $id, $taxes, $args ) {
	if ( array( 'instruments' ) !== $taxes || $args['number'] > 4 ) { throw new RuntimeException( 'taxonomy scope' ); }
	return array( (object) array( 'taxonomy' => 'instruments', 'name' => 'Meters', 'term_id' => 9 ) );
}
function compare_expect( $ok, $why ) {
	if ( ! $ok ) { throw new RuntimeException( $why ); }
	++$GLOBALS['comparison_tests'];
}

$comparison_tests = 0;
$admin = true;
$settings = $samples = $options = $meta = array();
$site = home_url( '/shop/meter/' );
$product = array( '@type' => 'Product', '@id' => $site . '#product', 'name' => 'Meter 42', 'url' => $site );
$prop = array( '@type' => 'PropertyValue', 'name' => 'Resolution', 'value' => '0.05' );
$full = $product + array( 'additionalProperty' => array( $prop, $prop, array( 'name' => 'Offset', 'value' => 0 ) ) );
$observed = SEO\public_product_evidence( $full, $site );
$range = $product + array( 'additionalProperty' => array( 'name' => 'Width', 'minValue' => 0, 'maxValue' => 20 ) );
compare_expect( array( 'Width' ) === SEO\public_product_evidence( $range, $site )['names'], 'range expressed with min and max' );
compare_expect( array( 'Resolution', 'Offset' ) === $observed['names'], 'zero is valid, names distinct' );
compare_expect( false === strpos( serialize( $observed ), '0.05' ), 'no peer values' );
compare_expect( array( 'names' => array() ) === SEO\public_product_evidence( $product, $site ), 'legitimate product without properties' );
foreach ( array(
	array( 'url' => home_url( '/elsewhere/' ) ),
	array( 'isVariantOf' => 'a group' ),
	array( 'additionalProperty' => array_fill( 0, 25, $prop ) ),
	array( 'additionalProperty' => array( array( '@id' => '#unresolved' ) ) ),
	array( 'additionalProperty' => array( 'name' => array(), 'value' => '1' ) ),
	array( 'additionalProperty' => array( 'name' => 'https://elsewhere.invalid', 'value' => '2' ) ),
) as $invalid ) {
	compare_expect( ! SEO\public_product_evidence( $invalid + $full, $site ), 'ineligible or partial product' );
}
compare_expect( ! SEO\public_product_evidence( array( '@type' => 'Product' ), $site ), 'no page identity' );
foreach ( array( '查看精密仪器 42 的产品资料。', '了解精密仪器 42详情', '精密仪器 42。' ) as $value ) {
	compare_expect( SEO\product_description_shell( $value, '精密仪器 42' ), 'generic description' );
}
compare_expect( SEO\product_description_shell( 'View Meter 42 product details.', 'Meter 42' ), 'generic English' );
foreach ( array( 'Meter 42', 'Meter 42 for indoor use', 'View Meter 42 with 5 probes', 'Other device', 'Meter 42 Meter 42' ) as $value ) {
	compare_expect( ! SEO\product_description_shell( $value, 'Meter 42' ), 'do not duplicate old rule or discard facts' );
}
$html = '<html><head><title>Meter 42</title><meta name="description" content="View Meter 42 product details."><link rel="canonical" href="' . $site . '"><script type="application/ld+json">' . json_encode( $full ) . '</script></head><body><main><h1>Meter 42</h1><p>Resolution 0.05</p></main></body></html>';
list( $fields ) = SEO\inspection_parse( $html, array(), $site, $dom );
compare_expect( $observed === $fields['schema'][0]['product_evidence'], 'JSON-LD parser passes minimal evidence' );
$checks = SEO\quality_evidence( $dom, $dom->query( '//main' )->item( 0 ), $fields, $site, array() );
compare_expect( in_array( 'quality_product_copy', array_column( $checks, 'rule' ), true ), 'real markup with generic description' );
$make = static function ( $i ) {
	$url = get_permalink( $i );
	return array(
		'url' => $url, 'final' => $url, 'object' => 'content:' . $i, 'fresh' => true, 'noindex' => false,
		'map_context' => array( 'type' => 'instrument', 'content_id' => $i ),
		'title' => array( 'key' => 'title' . $i, 'value' => 'Test' ),
		'description' => array( 'key' => 'body' . $i, 'value' => 'Text' ),
	);
};
$rows = array();
foreach ( range( 1, 6 ) as $i ) {
	$row = $make( $i );
	$fields['canonical'] = array( array( 'value' => $row['url'] ) );
	$row['product'] = SEO\coverage_product_sample( $row, $fields );
	compare_expect( array( 'instrument:instruments:9' => 'Meters' ) === $row['product']['categories'], 'only public direct categories' );
	$rows[ $i ] = $row;
}
foreach ( array( array( 'url' => home_url( '/redirect/' ) ), array( 'fresh' => false ), array( 'alternate' => true ), array( 'noindex' => true ), array( 'critical' => true ), array( 'map_context' => array( 'type' => 'instrument', 'content_id' => 6, 'variant' => true ) ) ) as $exception ) {
	compare_expect( ! SEO\coverage_product_sample( $exception + $rows[6], $fields ), 'unverified and excluded products' );
}
$rows[1]['product']['names'] = array( 'Offset' );
$rows[2]['product']['names'] = array( 'Offset' );
$cmp = SEO\coverage_compare( $rows )[0];
$note = $cmp[1]['review']['properties']['resolution'] ?? array();
compare_expect( 4 === $note['count'] && 5 === $note['peers'] && get_permalink( 3 ) === $note['example'], '80% and four distinct peers' );
compare_expect( ! isset( $cmp[3]['review']['properties'] ), 'no reminder on published attribute' );
compare_expect( 'optional' === SEO\coverage_priority( $cmp[1] ), 'not an error' );
foreach ( array( 'fresh', 'same-id', 'other-term', 'noindex', 'alternate', 'needs_recheck' ) as $exclude ) {
	$less = $rows;
	if ( 'same-id' === $exclude ) { $less[3]['object'] = $less[4]['object']; }
	elseif ( 'other-term' === $exclude ) { $less[3]['product']['categories'] = array( 'instrument:instruments:10' => 'Other' ); }
	else { $less[3][ $exclude ] = 'fresh' !== $exclude; }
	compare_expect( empty( SEO\coverage_compare( $less )[0][1]['review']['properties'] ), 'cannot inflate peers: ' . $exclude );
}
$less = $rows;
$less[7] = $make( 7 ) + array( 'product' => $rows[1]['product'] );
compare_expect( empty( SEO\coverage_compare( $less )[0][1]['review']['properties'] ), 'below 80 percent' );
$pair = array( $make( 1 ), $make( 2 ) );
$pair[1]['object'] = 'term:topic:5';
$pair[1]['title'] = $pair[0]['title'];
$pair[1]['description'] = $pair[0]['description'];
list( $found, $groups ) = SEO\coverage_compare( $pair );
compare_expect( 2 === count( $found[1]['mixed_groups'] ) && 2 === count( array_filter( array_column( $groups, 'mixed' ) ) ), 'mixed title and description groups' );
foreach ( array( array( 'fresh' => false ), array( 'object' => 'content:9' ), array( 'object' => 'archive:gadgets:page:2' ), array( 'noindex' => true ), array( 'alternate' => true ), array( 'needs_recheck' => true ), array( 'critical' => true ), array( 'map_context' => array( 'paged' => true ) ), array( 'url' => home_url( '/redirect/' ) ) ) as $change ) {
	$comparison = SEO\coverage_compare( array( $pair[0], $change + $pair[1] ) );
	compare_expect( empty( $comparison[0][0]['mixed_groups'] ), 'unconfirmed or non-mixed duplicate' );
	if ( ! isset( $change['object'] ) || 'content:9' !== $change['object'] ) {
		compare_expect( ! array_filter( array_column( $comparison[1], 'confirmed' ) ), 'partial and indirect samples never confirm duplicates' );
	}
}
$report = array();
foreach ( $pair as $id => $r ) {
	$report[] = array( 'id' => $id + 1, 'time' => time(), 'observed_html' => true, 'status' => '已验证', 'context' => array( 'key' => $r['object'], 'label' => 'Example' ), 'chain' => array( $r['url'] ), 'fields' => array( 'canonical' => array( array( 'value' => $r['url'] ) ), 'title' => array( array( 'value' => 'Same' ) ) ) );
}
SEO\remember_inspection_titles( $report );
compare_expect( 1 === count( SEO\recent_mixed_titles( SEO\inspection_title_history(), array( $report[1] ) ) ), 'recent history now includes mixed match' );
compare_expect( ! SEO\recent_mixed_titles( SEO\inspection_title_history(), array() ), 'no stale alert on unrelated page' );
$report[1]['fields']['robots'] = array( array( 'value' => 'robots: noindex', 'scope' => 'robots' ) );
SEO\remember_inspection_titles( $report );
compare_expect( ! SEO\inspection_title_findings( SEO\inspection_title_history() ), 'do not compare noindex titles' );
unset( $report[1]['fields']['robots'] );
$report[1]['fields']['canonical'][0]['value'] = home_url( '/other/' );
SEO\remember_inspection_titles( $report );
compare_expect( ! SEO\inspection_title_findings( SEO\inspection_title_history() ), 'do not compare alternate titles' );
echo "Public comparison: $comparison_tests passed\n";