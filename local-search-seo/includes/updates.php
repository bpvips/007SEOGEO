<?php
namespace LocalSearchSEO\Updates;

use function LocalSearchSEO\query_value;
use function LocalSearchSEO\query_has_marker;
use const LocalSearchSEO\PLUGIN_NAME;
use const LocalSearchSEO\PLUGIN_VERSION;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/request.php';

const REPO  = 'https://github.com/bpvips/007SEOGEO';
const API   = 'https://api.github.com/repos/bpvips/007SEOGEO/releases/latest';
const FILE  = 'local-search-seo/local-search-seo.php';
const SLUG  = 'local-search-seo';
const CACHE = 'llq_github_release_v1';

function register( string $file ): void {
	// A renamed copy must never replace a different installation.
	if ( FILE !== $file ) {
		return;
	}
	add_filter( 'update_plugins_github.com', __NAMESPACE__ . '\offer', 10, 3 );
	// Reuse the native twice-daily event, even if WordPress.org was unreachable.
	add_action( 'wp_update_plugins', __NAMESPACE__ . '\background_check', 20 );
	add_action( 'load-update-core.php', __NAMESPACE__ . '\core_check', 20 );
	add_filter( 'plugins_api', __NAMESPACE__ . '\details', 10, 3 );
	add_filter( 'upgrader_pre_download', __NAMESPACE__ . '\download', 10, 4 );
	add_filter( 'upgrader_source_selection', __NAMESPACE__ . '\validate_source', 10, 4 );
	add_filter( 'plugin_action_links_' . FILE, __NAMESPACE__ . '\check_link' );
	add_filter( 'network_admin_plugin_action_links_' . FILE, __NAMESPACE__ . '\check_link' );
	add_action( 'admin_post_llq_check_update', __NAMESPACE__ . '\manual_check' );
	add_action( 'admin_notices', __NAMESPACE__ . '\notice' );
	add_action( 'network_admin_notices', __NAMESPACE__ . '\notice' );
}

function package_url( string $version ): string {
	return REPO . "/releases/download/v$version/007SEOGEO-$version.zip";
}

// Accept only the installable asset published for this exact stable release.
function parse_release( $data ): array {
	if ( ! is_array( $data ) || false !== ( $data['draft'] ?? null ) || false !== ( $data['prerelease'] ?? null )
		|| ! is_string( $data['tag_name'] ?? null ) || ! preg_match( '/^v([0-9]+(?:\.[0-9]+){2,3})$/D', $data['tag_name'], $match )
		|| ! is_array( $data['assets'] ?? null ) ) {
		return array();
	}
	$version = $match[1];
	foreach ( $data['assets'] as $asset ) {
		if ( 'uploaded' !== ( $asset['state'] ?? '' ) || "007SEOGEO-$version.zip" !== ( $asset['name'] ?? '' )
			|| package_url( $version ) !== ( $asset['browser_download_url'] ?? '' )
			|| ! is_string( $asset['digest'] ?? null ) || ! preg_match( '/^sha256:([a-f0-9]{64})$/D', $asset['digest'], $hash )
			|| ! is_int( $asset['size'] ?? null ) || $asset['size'] < 1 || $asset['size'] > 32 * MB_IN_BYTES ) {
			continue;
		}
		$body = is_string( $data['body'] ?? null ) ? $data['body'] : '';
		return array(
			'version'      => $version,
			'size'         => $asset['size'],
			'sha256'       => $hash[1],
			'notes'        => wp_strip_all_tags( $body ),
			'requires'     => preg_match( '/^Requires WordPress: ([0-9]+(?:\.[0-9]+){1,2})\r?$/m', $body, $wp ) ? $wp[1] : '6.8',
			'requires_php' => preg_match( '/^Requires PHP: ([0-9]+(?:\.[0-9]+){1,2})\r?$/m', $body, $php ) ? $php[1] : '7.4',
		);
	}
	return array();
}

function latest( bool $refresh = false ): array {
	$cached = get_site_transient( CACHE );
	if ( ! $refresh && is_array( $cached ) ) {
		return $cached;
	}
	$response = wp_safe_remote_get( API, array(
		'headers'             => array( 'Accept' => 'application/vnd.github+json' ),
		'user-agent'          => '007SEOGEO-WordPress-Updater',
		'timeout'             => 8,
		'redirection'         => 0,
		'limit_response_size' => 256 * KB_IN_BYTES,
	) );
	$release = array();
	if ( 200 === wp_remote_retrieve_response_code( $response ) ) {
		$release = parse_release( json_decode( wp_remote_retrieve_body( $response ), true ) );
	}
	// A failed request never means that the installed version is current.
	set_site_transient( CACHE, $release, $release ? 6 * HOUR_IN_SECONDS : 10 * MINUTE_IN_SECONDS );
	return $release;
}

function payload( array $release ): array {
	$version = $release['version'];
	return array(
		'id'           => REPO,
		'plugin'       => FILE,
		'slug'         => SLUG,
		'version'      => $version,
		'new_version'  => $version,
		'url'          => REPO . '/releases/tag/v' . $version,
		'package'      => package_url( $version ),
		'requires'     => $release['requires'],
		'requires_php' => $release['requires_php'],
		'llq_sha256'   => $release['sha256'],
	);
}

function background_context(): bool {
	return wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI );
}

function core_refresh_requested(): bool {
	global $pagenow;
	return 'update-core.php' === $pagenow && '1' === query_value( 'force-check' ) && current_user_can( 'update_plugins' );
}

// Core can check during both admin_init and load-update-core.php in one request.
function forced_release(): array {
	static $release;
	if ( null === $release ) {
		$release = latest( true );
	}
	return $release;
}

function offer( $previous, $plugin, $file ) {
	if ( FILE !== $file || REPO !== ( $plugin['UpdateURI'] ?? '' ) ) {
		return $previous;
	}
	if ( core_refresh_requested() ) {
		$release = forced_release();
	} else {
		// A regular admin page must never wait for GitHub, including on a cold cache.
		$release = background_context() ? latest() : get_site_transient( CACHE );
	}
	if ( is_array( $release ) && $release ) {
		return payload( $release );
	}
	// Keep the existing update notice until the next check. download() still
	// independently checks the current release, package URL and digest.
	$known = get_site_transient( 'update_plugins' )->response[ FILE ] ?? null;
	if ( REPO === ( $known->id ?? '' ) && FILE === ( $known->plugin ?? '' )
		&& is_string( $known->version ?? null ) && preg_match( '/^[0-9]+(?:\.[0-9]+){2,3}$/D', $known->version )
		&& $known->version === ( $known->new_version ?? '' ) && version_compare( $known->version, PLUGIN_VERSION, '>' )
		&& package_url( $known->version ) === ( $known->package ?? '' )
		&& is_string( $known->llq_sha256 ?? null ) && preg_match( '/^[a-f0-9]{64}$/D', $known->llq_sha256 ) ) {
		return (array) $known;
	}
	return false;
}

function details( $result, $action, $args ) {
	if ( 'plugin_information' !== $action || SLUG !== ( $args->slug ?? '' ) ) {
		return $result;
	}
	$release = latest();
	if ( ! $release ) {
		return new \WP_Error( 'llq_release', '暂时无法读取 GitHub 正式版，请稍后重新检查。' );
	}
	return (object) array(
		'name'          => PLUGIN_NAME,
		'slug'          => SLUG,
		'version'       => $release['version'],
		'homepage'      => REPO,
		'author'        => '<a href="https://bpvips.com/">凌凌漆</a>',
		'requires'      => $release['requires'],
		'requires_php'  => $release['requires_php'],
		'download_link' => package_url( $release['version'] ),
		'sections'      => array(
			'description' => '凌凌漆 SEO + GEO · 更新前请备份网站文件和数据库。',
			'changelog'   => nl2br( esc_html( $release['notes'] ) ),
		),
	);
}

function check_link( $links ) {
	if ( current_user_can( 'update_plugins' ) && ( ! is_multisite() || is_network_admin() ) ) {
		$url     = admin_url( 'admin-post.php?action=llq_check_update' );
		$links[] = '<a href="' . esc_url( wp_nonce_url( $url, 'llq_check_update' ) ) . '">检查更新</a>';
	}
	return $links;
}

function background_check(): void {
	if ( background_context() ) {
		store_release( latest() );
	}
}

function core_check(): void {
	if ( core_refresh_requested() ) {
		store_release( forced_release() );
	}
}

// Change only this plugin's entry, leaving the core timestamp and other plugins intact.
function store_release( array $release ): string {
	$status  = 'error';
	if ( $release ) {
		$updates = get_site_transient( 'update_plugins' );
		if ( ! is_object( $updates ) ) {
			$updates = new \stdClass();
		}
		unset( $updates->response[ FILE ], $updates->no_update[ FILE ] );
		$newer = version_compare( $release['version'], PLUGIN_VERSION, '>' );
		$key   = $newer ? 'response' : 'no_update';
		$updates->{$key}[ FILE ] = (object) payload( $release );
		$updates->checked[ FILE ] = PLUGIN_VERSION;
		set_site_transient( 'update_plugins', $updates );
		$status = $newer ? 'available' : 'current';
	}
	return $status;
}

function manual_check(): void {
	if ( ! current_user_can( 'update_plugins' ) ) {
		wp_die( '没有更新插件的权限。', '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'llq_check_update' );
	$status = store_release( latest( true ) );
	wp_safe_redirect( add_query_arg( 'llq_update', $status, network_admin_url( 'plugins.php' ) ) );
	exit;
}

function notice(): void {
	global $pagenow;
	if ( 'plugins.php' !== $pagenow || ! query_has_marker( 'llq_update' ) || ! current_user_can( 'update_plugins' ) ) {
		return;
	}
	$release = get_site_transient( CACHE );
	if ( ! $release ) {
		$message = '未能核实 GitHub 正式版。请检查服务器网络或请求限额，稍后重试，也可手动上传安装包。';
		$type    = 'warning';
	} elseif ( version_compare( $release['version'], PLUGIN_VERSION, '>' ) ) {
		$message = '发现新版本 ' . $release['version'] . '，请备份后在插件列表中更新。';
		$type    = 'info';
	} else {
		$message = '当前版本 ' . PLUGIN_VERSION . '，未发现更新的正式版。';
		$type    = 'success';
	}
	printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $type ), esc_html( PLUGIN_NAME . ' · ' . $message ) );
}

function our_upgrade( $extra ): bool {
	// Plugin_Upgrader::bulk_upgrade() also serves the AJAX "Update now" button.
	// Its per-plugin context omits type and action. Upload installs have no plugin key.
	return FILE === ( $extra['plugin'] ?? '' ) && 'plugin' === ( $extra['type'] ?? 'plugin' ) && 'update' === ( $extra['action'] ?? 'update' );
}

function download( $reply, $package, $upgrader, $extra ) {
	if ( ! our_upgrade( $extra ) || is_wp_error( $reply ) ) {
		return $reply;
	}
	$release = latest();
	$offer   = get_site_transient( 'update_plugins' )->response[ FILE ] ?? null;
	if ( ! $release || false !== $reply || $package !== package_url( $release['version'] )
		|| ( $offer->llq_sha256 ?? '' ) !== $release['sha256'] || ( $offer->new_version ?? '' ) !== $release['version']
		|| ! version_compare( $release['version'], PLUGIN_VERSION, '>' ) ) {
		return new \WP_Error( 'llq_changed', '更新来源或版本已变化，请重新检查更新。' );
	}
	if ( ! is_wp_version_compatible( $release['requires'] ) || ! is_php_version_compatible( $release['requires_php'] ) ) {
		return new \WP_Error( 'llq_incompatible', '当前 WordPress 或 PHP 不满足新版要求。' );
	}
	$tmp = wp_tempnam( basename( $package ) );
	if ( ! $tmp ) {
		return new \WP_Error( 'llq_tmp', '无法创建更新临时文件。' );
	}
	$response = wp_safe_remote_get( $package, array(
		'user-agent'          => '007SEOGEO-WordPress-Updater',
		'timeout'             => 120,
		'stream'              => true,
		'filename'            => $tmp,
		'limit_response_size' => $release['size'] + 1,
	) );
	clearstatcache( true, $tmp );
	if ( 200 !== wp_remote_retrieve_response_code( $response ) || ! is_file( $tmp ) || filesize( $tmp ) !== $release['size']
		|| ! hash_equals( $release['sha256'], (string) hash_file( 'sha256', $tmp ) ) ) {
		wp_delete_file( $tmp );
		return new \WP_Error( 'llq_integrity', '下载失败或安装包 SHA-256 校验未通过，已停止更新。' );
	}
	return $tmp;
}

// Check the extracted package before WordPress replaces any installed files.
function validate_source( $source, $remote, $upgrader, $extra ) {
	global $wp_filesystem;
	if ( ! our_upgrade( $extra ) || is_wp_error( $source ) ) {
		return $source;
	}
	$entry   = trailingslashit( $source ) . SLUG . '.php';
	$header  = $wp_filesystem->is_file( $entry ) ? substr( (string) $wp_filesystem->get_contents( $entry ), 0, 8192 ) : '';
	$version = get_site_transient( 'update_plugins' )->response[ FILE ]->new_version ?? '';
	if ( SLUG !== basename( $source ) || ! preg_match( '/^\s*\*\s*Plugin Name:\s*\S/m', $header )
		|| ! preg_match( '/^\s*\*\s*Version:\s*([0-9.]+)\s*$/m', $header, $match )
		|| $match[1] !== $version || ! preg_match( '/^\s*\*\s*Update URI:\s*' . preg_quote( REPO, '/' ) . '\s*$/m', $header ) ) {
		return new \WP_Error( 'llq_structure', '安装包目录、版本或更新地址不匹配，已停止更新。' );
	}
	if ( ! preg_match( '/^\s*\*\s*Requires at least:\s*([0-9.]+)\s*$/m', $header, $wp )
		|| ! preg_match( '/^\s*\*\s*Requires PHP:\s*([0-9.]+)\s*$/m', $header, $php )
		|| ! is_wp_version_compatible( $wp[1] ) || ! is_php_version_compatible( $php[1] ) ) {
		return new \WP_Error( 'llq_requirements', '安装包的 WordPress 或 PHP 兼容要求未通过检查。' );
	}
	return $source;
}
