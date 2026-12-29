<?php
/** Reuse the real paginated graph from paging-probes for the admin sampler. */
if ( PHP_SAPI !== 'cli' ) { exit( 2 ); }
use LocalSearchSEO as L;
ob_start();
require __DIR__ . '/paging-probes.php';
ob_end_clean();
require_once $inc . 'site-links-screen.php';
require_once $inc . 'render-evidence.php';
function get_posts() { return array(); }
function get_nav_menu_locations() { return array(); }
function get_post_types() { return array(); }
function get_object_taxonomies() { return array(); }
function is_taxonomy_viewable() { return false; }
function is_taxonomy_hierarchical() { return false; }
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $value ) { return esc_html( $value ); }
function esc_url( $value ) { return esc_html( $value ); }
function wp_date( $fmt, $time ) { return gmdate( $fmt, $time ); }
function checked( $value, $match = true, $echo = true ) {
	$attr = $value === $match ? ' checked' : '';
	if ( $echo ) { echo $attr; }
	return $attr;
}
function admin_url( $path ) { return home_url( '/wp-admin/' . $path ); }
function add_query_arg( $args, $url ) {
	foreach ( $args as $name => $value ) { $url .= '&' . $name . '=' . $value; }
	return $url;
}
function audit_screen_url( $args = array() ) { return add_query_arg( $args, admin_url( 'admin.php?page=site-report' ) ); }
function wp_nonce_field() { echo '<input type="hidden" name="nonce" value="offline">'; }
function view_samples() {
	ob_start();
	L\render_link_sampler( L\public_link_history( true ), true, L\site_links_url( 'pages', 2 ) );
	return ob_get_clean();
}
$checks = 0;
$samples = array();
$before = view_samples();
$observation = fixture_entry( $second, $to_product, 'unknown' );
$r = fixture_graph( $direct );
$after = view_samples();
expect_paging( false !== strpos( $before, 'data-recheck=' ), 'direct recheck endpoint' );
expect_paging( false !== strpos( $before, 'pg=2' ), 'filter and page retained' );
expect_paging( 1 === $r['paging']['uncertain'] && 1 === $r['paging']['added'], 'honest counts' );
expect_paging( false !== strpos( $after, '回源证据' ), 'unknown cache reason' );
expect_paging( false !== strpos( $after, 'target=' . rawurlencode( home_url( $second ) ) ), 'preserve exact page in retry link' );
expect_paging( false !== strpos( $after, gmdate( 'm-d H:i:s', $observation['time'] ) ), 'time of observation' );
fixture_entry( $second, $to_product, 'cached' );
expect_paging( false !== strpos( view_samples(), '缓存命中' ), 'cache signal' );
expect_paging( 0 === fixture_graph( $direct )['paging']['added'], 'cached pages still excluded' );
if ( '--ui' === ( $argv[1] ?? '' ) ) {
	echo json_encode( compact( 'before', 'after' ) );
} else {
	echo "Entry results: $checks passed\n";
}
