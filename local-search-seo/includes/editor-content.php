<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Editor guidance only. Never render blocks, execute shortcodes or change the stored audit. */
function editor_content_review( \WP_Post $post, string $focus, string $title, string $description, array $owners, callable $add, array $options = array() ): array {
	$html = $post->post_content;
	// The classic code editor also accepts plain paragraphs separated by blank lines.
	if ( false === strpos( $html, '<' ) && '' !== trim( $html ) ) {
		$html = wpautop( $html );
	}
	$tags = new \WP_HTML_Tag_Processor( $html );
	$paragraphs = $images = $headings = $subheads = $long = $skip = 0;
	$paragraph = $intro = $body = '';
	$in_paragraph = false;
	$first_long = $seen = array();
	$intro_index = 0;
	$links = array();
	$heading = $anchor = false;
	$heading_skip = array();
	$heading_text = $anchor_text = $alts = '';
	$sentences = 0;
	$base = get_permalink( $post->ID ) ?: home_url( '/' );
	$self = audit_link_key( $base, $base );
	while ( $tags->next_token() ) {
		if ( '#text' === $tags->get_token_type() ) {
			if ( ! $skip ) {
				$text = $tags->get_modifiable_text();
				$body .= $text;
				if ( $heading ) { $heading_text .= $text; }
				if ( $anchor ) { $anchor_text .= $text; }
				if ( $in_paragraph ) { $paragraph .= $text; }
			}
			continue;
		}
		$tag = $tags->get_tag();
		if ( ! $tag ) { continue; }
		$close = $tags->is_tag_closer();
		$excluded = heading_token_excluded( $tags, $heading_skip );
		if ( in_array( $tag, array( 'PRE', 'CODE', 'TEMPLATE', 'FORM', 'SVG' ), true ) ) {
			$skip = max( 0, $skip + ( $close ? -1 : 1 ) );
			continue;
		}
		if ( $skip ) { continue; }
		if ( preg_match( '/^H[1-6]$/D', $tag ) ) {
			$heading = ! $close && ! $excluded;
			if ( $close ) { $heading_text .= ' '; }
		}
		if ( 'A' === $tag ) {
			if ( ! $close ) { $anchor = (bool) $tags->get_attribute( 'href' ); $anchor_text = ''; }
			elseif ( $anchor ) {
				$anchor = false;
				if ( ! isset( $vague ) && preg_match( '/^(?:这里|点击这里|详情|查看详情|更多|了解更多|click here|read more|more)$/iuD', trim( $anchor_text ) ) ) {
					$vague = true;
					$add( 'vague_anchor', '链接文字可更具体', '把「' . trim( $anchor_text ) . '」改为能说明目标页内容的短语，例如资料名称。', 'body' );
				}
			}
		}
		if ( in_array( $tag, array( 'P', 'BR', 'DIV', 'LI', 'TD', 'TH', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6' ), true ) ) { $body .= ' '; }
		if ( 'BR' === $tag && $in_paragraph ) { $paragraph .= ' '; }
		if ( 'P' === $tag ) {
			$in_paragraph = ! $close;
			if ( ! $close ) { ++$paragraphs; $paragraph = ''; }
			else {
				$line = trim( (string) preg_replace( '/\s+/u', ' ', $paragraph ) );
				if ( '' === $intro ) { $intro = $line; $intro_index = $paragraphs; }
				$length = editor_text_length( $line );
				if ( $line && ! $sentences && topic_long_sentence( $line ) ) {
					++$sentences;
					$excerpt = mb_substr( $line, 0, 40 );
					$add( 'long_sentence', '长句可以分开表达', '第 ' . $paragraphs . ' 段有长句。按步骤或条件分句，保留型号、数值和单位。', 'body', false,
						array( 'kind' => 'paragraph', 'index' => $paragraphs, 'text' => $excerpt, 'label' => '第 ' . $paragraphs . ' 段 · ' . $excerpt ) );
				}
				if ( $length >= 40 && ! isset( $duplicate ) ) {
					$key = hash( 'sha256', seo_title_key( $line ) );
					if ( isset( $seen[$key] ) ) {
						$duplicate = true;
						$short = mb_substr( $line, 0, 44 );
						$add( 'repeat_paragraph', '两个段落内容相同', '请核对第 ' . $seen[$key] . ' 段和第 ' . $paragraphs . ' 段，确认是否重复粘贴。', 'body', false,
							array( 'kind' => 'paragraph', 'index' => $paragraphs, 'text' => $short, 'label' => "第 {$paragraphs} 段 · 「{$short}」" ) );
					}
					$seen[$key] = $paragraphs;
				}
				if ( $length >= 200 ) {
					if ( ! $long ) {
						$short = mb_substr( $line, 0, 52 );
						$first_long = array( 'kind' => 'paragraph', 'index' => $paragraphs, 'text' => $short, 'label' => "第 {$paragraphs} 段 · 「{$short}…」" );
					}
					++$long;
				}
			}
		}
		if ( $close ) { continue; }
		if ( ! $excluded && preg_match( '/^H([1-6])$/D', $tag, $match ) ) {
			++$headings;
			if ( '1' !== $match[1] ) { ++$subheads; }
		}
		if ( 'IMG' === $tag ) { ++$images; $alts .= ' ' . (string) $tags->get_attribute( 'alt' ); }
		if ( 'A' === $tag && count( $links ) < 500 ) {
			$href = $tags->get_attribute( 'href' );
			$key = is_string( $href ) && strlen( $href ) <= 2048 ? audit_link_key( $href, $base ) : '';
			if ( $key && $key !== $self && $key !== hash( 'sha256', 'post:' . $post->ID ) ) { $links[$key] = true; }
		}
	}
	if ( $long ) {
		$first_long['count'] = $long;
		$add( 'long_paragraph', '这一段可以拆开读', '在话题转换处换段，保留原意。长度仅作编辑参考。', 'body', false, $first_long );
	}
	if ( editor_text_length( $body ) >= 600 ) {
		if ( ! $subheads ) { $add( 'no_subheads', '长正文缺少小标题', '按读者关心的问题划分章节，用 H2 概括每节要点。', 'body' ); }
		if ( ! $links ) { $add( 'no_body_link', '正文未见站内链接', '如有相关资料，用能说明去向的文字链接到站内详情页。', 'body' ); }
	}
	$topic = array();
	if ( '' !== $focus ) {
		foreach ( array( '标题' => $title, '描述' => $description, '首段' => $intro, '正文' => $body ) as $label => $text ) {
			if ( ( '标题' === $label && 'local' !== $owners['title'] ) || ( '描述' === $label && 'local' !== $owners['description'] ) ) { continue; }
			if ( '' !== $text ) { $topic[$label] = false !== stripos( seo_title_key( $text ), seo_title_key( $focus ) ); }
		}
		if ( isset( $topic['首段'] ) && ! $topic['首段'] && editor_text_length( $intro ) >= 60 ) {
			$short = mb_substr( $intro, 0, 44 );
			$add( 'topic_intro', '核对开头是否点明主题', '首段没有逐字出现目标词。已用自然表达说明主题时无需补词。', 'body', false,
				array( 'kind' => 'paragraph', 'index' => $intro_index, 'text' => $short, 'label' => '首段 · 「' . $short . '」' ) );
		}
	}
	$parts = array( '首段' => $intro, '小标题' => $heading_text, '正文' => $body, '图片说明' => $alts );
	if ( 'local' === $owners['title'] ) { $parts['标题'] = $title; }
	if ( 'local' === $owners['description'] ) { $parts['描述'] = $description; }
	$analysis = topic_analysis( $options + array( 'focus' => $focus, 'related' => '', 'intent' => '' ), $parts, (string) ( $post->post_name ?? '' ) );
	return array( 'analysis' => $analysis, 'paragraphs' => $paragraphs, 'headings' => $headings, 'images' => $images, 'links' => count( $links ), 'topic' => $topic );
}

/** Mixed scripts: count each CJK character once and each other word twice. */
function editor_text_length( string $text ): int {
	$words = preg_replace( '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', ' ', $text, -1, $cjk );
	return $cjk + 2 * preg_match_all( '/[\p{L}\p{N}]+/u', (string) $words );
}
