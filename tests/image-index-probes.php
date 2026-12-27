<?php
/** CLI-only bounded-work tests. WP_Query records object construction, not real DB timings. */
namespace LocalSearchSEO {
	function output_seo_provider() { return ''; }
	function is_layout_type( $type ) { return false; }
	function social_profile( $id ) { return array(); }
	function has_local_noindex( $id ) { return ! empty( $GLOBALS['exclude'][ $id ] ); }
	function has_local_alternate_canonical( $id, $url ) { return false; }
	function route_public_post( $id ) { ++$GLOBALS['visits']; return $id % 3 !== 0; }
	function social_media_url( $id ) { return $id ? 'https://example.test/images/' . $id . '.jpg' : ''; }
	function canonical_input( $url ) { return $url; }
	function inferred_product_type( $type ) { return false; }
}
namespace {
	if ( PHP_SAPI !== 'cli' ) { exit( 2 ); }
	use LocalSearchSEO as L;
	define( 'ABSPATH', __DIR__ );
	define( 'DAY_IN_SECONDS', 86400 );
	define( 'HOUR_IN_SECONDS', 3600 );
	$wpdb = new class {
		public $last_error = '';
		public $posts = 'wp_posts';
		public function prepare( $sql, $table, $after ) { return (string) $after; }
	};
	function add_filter( $name, $fn ) { $GLOBALS['where'] = $fn; }
	function remove_filter( $name, $fn ) { unset( $GLOBALS['where'] ); }
	$total = 10000;
	$opts = array( 'blog_public' => true, 'llq_image_map' => array( 'enabled' => true ) );
	$temp = $cache = array();
	$queries = $visits = $events = $counter = $max_batch = $checks = 0;
	class WP_Post {
		public $ID;
		public $post_content = '';
		public $post_type = 'post';
		public function __construct( $id ) { $this->ID = $id; }
	}
	class WP_Post_Type { public $name = 'post'; }
	class WP_Sitemaps_Posts {
		public $name;
		public $object_type;
		public function get_object_subtypes() { return array( 'post' => new WP_Post_Type() ); }
		protected function get_posts_query_args( $type ) {
			$marked = $GLOBALS['where']( array( 'third_party' => true ), $type );
			$result = L\sitemap_query_args( $marked, $type );
			if ( empty( $result['third_party'] ) || isset( $result['_local_search_seo_image_scope'] ) ) { throw new \Exception( 'filter scope' ); }
			return $result;
		}
	}
	class WP_Query {
		public $posts = array();
		public function __construct( $args = null ) {
			if ( null !== $args ) { $this->query( $args ); }
		}
		public function query( $args ) {
			$this->populate( $args );
			return $this->posts;
		}
		public function populate( $args ) {
			global $queries,$wpdb,$total;
			++$queries;
			check_image_provider( 'ids' === $args['fields'] && ! $args['cache_results'] && ! $args['update_post_meta_cache'], 'bounded queries use ids' );
			if ( ! empty( $GLOBALS['simulate_failure'] ) ) { $wpdb->last_error = 'fixture'; return; }
			if ( isset( $args['post__in'] ) ) { $this->posts = $args['post__in']; return; }
			$where = isset( $GLOBALS['where'] ) ? $GLOBALS['where']( '', $this ) : '';
			$first = (int) $where + 1;
			$last = min( $total, $first - 1 + $args['posts_per_page'] );
			$this->posts = $first <= $last ? array_values( array_diff( range( $first, $last ), $GLOBALS['deleted'] ?? array() ) ) : array();
		}
	}
	function wp_get_upload_dir() { return array( 'baseurl' => 'https://example.test/images' ); }
	function trailingslashit( $v ) { return rtrim( $v,'/' ) . '/'; }
	function wp_sitemaps_get_max_urls() { return 93; } // Deliberately cross segment boundaries.
	function get_option( $key ) { return $GLOBALS['opts'][$key] ?? false; }
	function add_option( $key, $value ) {
		if ( get_option( $key ) !== false ) { return false; }
		$GLOBALS['opts'][$key] = $value; return true;
	}
	function delete_option( $key ) { unset( $GLOBALS['opts'][$key] ); }
	function get_transient( $key ) { return $GLOBALS['temp'][$key] ?? false; }
	function set_transient( $key,$value ) { $GLOBALS['temp'][$key] = $value; return true; }
	function delete_transient( $key ) { unset( $GLOBALS['temp'][$key] ); }
	function wp_next_scheduled() { return $GLOBALS['events'] > 0; }
	function wp_schedule_single_event() { ++$GLOBALS['events']; }
	function wp_generate_uuid4() { return 'instance-' . ++$GLOBALS['counter']; }
	function wp_using_ext_object_cache() { return ! empty( $GLOBALS['persistent'] ); }
	function wp_cache_get_multiple( $ids,$group ) {
		$out = array();
		foreach ( $ids as $id ) { $out[$id] = $GLOBALS['cache'][$group][$id] ?? false; }
		return $out;
	}
	function _prime_post_caches( $ids ) {
		$GLOBALS['max_batch'] = max( $GLOBALS['max_batch'],count( $ids ) );
		foreach ( $ids as $id ) { $GLOBALS['cache']['posts'][$id] = true; }
	}
	function update_postmeta_cache( $ids ) {
		foreach ( $ids as $id ) { $GLOBALS['cache']['post_meta'][$id] = true; }
	}
	function wp_cache_delete_multiple( $ids,$group ) {
		if ( wp_using_ext_object_cache() ) { throw new \Exception( 'evicted persistent cache' ); }
		foreach ( $ids as $id ) { unset( $GLOBALS['cache'][$group][$id] ); }
	}
	function get_post( $id ) { return new WP_Post( $id ); }
	function get_post_thumbnail_id( $post ) { return $post->ID; }
	function get_permalink( $post ) { return 'https://example.test/' . $post->ID; }
	class WP_HTML_Tag_Processor {
		function __construct( $s ) {}
		function next_tag() { return false; }
	}
	function check_image_provider( $ok, $name ) {
		if ( ! $ok ) { throw new \RuntimeException( $name ); }
		++$GLOBALS['checks'];
	}
	set_error_handler( function ( $severity, $text ) { throw new \RuntimeException( $text ); } );
	require dirname( __DIR__ ) . '/local-search-seo/includes/sitemap.php';
	require dirname( __DIR__ ) . '/local-search-seo/includes/image-sitemap.php';
	$opts['llq_map_exclusions'] = array( 'posts' => array( 2 ) );
	$filtered = L\sitemap_query_args( array( '_local_search_seo_image_scope' => true, 'post__in' => array( 1, 2, 3 ) ), 'post' );
	check_image_provider( $filtered['post__in'] === array( 1, 3 ), 'explicit exclusions and third-party scope retained' );
	unset( $opts['llq_map_exclusions'] );
	require dirname( __DIR__ ) . '/local-search-seo/includes/image-provider.php';
	$provider = new L\Image_Provider();
	$key = L\image_map_cache_key( 'post' );
	$lock = 'llq_img_lock_' . md5( 'post' );
	$cache['posts'][1] = $cache['post_meta'][2] = true;
	$pages = $provider->get_max_num_pages( 'post' );
	check_image_provider( ! $pages && 1 === $queries && 100 === $visits && $events === 1 && L\image_map_pending( 'post' ), 'cold limit' );
	$opts[$lock] = array( 'until' => time() + 10 );
	check_image_provider( ! $provider->get_url_list( 1, 'post' ) && $provider->temporary && 1 === $queries, 'concurrent read does not scan or return permanent miss' );
	$opts[$lock]['until'] = time() - 2;
	$simulate_failure = true;
	check_image_provider( ! $provider->get_max_num_pages( 'post' ) && ! get_transient( $key . '_ready' ) && get_transient( $key . '_job' )['offset'] === 100, 'failure never commits incomplete work' );
	$simulate_failure = false;
	$wpdb->last_error = '';
	for ( $i = 1; $i <= 99; ++$i ) { $pages = $provider->get_max_num_pages( 'post' ); }
	check_image_provider( $pages === 72 && $visits === 10000 && $events === 1 && $max_batch === 8 && ! L\image_map_pending( 'post' ), '10,000 rows completed without lock or partial publication' );
	$cold = $queries;
	check_image_provider( $provider->get_max_num_pages( 'post' ) === 72 && $queries === $cold, 'warm index performs zero candidate queries' );
	$seen = array();
	for ( $i = 1; $i <= $pages; ++$i ) {
		foreach ( $provider->get_url_list( $i, 'post' ) as $entry ) {
			$seen[] = (int) basename( $entry['loc'] );
		}
	}
	$expected = array_values( array_filter( range( 1,$total ), function ( $id ) { return $id % 3 !== 0; } ) );
	check_image_provider( $seen === $expected && count( $cache['posts'] ) === 1 && count( $cache['post_meta'] ) === 1 && $cache['posts'][1] && $cache['post_meta'][2], 'ordered exact coverage, no cache pollution' );
	$opts['llq_map_exclusions'] = array( 'urls' => array( 'https://example.test/1/' ) );
	$filtered_rows = $provider->get_url_list( 1, 'post' );
	check_image_provider( count( $filtered_rows ) === 92 && $filtered_rows[0]['loc'] === get_permalink( new WP_Post( 2 ) ), 'literal sitemap URL excluded from warm image list' );
	unset( $opts['llq_map_exclusions'] );
	$exclude[1] = true;
	L\image_map_dirty( 'post' );
	$rows = $provider->get_url_list( 1, 'post' );
	check_image_provider( count( $rows ) === 92 && $rows[0]['loc'] === get_permalink( new WP_Post( 2 ) ) && L\image_map_pending( 'post' ), 'stale snapshot filters changed permissions' );
	$ready = get_transient( $key . '_ready' );
	delete_transient( $key . '_' . $ready['token'] . '_0' );
	check_image_provider( ! $provider->get_url_list( 1,'post' ) && $provider->temporary && ! get_transient( $key . '_ready' ), 'evicted page remains unverified' );
	$temp = array(); $persistent = true; $total = 3;
	L\image_map_dirty( 'post' );
	check_image_provider( $provider->get_max_num_pages( 'post' ) === 1 && ! empty( $cache['posts'][3] ), 'no shared backend eviction' );
	$temp = array(); $total = 301; $exclude = array();
	$provider->get_max_num_pages( 'post' );
	for ( $i = 2; $i <= 4; ++$i ) {
		$deleted[] = $i;
		L\image_map_dirty( 'post' );
		$pages = $provider->get_max_num_pages( 'post' );
		$checkpoint = get_transient( $key . '_job' ) ?: get_transient( $key . '_ready' );
		check_image_provider( $checkpoint['after'] === min( 100 * $i, 301 ), 'continuous edits make progress by ID' );
	}
	check_image_provider( $pages === 3 && L\image_map_pending( 'post' ) && ! isset( $GLOBALS['where'] ), 'stable snapshot published, follow-up pending, no leaked query filter' );
	$current = get_transient( $key . '_ready' );
	$chunk = get_transient( $key . '_' . $current['token'] . '_0' );
	check_image_provider( in_array( 101, $chunk, true ) && end( $chunk ) === 301, 'prior deletions do not skip IDs' );
	$deleted = array();
	for ( $i = 1; $i <= 4; ++$i ) { $provider->get_max_num_pages( 'post' ); }
	check_image_provider( ! L\image_map_pending( 'post' ), 'quiet pass catches up to last revision' );
	echo "Image index: $checks passed; 10000 synthetic posts, 100 visits on first call, at most $max_batch primed together, " . count( $seen ) . " eligible URLs preserved\n";
}
