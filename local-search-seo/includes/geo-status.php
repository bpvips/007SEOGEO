<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** 只接受当前管理员最近一次、内容与配置仍匹配的标准页面样本。 */
function geo_light_samples(): array {
	if ( ! current_user_can( 'manage_options' ) ) { return array(); }
	$samples = array();
	foreach ( output_recent_report() as $item ) {
		if ( empty( $item['standard'] ) || empty( $item['id'] ) || ! inspection_report_has_content( $item )
			|| ! empty( $item['needs_recheck'] ) || empty( $item['input_signature'] )
			|| ( $item['time'] ?? 0 ) > time() || ( $item['time'] ?? 0 ) <= time() - HOUR_IN_SECONDS || '已验证' !== ( $item['status'] ?? '' )
			|| empty( $item['observed_html'] ) || ! route_public_post( $item['id'] ) ) { continue; }
		$url = get_permalink( $item['id'] );
		$chain = inspection_report_strings( $item['chain'] ?? null );
		if ( $url && $chain && same_url( $url, end( $chain ) ) ) { $samples[ $item['id'] ] = $item; }
	}
	return $samples;
}

/** 事实和问答使用 GEO 核验原有证据。成功解析、标题数量和可选项均不算通过。 */
function geo_light_result( \WP_Post $post, array $samples, ?array $saved = null ): array {
	if ( 'private' === $post->post_status || '' !== $post->post_password ) {
		return array( 'neutral', '受保护', array( '此内容不参与公开内容核验。' ) );
	}
	if ( 'publish' !== $post->post_status ) {
		return array( 'neutral', '未发布', array( '发布前可先在 GEO 面板核对草稿。' ) );
	}
	$sample = $samples[$post->ID] ?? array();
	$saved = $saved ?? geo_saved_report( $post );
	$context = $saved['context'];
	$params = $saved['parameters'];
	$checks = array( $saved['source'] => geo_page_items( $saved ) );
	if ( $sample ) {
		$checks['公开页面 ' . wp_date( 'm-d H:i', $sample['time'] )] = (array) ( $sample['geo_findings'] ?? array() );
	}
	$issues = array( '待处理' => array(), '待核对' => array(), '未验证' => array(), '通过' => array() );
	$hint = '';
	foreach ( $checks as $origin => $findings ) {
		foreach ( $findings as $finding ) {
			$status = $finding['status'] ?? '';
			if ( '通过' === $status && in_array( $finding['rule'] ?? '', array( 'reader:link', 'reader:lead' ), true ) ) { continue; }
			if ( ! isset( $issues[$status] ) || ! is_string( $finding['label'] ?? null ) || ! is_string( $finding['evidence'] ?? null ) ) { continue; }
			$text = $origin . ' · ' . $finding['label'] . '：' . $finding['evidence'];
			$issues[$status][] = wp_html_excerpt( $text, 220, '…' );
			if ( '待处理' === $status || ( '待核对' === $status && ! $hint ) ) {
				$hint = geo_next_step( $finding + array( 'action' => 'edit' ) );
			}
		}
	}
	// A verified product declaration can disagree with the visible text even when the saved table is consistent.
	foreach ( (array) ( $sample['geo'] ?? array() ) as $observation ) {
		if ( is_string( $observation ) && preg_match( '/^WARNING · (.+)$/u', $observation, $parts ) ) {
			$issues['待核对'][] = '公开页面 · ' . wp_html_excerpt( $parts[1], 220, '…' );
		}
	}
	if ( $params && 'product' === $context['kind'] && ! empty( $context['model'] ) && ! empty( $saved['model_check'] ) ) {
		$model = reset( $saved['model_check'] );
		if ( '通过' === $model[0] ) {
			$issues['通过'][] = sprintf( '已保存正文 · 型号 %s，已定位 %d 组带单位和条件的参数。', $context['model'], count( $params ) );
		}
	}
	if ( $sample && ! empty( $sample['geo'][0] ) && preg_match( '/^(UNKNOWN|WARNING) · (.+)$/u', $sample['geo'][0], $problem ) ) {
		$issues['未验证'][] = '公开页面 · ' . $problem[2];
	}
	$pending = array_merge( $issues['待处理'], $issues['待核对'], $issues['未验证'] );
	if ( $pending ) {
		$urgent = ! empty( $issues['待处理'] );
		$tone = $urgent ? 'urgent' : ( $issues['待核对'] ? 'review' : 'neutral' );
		return array( $tone, $urgent ? '待处理' : ( $issues['待核对'] ? '待核对' : '未验证' ), array_slice( $pending, 0, 3 ), 0, $hint );
	}
	if ( $issues['通过'] ) {
		return array( 'good', '已定位', array_slice( $issues['通过'], 0, 3 ), 0, '仅表示能在标出的内容中找到证据，事实准确性仍需人工确认。' );
	}
	if ( ! empty( $saved['reader']['directory'] ) ) {
		return array( 'neutral', '链接目录', array( sprintf( '正文以导航为主，已找到 %d 个链接。此页无需补写问答，可通过公开复检抽查内链。', $saved['reader']['directory'] ) ) );
	}
	$first = $saved['observations'][0] ?? '';
	if ( preg_match( '/^(UNKNOWN|WARNING) · (.+)$/u', $first, $parts ) ) {
		$message = '' === trim( $post->post_content ) ? '编辑器中没有正文。由模板生成的内容请复检公开页面。' : $parts[2];
		return array( 'neutral', '未验证', array( $message ) );
	}
	if ( 'product' === $context['kind'] && ( ! empty( $context['model'] ) || ! empty( $saved['product_fields'] ) ) ) {
		$detected = array();
		if ( ! empty( $context['model'] ) ) { $detected[] = '登记型号：' . $context['model']; }
		if ( ! empty( $saved['product_fields'] ) ) { $detected[] = '已保存正文中识别到的表格字段包括：' . implode( '、', $saved['product_fields'] ); }
		$detected[] = '没有可完整对照型号、参数名、数值、单位和条件的记录。请核对实际适用的字段，动态规格可在公开页面复检。';
		return array( 'neutral', '证据不足', $detected );
	}
	$prompts = array(
		'product' => '核对商品型号和具体参数。规格由商城生成时，请复检公开页面。',
		'article' => '正文证据不足。若内容由模板生成，请复检公开页面。',
		'service' => '可核对服务地区、适用对象和业务范围。',
		'brand' => '可在公开页面查看品牌名称和正文。',
	);
	return array( 'neutral', '未验证', array( $prompts[$context['kind']] ?? '未提取到适用的正文片段，可查看公开页面。' ) );
}

/** 按当前可见行分批只读计算，不保存评分，不发起公开请求。 */
function geo_light_ajax(): void {
	check_ajax_referer( 'llq_geo_lights', 'nonce' );
	$ids = filter_var( wp_unslash( $_POST['ids'] ?? array() ), FILTER_VALIDATE_REGEXP, REQUEST_IDS );
	if ( ! is_array( $ids ) || ! $ids || count( $ids ) > 8 ) { wp_send_json_error( null, 400 ); }
	$types = audit_content_types();
	$posts = array();
	foreach ( $ids as $id ) {
		if ( ! is_string( $id ) || ! preg_match( '/^[1-9][0-9]*$/D', $id ) ) { wp_send_json_error( null, 400 ); }
		$post = get_post( (int) $id );
		if ( ! $post || ! in_array( $post->post_type, $types, true ) || 'trash' === $post->post_status
			|| ! current_user_can( 'edit_post', $post->ID ) ) { wp_send_json_error( null, 403 ); }
		$posts[$post->ID] = $post;
	}
	update_meta_cache( 'post', array_keys( $posts ) );
	$samples = geo_light_samples();
	$html = array();
	foreach ( $posts as $id => $post ) {
		$result = geo_light_result( $post, $samples );
		ob_start();
		render_item_light_link( $post, $result, true );
		$html[$id] = ob_get_clean();
	}
	wp_send_json_success( $html );
}
