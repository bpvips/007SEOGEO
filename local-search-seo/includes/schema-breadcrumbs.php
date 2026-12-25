<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function breadcrumb_terms( int $id ): array {
	$options = array();
	foreach ( get_object_taxonomies( get_post_type( $id ), 'objects' ) as $tax ) {
		if ( ! $tax->hierarchical || ! is_taxonomy_viewable( $tax ) ) { continue; }
		$terms = get_the_terms( $id, $tax->name );
		if ( ! is_array( $terms ) ) { continue; }
		foreach ( $terms as $term ) {
			if ( 'category' === $tax->name && (int) $term->term_id === (int) get_option( 'default_category' ) ) { continue; }
			$options[$tax->name . ':' . $term->term_id] = $term;
		}
	}
	return $options;
}

function breadcrumb_term_trail( \WP_Term $term, bool $parents = true ): array {
	$trail = array();
	$ids = $parents ? array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) : array();
	$ids[] = $term->term_id;
	foreach ( $ids as $id ) {
		$item = get_term( $id, $term->taxonomy );
		if ( ! $item || is_wp_error( $item ) ) { continue; }
		$link = get_term_link( $item );
		if ( is_string( $link ) ) { $trail[] = array( 'name' => wp_strip_all_tags( $item->name ), 'url' => $link ); }
	}
	return $trail;
}

/** Match the builder widget's public overview and assigned primary category. */
function catalog_trail( $post, string $module ): array {
	$trail = array();
	$overview = get_post_type_archive_link( $post->post_type );
	if ( ! $overview ) {
		$index = get_page_by_path( 'products' );
		if ( $index && route_public_post( (int) $index->ID ) ) { $overview = get_permalink( $index ); }
	}
	if ( $overview ) { $trail[] = array( 'name' => __( '产品中心', 'local-search-seo' ), 'url' => $overview ); }
	if ( defined( $module . '::META_PRIMARY' ) && defined( $module . '::TAX_CAT' ) ) {
		$id = (int) get_post_meta( $post->ID, $module::META_PRIMARY, true );
		$term = $id && true === has_term( $id, $module::TAX_CAT, $post->ID ) ? get_term( $id, $module::TAX_CAT ) : null;
		if ( $term instanceof \WP_Term ) { $trail = array_merge( $trail, breadcrumb_term_trail( $term, false ) ); }
	}
	return $trail;
}

/** Build one trail for both the visible navigation and its graph. */
function schema_breadcrumb_trail( $post, string $url, array $settings ): array {
	if ( ! route_public_post( (int) $post->ID ) ) { return array(); }
	// WooCommerce has its own visible navigation and BreadcrumbList generator.
	if ( 'product' === $post->post_type && function_exists( 'WC' ) ) {
		$woo = \WC();
		if ( isset( $woo->structured_data ) && false !== has_action( 'woocommerce_breadcrumb', array( $woo->structured_data, 'generate_breadcrumblist_data' ) ) ) { return array(); }
	}
	$title = trim( wp_strip_all_tags( $post->post_title ) );
	if ( '' === $title || same_url( $url, home_url( '/' ) ) ) { return array(); }
	$trail = array( array( 'name' => '首页', 'url' => home_url( '/' ) ) );
	$chosen = (int) meta_value( (int) $post->ID, 'schema_parent' );
	$parent = $chosen && $chosen !== (int) $post->ID && route_public_post( $chosen ) ? get_post( $chosen ) : null;
	if ( $parent && in_array( (int) $post->ID, get_post_ancestors( $parent ), true ) ) { $parent = null; }
	$ancestors = array_reverse( get_post_ancestors( $parent ?: $post ) );
	if ( $parent ) { $ancestors[] = (int) $parent->ID; }
	foreach ( $ancestors as $id ) {
		if ( (int) $id === (int) $post->ID || ! route_public_post( (int) $id ) ) { continue; }
		$trail[] = array( 'name' => trim( wp_strip_all_tags( get_post_field( 'post_title', $id ) ) ), 'url' => get_permalink( $id ) );
	}
	if ( ! $parent && ! $ancestors ) {
		$module = catalog_module( $post );
		if ( $module ) {
			$trail = catalog_trail( $post, $module );
		} else {
			$terms = breadcrumb_terms( (int) $post->ID );
			$selected = meta_value( (int) $post->ID, 'schema_term' );
			$term = $terms[$selected] ?? ( 1 === count( $terms ) ? reset( $terms ) : null );
			if ( $term ) { $trail = array_merge( $trail, breadcrumb_term_trail( $term ) ); }
		}
	}
	$trail[] = array( 'name' => $title, 'url' => $url );
	$unique = array();
	foreach ( $trail as $item ) {
		if ( ! $item['url'] || ! $item['name'] ) { continue; }
		foreach ( $unique as $previous ) {
			if ( same_url( $previous['url'], $item['url'] ) ) { continue 2; }
		}
		$unique[] = $item;
	}
	return count( $unique ) >= 2 ? $unique : array();
}

function schema_visible_breadcrumbs_enabled( array $settings ): bool {
	// The previous combined checkbox opted in to both navigation and markup.
	return (bool) ( $settings['visible_breadcrumbs'] ?? $settings['schema_breadcrumbs'] ?? false );
}

function schema_breadcrumb_node( array $trail, string $url ): array {
	$items = array();
	foreach ( $trail as $index => $crumb ) {
		$items[] = array( '@type' => 'ListItem', 'position' => $index + 1, 'name' => $crumb['name'], 'item' => $crumb['url'] );
	}
	return array( '@type' => 'BreadcrumbList', '@id' => $url . '#breadcrumb', 'itemListElement' => $items );
}

function schema_render_breadcrumbs( string $content ): string {
	if ( is_admin() || is_feed() || is_preview() || is_embed() || is_front_page() || ! is_singular() || ! is_main_query() ) { return $content; }
	if ( false !== strpos( $content, 'class="llq-breadcrumbs"' ) ) { return $content; }
	$id = get_queried_object_id();
	$post = get_post( $id );
	if ( ! $post || catalog_module( $post ) || schema_shop_handles_product( $post ) || get_the_ID() !== $id ) { return $content; }
	$settings = (array) get_option( 'llq_output_settings' );
	if ( ! schema_visible_breadcrumbs_enabled( $settings ) ) { return $content; }
	$url = (string) get_permalink( $post );
	if ( '' === $url ) { return $content; }
	$trail = schema_breadcrumb_trail( $post, $url, $settings );
	if ( ! $trail ) { return $content; }
	$html = '<nav class="llq-breadcrumbs" aria-label="面包屑导航"><ol style="list-style:none;padding:0;display:flex;flex-wrap:wrap;gap:.4em">';
	foreach ( $trail as $index => $crumb ) {
		$html .= '<li>' . ( $index ? '<span aria-hidden="true">/</span> ' : '' );
		$html .= $index === count( $trail ) - 1
			? '<span aria-current="page">' . esc_html( $crumb['name'] ) . '</span>'
			: '<a href="' . esc_url( $crumb['url'] ) . '">' . esc_html( $crumb['name'] ) . '</a>';
		$html .= '</li>';
	}
	return $html . '</ol></nav>' . $content;
}
