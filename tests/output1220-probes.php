<?php
/** Offline WordPress hook fixtures. No actual SEO plugin or website is loaded. */
namespace {
	if ( 'cli' !== PHP_SAPI ) { exit( 2 ); }
	define( 'ABSPATH', __DIR__ );
	define( 'WP_PLUGIN_DIR', __DIR__ . '/test-plugins' );
	class WP_Post {
		public $ID = 7, $post_type = 'post', $post_status = 'publish', $post_password = '';
	}
	class WP_Term {
		public $term_id = 7, $taxonomy = 'category';
	}
}
namespace LocalSearchSEO {
	foreach ( array( 'metadata', 'output', 'frontend', 'index-policy', 'schema', 'modules/taxonomies', 'sitemap', 'image-sitemap', 'site-tags' ) as $file ) {
		require_once dirname( __DIR__ ) . '/local-search-seo/includes/' . $file . '.php';
	}

	function check_standby( $valid, $label ) {
		if ( ! $valid ) { throw new \RuntimeException( $label ); }
		++$GLOBALS['checks'];
	}
	function is_file( $path ) { return in_array( $path, $GLOBALS['files'], true ); }
	function is_multisite() { return true; }
	function get_current_blog_id() { return $GLOBALS['blog']; }
	function get_site_option( $key, $default = null ) { return $GLOBALS['network'][ $key ] ?? $default; }
	function get_option( $key, $default = null ) { return $GLOBALS['opts'][ $key ] ?? $default; }
	function get_post_meta( $id, $key ) { return $GLOBALS['data'][ $key ] ?? ''; }
	function get_term_meta() { return array( 'title' => 'Local', 'description' => 'Local', 'noindex' => '1' ); }
	function get_post_types() { return array( 'post' ); }
	function get_post() { return $GLOBALS['post']; }
	function get_post_status() { return get_post()->post_status; }
	function get_post_datetime() { return new \DateTimeImmutable( '2025-01-05T10:00:00+00:00' ); }
	function get_queried_object() { return is_category() ? new \WP_Term() : get_post(); }
	function get_queried_object_id() { return 7; }
	function get_query_var() { return 0; }
	function get_permalink() { return 'https://example.invalid/article/'; }
	function home_url( $path ) { return 'https://example.invalid' . $path; }
	function wp_get_canonical_url() { return get_permalink(); }
	function esc_attr( $text ) { return htmlspecialchars( $text ); }
	function esc_url( $url ) { return $url; }
	function wp_unslash( $v ) { return $v; }
	function sanitize_text_field( $v ) { return $v; }
	function route_public_post() { return true; }
	function optional_module() { return true; }
	function is_singular() { return 'post' === $GLOBALS['context']; }
	function is_home() { return 'home' === $GLOBALS['context']; }
	function is_front_page() { return is_home(); }
	function is_category() { return 'term' === $GLOBALS['context']; }
	function is_taxonomy_viewable() { return true; }
	function is_feed() { return false; }
	function is_paged() { return false; }
	function is_preview() { return false; }
	function is_embed() { return false; }
	function is_404() { return false; }
	function is_admin() { return false; }
	function is_search() { return false; }
	function is_author() { return false; }
	function is_date() { return false; }
	function is_attachment() { return false; }
	function is_tag() { return false; }
	function is_tax() { return false; }
	function add_filter( $name, $fn, $priority = 10 ) { $GLOBALS['hooks'][ $name ][ $priority ][] = $fn; }
	function add_action( ...$args ) { add_filter( ...$args ); }
	function remove_action( $name, $fn ) { $GLOBALS['removed'][] = array( $name, $fn ); }
	function apply_filters( $name, $value, ...$args ) {
		$filters = $GLOBALS['hooks'][ $name ] ?? array();
		ksort( $filters );
		foreach ( $filters as $group ) {
			foreach ( $group as $fn ) { $value = $fn( $value, ...$args ); }
		}
		return $value;
	}
	function do_action( $name, ...$args ) {
		foreach ( $GLOBALS['hooks'][ $name ] ?? array() as $group ) {
			foreach ( $group as $fn ) { $fn( ...$args ); }
		}
	}
	function register_fixture() {
		$GLOBALS['hooks'] = $GLOBALS['removed'] = array();
		register_frontend();
		register_schema();
		register_index_policy();
		register_sitemap();
		register_taxonomy_tools();
	}
	function head_html() {
		do_action( 'wp' );
		ob_start();
		do_action( 'wp_head' );
		return ob_get_clean();
	}

	$checks = 0;
	$blog = 1;
	$post = new \WP_Post();
	$context = 'post';
	$opts = array(
		'blog_public' => 1,
		'llq_output_settings' => array( 'date' => true, 'schema' => true ),
		'llq_index_policy' => array( 'authors' => true ),
		'llq_image_map' => array( 'enabled' => true ),
		'llq_map_exclusions' => array(
			'types' => array( 'post' ), 'posts' => array( 7 ), 'taxonomies' => array( 'category' ),
			'terms' => array( 'topic' => array( 7 ) ), 'urls' => array( get_permalink() ),
		),
		'llq_site_tags' => array( 'google-site-verification' => 'fixture' ),
	);
	$data = array(
		meta_key( 'title' ) => 'Local title',
		meta_key( 'description' ) => 'Local description',
		meta_key( 'keywords' ) => 'Local keywords',
		meta_key( 'noindex' ) => '1',
		meta_key( 'social' ) => array( 'noimageindex' => '1' ),
		meta_key( 'cards' ) => array( 'formats' => array( 'X Card' ) ),
	);
	$files = $network = array();
	$types = array( 'post' => true, 'page' => true );
	$taxonomies = array( 'category' => true, 'topic' => true );
	$terms = array( 'include' => array( 7, 8 ) );
	$args = array( 'post__in' => array( 7, 8 ), 'post__not_in' => array( 9 ) );
	$robots = array( 'index' => true, 'follow' => true );
	$entry = array( 'loc' => get_permalink() );
	$original = $opts;
	$names = seo_suite_names();
	$sources = array_flip( seo_suite_files() );
	$before = $data;
	foreach ( $names as $slug => $label ) {
		++$blog;
		$files = array( WP_PLUGIN_DIR . '/' . $sources[ $slug ] );
		$opts['active_plugins'] = array( $sources[ $slug ] );
		check_standby( output_seo_provider() === $label, 'provider ' . $slug );
		foreach ( array( 'post', 'home', 'term' ) as $context ) {
			register_fixture();
			add_action( 'wp_head', static function () { echo '<meta name="description" content="Theme">'; } );
			check_standby( '<meta name="description" content="Theme">' === head_html(), 'preserve unrelated head output' );
			check_standby( ! $removed && empty( $hooks['llq_theme_description_meta_tag'] ), 'leave theme and core canonical alone' );
			check_standby( ! isset( $hooks['document_title_parts'] ), 'no title takeover' );
			check_standby( apply_filters( 'wp_robots', $robots ) === $robots, 'do not override public robots' );
		}
		check_standby( ! archive_listing_access( array( 'key' => 'term:category:7' ) )['allowed'], 'archive rule paused' );
		check_standby( ! listing_for_url( 7, get_permalink() . '?course_page=2' ), 'singular listing paused' );
		check_standby( ! image_map_enabled() && ! seo_card_values( 7 ), 'no images map or social cards' );
		check_standby( apply_filters( 'wp_sitemaps_posts_query_args', $args, 'post' ) === $args + array( 'has_password' => false ), 'post rules paused, protected content excluded' );
		check_standby( apply_filters( 'wp_sitemaps_taxonomies_query_args', $terms, 'category' ) === $terms, 'taxonomy exclusions paused' );
		check_standby( apply_filters( 'wp_sitemaps_taxonomies_query_args', $terms, 'topic' ) === $terms, 'term IDs paused' );
		check_standby( apply_filters( 'wp_sitemaps_post_types', $types ) === $types, 'post types preserved' );
		check_standby( apply_filters( 'wp_sitemaps_taxonomies', $taxonomies ) === $taxonomies, 'taxonomy types preserved' );
		check_standby( apply_filters( 'wp_sitemaps_add_provider', true, 'users' ), 'user sitemap preserved' );
		check_standby( apply_filters( 'wp_sitemaps_posts_entry', $entry, $post ) === $entry, 'no injected lastmod' );
		foreach ( array( 'posts', 'taxonomies' ) as $group ) {
			check_standby( array( $entry ) === apply_filters( "wp_sitemaps_{$group}_pre_url_list", array( $entry ), 'post', 1 ), 'literal URL exclusion paused' );
			check_standby( null === apply_filters( "wp_sitemaps_{$group}_pre_max_num_pages", null, 'post' ), 'no count override' );
		}
		$context = 'home';
		ob_start();
		print_site_tags();
		check_standby( false !== strpos( ob_get_clean(), 'google-site-verification' ), 'verification tag remains independent' );
		$context = 'post';
		$post->post_password = 'protected';
		register_fixture();
		check_standby( '' === head_html() && array( 'follow' => true, 'noindex' => true ) === apply_filters( 'wp_robots', $robots ), 'password noindex preserved' );
		$post->post_password = '';
		check_standby( $before === $data && $opts === $original + array( 'active_plugins' => array( $sources[ $slug ] ) ), 'no settings or data writes' );
	}
	++$blog;
	$network['active_sitewide_plugins'] = array( $sources['yoast'] => 1 );
	$files[] = WP_PLUGIN_DIR . '/' . $sources['yoast'];
	register_fixture();
	check_standby( output_multiple_seo_providers() && '' === head_html(), 'network plus site provider' );

	++$blog;
	$network = array();
	$opts['active_plugins'] = array();
	$opts['llq_output_settings']['schema'] = false;
	$data[ meta_key( 'cards' ) ] = array();
	register_fixture();
	$html = head_html();
	check_standby( false !== strpos( $html, 'Local description' ) && false !== strpos( $html, 'Local keywords' ) && false !== strpos( $html, 'data-llq-output="canonical"' ), 'restore local metadata' );
	check_standby( false !== strpos( $html, 'data-llq-output="dateUpdate"' ), 'restore dateUpdate' );
	check_standby( isset( apply_filters( 'wp_robots', $robots )['noindex'] ), 'restore local noindex' );
	check_standby( array( 0 ) === apply_filters( 'wp_sitemaps_posts_query_args', $args, 'post' )['post__in'], 'resume configured exclusions' );
	check_standby( isset( apply_filters( 'wp_sitemaps_posts_entry', $entry, $post )['lastmod'] ), 'restore fallback sitemap date' );
	check_standby( image_map_enabled(), 'restore local image provider' );
	echo "Output conflict guard: $checks passed\n";
}
