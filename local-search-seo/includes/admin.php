<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/sitemap-inspection.php';
require_once __DIR__ . '/workspace-visuals.php';
require_once __DIR__ . '/brand.php';
require_once __DIR__ . '/ai-connection.php';
require_once __DIR__ . '/ai-analysis.php';
require_once __DIR__ . '/item-status.php';
require_once __DIR__ . '/confirm.php';
require_once __DIR__ . '/search-preview.php';
require_once __DIR__ . '/editor-check.php';
require_once __DIR__ . '/builder-editor.php';
require_once __DIR__ . '/template-admin.php';
require_once __DIR__ . '/quick-setup.php';

require_once __DIR__ . '/share-admin.php';
require_once __DIR__ . '/share-group.php';
require_once __DIR__ . '/listing-admin.php';
require_once __DIR__ . '/archive-admin.php';
require_once __DIR__ . '/social-editor.php';
require_once __DIR__ . '/transfer.php';
require_once __DIR__ . '/seo-history.php';
require_once __DIR__ . '/seo-csv.php';
require_once __DIR__ . '/seo-actions.php';
require_once __DIR__ . '/team-report.php';
require_once __DIR__ . '/editor-links.php';
require_once __DIR__ . '/recommendations.php';
require_once __DIR__ . '/mapping-check.php';

require_once __DIR__ . '/seo-switch.php';

function register_admin() {
	add_action( 'admin_notices', __NAMESPACE__ . '\seo_plugins_notice' );
	add_action( 'network_admin_notices', __NAMESPACE__ . '\seo_plugins_notice' );
	add_action( 'activated_plugin', __NAMESPACE__ . '\seo_suite_changed', 10, 2 );
	add_action( 'deactivated_plugin', __NAMESPACE__ . '\seo_suite_changed', 10, 2 );
	add_action( 'wp_ajax_llq_ai_seo', __NAMESPACE__ . '\AI\seo_ajax' );
	add_action( 'wp_ajax_llq_ai_connection', __NAMESPACE__ . '\AI\ajax' );
	add_action( 'wp_ajax_llq_archive_check', __NAMESPACE__ . '\archive_check_ajax' );
	add_action( 'admin_post_llq_archive_save', __NAMESPACE__ . '\archive_save_submit' );
	add_action( 'wp_ajax_llq_share_batch', __NAMESPACE__ . '\share_batch_ajax' );
	add_action( 'admin_post_llq_listing_config', __NAMESPACE__ . '\save_listing_config' );
	register_builder_editor();
	add_action( 'admin_post_llq_task', __NAMESPACE__ . '\\task_submit' );
	add_action( 'wp_dashboard_setup', __NAMESPACE__ . '\team_dashboard' );
	add_action( 'admin_post_llq_team', __NAMESPACE__ . '\save_team_options' );
	add_action( 'wp_ajax_llq_link_matches', __NAMESPACE__ . '\editor_link_matches' );
	add_action( 'wp_ajax_llq_mapping_check', __NAMESPACE__ . '\\mapping_check' );
	add_action( 'admin_post_llq_social_save', __NAMESPACE__ . '\\social_settings_submit' );
	add_action( 'admin_post_llq_share_group', __NAMESPACE__ . '\share_group_submit' );
	add_action( 'admin_post_llq_share_verify', __NAMESPACE__ . '\share_verify_submit' );
	add_action( 'admin_post_llq_share_cards', __NAMESPACE__ . '\share_cards_submit' );
	add_action( 'admin_post_llq_template', __NAMESPACE__ . '\seo_template_submit' );
	add_action( 'wp_ajax_llq_term_preview', __NAMESPACE__ . '\term_preview_ajax' );
	add_action( 'wp_ajax_llq_editor_check', __NAMESPACE__ . '\editor_check_ajax' );
	add_action( 'admin_init', __NAMESPACE__ . '\register_item_status', 20 );
	add_action( 'admin_post_llq_quick_setup', __NAMESPACE__ . '\quick_setup_submit' );
	add_action( 'admin_post_llq_sitemap', __NAMESPACE__ . '\sitemap_inspection_submit' );
	add_action( 'admin_post_llq_inspect', __NAMESPACE__ . '\inspect_submit' );
	add_action( 'admin_post_llq_geo_compose', __NAMESPACE__ . '\geo_submit' );
	add_action( 'admin_post_llq_uninstall_policy', __NAMESPACE__ . '\lifecycle_policy_submit' );
	add_action( 'admin_post_llq_site_visibility', __NAMESPACE__ . '\save_site_visibility' );
	add_action( 'admin_init', __NAMESPACE__ . '\register_output_settings' );
	add_action( 'admin_menu', __NAMESPACE__ . '\\add_settings_page' );
	add_action( 'admin_init', __NAMESPACE__ . '\\register_home_settings' );
	add_action( 'add_meta_boxes', __NAMESPACE__ . '\\add_editor_panel' );
	add_action( 'save_post', __NAMESPACE__ . '\\save_editor_panel', 10, 2 );
	add_action( 'admin_menu', __NAMESPACE__ . '\\redirect_old_menus', 1 );
}

function plugin_shortcuts( $links ) {
	if ( current_user_can( 'manage_options' ) ) {
		$links['llq_migration'] = '<a href="' . esc_url( seo_switch_url( seo_conflict_sources() ) ) . '">旧插件迁移</a>';
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=local-search-seo' ) ) . '">优化总览</a>', '<a href="' . esc_url( audit_screen_url() ) . '">网站检查</a>' );
	}
	return $links;
}

function redirect_old_menus() {
	global $pagenow;
	if ( 'GET' !== request_http_method() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$page = sanitize_key( query_value( 'page' ) );
	if ( 'tools.php' === $pagenow && 'local-search-seo-audit' === $page ) {
		wp_safe_redirect( audit_screen_url( audit_view_args() ) );
		exit;
	}
	if ( 'options-general.php' === $pagenow && in_array( $page, array( 'local-search-seo', 'local-search-seo-onboarding' ), true ) ) {
		wp_safe_redirect( admin_url( 'admin.php?page=' . ( 'local-search-seo' === $page ? 'local-search-seo-settings' : 'local-search-seo' ) ) );
		exit;
	}
}

function add_settings_page() {
	$slug = 'local-search-seo';
	$overview = add_menu_page( PLUGIN_NAME, '凌凌漆 SEO + GEO', 'manage_options', $slug, __NAMESPACE__ . '\render_overview', plugins_url( 'assets/brand-mark.svg', dirname( __DIR__ ) . '/local-search-seo.php' ), 58 );
	add_submenu_page( $slug, PLUGIN_NAME, __( '优化总览', 'local-search-seo' ), 'manage_options', $slug, __NAMESPACE__ . '\render_overview' );
	$audit = add_submenu_page( $slug, '网站检查', __( 'SEO 优化', 'local-search-seo' ), 'manage_options', 'local-search-seo-audit', __NAMESPACE__ . '\render_audit_screen' );
	$geo = add_submenu_page( $slug, 'GEO 正文', __( 'GEO 优化', 'local-search-seo' ), 'edit_posts', 'local-search-seo-geo-compose', __NAMESPACE__ . '\render_geo' );
	$settings = add_submenu_page( $slug, '搜索与数据设置', __( '系统设置', 'local-search-seo' ), 'manage_options', 'local-search-seo-settings', __NAMESPACE__ . '\render_settings_page' );
	$seo_tools = array(
		'local-search-seo-inspect' => array( '公开页面复检', 'render_inspection' ),
		'local-search-seo-bulk' => array( '批量修改', 'render_bulk_page' ),
		'local-search-seo-paths' => array( '网址维护', 'render_paths_page' ),
	);
	$workspace_hooks = array( $overview, $audit, $geo, $settings );
	$inspect = $bulk = '';
	foreach ( $seo_tools as $page => list( $title, $render ) ) {
		$hook = add_submenu_page( $slug, $title, $title, 'manage_options', $page, __NAMESPACE__ . '\\' . $render );
		$workspace_hooks[] = $hook;
		if ( 'local-search-seo-inspect' === $page ) { $inspect = $hook; }
		if ( 'local-search-seo-bulk' === $page ) { $bulk = $hook; }
	}
	// Keep the routes present during WordPress's page capability check.
	add_action( 'admin_head', static function () use ( $slug, $seo_tools ) {
		foreach ( array_keys( $seo_tools ) as $page ) { remove_submenu_page( $slug, $page ); }
	} );
	add_filter( 'submenu_file', static function ( $selected ) use ( $seo_tools ) {
		global $plugin_page;
		return isset( $seo_tools[$plugin_page] ) ? 'local-search-seo-audit' : $selected;
	} );
	add_action( 'load-' . $audit, __NAMESPACE__ . '\audit_apply_pending' );
	add_action( 'admin_enqueue_scripts', static function ( $hook ) use ( $overview, $audit, $inspect, $settings, $workspace_hooks, $bulk, $geo ) {
		// Keep only the native menu icon legible on dark and custom admin colour schemes.
		wp_add_inline_style( 'common', '#adminmenu #toplevel_page_local-search-seo .wp-menu-image img{width:23px;height:19px;padding-top:7px;opacity:1}#adminmenu #toplevel_page_local-search-seo.wp-has-current-submenu .wp-menu-image img{filter:brightness(0) invert(1)}' );
		$assets = plugins_url( 'assets/', dirname( __DIR__ ) . '/local-search-seo.php' );
		if ( 'plugins.php' === $hook ) {
			wp_enqueue_style( 'local-search-seo-plugin-row', $assets . 'plugin-row.css', array(), PLUGIN_VERSION );
		}
		$screen = get_current_screen();
		$editor = $screen && in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && in_array( $screen->post_type, managed_post_types(), true );
		$ui = ASSET_VERSION;
		if ( $editor || $settings === $hook || ( 'term.php' === $hook && optional_module( 'taxonomies' ) ) ) { search_preview_assets(); }
		if ( $editor || in_array( $hook, $workspace_hooks, true ) ) {
			wp_enqueue_style( 'local-search-seo-workspace', $assets . 'workspace.css', array(), $ui );
			wp_enqueue_script( 'local-search-seo-workspace', $assets . 'workspace.js', array(), $ui, true );
		}
		if ( in_array( $hook, $workspace_hooks, true ) ) {
			wp_enqueue_style( 'local-search-seo-brand', $assets . 'brand.css', array( 'local-search-seo-workspace' ), $ui );
			wp_enqueue_script( 'local-search-seo-motion', $assets . 'motion.js', array( 'local-search-seo-workspace' ), $ui, true );
			if ( $overview === $hook ) {
				wp_enqueue_style( 'local-search-seo-overview', $assets . 'overview.css', array( 'local-search-seo-brand' ), $ui );
				wp_enqueue_script( 'local-search-seo-orbit', $assets . 'orbit.js', array( 'local-search-seo-motion' ), $ui, true );
			}
		}
		if ( $editor || $geo === $hook ) {
			wp_enqueue_style( 'llq-geo-studio', $assets . 'geo-studio.css', array( 'local-search-seo-workspace' ), $ui );
			if ( $editor ) { wp_enqueue_script( 'llq-ai-locate', $assets . 'ai-locate.js', array(), $ui, true ); }
			if ( $geo === $hook && query_value( 'post_id' ) ) { AI\enqueue_tools(); }
			wp_enqueue_script( 'llq-geo-studio', $assets . 'geo-studio.js', array( 'local-search-seo-workspace' ), $ui, true );
		}
		if ( $editor && in_array( $screen->post_type, audit_content_types(), true ) ) {
			AI\enqueue_tools();
			wp_enqueue_style( 'llq-editor-check', $assets . 'editor-check.css', array( 'local-search-seo-workspace' ), $ui );
			wp_enqueue_script( 'llq-editor-check', $assets . 'editor-check.js', array( 'local-search-seo-workspace' ), $ui, true );
		}
		if ( $editor || $settings === $hook ) {
			if ( current_user_can( 'upload_files' ) ) { wp_enqueue_media(); }
			wp_enqueue_script( 'llq-share-editor', $assets . 'share-editor.js', array(), $ui, true );
			wp_enqueue_style( 'llq-share-editor', $assets . 'share-editor.css', array(), $ui );
			wp_enqueue_script( 'local-search-seo-output-status', $assets . 'output-status.js', array(), $ui, true );
		}
		if ( $settings === $hook ) {
			wp_enqueue_script( 'local-search-seo-ai', $assets . 'ai.js', array(), $ui, true );
			wp_enqueue_style( 'local-search-seo-ai', $assets . 'ai.css', array( 'local-search-seo-brand' ), $ui );
			wp_enqueue_script( 'local-search-seo-settings', $assets . 'settings.js', array(), $ui, true );
			wp_enqueue_script( 'local-search-seo-archive', $assets . 'archive.js', array(), $ui, true );
		}
		if ( ( $editor && 'post.php' === $hook ) || $overview === $hook || $inspect === $hook ) {
			wp_enqueue_script( 'local-search-seo-visibility', $assets . 'visibility.js', array(), $ui, true );
		}
		if ( $audit === $hook ) {
			if ( '' !== query_value( 'audit_item' ) ) { AI\enqueue_tools(); }
			wp_enqueue_style( 'local-search-seo-audit', $assets . 'audit-page.css', array( 'local-search-seo-workspace' ), $ui );
			wp_enqueue_script( 'local-search-seo-audit', $assets . 'audit.js', array(), $ui, true );
		}
		if ( $bulk === $hook ) {
			if ( 'images' === query_value( 'mode' ) ) { enqueue_image_suggestions(); }
			elseif ( '' === query_value( 'mode' ) && ! query_value( 'preview' ) && ! query_value( 'batch' ) ) { AI\enqueue_batch( $assets ); }
		}
		if ( $inspect === $hook ) {
			wp_enqueue_style( 'local-search-seo-inspection', $assets . 'inspection-page.css', array( 'local-search-seo-workspace' ), $ui );
			wp_enqueue_script( 'local-search-seo-inspection', $assets . 'inspection-page.js', array( 'local-search-seo-workspace' ), $ui, true );
			wp_enqueue_script( 'local-search-seo-share-batch', $assets . 'share-batch.js', array( 'local-search-seo-inspection' ), $ui, true );
			wp_enqueue_style( 'local-search-seo-share-batch', $assets . 'share-batch.css', array( 'local-search-seo-inspection' ), $ui );
		}
	} );
}

function render_workspace_header( string $module, string $title, string $description = '' ): void {
	$symbol = array( 'overview' => 'overview', 'settings' => 'settings', 'geo' => 'geo', 'setup' => 'setup', 'audit' => 'audit', 'bulk' => 'bulk', 'paths' => 'paths' )[ $module ] ?? 'inspect';
	?>
	<header class="llq-page-head">
		<span class="llq-page-mark"><?php echo wp_kses( ui_icon( $symbol ), ui_icon_elements() ); ?></span>
		<h1 class="llq-page-title"><?php
			$parts = explode( ' / ', $title, 2 );
			if ( isset( $parts[1] ) ) { echo '<span class="llq-parent">' . esc_html( $parts[0] ) . ' / </span>'; }
			echo esc_html( $parts[1] ?? $parts[0] );
		?></h1>
		<?php if ( $description ) : ?><p><?php echo esc_html( $description ); ?></p><?php endif; ?>
	</header>
	<?php
}

function workspace_status( string $status ): string {
	static $tones = array(
		'允许索引' => 'is-good', '建议不索引本站' => 'is-warning',
		'已解决' => 'is-good', '仍存在' => 'is-warning', '新增' => 'is-action', '待验证' => 'is-warning',
		'通过' => 'is-good', '一致' => 'is-good', '可对照项一致' => 'is-good',
		'实测可访问' => 'is-good', '本次访问失败' => 'is-action', '未读到有效地图' => 'is-action',
		'固定首页编辑器' => 'is-running', '首页设置' => 'is-running',
		'通过本次标签检查' => 'is-good', '通过已核验的项目' => 'is-good',
		'已写入' => 'is-good', '已修改' => 'is-good', '已完成' => 'is-good', '已启用' => 'is-good',
		'优先处理' => 'is-action', '待处理' => 'is-action', '已过期' => 'is-expired', '原文已变化' => 'is-action',
		'待核对' => 'is-warning', '待复检' => 'is-warning', '待确认' => 'is-warning', '待补充' => 'is-warning',
		'已跳过' => 'is-warning', '设置已变更，需重查' => 'is-warning', '内容待复查' => 'is-warning',
		'检查中' => 'is-running', '处理中' => 'is-running',
		'已读取 · 时效已验证' => 'is-good', '已读取 · 时效未验证' => 'is-running',
		'建议优化' => 'is-warning', '可选增强' => 'is-running', '编辑建议' => 'is-running',
		'需重试' => 'is-warning', '读取失败' => 'is-warning', '站内通过' => 'is-good',
		'失败' => 'is-danger', '权限不足' => 'is-danger',
	);
	return '<span class="llq-status ' . esc_attr( $tones[$status] ?? 'is-neutral' ) . '">' . esc_html( $status ) . '</span>';
}

function workspace_message( string $message, string $kind = 'info' ): void {
	$kind = in_array( $kind, array( 'info', 'success', 'warning', 'error' ), true ) ? $kind : 'info';
	echo '<div class="notice notice-' . esc_attr( $kind ) . ' inline" role="' . ( 'error' === $kind ? 'alert' : 'status' ) . '"><p>' . esc_html( $message ) . '</p></div>';
}

function workspace_empty( string $heading, string $description = '' ): void {
	echo '<div class="llq-empty-state"><strong>' . esc_html( $heading ) . '</strong>';
	if ( $description ) { echo '<p>' . esc_html( $description ) . '</p>'; }
	echo '</div>';
}

function render_seo_navigation( string $current ): void {
	render_brand_bar( 'seo' );
	$pages = array( 'audit' => __( '网站检查', 'local-search-seo' ), 'inspect' => __( '公开页面复检', 'local-search-seo' ), 'bulk' => __( '批量修改', 'local-search-seo' ), 'paths' => __( '网址维护', 'local-search-seo' ) );
	echo '<nav class="nav-tab-wrapper llq-tabs" aria-label="SEO 优化">';
	foreach ( $pages as $key => $label ) {
		echo '<a ' . ( $key === $current ? 'class="nav-tab nav-tab-active" aria-current="page"' : 'class="nav-tab"' ) . ' href="' . esc_url( admin_url( 'admin.php?page=local-search-seo-' . $key ) ) . '">' . wp_kses( ui_icon( $key ), ui_icon_elements() ) . esc_html( $label ) . '</a>';
	}
	echo '</nav>';
}

function register_home_settings() {
	register_setting( 'llq_profile', 'llq_site_profile', array( 'sanitize_callback' => __NAMESPACE__ . '\clean_site_profile' ) );
	register_setting(
		'local_search_seo_settings',
		'local_search_seo_home',
		array(
			'type'              => 'array',
			'sanitize_callback' => __NAMESPACE__ . '\\sanitize_home_settings',
		)
	);
}

function sanitize_home_settings( $input ) {
	$values = home_options();
	if ( ! is_array( $input ) ) {
		return $values;
	}
	foreach ( array( 'title', 'description', 'keywords' ) as $field ) {
		if ( isset( $input[ $field ] ) && is_string( $input[ $field ] ) ) {
			// An unchanged automatic preview must keep following the site title or excerpt.
			$initial = $input[ 'auto_' . $field ] ?? '';
			if ( 'keywords' !== $field && is_string( $initial ) && hash_equals( $initial, home_preview_hash( $input[$field] ) ) ) {
				continue;
			}
			$values[ $field ] = 'keywords' === $field ? tdk_keywords( $input[ $field ] ) : seo_plain_text( $input[ $field ] );
		}
	}
	return $values;
}

function home_preview_hash( string $value ): string {
	return hash( 'sha256', str_replace( array( "\r", "\n" ), '', $value ) );
}

function render_home_input( string $key, string $id, string $value, bool $readonly = false ): void {
	$name = 'local_search_seo_home[' . $key . ']';
	$hint = ! $readonly && $id === 'local-seo-home-' . $key ? '留空并保存后自动生成' : '';
	if ( 'title' === $key ) {
		echo '<input class="large-text" type="text" id="' . esc_attr( $id ) . '" placeholder="' . esc_attr( $hint ) . '" ' . ( $readonly ? 'readonly' : 'name="' . esc_attr( $name ) . '"' ) . ' value="' . esc_attr( $value ) . '">';
	} else {
		echo '<textarea class="large-text" rows="3" id="' . esc_attr( $id ) . '" placeholder="' . esc_attr( $hint ) . '" ' . ( $readonly ? 'readonly' : 'name="' . esc_attr( $name ) . '"' ) . '>' . esc_textarea( $value ) . '</textarea>';
	}
}

function render_home_field( string $key, string $label, int $front, string $saved ): void {
	$id = 'local-seo-home-' . $key;
	$override = meta_value( $front, $key );
	$fixed = '' !== $override;
	$automatic = ! $fixed && '' === $saved;
	$value = $fixed ? $override : $saved;
	$source = $fixed ? '固定首页编辑器' : '首页设置';
	if ( $automatic ) {
		$value = 'title' === $key ? resolve_title( $front ) : resolve_description( $front );
		$source = '' === $value ? '暂无内容' : '自动生成';
	}
	$owner = output_owner( $key, $front );
	$edit = $fixed ? get_edit_post_link( $front, 'raw' ) : '';
	?>
	<div class="llq-home-field" data-seo-key="<?php echo esc_attr( $key ); ?>" <?php if ( $automatic ) : ?>data-inherited<?php endif; ?>>
		<div class="llq-panel-heading">
			<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<?php if ( $fixed ) { echo wp_kses_post( workspace_status( $source ) ); } ?>
			<?php if ( ! $fixed ) : ?>
				<button type="button" class="button-link" data-seo-reset hidden>恢复自动</button>
				<button type="button" class="button-link" data-seo-undo hidden>撤销</button>
			<?php endif; ?>
			<?php if ( $fixed && $edit ) : ?><a href="<?php echo esc_url( $edit ); ?>">编辑固定首页</a><?php endif; ?>
		</div>
		<?php render_home_input( $key, $id, $value, $fixed ); ?>
		<?php if ( $fixed ) : ?>
			<?php if ( ! $edit ) : ?><p class="description">只读，需要首页编辑权限。</p><?php endif; ?>
			<details>
				<summary>编辑备用<?php echo esc_html( $label ); ?></summary>
				<p class="description">固定首页的对应字段留空时使用。</p>
				<label class="screen-reader-text" for="<?php echo esc_attr( $id . '-fallback' ); ?>">备用<?php echo esc_html( $label ); ?></label>
				<?php render_home_input( $key, $id . '-fallback', $saved ); ?>
			</details>
		<?php elseif ( $automatic ) : ?>
			<input type="hidden" name="local_search_seo_home[auto_<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( home_preview_hash( $value ) ); ?>">

		<?php endif; ?>
		<?php if ( 'local' !== $owner ) : ?>
			<p class="llq-owner-note"><?php echo esc_html( 'unknown' === $owner ? '输出方未确认。' : ( 'external' === $owner ? '由其他组件输出。' : '此项由 ' . $owner . ' 负责。' ) ); ?>请复检首页。</p>
		<?php endif; ?>
	</div>
	<?php
}

function save_site_visibility(): void {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== request_http_method() ) {
		wp_die( '仅管理员可更改全站索引设置。', '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'llq_site_visibility' );
	$visibility = maintenance_input( $_POST, 'visibility' );
	if ( ! in_array( $visibility, array( '0', '1' ), true ) || '1' !== maintenance_input( $_POST, 'confirmed' ) ) {
		wp_die( '请选择并确认后再更新全站索引设置。', '', array( 'response' => 400, 'back_link' => true ) );
	}
	update_option( 'blog_public', (int) $visibility );
	if ( (int) $visibility !== (int) get_option( 'blog_public' ) ) {
		wp_die( '未能保存全站索引设置。', '', array( 'response' => 500, 'back_link' => true ) );
	}
	wp_safe_redirect( admin_url( 'admin.php?page=local-search-seo-settings&visibility_saved=1#llq-search-visibility' ), 303 );
	exit;
}

function render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$home        = home_options();
	$static_home = 'page' === get_option( 'show_on_front' ) ? absint( get_option( 'page_on_front' ) ) : 0;
	$public      = (bool) get_option( 'blog_public' );
	$robots_url  = \WP_Http::make_absolute_url( '/robots.txt', home_url( '/' ) );
	?>
	<div class="wrap llq-workspace llq-settings">
		<?php render_brand_bar( 'settings' ); ?>
		<div class="llq-page-intro"><?php render_workspace_header( 'settings', '系统设置' ); ?></div>
		<div class="llq-settings-layout" data-llq-tabs="settings">
		<nav class="llq-tabs" aria-label="系统设置分组">
			<a href="#llq-home-search" data-llq-tab="home"><?php echo wp_kses( ui_icon( 'home' ), ui_icon_elements() ); ?><?php esc_html_e( '首页与可见性', 'local-search-seo' ); ?></a>
			<a href="#llq-output-owner" data-llq-tab="output"><?php echo wp_kses( ui_icon( 'output' ), ui_icon_elements() ); ?><?php esc_html_e( '公开输出', 'local-search-seo' ); ?></a>
			<a href="#llq-profile" data-llq-tab="profile"><?php echo wp_kses( ui_icon( 'profile' ), ui_icon_elements() ); ?><?php esc_html_e( '主体与模块', 'local-search-seo' ); ?></a>
			<a href="#llq-organization" data-llq-tab="brand"><?php echo wp_kses( ui_icon( 'organization' ), ui_icon_elements() ); ?><?php esc_html_e( '机构资料', 'local-search-seo' ); ?></a>
			<a href="#llq-sitemap-status" data-llq-tab="sitemap"><?php echo wp_kses( ui_icon( 'sitemap' ), ui_icon_elements() ); ?><?php esc_html_e( '站点地图', 'local-search-seo' ); ?></a>
			<a href="#llq-ai" data-llq-tab="ai"><?php echo wp_kses( ui_icon( 'ai' ), ui_icon_elements() ); ?><?php esc_html_e( 'AI 接入', 'local-search-seo' ); ?></a>
			<a href="#llq-data-policy" data-llq-tab="data"><?php echo wp_kses( ui_icon( 'data' ), ui_icon_elements() ); ?><?php esc_html_e( '卸载策略', 'local-search-seo' ); ?></a>
		</nav>
		<div class="llq-settings-content">
		<section class="llq-panel" id="llq-home-search" data-llq-tab-panel="home">
		<h2 class="screen-reader-text">首页标题与描述</h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
			<?php settings_fields( 'local_search_seo_settings' ); ?>
			<div class="llq-home-pair">
				<div>
					<?php render_home_field( 'title', '首页搜索标题', $static_home, $home['title'] ); ?>
					<?php render_home_field( 'description', '首页描述', $static_home, $home['description'] ); ?>
					<details><summary>旧站关键词</summary>
						<p><label for="local-seo-home-keywords">首页 Meta Keywords（选填）</label><input id="local-seo-home-keywords" aria-label="首页关键词" class="large-text" name="local_search_seo_home[keywords]" value="<?php echo esc_attr( $home['keywords'] ); ?>"></p>
					</details>
				</div>
				<?php render_search_preview( $static_home, 'home' ); ?>
			</div>
			<div class="llq-actions">
				<?php submit_button( '保存首页设置', 'primary', 'submit', false ); ?>
				<a href="<?php echo esc_url( inspection_url( array( 'ids' => 0 ) ) ); ?>">复检首页</a>
			</div>
		</form>
		<?php render_saved_preview( $static_home ); ?>
		</section>
		<section class="llq-panel" id="llq-search-visibility" data-llq-tab-panel="home">
		<div class="llq-panel-heading">
			<h2>搜索引擎可见性</h2>
			<?php echo wp_kses_post( workspace_status( $public ? '允许索引' : '建议不索引本站' ) ); ?>
		</div>
		<?php if ( '1' === query_value( 'visibility_saved' ) ) : ?>
			<div class="notice notice-success inline"><p>已更新 WordPress 全站索引设置。</p></div>
		<?php endif; ?>
		<div class="llq-quicklinks">
			<a href="<?php echo esc_url( admin_url( 'options-reading.php' ) ); ?>">阅读设置</a>
			<a href="<?php echo esc_url( $robots_url ); ?>">查看 robots.txt</a>
		</div>
		<details>
			<summary>更改全站索引设置</summary>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="llq_site_visibility">
				<?php wp_nonce_field( 'llq_site_visibility' ); ?>
				<label>索引设置 <select name="visibility"><option value="1" <?php selected( $public, true ); ?>>允许索引</option>
				<option value="0" <?php selected( $public, false ); ?>>建议不索引本站</option></select></label>
				<p><label><input type="checkbox" name="confirmed" value="1" required> 我已确认此设置作用于整个站点。</label></p>
				<button type="submit" class="button">保存全站索引设置</button>
			</form>
		</details>
		</section>
		<?php render_site_tags( (int) $static_home ); ?>
		<section class="llq-panel" id="llq-output-owner" data-llq-tab-panel="output"><?php render_output_settings(); ?></section>
		<section class="llq-panel" id="llq-social" data-llq-tab-panel="output"><?php render_social_settings(); render_listing_config(); render_archive_rules(); ?></section>
		<section class="llq-panel" data-llq-tab-panel="output" id="llq-archive-policy"><?php render_archive_policy(); ?></section>
		<?php render_seo_templates(); ?>
		<?php render_site_profile(); render_schema_policies(); render_team_options(); ?>
		<section class="llq-panel" id="llq-organization" data-llq-tab-panel="brand"><?php render_organization_settings(); ?></section>
		<section class="llq-panel" data-llq-tab-panel="brand"><?php render_geo_brand_settings( (array) get_option( 'llq_output_settings' ) ); ?></section>
		<section class="llq-panel llq-map-panel" data-llq-tab-panel="sitemap">
			<?php render_sitemap_inspection(); render_map_exclusions(); ?>
			<?php render_image_map_settings(); ?>
		</section>
		<?php AI\render(); ?>
		<section class="llq-panel llq-policy" data-llq-tab-panel="data"><?php render_lifecycle_settings(); ?></section>
		</div>
		</div>
	</div>
	<?php
}

function render_sitemap_link( $label, $url ) {
	?>
	<tr>
		<th scope="row"><?php echo esc_html( $label ); ?></th>
		<td><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $url ); ?></a></td>
		<td><button hidden type="button" class="button" data-local-seo-copy="<?php echo esc_attr( $url ); ?>" aria-label="<?php echo esc_attr( '复制' . $label . '地址' ); ?>">复制地址</button></td>
	</tr>
	<?php
}

function add_editor_panel( $post_type ) {
	if ( in_array( $post_type, managed_post_types(), true ) ) {
		add_meta_box( 'local-search-seo', PLUGIN_NAME, __NAMESPACE__ . '\\render_editor_panel', $post_type, 'normal', 'default' );
	}
}

function render_editor_panel( $post ) {
	$id           = $post->ID;
	$notice_key   = 'local_seo_invalid_' . get_current_user_id() . '_' . $id;
	$index_status = meta_value( $id, 'noindex' );
	wp_nonce_field( 'local_search_seo_post_' . $id, 'local_search_seo_nonce', false );
	?>
	<div class="llq-editor-fields" data-llq-tabs="editor" data-llq-entry="<?php echo esc_attr( query_value( 'llq_panel' ) ); ?>">
	<?php if ( get_transient( $notice_key ) ) {
		delete_transient( $notice_key );
		workspace_message( '规范网址无效，已保留原值。请填写包含本站域名及相同协议的完整网址。', 'error' );
	} ?>
	<?php
	$route_notice = get_transient( $notice_key . '_routing' );
	if ( is_array( $route_notice ) && $route_notice ) {
		workspace_message( implode( '、', $route_notice ) . ' 已保存到本站插件。请在对应输出组件中确认公开效果。', 'warning' );
		delete_transient( $notice_key . '_routing' );
	}
	$details_notice = 'local_seo_invalid_details_' . get_current_user_id() . '_' . $id;
	$problem = get_transient( $details_notice );
	if ( is_string( $problem ) && '' !== $problem ) {
		workspace_message( $problem, 'error' );
		delete_transient( $details_notice );
	}
	$geo_report = geo_saved_report( $post );
	$geo_samples = geo_light_samples();
	render_item_editor_status( $post, $geo_report, $geo_samples );
	?>
	<nav class="llq-editor-tabs llq-tabs" aria-label="凌凌漆编辑器面板">
		<a href="#llq-editor-seo" data-llq-tab="seo"><?php echo wp_kses( ui_icon( 'inspect' ), ui_icon_elements() ); ?>SEO</a>
		<a href="#llq-editor-social" data-llq-tab="social"><?php echo wp_kses( ui_icon( 'image' ), ui_icon_elements() ); ?>分享与图片</a>
		<a href="#llq-editor-schema" data-llq-tab="schema"><?php echo wp_kses( ui_icon( 'code' ), ui_icon_elements() ); ?>结构化资料</a>
		<a href="#llq-editor-geo" data-llq-tab="geo"><?php echo wp_kses( ui_icon( 'geo' ), ui_icon_elements() ); ?>GEO</a>
	</nav>
	<section id="llq-editor-seo" data-llq-tab-panel="seo">
	<?php render_post_search( $post ); ?>
	<?php editor_link_controls( $id ); ?>
	<details class="llq-editor-group" data-seo-topic><summary>关键词与读者意图（选填）</summary>
	<p>
		<label for="local-seo-focus"><strong>目标词</strong></label>
		<input class="widefat" type="text" id="local-seo-focus" name="local_search_seo[focus]" value="<?php echo esc_attr( meta_value( $id, 'focus' ) ); ?>" />
	</p>
	<?php topic_inputs( (int) $id ); ?>
	<details><summary>旧站兼容设置</summary>
	<p><label for="local-seo-keywords"><strong>Meta Keywords</strong></label>
		<input class="widefat" id="local-seo-keywords" name="local_search_seo[keywords]" value="<?php echo esc_attr( meta_value( $id, 'keywords' ) ); ?>">
		<span class="description">用逗号分隔。Google 不使用此标签排名。</span></p></details>
	</details>
	<details class="llq-editor-group"><summary>规范网址与索引设置（高级）</summary>
	<p>
		<label for="local-seo-canonical"><strong>规范网址</strong></label>
		<input class="widefat" type="url" dir="ltr" id="local-seo-canonical" name="local_search_seo[canonical]" value="<?php echo esc_attr( meta_value( $id, 'canonical' ) ); ?>" aria-describedby="local-seo-canonical-hint" />
		<span class="description" id="local-seo-canonical-hint">默认用本页永久链接。重复页面可指定本站首选网址。</span>
	</p>
	<p>
		<label for="local-seo-noindex"><strong>索引设置</strong></label>
		<select id="local-seo-noindex" name="local_search_seo[noindex]">
			<option value="" <?php selected( $index_status, '' ); ?>>跟随全站设置</option>
			<option value="1" <?php selected( $index_status, '1' ); ?>>建议不索引此页（noindex）</option>
		</select>
	</p>
	<p>
		<input type="hidden" name="local_search_seo[priority]" value="" />
		<label><input type="checkbox" name="local_search_seo[priority]" value="1" <?php checked( meta_value( $id, 'priority' ), '1' ); ?> /> 标为重点页（仅供检查，不改索引设置）</label>
	</p>
	</details>
	<?php if ( ! get_option( 'blog_public' ) ) : ?>
		<p class="description">全站已建议不索引，单页设置受限。</p>
	<?php endif; ?>
	<?php
	render_robot_controls( (int) $id );
	echo '<details class="llq-editor-group"><summary>已保存的设置与公开记录</summary>';
	render_saved_preview( $id );
	render_editor_output_preview( $id );
	echo '</details>';
	if ( current_user_can( 'manage_options' ) && route_public_post( $id ) ) {
		echo '<p><a href="' . esc_url( inspection_url( array( 'ids' => $id ) ) ) . '" target="_blank" rel="noopener">复检公开页面 ↗</a></p>';
	}
	if ( current_user_can( 'manage_options' ) && bulk_eligible( $id ) ) {
		echo '<p><a href="' . esc_url( maintenance_url( 'bulk', array( 'mode' => 'versions', 'post_id' => $id ) ) ) . '" target="_blank" rel="noopener">SEO 修改历史与恢复 ↗</a></p>';
	}
	if ( ! current_user_can( 'manage_options' ) && is_post_publicly_viewable( $post ) && '' === $post->post_password ) {
		echo '<p><button type="button" class="button" hidden data-llq-page-test="' . esc_url( get_permalink( $post ) ) . '" data-priority="' . esc_attr( meta_value( $id, 'priority' ) ) . '">检测已发布页面</button> <span role="status"></span></p>';
	}
	echo '</section><section id="llq-editor-social" data-llq-tab-panel="social">';
	render_social_editor( (int) $id );
	echo '</section><section id="llq-editor-schema" data-llq-tab-panel="schema">';
	render_editor_schema( (int) $id );
	echo '</section><section id="llq-editor-geo" data-llq-tab-panel="geo">';
	$record = get_post_meta( $id, '_llq_geo_publication', true );
	$record = is_array( $record ) && ! empty( $record['parts'] ) ? $record : array();
	$draft = get_user_meta( get_current_user_id(), geo_draft_key_prefix() . $id, true );
	geo_studio_panel( $post, $geo_report, $geo_samples, true );
	echo '<details class="llq-editor-group"><summary>' . esc_html__( '本页事实与出处（选填）', 'local-search-seo' ) . '</summary>';
	echo '<p>' . esc_html__( '仅用于核对，清空整行可移除。', 'local-search-seo' ) . '</p>';
	echo '<p><label>' . esc_html__( '跨页核对标识（选填）', 'local-search-seo' ) . '<input class="widefat" name="llq_entity_key" maxlength="96" value="' . esc_attr( meta_value( $id, 'entity_key' ) ) . '"></label></p>';
	echo '<p class="description">同一对象、同一版本用相同标识，按编号一起复检可对比同名事实。</p>';
	echo '<input type="hidden" name="llq_facts_present" value="1">';
	render_fact_inputs( 'llq_facts', clean_facts( get_post_meta( $id, meta_key( 'facts' ), true ) ) );
	echo '</details>';
	if ( $record || $draft ) {
		echo '<div class="llq-actions">';
		if ( $record ) {
			echo wp_kses_post( workspace_status( geo_region_matches( $post->post_content, $record ) ? '已写入' : '待核对' ) );
			echo '<a href="' . esc_url( geo_url( $id ) . '#llq-geo-published' ) . '">查看已写入的问答</a>';
		}
		if ( $draft ) { echo '<a href="' . esc_url( geo_url( $id ) . '#llq-geo-preview' ) . '">查看草稿预览</a>'; }
		echo '</div>';
	}
	foreach ( array_slice( (array) ( $record['parts'] ?? array() ), 0, 3 ) as $part ) {
		if ( ! is_array( $part ) || ! is_string( $part['prompt'] ?? null ) ) { continue; }
		$source = schema_public_url( $part['source'] ?? '' );
		echo '<p>' . esc_html( $part['prompt'] );
		if ( $source ) { echo ' · <a href="' . esc_url( $source ) . '">查看登记出处</a>'; }
		echo '</p>';
	}
	echo '</section></div>';
}

function render_saved_preview( $id ) {
	$post = $id ? get_post( $id ) : null;
	if ( $post && ( 'private' === $post->post_status || '' !== $post->post_password ) ) {
		echo '<p class="description">此内容受保护，公开页面不会显示这里填写的搜索信息。</p>';
		return;
	}
	$is_draft = $post && 'publish' !== $post->post_status;
	$preview = array(
		'标题'     => resolve_title( $id ),
		'描述'     => resolve_description( $id ),
		'关键词'   => text_override( $id, 'keywords' ),
		'规范网址' => resolve_canonical( $id ),
	);
	?>
	<details>
		<summary><?php echo $is_draft ? '预览发布后的标题与描述' : '查看已保存的搜索信息'; ?></summary>
		<p class="description">本站插件预览值，实际输出请复检。</p>
		<div class="llq-search-preview">
			<div class="description"><?php echo esc_html( $preview['规范网址'] ?: '暂无规范网址' ); ?></div>
			<strong><?php echo esc_html( '' !== $preview['标题'] ? $preview['标题'] : '暂无搜索标题' ); ?></strong>
			<div><?php echo esc_html( '' !== $preview['描述'] ? $preview['描述'] : '暂无描述' ); ?></div>
		</div>
		<?php if ( '' !== $preview['关键词'] ) : ?><p class="description">关键词　<?php echo esc_html( $preview['关键词'] ); ?></p><?php endif; ?>
	</details>
	<?php
}

function save_editor_panel( $post_id, $post ) {
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}
	if ( ! isset( $_POST['local_search_seo_nonce'], $_POST['local_search_seo'] ) || ! is_string( $_POST['local_search_seo_nonce'] ) || ! is_array( $_POST['local_search_seo'] ) ) {
		return;
	}
	if ( ! in_array( $post->post_type, managed_post_types(), true ) || ! current_user_can( 'edit_post', $post_id ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['local_search_seo_nonce'] ) ), 'local_search_seo_post_' . $post_id ) ) {
		return;
	}
	$submitted = filter_var( wp_unslash( $_POST['local_search_seo'] ), FILTER_VALIDATE_REGEXP, REQUEST_FIELDS );
	$values = array();
	foreach ( array( 'title', 'description', 'canonical', 'noindex' ) as $key ) {
		if ( ! isset( $submitted[ $key ] ) || ! is_string( $submitted[ $key ] ) ) {
			return;
		}
		$values[ $key ] = $submitted[ $key ];
	}
	// Do not let an untouched, collapsed field overwrite a later edit from another tab or batch.
	$initial = filter_var( wp_unslash( $_POST['llq_seo_initial'] ?? array() ), FILTER_VALIDATE_REGEXP, REQUEST_FIELDS );
	foreach ( seo_unchanged_overrides( $values, (array) $initial ) as $unchanged ) {
		unset( $values[$unchanged] );
	}
	// 旧版尚未关闭的编辑页不包含重点页字段，保存时保留原标记。
	if ( isset( $submitted['priority'] ) && is_string( $submitted['priority'] ) ) {
		$values['priority'] = $submitted['priority'];
	}
	if ( isset( $submitted['focus'] ) && is_string( $submitted['focus'] ) ) {
		$values['focus'] = $submitted['focus'];
	}
	foreach ( array( 'related', 'intent' ) as $field ) {
		if ( isset( $submitted[$field] ) && is_string( $submitted[$field] ) ) {
			$values[$field] = $submitted[$field];
		}
	}
	if ( isset( $_POST['llq_facts_present'], $_POST['llq_facts'] ) && is_array( $_POST['llq_facts'] ) ) {
		if ( isset( $_POST['llq_entity_key'] ) && is_string( $_POST['llq_entity_key'] ) ) {
			$identity = mb_substr( seo_plain_text( wp_strip_all_tags( wp_unslash( $_POST['llq_entity_key'] ) ) ), 0, 96 );
			if ( '' === $identity ) { delete_post_meta( $post_id, meta_key( 'entity_key' ) ); }
			else { update_post_meta( $post_id, meta_key( 'entity_key' ), wp_slash( $identity ) ); }
		}
		$facts = clean_facts( filter_var( wp_unslash( $_POST['llq_facts'] ), FILTER_VALIDATE_REGEXP, REQUEST_FIELDS ) );
		if ( $facts ) { update_post_meta( $post_id, meta_key( 'facts' ), wp_slash( $facts ) ); }
		else { delete_post_meta( $post_id, meta_key( 'facts' ) ); }
	}
	$notice_key = 'local_seo_invalid_' . get_current_user_id() . '_' . $post_id;
	foreach ( array_keys( schema_post_fields() ) as $field ) {
		if ( isset( $submitted[$field] ) && is_string( $submitted[$field] ) ) {
			$values[$field] = $submitted[$field];
		}
	}
	if ( isset( $submitted['keywords'] ) && is_string( $submitted['keywords'] ) ) {
		$values['keywords'] = $submitted['keywords'];
	}
	$routed = array();
	$labels = array( 'title' => '标题', 'description' => '描述', 'keywords' => '关键词', 'canonical' => '规范网址', 'noindex' => '索引设置' );
	foreach ( array_intersect_key( $labels, $values ) as $key => $label ) {
		$old = meta_value( $post_id, $key );
		if ( $old !== trim( $values[$key] ) && editor_output_route( $post_id, $key ) ) { $routed[$key] = $old; }
	}
	$markers = filter_var( wp_unslash( $_POST['llq_ai_pick'] ?? array() ), FILTER_VALIDATE_REGEXP, REQUEST_KEYS );
	$prior = array();
	foreach ( array_intersect_key( (array) $markers, AI\LOG_FIELDS ) as $key => $ref ) {
		$prior[ $key ] = meta_value( $post_id, $key );
	}
	$valid = save_meta_values( $post_id, $values );
	if ( $prior ) { AI\record_adoption( $post_id, (array) $markers, $prior ); }
	$changed = array();
	foreach ( $routed as $key => $old ) {
		if ( meta_value( $post_id, $key ) !== $old ) { $changed[] = $labels[$key]; }
	}
	if ( $changed ) { set_transient( $notice_key . '_routing', $changed, 10 * MINUTE_IN_SECONDS ); }
	if ( is_array( $_POST['llq_directives'] ?? null ) ) { save_robot_controls( $post_id, filter_var( wp_unslash( $_POST['llq_directives'] ), FILTER_VALIDATE_REGEXP, REQUEST_FIELDS ) ); }
	if ( isset( $_POST['llq_social'] ) && is_array( $_POST['llq_social'] ) ) {
		save_social_editor( $post_id, filter_var( wp_unslash( $_POST['llq_social'] ), FILTER_VALIDATE_REGEXP, REQUEST_FIELDS ) );
	}
	if ( isset( $_POST['llq_details'] ) && is_array( $_POST['llq_details'] ) ) {
		save_schema_details( $post_id, filter_var( wp_unslash( $_POST['llq_details'] ), FILTER_VALIDATE_REGEXP, REQUEST_FIELDS ) );
	}
	if ( false === $valid ) {
		set_transient( $notice_key, 1, 10 * MINUTE_IN_SECONDS );
	} else {
		delete_transient( $notice_key );
	}
}
