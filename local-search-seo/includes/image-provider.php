<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** The core post provider supplies the eligible types and the site's existing query restrictions. */
final class Image_Provider extends \WP_Sitemaps_Posts {
	public $temporary = false;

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
		if ( ! route_public_post( $id ) || ! empty( social_profile( $id )['omit'] ) || has_local_noindex( $id ) ) { return false; }
		$url = (string) get_permalink( $post );
		foreach ( get_option( 'llq_map_exclusions', array() )['urls'] ?? array() as $excluded ) {
			if ( is_string( $excluded ) && rtrim( $url, '/' ) === rtrim( $excluded, '/' ) ) { return false; }
		}
		return ! has_local_alternate_canonical( $id, $url );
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

	/** Prime and release only request-local entries introduced by this batch. */
	private function visit( array $ids, string $type, callable $callback ): bool {
		global $wpdb;
		$release = array();
		if ( ! wp_using_ext_object_cache() ) {
			foreach ( array( 'posts', 'post_meta' ) as $group ) {
				$release[$group] = array_keys( wp_cache_get_multiple( $ids, $group ), false, true );
			}
		}
		try {
			_prime_post_caches( $ids, false, false );
			if ( ! empty( $wpdb->last_error ) ) { return false; }
			update_postmeta_cache( $ids );
			if ( ! empty( $wpdb->last_error ) ) { return false; }
			foreach ( $ids as $id ) {
				$post = get_post( $id );
				if ( $post instanceof \WP_Post && $type === $post->post_type && $this->eligible( $post ) ) {
					$callback( $post );
				}
				if ( ! empty( $wpdb->last_error ) ) { return false; }
			}
			return true;
		} finally {
			foreach ( $release as $group => $added ) {
				if ( $added ) { wp_cache_delete_multiple( $added, $group ); }
			}
		}
	}

	private function id_args( string $type ): array {
		// Mark just this core filter invocation. Our own noindex/canonical checks run per hydrated ID.
		$mark = static function ( $args, $current ) use ( $type ) {
			if ( $type === $current ) { $args['_local_search_seo_image_scope'] = true; }
			return $args;
		};
		add_filter( 'wp_sitemaps_posts_query_args', $mark, 9, 2 );
		try {
			$args = $this->get_posts_query_args( $type );
		} finally {
			remove_filter( 'wp_sitemaps_posts_query_args', $mark, 9 );
		}
		unset( $args['_local_search_seo_image_scope'] );
		$args['no_found_rows'] = true;
		$args['has_password'] = false;
		$args['fields'] = 'ids';
		$args['update_post_meta_cache'] = false;
		$args['update_post_term_cache'] = false;
		$args['cache_results'] = false;
		$args['post_type'] = $type;
		$args['post_status'] = 'publish';
		$args['suppress_filters'] = false;
		$args['paged'] = 1;
		return $args;
	}

	/** Continue after a stable post ID. Row offsets drift when an earlier post is unpublished. */
	private function slice_ids( array $args, int $after ): array {
		global $wpdb;
		$args['posts_per_page'] = 101;
		$args['orderby'] = 'ID';
		$args['order'] = 'ASC';
		if ( ! $after ) { return ( new \WP_Query( $args ) )->posts; }
		unset( $args['offset'] );
		// Limit the cursor to this specific query. Leave core eligibility and third-party filters intact.
		$query = new \WP_Query();
		$where = static function ( $clause, $current ) use ( $query, $after, $wpdb ) {
			if ( $query !== $current ) { return $clause; }
			return $clause . $wpdb->prepare( ' AND %i.ID > %d', $wpdb->posts, $after );
		};
		add_filter( 'posts_where', $where, 10, 2 );
		try {
			return $query->query( $args );
		} finally {
			remove_filter( 'posts_where', $where, 10 );
		}
	}

	/** One bounded slice per invocation. The old complete snapshot stays live until the last slice succeeds. */
	private function advance( string $type, string $key, string $dirty, array $lease ): bool {
		global $wpdb;
		$job = get_transient( $key . '_job' );
		if ( ! is_array( $job ) || ! isset( $job['after'] ) || $job['start'] < time() - DAY_IN_SECONDS ) {
			$job = array( 'token' => wp_generate_uuid4(), 'start' => time(), 'dirty' => $dirty, 'offset' => 0, 'after' => 0, 'count' => 0, 'tail' => array() );
		}
		$ids = $this->slice_ids( $this->id_args( $type ), $job['after'] );
		if ( ! empty( $wpdb->last_error ) || count( $ids ) > 101 ) { return false; }
		$last_id = $job['after'];
		foreach ( $ids as $id ) {
			if ( ! is_numeric( $id ) || (int) $id <= $last_id ) { return false; }
			$last_id = (int) $id;
		}
		$ids = array_map( 'intval', $ids );
		$end = microtime( true ) + 1.5;
		foreach ( array_chunk( array_slice( $ids, 0, 100 ), 8 ) as $batch ) {
			$ok = $this->visit( $batch, $type, function ( $post ) use ( &$job ) {
				if ( $this->images( $post, 1 ) ) { $job['tail'][] = (int) $post->ID; }
			} );
			if ( ! $ok ) { return false; }
			$job['offset'] += count( $batch );
			$job['after'] = end( $batch );
			if ( microtime( true ) > $end ) { break; }
		}
		$job['next'] = $job['after'] < $last_id;
		if ( $lease !== get_option( 'llq_img_lock_' . md5( $type ) ) ) { return false; }
		while ( count( $job['tail'] ) >= 500 || ( ! $job['next'] && $job['tail'] ) ) {
			$chunk = array_splice( $job['tail'], 0, 500 );
			$segment = $key . '_' . $job['token'] . '_' . intdiv( $job['count'], 500 );
			if ( ! set_transient( $segment, $chunk, 3 * DAY_IN_SECONDS ) && $chunk !== get_transient( $segment ) ) { return false; }
			$job['count'] += count( $chunk );
		}
		if ( $job['next'] ) {
			set_transient( $key . '_job', $job, DAY_IN_SECONDS );
			return false;
		}
		unset( $job['tail'], $job['next'] );
		$job['time'] = time();
		if ( ! set_transient( $key . '_ready', $job, DAY_IN_SECONDS ) ) { return false; }
		delete_transient( $key . '_job' );
		// Keep the start revision. Later edits require a follow-up pass, not a restart every time.
		if ( $job['dirty'] !== (string) get_transient( $key . '_dirty' ) ) { image_map_schedule( $type ); }
		return true;
	}

	/** No full-type scan on a frontend request. A direct sitemap read can also resume work without WP-Cron. */
	private function snapshot( string $type ): array {
		$key = image_map_cache_key( $type );
		$ready = get_transient( $key . '_ready' );
		$ready = is_array( $ready ) ? $ready : array();
		$dirty = (string) get_transient( $key . '_dirty' );
		if ( $ready && $ready['dirty'] === $dirty && $ready['time'] > time() - 6 * HOUR_IN_SECONDS ) { return $ready; }
		$lock = 'llq_img_lock_' . md5( $type );
		$held = get_option( $lock );
		if ( is_array( $held ) && ( $held['until'] ?? 0 ) < time() ) { delete_option( $lock ); }
		$lease = array( 'token' => wp_generate_uuid4(), 'until' => time() + 60 );
		if ( ! add_option( $lock, $lease, '', false ) ) { return $ready; }
		try {
			if ( ! $this->advance( $type, $key, $dirty, $lease ) ) {
				image_map_schedule( $type );
				return $ready;
			}
			return get_transient( $key . '_ready' ) ?: $ready;
		} finally {
			if ( get_option( $lock ) === $lease ) { delete_option( $lock ); }
		}
	}

	public function get_max_num_pages( $object_subtype = '' ) {
		if ( ! image_map_enabled() || ! isset( $this->get_object_subtypes()[$object_subtype] ) ) { return 0; }
		$ready = $this->snapshot( $object_subtype );
		return (int) ceil( ( $ready['count'] ?? 0 ) / $this->page_size() );
	}

	public function get_url_list( $page_num, $object_subtype = '' ) {
		if ( ! image_map_enabled() || $page_num < 1 || ! isset( $this->get_object_subtypes()[$object_subtype] ) ) { return array(); }
		$key = image_map_cache_key( $object_subtype );
		$ready = $this->snapshot( $object_subtype );
		$this->temporary = ! $ready || $ready['dirty'] !== (string) get_transient( $key . '_dirty' );
		if ( ! $ready ) { return array(); }
		$size = $this->page_size();
		$start = ( $page_num - 1 ) * $size;
		$ids = array();
		for ( $i = $start; $i < min( $start + $size, $ready['count'] ); ) {
			$part = get_transient( $key . '_' . $ready['token'] . '_' . intdiv( $i, 500 ) );
			if ( ! is_array( $part ) || count( $part ) !== min( 500, $ready['count'] - intdiv( $i, 500 ) * 500 ) ) {
				$this->temporary = true;
				delete_transient( $key . '_ready' );
				image_map_schedule( $object_subtype );
				return array();
			}
			$take = min( $start + $size - $i, count( $part ) - $i % 500 );
			$ids = array_merge( $ids, array_slice( $part, $i % 500, $take ) );
			$i += $take;
		}
		if ( ! $ids ) { return array(); }
		$args = $this->id_args( $object_subtype );
		if ( ! empty( $args['post__in'] ) ) { $ids = array_intersect( $ids, $args['post__in'] ); }
		$ids = array_diff( $ids, (array) ( $args['post__not_in'] ?? array() ) );
		if ( ! $ids ) { return array(); }
		$args['post__in'] = array_values( $ids );
		unset( $args['post__not_in'], $args['offset'] );
		$args['posts_per_page'] = $size;
		global $wpdb;
		$live = ( new \WP_Query( $args ) )->posts;
		if ( ! empty( $wpdb->last_error ) || ! is_array( $live ) ) { $this->temporary = true; return array(); }
		$entries = array();
		foreach ( array_chunk( array_intersect( $ids, $live ), 8 ) as $batch ) {
			$ok = $this->visit( $batch, $object_subtype, function ( $post ) use ( &$entries ) {
				$url = canonical_input( (string) get_permalink( $post ) );
				if ( ! $url ) { return; }
				$images = $this->images( $post, 100 );
				if ( $images ) { $entries[$url] = array( 'loc' => $url, 'images' => $images ); }
			} );
			if ( ! $ok ) { $this->temporary = true; return array(); }
		}
		return array_values( $entries );
	}
}
