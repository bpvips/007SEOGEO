<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** The core post provider supplies the eligible types and the site's existing query restrictions. */
final class Image_Provider extends \WP_Sitemaps_Posts {
	public function __construct() {
		$this->name = 'llqimages';
		$this->object_type = 'llqimages';
	}

	public function get_object_subtypes() {
		return array_filter( parent::get_object_subtypes(), static function ( $type ) {
			return $type instanceof \WP_Post_Type && 'attachment' !== $type->name && ! is_layout_type( $type->name );
		} );
	}

	private function page_size(): int {
		return max( 1, min( 100, (int) wp_sitemaps_get_max_urls( $this->object_type ) ) );
	}

	private function eligible( \WP_Post $post ): bool {
		$id = (int) $post->ID;
		if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) && did_action( 'woocommerce_init' ) ) {
			$product = wc_get_product( $id );
			if ( ! $product || ! $product->is_visible() ) { return false; }
		}
		return route_public_post( $id ) && empty( social_profile( $id )['omit'] ) && ! has_local_noindex( $id )
			&& ! has_local_alternate_canonical( $id, (string) get_permalink( $post ) );
	}

	/** Resolve only actual local attachments, never fetch remote markup or execute third-party shortcodes. */
	private function images( \WP_Post $post, int $limit ): array {
		$images = array();
		$uploads = wp_get_upload_dir();
		$base = trailingslashit( $uploads['baseurl'] );
		$add = static function ( $id ) use ( &$images ) {
			$url = social_media_url( (int) $id );
			if ( $url && strlen( $url ) < 2048 ) { $images[$url] = $url; }
		};
		$add( social_profile( $post->ID )['primary'] ?? 0 );
		$add( get_post_thumbnail_id( $post ) );
		if ( count( $images ) >= $limit ) { return array_values( $images ); }
		if ( inferred_product_type( $post->post_type ) ) {
			$data = commerce_product_data( $post ) ?: catalog_product_data( $post );
			foreach ( array_slice( (array) ( $data['images'] ?? array() ), 0, 50 ) as $id ) {
				if ( is_numeric( $id ) ) { $add( $id ); }
				if ( count( $images ) >= $limit ) { return array_values( $images ); }
			}
		}
		$html = new \WP_HTML_Tag_Processor( $post->post_content );
		$checked = 0;
		while ( $checked < 200 && $html->next_tag( 'IMG' ) ) {
			++$checked;
			$src = $html->get_attribute( 'src' );
			if ( ! is_string( $src ) || ! $src || $html->get_attribute( 'hidden' ) !== null || 'true' === $html->get_attribute( 'aria-hidden' ) ) { continue; }
			if ( '/' === $src[0] && '//' !== substr( $src, 0, 2 ) ) { $src = \WP_Http::make_absolute_url( $src, home_url( '/' ) ); }
			if ( 0 !== strpos( $src, $base ) || false !== strpos( $src, '?' ) || ! canonical_input( $src ) ) { continue; }
			$class = (string) $html->get_attribute( 'class' );
			$id = preg_match( '/\bwp-image-([1-9]\d*)\b/', $class, $match ) ? (int) $match[1] : attachment_url_to_postid( $src );
			if ( ! $id ) { continue; }
			$full = social_media_url( $id );
			if ( ! $full || dirname( $src ) !== dirname( $full ) ) { continue; }
			if ( $src !== $full ) {
				$meta = wp_get_attachment_metadata( $id );
				if ( ! in_array( rawurldecode( basename( $src ) ), array_column( $meta['sizes'] ?? array(), 'file' ), true ) ) { continue; }
			}
			$add( $id );
			if ( count( $images ) >= $limit ) { break; }
		}
		return array_values( $images );
	}

	/** Cache IDs only. Never serve cached URLs or permissions. */
	private function candidates( string $type, array $args ): array {
		$key = image_map_cache_key( $type );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) { return $cached; }
		if ( isset( $args['post__in'] ) && array( 0 ) === $args['post__in'] ) { return array(); }
		$args['posts_per_page'] = 100;
		$args['no_found_rows'] = true;
		$args['has_password'] = false;
		$args['post_type'] = $type;
		$args['post_status'] = 'publish';
		$args['fields'] = 'all';
		$args['update_post_meta_cache'] = true;
		$args['cache_results'] = true;
		$args['suppress_filters'] = false;
		$ids = array();
		$page = 1;
		do {
			$args['paged'] = $page++;
			$posts = ( new \WP_Query( $args ) )->posts;
			$previous_count = count( $ids );
			foreach ( $posts as $post ) {
				if ( $post instanceof \WP_Post && $post->post_type === $type && $this->eligible( $post ) && $this->images( $post, 1 ) ) {
					$ids[$post->ID] = (int) $post->ID;
				}
			}
			$last = $posts ? end( $posts ) : null;
			if ( ! $last || ! $last instanceof \WP_Post || ( isset( $previous_last ) && $previous_last === $last->ID && $previous_count === count( $ids ) ) ) { break; }
			$previous_last = $last->ID;
		} while ( count( $posts ) === 100 );
		$ids = array_values( $ids );
		set_transient( $key, $ids, 15 * MINUTE_IN_SECONDS );
		return $ids;
	}

	public function get_max_num_pages( $object_subtype = '' ) {
		if ( ! image_map_enabled() || ! isset( $this->get_object_subtypes()[$object_subtype] ) ) { return 0; }
		return (int) ceil( count( $this->candidates( $object_subtype, $this->get_posts_query_args( $object_subtype ) ) ) / $this->page_size() );
	}

	public function get_url_list( $page_num, $object_subtype = '' ) {
		if ( ! image_map_enabled() || $page_num < 1 || ! isset( $this->get_object_subtypes()[$object_subtype] ) ) { return array(); }
		$args = $this->get_posts_query_args( $object_subtype );
		$size = $this->page_size();
		$ids = array_slice( $this->candidates( $object_subtype, $args ), ( $page_num - 1 ) * $size, $size );
		if ( ! empty( $args['post__in'] ) ) { $ids = array_intersect( $ids, $args['post__in'] ); }
		$ids = array_diff( $ids, (array) ( $args['post__not_in'] ?? array() ) );
		if ( ! $ids ) { return array(); }
		$args['post__in'] = array_values( $ids );
		unset( $args['post__not_in'], $args['offset'] );
		$args['posts_per_page'] = $size;
		$args['paged'] = 1;
		$args['has_password'] = false;
		$args['post_type'] = $object_subtype;
		$args['post_status'] = 'publish';
		$args['fields'] = 'all';
		$args['update_post_meta_cache'] = true;
		$entries = array();
		foreach ( ( new \WP_Query( $args ) )->posts as $post ) {
			if ( ! $post instanceof \WP_Post || ! in_array( $post->ID, $ids, true ) || ! $this->eligible( $post ) ) { continue; }
			$url = canonical_input( (string) get_permalink( $post ) );
			if ( ! $url ) { continue; }
			$images = $this->images( $post, 100 );
			if ( $images ) { $entries[$url] = array( 'loc' => $url, 'images' => $images ); }
		}
		return array_values( $entries );
	}
}
