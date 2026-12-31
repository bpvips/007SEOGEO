<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/monitor.php';

function lifecycle_each_site( bool $network, callable $callback ): void {
	if ( ! $network || ! is_multisite() ) {
		$callback();
		return;
	}
	$sites = get_sites( array( 'network_id' => get_current_network_id(), 'fields' => 'ids', 'number' => 0 ) );
	foreach ( $sites as $site ) {
		switch_to_blog( (int) $site );
		try {
			$callback();
		} finally {
			restore_current_blog();
		}
	}
}

function lifecycle_activate( bool $network_wide = false ): void {
	lifecycle_each_site( $network_wide, static function () {
		restore_404_schedule();
		monitor_activate();
	} );
}

function lifecycle_deactivate( bool $network_wide = false ): void {
	lifecycle_each_site( $network_wide, static function () {
		unschedule_404_cleanup();
		monitor_deactivate();
		wp_unschedule_hook( 'local_search_seo_refresh_image_map' );
	} );
}

function geo_draft_key_prefix(): string {
	return is_multisite() ? '_llq_geo_draft_site_' . get_current_blog_id() . '_' : '_llq_geo_draft_';
}

function lifecycle_cleanup_enabled(): bool {
	return 'purge' === get_option( 'llq_uninstall_policy' );
}

function lifecycle_policy_submit(): void {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== request_http_method() ) {
		wp_die( '仅管理员可设置卸载策略。', '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'llq_uninstall_policy' );
	$policy = maintenance_input( $_POST, 'policy' );
	if ( 'purge' === $policy && '1' === maintenance_input( $_POST, 'confirm_cleanup' ) ) {
		update_option( 'llq_uninstall_policy', 'purge', false );
	} elseif ( 'keep' === $policy ) {
		delete_option( 'llq_uninstall_policy' );
	} else {
		wp_die( '请选择保留，或明确确认卸载时清理本站数据。', '', array( 'response' => 400, 'back_link' => true ) );
	}
	if ( lifecycle_cleanup_enabled() !== ( 'purge' === $policy ) ) {
		wp_die( '未能保存卸载策略，请检查数据库后重试。', '', array( 'response' => 500, 'back_link' => true ) );
	}
	wp_safe_redirect( admin_url( 'admin.php?page=local-search-seo-settings#llq-data-policy' ), 303 );
	exit;
}

function render_lifecycle_settings(): void {
	$cleanup = lifecycle_cleanup_enabled();
	echo '<h2 id="llq-data-policy">卸载与数据保留</h2>';
	echo '<p>当前状态：<strong>' . ( $cleanup ? '删除插件时清理本站插件数据' : '删除插件时保留本站插件数据' ) . '</strong>。停用插件只停止清理任务。</p>';
	echo '<p>清理将移除本站 AI 配置、密钥与用量记录、SEO 设置和字段、GEO 档案与可归属草稿、检测记录、批次历史和跳转规则。保留文章、页面和已发布的 GEO 正文。</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="llq_uninstall_policy">';
	wp_nonce_field( 'llq_uninstall_policy' );
	echo '<p><label><input type="checkbox" name="confirm_cleanup" value="1"> 我已备份，确认将来删除插件时清理本站插件数据。</label></p>';
	echo '<p><button type="submit" class="button" name="policy" value="purge">保存清理策略</button> ';
	echo '<button type="submit" class="button" name="policy" value="keep">保存保留策略</button></p></form>';
}

function lifecycle_uninstall_site(): void {
	unschedule_404_cleanup();
	wp_unschedule_hook( 'local_search_seo_refresh_image_map' );
	monitor_uninstall( lifecycle_cleanup_enabled() );
	if ( ! lifecycle_cleanup_enabled() ) { return; }

	global $wpdb;
	$check = static function () use ( $wpdb ) {
		if ( $wpdb->last_error ) {
			wp_die( '本站插件数据未能清理完毕。请检查数据库权限，再重试删除。', '', array( 'response' => 500, 'back_link' => true ) );
		}
	};
	// A just-deactivated plugin can still have its audit hooks loaded in this request.
	delete_metadata( 'user', 0, '_llq_public_pending_' . get_current_blog_id(), '', true );
	delete_metadata( 'user', 0, '_llq_share_history_' . get_current_blog_id(), '', true );
	delete_option( 'llq_ai_connection' );
	delete_option( 'llq_ai_usage' );
	delete_option( 'llq_ai_inflight' );
	delete_option( 'llq_map_exclusions' );
	delete_option( 'llq_outline_first_run' );
	delete_option( 'llq_seo_default_first_run' );
	delete_option( 'llq_audit_probe_lock' );
	delete_option( 'llq_share_batch_lock' );
	delete_option( 'llq_batch_verify_lock' );
	delete_option( 'llq_listing_rules' );
	delete_option( 'llq_archive_listing_rules' );
	delete_option( 'llq_archive_write.lock' );
	delete_option( 'local_search_seo_audit_schema' );
	$check();
	foreach ( array( 'local_search_seo_audit_state', 'local_search_seo_audit_rows', 'local_search_seo_links',
		'llq_seo_batches', 'llq_seo_routes', 'llq_seo_not_found' ) as $table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- 仅按已确认的清理策略卸载白名单中的本站自有表。
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $table ) );
		$check();
	}
	delete_metadata( 'term', 0, '_llq_term_search', '', true );
	$check();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 卸载时完整枚举当前插件字段名，再通过元数据接口删除。
	$post_keys = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
		$wpdb->esc_like( '_local_search_seo_' ) . '%' ) );
	$check();
	foreach ( array_merge( $post_keys, array( '_llq_foreign_output', '_llq_material_modified_gmt', '_llq_geo_publication' ) ) as $key ) {
		delete_metadata( 'post', 0, $key, '', true );
		$check();
	}
	// Shared user metadata only permits cleaning drafts attributable to this site.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 卸载时只枚举本站前缀的草稿键，防止清除其他站点数据。
	$drafts = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
		$wpdb->esc_like( geo_draft_key_prefix() ) . '%' ) );
	$check();
	foreach ( $drafts as $key ) {
		if ( preg_match( '/^' . preg_quote( geo_draft_key_prefix(), '/' ) . '[1-9][0-9]*$/D', $key ) ) {
			delete_metadata( 'user', 0, $key, '', true );
			$check();
		}
	}
	$transients = array( 'llq_inspection_', 'llq_title_sample_', 'llq_title_observations_', 'llq_sitemap_', 'llq_preview_', 'local_seo_invalid_' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 卸载时查询本站残留的缓存与锁名称，逐项校验归属后清理。
	$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_llq_' ) . '%', $wpdb->esc_like( '_transient_timeout_llq_' ) . '%',
		$wpdb->esc_like( '_transient_local_seo_invalid_' ) . '%', $wpdb->esc_like( '_transient_timeout_local_seo_invalid_' ) . '%',
		$wpdb->esc_like( 'llq_geo_lock_' ) . '%', $wpdb->esc_like( 'llq_img_lock_' ) . '%' ) );
	$check();
	foreach ( $names as $name ) {
		if ( preg_match( '/^llq_(?:geo_lock_[1-9][0-9]*|img_lock_[a-f0-9]{32})$/D', $name ) ) {
			delete_option( $name );
			$check();
			continue;
		}
		$key = preg_replace( '/^_transient_(?:timeout_)?/', '', $name );
		foreach ( $transients as $prefix ) {
			if ( 0 !== strpos( $key, $prefix ) ) { continue; }
			delete_transient( $key );
			$check();
			if ( wp_using_ext_object_cache() ) { delete_option( $name ); }
			$check();
			break;
		}
	}
	foreach ( array( 'llq_site_profile', 'llq_report_roles', 'llq_schema_policies', 'llq_site_tags', 'local_search_seo_home', 'llq_output_settings', 'llq_geo_brand', 'llq_foreign_home', 'llq_log_404',
		'llq_index_policy', 'llq_seo_templates', 'llq_home_cards', 'llq_social', 'llq_social_home', 'llq_image_map', 'llq_maintenance_schema', 'llq_route_state_schema', 'llq_links_first_report', 'llq_uninstall_policy' ) as $option ) {
		delete_option( $option );
		$check();
	}
}
