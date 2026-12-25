<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/**
 * Compare REP paths as octets (RFC 9309 §2.2.2). Decode unreserved ASCII only.
 * Preserve encoded delimiters and pattern symbols such as %2F, %2A, %24.
 * This key is local to rule matching; never use it to fetch or authorize a URL.
 */
function crawl_match_key( string $value ): string {
	return preg_replace_callback( '/%[0-9a-fA-F]{2}|[\x80-\xff]/', static function ( $match ) {
		if ( '%' !== $match[0][0] ) { return rawurlencode( $match[0] ); }
		$byte = rawurldecode( $match[0] );
		return preg_match( '/[a-zA-Z0-9._~-]/', $byte ) ? $byte : strtoupper( $match[0] );
	}, $value );
}

/** Group exact crawler rules before wildcard rules. Never infer access from the site's own HTTP status. */
function crawl_rule( string $text, string $url, string $agent ): string {
	$text = preg_replace( '/^\xEF\xBB\xBF/', '', $text );
	if ( preg_match( '/<\s*(?:!doctype|html|body)\b|^\s*<[a-z][\w:-]*\b/im', $text )
		|| ( trim( $text ) && ! preg_match( '/^\s*(?:user-agent|sitemap)\s*:/mi', $text ) ) ) {
		return '内容不像 robots.txt，未确认';
	}
	$agents = $specific = $general = array();
	$started = false;
	foreach ( preg_split( '/[\n\r]+/', $text ) as $line ) {
		$pair = explode( ':', trim( explode( '#', $line, 2 )[0] ), 2 );
		if ( count( $pair ) !== 2 ) { continue; }
		$name = strtolower( trim( $pair[0] ) );
		$value = trim( $pair[1] );
		if ( 'user-agent' === $name ) {
			if ( $started ) { $agents = array(); $started = false; }
			$agents[] = strtolower( $value );
			continue;
		}
		if ( ! in_array( $name, array( 'allow', 'disallow' ), true ) ) { continue; }
		$started = true;
		if ( in_array( strtolower( $agent ), $agents, true ) ) { $specific[] = array( $name, $value ); }
		elseif ( in_array( '*', $agents, true ) ) { $general[] = array( $name, $value ); }
	}
	$parts = wp_parse_url( $url );
	$path = ( $parts['path'] ?? '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
	$path = crawl_match_key( $path );
	$length = -1;
	$match = '未见匹配的抓取限制';
	foreach ( $specific ?: $general as list( $name, $value ) ) {
		if ( '' === $value ) { continue; }
		if ( '/' !== $value[0] || strlen( $value ) > 2048 || substr_count( $value, '*' ) > 8 ) { return '存在复杂规则，请人工核对'; }
		$end = '$' === substr( $value, -1 );
		$pattern = crawl_match_key( $end ? substr( $value, 0, -1 ) : $value );
		$regex = str_replace( '\*', '.*', preg_quote( $pattern, '~' ) );
		$hit = preg_match( '~(*LIMIT_MATCH=20000)^' . $regex . ( $end ? '$' : '' ) . '~D', $path );
		if ( false === $hit ) { return '规则无法解析，未确认'; }
		$size = strlen( $pattern ) + (int) $end;
		if ( $hit && ( $size > $length || ( $size === $length && 'allow' === $name ) ) ) {
			$length = $size;
			$match = ( 'allow' === $name ? '允许 · ' : '限制抓取 · ' ) . $name . ' ' . $value;
		}
	}
	return $match;
}

function index_map_evidence( array $result, array $inventory, string $url ): array {
	$found = array();
	$doc = $result['document'] ?? '';
	if ( isset( $inventory[$doc] ) && 'urlset' === $inventory[$doc]['kind'] ) {
		foreach ( $inventory[$doc]['locations'] as $loc => $entry ) {
			if ( $url === $loc ) { $found[] = $doc . ' · 第 ' . implode( '、', $entry['positions'] ) . ' 项'; }
		}
	}
	foreach ( $result['children'] ?? array() as $child ) {
		$found = array_merge( $found, index_map_evidence( $child, $inventory, $url ) );
	}
	return $found;
}

function collect_index_review( array &$items ): void {
	$urls = array_filter( array_column( $items, 'requested_url' ), __NAMESPACE__ . '\inspection_scope' );
	if ( ! $urls ) { return; }
	list( $sources, $robots, $inventory ) = sitemap_sample_bundle( sitemap_review_types( $items ) );
	$root = \WP_Http::make_absolute_url( '/robots.txt', home_url( '/' ) );
	foreach ( $items as &$item ) {
		$url = $item['requested_url'] ?? '';
		if ( ! in_array( $url, $urls, true ) ) { continue; }
		$rows = array();
		foreach ( array_unique( array_merge( array( $url ), $item['chain'] ?? array() ) ) as $hop ) {
			$rules = array();
			foreach ( array( 'Googlebot', 'Baiduspider' ) as $agent ) {
				$rules[$agent] = ! same_url( $root, home_url( '/robots.txt' ) ) ? '域根规则超出本站目录，未确认'
					: ( isset( $robots['body'] ) ? crawl_rule( $robots['body'], $hop, $agent ) : '未确认 · ' . ( $robots['note'] ?? '' ) );
			}
			$maps = array();
			$listed = false;
			foreach ( $sources as $source ) {
				$r = $source['result'];
				$hits = index_map_evidence( $r, $inventory, $hop );
				$listed = $listed || (bool) $hits;
				$maps[] = $source['name'] . ( null === $source['enabled'] ? '' : ( $source['enabled'] ? '（配置开启）' : '（配置关闭）' ) ) . ' · ' . $source['url'] . ' · ' . ( $hits ? '已找到 · ' . implode( '；', $hits ) :
					( isset( $r['kind'] ) ? '已读取的 XML 样本未匹配，不能判定缺失' : '未验证 · ' . ( $r['note'] ?? $r['status'] ) ) );
			}
			$rows[] = compact( 'hop', 'rules', 'maps', 'listed' );
		}
		$item['index_review'] = array( 'time' => time(), 'robots' => $root, 'rows' => $rows );
	}
}

/** HTTP success, robots permission and indexing intent are separate observations. */
function index_review_notes( array $item, array $rows ): array {
	$notes = array();
	foreach ( $rows as $row ) {
		foreach ( $row['rules'] as $agent => $rule ) {
			if ( 0 === strpos( $rule, '限制抓取' ) ) {
				$notes[$agent] = $agent . ' 可能无法抓取。请先核对 robots.txt，爬虫可能看不到页面的索引指令。';
			}
		}
	}
	if ( count( $rows ) > 1 && $rows[0]['listed'] ) { $notes[] = '地图包含跳转前的地址，请核对是否应改为最终网址。'; }
	if ( ! empty( $item['needs_recheck'] ) || '已验证' !== ( $item['status'] ?? '' ) ) {
		$notes[] = ! empty( $item['needs_recheck'] ) ? '未验证当前页面。内容或设置已变化，请重新复检。'
			: '未验证当前页面。' . ( $item['note'] ?? '' ) . ' 请重新复检。';
		return $notes;
	}
	$last = end( $rows );
	$directives = array_merge( $item['fields']['robots'] ?? array(), $item['fields']['X-Robots-Tag'] ?? array() );
	list( $general, $scoped ) = inspection_robot_limits( $directives );
	if ( $general || $scoped ) {
		$notes[] = ( $last['listed'] ? '地图列出了这个地址，但' : '' ) . '响应包含索引限制，请核对适用爬虫和收录意图。';
	}
	$canonical = $item['fields']['canonical'] ?? array();
	if ( count( $canonical ) === 1 && ! same_url( $last['hop'], \WP_Http::make_absolute_url( $canonical[0]['value'], $last['hop'] ) ) ) {
		$notes[] = '规范标签指向其他网址，请核对是否希望当前页独立收录。';
	}
	return array_merge( $notes, $item['errors'] ?? array() );
}

function render_index_review( array $item ): void {
	$data = $item['index_review'] ?? array();
	if ( empty( $data['rows'] ) ) { return; }
	$notes = index_review_notes( $item, $data['rows'] );
	echo '<details class="llq-question llq-index-review"><summary>抓取与索引诊断 · ' . esc_html( wp_date( 'm-d H:i', $data['time'] ) ) . ( $notes ? ' · 请核对' : '' ) . '</summary>';
	foreach ( $notes as $note ) { echo '<p class="llq-index-note">' . esc_html( $note ) . '</p>'; }
	echo '<p class="description">匿名访问与爬虫规则分别核对。地图只匹配实际抽样地址，不代表搜索引擎已收录。</p>';
	foreach ( $data['rows'] as $i => $row ) {
		echo '<h4>' . esc_html( ( $item['hops'][$i]['status'] ?? '未响应' ) . ' · ' . $row['hop'] ) . '</h4>';
		echo '<p class="description">' . esc_html( $data['robots'] ) . '</p>';
		foreach ( $row['rules'] as $agent => $rule ) { echo '<p><strong>' . esc_html( $agent ) . '</strong> · ' . esc_html( $rule ) . '</p>'; }
		foreach ( $row['maps'] as $line ) { echo '<p>' . esc_html( $line ) . '</p>'; }
	}
	echo '<h4>最终响应 · ' . esc_html( ! empty( $item['needs_recheck'] ) ? '设置已变更，需复检' : $item['status'] ) . '</h4>';
	foreach ( array( 'robots' => 'HTML', 'X-Robots-Tag' => 'X-Robots-Tag', 'canonical' => 'Canonical' ) as $key => $label ) {
		$values = array_column( $item['fields'][$key] ?? array(), 'value' );
		if ( 'X-Robots-Tag' === $key && ! $values ) { $values = (array) ( $item['headers']['x-robots-tag'] ?? array() ); }
		// Older reports may contain an empty string as the only header value.
		$values = array_filter( array_map( 'trim', array_filter( $values, 'is_string' ) ), 'strlen' );
		echo '<p><strong>' . esc_html( $label ) . '</strong> · ' . esc_html( $values ? implode( ' / ', $values ) : ( empty( $item['observed_html'] ) ? '未验证' : '未见' ) ) . '</p>';
	}
	echo '</details>';
}
