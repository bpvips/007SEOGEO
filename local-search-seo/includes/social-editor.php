<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function social_stamp( int $id, string $scope, array $data ): string {
	return wp_hash( serialize( array( get_current_blog_id(), get_current_user_id(), $id, $scope, $data ) ) );
}

function social_image_input( $raw ) {
	if ( ! is_string( $raw ) || ! preg_match( '/^(?:0|[1-9]\d{0,17})?$/D', $raw ) ) { return new \WP_Error( 'image', '图片编号无效。' ); }
	$id = (int) $raw;
	if ( $id && ( ! current_user_can( 'read_post', $id ) || ! social_media_url( $id ) ) ) {
		return new \WP_Error( 'image', '请选择本站媒体库中可公开访问的图片。' );
	}
	return $id;
}

function social_clean_profile( array $input ) {
	$result = array();
	foreach ( social_formats() as $key => $label ) {
		$row = $input[$key] ?? null;
		if ( ! is_array( $row ) ) { return new \WP_Error( 'incomplete', '分享资料不完整。' ); }
		foreach ( array( 'title' => 180, 'description' => 500 ) as $field => $limit ) {
			if ( ! is_string( $row[$field] ?? null ) ) { return new \WP_Error( 'invalid', '请重新核对分享文字。' ); }
			$value = seo_plain_text( $row[$field] );
			if ( mb_strlen( $value ) > $limit ) { return new \WP_Error( 'length', $label . ' 的标题限 180 字，描述限 500 字。' ); }
			if ( '' !== $value ) { $result[$key][$field] = $value; }
		}
		$image = social_image_input( $row['image'] ?? null );
		if ( is_wp_error( $image ) ) { return $image; }
		if ( $image ) { $result[$key]['image'] = $image; }
	}
	$primary = social_image_input( $input['primary'] ?? null );
	if ( is_wp_error( $primary ) ) { return $primary; }
	if ( $primary ) { $result['primary'] = $primary; }
	$policy = $input['policy'] ?? '';
	if ( ! in_array( $policy, array( 'include', 'omit', 'noimageindex' ), true ) ) { return new \WP_Error( 'invalid', '请核对图片收录方式。' ); }
	if ( 'include' !== $policy ) { $result['omit'] = true; }
	if ( 'noimageindex' === $policy ) { $result['noimageindex'] = true; }
	return $result;
}

/** Caller already checked the post nonce, autosave and edit capability. */
function save_social_editor( int $id, array $input ): void {
	$nonce = $input['_stamp'] ?? '';
	$session = $input['_editor'] ?? '';
	$notice = 'local_seo_invalid_social_' . get_current_user_id() . '_' . $id;
	$before = social_profile( $id );
	$stamp = social_stamp( $id, 'editor', $before );
	if ( ! is_string( $session ) || ! wp_is_uuid( $session ) || ! is_string( $nonce ) ) { return; }
	$key = 'llq_preview_social_' . get_current_user_id() . '_' . $id . '_' . $session;
	if ( ! hash_equals( $stamp, $nonce ) && ! hash_equals( $stamp, (string) get_transient( $key ) ) ) {
		set_transient( $notice, '其他窗口已更改分享资料，已保留较新内容，请刷新。', 120 );
		return;
	}
	$next = social_clean_profile( $input );
	if ( is_wp_error( $next ) ) {
		set_transient( $notice, $next->get_error_message() . ' 本组资料未保存。', 120 );
		return;
	}
	if ( $before !== $next ) {
		if ( $next ) { update_post_meta( $id, meta_key( 'social' ), wp_slash( $next ), $before ?: '' ); }
		else { delete_post_meta( $id, meta_key( 'social' ), wp_slash( $before ) ); }
		if ( $next !== social_profile( $id ) ) {
			set_transient( $notice, '分享资料未确认保存，请刷新后核对。', 120 );
			return;
		}
		set_transient( $key, social_stamp( $id, 'editor', $next ), HOUR_IN_SECONDS );
	}
	delete_transient( $notice );
}

function social_picker( string $field, int $id, string $label ): void {
	$full = $id && current_user_can( 'read_post', $id ) ? social_media_url( $id ) : '';
	?>
	<div class="llq-pick" data-picker data-url="<?php echo esc_url( $full ); ?>">
		<input type="hidden" name="<?php echo esc_attr( $field ); ?>" value="<?php echo (int) $id; ?>">
		<img alt="" <?php if ( $full ) : ?>src="<?php echo esc_url( $full ); ?>"<?php else : ?>hidden<?php endif; ?>>
		<div><strong><?php echo esc_html( $label ); ?></strong>
			<?php if ( $id && ! $full ) : ?><span>原图不可用，请重新选择</span><?php endif; ?>
			<div><button type="button" class="button" data-pick <?php disabled( ! current_user_can( 'upload_files' ) ); ?>>选择图片</button>
			<button type="button" class="button-link" data-remove <?php if ( ! $id ) { echo 'hidden'; } ?>>移除</button></div>
		</div>
	</div>
	<?php
}

function render_social_editor( int $id ): void {
	$profile = social_profile( $id );
	$defaults = social_defaults( $id );
	$notice = 'local_seo_invalid_social_' . get_current_user_id() . '_' . $id;
	$settings = social_preferences();
	$feature = $id ? social_media_url( (int) get_post_thumbnail_id( $id ) ) : '';
	$global = social_media_url( (int) ( $settings['image'] ?? 0 ) );
	if ( ! $global && is_homepage_id( $id ) ) { $global = social_media_url( (int) get_option( 'site_icon' ) ); }
	$policy = ! empty( $profile['noimageindex'] ) ? 'noimageindex' : ( ! empty( $profile['omit'] ) ? 'omit' : 'include' );
	if ( $id && get_transient( $notice ) ) { workspace_message( (string) get_transient( $notice ), 'error' ); }
	?>
	<div class="llq-social" data-social data-inherit-title="<?php echo esc_attr( $defaults['title'] ); ?>" data-inherit-description="<?php echo esc_attr( $defaults['description'] ); ?>" data-feature="<?php echo esc_url( $feature ); ?>" data-global="<?php echo esc_url( $global ); ?>">
		<?php if ( $id ) : ?>
			<input type="hidden" name="llq_social[_stamp]" value="<?php echo esc_attr( social_stamp( $id, 'editor', $profile ) ); ?>">
			<input type="hidden" name="llq_social[_editor]" value="<?php echo esc_attr( wp_generate_uuid4() ); ?>">
		<?php endif; ?>
		<div class="llq-social-top">
			<strong>分享预览</strong>
			<div class="llq-social-switch" role="group" aria-label="选择分享格式">
				<?php foreach ( social_formats() as $key => $label ) : ?>
					<button type="button" data-show="<?php echo esc_attr( $key ); ?>" aria-pressed="<?php echo 'og' === $key ? 'true' : 'false'; ?>"><?php echo esc_html( $label ); ?></button>
				<?php endforeach; ?>
			</div>
		</div>
		<?php foreach ( social_formats() as $key => $label ) :
			$row = $profile[$key] ?? array();
			$name = 'llq_social[' . $key . ']';
			$route = social_route( $key, $id );
			$active = social_enabled( $id, $key );
			$registered = in_array( $label, seo_card_settings( $id )['formats'] ?? array(), true );
			$status = 'local' !== $route ? ( 'unknown' === $route ? '分工未确认' : '其他组件负责' ) : ( $active ? '本页已授权输出' : ( $registered ? '已暂停 · 请复检后确认' : '仅预览 · 尚未授权' ) );
			$image = social_media_url( social_image_id( $id, $key ) );
			?>
			<div class="llq-social-layout" data-format="<?php echo esc_attr( $key ); ?>">
				<div>
					<small><?php echo esc_html( $label . ' · ' . $status ); ?></small>
					<details class="llq-social-copy" <?php echo ! empty( $row['title'] ) || ! empty( $row['description'] ) ? 'open' : ''; ?>>
						<summary><span data-auto-social>分享文字</span></summary>
						<label>分享标题<input type="text" class="widefat" data-copy="title" name="<?php echo esc_attr( $name ); ?>[title]" maxlength="180" placeholder="<?php echo esc_attr( $defaults['title'] ?: '沿用搜索标题' ); ?>" value="<?php echo esc_attr( $row['title'] ?? '' ); ?>"></label>
						<label>分享描述<textarea class="widefat" rows="3" data-copy="description" name="<?php echo esc_attr( $name ); ?>[description]" maxlength="500" placeholder="<?php echo esc_attr( $defaults['description'] ?: '沿用页面描述' ); ?>"><?php echo esc_textarea( $row['description'] ?? '' ); ?></textarea></label>
						<button type="button" class="button-link" data-follow-search hidden>恢复跟随搜索预览</button>
						<button type="button" class="button-link" data-undo-follow hidden>撤销</button>
					</details>
					<?php social_picker( $name . '[image]', (int) ( $row['image'] ?? 0 ), '本格式专用图片' ); ?>
				</div>
				<div>
					<div class="llq-social-example">
						<img alt="" <?php if ( $image ) : ?>src="<?php echo esc_url( $image ); ?>"<?php else : ?>hidden<?php endif; ?>>
						<div><small><?php echo esc_html( wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ); ?></small>
						<strong data-preview="title"><?php echo esc_html( $row['title'] ?? $defaults['title'] ); ?></strong>
						<span data-preview="description"><?php echo esc_html( $row['description'] ?? $defaults['description'] ); ?></span></div>
					</div>
					<small data-source></small>
				</div>
			</div>
		<?php endforeach; ?>
		<p>未自定义的文字沿用搜索预览。首次开启请先复检并确认分工。</p>
		<?php if ( current_user_can( 'manage_options' ) && ( ! $id || route_public_post( $id ) ) ) : ?>
			<a href="<?php echo esc_url( inspection_url( array( 'ids' => $id ) ) ); ?>" target="_blank" rel="noopener">复检已保存页面与输出分工 ↗</a>
		<?php endif; ?>
		<div data-primary><?php social_picker( 'llq_social[primary]', (int) ( $profile['primary'] ?? 0 ), '本页代表图（不替换特色图）' ); ?></div>
		<label>图片收录<select name="llq_social[policy]">
			<?php foreach ( array( 'include' => '按站点设置纳入图片地图', 'omit' => '仅排除本页图片地图条目', 'noimageindex' => '排除本页图片地图并建议不索引图片' ) as $key => $label ) : ?>
			<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $policy, $key ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select></label>
		<p><?php echo esc_html( owns_output( 'robots', $id ) ? '最后一项添加 noimageindex，不改变页面本身的索引设置。' : 'Robots 由其他组件负责。本插件只排除地图条目，请到负责组件设置 noimageindex。' ); ?></p>
	</div>
	<?php
}

function social_form( string $scope, array $data, string $message ): void {
	echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post" data-llq-confirm="' . esc_attr( $message ) . '">';
	echo '<input type="hidden" name="action" value="llq_social_save"><input type="hidden" name="scope" value="' . esc_attr( $scope ) . '">';
	echo '<input type="hidden" name="stamp" value="' . esc_attr( social_stamp( 0, $scope, $data ) ) . '">';
	wp_nonce_field( 'llq_social_' . $scope, '_llq_social_' . $scope, false );
}

function social_settings_submit(): void {
	if ( 'POST' !== request_http_method() || ! current_user_can( 'manage_options' ) ) { wp_die( '无权限。', '', array( 'response' => 403 ) ); }
	$scope = sanitize_text_field( wp_unslash( $_POST['scope'] ?? '' ) );
	$options = array( 'defaults' => 'llq_social', 'home' => 'llq_social_home', 'map' => 'llq_image_map' );
	if ( ! isset( $options[$scope] ) ) { wp_die( '请核对操作。', '', array( 'response' => 400 ) ); }
	check_admin_referer( 'llq_social_' . $scope, '_llq_social_' . $scope );
	confirm_write( 'map' === $scope ? '调整本站图片地图？' : '保存分享图片与分工设置？', admin_url( 'admin.php?page=local-search-seo-settings' . ( 'map' === $scope ? '#llq-sitemap-status' : '#llq-social' ) ), wp_unslash( $_POST ) );
	$option = $options[$scope];
	$before = (array) get_option( $option, array() );
	if ( ! hash_equals( social_stamp( 0, $scope, $before ), maintenance_input( $_POST, 'stamp' ) ) ) {
		wp_die( '设置已变化，请刷新后重试。', '', array( 'response' => 409 ) );
	}
	$next = $before;
	if ( 'home' === $scope ) {
		if ( 'posts' !== get_option( 'show_on_front' ) ) { wp_die( '请到静态首页编辑。', '', array( 'response' => 409 ) ); }
		$next = social_clean_profile( (array) filter_var( wp_unslash( $_POST['llq_social'] ?? array() ), FILTER_VALIDATE_REGEXP, REQUEST_FIELDS ) );
	} elseif ( 'map' === $scope ) {
		$choice = maintenance_input( $_POST, 'images' );
		if ( ! in_array( $choice, array( 'on', 'off' ), true ) ) { wp_die( '请确认图片地图状态。', '', array( 'response' => 400 ) ); }
		if ( 'on' === $choice && ( output_seo_provider() || ! get_option( 'blog_public' ) || ! wp_sitemaps_get_server()->sitemaps_enabled() || ! wp_sitemaps_get_server()->registry->get_provider( 'posts' ) ) ) {
			wp_die( '请先核对核心地图和负责插件。', '', array( 'response' => 409 ) );
		}
		$next = array( 'enabled' => 'on' === $choice );
	} else {
		foreach ( social_formats() as $key => $label ) {
			$choice = maintenance_input( $_POST, $key );
			if ( ! in_array( $choice, array( 'review', 'external' ), true ) ) { wp_die( '请选择分享分工。', '', array( 'response' => 400 ) ); }
			if ( ( 'external' === $choice ) !== ! empty( $before['external'][$key] ) ) {
				$next['revision'][$key] = wp_generate_uuid4();
				$next['external'][$key] = 'external' === $choice;
			}
		}
		$image = social_image_input( isset( $_POST['image'] ) ? filter_var( wp_unslash( $_POST['image'] ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^(?:0|[1-9]\d{0,17})?$/D' ) ) ) : null );
		if ( is_wp_error( $image ) ) { $next = $image; }
		else { $next['image'] = $image; }
	}
	if ( is_wp_error( $next ) ) { wp_die( esc_html( $next->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) ); }
	if ( $before !== $next && ! update_option( $option, $next, false ) ) { wp_die( '保存未确认，请刷新。', '', array( 'response' => 409 ) ); }
	wp_safe_redirect( admin_url( 'admin.php?page=local-search-seo-settings&llq_saved=' . $scope . ( 'map' === $scope ? '#llq-sitemap-status' : '#llq-social' ) ), 303 );
	exit;
}

function render_social_settings(): void {
	$settings = social_preferences();
	echo '<h2>分享图片与分工</h2>';
	if ( in_array( query_value( 'llq_saved' ), array( 'defaults', 'home' ), true ) ) { workspace_message( '已保存，请复检公开页面。' ); }
	social_form( 'defaults', $settings, '默认图片影响未指定图片的已授权页面。交给其他组件会停用本格式，切回后需要逐页重新确认。' );
	foreach ( social_formats() as $key => $name ) {
		echo '<p><label>' . esc_html( $name ) . ' <select name="' . esc_attr( $key ) . '"><option value="review">本站按页复检后确认</option><option value="external" ' . selected( ! empty( $settings['external'][$key] ), true, false ) . '>交给其他组件</option></select></label></p>';
	}
	echo '<p>更改分工后原授权失效。检测到其他已启用的主 SEO 插件时，凌凌漆暂停分享输出。</p>';
	if ( output_seo_provider() ) { echo '<p><strong>当前已暂停 · ' . esc_html( output_seo_provider() ) . '</strong></p>'; }
	echo '<p>保存分工不会自动开启标签。请逐页核对标签与分享图，再确认补齐缺失组。 <a href="' . esc_url( inspection_url() . '#llq-share-batch' ) . '">批量检查分享标签</a></p>';
	social_picker( 'image', (int) ( $settings['image'] ?? 0 ), '全站默认分享图片' );
	echo '<p>选图顺序为专用图、页面代表图、特色图、全站默认图，首页还可使用站点图标。</p>';
	echo '<button type="submit" class="button button-primary">保存分享分工</button></form>';
	if ( 'page' === get_option( 'show_on_front' ) ) {
		$link = get_edit_post_link( (int) get_option( 'page_on_front' ), 'raw' );
		if ( $link ) { echo '<p><a href="' . esc_url( add_query_arg( 'llq_panel', 'social', $link ) ) . '">编辑静态首页分享卡片</a></p>'; }
	} else {
		echo '<details><summary>最新文章首页的分享资料</summary>';
		social_form( 'home', social_profile( 0 ), '保存首页分享资料和图片收录选择？' );
		render_social_editor( 0 );
		echo '<button class="button button-primary">保存首页分享资料</button></form></details>';
	}
}
