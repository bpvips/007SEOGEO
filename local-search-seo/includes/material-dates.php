<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Only compare recognizable, content-bearing settings. Ignore editor IDs, layout and styles. */
function material_builder_key( $value ): ?string {
	if ( ! is_string( $value ) || strlen( $value ) > 524288 ) { return null; }
	$tree = json_decode( $value, true, 36 );
	if ( ! is_array( $tree ) ) { return null; }
	$stack = array( $tree );
	$parts = array();
	$nodes = 0;
	while ( $stack ) {
		$group = array_pop( $stack );
		foreach ( $group as $widget ) {
			if ( ++$nodes > 1000 || ! is_array( $widget ) ) { return null; }
			if ( ! empty( $widget['elements'] ) && is_array( $widget['elements'] ) ) { $stack[] = $widget['elements']; }
			if ( empty( $widget['widgetType'] ) || ! is_array( $widget['settings'] ?? null ) ) { continue; }
			$settings = $widget['settings'];
			foreach ( array( 'title', 'text', 'editor', 'description', 'html', 'caption', 'link', 'image' ) as $field ) {
				$content = $settings[$field] ?? '';
				if ( is_array( $content ) ) { $content = $content['url'] ?? ''; }
				if ( is_string( $content ) && '' !== trim( $content ) ) { $parts[] = array( $field, trim( $content ) ); }
			}
		}
	}
	return hash( 'sha256', serialize( $parts ) );
}

/** Store no widget content. Compare old/new before update, write only after WordPress confirms it. */
function material_meta_event( $meta_id, $id, $key, $value ): void {
	static $pending = array();
	$builder = '_elementor_data' === $key;
	$catalog = 'Elementor\Modules\ProductCatalog\Module';
	$schema = in_array( $key, array( meta_key( 'schema_price' ), meta_key( 'schema_currency' ), meta_key( 'schema_model' ), meta_key( 'schema_sku' ), meta_key( 'schema_availability' ) ), true );
	if ( ! $builder && ! $schema ) {
		if ( 0 !== strpos( $key, '_llq_p_' ) || ! class_exists( $catalog, false ) ) { return; }
		$keys = array();
		foreach ( array( 'META_ATTRIBUTES', 'META_GALLERY', 'META_MODEL', 'META_SKU' ) as $name ) {
			if ( defined( $catalog . '::' . $name ) ) { $keys[] = constant( $catalog . '::' . $name ); }
		}
		if ( ! in_array( $key, $keys, true ) || ! catalog_module( get_post( $id ) ) ) { return; }
	}
	if ( ! route_public_post( $id ) || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) ) { return; }
	if ( $builder && 'builder' !== get_post_meta( $id, '_elementor_edit_mode', true ) ) { return; }
	if ( $schema ) {
		$options = get_option( 'llq_output_settings', array() );
		if ( empty( $options['schema'] ) || ! owns_output( 'schema', $id ) || 'product' !== entity_kind( $id ) ) { return; }
		if ( in_array( $key, array( meta_key( 'schema_price' ), meta_key( 'schema_currency' ), meta_key( 'schema_availability' ) ), true )
			&& 'sale' !== meta_value( $id, 'schema_offer_mode' ) ) { return; }
	}
	$slot = get_current_blog_id() . ':' . $id . ':' . $meta_id;
	if ( 'update_post_meta' === current_filter() ) {
		$before = get_post_meta( $id, $key, true );
		if ( $builder ) {
			$a = material_builder_key( $before );
			$b = material_builder_key( $value );
			$pending[$slot] = null !== $a && null !== $b && $a !== $b;
		} else {
			$pending[$slot] = $before !== $value;
		}
		return;
	}
	$changed = ! empty( $pending[$slot] );
	unset( $pending[$slot] );
	if ( $changed ) { mark_material_update( $id ); }
}

function mark_material_update( int $id ): void {
	$now = gmdate( 'Y-m-d H:i:s' );
	if ( $now !== get_post_meta( $id, '_llq_material_modified_gmt', true ) ) {
		update_post_meta( $id, '_llq_material_modified_gmt', $now );
	}
}

function material_store_event( $product, $props ): void {
	if ( ! is_object( $product ) || ! is_callable( array( $product, 'get_id' ) )
		|| ! array_intersect( (array) $props, array( 'price', 'stock_status', 'sku', 'attributes', 'image_id', 'gallery_image_ids' ) ) ) { return; }
	$id = (int) $product->get_id();
	if ( $id && route_public_post( $id ) && is_callable( array( $product, 'is_visible' ) ) && $product->is_visible() ) {
		mark_material_update( $id );
	}
}
