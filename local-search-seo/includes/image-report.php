<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Count occurrences in the response, not attachments. Never keep signed image URLs. */
function public_image_report( \DOMXPath $xpath ): array {
	$total = $missing = $empty = $size = $filename = 0;
	$examples = array();
	foreach ( $xpath->query( '//body//img' ) as $image ) {
		if ( '' === public_anchor_region( $image, false ) ) { continue; }
		++$total;
		$src = $image->getAttribute( 'src' ) ?: $image->getAttribute( 'data-src' );
		$label = preg_match( '/^(?:blob|data):/i', $src ) ? '' : rawurldecode( basename( (string) wp_parse_url( $src, PHP_URL_PATH ) ) );
		$label = mb_substr( seo_plain_text( $label ), 0, 90 );
		$alt = inspection_normalize_text( $image->getAttribute( 'alt' ) );
		$issue = '';
		if ( ! $image->hasAttribute( 'alt' ) ) {
			++$missing;
			$issue = '缺少 Alt 属性';
		} elseif ( '' === $alt ) {
			++$empty;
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
	return compact( 'total', 'missing', 'empty', 'size', 'filename', 'examples' );
}

function public_image_summary( array $info ): string {
	return sprintf( '%d 张，缺少 Alt 属性 %d 张，空 Alt %d 张，说明与文件名相同 %d 张，未声明有效宽高 %d 张。',
		$info['total'], $info['missing'], $info['empty'], $info['filename'], $info['size'] );
}

function render_coverage_images( array $row ): void {
	$info = $row['images'] ?? array();
	if ( empty( $info['total'] ) ) { return; }
	echo '<details class="llq-image-proof"><summary>图片 ' . (int) $info['total'] . ' 张';
	if ( $info['missing'] ) { echo ' · 缺少 Alt ' . (int) $info['missing'] . ' 张'; }
	echo '</summary><p>' . esc_html( public_image_summary( $info ) ) . '</p>';
	foreach ( $info['examples'] as $example ) { echo '<p>' . esc_html( $example ) . '</p>'; }
	if ( $info['empty'] ) { echo '<p>空 Alt 可用于装饰图，请保留有意设置的空值。</p>'; }
	if ( $info['missing'] && preg_match( '/^content:(\d+)$/D', $row['object'], $match ) && bulk_eligible( (int) $match[1] ) ) {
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
