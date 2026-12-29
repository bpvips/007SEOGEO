<?php
/** Offline scope and permission regression tests. The query double only supplies a result page. */
use LocalSearchSEO as SEO;

if ( 'cli' !== PHP_SAPI ) { exit( 2 ); }
define( 'ABSPATH', __DIR__ );

foreach ( array( 'core/entities', 'metadata', 'maintenance', 'audit', 'bulk' ) as $include ) {
	require_once dirname( __DIR__ ) . '/local-search-seo/includes/' . $include . '.php';
}

$count = 0;
function verify_scope( $ok, $label ) {
	if ( ! $ok ) { throw new RuntimeException( $label ); }
	++$GLOBALS['count'];
}
function get_option( $key, $default = false ) { return 'llq_site_profile' === $key ? $GLOBALS['profile'] : $default; }
function get_post_types() { return array_combine( $GLOBALS['types'], $GLOBALS['types'] ); }
function get_post( $id ) { return $GLOBALS['posts'][ $id ] ?? null; }
function get_post_type( $id ) { return get_post( $id )->post_type; }
function is_post_type_viewable( $type ) { return 'internal' !== $type; }
function is_post_publicly_viewable( $post ) { return is_post_type_viewable( $post->post_type ); }
function current_user_can( $cap, $id ) { return ! in_array( $id, $GLOBALS['denied'], true ); }
function add_filter( $hook, $callback ) { $GLOBALS['filters'][ $hook ] = $callback; }
function remove_filter( $hook, $callback ) { unset( $GLOBALS['filters'][ $hook ] ); }
function absint( $id ) { return abs( (int) $id ); }
class WP_Error {
	public $code;
	public function __construct( $code ) { $this->code = $code; }
}
class WP_Query {
	public $posts, $found_posts = 41, $max_num_pages = 3;
	public function __construct( $args ) {
		verify_scope( 'LocalSearchSEO\tdk_missing_where' === $GLOBALS['filters']['posts_where'], 'blank-field filter' );
		$GLOBALS['queries'][] = $args;
		$this->posts = $GLOBALS['page_rows'];
	}
}

$types = array( 'post', 'page', 'attachment', 'elementor_library', 'template_custom', 'internal', 'catalog_items' );
$profile = array( 'mappings' => array( 'template_custom' => array( 'kind' => 'layout' ) ) );
$denied = array( 2 );
$queries = $filters = $posts = array();
foreach ( $types as $i => $type ) {
	$posts[ $i + 1 ] = (object) array( 'ID' => $i + 1, 'post_type' => $type, 'post_password' => '', 'post_status' => 'publish' );
}
$posts[8] = clone $posts[1];
$posts[8]->ID = 8;
$posts[8]->post_password = 'protected';
$posts[9] = clone $posts[1];
$posts[9]->ID = 9;
$posts[9]->post_status = 'draft';
$page_rows = array( $posts[1], $posts[2], $posts[7] );
$input = array( 's' => 'Test', 'paged' => 2, 'llq_missing' => 'td', 'orderby' => 'ID' );
$result = SEO\bulk_search_page( $input );
verify_scope( array( 'post', 'page', 'catalog_items' ) === SEO\audit_content_types(), 'default and mapped layouts excluded, custom content included' );
verify_scope( SEO\audit_content_types() === $queries[0]['post_type'], 'use scan types before pagination' );
verify_scope( 'publish' === $queries[0]['post_status'] && false === $queries[0]['has_password'], 'public, unprotected only' );
verify_scope( 20 === $queries[0]['posts_per_page'] && ! array_diff_assoc( $input, $queries[0] ), 'query retains all filters' );
verify_scope( 1 === count( $queries ) && ! $filters, 'single query, cleanup' );
verify_scope( 41 === $result['matched'] && 3 === $result['pages'], 'keep query count and navigation' );
verify_scope( array( 1, 7 ) === array_column( $result['items'], 'ID' ) && 1 === $result['hidden'], 'current-page editable count' );
verify_scope( SEO\bulk_eligible( 5 ) && ! SEO\bulk_content_eligible( 5 ), 'old undo gate is independent of new batch scope' );
foreach ( array( 0, 2, 3, 4, 5, 6, 8, 9 ) as $id ) {
	verify_scope( ! SEO\bulk_content_eligible( $id ), "not selectable $id" );
	verify_scope( 'selection' === SEO\bulk_preview( array( $id ), array() )->code, "cannot bypass preview gate $id" );
}
$page_rows = array( $posts[2] );
$result = SEO\bulk_search_page( array( 'post__in' => array( 2 ) ) );
verify_scope( 1 === $result['hidden'] && ! $result['items'] && 3 === $result['pages'], 'empty page with more results' );
verify_scope( array( 2 ) === $queries[1]['post__in'], 'selected ids retained' );
$profile['mappings']['elementor_library'] = array( 'kind' => 'article' );
verify_scope( SEO\bulk_content_eligible( 4 ) && in_array( 'elementor_library', SEO\audit_content_types(), true ), 'explicit content mapping respected' );
$types = array( 'internal', 'attachment', 'template_custom' );
$result = SEO\bulk_search_page( array() );
verify_scope( 0 === $result['matched'] && ! $result['items'] && 2 === count( $queries ), 'no fallback to posts if all types excluded' );
echo "Content scope: $count passed\n";
