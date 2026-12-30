<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Only full SEO suites. Migration support and observed HTML sources are separate concerns. */
function seo_suite_names(): array {
	return array(
		'yoast'    => 'Yoast SEO',
		'rank'     => 'Rank Math',
		'aioseo'   => 'All in One SEO',
		'seopress' => 'SEOPress',
		'tsf'      => 'The SEO Framework',
		'slim'     => 'Slim SEO',
	);
}

function seo_suite_files(): array {
	return array(
		'wordpress-seo/wp-seo.php'                        => 'yoast',
		'seo-by-rank-math/rank-math.php'                   => 'rank',
		'all-in-one-seo-pack/all_in_one_seo_pack.php'      => 'aioseo',
		'all-in-one-seo-pack-pro/all_in_one_seo_pack.php'  => 'aioseo',
		'wp-seopress/seopress.php'                        => 'seopress',
		'autodescription/autodescription.php'             => 'tsf',
		'slim-seo/slim-seo.php'                           => 'slim',
	);
}

/** Resolve the small fixed set of entry files, never scan the installed plugin directory. */
function seo_suite_activations(): array {
	static $sites = array();
	if ( ! defined( 'WP_PLUGIN_DIR' ) ) { return array(); }
	$site = get_current_blog_id();
	if ( ! isset( $sites[ $site ] ) ) {
		$active = (array) get_option( 'active_plugins', array() );
		$network = is_multisite() ? (array) get_site_option( 'active_sitewide_plugins', array() ) : array();
		$found = array();
		foreach ( seo_suite_files() as $file => $slug ) {
			$global = isset( $network[ $file ] );
			if ( ! $global && ! in_array( $file, $active, true ) ) { continue; }
			if ( ! is_file( WP_PLUGIN_DIR . '/' . $file ) ) { continue; }
			$found[ $slug ] = ( $global || 'network' === ( $found[ $slug ] ?? '' ) ) ? 'network' : 'site';
		}
		$sites[ $site ] = $found;
	}
	return $sites[ $site ];
}

/** Activation means we stand down. It does not prove that any given tag was printed. */
function seo_conflict_sources(): array {
	$active = seo_suite_activations();
	// Runtime markers also catch renamed folders. A switched blog has its own activation list.
	if ( ! function_exists( 'ms_is_switched' ) || ! ms_is_switched() ) {
		if ( defined( 'WPSEO_VERSION' ) || function_exists( 'YoastSEO' ) ) { $active['yoast'] = true; }
		if ( defined( 'RANK_MATH_VERSION' ) ) { $active['rank'] = true; }
		if ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) { $active['aioseo'] = true; }
		if ( defined( 'SEOPRESS_VERSION' ) ) { $active['seopress'] = true; }
		if ( defined( 'THE_SEO_FRAMEWORK_VERSION' ) ) { $active['tsf'] = true; }
		if ( defined( 'SLIM_SEO_VER' ) ) { $active['slim'] = true; }
	}
	return array_intersect_key( seo_suite_names(), $active );
}
