<?php
namespace LocalSearchSEO;
defined( 'ABSPATH' ) || exit;

function site_tag_names(): array {
	return array( 'baidu-site-verification' => '百度搜索资源平台', 'google-site-verification' => 'Google Search Console', 'msvalidate.01' => 'Bing 网站管理员' );
}

function print_site_tags(): void {
	if ( ! is_front_page() || is_paged() || is_preview() || is_feed() || is_embed() || (int) get_query_var( 'page' ) > 1 || ( is_singular() && post_password_required() ) ) { return; }
	$values = (array) get_option( 'llq_site_tags', array() );
	foreach ( array_intersect_key( $values, site_tag_names() ) as $name => $value ) {
		if ( is_string( $value ) && preg_match( '/^[A-Za-z0-9._:+\/=-]{1,256}$/D', $value ) ) {
			echo '<meta data-llq-site="1" name="' . esc_attr( $name ) . '" content="' . esc_attr( $value ) . '">' . "\n";
		}
	}
}

function site_tag_sample( \DOMXPath $doc ): array {
	$found = array();
	foreach ( $doc->query( '//head/meta[@name]' ) as $entry ) {
		$name = strtolower( trim( $entry->getAttribute( 'name' ) ) );
		if ( isset( site_tag_names()[$name] ) ) {
			$found[$name][] = array( 'value' => $entry->getAttribute( 'content' ), 'own' => '1' === $entry->getAttribute( 'data-llq-site' ) );
		}
	}
	return $found;
}

function site_tag_submit(): void {
	if ( ! current_user_can( 'manage_options' ) || 'post' !== sanitize_key( wp_unslashrequest_http_method() ) ) { wp_die( '无权限。', '', array( 'response' => 403 ) ); }
	check_admin_referer( 'llq_site_tags', '_llq_site_nonce' );
	$old = (array) get_option( 'llq_site_tags', array() );
	$home = 'page' === get_option( 'show_on_front' ) ? absint( get_option( 'page_on_front' ) ) : 0;
	$url = admin_url( 'admin.php?page=local-search-seo-settings#llq-site-tags' );
	$submit = maintenance_input( $_POST, 'intent' );
	$abort = static function ( $error ) { wp_die( esc_html( $error ), '', array( 'response' => 409, 'back_link' => true ) ); };
	if ( ! hash_equals( wp_hash( serialize( array( $old, $home ) ) ), maintenance_input( $_POST, 'stamp' ) ) ) { $abort( '首页或设置已变动，请刷新。' ); }
	$updates = $old;
	if ( 'save' === $submit ) {
		$tags = filter_var( wp_unslash( $_POST['tags'] ?? array() ), FILTER_VALIDATE_REGEXP, REQUEST_FIELDS );
		foreach ( site_tag_names() as $name => $label ) {
			if ( ! is_string( $tags[$name] ?? null ) ) { $abort( '字段不完整。' ); }
			$value = trim( $tags[$name] );
			if ( '' === $value ) { unset( $updates[$name] ); continue; }
			if ( ! preg_match( '/^[A-Za-z0-9._:+\/=-]{1,256}$/D', $value ) ) { $abort( $label . ' 仅填写公开 meta 标签的 content 值。' ); }
			$updates[$name] = $value;
		}
		confirm_write( '在公开首页添加或移除站点验证标签？仅使用自己平台账户生成的公开验证值。', $url, wp_unslash( $_POST ) );
	} elseif ( 'test' !== $submit ) { $abort( '请选择操作。' ); }
	$probe = share_render_probe( $home );
	$stored = array_diff_assoc( $updates, $old );
	$note = '仅核对公开首页标签，不代表平台已认证。';
	if ( $old !== $updates ) {
		if ( $stored && empty( $probe ) ) { $abort( '首页渲染未验证，未新增标签。请核对缓存和访问状态。' ); }
		foreach ( $stored as $name => $value ) {
			foreach ( $probe['site_tags'][$name] ?? array() as $tag ) {
				if ( ! $tag['own'] ) { $abort( '已发现同平台的其他验证标签，未更改。请先核对输出分工。' ); }
			}
		}
		if ( get_option( 'llq_site_tags', array() ) !== $old || ! update_option( 'llq_site_tags', $updates, false ) ) { $abort( '保存未确认，请重新核对。' ); }
		$probe = share_render_probe( $home );
		foreach ( $stored as $name => $value ) {
			if ( ( $probe['site_tags'][$name] ?? array() ) !== array( array( 'value' => $value, 'own' => true ) ) ) {
				if ( get_option( 'llq_site_tags' ) === $updates && update_option( 'llq_site_tags', $old, false ) ) { $abort( '新增后核验未通过，已恢复原设置。' ); }
				$abort( '结果不确定，请立即复核首页设置。' );
			}
		}
		$note = '已保存。' . $note;
	}
	$result = array();
	foreach ( site_tag_names() as $name => $label ) {
		$tags = $probe['site_tags'][$name] ?? array();
		$result[$name] = ! $probe ? '首页渲染未验证' : ( ! $tags ? '未见标签' : ( count( $tags ) > 1 ? '有多个标签，请核对' :
			( ! $tags[0]['own'] ? '已有其他来源' : ( $tags[0]['value'] === ( $updates[$name] ?? '' ) ? '实测一致' : '与保存值不同' ) ) ) );
	}
	set_transient( 'llq_preview_verify_' . get_current_user_id(), array( 'values' => $updates, 'time' => time(), 'note' => $note, 'result' => $result ), HOUR_IN_SECONDS );
	wp_safe_redirect( $url, 303 ); exit;
}

function render_site_tags( int $home ): void {
	$data = (array) get_option( 'llq_site_tags', array() );
	$sample = get_transient( 'llq_preview_verify_' . get_current_user_id() );
	$current = ( $sample['values'] ?? null ) === $data;
	echo '<details id="llq-site-tags" data-llq-tab-panel="home" class="llq-panel"' . ( $data || $current ? ' open' : '' ) . '><summary>站点验证标签（选填）</summary>';
	echo '<p>只填本人平台的 meta 标签 content 值，保存后在首页公开。勿填密码、密钥或他人代码。留空保存会移除对应标签。</p>';
	if ( $current ) { echo '<p role="status">' . esc_html( wp_date( 'm-d H:i', $sample['time'] ) . ' · ' . $sample['note'] ) . '</p>'; }
	echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post" data-llq-confirm="确认验证值来自你自己的平台账户？保存后会在公开首页显示，随后匿名复检。">';
	echo '<input type="hidden" name="_llq_site_nonce" value="' . esc_attr( wp_create_nonce( 'llq_site_tags' ) ) . '">';
	echo '<input type="hidden" name="action" value="llq_site_tags"><input type="hidden" name="stamp" value="' . esc_attr( wp_hash( serialize( array( $data, $home ) ) ) ) . '">';
	foreach ( site_tag_names() as $name => $label ) {
		echo '<p><label>' . esc_html( $label ) . ' <small>' . esc_html( $current ? $sample['result'][$name] : '未复检' ) . '</small><input class="widefat" type="text" autocomplete="off" name="tags[' . esc_attr( $name ) . ']" maxlength="256" value="' . esc_attr( $data[$name] ?? '' ) . '"></label></p>';
	}
	echo '<button class="button button-primary" name="intent" value="save">保存并核对首页</button></form>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	echo '<input type="hidden" name="_llq_site_nonce" value="' . esc_attr( wp_create_nonce( 'llq_site_tags' ) ) . '">';
	echo '<input type="hidden" name="action" value="llq_site_tags"><input type="hidden" name="stamp" value="' . esc_attr( wp_hash( serialize( array( $data, $home ) ) ) ) . '"><button name="intent" value="test" class="button-link">复检已保存的标签</button></form></details>';
}
