<?php
/** Site-scoped, permission-aware migration handoff. No installation, network or real options. */
namespace LocalSearchSEO;

if ( 'cli' !== PHP_SAPI ) { exit; }
define( 'ABSPATH', __DIR__ );
define( 'WP_PLUGIN_DIR', __DIR__ . '/fixtures' );
define( 'HOUR_IN_SECONDS', 3600 );

foreach ( array( 'output', 'seo-switch', 'seo-migration', 'output-status', 'map-controls', 'sitemap' ) as $file ) {
	require_once dirname( __DIR__ ) . '/local-search-seo/includes/' . $file . '.php';
}

$blog = $user = 1;
$checks = $invalidations = 0;
$active = $network = $missing = $temporary = $query = $meta = $settings = array();
$caps = array( 'manage_options', 'activate_plugins' );
$network_view = false;
$screen = 'plugins';
$event = '';
function switch_expect( $valid, $why ) {
	if ( ! $valid ) { throw new \RuntimeException( $why ); }
	++$GLOBALS['checks'];
}
function contains_switch( $html, $part ) { return false !== strpos( $html, $part ); }
function is_file( $name ) { return ! in_array( $name, $GLOBALS['missing'], true ); }
function get_current_blog_id() { return $GLOBALS['blog']; }
function get_current_user_id() { return $GLOBALS['user']; }
function current_user_can( $cap ) { return in_array( $cap, $GLOBALS['caps'], true ); }
function current_action() { return $GLOBALS['event']; }
function is_multisite() { return true; }
function is_network_admin() { return $GLOBALS['network_view']; }
function get_current_screen() { return (object) array( 'base' => $GLOBALS['screen'] ); }
function get_option( $name, $default = null ) {
	if ( 'active_plugins' === $name ) { return $GLOBALS['active']; }
	if ( 'llq_output_settings' === $name ) { return $GLOBALS['settings']; }
	if ( 'llq_map_exclusions' === $name ) { return array( 'posts' => array( 7 ) ); }
	return $default;
}
function get_post_meta( $id, $name ) { return $GLOBALS['meta'][ $name ] ?? ''; }
function get_site_option( $name ) { return $GLOBALS['network']; }
function get_transient( $key ) { return $GLOBALS['temporary'][get_current_blog_id()][$key] ?? false; }
function set_transient( $key, $val, $ttl ) {
	switch_expect( 3600 === $ttl, 'short lived handoff' );
	$GLOBALS['temporary'][get_current_blog_id()][$key] = $val;
}
function delete_transient( $key ) { unset( $GLOBALS['temporary'][get_current_blog_id()][$key] ); }
function audit_settings_changed() { ++$GLOBALS['invalidations']; }
function esc_html( $text ) { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $url ) { return esc_html( $url ); }
function maintenance_url( $name, $query = array() ) { return '/admin/'.$name.'?'.http_build_query( $query ); }
function inspection_url( $args = array() ) { return '/admin/inspect?'.http_build_query( $args ); }
function query_value( $name ) { return $GLOBALS['query'][$name] ?? ''; }
function admin_url( $path ) { return '/admin/'.$path; }
function network_admin_url( $path ) { return '/network/'.$path; }
function apply_filters( $tag, $default ) { return $default; }
function switch_notice_html( $where = 'list' ) {
	ob_start();
	if ( 'list' === $where ) { seo_plugins_notice(); } else { render_seo_switch( $where ); }
	$html = ob_get_clean();
	switch_expect( ! preg_match( '/action=(?:deactivate|activate|delete)|_wpnonce|<form/i', $html ), 'no destructive links or actions' );
	return $html;
}

switch_expect( ! seo_conflict_sources() && '' === switch_notice_html(), 'installed but inactive' );
switch_expect( owns_output( 'title', 7 ) && '核心地图已排除此内容' === map_exclusion_label( 'https://example.invalid/page/', array( 'content_id' => 7 ) ), 'existing control without a suite' );
$blog++;
$active = array( 'other-seo-helper/seo.php', 'wordpress-seo/wp-seo.php' );
$missing = array( WP_PLUGIN_DIR.'/wordpress-seo/wp-seo.php' );
switch_expect( ! seo_conflict_sources(), 'missing entry file and similarly named tool cannot trigger a warning' );
$missing = array();

foreach ( seo_suite_files() as $file => $code ) {
	++$blog;
	$active = array( $file );
	$one = switch_notice_html();
	switch_expect( contains_switch( $one, seo_suite_names()[$code] ) && contains_switch( $one, '检查旧插件数据' ), 'activation notice '.$code );
	switch_expect( contains_switch( $one, 'vendor=' . ( 'slim' === $code ? 'other' : $code ) ), 'source-aware switch link' );
	switch_expect( ! owns_output( 'title', 7 ) && ! sitemap_active_exclusions() && ! map_exclusion_label( 'url', array( 'content_id' => 7 ) ), 'inactive rules not reported as enforced' );
	switch_expect( contains_switch( output_status_text( 'description', 7, array() ), '实际来源待复检' ), 'activation is not evidence' );
	switch_expect( contains_switch( switch_notice_html( 'overview' ), 'plugins.php?plugin_status=active' ), 'native plugin list' );
	switch_expect( '' === switch_notice_html( 'geo' ), 'no GEO interruption' );
}
switch_expect( ! $temporary && 0 === $invalidations, 'reading never changes settings or audit' );
$screen = 'post';
switch_expect( '' === switch_notice_html(), 'no global admin spam' );
$screen = 'plugins';
$caps = array( 'edit_posts' );
switch_expect( '' === switch_notice_html() && '' === switch_notice_html( 'overview' ), 'non-admin' );
$caps = array( 'manage_options' );
switch_expect( ! contains_switch( switch_notice_html( 'overview' ), 'plugins.php' ), 'no plugin management privilege' );
++$blog;
$network = array( 'wordpress-seo/wp-seo.php' => 123 );
$active = array( 'seo-by-rank-math/rank-math.php' );
$notice = switch_notice_html( 'overview' );
switch_expect( contains_switch( $notice, '网络管理员' ) && contains_switch( $notice, '实际输出方未确认' ), 'multiple independent scopes' );
switch_expect( 'unknown' === output_owner( 'description', 7 ), 'mixed plugin environments are unassigned' );
$caps[] = 'manage_network_plugins';
switch_expect( contains_switch( switch_notice_html( 'overview' ), '/network/plugins.php' ), 'network manager link' );
$network_view = true;
$network_notice = switch_notice_html();
switch_expect( contains_switch( $network_notice, 'Yoast SEO' ) && ! contains_switch( $network_notice, 'Rank Math' ) && ! contains_switch( $network_notice, 'mode=migration' ), 'network scope does not offer a cross-site import' );
$network_view = false;
$network = $active = array();
++$blog;
$settings = array( 'external' => array( 'canonical' ) );
$meta = array( '_llq_foreign_output' => array( 'description' ) );
$event = 'deactivated_plugin';
seo_suite_changed( 'unknown/other.php' );
seo_suite_changed( 'wordpress-seo/wp-seo.php', true );
switch_expect( ! $temporary && ! $invalidations, 'ignore other tools and network fan-out' );
seo_suite_changed( 'wp-seopress/seopress.php' );
$notice = switch_notice_html();
switch_expect( 1 === $invalidations && contains_switch( $notice, 'SEOPress' ) && contains_switch( $notice, 'vendor=seopress' ), 'handoff after manual deactivation' );
switch_expect( owns_output( 'title', 7 ) && ! owns_output( 'canonical', 7 ) && ! owns_output( 'description', 7 ), 'existing global and per-page choices survive' );
++$user;
switch_expect( '' === switch_notice_html(), 'handoff belongs only to the administrator who made the change' );
--$user;
$event = 'activated_plugin';
seo_suite_changed( 'wp-seopress/seopress.php' );
switch_expect( '' === switch_notice_html() && 2 === $invalidations, 'activation removes the temporary handoff' );
echo "SEO switch notices: $checks passed\n";
