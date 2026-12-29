<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Bounded plain text, excluding executable and non-rendered examples. Never store this body. */
function quality_plain_body( \DOMXPath $dom, \DOMNode $root ): string {
	$parts = array();
	$bytes = 0;
	$query = './/text()[normalize-space() and not(ancestor::*[self::script or self::style or self::template or self::noscript or self::nav or self::footer or self::code or self::pre or @hidden or @aria-hidden="true"])]';
	foreach ( $dom->query( $query, $root ) as $text ) {
		$part = trim( $text->nodeValue );
		$bytes += strlen( $part );
		$parts[] = $part;
		if ( $bytes > 32768 || count( $parts ) >= 600 ) { break; }
	}
	return inspection_normalize_text( mb_substr( implode( ' ', $parts ), 0, 12000 ) );
}

function quality_evidence( \DOMXPath $dom, \DOMNode $root, array $fields, string $url, array $context ): array {
	$checks = array();
	$add = static function ( string $code, string $label, string $detail, string $level = '待核对' ) use ( &$checks ) {
		$checks[] = public_check( $level, $label, $detail ) + array( 'rule' => 'quality_' . $code );
	};
	$title = mb_substr( trim( $fields['title'][0]['value'] ?? '' ), 0, 400 );
	$description = mb_substr( trim( $fields['description'][0]['value'] ?? '' ), 0, 600 );
	$heading = $dom->query( '//body//h1[not(ancestor-or-self::*[self::template or @hidden or @aria-hidden="true"])]' )->item( 0 );
	$h1 = $heading ? mb_substr( inspection_normalize_text( $heading->textContent ), 0, 150 ) : '';
	$body = quality_plain_body( $dom, $root );
	$short = mb_strlen( $body ) < 360;
	$error = '~(?:^|\s|[:：！!。|])(?:404(?:\s+(?:error|not found))?|page not found|content (?:removed|not found)|此页不存在|(?:该|此)?(?:页面|网页|内容|文章|商品|产品)(?:已被|已|被)?(?:删除|不存在|找不到|移除))(?=$|[\s。.!！,，:：|–—-])~iu';
	$has_content = $dom->query( './/article//p[string-length(normalize-space(.)) > 100] | .//video | .//form[.//input[@type="password"]]', $root )->length;
	if ( $short && ! $has_content && preg_match( '~^(?:404(?:\s*[-–—:：]?\s*(?:error|not found|page not found))?(?:$|[\s]*[|!。:：–—-])|page not found\b|content (?:removed|not found)\b|(?:该|此)?(?:页面|网页|内容|文章|商品|产品)(?:已被|已|被)?(?:删除|不存在|找不到|移除))~iu', $h1 ?: $title )
		&& ! preg_match( '/教程|解决|修复|指南|如何|how to|troubleshoot|tutorial|guide\b/iu', $title . ' ' . $h1 )
		&& ( preg_match( $error, $body ) || preg_match( '/no longer exists|已被删除|已失效|无法找到/i', $body ) ) ) {
		$add( 'soft404', '疑似内容死链', 'HTTP 200，页面主标题或标题为「' . ( $h1 ?: $title ) . '」，主要文字很少且出现错误提示。请检查该页是否仍提供有效内容。' );
	} elseif ( '' === $body && ! $dom->query( './/img | .//video | .//iframe | .//form | .//audio', $root )->length ) {
		$add( 'empty', '未见主要正文', '服务器返回的主要区域没有可读取的文字。检查脚本渲染、登录要求或空模板，不能据此认定页面已删除。' );
	}
	if ( $dom->query( './/*[self::button or @role="button" or (self::a and (not(@href) or @href="#" or starts-with(@href,"javascript:")))][@data-next or @data-page or @data-load-more or contains(@class,"load-more") or contains(@class,"pagination-next") or contains(.,"加载更多") or contains(.,"下一页") or contains(translate(.,"LOAD MORE","load more"),"load more")]', $root )->length ) {
		$add( 'interactive', '翻页依赖交互', '发现下一页或加载更多控件。请检查页面中是否另有带 href 的链接。按钮本身不会计入可达路径。' );
	}
	foreach ( array( '标题' => $title, '描述' => $description ) as $label => $copy ) {
		if ( ! $copy ) { continue; }
		if ( preg_match( '/\{\{?[^{}]{1,50}\}\}?|%%[\w-]+%%|(?:^|\s)[|｜–—-]\s*[|｜–—-](?:\s|$)|^[|｜–—]\s*|\s*[|｜–—]$/u', $copy, $match ) ) {
			$add( 'slot_' . $label, $label . '疑似模板残留', '见「' . trim( $match[0] ) . '」。请核对变量是否有值、分隔符是否多余。' );
		}
	}
	$parts = preg_split( '/\s*[|｜–—]\s*|\s+-\s+/u', seo_title_key( $title ), -1, PREG_SPLIT_NO_EMPTY );
	if ( count( $parts ) > count( array_unique( $parts ) ) || preg_match( '/(?:^|[\s,，])([\pL\pN]{2,24})(?:[\s,，]+\1){2}(?:$|[\s,，])/iu', $title ) ) {
		$add( 'repeat', '标题用词重复', '检查重复站名或堆叠用词。实测「' . mb_substr( $title, 0, 110 ) . '」。' );
	}
	if ( $title && $description && seo_title_key( $title ) === seo_title_key( $description ) ) {
		$add( 'summary', '摘要照搬标题', '建议补充本页用途、适用范围或能区分同类页面的事实。', '提示' );
	}
	if ( ! empty( $fields['schema'][0]['product_evidence'] ) && 1 === count( $fields['description'] ?? array() )
		&& 1 === count( $fields['title'] ?? array() ) && $h1 && product_description_shell( $description, $h1 ) ) {
		$add( 'product_copy', '商品描述主要重复品名', '除商品名外只见通用引导语。可在负责描述的组件补充已公开的用途、适用对象或一项可核实的区别。', '提示' );
	}
	if ( preg_match( '/(?:下载|download\b)/iu', $title ) && ! preg_match( '/下载|download\b/iu', $body )
		&& ! $dom->query( './/a[@download or contains(@href,"download") or contains(@href,".pdf") or contains(@href,".zip")]', $root )->length ) {
		$add( 'download', '核对下载入口', '标题提到下载，已取样的主要内容中未见下载说明或常见文件链接。请实际点击确认。', '提示' );
	}
	if ( preg_match( '/(?:价格|报价|price list|pricing)/iu', $title ) && ! preg_match( '/价格|报价|询价|联系|price|quot(?:e|ation)|contact|USD|CNY|[$¥￥€]/iu', $body ) ) {
		$add( 'price', '核对价格说明', '标题提到价格，正文样本未见报价或询价说明。按真实销售方式补充即可。', '提示' );
	}
	if ( preg_match( '/(?<!\d)(20\d{2})(?:年|\b)/u', $title, $year ) && $h1
		&& preg_match( '/(?<!\d)(20\d{2})(?:年|\b)/u', $h1, $other ) && $year[1] !== $other[1]
		&& false === strpos( $h1, $year[1] ) ) {
		$add( 'year', '标题与主标题年份不同', '搜索标题为 ' . $year[1] . '，H1 为 ' . $other[1] . '。请核对年份是否指向同一内容。' );
	}
	if ( preg_match( '/教程|分步指南|how to\b|tutorial/iu', $title ) && $short && ! preg_match( '/步骤|第[一二三1-9]步|step\s*\d/iu', $body )
		&& ! $dom->query( './/ol | .//video | .//iframe | .//h2', $root )->length ) {
		$add( 'guide', '核对教程内容', '标题提到教程，简短正文未见常见的步骤或视频。请核对页面是否完整。', '提示' );
	}
	$parts = public_paging_parts( $url );
	if ( ( $parts[2] ?? 1 ) > 1 && ! in_array( $parts[1], array( '/', 'page', 'paged' ), true ) ) {
		$listing = $context['listing'] ?? array();
		$id = (int) ( $context['content_id'] ?? 0 );
		$detail = '检测到参数 ' . $parts[1] . '。尚未确认可用的主列表规则。请核对参数、实际总页数和规范网址分工。';
		if ( ! empty( $context['archive_key'] ) ) {
			$archive = $context['archive_listing'] ?? array();
			$detail = '归档分页 · 参数 ' . $parts[1] . '。';
			if ( $archive ) {
				$detail .= '本组规则要求每页使用自身的规范网址。';
				if ( ! listing_suffix( $archive ) ) { $detail .= '沿用原有标题，连续分页可以同名。'; }
				elseif ( false === strpos( $title, listing_suffix( $archive ) ) ) { $detail .= '预期显示页码，实测未见。请核对缓存和标题分工。'; }
				else { $detail .= '已见预期页码。'; }
				if ( ! empty( $archive['description'] ) ) {
					$detail .= 1 === count( $fields['description'] ?? array() ) && $fields['description'][0]['value'] === $archive['description']
						? '实测描述含预期页码。' : '描述数量或内容与本组规则不同，请检查缓存和描述分工。';
				}
			} elseif ( ! empty( $fields['canonical'] ) ) {
				$detail .= '已有规范网址，请核对目标。若有偏差，请到原输出组件调整。';
			} else {
				$detail .= '未见规范网址。请用本目录第 2 页的真实地址检查归档规则；若标题或描述与第一页相同，可分别勾选页码并预览。不必切换全站分工。';
			}
		} elseif ( $listing && $id ) {
			$detail = '已确认主列表。';
			if ( ! owns_output( 'title', $id ) ) { $detail .= '本站未负责标题，请核对实际输出组件。'; }
			elseif ( ! listing_suffix( $listing ) ) { $detail .= '未勾选标题页码，连续分页可共用标题。'; }
			elseif ( false === strpos( $title, listing_suffix( $listing ) ) ) { $detail .= '已开启标题页码，实测未见预期页码。请核对缓存和最终标题过滤器。'; }
			else { $detail .= '已见预期标题页码。'; }
		}
		$add( 'pager', '分页标题来源', $detail, '提示' );
	}
	return $checks;
}

/** Compare sufficiently long templates within one type. Never group by a model number alone. */
function quality_template_groups( array &$rows, array $finals ): void {
	$sets = array();
	foreach ( $finals as $i ) {
		$row = $rows[$i];
		if ( empty( $row['fresh'] ) || ! empty( $row['alternate'] ) || ! empty( $row['noindex'] ) || empty( $row['map_context']['type'] )
			|| empty( $row['object'] ) || ! empty( $row['map_context']['variant'] ) || ! empty( $row['map_context']['paged'] ) ) { continue; }
		foreach ( array( 'title', 'description' ) as $field ) {
			if ( empty( $row[$field]['key'] ) ) { continue; }
			$value = seo_title_key( $row[$field]['value'] );
			$pattern = preg_replace( '/(?<![\pL\d])\d{1,12}(?![\pL\d])/u', '#', $value );
			if ( $pattern === $value || mb_strlen( str_replace( '#', '', $pattern ) ) < 10 ) { continue; }
			$sets[$field . $row['map_context']['type'] . hash( 'sha256', $pattern )][$row['object']] = array( $i, $field, $row[$field]['key'] );
		}
	}
	foreach ( $sets as $group ) {
		if ( count( array_unique( array_column( $group, 2 ) ) ) < 3 ) { continue; }
		foreach ( $group as list( $i, $field ) ) {
			$rows[$i]['quality'][] = ( 'title' === $field ? '标题' : '描述' ) . '与同类型 ' . ( count( $group ) - 1 ) . ' 页仅数字有差别。若为不同型号、版本或地区，可保留。';
		}
	}
}
