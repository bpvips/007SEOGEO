<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function archive_policy_labels(): array {
	return array( 'authors' => '作者归档', 'dates' => '日期归档', 'search' => '站内搜索结果', 'attachments' => '媒体附件详情页' );
}

function archive_policy_active( string $type ): bool {
	$policy = (array) get_option( 'llq_index_policy', array() );
	return ! empty( $policy[$type] ) && owns_output( 'robots', 0 );
}

function register_index_policy(): void {
	add_filter( 'wp_sitemaps_add_provider', static function ( $provider, $name ) {
		return 'users' === $name && archive_policy_active( 'authors' ) ? false : $provider;
	}, 20, 2 );
	add_filter( 'wp_robots', __NAMESPACE__ . '\apply_index_policy', 110 );
	add_action( 'admin_post_llq_index_policy', __NAMESPACE__ . '\save_index_policy' );
}

function apply_index_policy( array $robots ): array {
	if ( is_admin() || is_feed() || is_preview() || is_embed() || is_404() ) { return $robots; }
	$archive = is_search() ? 'search' : ( is_author() ? 'authors' : ( is_date() ? 'dates' : ( is_attachment() ? 'attachments' : '' ) ) );
	if ( $archive ) { return archive_policy_active( $archive ) ? request_noindex( $robots ) : $robots; }
	if ( ! is_singular() ) { return $robots; }
	$id = get_queried_object_id();
	if ( ! $id || ! route_public_post( $id ) || ! owns_output( 'robots', $id ) ) { return $robots; }
	$options = post_robot_values( $id );
	if ( ! empty( $options['nofollow'] ) ) { unset( $robots['follow'] ); $robots['nofollow'] = true; }
	if ( ! empty( $options['nosnippet'] ) ) {
		unset( $robots['max-snippet'], $robots['max-video-preview'] );
		$robots['nosnippet'] = true;
	}
	if ( empty( $robots['nosnippet'] ) ) {
		foreach ( array( 'max-snippet', 'max-video-preview' ) as $key ) {
			if ( isset( $options[$key] ) ) { $robots[$key] = (string) $options[$key]; }
		}
	}
	if ( ! empty( $robots['noimageindex'] ) ) { unset( $robots['max-image-preview'] ); }
	elseif ( isset( $options['max-image-preview'] ) ) { $robots['max-image-preview'] = $options['max-image-preview']; }
	return $robots;
}

function clean_robot_options( array $input ) {
	$out = array();
	foreach ( array( 'nofollow', 'nosnippet' ) as $flag ) {
		if ( '1' === ( $input[$flag] ?? '' ) ) { $out[$flag] = '1'; }
	}
	foreach ( array( 'max-snippet', 'max-video-preview' ) as $key ) {
		$value = $input[$key] ?? '';
		if ( '' === $value ) { continue; }
		if ( ! is_string( $value ) || ! preg_match( '/^(?:-1|0|[1-9]\d{0,5})$/D', $value ) ) { return null; }
		$out[$key] = $value;
	}
	$image = $input['max-image-preview'] ?? '';
	if ( '' !== $image ) {
		if ( ! in_array( $image, array( 'none', 'standard', 'large' ), true ) ) { return null; }
		$out['max-image-preview'] = $image;
	}
	return $out;
}

function post_robot_values( int $id ): array {
	return clean_robot_options( (array) get_post_meta( $id, meta_key( 'directives' ), true ) ) ?? array();
}

function save_robot_controls( int $id, array $input ): void {
	$notice = 'local_seo_invalid_robot_' . get_current_user_id() . '_' . $id;
	$old = post_robot_values( $id );
	$new = clean_robot_options( $input );
	if ( $old === $new ) { return; }
	$session = $input['session'] ?? '';
	if ( ! is_string( $session ) || ! wp_is_uuid( $session ) ) { return; }
	$marker = 'llq_preview_robot_' . get_current_user_id() . '_' . $id . '_' . $session;
	$stamp = social_stamp( $id, 'robots', $old );
	if ( null === $new || ! isset( $input['max-snippet'], $input['max-video-preview'], $input['max-image-preview'] )
		|| ( $stamp !== ( $input['stamp'] ?? '' ) && $stamp !== get_transient( $marker ) ) ) {
		set_transient( $notice, '格式无效或其他窗口已保存。高级指令保留原值，请刷新核对。', 120 );
		return;
	}
	if ( $new ) { update_post_meta( $id, meta_key( 'directives' ), $new, $old ?: '' ); }
	else { delete_post_meta( $id, meta_key( 'directives' ), $old ); }
	if ( post_robot_values( $id ) !== $new ) { set_transient( $notice, '高级指令未确认保存。', 120 ); return; }
	set_transient( $marker, social_stamp( $id, 'robots', $new ), HOUR_IN_SECONDS );
	delete_transient( $notice );
	if ( ! owns_output( 'robots', $id ) ) { set_transient( $notice . '_local', true, 120 ); }
}

function render_robot_controls( int $id ): void {
	$values = post_robot_values( $id );
	$local = owns_output( 'robots', $id );
	$key = 'local_seo_invalid_robot_' . get_current_user_id() . '_' . $id . '_local';
	if ( get_transient( $key ) ) {
		delete_transient( $key );
		if ( ! $local ) { workspace_message( '高级 Robots 设置已保存，本站插件不输出这些指令。请核对实际负责组件。', 'warning' ); }
	}
	$notice = get_transient( 'local_seo_invalid_robot_' . get_current_user_id() . '_' . $id );
	if ( $notice ) { workspace_message( (string) $notice, 'error' ); }
	?>
	<details class="llq-editor-group"><summary>链接跟随与摘要预览<?php routing_badge( $local ); ?></summary>
	<p>默认沿用原设置。图片索引在「分享与图片」中管理。<?php if ( ! $local ) { echo '本站插件仅保存设置。'; routing_settings_link(); } ?></p>
	<input type="hidden" name="llq_directives[stamp]" value="<?php echo esc_attr( social_stamp( $id, 'robots', $values ) ); ?>">
	<input type="hidden" name="llq_directives[session]" value="<?php echo esc_attr( wp_generate_uuid4() ); ?>">
	<?php foreach ( array( 'nofollow' => '建议不跟随本页链接', 'nosnippet' => '不显示文字摘要及视频预览（优先于下方长度）' ) as $key => $label ) : ?>
	<p><label><input type="checkbox" name="llq_directives[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $values[$key] ) ); ?>> <?php echo esc_html( $label ); ?></label></p>
	<?php endforeach; ?>
	<p><label>图片预览 <select name="llq_directives[max-image-preview]">
	<?php foreach ( array( '' => '沿用默认', 'none' => '不展示', 'standard' => '标准', 'large' => '大图' ) as $key => $label ) : ?>
		<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $values['max-image-preview'] ?? '', $key ); ?>><?php echo esc_html( $label ); ?></option>
	<?php endforeach; ?>
	</select></label></p>
	<?php foreach ( array( 'max-snippet' => '摘要上限（字符）', 'max-video-preview' => '视频预览上限（秒）' ) as $key => $label ) : ?>
	<p><label><?php echo esc_html( $label ); ?><input type="number" min="-1" max="999999" name="llq_directives[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $values[$key] ?? '' ); ?>" placeholder="留空沿用"></label></p>
	<?php endforeach; ?>
	<p>0 表示不展示，-1 表示不设上限。请在保存后复检。</p></details>
	<?php
}

function render_archive_policy(): void {
	$options = (array) get_option( 'llq_index_policy', array() );
	echo '<h2>归档与附件收录</h2>';
	$local = owns_output( 'robots', 0 );
	if ( maintenance_input( $_GET, 'llq_saved' ) === 'index' ) {
		workspace_message( $local ? '收录建议已保存，请复检对应网址。' : '归档设置已保存，本站插件不输出这些指令，也不会据此移除作者地图。', $local ? 'success' : 'warning' );
	}
	echo '<p>保留 WordPress 默认行为，或对所选页面建议不索引。不会阻止访问，也不改变原始媒体文件。已跳转的附件页不会新增标签。</p>';
	if ( ! $local ) { echo '<p>本站未负责归档收录指令。'; routing_settings_link(); echo '</p>'; }
	echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post" data-llq-confirm="' . esc_attr( $local ? '调整整类页面的索引指令？禁止作者归档索引时也会移除核心作者子地图。' : '仅保存到本站插件，不改变当前公开指令。继续吗？' ) . '">';
	wp_nonce_field( 'llq_index_policy', '_llq_index_nonce', false );
	echo '<input type="hidden" name="action" value="llq_index_policy"><input type="hidden" name="stamp" value="' . esc_attr( social_stamp( 0, 'index', $options ) ) . '">';
	foreach ( archive_policy_labels() as $key => $label ) {
		echo '<p><label>' . esc_html( $label ) . ' <select name="' . esc_attr( $key ) . '"><option value="inherit">沿用原设置</option><option value="exclude" ' . selected( ! empty( $options[$key] ), true, false ) . '>建议不索引</option></select></label>'; routing_badge( $local ); echo '</p>';
	}
	echo '<p>搜索结果通常已有 WordPress 的不索引指令。沿用原设置不会强制索引。</p><button class="button button-primary">保存归档设置</button></form>';
}

function save_index_policy(): void {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_die( '无权限。', '', array( 'response' => 403 ) ); }
	check_admin_referer( 'llq_index_policy', '_llq_index_nonce' );
	confirm_write( '保存整类归档和附件索引设置？', admin_url( 'admin.php?page=local-search-seo-settings#llq-archive-policy' ) );
	$current = (array) get_option( 'llq_index_policy', array() );
	if ( ! hash_equals( social_stamp( 0, 'index', $current ), maintenance_input( $_POST, 'stamp' ) ) ) { wp_die( '设置已变化，请刷新。', '', array( 'response' => 409 ) ); }
	$next = array();
	foreach ( archive_policy_labels() as $field => $label ) {
		$value = maintenance_input( $_POST, $field );
		if ( ! in_array( $value, array( 'inherit', 'exclude' ), true ) ) { wp_die( '请核对选项。', '', array( 'response' => 400 ) ); }
		if ( 'exclude' === $value ) { $next[$field] = true; }
	}
	if ( $current !== $next && ! update_option( 'llq_index_policy', $next, false ) ) { wp_die( '未确认保存。', '', array( 'response' => 409 ) ); }
	wp_safe_redirect( admin_url( 'admin.php?page=local-search-seo-settings&llq_saved=index#llq-archive-policy' ), 303 );
	exit;
}
