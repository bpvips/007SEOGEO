<?php
namespace LocalSearchSEO;
defined( 'ABSPATH' ) || exit;

function team_roles(): array {
	$available = array();
	foreach ( wp_roles()->roles as $key => $role ) {
		$caps = $role['capabilities'];
		if ( ! empty( $caps['edit_posts'] ) && empty( $caps['manage_options'] ) ) { $available[$key] = translate_user_role( $role['name'] ); }
	}
	return $available;
}

function render_team_options(): void {
	$selected = (array) get_option( 'llq_report_roles', array() );
	echo '<section class="llq-panel" data-llq-tab-panel="profile" id="llq-report-roles"><h2>团队只读摘要</h2><p>为指定角色在 WordPress 仪表盘显示站内检查进度和时间。不会授予全站扫描、修改配置或批量写入权限。</p>';
	if ( query_has_marker( 'team_saved' ) ) { workspace_message( '只读摘要权限已保存。', 'success' ); }
	echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post" data-llq-confirm="确认更新团队只读摘要的可见范围？">';
	wp_nonce_field( 'llq_team', '_llq_team_nonce', false );
	echo '<input type="hidden" name="action" value="llq_team"><input type="hidden" name="stamp" value="' . esc_attr( wp_hash( serialize( $selected ) ) ) . '">';
	foreach ( team_roles() as $key => $name ) {
		echo '<p><label><input type="checkbox" name="roles[]" value="' . esc_attr( $key ) . '" ' . checked( in_array( $key, $selected, true ), true, false ) . '> ' . esc_html( $name ) . '</label></p>';
	}
	echo '<button class="button">保存查看权限</button></form></section>';
}

function save_team_options(): void {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== request_http_method() ) { wp_die( '无权限。', '', array( 'response' => 403 ) ); }
	check_admin_referer( 'llq_team', '_llq_team_nonce' );
	$old = (array) get_option( 'llq_report_roles', array() );
	$roles = filter_var( wp_unslash( $_POST['roles'] ?? array() ), FILTER_VALIDATE_REGEXP, REQUEST_KEYS );
	// Only a genuinely empty selection may clear all existing viewers.
	if ( ! is_array( $roles ) || array_filter( $roles, 'is_string' ) !== $roles ) {
		wp_die( '角色格式无效，请刷新后重新选择。', '', array( 'response' => 409 ) );
	}
	$roles = array_map( 'sanitize_key', $roles );
	if ( array_diff( $roles, array_keys( team_roles() ) ) || ! hash_equals( wp_hash( serialize( $old ) ), maintenance_input( $_POST, 'stamp' ) ) ) {
		wp_die( '角色无效或配置已变化。', '', array( 'response' => 409 ) );
	}
	confirm_write( '确认修改只读摘要的可见角色？', admin_url( 'admin.php?page=local-search-seo-settings#llq-report-roles' ), wp_unslash( $_POST ) );
	$roles = array_values( array_unique( $roles ) );
	if ( $old !== $roles && ! update_option( 'llq_report_roles', $roles, false ) ) { wp_die( '未能保存角色设置。' ); }
	wp_safe_redirect( admin_url( 'admin.php?page=local-search-seo-settings&team_saved=1#llq-report-roles' ), 303 );
	exit;
}

function team_dashboard(): void {
	$roles = (array) get_option( 'llq_report_roles', array() );
	if ( ! $roles || ! current_user_can( 'edit_posts' ) || ! array_intersect( wp_get_current_user()->roles, $roles, array_keys( team_roles() ) ) ) { return; }
	wp_add_dashboard_widget( 'llq_readonly_summary', '凌凌漆 SEO · 只读摘要', static function () {
		$s = audit_state();
		$label = $s['run'] ? '正在检查' : ( ! $s['snapshot'] ? '尚未检查' : ( $s['pending'] || $s['stale'] ? '需要重新核对' : '基础检查完成' ) );
		echo '<p><strong>' . esc_html( $label ) . '</strong>　' . (int) $s['processed'] . ' / ' . (int) $s['total'] . ' 页</p>';
		if ( $s['updated'] ) { echo '<p>上次更新　' . esc_html( wp_date( 'Y-m-d H:i', $s['updated'] ) ) . '</p>'; }
		echo '<p>从有权编辑的文章或页面列表查看该页 SEO 和 GEO 指示灯。此处不表示搜索平台已收录。</p>';
	} );
}
