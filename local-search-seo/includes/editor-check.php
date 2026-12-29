<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/editor-content.php';

const EDITOR_CHECK_LIMIT = 524288;

function render_editor_check( \WP_Post $post ): void {
	if ( ! in_array( $post->post_type, audit_content_types(), true ) || ! current_user_can( 'edit_post', $post->ID ) ) { return; }
	?>
	<section class="llq-draft" hidden data-llq-draft="<?php echo (int) $post->ID; ?>"
		data-nonce="<?php echo esc_attr( wp_create_nonce( 'llq_editor_check_' . $post->ID ) ); ?>"
		data-limit="<?php echo (int) EDITOR_CHECK_LIMIT; ?>">
		<div class="llq-draft-heading">
			<strong><?php echo wp_kses( ui_icon( 'inspect' ), ui_icon_elements() ); ?>发布前检查</strong>
			<span role="status" aria-live="polite" data-check-state>等待读取</span>
			<button type="button" class="button-link" data-check-refresh>重新检查</button>
		</div>
		<div data-check-metrics></div>
		<div data-check-output></div>
		<?php render_search_preview( (int) $post->ID ); ?>
		<details class="llq-draft-preview">
			<summary>查看当前标题与描述</summary>
			<div data-check-preview></div>
			<p class="description">仅在本站分析当前输入。全站重复、入链和主题输出需保存后核对。</p>
		</details>
	</section>
	<?php
}

/** Only locate flagged elements. Retain the ordinal and visible text, never send HTML or image URLs back. */
function editor_check_locations( string $html ): array {
	$tags = new \WP_HTML_Tag_Processor( $html );
	$counts = array( 'image_alt' => 0, 'many_h1' => 0, 'headings' => 0 );
	$points = array();
	$image = $heading = $previous = $h1 = 0;
	$active = '';
	$skip = array();
	$image_skip = array();
	while ( $tags->next_token() ) {
		$image_excluded = image_alt_excluded( $tags, $image_skip );
		$excluded = heading_token_excluded( $tags, $skip );
		if ( $active && ! $excluded && '#text' === $tags->get_token_type() && mb_strlen( $points[$active]['text'] ) < 80 ) {
			$points[$active]['text'] .= mb_substr( $tags->get_modifiable_text(), 0, 80 );
		}
		$tag = (string) $tags->get_tag();
		if ( 'IMG' === $tag && ! $tags->is_tag_closer() ) {
			++$image;
			if ( ! $image_excluded && null === $tags->get_attribute( 'alt' ) && 1 === ++$counts['image_alt'] ) {
				$points['image_alt'] = array( 'kind' => 'image', 'index' => $image, 'label' => "第 {$image} 张图片" );
			}
		} elseif ( preg_match( '/^H([1-6])$/D', $tag, $m ) ) {
			$active = '';
			if ( $tags->is_tag_closer() ) { continue; }
			$level = (int) $m[1];
			++$heading;
			if ( $excluded ) { continue; }
			$gap = heading_gap_label( $previous, $level );
			$code = '' !== $gap ? 'headings' : '';
			if ( 1 === $level && ++$h1 > 1 ) { $code = 'many_h1'; }
			if ( $code && 1 === ++$counts[$code] ) {
				$active = $code;
				$points[$code] = array(
					'kind' => 'heading', 'index' => $heading, 'level' => $level, 'text' => '',
					'label' => "第 {$heading} 个标题 · " . ( 'headings' === $code ? $gap : $tag ),
				);
			}
			$previous = $level;
		}
	}
	foreach ( $points as $code => &$point ) {
		$point['count'] = $counts[$code];
		if ( ! empty( $point['text'] ) ) {
			$point['text'] = mb_substr( trim( (string) preg_replace( '/\s+/u', ' ', $point['text'] ) ), 0, 72 );
			$point['label'] .= '「' . $point['text'] . '」';
		}
	}
	unset( $point );
	return $points;
}

function editor_check_result( \WP_Post $saved, array $fields ): array {
	$id = (int) $saved->ID;
	$post = clone $saved;
	$post->post_title = seo_plain_text( $fields['name'] );
	$post->post_content = $fields['body'];
	$manual = seo_plain_text( $fields['title'] );
	$description = seo_plain_text( $fields['description'] );
	$focus = seo_plain_text( $fields['focus'] );
	$home = is_homepage_id( $id );
	$title = '' !== $manual ? $manual : resolve_title( $id, true, $post->post_title, $fields );
	$empty_title = '' === $manual && ! $home && '' === $post->post_title;
	if ( $empty_title ) { $title = ''; }
	$source = '手填描述';
	if ( '' === $description && $home ) {
		$description = home_options()['description'];
		$source = '首页设置';
	}
	if ( '' === $description ) {
		$description = seo_post_template( $id, 'description', $fields );
		$source = '类型模板';
	}
	if ( '' === $description ) {
		$description = excerpt_text( $fields['excerpt'] );
		$source = '文章摘要';
	}
	if ( '' === $description ) {
		$description = excerpt_text( $post->post_content );
		$source = '正文提取';
	}
	if ( '' === $description && $home ) {
		$description = excerpt_text( (string) get_option( 'blogdescription', '' ) );
		$source = '站点副标题';
	}
	$owners = array();
	$external = array();
	foreach ( array( 'title' => '标题', 'description' => '描述', 'robots' => '索引指令', 'canonical' => '规范网址' ) as $key => $label ) {
		$owners[$key] = output_owner( $key, $id );
		if ( 'local' !== $owners[$key] ) {
			$external[] = $label . '（' . ( array( 'external' => '其他组件', 'unknown' => '归属未确认' )[$owners[$key]] ?? $owners[$key] ) . '）';
		}
	}
	$issues = array();
	$add = static function ( $code, $label, $tip, $target, $urgent = false, $point = array() ) use ( &$issues ) {
		$issues[] = compact( 'code', 'label', 'tip', 'target', 'urgent', 'point' );
	};
	$notes = array();
	$priority = '1' === $fields['priority'];
	$noindex = '1' === $fields['noindex'] && 'local' === $owners['robots'];
	if ( ! get_option( 'blog_public' ) || $noindex ) {
		$why = ! get_option( 'blog_public' ) ? '全站已建议不索引' : '本页已设置不索引';
		if ( $priority ) {
			$add( 'conflict', '重点页与索引设置冲突', $why . '。请核实收录意图或取消重点页标记。', 'noindex', true );
		} else { $notes[] = $why . '。'; }
	}
	$canonical = trim( $fields['canonical'] );
	if ( '' !== $canonical && 'local' === $owners['canonical'] ) {
		$url = canonical_input( $canonical );
		if ( ! $url ) {
			$add( 'invalid_url', '规范网址无效', '填写本站完整网址或留空使用默认值。', 'canonical', true );
		} elseif ( $priority && 'publish' === $saved->post_status && ! same_url( $url, get_permalink( $id ) ) ) {
			$add( 'alternate', '重点页指向另一规范网址', '当前已发布网址与指定的首选网址不同，请核对两者。', 'canonical', true );
		}
	}
	$bits = content_findings( $post, $title, $description, $focus );
	$rules = content_rules();
	$location_mask = $rules['image_alt'][0] | $rules['headings'][0] | $rules['many_h1'][0];
	$points = ( $bits & $location_mask ) ? editor_check_locations( $fields['body'] ) : array();
	$targets = array( 'empty_title' => 'title', 'title_repeat' => 'title', 'desc_title' => 'description', 'desc_brief' => 'description', 'focus_title' => 'title' );
	foreach ( $rules as $code => $rule ) {
		if ( ! ( $bits & $rule[0] ) ) { continue; }
		$target = $targets[$code] ?? 'body';
		if ( 'body' !== $target && 'local' !== $owners[$target] ) { continue; }
		$add( $code, $rule[1], $rule[2], $target, 'empty_title' === $code, $points[$code] ?? array() );
	}
	if ( '' === $description && 'local' === $owners['description'] ) {
		$add( 'missing', '尚无页面描述', '填写简短介绍，或在摘要和正文中补充页面要点。', 'description' );
	}
	$settings = (array) get_option( 'llq_output_settings' );
	if ( 'local' === $owners['title'] && ! empty( $settings['baidu'] ) && optional_module( 'baidu' ) && mb_strlen( $title ) > 32 ) {
		$add( 'baidu_length', '标题超过百度模式的 32 字参考长度', audit_issue_advice( 'baidu_length' ), 'title' );
	}
	if ( $external ) { $notes[] = implode( '、', $external ) . '，本站预览仅供参考。'; }
	if ( '' === trim( $post->post_content ) ) { $notes[] = '没有可检查的正文，模板内容请在发布后复检。'; }
	if ( '' !== $saved->post_password || 'private' === $saved->post_status ) { $notes[] = '已保存内容受保护，此处仅检查编辑文本。'; }
	if ( '' === $description ) { $source = '描述'; }
	$metrics = editor_content_review( $post, $focus, $title, $description, $owners, $add, array(
		'focus' => $focus, 'related' => $fields['related'] ?? '', 'intent' => $fields['intent'] ?? '',
	) );
	return compact( 'title', 'description', 'source', 'issues', 'notes', 'metrics' );
}

function editor_check_ajax(): void {
	if ( 'POST' !== request_http_method() ) { wp_send_json_error( null, 405 ); }
	$id = isset( $_POST['id'] ) && is_string( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	check_ajax_referer( 'llq_editor_check_' . $id, 'nonce' );
	$post = $id ? get_post( $id ) : null;
	if ( ! $post || ! current_user_can( 'edit_post', $id ) || 'trash' === $post->post_status || ! in_array( $post->post_type, audit_content_types(), true ) ) {
		wp_send_json_error( null, 403 );
	}
	$fields = array();
	foreach ( array( 'body', 'name', 'excerpt', 'title', 'description', 'focus', 'priority', 'canonical', 'noindex' ) as $key ) {
		if ( ! isset( $_POST[$key] ) || ! is_string( $_POST[$key] ) ) { wp_send_json_error( null, 400 ); }
		// The body must retain the original markup for tag counting and editor offsets.
		$fields[$key] = filter_var( wp_unslash( $_POST[$key] ), FILTER_VALIDATE_REGEXP, REQUEST_TEXT );
		if ( ! is_string( $fields[$key] ) ) { wp_send_json_error( null, 400 ); }
		if ( strlen( $fields[$key] ) > ( 'body' === $key ? EDITOR_CHECK_LIMIT : 16384 ) ) { wp_send_json_error( null, 413 ); }
	}
	foreach ( array( 'related', 'intent' ) as $key ) {
		if ( ! isset( $_POST[$key] ) ) { continue; }
		$fields[$key] = filter_var( wp_unslash( $_POST[$key] ), FILTER_VALIDATE_REGEXP, REQUEST_TEXT );
		if ( ! is_string( $fields[$key] ) || strlen( $fields[$key] ) > 2048 ) { wp_send_json_error( null, 400 ); }
	}
	wp_send_json_success( editor_check_result( $post, $fields ) );
}
