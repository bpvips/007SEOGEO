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

/**
 * Compare literal segments rather than executing a regex built from the site's
 * robots.txt. Both callers use the same encoded path and count the terminal $.
 */
function crawl_path_matches( string $path, string $pattern, bool $end ): bool {
	$parts = explode( '*', $pattern );
	$first = array_shift( $parts );
	if ( 0 !== strpos( $path, $first ) ) { return false; }
	$pos = strlen( $first );
	foreach ( $parts as $i => $piece ) {
		if ( $end && count( $parts ) === $i + 1 ) {
			$offset = strlen( $path ) - strlen( $piece );
			return $offset >= $pos && $piece === substr( $path, $offset );
		}
		if ( '' === $piece ) { continue; }
		$start = strpos( $path, $piece, $pos );
		if ( false === $start ) { return false; }
		$pos = $start + strlen( $piece );
	}
	return ! $end || $pos === strlen( $path );
}

/** Group exact crawler rules first. Yahoo Slurp uses its first matching group. */
function crawl_rule( string $text, string $url, string $agent ): string {
	if ( strlen( $text ) > 512000 ) { return '超过 500 KiB，未确认'; }
	$text = preg_replace( '/^\xEF\xBB\xBF/', '', $text );
	if ( preg_match( '/<\s*(?:!doctype|html|body)\b|^\s*<[a-z][\w:-]*\b/im', $text )
		|| ! preg_match( '//u', $text ) || false !== strpos( $text, "\0" ) ) {
		return '内容不像 robots.txt，未确认';
	}
	$parts = wp_parse_url( $url );
	$path = crawl_match_key( ( $parts['path'] ?? '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' ) );
	$agent = strtolower( $agent );
	$slurp = 'slurp' === $agent;
	$group = $priority = $selected = $rank = $lines = 0;
	$start = $recognized = $nonempty = $complex = false;
	$length = -1;
	$match = '未见匹配的抓取限制';
	foreach ( preg_split( '/[\n\r]+/', $text, 32769 ) as $line ) {
		if ( ++$lines > 32768 ) { return '超过 32,768 行，未确认'; }
		$line = trim( explode( '#', $line, 2 )[0] );
		if ( '' === $line ) { continue; }
		$nonempty = true;
		$pair = explode( ':', $line, 2 );
		if ( 2 !== count( $pair ) ) { continue; }
		$name = strtolower( trim( $pair[0] ) );
		$value = trim( $pair[1] );
		if ( 'sitemap' === $name ) { $recognized = true; }
		if ( 'user-agent' === $name ) {
			if ( $start ) { ++$group; $rank = 0; $start = false; }
			if ( '' === $value ) { continue; }
			$recognized = true;
			$token = strtolower( $value );
			if ( $token === $agent || ( $slurp && false !== strpos( $token, 'slurp' ) ) ) { $rank = 2; }
			elseif ( '*' === $token && ! $rank ) { $rank = 1; }
			continue;
		}
		if ( ! in_array( $name, array( 'allow', 'disallow' ), true ) ) { continue; }
		$start = true;
		if ( ! $rank || $rank < $priority || ( $slurp && $rank === $priority && $selected !== $group ) ) { continue; }
		if ( $rank > $priority ) {
			$priority = $rank;
			$selected = $group;
			$complex = false;
			$length = -1;
			$match = '未见匹配的抓取限制';
		}
		if ( '' === $value ) { continue; }
		if ( '/' !== $value[0] || strlen( $value ) > 2048 || substr_count( $value, '*' ) > 8 ) { $complex = true; continue; }
		$end = '$' === substr( $value, -1 );
		$pattern = crawl_match_key( $end ? substr( $value, 0, -1 ) : $value );
		$size = strlen( $pattern ) + (int) $end;
		if ( ( $size > $length || ( $size === $length && 'allow' === $name ) ) && crawl_path_matches( $path, $pattern, $end ) ) {
			$length = $size;
			$match = ( 'allow' === $name ? '允许 · ' : '限制抓取 · ' ) . $name . ' ' . $value;
		}
	}
	if ( $nonempty && ! $recognized ) { return '内容不像 robots.txt，未确认'; }
	return $complex ? '存在复杂规则，请人工核对' : $match;
}

/** Network failures must never be treated as an Allow. */
function crawl_sample_rule( array $sample, string $url, string $agent ): string {
	if ( isset( $sample['body'] ) ) { return crawl_rule( $sample['body'], $url, $agent ); }
	$chain = $sample['chain'] ?? array();
	$last = $chain ? end( $chain ) : array();
	$code = (int) ( $last['code'] ?? 0 );
	if ( in_array( $code, array( 404, 410 ), true ) ) { return '未提供 robots.txt · HTTP ' . $code . '，未见文件级限制'; }
	if ( 'Googlebot' === $agent && $code >= 400 && $code < 500 && 429 !== $code ) {
		return 'HTTP ' . $code . ' · Google 按无规则处理，实际抓取未确认';
	}
	if ( 429 === $code || $code >= 500 ) { return 'HTTP ' . $code . ' · 服务异常，爬虫可能暂停或沿用缓存，请稍后复查'; }
	$note = $sample['note'] ?? '';
	return '未确认 · ' . ( false !== strpos( $note, '检测上限' ) ? '超过 500 KiB 采样上限' : $note );
}

function index_map_evidence( array $result, array $inventory, string $url ): array {
	$found = array();
	$doc = $result['document'] ?? '';
	if ( isset( $inventory[$doc] ) && 'urlset' === $inventory[$doc]['kind'] ) {
		foreach ( $inventory[$doc]['locations'] as $loc => $entry ) {
			if ( $url === $loc ) {
				$found[] = $doc . ' · 第 ' . implode( '、', $entry['positions'] ) . ' 项';
				if ( ! empty( $entry['lastmod_note'] ) ) { $found[] = $entry['lastmod_note']; }
			}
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
			foreach ( array( 'Googlebot', 'Baiduspider', 'Bingbot', 'Slurp', 'OAI-SearchBot', 'GPTBot', 'Google-Extended' ) as $agent ) {
				$rules[$agent] = ! same_url( $root, home_url( '/robots.txt' ) ) ? '域根规则超出本站目录，未确认'
					: crawl_sample_rule( $robots, $hop, $agent );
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
		review_map_dates( $item, $inventory );
		$item['index_review'] = array( 'time' => time(), 'robots' => $root, 'rows' => $rows );
	}
}

/** HTTP success, robots permission and indexing intent are separate observations. */
function index_review_notes( array $item, array $rows ): array {
	$notes = array();
	foreach ( $rows as $row ) {
		foreach ( $row['rules'] as $agent => $rule ) {
			if ( in_array( $agent, array( 'GPTBot', 'Google-Extended' ), true ) ) { continue; }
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
	if ( ( 1 === count( $canonical ) || canonical_agreement( $canonical ) )
		&& inspection_canonical_key( $last['hop'], '' ) !== inspection_canonical_key( $canonical[0]['value'], $last['hop'] ) ) {
		$notes[] = '规范标签指向其他网址，请核对是否希望当前页独立收录。';
	}
	return array_merge( $notes, $item['errors'] ?? array() );
}

/** Explain agent-specific scope without requesting more pages or inferring live indexing. */
function render_robot_scope( array $fields, bool $fresh, bool $with_file ): void {
	$meta = inspection_field_rows( $fields['robots'] ?? array() );
	$headers = inspection_field_rows( $fields['X-Robots-Tag'] ?? array() );
	$rules = inspection_robot_rules( array_merge( $meta, $headers ) );
	$agents = array( 'googlebot' => 'Googlebot', 'bingbot' => 'Bingbot', 'baiduspider' => 'Baiduspider', 'slurp' => 'Yahoo Slurp' );
	if ( isset( $rules['googlebot-news'] ) ) { $agents['googlebot-news'] = 'Google 新闻'; }
	$note = inspection_scoped_note( array( 'robots' => $meta, 'X-Robots-Tag' => $headers ) );
	echo '<details class="llq-question"><summary>本次响应的索引指令 · ' . esc_html( ! $fresh ? '时效未验证' : ( $note ?: ( isset( $rules['robots']['noindex'] ) ? '通用 noindex' : '按爬虫核对' ) ) ) . '</summary>';
	foreach ( $agents as $code => $label ) {
		$effective = ( $rules['robots'] ?? array() ) + ( $rules[$code] ?? array() );
		$parts = array();
		if ( ! empty( $effective['noindex'] ) ) { $parts[] = isset( $rules['robots']['noindex'] ) ? '通用 noindex' : '专用 noindex'; }
		if ( ! empty( $effective['nofollow'] ) ) { $parts[] = 'nofollow'; }
		if ( ! empty( $effective['expiry'] ) ) { $parts[] = '请核对截止时间'; }
		echo '<p><strong>' . esc_html( $label ) . '</strong> · ' . esc_html( $parts ? implode( '、', $parts ) : '未见适用的 noindex 或 nofollow' ) . '</p>';
	}
	foreach ( array_merge( $meta, $headers ) as $row ) {
		$label = array( 'head' => 'HTML 头部', 'body' => 'HTML 正文（仅核对 Google）' )[ $row['location'] ?? '' ] ?? 'HTML / HTTP';
		if ( ! isset( $row['location'] ) && in_array( $row, $headers, true ) ) { $label = 'X-Robots-Tag'; }
		echo '<p class="description">' . esc_html( $label . ' · ' . mb_substr( $row['value'], 0, 300 ) ) . '</p>';
	}
	echo '<p>依据同一次匿名响应核对声明。不同爬虫可能收到不同响应，对专用指令的支持也可能不同。不能由此判断实际收录。</p>';
	if ( ! $with_file ) { echo '<p>本次未读取抓取规则。复检时可勾选「同时核对 robots.txt 和站点地图」。</p>'; }
	echo '</details>';
}

function render_index_review( array $item ): void {
	$data = $item['index_review'] ?? array();
	$fields = $item['fields'] ?? array();
	if ( ! empty( $item['observed_html'] ) && is_array( $fields ) ) {
		render_robot_scope( $fields, empty( $item['needs_recheck'] ) && '已验证' === ( $item['status'] ?? '' ), ! empty( $data['rows'] ) );
	}
	if ( empty( $data['rows'] ) ) { return; }
	$notes = index_review_notes( $item, $data['rows'] );
	echo '<details class="llq-question llq-index-review"><summary>抓取与索引诊断 · ' . esc_html( wp_date( 'm-d H:i', $data['time'] ) ) . ( $notes ? ' · 请核对' : '' ) . '</summary>';
	foreach ( $notes as $note ) { echo '<p class="llq-index-note">' . esc_html( $note ) . '</p>'; }
	echo '<p class="description">匿名访问与爬虫规则分别核对。地图只匹配实际抽样地址，不代表搜索引擎已收录。</p>';
	foreach ( $data['rows'] as $i => $row ) {
		echo '<h4>' . esc_html( ( $item['hops'][$i]['status'] ?? '未响应' ) . ' · ' . $row['hop'] ) . '</h4>';
		echo '<p class="description">' . esc_html( $data['robots'] ) . '</p>';
		foreach ( $row['rules'] as $agent => $rule ) {
			$usage = geo_access_labels()[$agent] ?? '';
			echo '<p><strong>' . esc_html( $agent . ( $usage ? ' · ' . $usage : '' ) ) . '</strong> · ' . esc_html( $rule ) . '</p>';
		}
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
