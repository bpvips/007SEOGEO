<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/image-alt.php';

/** 位值写入本地报告，发布后保持稳定。 */
function content_rules(): array {
	return array(
		'empty_title' => array( 1, '缺少搜索标题', '填写能说明本页主题的搜索标题，并复检公开标题。' ),
		'image_alt' => array( 2, '图片缺少文字说明（Alt）', '检查正文图片。对有信息的图片写明图意；装饰图片可保留明确的空 alt。' ),
		'headings' => array( 4, '标题层级需核对', '先核对模板是否提供了 H1。正文通常从 H2 开始，向下每次深入一级，返回上级章节时可以跨级。' ),
		'many_h1' => array( 8, '正文有多个一级标题（H1）', '核对页面主标题，将从属章节改用适当的小标题。' ),
		'desc_brief' => array( 1024, '描述较简短', '少于 20 个非空白字符。请核对是否说清本页的用途和区别；已表达清楚可保留。这是编辑建议。' ),
		'desc_title' => array( 256, '页面介绍与搜索标题相同', '描述里补充能帮助读者选择本页的具体信息，避免只重复标题。' ),
		'title_repeat' => array( 512, '搜索标题重复了同一段文字', '检查站名或标题模板是否重复拼接，保留一次即可。' ),
		'focus_title' => array( 64, '核对标题是否表达目标主题', '标题没有逐字出现目标词。若已用自然表达说明同一主题，可以保留。' ),
	);
}

function audit_rule_labels(): array {
	return array( 'baidu_length' => '标题超过百度模式的 32 字参考长度', 'conflict' => '重点页收录设置冲突', 'same_body' => '多个页面的正文文字相同', 'no_incoming' => '其他页面的正文没有链接到这个重点页', 'duplicate' => '多个页面的搜索标题相同', 'missing' => '缺少页面介绍', 'shared_desc' => '多个页面的介绍相同' )
		+ array_map( static function ( $item ) { return $item[1]; }, content_rules() );
}

// 按对收录和页面识别的影响排序。写作建议只在编辑页和报告详情中显示。
const AUDIT_TASK_ORDER = array( 'conflict', 'empty_title', 'duplicate', 'same_body', 'no_incoming', 'missing', 'shared_desc', 'image_alt' );

function audit_task_codes( array $issues ): array {
	return array_values( array_intersect( AUDIT_TASK_ORDER, $issues ) );
}

function audit_task_rank( array $issues ): int {
	$first = audit_task_codes( $issues )[0] ?? '';
	return '' === $first ? count( AUDIT_TASK_ORDER ) : array_search( $first, AUDIT_TASK_ORDER, true );
}

/** 输入是 WordPress 或 HTML 解析器已经解码一次的标题。 */
function seo_title_key( string $title ): string {
	return mb_strtolower( trim( (string) preg_replace( '/[\s\p{Z}]+/u', ' ', $title ) ), 'UTF-8' );
}

function seo_title_url_key( string $url ): string {
	$p = wp_parse_url( request_target_key( $url ) );
	if ( empty( $p['host'] ) || empty( $p['scheme'] ) ) { return ''; }
	list( $scheme, $host, $port ) = url_origin( $p );
	return $scheme . '://' . $host . ':' . $port . rtrim( $p['path'] ?? '/', '/' ) . '?' . ( $p['query'] ?? '' );
}

function inspection_title_history(): array {
	$saved = get_transient( 'llq_title_observations_' . get_current_user_id() );
	return is_array( $saved ) ? array_filter( $saved, static function ( $sample ) {
		return is_array( $sample ) && isset( $sample['url'], $sample['time'] ) && $sample['time'] >= time() - HOUR_IN_SECONDS;
	} ) : array();
}

function remember_inspection_titles( array $report ): void {
	$history = inspection_title_history();
	$previous = $history;
	foreach ( $report as $item ) {
		$chain = $item['chain'] ?? array();
		$url = $chain ? end( $chain ) : '';
		$key = is_string( $url ) ? seo_title_url_key( $url ) : '';
		if ( '' === $key ) { continue; }
		if ( isset( $item['requested_url'] ) ) { unset( $history[ seo_title_url_key( (string) $item['requested_url'] ) ] ); }
		unset( $history[$key] ); // A new sample replaces the earlier evidence for the same URL.
		$context = $item['context'] ?? array();
		$object = $context['key'] ?? ( ! empty( $item['standard'] ) && 1 === count( $chain ) ? 'content:' . $item['id'] : '' );
		$type = $context['label'] ?? ( ! empty( $item['standard'] ) ? ( $item['id'] ? (string) get_post_type( $item['id'] ) : '首页' ) : '对象未确认' );
		$fields = $item['fields'] ?? array();
		$titles = is_array( $fields['title'] ?? null ) ? array_values( array_column( $fields['title'], 'value' ) ) : array();
		$value = is_string( $titles[0] ?? null ) ? $titles[0] : '';
		$status = '未验证';
		if ( '已验证' === $item['status'] && isset( $fields['title'] ) ) {
			if ( ! $titles ) { $status = '标题标签缺失'; }
			elseif ( count( $titles ) > 1 ) { $status = '多个标题标签'; }
			elseif ( false !== strpos( $value, '（展示已截断' ) ) { $status = '标题未完整采样'; }
			else { $status = '' === seo_title_key( $value ) ? '标题为空' : '可比较'; }
			if ( '可比较' === $status && inspection_robot_limits( array_merge( $fields['robots'] ?? array(), $fields['X-Robots-Tag'] ?? array() ) )[0] ) {
				$status = '不索引 · 不参与重名比较';
			}
			if ( '可比较' === $status && ! empty( $fields['canonical'] ) ) {
				$target = inspection_canonical_key( $fields['canonical'][0]['value'] ?? '', $url );
				if ( ! $target || $target !== inspection_canonical_key( $url, '' ) || ( count( $fields['canonical'] ) > 1 && ! canonical_agreement( $fields['canonical'] ) ) ) {
					$status = '规范网址非自指或待核对';
				}
			}
		}
		$history[$key] = array( 'url' => $url, 'time' => $item['time'], 'object' => $object, 'type' => $type,
			'comparison' => '可比较' === $status ? recent_comparison_kind( $item, $object, $url ) : '',
			'title' => mb_substr( $value, 0, 2048, 'UTF-8' ),
			'key' => '可比较' === $status ? hash( 'sha256', seo_title_key( $value ) ) : '', 'status' => $status );
	}
	if ( $history !== $previous ) { set_transient( 'llq_title_observations_' . get_current_user_id(), array_slice( $history, -36, null, true ), HOUR_IN_SECONDS ); }
}

function inspection_title_findings( array $samples ): array {
	$last = $groups = $findings = array();
	foreach ( $samples as $sample ) { $last[ seo_title_url_key( $sample['url'] ) ] = $sample; }
	foreach ( $last as $sample ) {
		if ( '可比较' === $sample['status'] ) { $groups[$sample['key']][] = $sample; }
		elseif ( ! in_array( $sample['status'], array( '未验证', '不索引 · 不参与重名比较', '规范网址非自指或待核对' ), true ) ) { $findings[] = array( 'status' => $sample['status'], 'samples' => array( $sample ) ); }
	}
	foreach ( $groups as $group ) {
		if ( count( $group ) < 2 ) { continue; }
		$objects = array_unique( array_column( $group, 'object' ) );
		$known = array_filter( $group, static function ( $sample ) { return '' !== $sample['object']; } );
		if ( count( array_unique( array_column( $known, 'object' ) ) ) > 1 ) {
			$findings[] = array( 'status' => '实测重复标题', 'samples' => $known );
		}
		if ( in_array( '', $objects, true ) ) { $findings[] = array( 'status' => '疑似重复标题（URL 关系未确认）', 'samples' => $group ); }
		elseif ( 1 === count( $objects ) ) { $findings[] = array( 'status' => '同一内容或归档的多个 URL · 核对分页', 'samples' => $group ); }
	}
	return $findings;
}

function render_inspection_title_findings(): void {
	echo '<h3>近期公开标题实测</h3><p>按实际网址去重，比较近一小时已验证的标题。新采样排除不索引和规范网址指向其他页面的情况。</p>';
	$findings = inspection_title_findings( inspection_title_history() );
	if ( ! $findings ) { echo '<p>当前样本没有可确认的标题问题。未采样页面仍需复检。</p>'; return; }
	foreach ( $findings as $finding ) {
		$samples = $finding['samples'];
		echo '<p><strong>' . esc_html( $finding['status'] ) . '</strong> · ' . esc_html( (string) count( $samples ) ) . ' 个 URL';
		if ( '' !== $samples[array_key_first( $samples )]['title'] ) { echo ' · 「' . esc_html( $samples[array_key_first( $samples )]['title'] ) . '」'; }
		echo '</p><ul>';
		foreach ( $samples as $sample ) { echo '<li>' . esc_html( $sample['type'] ) . ' · <a href="' . esc_url( $sample['url'] ) . '">' . esc_html( $sample['url'] ) . '</a></li>'; }
		echo '</ul>';
	}
}

function description_length( string $text ): int {
	return mb_strlen( (string) preg_replace( '/[\s\p{Z}]+/u', '', $text ), 'UTF-8' );
}

function brief_description( string $text ): bool {
	$length = description_length( $text );
	return $length > 0 && $length < 20;
}

/** Ignore chrome and explicitly hidden sections in both saved and public outlines. */
function heading_auxiliary( string $tag, string $role, string $classes ): bool {
	return in_array( $tag, array( 'nav', 'footer', 'aside', 'form', 'dialog' ), true )
		|| in_array( strtolower( trim( $role ) ), array( 'navigation', 'complementary', 'banner', 'contentinfo' ), true )
		|| preg_match( '/(?:^|\s)(?:site-header|site-footer|sidebar|widget-area|wp-block-navigation|wp-block-comments|comments-area|elementor-location-(?:header|footer)|related(?:-posts|-products)?|recommendations|upsells|cross-sells)(?:$|\s)/i', $classes );
}

function heading_hidden_markup( string $tag, bool $hidden, string $aria, string $style ): bool {
	return $hidden || 'true' === strtolower( trim( $aria ) )
		|| in_array( $tag, array( 'template', 'noscript', 'svg' ), true )
		|| preg_match( '/(?:^|;)\s*(?:display\s*:\s*none|visibility\s*:\s*(?:hidden|collapse))\s*(?:!important)?\s*(?:;|$)/i', $style );
}

/** Track only the first excluded container. Preserve raw tag ordinals for editor navigation. */
function heading_token_excluded( \WP_HTML_Tag_Processor $tags, array &$skip ): bool {
	$tag = $tags->get_tag();
	if ( $skip ) {
		if ( $tag === $skip[0] && ! $tags->has_self_closing_flag() ) {
			$skip[1] += $tags->is_tag_closer() ? -1 : 1;
			if ( ! $skip[1] ) { $skip = array(); }
		}
		return true;
	}
	if ( ! $tag || $tags->is_tag_closer() || in_array( $tag, array( 'IMG', 'INPUT', 'BR', 'HR', 'META', 'AREA', 'BASE', 'COL', 'EMBED', 'LINK', 'PARAM', 'SOURCE', 'TRACK', 'WBR', 'SCRIPT', 'STYLE', 'TEXTAREA', 'TITLE', 'IFRAME', 'NOEMBED', 'NOFRAMES', 'XMP' ), true ) ) { return false; }
	$name = strtolower( $tag );
	if ( heading_hidden_markup( $name, null !== $tags->get_attribute( 'hidden' ), (string) $tags->get_attribute( 'aria-hidden' ), (string) $tags->get_attribute( 'style' ) )
		|| heading_auxiliary( $name, (string) $tags->get_attribute( 'role' ), (string) $tags->get_attribute( 'class' ) ) ) {
		if ( ! $tags->has_self_closing_flag() ) { $skip = array( $tag, 1 ); }
		return true;
	}
	return false;
}

// 正文可以省略模板提供的 H1。返回上级章节或连续使用同级标题均合法。
function heading_gap_label( int $previous, int $level ): string {
	if ( 0 === $previous ) { return $level > 2 ? "首个标题 H{$level}" : ''; }
	if ( 1 === $level && $previous > 1 ) { return "H{$previous} → H1（主标题后置）"; }
	return $level > $previous + 1 ? "H{$previous} → H{$level}" : '';
}

function content_findings( $post, string $title, string $description, ?string $focus = null ): int {
	$rules = content_rules();
	$bits = '' === seo_title_key( $title ) ? $rules['empty_title'][0] : 0;
	if ( $post && '' !== trim( $description ) && owns_output( 'description', (int) $post->ID ) &&
		in_array( seo_title_key( $description ), array( seo_title_key( $title ), seo_title_key( (string) $post->post_title ) ), true ) ) {
		$bits |= $rules['desc_title'][0];
	}
	if ( $post && '' !== trim( $description ) && owns_output( 'description', (int) $post->ID )
		&& ! ( $bits & $rules['desc_title'][0] ) && brief_description( $description ) ) {
		$bits |= $rules['desc_brief'][0];
	}
	if ( $post && owns_output( 'title', (int) $post->ID ) ) {
		$parts = preg_split( '/\s*[|｜–—]\s*|\s+-\s+/u', seo_title_key( $title ), -1, PREG_SPLIT_NO_EMPTY );
		if ( $parts && count( $parts ) !== count( array_unique( $parts ) ) ) { $bits |= $rules['title_repeat'][0]; }
	}
	if ( ! $post ) {
		return $bits;
	}
	$phrase = $focus ?? meta_value( $post->ID, 'focus' );
	if ( '' !== $phrase ) {
		if ( false === stripos( $title, $phrase ) ) {
			$bits |= $rules['focus_title'][0];
		}
	}
	$html = $post->post_content;
	if ( '' === trim( $html ) ) {
		return $bits;
	}
	$tags = new \WP_HTML_Tag_Processor( $html );
	$h1 = 0;
	$previous = 0;
	$skip = array();
	$image_skip = array();
	while ( $tags->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
		$image_excluded = image_alt_excluded( $tags, $image_skip );
		$excluded = heading_token_excluded( $tags, $skip );
		if ( $tags->is_tag_closer() ) { continue; }
		$tag = $tags->get_tag();
		if ( 'IMG' === $tag && ! $image_excluded && null === $tags->get_attribute( 'alt' ) ) {
			$bits |= $rules['image_alt'][0];
		} elseif ( ! $excluded && preg_match( '/^H([1-6])$/D', $tag, $m ) ) {
			$level = (int) $m[1];
			if ( 1 === $level && ++$h1 > 1 ) {
				$bits |= $rules['many_h1'][0];
			} elseif ( '' !== heading_gap_label( $previous, $level ) ) {
				$bits |= $rules['headings'][0];
			}
			$previous = $level;
		}
	}
	return $bits;
}
