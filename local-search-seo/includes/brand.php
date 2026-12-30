<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Shared identity for plugin screens only. The WordPress admin bar stays intact. */
function render_brand_bar( string $module ): void {
	$can_manage = current_user_can( 'manage_options' );
	$url = admin_url( 'admin.php?page=' . ( $can_manage ? 'local-search-seo' : 'local-search-seo-geo-compose' ) );
	?>
	<div class="llq-brandbar">
		<a class="llq-identity" href="<?php echo esc_url( $url ); ?>" aria-label="<?php echo esc_attr( $can_manage ? '凌凌漆 SEO + GEO · 返回优化总览' : '凌凌漆 SEO + GEO · 返回内容核对' ); ?>">
			<span class="llq-logomark" aria-hidden="true"></span>
			<span class="llq-logotype"><span class="screen-reader-text">凌凌漆</span></span>
			<span class="llq-brand-title">SEO <span>+</span> GEO</span>
		</a>
		<?php if ( defined( __NAMESPACE__ . '\PLUGIN_VERSION' ) ) : ?>
			<small class="llq-build">v<?php echo esc_html( PLUGIN_VERSION ); ?></small>
		<?php endif; ?>
		<div class="llq-brand-actions">
			<?php if ( $can_manage && 'overview' === $module ) : ?>
				<a class="llq-utility" href="<?php echo esc_url( quick_setup_url() ); ?>"><?php echo wp_kses( ui_icon( 'setup' ), ui_icon_elements() ); ?>快速配置</a>
			<?php elseif ( $can_manage ) : ?>
				<a class="llq-utility" href="<?php echo esc_url( $url ); ?>"><?php echo wp_kses( ui_icon( 'overview' ), ui_icon_elements() ); ?>优化总览</a>
			<?php endif; ?>
			<?php if ( $can_manage && 'settings' !== $module ) : ?>
				<a class="llq-utility" href="<?php echo esc_url( admin_url( 'admin.php?page=local-search-seo-settings' ) ); ?>"><?php echo wp_kses( ui_icon( 'settings' ), ui_icon_elements() ); ?>系统设置</a>
			<?php endif; ?>
			<button type="button" class="llq-motion-switch" aria-label="界面动效" aria-pressed="false" data-llq-motion-switch hidden>
				<?php echo wp_kses( ui_icon( 'pulse' ) . ui_icon( 'still' ), ui_icon_elements() ); ?>
				<span role="tooltip">界面动效</span>
			</button>
		</div>
	</div>
	<?php
	render_seo_switch( $module );
}
