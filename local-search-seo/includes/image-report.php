<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/image-coverage.php';
require_once __DIR__ . '/image-resources.php';

/** Use only visible HTML hints. A component name or a filename alone is not an accessible name. */
function image_control_context( \DOMElement $image, bool &$gallery ): ?\DOMElement {
	$control = null;
	$gallery = false;
	for ( $el = $image; $el instanceof \DOMElement; $el = $el->parentNode ) {
		if ( ! $control && ( 'button' === $el->nodeName || ( 'a' === $el->nodeName && $el->hasAttribute( 'href' ) )
			|| in_array( strtolower( trim( $el->getAttribute( 'role' ) ) ), array( 'button', 'link', 'tab', 'option', 'menuitem' ), true ) ) ) {
			$control = $el;
		}
		if ( preg_match( '/(?:^|[\s_-])(?:gallery|thumbs?|thumbnails?|swiper|slider|carousel|flex-control-thumbs)(?:[\s_-]|$)/i', $el->getAttribute( 'class' ) ) ) {
			$gallery = true;
		}
	}
	return $control;
}

function image_control_named( \DOMElement $control, \DOMXPath $xpath ): bool {
	if ( '' !== trim( $control->getAttribute( 'aria-label' ) ) ) { return true; }
	foreach ( preg_split( '/\s+/', trim( $control->getAttribute( 'aria-labelledby' ) ), 12, PREG_SPLIT_NO_EMPTY ) as $id ) {
		$label = $control->ownerDocument->getElementById( $id );
		if ( $label && $label !== $control && ( '' !== trim( $label->textContent ) || '' !== trim( $label->getAttribute( 'aria-label' ) ) ) ) { return true; }
	}
	foreach ( $xpath->query( './/text()[normalize-space()] | .//img[normalize-space(@alt)]', $control ) as $part ) {
		if ( $part instanceof \DOMText && '' === trim( str_replace( "\xc2\xa0", '', $part->nodeValue ) ) ) { continue; }
		for ( $p = $part instanceof \DOMElement ? $part : $part->parentNode; $p instanceof \DOMElement && $p !== $control; $p = $p->parentNode ) {
			if ( in_array( $p->nodeName, array( 'script', 'style', 'template', 'noscript' ), true ) || $p->hasAttribute( 'hidden' )
				|| 'true' === strtolower( $p->getAttribute( 'aria-hidden' ) ) || preg_match( '/display\s*:\s*none|visibility\s*:\s*hidden/i', $p->getAttribute( 'style' ) ) ) { continue 2; }
		}
		return true;
	}
	return '' !== trim( $control->getAttribute( 'title' ) );
}

/** Count occurrences, not attachments. Keep counts and short filenames, never signed URLs or control text. */
function public_image_report( \DOMXPath $xpath, string $page_url = '' ): array {
	$keys = array();
	$base = $xpath->query( '//head/base[@href]' )->item( 0 );
	if ( $page_url && $base ) { $page_url = inspection_canonical_key( $base->getAttribute( 'href' ), $page_url ); }
	$page_host = strtolower( (string) wp_parse_url( $page_url, PHP_URL_HOST ) );
	$discovery = array( 'standard' => 0, 'fallback' => 0, 'lazy' => 0, 'responsive' => 0, 'external' => 0, 'unmatched' => 0 );
	$total = $missing = $redundant = $empty = $size = $filename = $content_images = $unnamed_controls = 0;
	$examples = $sources = array();
	$groups = array( 'gallery' => 0, 'named' => 0, 'unnamed' => 0, 'decorative' => 0, 'other' => 0 );
	$controls = new \SplObjectStorage();
	$gallery = false;
	foreach ( $xpath->query( '//body//img' ) as $image ) {
		$region = public_anchor_region( $image, false );
		if ( '' === $region ) { continue; }
		++$total;
		$src = trim( $image->getAttribute( 'src' ) );
		$deferred = trim( $image->getAttribute( 'data-src' ) ?: $image->getAttribute( 'data-lazy-src' ) );
		$responsive = trim( $image->getAttribute( 'srcset' ) ) || trim( $image->getAttribute( 'data-srcset' ) )
			|| ( in_array( $image->parentNode->nodeName, array( 'source', 'picture' ), true ) && $xpath->query( 'ancestor::picture[1]//source[@srcset]', $image )->length );
		$label = preg_match( '/^(?:blob|data):/i', $src ) ? '' : rawurldecode( basename( (string) wp_parse_url( $src, PHP_URL_PATH ) ) );
		$label = mb_substr( seo_plain_text( $label ), 0, 90 );
		$alt = inspection_normalize_text( $image->getAttribute( 'alt' ) );
		$decorative = in_array( strtolower( $image->getAttribute( 'role' ) ), array( 'presentation', 'none' ), true );
		$control = image_control_context( $image, $gallery );
		$issue = '';
		if ( '' === $alt && $control && ! isset( $controls[$control] ) ) {
			$controls[$control] = image_control_named( $control, $xpath );
			if ( ! $controls[$control] ) {
				++$unnamed_controls;
				$issue = '操作控件未见名称';
			}
		}
		if ( ! $decorative && ! ( '' === $alt && $control && $controls[$control] ) && ! in_array( $region, array( '导航', '相关推荐' ), true ) ) {
			$standard = '' !== $src && '#' !== $src[0] && ! preg_match( '~^(?!https?://)[a-z][a-z0-9+.-]*:~i', $src );
			if ( $standard || $deferred || $responsive ) { ++$content_images; }
			if ( $responsive ) { ++$discovery['responsive']; }
			if ( $deferred || $image->getAttribute( 'data-srcset' ) ) { ++$discovery['lazy']; }
			if ( $standard ) {
				++$discovery['standard'];
				$host = strtolower( (string) wp_parse_url( $src, PHP_URL_HOST ) );
				if ( ! $host && $page_url && $base ) { $host = strtolower( (string) wp_parse_url( $page_url, PHP_URL_HOST ) ); }
				if ( $page_host && $host && $host !== $page_host ) { ++$discovery['external']; }
			} elseif ( $deferred || $responsive || '' === $src ) {
				++$discovery['fallback'];
				$issue = $issue ? $issue . '，缺少标准 src 回退' : '缺少标准 src 回退';
			}
			if ( $standard && $page_url && strlen( $src ) <= 2048 && strpbrk( $src, '?#' ) === false ) {
				$address = inspection_canonical_key( $src, $page_url );
				if ( isset( $sources[$address] ) ) { ++$sources[$address]['count']; }
				elseif ( $address && count( $sources ) < 24 ) {
					$sources[$address] = array( 'count' => 1, 'index' => $total, 'label' => $label );
				}
			}
			if ( $page_url && ( $standard || $deferred ) ) {
				$key = image_url_key( $standard ? $src : $deferred, $page_url );
				if ( ! $key ) { ++$discovery['unmatched']; }
				elseif ( count( $keys ) < 24 ) { $keys[$key] = true; }
			}
		}
		if ( ! $image->hasAttribute( 'alt' ) && ( $decorative || ( $control && $controls[$control] ) ) ) {
			++$redundant;
		} elseif ( ! $image->hasAttribute( 'alt' ) ) {
			++$missing;
			$issue = $issue ? $issue . '，缺少 Alt 属性' : '缺少 Alt 属性';
		} elseif ( '' === $alt ) {
			++$empty;
			$group = $decorative ? 'decorative' : 'other';
			if ( $control ) { $group = $controls[$control] ? ( $gallery ? 'gallery' : 'named' ) : 'unnamed'; }
			++$groups[$group];
		} elseif ( '' !== $label && ! strcasecmp( $label, $alt ) ) {
			++$filename;
			$issue = '说明与文件名相同';
		}
		if ( ! preg_match( '/^[1-9]\d*$/D', $image->getAttribute( 'width' ) ) || ! preg_match( '/^[1-9]\d*$/D', $image->getAttribute( 'height' ) ) ) {
			++$size;
		}
		if ( $issue && count( $examples ) < 4 ) {
			$examples[] = sprintf( '第 %d 张 · %s · %s', $total, $label ?: '无文件名', $issue );
		}
	}
	$keys = implode( '', array_keys( $keys ) );
	$resources = image_resource_sample( $sources );
	return compact( 'resources', 'redundant', 'keys', 'total', 'missing', 'empty', 'size', 'filename', 'examples', 'groups', 'unnamed_controls', 'content_images', 'discovery' );
}

function public_image_summary( array $info ): string {
	$summary = sprintf( '%d 张，缺少 Alt 属性 %d 张，空 Alt %d 张，说明与文件名相同 %d 张，未声明有效宽高 %d 张。',
		$info['total'], $info['missing'], $info['empty'], $info['filename'], $info['size'] );
	$details = array();
	foreach ( array( 'gallery' => '已命名图库操作', 'named' => '其他已命名操作', 'unnamed' => '操作名待核对', 'decorative' => '标记为装饰', 'other' => '用途待核对' ) as $key => $text ) {
		if ( ! empty( $info['groups'][$key] ) ) { $details[] = $text . ' ' . $info['groups'][$key] . ' 张'; }
	}
	if ( $details ) { $summary .= '空 Alt 分布：' . implode( '，', $details ) . '。'; }
	if ( ! empty( $info['unnamed_controls'] ) ) {
		$summary .= sprintf( '%d 个图片按钮或链接未见操作名称，请在原组件补充用途明确的名称。', $info['unnamed_controls'] );
	}
	if ( ! empty( $info['redundant'] ) ) {
		$summary .= sprintf( '%d 张装饰或已命名操作图片未声明 Alt。可在原组件核对是否使用空 Alt，无需重复撰写。', $info['redundant'] );
	}
	$source = $info['discovery'] ?? array();
	if ( $source && array_sum( $source ) ) {
		$summary .= sprintf( '正文图中，标准 src %d 张，响应式候选 %d 张，脚本延迟加载线索 %d 张。', $source['standard'], $source['responsive'], $source['lazy'] );
		if ( $source['fallback'] ) { $summary .= sprintf( '%d 张未见标准 src 回退。请保留真实图片地址，并核对脚本执行前的 HTML。', $source['fallback'] ); }
		if ( $source['external'] ) { $summary .= sprintf( '%d 张指向其他主机。请核对 CDN 或图源归属，本站图片地图仅收录可验证的本地附件。', $source['external'] ); }
		if ( $source['unmatched'] ) { $summary .= sprintf( '%d 个地址带参数、锚点或不可解析，未作精确匹配。', $source['unmatched'] ); }
	}
	return $summary . image_resource_advice( $info['resources'] ?? array() );
}

function render_coverage_images( array $row ): void {
	$info = $row['images'] ?? array();
	if ( empty( $info['total'] ) ) { return; }
	if ( ! empty( $row['image_map']['label'] ) ) { echo '<p>图片地图 · ' . esc_html( $row['image_map']['label'] ) . '</p>'; }
	echo '<details class="llq-image-proof"><summary>图片 ' . (int) $info['total'] . ' 张';
	if ( ! empty( $info['discovery']['fallback'] ) ) { echo ' · 缺少标准 src ' . (int) $info['discovery']['fallback'] . ' 张'; }
	if ( $info['missing'] ) { echo ' · 缺少 Alt ' . (int) $info['missing'] . ' 张'; }
	if ( ! empty( $info['unnamed_controls'] ) ) { echo ' · 操作名称待核对 ' . (int) $info['unnamed_controls'] . ' 处'; }
	if ( ! empty( $info['resources']['review'] ) ) { echo ' · 资源待核对'; }
	echo '</summary><p>' . esc_html( public_image_summary( $info ) ) . '</p>';
	foreach ( array_merge( $info['examples'], $info['resources']['notes'] ?? array() ) as $example ) { echo '<p>' . esc_html( $example ) . '</p>'; }
	if ( $info['empty'] ) { echo '<p>装饰图、操作名称已说明用途的冗余缩略图可保留空 Alt。仅按 HTML 判断，请在实际页面复核。</p>'; }
	if ( $info['missing'] && preg_match( '/^content:(\d+)$/D', $row['object'] ?? '', $match ) && bulk_eligible( (int) $match[1] ) ) {
		$url = maintenance_url( 'bulk', array( 'mode' => 'images', 'ids' => $match[1] ) );
		echo '<a href="' . esc_url( $url ) . '">查看可补写的正文图片</a><small> · 模板或图库图片请在原组件处理</small>';
	}
	echo '</details>';
}

/** Match an attachment's actual full image or one of its local generated sizes. */
function attachment_alt_suggestion( int $id, string $src ): string {
	if ( ! $id || ! current_user_can( 'read_post', $id ) || ! wp_attachment_is_image( $id ) ) { return ''; }
	$full = schema_attachment_url( $id );
	$src = explode( '?', $src, 2 )[0];
	if ( ! $full || ! canonical_input( $full ) || ! canonical_input( $src ) ) { return ''; }
	if ( $src !== $full ) {
		if ( dirname( $src ) !== dirname( $full ) ) { return ''; }
		$metadata = wp_get_attachment_metadata( $id );
		if ( ! in_array( rawurldecode( basename( $src ) ), array_column( $metadata['sizes'] ?? array(), 'file' ), true ) ) { return ''; }
	}
	$alt = seo_plain_text( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
	return mb_strlen( $alt ) <= 300 ? $alt : '';
}
