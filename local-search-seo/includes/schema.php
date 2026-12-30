<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/material-dates.php';

function register_schema(): void {
	add_action( 'update_post_meta', __NAMESPACE__ . '\material_meta_event', 10, 4 );
	add_action( 'updated_post_meta', __NAMESPACE__ . '\material_meta_event', 10, 4 );
	add_action( 'woocommerce_product_object_updated_props', __NAMESPACE__ . '\material_store_event', 10, 2 );
	add_action( 'llq_seo_public_metadata', __NAMESPACE__ . '\schema_output' );
	add_action( 'wp_after_insert_post', __NAMESPACE__ . '\schema_remember_dates', 30, 4 );
	add_filter( 'wp_sitemaps_posts_entry', __NAMESPACE__ . '\schema_sitemap_date', 10, 2 );
	add_filter( 'the_content', __NAMESPACE__ . '\schema_render_breadcrumbs', 12 );
}

function schema_remember_dates( $id, $post, $update, $before ): void {
	if ( ! in_array( $post->post_type, managed_post_types(), true ) || 'publish' !== $post->post_status || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) ) { return; }
	if ( $before && 'publish' === $before->post_status ) {
		foreach ( array( 'post_title', 'post_content', 'post_excerpt' ) as $field ) {
			if ( trim( $post->$field ) !== trim( $before->$field ) ) {
				update_post_meta( $id, '_llq_material_modified_gmt', $post->post_modified_gmt );
				return;
			}
		}
	}
}

function schema_dates( int $id ): array {
	$post = $id ? get_post( $id ) : null;
	if ( ! $post || 'publish' !== $post->post_status ) { return array(); }
	$published = get_post_datetime( $post, 'date', 'gmt' ) ?: get_post_datetime( $post, 'date', 'local' );
	if ( ! $published || $published->getTimestamp() > time() ) { return array(); }
	$dates = array( 'datePublished' => $published->format( DATE_W3C ) );
	$modified = get_post_meta( $id, '_llq_material_modified_gmt', true );
	if ( is_string( $modified ) && preg_match( '/^[1-9]\d{3}-\d\d-\d\d \d\d:\d\d:\d\d$/D', $modified ) ) {
		$stamp = strtotime( $modified . ' UTC' );
		if ( $stamp && $stamp >= $published->getTimestamp() && $stamp <= time() ) {
			$dates['dateModified'] = wp_date( DATE_W3C, $stamp );
		}
	}
	return $dates;
}

function schema_sitemap_date( array $entry, $post ): array {
	// An active suite pauses our sitemap changes. Manual JSON-LD delegation alone does not.
	if ( isset( $entry['lastmod'] ) || output_seo_provider() || ! route_public_post( (int) $post->ID ) ) { return $entry; }
	$dates = schema_dates( (int) $post->ID );
	if ( $dates ) { $entry['lastmod'] = $dates['dateModified'] ?? $dates['datePublished']; }
	return $entry;
}

function schema_graph( int $id, string $url, bool $front ): array {
	$settings = (array) get_option( 'llq_output_settings' );
	$home = home_url( '/' );
	$site = array( '@id' => $home . '#website' );
	$page = array( '@id' => $url . '#webpage' );
	$profile = site_profile();
	$person = 'person' === $profile['type'] && '' !== $profile['name'];
	$publisher = $person || ( ! in_array( $profile['type'], array( 'person', 'none' ), true ) && ! empty( $settings['organization'] ) );
	$org = array( '@id' => $home . ( $person ? '#person' : '#organization' ) );
	$name = get_bloginfo( 'name' );
	$graph = array();
	$website = array( '@type' => 'WebSite', 'url' => $home ) + $site;
	if ( '' !== $name ) { $website['name'] = $name; }
	if ( $publisher ) { $website['publisher'] = $org; }
	if ( $person ) {
		$graph[] = array( '@type' => 'Person', 'name' => $profile['name'], 'url' => schema_public_url( $profile['person_url'] ) ?: $home ) + $org + array_filter( array(
			'image' => schema_public_url( $profile['person_image'] ), 'sameAs' => schema_profiles( $profile['person_profiles'] ),
		) );
	} elseif ( $publisher ) {
		$organization = array( '@type' => 'Organization', 'name' => $settings['organization'], 'url' => $home ) + $org;
		$organization += array_filter( array(
			'logo' => schema_public_url( $settings['organization_logo'] ?? '' ),
			'alternateName' => $settings['organization_alternate'] ?? '',
			'sameAs' => schema_profiles( $settings['organization_profiles'] ?? array() ),
		) );
		$graph[] = $organization;
	}
	$graph[] = $website;
	$post = $id ? get_post( $id ) : null;
	$webpage = array( '@type' => 'WebPage', 'url' => $url, 'isPartOf' => $site ) + $page;
	$visible = $post ? wp_strip_all_tags( $post->post_title ) : $name;
	if ( '' !== $visible ) { $webpage['name'] = $visible; }
	$trail = ! $front && $post && ! empty( $settings['schema_breadcrumbs'] ) ? schema_breadcrumb_trail( $post, $url, $settings ) : array();
	if ( $trail ) { $webpage['breadcrumb'] = array( '@id' => $url . '#breadcrumb' ); }
	$page_index = count( $graph );
	$graph[] = $webpage;
	if ( $trail ) { $graph[] = schema_breadcrumb_node( $trail, $url ); }
	$kind = meta_value( $id, 'schema_kind' );
	if ( $post && '' === $kind && ! $front && function_exists( __NAMESPACE__ . '\schema_policies' ) ) {
		$kind = schema_policy_kind( $post, schema_policies() );
	}
	if ( $post && '' === $kind ) {
		$inferred = entity_kind( $id );
		if ( ! empty( type_mapping( $post->post_type )['kind'] ) || ! in_array( $inferred, array( 'general', 'article' ), true ) ) {
			$kind = $inferred;
		}
	}
	if ( $post && '' !== $visible && ( in_array( $kind, array( 'article', 'guide', 'news' ), true ) || ( 'post' === $post->post_type && '' === $kind ) ) ) {
		$type = entity_types()[$kind]['schema'] ?? 'BlogPosting';
		$article = array( '@type' => $type, '@id' => $url . '#article', 'headline' => $visible, 'mainEntityOfPage' => $page, 'isPartOf' => $site );
		if ( $publisher ) { $article['publisher'] = $org; }
		$author = schema_article_author( $post );
		$image = schema_content_image( $post, $settings );
		if ( $author ) {
			$article['author'] = $person && $author['name'] === $profile['name'] && ( empty( $author['url'] ) || $author['url'] === $graph[0]['url'] ) ? $org : $author;
		}
		if ( '' !== $image ) { $article['image'] = $image; }
		$graph[] = $article + schema_dates( $id );
	}
	if ( $post && '' !== $visible && ! in_array( $kind, array( '', 'general', 'article', 'guide', 'news', 'product' ), true ) ) {
		$type = entity_types()[$kind]['schema'] ?? '';
		if ( $type && ! ( $front && $publisher && in_array( $kind, array( 'organization', 'person' ), true ) ) ) {
			$node = array( '@type' => $type, '@id' => $url . '#entity', 'name' => $visible, 'mainEntityOfPage' => $page );
			$graph[] = schema_extra_node( $id, $kind, $node, $publisher ? $graph[0] : array() );
		} elseif ( $front && $publisher && $type === $graph[0]['@type'] ) {
			$graph[0] = schema_extra_node( $id, $kind, $graph[0], array() );
		}
	}
	if ( $post && '' !== $visible && 'product' === $kind && optional_module( 'product', $id ) ) {
		$product = schema_product_node( $post, $url, $visible, $page, $settings );
		if ( $product ) {
			$variant = product_group_data( $id );
			if ( $variant ) {
				list( $group, $attributes ) = $variant;
				$product += $attributes;
				$product['isVariantOf'] = array( '@id' => $group['@id'] );
				$graph[] = $group;
			}
			$graph[] = $product;
		}
	}
	foreach ( $graph as $entity ) {
		if ( ( $entity['mainEntityOfPage'] ?? null ) !== $page ) { continue; }
		$graph[$page_index]['mainEntity'] = array( '@id' => $entity['@id'] );
		$image = $entity['image'] ?? '';
		$image = is_array( $image ) ? reset( $image ) : $image;
		if ( $image ) {
			$ref = array( '@id' => $url . '#primaryimage' );
			$graph[$page_index]['primaryImageOfPage'] = $ref;
			$graph[] = array( '@type' => 'ImageObject', 'url' => $image, 'contentUrl' => $image ) + $ref;
		}
		break;
	}
	if ( empty( $graph[$page_index]['primaryImageOfPage'] ) && ! empty( social_profile( $id )['primary'] ) ) {
		$image = social_media_url( (int) social_profile( $id )['primary'] );
		if ( $image ) {
			$ref = array( '@id' => $url . '#primaryimage' );
			$graph[$page_index]['primaryImageOfPage'] = $ref;
			$graph[] = array( '@type' => 'ImageObject', 'url' => $image, 'contentUrl' => $image ) + $ref;
		}
	}
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- 已有结构化数据适配器依赖此过滤器。
	return schema_unique_nodes( (array) apply_filters( 'llq_seo_schema_graph', $graph, $id, $url ), $url );
}

function schema_article_author( $post ): array {
	$name = meta_value( (int) $post->ID, 'schema_author' );
	$profile = schema_public_url( meta_value( (int) $post->ID, 'schema_author_url' ) );
	if ( '' === $name && 'wp' === meta_value( (int) $post->ID, 'schema_author_source' ) ) {
		$user = get_userdata( $post->post_author );
		if ( $user ) {
			$name = trim( wp_strip_all_tags( $user->display_name ) );
			if ( is_email( $name ) ) { $name = ''; }
		}
	}
	return '' === $name ? array() : array( '@type' => 'Person', 'name' => $name ) + ( $profile ? array( 'url' => $profile ) : array() );
}

function schema_content_image( $post, array $settings ): string {
	$image = canonical_input( meta_value( (int) $post->ID, 'schema_image' ) );
	if ( ! $image ) { $image = social_media_url( (int) ( social_profile( (int) $post->ID )['primary'] ?? 0 ) ); }
	if ( $image || empty( $settings['schema_featured_image'] ) ) { return $image; }
	$attachment_id = get_post_thumbnail_id( $post );
	return schema_attachment_url( (int) $attachment_id );
}

function schema_attachment_url( int $attachment_id ): string {
	$attachment = $attachment_id ? get_post( $attachment_id ) : null;
	if ( ! $attachment || ! wp_attachment_is_image( $attachment ) || 'publish' !== get_post_status( $attachment ) || '' !== $attachment->post_password ) { return ''; }
	$parent = (int) $attachment->post_parent;
	if ( $parent && ! route_public_post( $parent ) ) { return ''; }
	return schema_public_url( wp_get_attachment_image_url( $attachment_id, 'full' ) );
}

function schema_shop_handles_product( $post ): bool {
	if ( ! $post || 'product' !== $post->post_type || ! function_exists( 'WC' ) ) { return false; }
	$woo = \WC();
	return isset( $woo->structured_data ) && false !== has_action( 'woocommerce_single_product_summary', array( $woo->structured_data, 'generate_product_data' ) );
}

function schema_product_node( $post, string $url, string $name, array $page, array $settings ): array {
	$id = (int) $post->ID;
	$data = product_record( $post, $name );
	if ( $data['managed'] || $data['conflicts'] || ( '' === $data['model'] && ( ! $data['store'] || '' === $data['sku'] ) ) ) { return array(); }
	$product = array( '@type' => 'Product', '@id' => $url . '#product', 'url' => $url, 'name' => $name, 'mainEntityOfPage' => $page );
	foreach ( $data['properties'] as $property ) {
		$product['additionalProperty'][] = array( '@type' => 'PropertyValue' ) + $property;
	}
	$images = array_values( array_unique( array_filter( array_merge( array( schema_content_image( $post, $settings ) ), $data['images'] ) ) ) );
	$product += array_filter( array(
		'description' => excerpt_text( $post->post_excerpt ?: $post->post_content ),
		'image' => count( $images ) === 1 ? $images[0] : $images,
		'model' => $data['model'], 'sku' => $data['sku'],
		'brand' => $data['brand'] ? array( '@type' => 'Brand', 'name' => $data['brand'] ) : array(),
	), static function ( $value ) { return '' !== $value && array() !== $value; } );
	// Never replace variable or customer-specific store offers with local fallback prices.
	if ( $data['store'] ) { return $product; }
	$product = schema_extra_node( $id, 'product', $product, array() );
	$price = schema_meta_clean( 'schema_price', meta_value( $id, 'schema_price' ) );
	$currency = schema_meta_clean( 'schema_currency', meta_value( $id, 'schema_currency' ) );
	if ( 'sale' === meta_value( $id, 'schema_offer_mode' ) && '' !== $price && '' !== $currency ) {
		$product['offers'] = array( '@type' => 'Offer', 'url' => $url, 'price' => $price, 'priceCurrency' => $currency );
		$stock = schema_meta_clean( 'schema_availability', meta_value( $id, 'schema_availability' ) );
		if ( $stock ) { $product['offers']['availability'] = 'https://schema.org/' . $stock; }
	}
	return $product;
}

/** Keep the first linked node, preserving distinct entities of the same type. */
function schema_unique_nodes( array $graph, string $url ): array {
	$seen = $clean = array();
	foreach ( $graph as $entity ) {
		if ( ! is_array( $entity ) || ! inspection_schema_types( $entity ) ) { continue; }
		$keys = inspection_entity_keys( $entity, $url );
		if ( ! $keys ) { $keys['hash:' . hash( 'sha256', serialize( $entity ) )] = true; }
		if ( array_intersect_key( $seen, $keys ) ) { continue; }
		$seen += $keys;
		$clean[] = $entity;
	}
	return $clean;
}

function schema_output( int $id ): void {
	static $emitted = array();
	$key = get_current_blog_id() . ':' . $id;
	if ( isset( $emitted[$key] ) ) { return; }
	if ( is_paged() || (int) get_query_var( 'page' ) > 1 ) { return; }
	$settings = (array) get_option( 'llq_output_settings' );
	$emitted[$key] = true;
	$dates = schema_dates( $id );
	if ( ! empty( $settings['date'] ) && optional_module( 'baidu' ) && $dates && owns_output( 'dateUpdate', $id ) ) {
		echo '<meta name="dateUpdate" data-llq-output="dateUpdate" content="' . esc_attr( $dates['dateModified'] ?? $dates['datePublished'] ) . '">' . "\n";
	}
	if ( empty( $settings['schema'] ) || ! owns_output( 'schema', $id ) ) { return; }
	$url = current_output_canonical( $id, $settings );
	$listing = current_listing( $id );
	if ( ! $url || ! same_url( $url, $listing['url'] ?? ( $id ? get_permalink( $id ) : home_url( '/' ) ) ) ) { return; }
	$json = schema_json( $listing ? listing_graph( $listing ) : schema_graph( $id, $url, is_front_page() ) );
	if ( $json ) {
		wp_print_inline_script_tag( $json, array( 'type' => 'application/ld+json', 'data-llq-output' => 'schema' ) );
	}
}

function schema_json( array $graph ) {
	return wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => $graph ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE );
}
