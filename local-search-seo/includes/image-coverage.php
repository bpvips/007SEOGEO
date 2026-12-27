<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

// Exact comparison only. Never persist an image URL or query parameters, even as a sample.
function image_url_key( string $url, string $base = '' ): string {
	if ( '' === $url || strlen( $url ) > 2048 || strpbrk( $url, '?#' ) !== false || preg_match( '/^(?:blob|data):/i', $url ) ) { return ''; }
	$key = inspection_canonical_key( $url, $base );
	return '' === $key ? '' : hash( 'sha256', $key );
}

/** Count distinct image locations. Malformed image markup cannot establish coverage. */
function image_xml_entry( \DOMElement $entry, ?array &$evidence = null ): int {
	$ns = 'http://www.google.com/schemas/sitemap-image/1.1';
	$images = array();
	foreach ( $entry->childNodes as $node ) {
		if ( ! $node instanceof \DOMElement || 'image' !== $node->localName || $ns !== $node->namespaceURI ) { continue; }
		$urls = array();
		foreach ( $node->childNodes as $loc ) {
			if ( $loc instanceof \DOMElement && 'loc' === $loc->localName && $ns === $loc->namespaceURI ) {
				$urls[] = trim( $loc->textContent );
			}
		}
		if ( count( $urls ) !== 1 || strlen( $urls[0] ) > 2048 || ! filter_var( $urls[0], FILTER_VALIDATE_URL ) ) { return -1; }
		$parts = wp_parse_url( $urls[0] );
		if ( ! in_array( $parts['scheme'] ?? '', array( 'https', 'http' ), true ) || empty( $parts['host'] ) || isset( $parts['user'] ) ) { return -1; }
		$images[ $urls[0] ] = true;
	}
	if ( $images && null !== $evidence ) {
		$keys = '';
		foreach ( array_slice( array_keys( $images ), 0, 100 ) as $url ) {
			$keys .= image_url_key( $url );
		}
		$evidence['image_keys'] = $keys;
	}
	return count( $images );
}

/** Prefer a real image child listed in the index, within the existing XML request budget. */
function image_map_preferences( array $preferred ): array {
	$types = array_slice( $preferred, 0, 2 );
	if ( image_map_enabled() ) {
		$types[] = 'llqimages-page';
	}
	return $types;
}

/** Both pretty and plain WordPress sitemap URLs. Do not use a filename to establish ownership. */
function image_child_parts( string $url ): array {
	$parts = wp_parse_url( $url );
	$query = array();
	parse_str( (string) ( $parts['query'] ?? '' ), $query );
	$file = basename( $parts['path'] ?? '' );
	if ( preg_match( '/^wp-sitemap-llqimages-([a-z0-9_-]+)-([1-9]\d{0,7})\.xml$/D', $file, $found ) ) {
		return array( $found[1], (int) $found[2] );
	}
	if ( 'llqimages' === ( $query['sitemap'] ?? '' ) && is_string( $query['sitemap-subtype'] ?? null )
		&& preg_match( '/^[a-z0-9_-]+$/D', $query['sitemap-subtype'] ) && is_string( $query['paged'] ?? null )
		&& preg_match( '/^[1-9]\d{0,7}$/D', $query['paged'] ) ) {
		return array( $query['sitemap-subtype'], (int) $query['paged'] );
	}
	return array();
}

function image_page_key( string $url ): string {
	return hash( 'sha256', inspection_canonical_key( $url, '' ) );
}

/** Summarize only actual XML. Missing membership requires a complete local subtype, never a partial index. */
function image_map_digest( array $inventory, array $sources ): array {
	$digest = array( 'listed' => array(), 'keys' => array(), 'complete' => array(), 'total' => 0, 'sampled' => 0, 'limited' => false );
	$core = $sources['core'] ?? array();
	$index = $core['url'] ?? '';
	$root = $inventory[$index] ?? array();
	$owned = ! empty( $core['enabled'] ) && image_map_enabled() && 'sitemapindex' === ( $root['kind'] ?? '' )
		&& empty( $root['invalid'] ) && empty( $root['publisher'] );
	$children = array();
	if ( $owned ) {
		foreach ( $root['locations'] as $url => $loc ) {
			$parts = image_child_parts( $url );
			if ( ! $parts || ! inspection_scope( $url ) ) { continue; }
			list( $type, $number ) = $parts;
			$map = $inventory[$url] ?? array();
			$ok = 1 === ( $loc['count'] ?? 0 ) && 'urlset' === ( $map['kind'] ?? '' ) && ! empty( $map['locations'] ) && empty( $map['invalid'] );
			foreach ( $map['locations'] ?? array() as $row ) {
				if ( ( $row['count'] ?? 0 ) !== 1 || ( $row['image_data'] ?? -1 ) < 1 ) { $ok = false; break; }
			}
			$children[$type][$number] = ! isset( $children[$type][$number] ) && $ok;
			++$digest['total'];
			if ( $ok ) { ++$digest['sampled']; }
		}
	}
	$remaining = 4096 * 64;
	foreach ( $inventory as $map ) {
		if ( 'urlset' !== $map['kind'] ) { continue; }
		foreach ( $map['locations'] as $url => $row ) {
			$count = $row['image_data'] ?? 0;
			if ( $count < 1 || ! inspection_scope( $url ) ) { continue; }
			if ( count( $digest['listed'] ) >= 2000 ) { $digest['limited'] = true; break 2; }
			$key = image_page_key( $url );
			// Never add up the same page repeated in two maps.
			$digest['listed'][$key] = max( $count, $digest['listed'][$key] ?? 0 );
			$fingerprints = $row['image_keys'] ?? '';
			if ( '' !== $fingerprints && strlen( $fingerprints ) <= $remaining ) {
				$digest['keys'][$key] = ( $digest['keys'][$key] ?? '' ) . $fingerprints;
				$remaining -= strlen( $fingerprints );
			}
		}
	}
	if ( ! $digest['limited'] ) {
		foreach ( $children as $type => $pages ) {
			if ( ! in_array( false, $pages, true ) && count( $pages ) === max( array_keys( $pages ) ) && ! image_map_pending( (string) $type ) ) {
				$digest['complete'][$type] = true;
			}
		}
	}
	return $digest;
}

/** Called only for the post currently being sampled. Never enumerate posts or load the map provider's ID cache. */
function image_coverage_context( array $context ): array {
	$id = (int) ( $context['content_id'] ?? 0 );
	if ( ! $id ) { return array(); }
	$post = get_post( $id );
	if ( ! $post instanceof \WP_Post || ! route_public_post( $id ) || is_layout_type( $post->post_type ) ) { return array(); }
	$type = $post->post_type;
	$rules = (array) get_option( 'llq_map_exclusions' );
	$social = social_profile( $id );
	$reason = '';
	$literal = false;
	if ( ! empty( $rules['urls'] ) ) {
		$path = rtrim( (string) get_permalink( $id ), '/' );
		foreach ( $rules['urls'] as $excluded ) {
			if ( is_string( $excluded ) && $path === rtrim( $excluded, '/' ) ) { $literal = true; break; }
		}
	}
	if ( ! empty( $social['omit'] ) ) { $reason = '已在「分享与图片」排除'; }
	elseif ( $literal || in_array( $type, $rules['types'] ?? array(), true ) || in_array( $id, $rules['posts'] ?? array(), true ) ) { $reason = '已从核心内容地图排除'; }
	elseif ( has_local_noindex( $id ) || has_local_alternate_canonical( $id, (string) get_permalink( $id ) ) ) { $reason = '本站设置不收录或另有首选地址'; }
	elseif ( 'product' === $type && function_exists( 'wc_get_product' ) && did_action( 'woocommerce_init' ) ) {
		$product = wc_get_product( $id );
		if ( ! $product || ! $product->is_visible() ) { $reason = '商品未公开展示'; }
	}
	$primary = ! empty( $social['primary'] ) || (bool) get_post_thumbnail_id( $post );
	$markup = false !== stripos( $post->post_content, '<img' );
	return compact( 'type', 'reason', 'primary', 'markup' );
}

/** Page-level membership only. A listed page does not prove that any particular image is indexed. */
function image_coverage_result( array $row, array $digest ): array {
	$info = $row['images']['eligibility'] ?? array();
	$type = $info['type'] ?? '';
	$key = image_page_key( $row['final'] );
	$count = $digest['listed'][$key] ?? 0;
	if ( ! empty( $info['reason'] ) ) {
		return array( 'state' => 'excluded', 'label' => $info['reason'] . ( $count ? '，但抽样 XML 仍有图片，请核对来源和缓存。' : '。' ) );
	}
	if ( ! empty( $row['noindex'] ) || ! empty( $row['alternate'] ) ) {
		return array( 'state' => 'excluded', 'label' => '公开响应含 noindex 或指向其他规范地址，先确认收录意图。' );
	}
	if ( empty( $row['fresh'] ) ) {
		return array( 'state' => 'unknown', 'label' => ( $count ? 'XML 已见本页。' : '' ) . '页面缓存时效未确认，暂不计入对照。' );
	}
	if ( $count ) {
		$result = array( 'state' => 'listed', 'label' => sprintf( '抽样 XML 已列出本页，单份最多 %d 个图片地址。', $count ) );
		$html_keys = $row['images']['keys'] ?? '';
		$xml_keys = $digest['keys'][$key] ?? '';
		if ( $html_keys && $xml_keys ) {
			$keys = str_split( $html_keys, 64 );
			$result['tested'] = count( $keys );
			$result['matched'] = count( array_intersect( $keys, str_split( $xml_keys, 64 ) ) );
			$result['label'] .= sprintf( '图片地址精确匹配 %d / %d。', $result['matched'], $result['tested'] );
		}
		return $result;
	}
	if ( ! $type || empty( $digest['complete'][$type] ) ) {
		return array( 'state' => 'unknown', 'label' => '尚未取得完整的对应类型图片子地图。请在「系统设置 → 站点地图」核对开关、负责方及抽样结果。' );
	}
	$tip = empty( $info['primary'] ) && empty( $info['markup'] )
		? '保存正文未见 img，也未指定主图。若图片由模板输出，可在「分享与图片」指定本站媒体库主图。'
		: '检查图片是否对应本站媒体库附件。核对页内图片来源、模板、CDN 及地图缓存后再检测。';
	return array( 'state' => 'missing', 'gap' => true, 'label' => '该类型已读取的全部图片子地图均未列出本页。' . $tip );
}

function image_coverage_enrich( array &$rows ): array {
	$report = (array) get_transient( 'llq_sitemap_' . get_current_user_id() );
	$valid = ( $report['time'] ?? 0 ) > time() - HOUR_IN_SECONDS && ( $report['scope'] ?? array() ) === get_option( 'llq_map_exclusions', array() );
	$digest = $valid ? (array) ( $report['image_map'] ?? array() ) : array();
	$enabled = image_map_enabled();
	if ( ! $enabled ) { unset( $digest['complete'] ); }
	$config = (array) get_option( 'llq_image_map', array() );
	$mode = $enabled ? 'local' : ( empty( $config['enabled'] ) ? 'off' : 'paused' );
	$summary = array( 'listed' => 0, 'missing' => 0, 'excluded' => 0, 'unknown' => 0, 'time' => $digest ? $report['time'] : 0 );
	$summary += array( 'mode' => $mode, 'other_evidence' => ! empty( $digest['listed'] ), 'skipped' => 0 );
	$summary += array( 'tested' => 0, 'matched' => 0, 'gallery' => 0, 'unnamed' => 0 );
	foreach ( coverage_finals( $rows ) as $offset ) {
		$row = $rows[$offset];
		$summary['gallery'] += $row['images']['groups']['gallery'] ?? 0;
		$summary['unnamed'] += $row['images']['unnamed_controls'] ?? 0;
		if ( empty( $row['images']['content_images'] ) || empty( $row['images']['eligibility'] ) || $row['url'] !== $row['final'] ) { continue; }
		$result = image_coverage_result( $row, $digest );
		if ( ! $enabled && 'unknown' === $result['state'] && empty( $digest['listed'][image_page_key( $row['final'] )] ) ) {
			// Don't count an unused feature as an error. Third party hits remain visible.
			++$summary['skipped'];
			unset( $rows[$offset]['image_map'] );
			continue;
		}
		$rows[$offset]['image_map'] = $result;
		++$summary[$result['state']];
		$summary['tested'] += $result['tested'] ?? 0;
		$summary['matched'] += $result['matched'] ?? 0;
	}
	$denominator = $summary['listed'] + $summary['missing'];
	$summary['percent'] = $denominator ? round( 100 * $summary['listed'] / $denominator, 1 ) : null;
	return $summary;
}

function render_image_coverage_summary( array $summary ): void {
	$total = $summary['listed'] + $summary['missing'] + $summary['excluded'] + $summary['unknown'];
	if ( $summary['gallery'] || $summary['unnamed'] ) {
		echo '<p>' . esc_html( sprintf( '已命名图库操作中的空 Alt %d 处 · 操作名称待核对 %d 处', $summary['gallery'], $summary['unnamed'] ) ) . '</p>';
	}
	$local = 'local' === ( $summary['mode'] ?? 'local' );
	if ( ! $local ) {
		$message = 'off' === $summary['mode'] ? '本站图片地图未启用' : '本站图片地图已暂停，请核对地图分工和站点可见性';
		if ( ! empty( $summary['other_evidence'] ) ) {
			$message .= '。仅展示已采样的 XML 证据，未匹配的网址不判缺失';
		} else {
			$message .= '。本轮不计算图片覆盖率，正文图片检查仍可用';
		}
		echo '<p>' . esc_html( $message ) . '。<a href="' . esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-sitemap-status' ) ) . '">查看地图设置</a></p>';
		if ( empty( $summary['other_evidence'] ) ) { return; }
	}
	if ( ! $total ) { return; }
	if ( ! $local || null === $summary['percent'] ) {
		$line = sprintf( '已匹配 %d 页 · 已排除 %d 页 · 时效或范围待核对 %d 页', $summary['listed'], $summary['excluded'], $summary['unknown'] );
		echo '<p>' . esc_html( $line ) . '。';
		if ( $local ) { echo '<a href="' . esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-sitemap-status' ) ) . '">重新抽查图片子地图</a>'; }
		echo '</p>';
		return;
	}
	$rate = $summary['percent'] . '%';
	echo '<details class="llq-coverage-help"><summary>' . esc_html( sprintf( '图片地图 · 样本页面覆盖率 %s（%d / %d 页） · 实测未列 %d · 已排除 %d · 未确认 %d',
		$rate, $summary['listed'], $summary['listed'] + $summary['missing'], $summary['missing'], $summary['excluded'], $summary['unknown'] ) ) . '</summary>';
	echo '<p>仅对照本轮含图片的内容页，按网址去重。分母为 XML 已列出和完整子地图实测未列的页面，不含排除或未确认项。不能据此判断搜索引擎收录。</p>';
	if ( $summary['tested'] ) {
		echo '<p>' . esc_html( sprintf( '已列出页面中，图片地址精确匹配 %d / %d。每页最多比对 24 个公开图片地址和每份 XML 前 100 个地址，带参数的图片不参与。缩略图、原图和 CDN 地址可能不同。', $summary['matched'], $summary['tested'] ) ) . '</p>';
	}
	if ( $summary['time'] ) { echo '<p>地图采样 ' . esc_html( wp_date( 'm-d H:i', $summary['time'] ) ) . '</p>'; }
	echo '<a href="' . esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-sitemap-status' ) ) . '">核对站点地图</a></details>';
}
