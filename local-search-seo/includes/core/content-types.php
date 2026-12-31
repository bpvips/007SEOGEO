<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function type_mapping( string $type ): array {
	$data = site_profile()['mappings'][$type] ?? array();
	return is_array( $data ) ? $data : array();
}

function inferred_product_type( string $type ): bool {
	$kind = type_mapping( $type )['kind'] ?? '';
	if ( '' !== $kind ) { return 'product' === $kind; }
	if ( preg_match( '/(?:^|[_-])products?$/iD', $type ) ) { return true; }
	if ( in_array( $type, array( 'post', 'page', 'attachment' ), true ) ) { return false; }
	$object = get_post_type_object( $type );
	return $object && in_array( strtolower( trim( $object->labels->singular_name ?? '' ) ), array( '产品', '商品', 'product' ), true );
}

function is_layout_type( string $type ): bool {
	$kind = type_mapping( $type )['kind'] ?? '';
	if ( '' !== $kind ) { return 'layout' === $kind; }
	return in_array( $type, array( 'elementor_library', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation' ), true );
}

function product_mapping_fields(): array {
	return array( 'model' => '型号', 'sku' => '货号 SKU', 'brand' => '品牌' );
}

/** A mapping may reference only a public scalar. Never expose private or serialized records. */
function public_product_key( $key ): string {
	if ( ! is_string( $key ) || ! preg_match( '/^[a-zA-Z][a-zA-Z0-9_-]{0,79}$/D', $key ) ) { return ''; }
	if ( preg_match( '/(?:password|secret|token|credential|api[_-]?key)/i', $key ) || is_protected_meta( $key, 'post' ) ) { return ''; }
	return $key;
}

function product_field_value( int $id, string $field ): string {
	$value = meta_value( $id, 'schema_' . $field );
	if ( '' !== $value ) { return $value; }
	$key = public_product_key( type_mapping( (string) get_post_type( $id ) )[$field] ?? '' );
	if ( ! $key ) { return ''; }
	$values = get_post_meta( $id, $key, false );
	if ( ! is_array( $values ) || 1 !== count( $values ) || ! is_string( $values[0] ) || mb_strlen( $values[0] ) > 120 ) { return ''; }
	return seo_plain_text( $values[0] );
}

/** Only read simple visible two-column tables and definition lists. Ignore variant grids. */
function visible_pairs( \DOMXPath $xpath, \DOMNode $main ): array {
	$values = array();
	$nodes = $xpath->query( './/tr[count(*)=2 and *[2][self::td] and not(ancestor::thead or ancestor::tr) and not(./*[@rowspan or @colspan])] | .//dt[following-sibling::*[1][self::dd]]', $main );
	foreach ( $nodes as $node ) {
		$pair = 'tr' === $node->nodeName ? $xpath->query( './*', $node ) : $xpath->query( '. | following-sibling::*[1]', $node );
		if ( 2 !== $pair->length ) { continue; }
		$key = preg_replace( '/[:：]$/u', '', entity_text( $pair->item( 0 )->textContent ) );
		$value = entity_text( $pair->item( 1 )->textContent );
		if ( '' === $key || '' === $value || mb_strlen( $key ) > 80 || mb_strlen( $value ) > 500 ) { continue; }
		$values[$key][] = $value;
	}
	return $values;
}

function pair_models( array $pairs ): array {
	$models = array();
	foreach ( $pairs as $label => $values ) {
		if ( ! preg_match( '/^(?:型号|产品型号|商品型号|model|model number|model no\.?)$/iuD', (string) $label ) ) { continue; }
		foreach ( $values as $model ) { $models[] = $model; }
	}
	return array_values( array_unique( $models ) );
}

/** Never render shortcodes or request the frontend from wp_head. */
function product_evidence( string $html ): array {
	if ( '' === trim( $html ) || strlen( $html ) > 1048576 ) { return array( '', array() ); }
	if ( ! class_exists( '\DOMDocument' ) ) { return array( entity_text( $html ), array() ); }
	$doc = new \DOMDocument();
	if ( ! @$doc->loadHTML( '<?xml encoding="UTF-8"?>' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ) ) { return array( '', array() ); }
	$xpath = new \DOMXPath( $doc );
	$main = $xpath->query( '//body' )->item( 0 );
	if ( ! $main ) { return array( '', array() ); }
	remove_noncontent_nodes( $xpath, $main );
	return array( entity_text( $doc->saveHTML( $main ) ), visible_pairs( $xpath, $main ) );
}

function remove_noncontent_nodes( \DOMXPath $xpath, \DOMNode $main ): void {
	$selector = './/script | .//style | .//template | .//nav | .//form | .//noscript | .//*[@* and (@hidden or @aria-hidden="true")]';
	foreach ( $xpath->query( $selector, $main ) as $node ) {
		$node->parentNode->removeChild( $node );
	}
	foreach ( $xpath->query( './/*[@style]', $main ) as $node ) {
		if ( preg_match( '/(?:display\s*:\s*none|visibility\s*:\s*hidden)/i', $node->getAttribute( 'style' ) ) ) {
			$node->parentNode->removeChild( $node );
		}
	}
}
