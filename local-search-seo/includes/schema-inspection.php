<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/schema-validation.php';

/** Resolve only identifiers present on this document. Never follow a context or remote ID. */
function inspected_schema_id( $value, string $base ): string {
	if ( ! is_string( $value ) || '' === trim( $value ) || strlen( $value ) > 2048 ) { return ''; }
	return inspection_canonical_key( $value, $base ) ?: trim( $value );
}

/** Collect declarations, not reference-only objects or entities in @context. */
function collect_inspected_nodes( array $data, array &$nodes, int &$left, int $depth = 0, string $relation = '' ): void {
	if ( --$left < 0 || $depth > 12 || count( $data ) > 512 || ( is_array( $data['@type'] ?? null ) && count( $data['@type'] ) > 20 ) ) { $left = -1; return; }
	if ( array_key_exists( 0, $data ) ) {
		foreach ( $data as $value ) {
			if ( is_array( $value ) ) { collect_inspected_nodes( $value, $nodes, $left, $depth + 1, $relation ); }
			if ( $left < 0 ) { break; }
		}
		return;
	}
	$stub = ! empty( $data['@id'] ) && ! array_diff_key( $data, array_flip( array( '@id', '@type', '@context' ) ) );
	$linked_variant = 'hasVariant' === $relation && ! empty( $data['url'] )
		&& ! array_diff_key( $data, array_flip( array( '@type', 'url', '@id' ) ) );
	// A link to another product page is not a second partial product for this page.
	if ( ! $linked_variant && ( ! $stub || ! $relation || '@graph' === $relation ) &&
		( isset( $data['@type'] ) || ( isset( $data['@id'] ) && ! $stub ) ) ) {
		$nodes[] = $data;
	}
	foreach ( $data as $key => $value ) {
		if ( $left < 0 ) { break; }
		if ( ! is_array( $value ) || in_array( $key, array( '@context', '@type', '@value' ), true ) ) { continue; }
		collect_inspected_nodes( $value, $nodes, $left, $depth + 1, (string) $key );
	}
}

function inspection_entities( string $json ): array {
	$data = json_decode( $json, true, 32 );
	if ( ! is_array( $data ) ) { return array(); }
	$nodes = array();
	$left = 512;
	collect_inspected_nodes( $data, $nodes, $left );
	return $left < 0 ? array() : $nodes;
}

/** Expand a small set of evidence-bearing fields. Back-links stay as IDs. */
function inspected_schema_resolve( array $node, array &$graph, array $path = array(), int $depth = 0 ): array {
	if ( --$graph['remaining'] < 0 || $depth > 8 ) {
		$graph['limited'] = true;
		return $node;
	}
	$id = inspected_schema_id( $node['@id'] ?? null, $graph['base'] );
	if ( '' !== $id ) {
		if ( isset( $path[$id] ) ) {
			$graph['cycle'] = true;
			return $node;
		}
		$path[$id] = true;
		if ( isset( $graph['index'][$id] ) ) {
			$graph['members'] -= count( $graph['index'][$id] );
			if ( $graph['members'] < 0 ) { $graph['limited'] = true; return $node; }
			$node += $graph['index'][$id];
		} elseif ( 1 === count( $node ) ) { $graph['unresolved'] = true; }
	}
	foreach ( array( 'offers', 'priceSpecification', 'author', 'publisher', 'image', 'logo', 'brand', 'model', 'additionalProperty', 'hasVariant', 'aggregateRating', 'review', 'reviewRating', 'itemListElement' ) as $field ) {
		if ( ! empty( $graph['limited'] ) ) { break; }
		$value = $node[$field] ?? null;
		if ( ! is_array( $value ) || ! $value ) { continue; }
		if ( ! isset( $value[0] ) ) {
			$node[$field] = inspected_schema_resolve( $value, $graph, $path, $depth + 1 );
		} else {
			foreach ( $value as $key => $member ) {
				if ( ! empty( $graph['limited'] ) ) { break; }
				if ( is_array( $member ) ) { $node[$field][$key] = inspected_schema_resolve( $member, $graph, $path, $depth + 1 ); }
			}
		}
	}
	return $node;
}

/** Keep the original declarations for comparison. Do not serialize expanded links. */
function inspect_schema_scripts( array $scripts, string $base, array &$fields, array &$errors, \DOMXPath $xpath ): array {
	$notes = $rows = $seen = $local = array();
	$left = 512;
	$bytes = $units = 0;
	$graph = array( 'base' => $base, 'remaining' => 4096, 'members' => 24000, 'index' => array() );
	foreach ( $scripts as $offset => $script ) {
		$value = $script['value'];
		$bytes += strlen( $value );
		$units += substr_count( $value, ',' ) + substr_count( $value, '[' ) + substr_count( $value, '{' );
		if ( $bytes > 524288 || $units > 20000 ) { $graph['limited'] = true; break; }
		$data = json_decode( $value, true, 32 );
		if ( JSON_ERROR_DEPTH === json_last_error() ) { $graph['limited'] = true; continue; }
		if ( ! is_array( $data ) ) {
			$errors[] = 'JSON-LD 解析失败或缺少对象（第 ' . ( $offset + 1 ) . ' 段）。';
			continue;
		}
		$nodes = array();
		collect_inspected_nodes( $data, $nodes, $left );
		if ( $left < 0 ) { $graph['limited'] = true; break; }
		foreach ( $nodes as $node ) {
			$id = inspected_schema_id( $node['@id'] ?? null, $base );
			if ( '' !== $id ) { $graph['index'][$id] = ( $graph['index'][$id] ?? array() ) + $node; }
			$rows[] = array( $node, $script['owner'] );
		}
	}
	$products = $identity = array();
	foreach ( $rows as list( $entity, $owner ) ) {
		if ( PLUGIN_NAME === $owner ) { $local[] = $entity; }
		$types = inspection_schema_types( $entity );
		if ( ! $types ) { continue; }
		if ( in_array( 'BreadcrumbList', $types, true ) ) {
			$json = (string) wp_json_encode( $entity, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE );
			$fields['BreadcrumbList'][] = array( 'value' => mb_substr( $json, 0, 2500, 'UTF-8' ), 'owner' => $owner );
		}
		inspect_schema_identity( $entity, $owner, $base, $seen, $errors );
		if ( ! empty( $graph['limited'] ) ) { continue; }
		$resolved = inspected_schema_resolve( $entity, $graph );
		if ( ! empty( $graph['limited'] ) ) { continue; }
		if ( in_array( 'Product', $types, true ) ) { $products[] = $resolved; }
		inspect_identity_fields( $identity, $resolved, $types );
		foreach ( schema_entity_checks( $resolved, $base ) as $note ) { $notes[$note] = true; }
		$published = $resolved['datePublished'] ?? null;
		$modified = $resolved['dateModified'] ?? null;
		if ( is_string( $published ) && is_string( $modified ) && inspection_valid_date( $published ) && inspection_valid_date( $modified ) ) {
			$before = strlen( $published ) > 10 && strlen( $modified ) > 10
				? strtotime( $modified ) < strtotime( $published ) : substr( $modified, 0, 10 ) < substr( $published, 0, 10 );
			if ( $before ) { $errors[] = 'JSON-LD 的 dateModified 早于 datePublished。'; }
		}
	}
	if ( empty( $graph['limited'] ) && empty( $fields['schema'][0]['partial'] ) && $local ) {
		$errors = array_merge( $errors, graph_link_issues( $local, array_keys( $graph['index'] ), $base ) );
	}
	$checks = array_keys( $notes );
	if ( ! empty( $graph['limited'] ) ) { $fields['schema'][0]['partial'] = 'JSON-LD 超出大小、深度或节点限制，未完整核对。'; }
	if ( ! empty( $fields['schema'][0]['partial'] ) ) { $checks[] = $fields['schema'][0]['partial']; }
	if ( ! empty( $graph['cycle'] ) ) { $checks[] = '关联字段存在循环引用，已停止沿该关系核对。'; }
	if ( ! empty( $graph['unresolved'] ) ) { $checks[] = '本页未定位部分 @id 对应的资料，未访问外部地址。相关字段请人工核对。'; }
	if ( $identity && empty( $fields['schema'][0]['partial'] ) ) {
		$fields['schema'][0]['identity'] = $identity;
	}
	if ( 1 === count( $products ) && empty( $fields['schema'][0]['partial'] ) ) {
		if ( function_exists( __NAMESPACE__ . '\\public_product_evidence' ) ) {
			$fields['schema'][0]['product_evidence'] = public_product_evidence( $products[0], $base );
		}
		$checks = array_merge( $checks, inspected_product_text( $products[0], $xpath ) );
	}
	return $checks;
}

function inspect_schema_identity( array $entity, string $owner, string $base, array &$seen, array &$errors ): void {
	$keys = inspection_entity_keys( $entity, $base );
	// Distinct offers may share a landing page, as may their images and reviews.
	if ( array_intersect( inspection_schema_types( $entity ), array( 'Offer', 'AggregateOffer', 'ImageObject', 'Review', 'ListItem' ) ) ) {
		$keys = array_filter( $keys, static function ( $key ) { return 0 === strpos( $key, 'id:' ); }, ARRAY_FILTER_USE_KEY );
	}
	foreach ( $keys as $key => $label ) {
		if ( ! isset( $seen[$key] ) ) { continue; }
		$previous = $seen[$key];
		$errors[] = 'JSON-LD 重复声明实体 ' . wp_html_excerpt( $label, 180, '…' ) . '（' . $previous['owner'] . ' / ' . $owner . '）';
		foreach ( array( 'name', 'headline', 'model', 'sku', 'datePublished', 'dateModified', 'price', 'priceCurrency' ) as $property ) {
			$a = $previous['data'][$property] ?? null;
			$b = $entity[$property] ?? null;
			if ( ! is_scalar( $a ) || ! is_scalar( $b ) || trim( (string) $a ) === trim( (string) $b ) ) { continue; }
			if ( 0 === strpos( $property, 'date' ) && strtotime( (string) $a ) && strtotime( (string) $a ) === strtotime( (string) $b ) ) { continue; }
			if ( 'price' === $property && is_numeric( $a ) && is_numeric( $b ) && (float) $a === (float) $b ) { continue; }
			$errors[] = 'JSON-LD 同一实体的 ' . $property . ' 不一致：' . wp_html_excerpt( (string) $a, 80, '…' ) . ' / ' . wp_html_excerpt( (string) $b, 80, '…' );
		}
		break;
	}
	foreach ( array_diff_key( $keys, $seen ) as $key => $label ) { $seen[$key] = array( 'data' => $entity, 'owner' => $owner ); }
}
