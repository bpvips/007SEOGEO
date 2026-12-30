<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/seo-suites.php';

require_once __DIR__ . '/coverage-evidence.php';

require_once __DIR__ . '/audit-public.php';
require_once __DIR__ . '/image-report.php';
require_once __DIR__ . '/public-quality.php';
require_once __DIR__ . '/date-evidence.php';

function public_check( string $status, string $label, string $detail ): array {
	return compact( 'status', 'label', 'detail' );
}

function public_description_advice( array $descriptions, string $owner ): string {
	if ( 1 !== count( $descriptions ) ) { return ''; }
	$value = (string) ( $descriptions[0]['value'] ?? '' );
	if ( ! brief_description( $value ) ) { return ''; }
	$advice = sprintf( '本次读取的描述只有 %d 个非空白字符。可补充用途、适用对象或关键规格，已说清可保留。', description_length( $value ) );
	if ( 'external' === $owner ) { $advice .= ' 请在原组件的描述、摘要或模板中调整，保留当前分工。'; }
	elseif ( in_array( $owner, seo_suite_names(), true ) ) { $advice .= ' 请先核对 ' . $owner . ' 的描述设置。'; }
	elseif ( 'local' !== $owner ) { $advice .= ' 请先核实描述来源。'; }
	return $advice;
}

function public_content_report( \DOMXPath $xpath, array $fields, string $url, array $context, ?array $images = null ): array {
	$checks = $targets = array();
	$root = geo_public_body( $xpath ) ?? $xpath->query( '//body' )->item( 0 );
	$area = 'not(ancestor-or-self::*[@hidden or @aria-hidden="true" or self::template or self::noscript])';
	$checks[] = public_heading_check( $xpath );
	if ( $root && in_array( $context['kind'] ?? '', array( 'post', 'page', 'static_home' ), true ) ) {
		$outline = public_outline_check( $xpath, $root );
		if ( $outline ) { $checks[] = $outline; }
	}
	if ( in_array( $context['kind'] ?? '', array( 'category', 'tag', 'taxonomy', 'post_type_archive', 'posts_archive' ), true ) ) {
		$template = archive_outline_check( $xpath );
		if ( $template ) { $checks[] = $template; }
		$empty = empty_archive_note( $context, $xpath );
		if ( $empty ) { $checks[] = public_check( '待核对', '空分类入口', $empty ) + array( 'rule' => 'quality_term' ); }
	}
	$description_advice = public_description_advice( $fields['description'] ?? array(), isset( $context['content_id'] ) ? output_owner( 'description', (int) $context['content_id'] ) : 'unknown' );
	if ( '' !== $description_advice ) {
		$checks[] = public_check( '提示', '公开描述较简短', $description_advice ) + array( 'rule' => 'public_brief' );
	}
	if ( $root ) { $checks = array_merge( $checks, quality_evidence( $xpath, $root, $fields, $url, $context ) ); }
	$images = $images ?? public_image_report( $xpath, $url );
	$checks[] = public_check( $images['missing'] || $images['filename'] || ! empty( $images['unnamed_controls'] ) || ! empty( $images['discovery']['fallback'] ) || ! empty( $images['resources']['review'] ) ? '待核对' : '提示', '公开图片',
		public_image_summary( $images ) . '装饰图可保留空 Alt。' . implode( '；', array_merge( $images['examples'], $images['resources']['notes'] ?? array() ) ) );
	foreach ( array_merge( $fields['robots'], $fields['X-Robots-Tag'] ) as $row ) {
		if ( preg_match( '/(?:^|[,\s:])(?:nosnippet|max-snippet\s*:\s*0)(?=[,\s]|$)/i', $row['value'] ) ) {
			$checks[] = public_check( '待核对', '摘要使用受限', mb_substr( $row['value'], 0, 160 ) . '。请核对限制的爬虫范围及发布意图。' );
		} elseif ( preg_match( '/max-snippet\s*:\s*(\d+)/i', $row['value'], $match ) ) {
			$checks[] = public_check( '提示', '摘要字数限制', $match[1] );
		}
	}
	$excluded = $xpath->query( '//body//*[@data-nosnippet]' );
	if ( $excluded->length ) { $checks[] = public_check( '提示', '局部摘要限制', sprintf( '%d 个区域声明了 data-nosnippet。', $excluded->length ) ); }

	$page_parts = public_paging_parts( $url );
	$paged = ( $context['paged'] ?? 1 ) > 1 || ( $page_parts[2] ?? 1 ) > 1;
	if ( $paged ) {
		$observation = pagination_observation( $fields, $url );
		$notes = $observation['notes'] ?? array();
		$checks[] = public_check( $notes ? '待核对' : '提示', '分页与规范网址',
			sprintf( '第 %d 页。', (int) ( $observation['number'] ?? $context['paged'] ?? 1 ) )
			. ( $notes ? implode( ' ', $notes ) : '请核实目录的实际分页链接。' )
			. ' 同一序列可共用标题和描述。筛选、排序和独立列表须分别核对。' );
	}
	if ( ! isset( $context['content_id'] ) && in_array( $context['kind'], array( 'category', 'tag', 'taxonomy', 'post_type_archive' ), true ) ) {
		foreach ( array( 'title' => '标题', 'description' => '描述', 'canonical' => '规范地址' ) as $key => $name ) {
			if ( $paged && 'canonical' === $key ) { continue; }
			if ( '' === trim( $fields[$key][0]['value'] ?? '' ) ) { $checks[] = public_check( '待核对', '分类归档', '未检测到' . $name ); }
		}
	}
	$base = $xpath->query( '//head/base[@href]' )->item( 0 );
	$base_url = $base ? \WP_Http::make_absolute_url( $base->getAttribute( 'href' ), $url ) : $url;
	$canonical = trim( $fields['canonical'][0]['value'] ?? '' );
	if ( $canonical ) {
		$target = (string) \WP_Http::make_absolute_url( $canonical, $base_url );
		if ( ! same_url( $target, $url ) ) {
			$checks[] = public_check( '提示', '首选地址指向其他页面', $target );
			if ( is_string( $target ) && strlen( $target ) <= 2048 ) { $targets[$target] = '规范地址'; }
		}
	}
	$count = 0;
	foreach ( $xpath->query( './/a[@href and ' . $area . ']', $root ) as $anchor ) {
		$href = trim( $anchor->getAttribute( 'href' ) );
		if ( '' === $href || '#' === $href[0] || preg_match( '~^(?!https?:)[a-z][a-z0-9+.-]*:~i', $href ) ) { continue; }
		$link = \WP_Http::make_absolute_url( explode( '#', $href, 2 )[0], $base_url );
		if ( ! is_string( $link ) || strlen( $link ) > 2048 || same_url( $link, $url ) || ! inspection_scope( $link ) ) { continue; }
		++$count;
		if ( count( $targets ) < 24 && ! isset( $targets[$link] ) ) {
			$targets[$link] = wp_html_excerpt( geo_text( $anchor->textContent ), 70, '…' ) ?: '无文字链接';
		}
	}
	$checks[] = public_check( '提示', '主要内容内链', sprintf( '识别到 %d 处指向本站其他页面的链接。', $count ) );
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- 保留公开 HTML 复检扩展点。
	$extra = apply_filters( 'llq_seo_public_checks', array(), $xpath, $url, $context );
	foreach ( (array) $extra as $row ) {
		if ( is_string( $row['label'] ?? null ) && is_string( $row['detail'] ?? null ) && in_array( $row['status'] ?? '', array( '待处理', '待核对', '提示', '未验证', '通过' ), true ) ) {
			$checks[] = public_check( $row['status'], $row['label'], $row['detail'] );
		}
	}
	$dates = public_date_evidence( $xpath, $fields );
	$checks = array_merge( $checks, date_evidence_checks( $dates ) );
	return compact( 'checks', 'targets', 'dates' );
}

/** Only user-requested, anonymous, same-site GETs. Never follow an unverified redirect. */
function check_public_targets( array &$report, array $targets, float $deadline ): void {
	$remaining = 5;
	$seen = array();
	foreach ( $targets as $index => $links ) {
		$sampled = 0;
		foreach ( $links as $url => $anchor ) {
			if ( wp_parse_url( $url, PHP_URL_QUERY ) !== null || ! inspection_scope( $url ) || ! maintenance_path( wp_parse_url( $url, PHP_URL_PATH ) ?: '/' ) ) { continue; }
			if ( ! isset( $seen[$url] ) ) {
				if ( $remaining <= 0 || microtime( true ) >= $deadline ) { break; }
				// A redirect is recorded as evidence. Do not automatically request its destination.
				--$remaining;
				$response = public_probe_get( $url, min( 2, max( 0.1, $deadline - microtime( true ) ) ), 131072 );
				$seen[$url] = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			}
			++$sampled;
			$code = $seen[$url];
			$state = in_array( $code, array( 404, 410 ), true ) ? '待处理' : '未验证';
			if ( $code >= 200 && $code < 300 ) { $state = '通过'; }
			elseif ( $code >= 300 && $code < 400 ) { $state = '待核对'; }
			$exclusion = in_array( $code, array( 404, 410 ), true ) ? map_exclusion_label( $url ) : '';
			$hint = $exclusion ? ' · ' . $exclusion . '，但本页仍有引用。' : '';
			$report[$index]['content_checks'][] = public_check( $state, $anchor, ( $code ? 'HTTP ' . $code : '无法确认响应' ) . ' · ' . $url . $hint ) + array( 'target' => $url );
		}
		$report[$index]['content_checks'][] = public_check( '提示', '链接抽查范围', sprintf( '本页抽查 %d 个地址。仅检查本站无查询参数的内容路径，未抽查的地址不作结论。', $sampled ) );
	}
}

function render_public_checks( array $item ): void {
	$checks = $item['content_checks'];
	$open = array_intersect( array( '待处理', '待核对' ), array_column( $checks, 'status' ) );
	echo '<details class="llq-public-checks"' . ( $open ? ' open' : '' ) . '><summary>' . esc_html__( '正文、图片与设备对照', 'local-search-seo' ) . '</summary>';
	echo '<ul class="llq-evidence-list">';
	foreach ( $checks as $row ) {
		echo '<li>' . wp_kses_post( workspace_status( $row['status'] ) ) . ' <strong>' . esc_html( $row['label'] ) . '</strong> ' . esc_html( $row['detail'] ) . '</li>';
	}
	echo '</ul>';
	if ( in_array( 'quality_pager', array_column( $checks, 'rule' ), true ) ) {
		if ( ! empty( $item['context']['archive_key'] ) ) {
			$address = $item['requested_url'] ?? '';
			$parts = public_paging_parts( $address );
			$query = 2 === ( $parts[2] ?? 0 ) && public_source_url( $address ) ? array( 'archive_url' => $address ) : array();
			echo '<p><a href="' . esc_url( archive_admin_url( $query ) ) . '">核对这个归档的分页分工</a></p>';
		} else {
			echo '<p><a href="' . esc_url( listing_admin_url() ) . '">核对独立页面的分页设置</a></p>';
		}
	}
	$chain = inspection_report_strings( $item['chain'] ?? null );
	if ( $chain ) {
		echo '<button hidden type="button" class="button" data-llq-robots-path="' . esc_url( end( $chain ) ) . '">' . esc_html__( '核对本页抓取权限', 'local-search-seo' ) . '</button> <span role="status"></span>';
	}
	echo '</details>';
}
