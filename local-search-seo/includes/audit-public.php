<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function public_heading_hidden( \DOMElement $node ): bool {
	return heading_hidden_markup( $node->nodeName, $node->hasAttribute( 'hidden' ), $node->getAttribute( 'aria-hidden' ), $node->getAttribute( 'style' ) );
}

/** Text excerpts must not include hidden decorations, scripts or template contents. */
function public_heading_text( \DOMXPath $xpath, \DOMElement $heading ): string {
	if ( 1 === $heading->childNodes->length && $heading->firstChild instanceof \DOMText ) { return geo_text( $heading->textContent ); }
	$text = '';
	foreach ( $xpath->query( './/text()', $heading ) as $node ) {
		for ( $p = $node->parentNode; $p instanceof \DOMElement && $p !== $heading; $p = $p->parentNode ) {
			if ( public_heading_hidden( $p ) || in_array( $p->nodeName, array( 'style', 'script' ), true ) ) { continue 2; }
		}
		$text .= $node->nodeValue;
	}
	return geo_text( $text );
}

/** Compare the shape of linked list headings, never item titles, URLs or post-specific class names. */
function archive_card_key( \DOMElement $node, \DOMNode $root ): string {
	$linked = false;
	foreach ( $node->getElementsByTagName( 'a' ) as $anchor ) {
		if ( trim( $anchor->getAttribute( 'href' ) ) ) { $linked = true; break; }
	}
	$path = $node->nodeName;
	for ( $p = $node->parentNode, $depth = 0; $p instanceof \DOMElement && $p !== $root && $depth < 6; $p = $p->parentNode, ++$depth ) {
		$path .= '/' . $p->nodeName;
		if ( 'a' === $p->nodeName && $p->hasAttribute( 'href' ) ) { $linked = true; }
		if ( ! $linked ) { continue; }
		$hint = preg_match( '/(?:^|\s)([\w-]*(?:card|loop-item|grid-item|block-post|product|entry))(?:\s|$)/i', $p->getAttribute( 'class' ), $matches );
		if ( $hint || in_array( $p->nodeName, array( 'article', 'li' ), true ) ) {
			return substr( hash( 'sha256', $path . '|' . ( $matches[1] ?? '' ) ), 0, 16 );
		}
	}
	return '';
}

// Check the rendered article separately from the page-wide H1 count and the saved editor HTML.
function public_outline_check( \DOMXPath $xpath, \DOMNode $root, bool $archive = false ): array {
	$previous = $index = $count = $h1 = 0;
	$examples = $cards = array();
	$first = '';
	foreach ( $xpath->query( './/*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6]', $root ) as $node ) {
		for ( $p = $node; $p instanceof \DOMElement; $p = $p->parentNode ) {
			if ( public_heading_hidden( $p ) || heading_auxiliary( $p->nodeName, $p->getAttribute( 'role' ), $p->getAttribute( 'class' ) ) ) {
				continue 2;
			}
		}
		++$index;
		$level = (int) substr( $node->nodeName, 1 );
		$before = $previous;
		$gap = 1 === $level && ++$h1 > 1 ? '' : heading_gap_label( $previous, $level );
		$previous = $level;
		if ( '' === $gap ) { continue; }
		if ( $archive && $level > 2 ) {
			$key = archive_card_key( $node, $root );
			if ( $key ) {
				$pattern = $before . '-' . $level . '-' . $key;
				if ( isset( $cards[$pattern] ) ) { continue; }
				$cards[$pattern] = true;
			}
		}
		++$count;
		if ( $count <= 4 ) {
			$title = wp_html_excerpt( public_heading_text( $xpath, $node ), 70, '…' );
			$examples[] = sprintf( '第 %d 个标题 · %s「%s」', $index, $gap, '' !== $title ? $title : '空标题' );
			if ( 1 === $count ) {
				$first = 1 === $level ? '请核对主标题是否排在小标题之前。' : sprintf( '核对首处内容是否应使用 H%d，或在前面补充真实的上级章节。', max( 2, $before + 1 ) );
			}
		}
	}
	if ( ! $count ) { return array(); }
	$detail = implode( '；', $examples ) . ( $count > 4 ? '（仅列前四处）' : '' );
	$detail .= '。' . $first;
	$result = public_check( '待核对', '公开正文标题层级', $detail ) + array( 'rule' => 'public_headings', 'count' => $count );
	if ( $cards ) {
		$result['detail'] .= '请先检查列表卡片的共用标题组件，无需逐条改文章或商品名。';
		if ( 1 === count( $cards ) ) { $result['pattern'] = array_key_first( $cards ); }
	}
	return $result;
}

/** Only identify a table of contents when its heading is followed by local section links. */
function public_toc_heading( \DOMXPath $xpath ): string {
	$first = $xpath->query( '(//body//article//aside//*[self::h3 or self::h4 or self::h5 or self::h6])[1]' )->item( 0 );
	if ( ! $first ) { return ''; }
	$aside = null;
	for ( $p = $first; $p instanceof \DOMElement; $p = $p->parentNode ) {
		if ( public_heading_hidden( $p ) || 'nav' === $p->nodeName ) { return ''; }
		if ( 'aside' === $p->nodeName && ! $aside ) { $aside = $p; }
	}
	if ( ! $aside || $xpath->query( './/a[starts-with(@href,"#") and string-length(@href)>1]', $aside )->length < 2 ) { return ''; }
	$text = wp_html_excerpt( public_heading_text( $xpath, $first ), 48, '…' );
	return sprintf( '。文章目录侧栏的 %s「%s」不计入正文跳级。若需调整，请核对目录组件层级。', strtoupper( $first->nodeName ), $text );
}

/** Structural hints only. We cannot infer computed CSS visibility or the PHP callback from HTML. */
function public_heading_check( \DOMXPath $xpath ): array {
	$count = $named = 0;
	$labels = $examples = array();
	$has_pair = false;
	foreach ( $xpath->query( '//body//h1' ) as $node ) {
		$source = '';
		for ( $p = $node; $p instanceof \DOMElement; $p = $p->parentNode ) {
			if ( public_heading_hidden( $p ) ) { continue 2; }
			$class = $p->getAttribute( 'class' );
			if ( '' !== $source ) {
				if ( '构建器标题组件' === $source && preg_match( '/\belementor-widget-theme-post-title\b/', $class ) ) { $source = '疑似模板标题'; }
				continue;
			}
			if ( preg_match( '/\b(?:entry-title|page-title|post-title|wp-block-post-title|elementor-widget-theme-post-title)\b/', $class ) ) {
				$source = '疑似模板标题';
			} elseif ( preg_match( '/\b(?:elementor-widget-heading|elementor-heading-title)\b/', $class ) ) {
				$source = '构建器标题组件';
			} elseif ( preg_match( '/\b(?:entry-content|wp-block-post-content|elementor-widget-text-editor)\b/', $class ) ) {
				$source = '正文区域';
			} elseif ( 'article' === $p->nodeName && $node->parentNode === $p ) {
				$source = '文章外层，疑似模板';
			}
		}
		++$count;
		$title = public_heading_text( $xpath, $node );
		if ( '' !== $title ) {
			++$named;
			$key = seo_title_key( $title );
			$labels[$key][ $source ] = true;
			if ( isset( $labels[$key]['构建器标题组件'] ) && ( isset( $labels[$key]['疑似模板标题'] ) || isset( $labels[$key]['文章外层，疑似模板'] ) ) ) { $has_pair = true; }
			if ( 1 === $named ) { $single = $title; }
		}
		if ( $count <= 4 ) {
			$examples[] = sprintf( '第 %d 处（%s）「%s」', $count, $source ?: '来源未确认', wp_html_excerpt( $title, 100, '…' ) ?: '空标题' );
		}
	}
	$detail = sprintf( '%d 个 H1', $count );
	if ( $named > count( $labels ) ) { $detail .= '，存在同名标题'; }
	if ( $examples ) { $detail .= ' · ' . implode( '；', $examples ); }
	if ( $count > 4 ) { $detail .= '（仅列前四处）'; }
	if ( $count > 1 ) {
		$detail .= $has_pair ? '。先对照模板的页面标题与构建器的标题组件。若二者确实重复，仅在本页保留一处主标题。若组件是独立章节，可把它的 HTML 标签改为 H2。'
			: '。对照页面模板与正文，保留主要标题，将次级标题按层级调整。';
		$detail .= '来源根据 HTML 推断，未计算主题的 CSS 可见性。先核对实际显示，避免误删正文标题。';
	} elseif ( ! $count || ! $labels ) {
		$detail .= '。请确认模板是否显示了清晰的页面主标题。';
	} else {
		$detail .= public_toc_heading( $xpath );
	}
	$issue = 1 !== $count || ! $labels;
	return public_check( $issue ? '待核对' : '提示', '公开主标题', $detail ) + array( 'rule' => 'public_h1', 'count' => $count, 'single' => 1 === $count && $named ? mb_substr( $single, 0, 200 ) : '' );
}

function public_audit_labels(): array {
	return array( 'public_h1' => '公开页 H1 待核对', 'public_headings' => '公开正文标题层级待核对', 'public_html' => '公开输出待核对' );
}

/** Keep public evidence separate from stored-body rule flags and the recovery workflow. */
function public_audit_flags( array $sample ): array {
	if ( ! empty( $sample['needs_recheck'] ) || ( empty( $sample['observed_html'] ) && '已验证' !== ( $sample['status'] ?? '' ) ) ) { return array(); }
	$flags = array();
	foreach ( (array) ( $sample['content_checks'] ?? array() ) as $check ) {
		if ( ! in_array( $check['status'] ?? '', array( '待处理', '待核对' ), true ) ) { continue; }
		$code = in_array( $check['rule'] ?? '', array( 'public_h1', 'public_headings' ), true ) ? $check['rule'] : 'public_html';
		$flags[$code] = true;
	}
	if ( inspection_report_strings( $sample['errors'] ?? null ) ) { $flags['public_html'] = true; }
	return array_keys( $flags );
}

function public_audit_note( array $sample, array $flags ): string {
	$text = '已验证' === $sample['status'] ? '公开实测' : '公开观测，时效未验证';
	foreach ( $sample['content_checks'] ?? array() as $check ) {
		if ( in_array( 'public_headings', $flags, true ) && 'public_headings' === ( $check['rule'] ?? '' ) ) {
			return $text . ' · 正文标题层级有 ' . (int) ( $check['count'] ?? 0 ) . ' 处待核对';
		}
		if ( in_array( 'public_h1', $flags, true ) && 'public_h1' === ( $check['rule'] ?? '' ) ) {
			return $text . ' · ' . (int) ( $check['count'] ?? 0 ) . ' 个 H1，请核对模板与正文';
		}
	}
	return $text . ' · 请查看公开页面证据';
}

/** Per administrator, short-lived, no extra requests. Never reuse this cache to change ownership. */
function public_audit_history(): array {
	$records = get_transient( 'llq_inspection_audit_' . get_current_user_id() );
	return is_array( $records ) ? array_filter( $records, static function ( $row ) {
		return is_array( $row ) && isset( $row['time'], $row['id'], $row['input_signature'] ) && $row['time'] > time() - HOUR_IN_SECONDS;
	} ) : array();
}

require_once __DIR__ . '/audit-evidence.php';

function remember_public_audit( array $report ): void {
	audit_record_public( $report );
	$records = public_audit_history();
	foreach ( $report as $item ) {
		if ( ! inspection_report_has_content( $item ) || empty( $item['input_signature'] ) ) { continue; }
		$id = $item['id'];
		$url = $id ? get_permalink( $id ) : home_url( '/' );
		if ( ! $url || ! same_url( $url, $item['requested_url'] ?? '' ) ) { continue; }
		unset( $records[$id] );
		if ( ! public_audit_flags( $item ) || ! direct_sample_url( $item['chain'] ?? null, $url ) ) { continue; }
		$row = array_intersect_key( $item, array_flip( array( 'id', 'time', 'status', 'chain', 'context', 'observed_html', 'input_signature', 'note' ) ) );
		$row['content_checks'] = array_slice( array_values( array_filter( $item['content_checks'] ?? array(), static function ( $check ) {
			return in_array( $check['status'] ?? '', array( '待处理', '待核对' ), true );
		} ) ), 0, 8 );
		$row['errors'] = array_map( static function ( $v ) { return wp_html_excerpt( $v, 240, '…' ); }, array_slice( inspection_report_strings( $item['errors'] ?? null ), 0, 4 ) );
		$row['audit_only'] = true;
		$records[$id] = $row;
	}
	set_transient( 'llq_inspection_audit_' . get_current_user_id(), array_slice( $records, -24, null, true ), HOUR_IN_SECONDS );
}

function public_audit_samples( array $items ): array {
	$history = public_audit_history();
	$recent = (array) get_transient( 'llq_inspection_status_' . get_current_user_id() );
	foreach ( $items as $key => $sample ) {
		if ( ! inspection_report_has_content( $sample ) ) { continue; }
		$id = $sample['id'];
		if ( ( $recent[$id][0] ?? 0 ) > ( $sample['time'] ?? 0 ) && ( ! empty( $sample['standard'] ) || same_url( $sample['requested_url'] ?? '', $id ? get_permalink( $id ) : home_url( '/' ) ) ) ) { unset( $items[$key] ); continue; }
		if ( ! empty( $sample['standard'] ) || same_url( $sample['requested_url'] ?? '', $id ? get_permalink( $id ) : home_url( '/' ) ) ) { unset( $history[$id] ); }
	}
	foreach ( $history as $id => $item ) {
		if ( ( $recent[$id][0] ?? 0 ) > $item['time'] ) { continue; }
		if ( $id && ! route_public_post( $id ) ) { continue; }
		if ( $item['input_signature'] !== review_input_signature( $item ) ) { $item['needs_recheck'] = true; }
		$items[] = $item;
	}
	return $items;
}
