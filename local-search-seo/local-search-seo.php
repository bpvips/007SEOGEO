<?php
/**
 * Plugin Name: 凌凌漆SEO|GEO网站优化
 * Description: 检查公开 SEO 输出与 GEO 正文证据，管理结构化数据、站点地图和品牌资料。
 * Version: 2.0.0
 * Author: 凌凌漆
 * Author URI: https://bpvips.com/
 * Requires at least: 6.8
 * Requires PHP: 7.4
 * License: GPL v3
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Update URI: https://github.com/bpvips/007SEOGEO
 * Text Domain: local-search-seo
 * Domain Path: /languages
 *
 * @package LingLingQiSEO
 * @category Core
 */

namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

const PLUGIN_NAME = '凌凌漆SEO|GEO网站优化';
const PLUGIN_VERSION = '2.0.0';
const ASSET_VERSION = PLUGIN_VERSION . '-release';

if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
	require_once __DIR__ . '/includes/updates.php';
	Updates\register( plugin_basename( __FILE__ ) );
}

require_once __DIR__ . '/includes/core/entities.php';
require_once __DIR__ . '/includes/metadata.php';
require_once __DIR__ . '/includes/output.php';
require_once __DIR__ . '/includes/schema-fields.php';
require_once __DIR__ . '/includes/schema-breadcrumbs.php';
require_once __DIR__ . '/includes/schema-rules.php';
require_once __DIR__ . '/includes/schema.php';
add_action( 'admin_post_llq_schema_policy', __NAMESPACE__ . '\schema_policy_submit' );
require_once __DIR__ . '/includes/excerpt.php';
require_once __DIR__ . '/includes/modules/taxonomies.php';
require_once __DIR__ . '/includes/index-policy.php';
require_once __DIR__ . '/includes/frontend.php';
require_once __DIR__ . '/includes/site-tags.php';
if ( ! is_admin() && isset( $_SERVER['HTTP_X_LLQ_OBSERVE'] ) ) {
	require_once __DIR__ . '/includes/render-evidence.php';
	add_action( 'wp_head', __NAMESPACE__ . '\print_render_evidence', 99 );
}
add_action( 'wp_head', __NAMESPACE__ . '\print_site_tags', 5 );
add_action( 'admin_post_llq_site_tags', __NAMESPACE__ . '\site_tag_submit' );
require_once __DIR__ . '/includes/sitemap.php';
require_once __DIR__ . '/includes/image-sitemap.php';
require_once __DIR__ . '/includes/content-checks.php';
require_once __DIR__ . '/includes/incoming.php';
require_once __DIR__ . '/includes/audit.php';
require_once __DIR__ . '/includes/maintenance.php';
require_once __DIR__ . '/includes/lifecycle.php';
register_activation_hook( __FILE__, __NAMESPACE__ . '\lifecycle_activate' );
register_deactivation_hook( __FILE__, __NAMESPACE__ . '\lifecycle_deactivate' );

add_action( 'plugins_loaded', static function () {
	add_action( 'wp_loaded', __NAMESPACE__ . '\register_taxonomy_tools' );
	register_frontend();
	register_index_policy();
	register_schema();
	register_sitemap();
	image_map_register_hooks();
	register_path_maintenance();
	register_monitor();
	// 编辑器、接口和计划发布都可能改变页面。只在已有检查数据时维护索引。
	add_action( 'wp_after_insert_post', __NAMESPACE__ . '\refresh_saved_audit', 20, 4 );
	add_action( 'after_delete_post', __NAMESPACE__ . '\refresh_saved_audit', 20, 2 );
	foreach ( array( 'blogname', 'blogdescription', 'blog_public', 'page_on_front', 'page_for_posts', 'show_on_front', 'permalink_structure', 'home', 'local_search_seo_home' ) as $option ) {
		add_action( 'update_option_' . $option, __NAMESPACE__ . '\audit_settings_changed', 10, 0 );
		add_action( 'add_option_' . $option, __NAMESPACE__ . '\audit_settings_changed', 10, 0 );
		add_action( 'delete_option_' . $option, __NAMESPACE__ . '\audit_settings_changed', 10, 0 );
	}
	add_action( 'update_option_llq_site_profile', __NAMESPACE__ . '\audit_mapping_changed', 10, 2 );
	add_action( 'add_option_llq_site_profile', static function ( $key, $value ) { audit_mapping_changed( array(), $value ); }, 10, 2 );
	add_action( 'update_option_llq_output_settings', __NAMESPACE__ . '\audit_output_settings_changed', 10, 2 );
	add_action( 'add_option_llq_output_settings', static function ( $option, $value ) {
		audit_output_settings_changed( array(), $value );
	}, 10, 2 );
	// 删除后钩子不提供旧值。保留旧值，确认删除成功后再使审核过期。
	$deleted_output_settings = array();
	add_action( 'delete_option', static function ( $option ) use ( &$deleted_output_settings ) {
		if ( 'llq_output_settings' === $option ) {
			$deleted_output_settings[ get_current_blog_id() ] = get_option( $option );
		}
	} );
	add_action( 'delete_option_llq_output_settings', static function () use ( &$deleted_output_settings ) {
		$site_id = get_current_blog_id();
		audit_output_settings_changed( $deleted_output_settings[ $site_id ] ?? array(), array() );
		unset( $deleted_output_settings[ $site_id ] );
	} );
	if ( is_admin() ) {
		require_once __DIR__ . '/includes/core/profile-admin.php';
		require_once __DIR__ . '/includes/admin.php';
		require_once __DIR__ . '/includes/inspection.php';
		require_once __DIR__ . '/includes/output-status.php';
		require_once __DIR__ . '/includes/geo-compose.php';
		require_once __DIR__ . '/includes/audit-screen.php';
		require_once __DIR__ . '/includes/overview.php';
		require_once __DIR__ . '/includes/bulk.php';
		require_once __DIR__ . '/includes/ai-batch.php';
		require_once __DIR__ . '/includes/batch-verification.php';
		register_batch_verification();
		add_action( 'wp_ajax_llq_image_alt', __NAMESPACE__ . '\image_suggestion_ajax' );
		add_action( 'wp_ajax_llq_ai_batch', __NAMESPACE__ . '\AI\batch_ajax' );
		require_once __DIR__ . '/includes/maintenance-admin.php';
		register_admin();
		add_action( 'admin_post_llq_maintenance', __NAMESPACE__ . '\maintenance_submit' );
		register_audit_screen();
		foreach ( array( 'load-post.php', 'load-post-new.php' ) as $screen ) {
			add_action( $screen, __NAMESPACE__ . '\audit_apply_pending' );
		}
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), __NAMESPACE__ . '\plugin_shortcuts' );
	}
} );

function refresh_saved_audit( $id, $post, $update = false, $before = null ): void {
	if ( ! $post instanceof \WP_Post || ! audit_initialized() ) {
		return;
	}
	$types = managed_post_types();
	if ( ! in_array( $post->post_type, $types, true ) && ! ( $before instanceof \WP_Post && in_array( $before->post_type, $types, true ) ) ) { return; }
	// 保存钩子可能运行在导入器的数据库事务内。这里只登记变更，
	// 在随后的独立后台请求中复核，避免意外提交调用方的事务。
	audit_queue_page( (int) $id );
}
