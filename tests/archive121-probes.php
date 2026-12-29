<?php
/** CLI-only contracts for opt-in dynamic archive pagination. No requests or database writes. */
if ( PHP_SAPI !== 'cli' ) { exit( 2 ); }
use LocalSearchSEO as L;
define( 'ABSPATH', __DIR__ );
$base = 'https://example.test/subsite/';
$options = array( 'blog_public' => '1', 'active_plugins' => array( 'shop' ), 'permalink_structure' => '/%postname%/' );
$filters = $events = $term_meta = array();
$checks = 0;
function archive_check( $value, string $case ): void {
	if ( ! $value ) { throw new RuntimeException( 'FAIL ' . $case ); }
	++$GLOBALS['checks'];
}
function get_option( $key, $default = false ) { return $GLOBALS['options'][$key] ?? $default; }
function get_term_meta( $id, $key, $single ) { return $GLOBALS['term_meta'][$id] ?? array(); }
function get_current_blog_id() { return 2; }
function is_multisite() { return false; }
function get_locale() { return 'zh_CN'; }
function get_template() { return 'theme'; }
function get_stylesheet() { return $GLOBALS['theme'] ?? 'theme'; }
function wp_get_theme() { return new class {
	function parent() { return false; }
	function get( $name ) { return '1.0'; }
}; }
function apply_filters( $hook, $value, ...$args ) { return $GLOBALS['filters'][$hook] ?? $value; }
function has_action( $hook, $callback ) { return ! empty( $GLOBALS['catalog_active'] ) && is_array( $callback ) && $callback[1] === 'render' ? 10 : false; }
function doing_action( $hook ) { return 'wp_head' === $hook; }
function add_action( $key, $fn ) { $GLOBALS['events'][$key][] = $fn; }
function add_filter( $key, $fn ) { add_action( $key, $fn ); }
function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
function esc_url_raw( $url, $schemes ) { return filter_var( $url, FILTER_VALIDATE_URL ) ? $url : ''; }
function esc_url( $url ) { return htmlspecialchars( $url, ENT_QUOTES ); }
function esc_attr( $text ) { return htmlspecialchars( $text, ENT_QUOTES ); }
function wp_unslash( $value ) { return $value; }
function sanitize_text_field( $value ) { return trim( $value ); }
function wp_hash( $value ) { return substr( hash( 'sha256', $value ), 0, 32 ); }
function home_url( $path ) { return $GLOBALS['base'] . ltrim( $path, '/' ); }
function trailingslashit( $str ) { return rtrim( $str, '/' ) . '/'; }
function untrailingslashit( $str ) { return rtrim( $str, '/' ); }
class WP_Post_Type {
	public $has_archive = true;
	public $name = 'workshop';
	public $labels;
	function __construct() { $this->labels = (object) array( 'name' => 'Workshops' ); }
}
class WP_Term { public $term_id = 7; public $taxonomy = 'region'; public $name = 'West'; }
function get_post_type_object( $type ) { return 'workshop' === $type ? new WP_Post_Type() : null; }
function get_post_type_archive_link( $type ) { return home_url( '/workshops/' ); }
function is_post_type_viewable( $type ) { return true; }
function is_taxonomy_viewable( $name ) { return 'region' === $name; }
function get_term( $id, $name ) { return 7 === $id && 'region' === $name ? new WP_Term() : null; }
function get_term_link( $term ) { return home_url( '/region/west/' ); }
function get_queried_object() { return $GLOBALS['object']; }
function get_query_var( $var ) { return 0; }
function is_archive() { return true; }
function is_post_type_archive() { return get_queried_object() instanceof WP_Post_Type; }
function is_tax() { return get_queried_object() instanceof WP_Term; }
function is_category() { return false; }
function is_tag() { return false; }
function is_paged() { return ! empty( $GLOBALS['paged'] ); }
function is_search() { return false; }
function is_404() { return false; }
function is_date() { return false; }
function is_author() { return false; }
function is_feed() { return false; }
function is_embed() { return false; }
function is_preview() { return false; }
function is_user_logged_in() { return ! empty( $GLOBALS['logged'] ); }
foreach ( array( 'metadata', 'core/entities', 'output', 'modules/taxonomies', 'frontend', 'public-links' ) as $file ) {
	require_once dirname( __DIR__ ) . '/local-search-seo/includes/' . $file . '.php';
}
set_error_handler( static function ( $level, $message ) {
	if ( error_reporting() & $level ) { throw new RuntimeException( $message ); }
} );
function archive_head( $url, $proof = '', $noindex = false ) {
	$GLOBALS['events'] = array();
	$_SERVER['QUERY_STRING'] = (string) parse_url( $url, PHP_URL_QUERY );
	$_SERVER['REQUEST_URI'] = parse_url( $url, PHP_URL_PATH ) . '?' . $_SERVER['QUERY_STRING'];
	$_SERVER['HTTP_X_LLQ_CHECK'] = $proof;
	L\setup_archive_pagination();
	foreach ( $GLOBALS['events']['wp_robots'] ?? array() as $fn ) { $fn( $noindex ? array( 'noindex' => true ) : array() ); }
	ob_start();
	if ( isset( $GLOBALS['catalog_hook'] ) && ! empty( $GLOBALS['events']['llq_theme_description_meta_tag'] ) ) {
		$enabled = $GLOBALS['catalog_hook'];
		foreach ( $GLOBALS['events']['llq_theme_description_meta_tag'] as $filter ) { $enabled = $filter( $enabled ); }
		if ( $enabled ) { echo '<meta name="description" content="before">'; }
	}
	foreach ( $GLOBALS['events']['wp_head'] ?? array() as $fn ) { $fn(); }
	return ob_get_clean();
}
archive_check( L\archive_listing_path_key( '/成都/' ) === L\archive_listing_path_key( '/%E6%88%90%E9%83%BD/' ), 'Chinese UTF-8 and escaped browser input' );
archive_check( L\archive_listing_path_key( '/a%2Fb/' ) !== L\archive_listing_path_key( '/a/b/' ), 'do not decode path separators' );
archive_check( L\public_paging_parts( home_url( '/成都/?query-3-page=2' ) ) === L\public_paging_parts( home_url( '/%E6%88%90%E9%83%BD/?query-3-page=2' ) ), 'same link family across UTF-8 encodings' );
archive_check( L\archive_listing_path_key( '/A/' ) !== L\archive_listing_path_key( '/a/' ), 'path case matters' );
foreach ( array( 'archive:missing', 'term:region:0', 'term:region:8', 'term:secret:7', 'content:7', '' ) as $bad ) {
	archive_check( ! L\archive_listing_target( array( 'key' => $bad ) ), 'unsupported ' . $bad );
}
foreach ( array( 'archive:workshop' => new WP_Post_Type(), 'term:region:7' => new WP_Term() ) as $key => $object ) {
	$target = L\archive_listing_target( array( 'key' => $key ) );
	archive_check( $target['key'] === $key && $target['term_id'] === ( is_tax() ? 7 : 0 ), 'resolve' );
	$prefix = $target['base'];
	$url = $prefix . '?course_page=2';
	$rule = array( 'primary' => true, 'base' => $prefix, 'key' => 'course_page', 'total' => 3,
		'suffix' => true, 'verified' => true, 'environment' => L\archive_listing_environment(), 'handoff' => false );
	$options['llq_archive_listing_rules'] = array();
	archive_check( '' === archive_head( $url ), 'no implicit takeover' );
	$token = time() . '.' . str_repeat( 'a', 36 );
	$ask = $token . '.' . L\share_marker( 0, $token, 'archive-ask:' . $key . ':course_page:2' );
	$answer = L\share_marker( 0, $token, 'archive-answer:' . $key . ':course_page:2' );
	archive_check( false !== strpos( archive_head( $url, $ask ), $answer ), 'scoped receipt exists before grant' );
	archive_check( '' === archive_head( $prefix . '?course_page=3', $ask ), 'receipt cannot cross pages' );
	archive_check( '' === archive_head( $url, $token . '.' . str_repeat( '1', 32 ) ), 'incorrect proof' );
	$logged = true;
	archive_check( '' === archive_head( $url, $ask ), 'no receipt while authenticated' );
	$logged = false;
	$options['llq_archive_listing_rules'][$key] = $rule;
	foreach ( array( '?course_page=1', '?course_page=0', '?course_page=02', '?course_page=4', '?course_page=2&other=1', '?course_page=2&course_page=3', '?other_page=2', '?paged=2', '?page=2' ) as $ignored ) {
		archive_check( '' === archive_head( $prefix . $ignored ), 'ignore ' . $ignored );
	}
	archive_check( '' === archive_head( home_url( '/elsewhere/?course_page=2' ) ), 'no aliases' );
	archive_check( '' === archive_head( $url, '', true ), 'wp_robots noindex' );
	archive_check( ! L\archive_listing_for_url( $target, $url, array( 'verified' => false ) + $rule ), 'no proof' );
	archive_check( ! L\archive_listing_for_url( $target, $url, array( 'primary' => false ) + $rule ), 'secondary list' );
	archive_check( ! L\archive_listing_for_url( $target, $url, array( 'total' => '3' ) + $rule ), 'invalid page count' );
	archive_check( ! L\archive_listing_for_url( $target, 'https://example.test/other/?course_page=2', $rule ), 'different subsite' );
	archive_check( ! L\archive_listing_for_url( $target, $url . '#extra', $rule ), 'fragment' );
	$expected = '<link rel="canonical" data-llq-output="canonical" href="' . $url . '">' . "\n";
	archive_check( $expected === archive_head( $url ), 'one canonical' );
	$parts = $events['document_title_parts'][0]( array( 'title' => 'Page title' ) );
	archive_check( '第 2 页' === $parts['page'] && 'Page title' === $parts['title'], 'append page label' );
	$parts = $events['document_title_parts'][0]( array( 'title' => 'Title', 'page' => 'Custom' ) );
	archive_check( 'Custom' === $parts['page'], 'existing pager' );
	$theme = 'other-theme';
	archive_check( '' === archive_head( $url ), 'theme changed' );
	$theme = 'theme';
	$options['active_plugins'][] = 'other';
	archive_check( '' === archive_head( $url ), 'plugin set changed' );
	array_pop( $options['active_plugins'] );
	$paged = true;
	archive_check( '' === archive_head( $url ), 'native pagination' );
	$paged = false;
	$options['blog_public'] = 0;
	archive_check( '' === archive_head( $url ), 'not public' );
	$options['blog_public'] = 1;
	$options['llq_output_settings'] = array( 'external' => array( 'canonical', 'title' ) );
	archive_check( '' === archive_head( $url ), 'manual external needs explicit exception' );
	$options['llq_archive_listing_rules'][$key]['handoff'] = true;
	archive_check( $expected === archive_head( $url ) && empty( $events['document_title_parts'] ), 'only approved field' );
	$options['llq_foreign_home'] = array( 'canonical' );
	archive_check( '' === archive_head( $url ), 'historical delegation' );
	unset( $options['llq_foreign_home'] );
	$filters['llq_seo_output_owner'] = 'unknown';
	archive_check( '' === archive_head( $url ), 'unknown provider' );
	$filters = array();
	if ( is_tax() ) {
		$filters['llq_seo_term_owner'] = 'external';
		archive_check( '' === archive_head( $url ), 'taxonomy filter' );
		$filters = array();
		$term_meta[7] = array( 'noindex' => '1' );
		archive_check( '' === archive_head( $url ), 'term noindex' );
		$term_meta[7] = array( 'canonical' => home_url( '/old/' ) );
		archive_check( '' === archive_head( $url ), 'legacy term canonical' );
		$term_meta = array();
	}
	unset( $options['llq_output_settings'] );
}
// Real frontend hooks with the catalog adapter. No rule until an administrator has approved these fields.
class ArchiveCatalogModule { const CPT = 'workshop'; }
class ArchiveCatalogRenderer {
	const OPTION = 'qa_workshop_copy';
	public static function enabled() { return true; }
}
class_alias( 'ArchiveCatalogModule', 'Elementor\Modules\ProductCatalog\Module' );
class_alias( 'ArchiveCatalogRenderer', 'Elementor\Modules\ProductCatalog\Classes\Catalog_SEO' );
$catalog_active = true;
$object = new WP_Post_Type();
$target = L\archive_listing_target( array( 'key' => 'archive:workshop' ) );
$url = $target['base'] . '?llq_dir_example_page=2';
$options['llq_output_settings'] = array( 'external' => array( 'title', 'canonical', 'description' ) );
$grant = array(
	'base' => $target['base'], 'key' => 'llq_dir_example_page', 'primary' => true, 'total' => 3,
	'verified' => true, 'environment' => L\archive_listing_environment(), 'handoff' => true,
	'suffix' => true, 'title_grant' => L\archive_copy_owner( $target, 'title' ),
	'description' => 'Arts & "Design"', 'description_grant' => L\archive_copy_owner( $target, 'description' ),
);
$options['llq_archive_listing_rules'] = array( $target['key'] => $grant );
$catalog_hook = true;
$head = archive_head( $url );
archive_check( 1 === substr_count( $head, 'name="description"' ) && false !== strpos( $head, '第 2 页，共 3 页。Arts &amp; &quot;Design&quot;' ), 'single escaped description' );
archive_check( 1 === substr_count( $head, 'rel="canonical"' ) && false !== strpos( $head, $url ), 'dedicated page canonical' );
archive_check( '第 2 页' === $events['document_title_parts'][0]( array( 'title' => 'Workshop' ) )['page'], 'approved external title number' );
$catalog_hook = false;
archive_check( false === strpos( archive_head( $url ), 'name="description"' ), 'provider already suppressed' );
$catalog_hook = true;
$options['qa_workshop_copy'] = array( 'description' => 'New content' );
archive_check( '' === archive_head( $url ), 'do not publish stale catalog text' );
unset( $options['qa_workshop_copy'] );
$catalog_active = false;
archive_check( '' === archive_head( $url ), 'hook no longer attached' );
$catalog_active = true;
archive_check( '' === archive_head( $url . '&sort=desc' ) && '' === archive_head( $url . '0' ), 'only reviewed pages' );
unset( $options['llq_output_settings'], $catalog_hook, $catalog_active );
$object = new WP_Term();
$url = $prefix . '?course_page=2';
$options['llq_archive_listing_rules'][$key] = $rule;
define( 'RANK_MATH_VERSION', 'fixture' );
archive_check( '' === archive_head( $url ), 'known SEO provider' );
define( 'WPSEO_VERSION', 'fixture' );
archive_check( '' === archive_head( $url ), 'multiple providers' );
echo "Archive pagination: $checks passed\n";
