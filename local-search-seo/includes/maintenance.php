<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function maintenance_ready(): bool {
	return '1' === get_option( 'llq_maintenance_schema' );
}

function maintenance_error() {
	return new \WP_Error( 'storage', '本站维护记录未能保存或读取，请核对数据库权限后重试。' );
}

function maintenance_install() {
	global $wpdb;
	if ( maintenance_ready() && '2' === get_option( 'llq_route_state_schema' ) ) { return true; }
	$p = $wpdb->prefix . 'llq_seo_';
	$charset = $wpdb->get_charset_collate();
	if ( false === $wpdb->query( $wpdb->prepare( "CREATE TABLE IF NOT EXISTS %i (id char(36) NOT NULL PRIMARY KEY, actor bigint unsigned NOT NULL, created bigint NOT NULL, undone bigint NOT NULL DEFAULT 0, payload longtext NOT NULL, KEY time_order (created)) ENGINE=InnoDB {$charset}", $p . 'batches' ) ) ) { return maintenance_error(); }
	if ( false === $wpdb->query( $wpdb->prepare( "CREATE TABLE IF NOT EXISTS %i (path_key char(64) NOT NULL PRIMARY KEY, path text NOT NULL, target bigint unsigned NOT NULL, created bigint NOT NULL, enabled tinyint unsigned NOT NULL DEFAULT 1, http_code smallint unsigned NOT NULL DEFAULT 301, extra_enabled tinyint unsigned NOT NULL DEFAULT 0, rule_rev char(36) NOT NULL DEFAULT '', KEY time_order (created)) ENGINE=InnoDB {$charset}", $p . 'routes' ) ) ) { return maintenance_error(); }
	if ( false === $wpdb->query( $wpdb->prepare( "CREATE TABLE IF NOT EXISTS %i (path_key char(64) NOT NULL PRIMARY KEY, path text NOT NULL, hits bigint unsigned NOT NULL, last_seen bigint NOT NULL, KEY last_seen (last_seen)) ENGINE=InnoDB {$charset}", $p . 'not_found' ) ) ) { return maintenance_error(); }
	$routes = $p . 'routes';
	if ( ! $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM %i LIKE 'enabled'", $routes ) ) &&
		false === $wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN enabled tinyint unsigned NOT NULL DEFAULT 1', $routes ) ) &&
		! $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM %i LIKE 'enabled'", $routes ) ) ) { return maintenance_error(); }
	update_option( 'llq_maintenance_schema', '1', false );
	if ( ! $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM %i WHERE Field = %s", $routes, 'http_code' ) ) &&
		false === $wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN http_code smallint unsigned NOT NULL DEFAULT 301", $routes ) ) &&
		! $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM %i WHERE Field = %s", $routes, 'http_code' ) ) ) { return maintenance_error(); }
	if ( ! $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM %i WHERE Field = %s", $routes, 'extra_enabled' ) ) &&
		false === $wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN extra_enabled tinyint unsigned NOT NULL DEFAULT 0", $routes ) ) &&
		! $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM %i WHERE Field = %s", $routes, 'extra_enabled' ) ) ) { return maintenance_error(); }
	if ( ! $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM %i WHERE Field = %s", $routes, 'rule_rev' ) ) &&
		false === $wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN rule_rev char(36) NOT NULL DEFAULT ''", $routes ) ) &&
		! $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM %i WHERE Field = %s", $routes, 'rule_rev' ) ) ) { return maintenance_error(); }
	update_option( 'llq_route_state_schema', '2', false );
	return true;
}

/** 使用实例化的站点路径，不接受域名、查询、片段、通配符、目录回溯或后台入口。 */
function maintenance_path( string $raw ): string {
	if ( '' === $raw || '/' !== $raw[0] || false !== strpos( $raw, '//' ) || strlen( $raw ) > 2048 || strpbrk( $raw, '?#*' ) !== false ) { return ''; }
	$parts = explode( '/', $raw );
	foreach ( $parts as &$part ) {
		$part = rawurldecode( $part );
		if ( '.' === $part || '..' === $part || preg_match( '~[\x00-\x1f\x7f/\\\\?#*]~', $part ) ) { return ''; }
		$part = rawurlencode( $part );
	}
	unset( $part );
	$path = implode( '/', $parts );
	$site_path = wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ?: '/';
	$base = trailingslashit( implode( '/', array_map( 'rawurlencode', array_map( 'rawurldecode', explode( '/', $site_path ) ) ) ) );
	if ( 0 !== strpos( $path, $base ) || '/' === $path || $base === $path || strlen( $path ) > 2048 ) { return ''; }
	$relative = substr( $path, strlen( $base ) );
	return preg_match( '~^(?:wp-admin|wp-includes|wp-content|wp-json|wp-login\.php|xmlrpc\.php|wp-cron\.php|\.well-known)(?:/|$)~i', $relative ) ? '' : $path;
}

/** 规则保存公开内容编号，内容改名后仍能使用当前永久链接。0 代表首页。 */
function route_destination( int $id ): string {
	if ( 0 === $id ) {
		$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		if ( $front && ! route_public_post( $front ) ) { return ''; }
		return home_url( '/' );
	}
	return route_public_post( $id ) ? canonical_input( (string) get_permalink( $id ) ) : '';
}

function route_public_post( int $id ): bool {
	$post = get_post( $id );
	return $post && 'publish' === $post->post_status && '' === $post->post_password && is_post_publicly_viewable( $post ) && in_array( $post->post_type, managed_post_types(), true );
}

function route_lookup( string $path ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}llq_seo_routes WHERE path_key = %s", hash( 'sha256', $path ) ), ARRAY_A );
}

function route_create( string $raw, string $target, ?array $previous = null, int $code = 301, bool $preview = false, bool $active = true ) {
	global $wpdb;
	$path = maintenance_path( trim( $raw ) );
	if ( '' === $path ) { return new \WP_Error( 'path', '请填写本站旧路径，例如 /old-product/。不支持域名、参数、通配符或后台路径。' ); }
	$target = trim( $target );
	if ( ! in_array( $code, array( 301, 302, 307, 410 ), true ) ) { return new \WP_Error( 'status', '请选择有效的 HTTP 状态码。' ); }
	if ( 410 === $code ) { $id = 0; }
	elseif ( '首页' === $target || same_url( $target, home_url( '/' ) ) ) { $id = 0; }
	elseif ( preg_match( '/^[1-9][0-9]*$/D', $target ) ) { $id = (int) $target; }
	else {
		$url = canonical_input( $target );
		$id = $url ? url_to_postid( $url ) : 0;
		if ( ! $id ) { return new \WP_Error( 'target', '找不到目标。请填写本站已公开内容的网址、编号或“首页”。' ); }
	}
	$url = 410 === $code ? home_url( '/' ) : route_destination( $id );
	if ( '' === $url ) { return new \WP_Error( 'target', '目标未公开、受密码保护或已被删除。' ); }
	$dest_path = maintenance_path( wp_parse_url( $url, PHP_URL_PATH ) ?: '/' );
	if ( $dest_path && ( untrailingslashit( $path ) === untrailingslashit( $dest_path ) || route_lookup( $dest_path ) ) ) {
		return new \WP_Error( 'loop', '目标与来源相同或已有跳转规则，请直接指定最终页面。' );
	}
	$origin = \WP_Http::make_absolute_url( $path, home_url( '/' ) );
	if ( url_to_postid( $origin ) ) { return new \WP_Error( 'live', '来源已有内容，请选择实际失效的旧路径。' ); }
	// WordPress 原生旧别名优先；只比较同一永久链接目录的历史文章别名。
	$old = basename( untrailingslashit( $path ) );
	$formerly = get_posts( array( 'post_type' => managed_post_types(), 'post_status' => 'publish', 'meta_key' => '_wp_old_slug', 'meta_value' => sanitize_title( rawurldecode( $old ) ), 'numberposts' => -1 ) );
	foreach ( $formerly as $post ) {
		$now = untrailingslashit( wp_parse_url( get_permalink( $post ), PHP_URL_PATH ) ?: '/' );
		if ( ! is_post_type_hierarchical( $post->post_type ) && dirname( $now ) === dirname( untrailingslashit( $path ) ) && basename( $now ) === $post->post_name ) {
			return new \WP_Error( 'native', 'WordPress 已记录这个旧别名，请先核对原生跳转。' );
		}
	}
	$key = hash( 'sha256', $path );
	if ( null !== $previous ) {
		$current = route_lookup( $path );
		if ( ! $current || $key !== $previous['key'] || (int) $current['target'] !== $previous['target'] || (int) $current['created'] !== $previous['created'] ) {
			return new \WP_Error( 'changed', '该规则已变更，请刷新列表后重新核对。' );
		}
		if ( ( $current['rule_rev'] ?? '' ) !== ( $previous['rev'] ?? '' ) ) { return new \WP_Error( 'changed', '规则已变更，请刷新。' ); }
		$active = route_is_active( $current );
		$ok = $wpdb->update( $wpdb->prefix . 'llq_seo_routes', route_storage( $id, $code, $active ),
			array( 'path_key' => $key, 'target' => $previous['target'], 'created' => $previous['created'], 'rule_rev' => $current['rule_rev'] ) );
		return 1 === $ok ? true : new \WP_Error( 'changed', '规则未更新，请刷新后核对目标。' );
	}
	if ( route_lookup( $path ) ) { return new \WP_Error( 'exists', '此旧路径已有规则。' ); }
	$row = array( 'path_key' => $key, 'path' => $path, 'created' => time() ) + route_storage( $id, $code, $active );
	if ( $preview ) { return $row; }
	return false === $wpdb->insert( $wpdb->prefix . 'llq_seo_routes', $row ) ? maintenance_error() : true;
}

function route_is_active( array $row ): bool {
	return 301 === (int) ( $row['http_code'] ?? 301 ) ? (bool) ( $row['enabled'] ?? 1 ) : ! empty( $row['extra_enabled'] );
}

// Earlier plugin releases only understand enabled=1 as a permanent redirect.
function route_storage( int $target, int $code, bool $active ): array {
	return array( 'target' => $target, 'http_code' => $code, 'enabled' => (int) ( 301 === $code && $active ),
		'extra_enabled' => (int) ( 301 !== $code && $active ), 'rule_rev' => wp_generate_uuid4() );
}

function maintenance_request_path(): string {
	if ( ! is_404() || ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'HEAD' ), true ) || is_admin() || wp_doing_ajax() || is_preview() || is_feed() || isset( $_GET['rest_route'] ) ) { return ''; }
	return maintenance_path( explode( '?', wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), 2 )[0] );
}

function request_route_response(): array {
	if ( ! maintenance_ready() ) { return array(); }
	$path = maintenance_request_path();
	if ( ! $path ) { return array(); }
	$row = route_lookup( $path );
	if ( ! $row || ! route_is_active( $row ) ) { return array(); }
	$code = (int) ( $row['http_code'] ?? 301 );
	if ( 410 === $code ) { return array( 'code' => 410, 'url' => '' ); }
	$url = checked_route_target( $row );
	return is_wp_error( $url ) || ! in_array( $code, array( 301, 302, 307 ), true ) ? array() : compact( 'code', 'url' );
}

function request_route_url(): string {
	return request_route_response()['url'] ?? '';
}

function checked_route_target( array $row ) {
	$url = route_destination( (int) $row['target'] );
	if ( ! $url ) { return new \WP_Error( 'unavailable', '目标失效，当前不会跳转' ); }
	$dest = maintenance_path( wp_parse_url( $url, PHP_URL_PATH ) ?: '/' );
	if ( $dest && ( untrailingslashit( $dest ) === untrailingslashit( $row['path'] ) || route_lookup( $dest ) ) ) {
		return new \WP_Error( 'chain', '目标网址与已有规则冲突，当前不会跳转' );
	}
	return $url;
}

require_once __DIR__ . '/path-changes.php';

function register_path_maintenance(): void {
	register_path_changes();
	foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
		add_action( $hook, __NAMESPACE__ . '\remember_field_edit', 10, 3 );
	}
	add_filter( 'do_redirect_guess_404_permalink', static function ( $guess ) { return $guess && ! request_route_response(); } );
	add_action( 'template_redirect', static function () {
		$response = request_route_response();
		if ( ! $response ) { return; }
		if ( 410 === $response['code'] ) {
			nocache_headers();
			wp_die( '该资源已永久移除。', '410 Gone', array( 'response' => 410 ) );
		}
		if ( wp_safe_redirect( $response['url'], $response['code'], 'Local Search SEO' ) ) { exit; }
	}, 11 );
	add_action( 'shutdown', __NAMESPACE__ . '\record_not_found' );
	add_action( 'llq_seo_clean_404', __NAMESPACE__ . '\purge_old_404' );
}

/** 即使编辑后来把字段改回同样的文字，撤回旧批次时也应保留编辑的选择。 */
function remember_field_edit( $meta_id, $post_id, $key ): void {
	if ( in_array( $key, array( meta_key( 'title' ), meta_key( 'description' ), meta_key( 'keywords' ), meta_key( 'focus' ), meta_key( 'related' ), meta_key( 'intent' ), meta_key( 'canonical' ), meta_key( 'noindex' ) ), true ) && maintenance_ready() ) {
		update_post_meta( $post_id, $key . '_edit_stamp', wp_generate_uuid4() );
	}
}

/** Exclude only our own short-lived, path-bound anonymous link checks from visitor statistics. */
function link_probe_stamp( string $path, int $slot ): string {
	return wp_hash( 'llq-link:' . get_current_blog_id() . ':' . $slot . ':' . $path );
}

function record_not_found(): void {
	global $wpdb;
	if ( 404 !== http_response_code() || ! get_option( 'llq_log_404' ) || ! maintenance_ready() ) { return; }
	$path = maintenance_request_path();
	if ( ! $path ) { return; }
	$stamp = $_SERVER['HTTP_X_LLQ_LINK_CHECK'] ?? '';
	if ( is_string( $stamp ) && '' !== $stamp ) {
		$slot = intdiv( time(), 60 );
		if ( hash_equals( link_probe_stamp( $path, $slot ), $stamp ) || hash_equals( link_probe_stamp( $path, $slot - 1 ), $stamp ) ) { return; }
	}
	$table = $wpdb->prefix . 'llq_seo_not_found';
	$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (path_key,path,hits,last_seen) VALUES (%s,%s,1,%d) ON DUPLICATE KEY UPDATE hits=hits+1,last_seen=VALUES(last_seen)", hash( 'sha256', $path ), $path, time() ) );
}

function purge_old_404(): bool {
	global $wpdb;
	if ( maintenance_ready() ) {
		return false !== $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}llq_seo_not_found WHERE last_seen < %d", time() - 30 * DAY_IN_SECONDS ) );
	}
	return true;
}

function unschedule_404_cleanup(): void {
	wp_clear_scheduled_hook( 'llq_seo_clean_404' );
}

function restore_404_schedule(): void {
	if ( maintenance_ready() && '1' === get_option( 'llq_log_404' ) && ! wp_next_scheduled( 'llq_seo_clean_404' ) ) {
		wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'llq_seo_clean_404' );
	}
}
