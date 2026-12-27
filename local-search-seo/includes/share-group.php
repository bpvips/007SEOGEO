<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/share-batch.php';

function share_group_items( array $items ): array {
	$pages = array();
	foreach ( $items as $row ) {
		if ( empty( $row['standard'] ) || empty( $row['observed_html'] ) || ! empty( $row['needs_recheck'] )
			|| empty( $row['sample_stamp'] ) || empty( $row['input_signature'] ) || $row['time'] <= time() - HOUR_IN_SECONDS ) { continue; }
		$id = (int) $row['id'];
		$url = $id ? get_permalink( $id ) : home_url( '/' );
		if ( ( $id && ! bulk_eligible( $id ) ) || $row['chain'] !== array( $url ) ) { continue; }
		$pages[$id] = $row;
	}
	return count( $pages ) <= 3 ? $pages : array();
}

function share_group_ticket( array $pages ): string {
	return wp_hash( serialize( array_map( static function ( $page ) { return share_ticket( $page, array() ); }, $pages ) ) );
}

function share_group_form( string $token, string $stage ): void {
	echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post" data-llq-loading="正在逐页验证…">';
	wp_nonce_field( 'llq_share_group', '_llq_group_nonce', false );
	echo '<input type="hidden" name="action" value="llq_share_group"><input type="hidden" name="stage" value="' . esc_attr( $stage ) . '"><input type="hidden" name="ticket" value="' . esc_attr( $token ) . '">';
}

function render_share_group( array $items ): void {
	$pages = share_group_items( $items );
	$key = 'llq_preview_group_' . get_current_user_id();
	$token = query_value( 'share_group' );
	$data = $token ? get_transient( $key ) : false;
	if ( $token && ( ! is_array( $data ) || $data['token'] !== $token ) ) { workspace_message( '本次预览或结果已失效，请刷新复检。' ); }
	elseif ( $data ) {
		$preview = ! empty( $data['values'] );
		echo '<section class="llq-panel"><h2>' . ( $preview ? '分享标签预览' : '逐页核对结果' ) . '</h2>';
		if ( $preview ) {
			if ( ! hash_equals( $data['ticket'], share_group_ticket( $pages ) ) ) { echo '<p>样本已变化，请重新复检。</p></section>'; return; }
			echo '<p>仅补充勾选页面中整组缺失的标签。预览有效期 10 分钟，确认后逐页验证，失败的页面单独回退。</p>';
			share_group_form( $token, 'apply' );
		}
		foreach ( $data['messages'] as $id => $message ) {
			if ( $id && ! bulk_eligible( $id ) ) { continue; }
			echo '<p><strong>' . esc_html( $id ? '#' . $id . ' ' . get_the_title( $id ) : '首页' ) . '</strong> · ' . esc_html( $message ) . '</p>';
			foreach ( $data['values'][$id] ?? array() as $name => $tags ) {
				echo '<label><input type="checkbox" name="formats[' . (int) $id . '][]" value="' . esc_attr( $name ) . '"> ' . esc_html( $name ) . '</label><ul>';
				foreach ( $tags as $field => $value ) { echo '<li>' . esc_html( $field . ' · ' . $value ) . '</li>'; }
				echo '</ul>';
			}
		}
		if ( $preview ) { echo '<button class="button button-primary">确认开启所选分享标签</button> <a href="' . esc_url( inspection_url() ) . '">取消</a></form>'; }
		else { echo '<p>仅核对本次渲染，访客缓存另行确认。可在各页的「分享卡片」停用。</p>'; }
		echo '</section>';
		if ( $preview ) { return; }
	}
	if ( count( $pages ) < 2 || output_seo_provider() ) { return; }
	echo '<div class="llq-share-selected">';
	share_group_form( share_group_ticket( $pages ), 'check' );
	echo '<button class="button-link">预览分享标签（' . count( $pages ) . ' 页）</button></form></div>';
}

function share_group_submit(): void {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== request_http_method() ) { wp_die( '无权限。', '', array( 'response' => 403 ) ); }
	check_admin_referer( 'llq_share_group', '_llq_group_nonce' );
	$pages = share_group_items( output_recent_report() );
	$stage = maintenance_input( $_POST, 'stage' );
	$input = maintenance_input( $_POST, 'ticket' );
	$key = 'llq_preview_group_' . get_current_user_id();
	$ticket = share_group_ticket( $pages );
	$messages = $values = array();
	$reject = static function () { wp_die( '请重新复检 2–3 个标准页面并勾选可用的分享组。', '', array( 'response' => 409, 'back_link' => true ) ); };
	if ( count( $pages ) < 2 || output_seo_provider() ) { $reject(); }
	if ( 'check' === $stage && hash_equals( $ticket, $input ) ) {
		foreach ( $pages as $id => $page ) {
			$probe = share_render_probe( $id );
			$available = seo_card_candidates( $probe );
			foreach ( array_keys( $available ) as $name ) {
				if ( array() !== ( $page['fields'][$name] ?? null ) ) { unset( $available[$name] ); }
			}
			if ( $available ) { $values[$id] = $available; }
			$why = '';
			if ( ! isset( $available['Open Graph'] ) && empty( $probe['fields']['Open Graph'] ) && empty( $page['fields']['Open Graph'] ) && 'local' === social_route( 'og', $id ) && ! social_image_id( $id, 'og' ) ) {
				$why = '如需 Open Graph，请先选择公开分享图或默认图片。';
			}
			$messages[$id] = $available ? '已验证本次渲染，可选以下标签。' . $why :
				( $probe ? '未找到可安全补充的组，请核对已有标签、分工、分享图和规范地址。' : '未确认本次渲染，请核对缓存、请求头及访问状态。' );
		}
	} elseif ( 'apply' === $stage ) {
		$p = get_transient( $key );
		$chosen = filter_var( wp_unslash( $_POST['formats'] ?? array() ), FILTER_VALIDATE_REGEXP, REQUEST_FORMATS );
		if ( empty( $p['values'] ) || ! hash_equals( $p['token'], $input ) || ! hash_equals( $p['ticket'], $ticket ) || ! is_array( $chosen ) || ! $chosen ) { $reject(); }
		$selected = array();
		foreach ( $chosen as $id => $names ) {
			if ( empty( $p['values'][$id] ) || ! is_array( $names ) || ! $names || count( $names ) > 2 ) { $reject(); }
			$selected[$id] = array_intersect_key( $p['values'][$id], array_flip( array_filter( $names, 'is_string' ) ) );
			if ( count( $selected[$id] ) !== count( $names ) ) { $reject(); }
		}
		if ( ! delete_transient( $key ) ) { $reject(); }
		$until = microtime( true ) + 12;
		foreach ( $pages as $id => $page ) {
			if ( empty( $selected[$id] ) ) { $messages[$id] = '未选择，已跳过。'; continue; }
			if ( microtime( true ) > $until ) { $messages[$id] = '已达本轮时间上限，请单页重新核对。'; continue; }
			$result = share_commit_verified( $id, $page, $selected[$id], share_ticket( $page, array() ) );
			$messages[$id] = $result['message'];
		}
		if ( microtime( true ) < $until ) { inspection_save_report( inspection_collect( array_map( 'strval', array_keys( $pages ) ) ) ); }
	} else { $reject(); }
	$token = wp_generate_uuid4();
	if ( ! set_transient( $key, compact( 'values', 'messages', 'token', 'ticket' ), 10 * MINUTE_IN_SECONDS ) ) { wp_die( '结果缓存写入失败，请重新复检确认实际状态。' ); }
	wp_safe_redirect( inspection_url( array( 'share_group' => $token ) ), 303 );
	exit;
}
