<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Use the catalog's public table API, never a site-specific list of private keys. */
function catalog_module( $post ): string {
	$class = 'Elementor\Modules\ProductCatalog\Module';
	return $post && class_exists( $class ) && defined( $class . '::CPT' ) && $post->post_type === $class::CPT ? $class : '';
}

function catalog_product_data( $post ): array {
	$fields = 'Elementor\Modules\ProductCatalog\Classes\Product_Fields';
	if ( ! catalog_module( $post ) || ! is_callable( array( $fields, 'attributes' ) ) ) { return array(); }
	$attributes = $fields::attributes( (int) $post->ID );
	$data = array( 'source' => '凌凌漆建站构造器', 'properties' => array(), 'images' => array() );
	foreach ( (array) $attributes as $key => $row ) {
		if ( ! is_scalar( $row[0] ?? null ) || ! is_scalar( $row[1] ?? null ) ) { continue; }
		$name = seo_plain_text( (string) $row[0] );
		$value = seo_plain_text( (string) $row[1] );
		if ( '' === $name || '' === $value ) { continue; }
		if ( 'model' === $key ) { $data['model'] = $value; }
		elseif ( count( $data['properties'] ) < 32 ) { $data['properties'][] = array( 'name' => $name, 'value' => $value ); }
	}
	if ( is_callable( array( $fields, 'gallery' ) ) ) { $data['images'] = $fields::gallery( (int) $post->ID ); }
	return $data;
}

/** Product objects are optional. The store remains the authority for offers and variants. */
function commerce_product_data( $post ): array {
	if ( 'product' !== $post->post_type || ! function_exists( 'wc_get_product' ) || ! did_action( 'woocommerce_init' ) ) { return array(); }
	$product = wc_get_product( $post->ID );
	if ( ! $product || ! $product->is_visible() ) { return array(); }
	$data = array(
		'source' => 'WooCommerce', 'sku' => $product->get_sku(), 'name' => $product->get_name(),
		'images' => array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() ),
		'properties' => array(), 'store' => true, 'stock' => $product->get_stock_status(),
		'price' => $product->is_type( 'simple' ) ? $product->get_price() : '', 'currency' => get_woocommerce_currency(),
	);
	foreach ( $product->get_attributes() as $attribute ) {
		if ( ! is_object( $attribute ) || ! $attribute->get_visible() ) { continue; }
		$key = $attribute->get_name();
		$value = $product->get_attribute( $key );
		if ( '' === $value ) { continue; }
		$name = wc_attribute_label( $key, $product );
		if ( preg_match( '/^(型号|产品型号|商品型号|model|model number)$/iu', $name ) && 1 === count( $attribute->get_options() ) ) {
			$data['model'] = $value;
		} elseif ( preg_match( '/^(品牌|brand)$/iu', $name ) && 1 === count( $attribute->get_options() ) ) {
			$data['brand'] = $value;
		} else {
			$data['properties'][] = compact( 'name', 'value' );
		}
		if ( count( $data['properties'] ) >= 32 ) { break; }
	}
	return $data;
}

function product_text( $value, int $limit = 120 ): string {
	$text = is_scalar( $value ) ? seo_plain_text( (string) $value ) : '';
	return mb_strlen( $text ) <= $limit ? $text : '';
}

/** Normalized inputs for the editor, GEO, Schema and inspection. No writes, no HTTP. */
function product_record( $post, ?string $title = null ): array {
	$empty = array(
		'source' => '本页资料', 'model' => '', 'sku' => '', 'brand' => '', 'properties' => array(), 'images' => array(),
		'conflicts' => array(), 'store' => false, 'managed' => false, 'price' => '', 'currency' => '', 'stock' => '',
	);
	if ( ! $post || 'off' === ( site_profile()['modules']['product'] ?? 'auto' ) || ! empty( $post->post_password ) ) { return $empty; }
	$id = (int) $post->ID;
	try {
		$native = catalog_product_data( $post ) ?: commerce_product_data( $post );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- 商品资料适配器使用的公开 LLQ 接口。
		$native = apply_filters( 'llq_seo_product_data', $native, $id, $post );
	} catch ( \Throwable $error ) {
		$empty['conflicts'][] = '商品接口暂时不可用，请检查提供资料的组件。';
		return $empty;
	}
	$native = is_array( $native ) ? $native : array();
	$result = $empty;
	$result['managed'] = schema_shop_handles_product( $post ) || ! empty( $native['owns_schema'] );
	$result['store'] = ! empty( $native['store'] );
	$result['source'] = product_text( $native['source'] ?? '' ) ?: $empty['source'];
	list( $body, $pairs ) = product_evidence( $post->post_content );
	$title = entity_text( $title ?? $post->post_title ?? '' );
	$visible = $title . ' ' . $body;
	$models = pair_models( $pairs );
	foreach ( product_mapping_fields() as $field => $label ) {
		$local = product_field_value( $id, $field );
		$provided = product_text( $native[$field] ?? '' );
		if ( '' !== $provided && '' !== $local && $provided !== $local ) {
			$result['conflicts'][] = $label . '与商品数据源不一致，请核对手填值或字段映射。';
		}
		if ( 'model' === $field ) {
			if ( '' !== $local ) { $models[] = $local; }
			if ( '' !== $provided ) { $models[] = $provided; }
			continue;
		}
		if ( '' !== $provided ) { $result[$field] = $provided; }
		elseif ( meta_value( $id, 'schema_' . $field ) || entity_contains( $visible, $local ) ) { $result[$field] = $local; }
	}
	$models = array_values( array_unique( $models ) );
	if ( count( $models ) > 1 ) { $result['conflicts'][] = '型号有分歧，已暂停本站商品实体输出。'; }
	if ( 1 === count( $models ) ) {
		$model = product_text( $models[0] );
		if ( ! preg_match( '/^(?:[-—]+|待定|暂无|未知|unknown|n\/?a|model|型号)$/iuD', $model )
			&& ( entity_contains( $visible, $model ) || $model === product_text( $native['model'] ?? '' ) ) ) { $result['model'] = $model; }
	}
	$props = array();
	foreach ( array_slice( (array) ( $native['properties'] ?? array() ), 0, 32 ) as $property ) {
		$key = product_text( $property['name'] ?? '', 80 );
		$value = product_text( $property['value'] ?? '', 500 );
		if ( '' !== $key && '' !== $value ) { $props[$key][] = $value; }
	}
	foreach ( entity_facts( $id ) as $fact ) {
		if ( isset( $props[$fact['name']] ) || contains_measurement( $pairs[$fact['name']] ?? array(), $fact['value'], $fact['name'] ) ) {
			$props[$fact['name']][] = $fact['value'];
		}
	}
	foreach ( $props as $key => $values ) {
		$values = distinct_measurements( array_merge( $values, $pairs[$key] ?? array() ), (string) $key );
		if ( count( $values ) > 1 ) {
			$result['conflicts'][] = $key . '存在多个值：' . implode( ' / ', array_slice( $values, 0, 3 ) ) . '。请核对规格及适用条件。';
		} elseif ( $values[0] !== $result['model'] ) {
			$result['properties'][] = array( 'name' => (string) $key, 'value' => $values[0] );
		}
	}
	foreach ( array_slice( (array) ( $native['images'] ?? array() ), 0, 8 ) as $attachment ) {
		if ( ! is_numeric( $attachment ) || (int) $attachment < 1 ) { continue; }
		$image = schema_attachment_url( (int) $attachment );
		if ( $image ) { $result['images'][] = $image; }
	}
	foreach ( array( 'price', 'currency', 'stock' ) as $key ) { $result[$key] = product_text( $native[$key] ?? '' ); }
	return $result;
}
