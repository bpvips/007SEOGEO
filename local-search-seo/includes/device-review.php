<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Use two ordinary clients. This is a server response comparison, not crawler impersonation. */
function device_user_agent( string $device ): string {
	$os = 'mobile' === $device ? 'Linux; Android 13; Mobile' : 'Windows NT 10.0; Win64; x64';
	return 'Mozilla/5.0 (' . $os . ') AppleWebKit/537.36 Chrome/130.0.0.0 ' . ( 'mobile' === $device ? 'Mobile ' : '' ) . 'Safari/537.36 LocalSearchSEO';
}

function device_sample( \DOMXPath $dom, array $fields, string $url ): array {
	$root = geo_public_body( $dom ) ?? $dom->query( '//body' )->item( 0 );
	$text = $root ? quality_plain_body( $dom, $root ) : '';
	$viewport = $dom->query( '//head/meta[translate(@name,"VIEWPORT","viewport")="viewport"]' )->item( 0 );
	$links = $types = $images = array();
	if ( $root ) {
		$base = $dom->query( '//head/base[@href]' )->item( 0 );
		$anchor_base = $base ? canonical_document_url( $base->getAttribute( 'href' ), $url ) : $url;
		$seen = 0;
		foreach ( $dom->query( './/a[@href and not(ancestor::template or ancestor::noscript or ancestor::nav)]', $root ) as $a ) {
			if ( ++$seen > 150 ) { break; }
			$href = explode( '#', $a->getAttribute( 'href' ), 2 )[0];
			$target = canonical_document_url( $href, $anchor_base );
			if ( $target && inspection_scope( $target ) ) { $links[hash( 'sha256', $target )] = true; }
		}
		$seen = 0;
		foreach ( $dom->query( './/img[not(ancestor::template or ancestor::noscript)]', $root ) as $img ) {
			if ( ++$seen > 100 ) { break; }
			$alt = inspection_normalize_text( $img->getAttribute( 'alt' ) );
			if ( $alt || ! $img->hasAttribute( 'alt' ) ) { $images[] = hash( 'sha256', $alt ); }
		}
	}
	foreach ( array_slice( $fields['schema'] ?? array(), 0, 12 ) as $script ) {
		foreach ( inspection_entities( $script['value'] ) as $entity ) {
			foreach ( inspection_schema_types( $entity ) as $type ) { $types[] = mb_substr( $type, 0, 45 ); }
		}
	}
	sort( $types );
	sort( $images );
	ksort( $links );
	$robots = inspection_robot_rules( array_merge( $fields['robots'], $fields['X-Robots-Tag'] ) );
	ksort( $robots );
	foreach ( $robots as &$directives ) { ksort( $directives ); }
	unset( $directives );
	$data = array();
	foreach ( array( 'title' => '标题', 'description' => '描述', 'canonical' => '规范网址' ) as $field => $label ) {
		$values = array_map( __NAMESPACE__ . '\inspection_normalize_text', array_column( $fields[$field], 'value' ) );
		$data[$label] = array( hash( 'sha256', serialize( $values ) ), mb_substr( implode( ' / ', $values ), 0, 100 ) ?: '未发现' );
	}
	$data['索引与跟随'] = array( hash( 'sha256', serialize( $robots ) ), mb_substr( implode( ' / ', array_column( array_merge( $fields['robots'], $fields['X-Robots-Tag'] ), 'value' ) ), 0, 130 ) ?: '未声明' );
	$data['主要文字'] = array( hash( 'sha256', $text ), mb_strlen( $text ) . ' 字' );
	$data['站内链接'] = array( hash( 'sha256', serialize( $links ) ), count( $links ) . ' 个目标' );
	$data['内容图片说明'] = array( hash( 'sha256', serialize( $images ) ), count( $images ) . ' 张' );
	$data['结构化类型'] = array( hash( 'sha256', serialize( $types ) ), mb_substr( implode( '、', $types ), 0, 115 ) ?: '未发现' );
	return array( 'rows' => $data, 'viewport' => $viewport ? mb_substr( $viewport->getAttribute( 'content' ), 0, 150 ) : '' );
}

function device_compare( array $desktop, array $mobile, bool $fresh ): array {
	$notes = array();
	foreach ( $desktop['rows'] as $name => $left ) {
		$right = $mobile['rows'][$name];
		if ( $left[0] !== $right[0] ) {
			$notes[] = $name . '不同（桌面 ' . $left[1] . '，手机 ' . $right[1] . '）';
		}
	}
	if ( ! preg_match( '/\bwidth\s*=\s*device-width\b/i', $mobile['viewport'] ) ) {
		$notes[] = '手机未见自适应 viewport 证据，实测 ' . ( $mobile['viewport'] ?: '未声明' );
	}
	$detail = $notes ? implode( '；', $notes ) . '。请用真实设备复核。' : '本次取样的主要字段未见差异。';
	return public_check( $fresh ? ( $notes ? '待核对' : '提示' ) : '未验证', '手机与桌面', ( $fresh ? '' : '缓存时效未确认。' ) . $detail
		. ' 仅比较服务器 HTML，正文最多 1.2 万字、150 个链接、100 张图片和 12 段图谱。未运行脚本或测量网页体验指标。' ) + array( 'rule' => 'device_compare' );
}

/** Compare the final desktop URL. Do not follow mobile redirects or send cookies. */
function device_review( array &$item, float $deadline ): void {
	$item['check_mobile'] = true;
	$url = ! empty( $item['chain'] ) ? end( $item['chain'] ) : '';
	$note = '缺少可比较的桌面页面。';
	if ( $url && ! empty( $item['desktop'] ) ) {
		$fetch = inspection_fetch( $url, $deadline, false, false, '', 'mobile' );
		$item['mobile_response'] = array( 'code' => $fetch['http_status'] ?? 0, 'time' => time(), 'cache' => $fetch['cache_state'] ?? '' );
		$note = $fetch['note'] ?? '手机响应无法验证。';
		if ( ! empty( $fetch['body'] ) ) {
			$dom = null;
			list( $fields, $errors ) = inspection_parse( $fetch['body'], $fetch['headers'], $url, $dom );
			if ( $dom instanceof \DOMXPath ) {
				$mobile = device_sample( $dom, $fields, $url );
				$sample = device_compare( $item['desktop'], $mobile, '已验证' === $item['status'] && '已验证' === $fetch['status'] );
				if ( $errors ) {
					$sample['detail'] .= ' 手机响应另见 ' . mb_substr( $errors[0], 0, 140 ) . '。';
					if ( '提示' === $sample['status'] ) { $sample['status'] = '待核对'; }
				}
				$item['content_checks'][] = $sample;
				return;
			}
			$note = '无法解析手机响应的 HTML。';
		}
	}
	$item['content_checks'][] = public_check( '未验证', '手机与桌面', $note . ' 可单独选择一页重试。' );
}

function render_device_response( array $item ): void {
	$result = $item['mobile_response'] ?? array();
	if ( ! $result ) { return; }
	$cache = array( 'fresh' => '时效有依据', 'cached' => '缓存命中' );
	echo '<p>手机样本 · ' . esc_html( wp_date( 'Y-m-d H:i:s', $result['time'] ) . ' · ' . ( $result['code'] ? 'HTTP ' . $result['code'] : '响应未确认' ) . ' · ' . ( $cache[$result['cache']] ?? '时效未确认' ) ) . '</p>';
}
