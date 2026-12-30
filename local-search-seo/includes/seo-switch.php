<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** No activation/deactivation links with side effects: WordPress owns that decision. */
function seo_switch_url( array $suites ): string {
	if ( 1 !== count( $suites ) ) { return maintenance_url( 'bulk', array( 'mode' => 'migration' ) ); }
	$vendor = array_key_first( $suites );
	return migration_url( 'slim' === $vendor ? 'other' : $vendor );
}

function seo_plugins_notice(): void {
	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $screen->base, array( 'plugins', 'plugins-network' ), true ) ) { return; }
	render_seo_switch( 'plugins' );
}

/** Only an explicit plugin lifecycle change invalidates the existing audit. */
function seo_suite_changed( string $plugin, bool $network_wide = false ): void {
	$slug = seo_suite_files()[ $plugin ] ?? '';
	if ( ! $slug ) { return; }
	// Avoid network-wide writes. The public inspection signature already includes active providers.
	if ( ! $network_wide ) { audit_settings_changed(); }
	if ( $network_wide || ! current_user_can( 'manage_options' ) || ! get_current_user_id() ) { return; }
	$key = 'llq_preview_switch_' . get_current_user_id();
	if ( 'deactivated_plugin' === current_action() ) {
		set_transient( $key, $slug, HOUR_IN_SECONDS );
	} else {
		delete_transient( $key );
	}
}

function render_seo_switch( string $screen ): void {
	if ( ! current_user_can( 'manage_options' ) || 'geo' === $screen ) { return; }
	$plugins = 'plugins' === $screen;
	$network_admin = $plugins && is_network_admin();
	$active = seo_conflict_sources();
	$network = array_intersect_key( $active, array_filter( seo_suite_activations(), static function ( $scope ) {
		return 'network' === $scope;
	} ) );
	if ( $network_admin ) { $active = $network; }
	if ( ! $active ) {
		if ( $network_admin || ! in_array( $screen, array( 'plugins', 'overview' ), true ) ) { return; }
		$last = get_transient( 'llq_preview_switch_' . get_current_user_id() );
		if ( ! is_string( $last ) || ! isset( seo_suite_names()[ $last ] ) ) { return; }
		?>
		<div class="notice notice-info inline is-dismissible">
			<p><strong>凌凌漆 SEO + GEO · 切换后请核对公开输出</strong></p>
			<p>已停用 <?php echo esc_html( seo_suite_names()[ $last ] ); ?>。凌凌漆将按现有设置输出，原有手动分工和单页让权仍保留。请清理页面缓存，检查首页、代表性内容及站点地图。</p>
			<p>
				<a href="<?php echo esc_url( seo_switch_url( array( $last => true ) ) ); ?>">检查保留的旧数据</a> ·
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-output-owner' ) ); ?>">核对分工</a> ·
				<a href="<?php echo esc_url( inspection_url( array( 'ids' => 0 ) ) ); ?>">公开复检</a> ·
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-sitemap-status' ) ); ?>">检查地图</a>
			</p>
		</div>
		<?php
		return;
	}
	$migrating = 'seo' === $screen && 'local-search-seo-bulk' === query_value( 'page' ) && 'migration' === query_value( 'mode' );
	?>
	<div class="notice notice-warning inline llq-suite-notice" role="note">
		<p><strong>凌凌漆已暂停 SEO 标签输出</strong>　检测到已启用的 <?php echo esc_html( implode( '、', $active ) ); ?>。</p>
		<?php if ( ! $migrating ) : ?>
			<p>建议只启用一款主 SEO 插件。换用凌凌漆时，先备份并迁移，再手动停用旧插件。继续用原插件时，可停用凌凌漆。<?php if ( count( $active ) > 1 ) { echo '另有多款 SEO 插件同时启用，实际输出方未确认。'; } ?></p>
		<?php endif; ?>
		<?php if ( $network ) : ?>
			<p>网络启用：<?php echo esc_html( implode( '、', $network ) ); ?>。请由网络管理员评估所有子站，再决定是否停用。</p>
		<?php endif; ?>
		<p class="llq-actions">
			<?php if ( ! $migrating && ! $network_admin ) : ?>
				<a class="button button-secondary" href="<?php echo esc_url( seo_switch_url( $active ) ); ?>">检查旧插件数据</a>
			<?php endif; ?>
			<?php if ( ! $plugins && count( $active ) > count( $network ) && current_user_can( 'activate_plugins' ) ) : ?>
				<a class="button" href="<?php echo esc_url( admin_url( 'plugins.php?plugin_status=active' ) ); ?>">管理已启用插件</a>
			<?php elseif ( ! $plugins && count( $active ) > count( $network ) ) : ?>
				请联系有插件管理权限的管理员完成切换。
			<?php endif; ?>
			<?php if ( $network && ! $network_admin && current_user_can( 'manage_network_plugins' ) ) : ?>
				<a class="button" href="<?php echo esc_url( network_admin_url( 'plugins.php' ) ); ?>">管理网络插件</a>
			<?php endif; ?>
			<?php if ( ! $network_admin ) : ?>
				<a href="<?php echo esc_url( inspection_url() ); ?>">核对公开标签</a>
			<?php endif; ?>
		</p>
	</div>
	<?php
}
