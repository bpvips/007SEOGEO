<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/image-coverage.php';
require_once __DIR__ . '/date-evidence.php';

function sitemap_inspection_sources(): array {
	$server = wp_sitemaps_get_server();
	$sources = array( 'core' => array( 'name' => 'WordPress 核心', 'url' => $server->index->get_index_url(), 'enabled' => $server->sitemaps_enabled() ) );
	if ( defined( 'WPSEO_VERSION' ) || function_exists( 'YoastSEO' ) ) {
		$settings = (array) get_option( 'wpseo' );
		$sources['yoast'] = array( 'name' => 'Yoast SEO', 'url' => home_url( '/sitemap_index.xml' ), 'enabled' => isset( $settings['enable_xml_sitemap'] ) ? (bool) $settings['enable_xml_sitemap'] : null );
	}
	if ( defined( 'RANK_MATH_VERSION' ) ) {
		$modules = get_option( 'rank_math_modules' );
		$slug = is_callable( array( '\RankMath\Sitemap\Sitemap', 'get_sitemap_index_slug' ) ) ? \RankMath\Sitemap\Sitemap::get_sitemap_index_slug() : 'sitemap_index';
		$sources['rank'] = array( 'name' => 'Rank Math', 'url' => home_url( '/' . $slug . '.xml' ), 'enabled' => is_array( $modules ) ? in_array( 'sitemap', $modules, true ) : null );
	}
	$sources['alias'] = array( 'name' => '站点常用入口', 'url' => home_url( '/sitemap.xml' ), 'enabled' => null );
	return $sources;
}

/** 仅使用公网 IPv4，拒绝私用、共享、链路本地和非公网保留网段。 */
function sitemap_public_ip( string $ip ): bool {
	if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) { return false; }
	list( $a, $b, $c ) = array_map( 'intval', explode( '.', $ip ) );
	return $a < 224 && ! ( 169 === $a && 254 === $b ) && ! ( 100 === $a && $b >= 64 && $b <= 127 )
		&& ! ( 192 === $a && ( ( 0 === $b && in_array( $c, array( 0, 2 ), true ) ) || ( 88 === $b && 99 === $c ) ) )
		&& ! ( 198 === $a && ( in_array( $b, array( 18, 19 ), true ) || ( 51 === $b && 100 === $c ) ) )
		&& ! ( 203 === $a && 0 === $b && 113 === $c );
}

function sitemap_request_target( string $url ): array {
	if ( ! inspection_scope( $url ) ) { return array(); }
	$host = (string) wp_parse_url( $url, PHP_URL_HOST );
	$port = (int) ( wp_parse_url( $url, PHP_URL_PORT ) ?: ( 'https' === wp_parse_url( $url, PHP_URL_SCHEME ) ? 443 : 80 ) );
	if ( ! in_array( $port, array( 80, 443 ), true ) || ! filter_var( $host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME )
		|| 'localhost' === strtolower( $host ) || false === strpos( $host, '.' ) ) { return array(); }
	$addresses = filter_var( $host, FILTER_VALIDATE_IP ) ? array( $host ) : gethostbynamel( $host );
	if ( ! $addresses || array_filter( $addresses, __NAMESPACE__ . '\sitemap_public_ip' ) !== $addresses ) { return array(); }
	return array( $host, $port, $addresses[0] );
}

/** 用 WordPress HTTP API 连接已经验证的地址，避免验证后的再次 DNS 解析。 */
function sitemap_safe_get( string $url, float $timeout, int $limit ) {
	return public_probe_get( $url, $timeout, $limit );
}

function public_probe_get( string $url, float $timeout, int $limit, array $headers = array() ) {
	$target = sitemap_request_target( $url );
	if ( ! $target || ! function_exists( 'curl_init' ) || ! defined( 'CURLOPT_RESOLVE' ) || ! defined( 'CURLOPT_HTTP_CONTENT_DECODING' ) ) {
		return new \WP_Error( 'llq_sitemap_unverified', '无法安全连接本站公网地址。' );
	}
	$transport = static function ( &$address, &$headers, &$data, &$type, &$options ) use ( $url ) {
		if ( $address !== $url ) { return; }
		$options['transport'] = \WpOrg\Requests\Transport\Curl::class;
		$options['proxy'] = false;
		$options['follow_redirects'] = false;
		if ( empty( $options['verify'] ) ) { $options['verify'] = true; }
		$options['verifyname'] = true;
	};
	$pin = static function ( $handle, $args, $address ) use ( $url, $target ) {
		if ( $address !== $url || empty( $args['llq_sitemap_probe'] ) ) { return; }
		// wp_safe_remote_get() owns the request. Its http_api_curl hook is the only place
		// to bind the approved IP, prevent a second DNS lookup and keep the byte limit effective.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt_array -- Only configure the WordPress transport handle. Never issue a separate cURL request.
		if ( ! curl_setopt_array( $handle, array( CURLOPT_RESOLVE => array( implode( ':', $target ) ), CURLOPT_PROXY => '', CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTP_CONTENT_DECODING => false ) ) ) {
			throw new \WpOrg\Requests\Exception( '无法固定检测请求的公网连接。', 'llq_sitemap_pin' );
		}
	};
	// Requests 在解析 Content-Encoding 时会解压。仅接受未压缩响应，限制解码前的输入。
	$reject_encoding = static function ( &$raw, $address ) use ( $url ) {
		if ( $address !== $url ) { return; }
		if ( preg_match( '/^Content-Encoding[ \t]*:/mi', $raw ) ) { throw new \WpOrg\Requests\Exception( '无法安全检查压缩响应。', 'llq_sitemap_encoding' ); }
	};
	add_action( 'requests-requests.before_request', $transport, PHP_INT_MAX, 5 );
	add_action( 'http_api_curl', $pin, PHP_INT_MAX, 3 );
	add_action( 'requests-requests.before_parse', $reject_encoding, PHP_INT_MAX, 2 );
	try {
		$client = array();
		if ( isset( $headers['User-Agent'] ) ) {
			$client['user-agent'] = $headers['User-Agent'];
			unset( $headers['User-Agent'] );
		}
		return wp_safe_remote_get( $url, $client + array( 'timeout' => $timeout, 'redirection' => 0, 'limit_response_size' => $limit + 1,
			'cookies' => array(), 'headers' => array( 'Accept-Encoding' => 'identity' ) + $headers, 'llq_sitemap_probe' => true ) );
	} finally {
		remove_action( 'requests-requests.before_request', $transport, PHP_INT_MAX );
		remove_action( 'http_api_curl', $pin, PHP_INT_MAX );
		remove_action( 'requests-requests.before_parse', $reject_encoding, PHP_INT_MAX );
	}
}

function sitemap_fetch( string $url, array &$budget, int $limit = 262144 ): array {
	$chain = array();
	for ( $hop = 0; $hop < 4; ++$hop ) {
		if ( in_array( $url, array_column( $chain, 'url' ), true ) || $budget['left'] < 1 || microtime( true ) >= $budget['deadline'] ) { break; }
		--$budget['left'];
		$response = sitemap_safe_get( $url, min( 3, max( 1, $budget['deadline'] - microtime( true ) ) ), $limit );
		if ( is_wp_error( $response ) ) { return array( 'status' => '未确认', 'note' => $response->get_error_message(), 'chain' => $chain ); }
		$code = (int) wp_remote_retrieve_response_code( $response );
		$chain[] = array( 'url' => $url, 'code' => $code );
		if ( in_array( $code, array( 301, 302, 303, 307, 308 ), true ) ) {
			$location = wp_remote_retrieve_header( $response, 'location' );
			if ( ! is_string( $location ) || '' === trim( $location ) ) { break; }
			$url = \WP_Http::make_absolute_url( trim( $location ), $url );
			continue;
		}
		if ( 200 !== $code ) {
			return array( 'status' => in_array( $code, array( 0, 401, 403, 408, 429 ), true ) ? '未确认' : '不可用', 'note' => 'HTTP ' . $code, 'chain' => $chain );
		}
		$body = wp_remote_retrieve_body( $response );
		if ( strlen( $body ) > $limit ) { return array( 'status' => '未确认', 'note' => '响应超过检测上限。', 'chain' => $chain ); }
		return array( 'status' => '可用', 'note' => '', 'chain' => $chain, 'body' => $body );
	}
	return array( 'status' => '未确认', 'note' => '跳转无效、跳转循环或已达到检测上限。', 'chain' => $chain );
}

function sitemap_parse_xml( string $body ): array {
	if ( ! class_exists( '\DOMDocument' ) || '' === trim( $body ) || false !== strpos( $body, "\0" ) || preg_match( '/<!\s*(?:DOCTYPE|ENTITY)\b/i', $body ) ) { return array(); }
	$doc = new \DOMDocument();
	if ( ! $doc->loadXML( $body, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ) || ! $doc->documentElement ) { return array(); }
	$root = $doc->documentElement;
	$ns = 'http://www.sitemaps.org/schemas/sitemap/0.9';
	if ( $root->namespaceURI !== $ns || ! in_array( $root->localName, array( 'urlset', 'sitemapindex' ), true ) ) { return array(); }
	$kind = $root->localName;
	$locations_by_url = array();
	$dates = array( 'missing' => 0, 'valid' => 0, 'invalid' => 0, 'future' => 0, 'multiple' => 0, 'examples' => array() );
	$invalid = $duplicates = $position = 0;
	foreach ( $root->childNodes as $entry ) {
		if ( ! $entry instanceof \DOMElement || $entry->namespaceURI !== $ns ) { continue; }
		++$position;
		if ( ( 'urlset' === $kind ? 'url' : 'sitemap' ) !== $entry->localName ) { ++$invalid; continue; }
		$locations = $lastmod = array();
		foreach ( $entry->childNodes as $node ) {
			if ( $node instanceof \DOMElement && 'lastmod' === $node->localName && $node->namespaceURI === $ns ) { $lastmod[] = substr( trim( $node->textContent ), 0, 64 ); }
			if ( $node instanceof \DOMElement && 'loc' === $node->localName && $node->namespaceURI === $ns ) { $locations[] = trim( $node->textContent ); }
		}
		$loc = $locations[0] ?? '';
		$parts = wp_parse_url( $loc );
		if ( 1 !== count( $locations ) || strlen( $loc ) > 2048 || ! filter_var( $loc, FILTER_VALIDATE_URL )
			|| ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true ) || isset( $parts['user'] ) || isset( $parts['fragment'] ) ) {
			++$invalid;
			continue;
		}
		if ( isset( $locations_by_url[$loc] ) ) { ++$duplicates; }
		else { $locations_by_url[$loc] = array( 'count' => 0, 'positions' => array() ); }
		++$locations_by_url[$loc]['count'];
		sitemap_date_evidence( $lastmod, $locations_by_url[$loc], $dates, $position, $loc );
		if ( 'urlset' === $kind ) {
			$image_count = image_xml_entry( $entry, $locations_by_url[$loc] );
			if ( 0 !== $image_count ) { $locations_by_url[$loc]['image_data'] = $image_count; }
		}
		if ( count( $locations_by_url[$loc]['positions'] ) < 6 ) { $locations_by_url[$loc]['positions'][] = $position; }
	}
	$publisher = '';
	$xpath = new \DOMXPath( $doc );
	foreach ( $xpath->query( '/comment()' ) as $comment ) {
		if ( preg_match( '/^\s*XML Sitemap generated by (Yoast SEO|Rank Math)\b/i', $comment->nodeValue, $match ) ) {
			$found = 0 === stripos( $match[1], 'Yoast' ) ? 'Yoast SEO' : 'Rank Math';
			if ( $publisher && $publisher !== $found ) { $publisher = ''; break; }
			$publisher = $found;
		}
	}
	return array( 'kind' => $kind, 'urls' => array_keys( $locations_by_url ), 'locations' => $locations_by_url,
		'dates' => $dates, 'invalid' => $invalid, 'duplicates' => $duplicates, 'publisher' => $publisher );
}

/** Prioritise a matching child for each requested content type, never invent sitemap URLs. */
function sitemap_review_types( array $items ): array {
	$types = array();
	foreach ( $items as $item ) {
		$context = $item['context'] ?? array();
		if ( ! empty( $context['taxonomy'] ) ) {
			$key = 'taxonomies-' . $context['taxonomy'];
		} elseif ( ! empty( $item['id'] ) && inspection_report_has_content( $item ) ) {
			$type = get_post_type( $item['id'] );
			if ( ! $type ) { continue; }
			$key = 'posts-' . $type;
		} else { continue; }
		$types[$key] = true;
	}
	return array_slice( array_keys( $types ), 0, 3 );
}

function sitemap_sample_children( array $urls, array $preferred ): array {
	if ( ! $preferred ) { return array_slice( $urls, 0, 2 ); }
	$chosen = array();
	foreach ( $preferred as $key ) {
		list( $scope, $type ) = explode( '-', $key, 2 );
		foreach ( $urls as $url ) {
			$parts = wp_parse_url( $url );
			$file = basename( $parts['path'] ?? '' );
			$query = array();
			parse_str( $parts['query'] ?? '', $query );
			if ( preg_match( '~^(?:wp-sitemap-' . preg_quote( $key, '~' ) . '-[0-9]+|' . preg_quote( $type, '~' ) . '-sitemap[0-9]*)\.xml$~iD', $file )
				|| ( $scope === ( $query['sitemap'] ?? '' ) && $type === ( $query['sitemap-subtype'] ?? '' ) ) ) {
				$chosen[$url] = true;
				break;
			}
		}
	}
	$limit = max( 2, count( $chosen ) );
	foreach ( $urls as $url ) {
		if ( count( $chosen ) >= $limit ) { break; }
		$chosen[$url] = true;
	}
	return array_keys( $chosen );
}

function sitemap_check_entry( string $url, array &$budget, int $depth = 0, array $visited = array(), ?array $fetched = null, ?array &$inventory = null ): array {
	$r = $fetched ?? sitemap_fetch( $url, $budget );
	if ( ! isset( $r['body'] ) ) { return $r; }
	$body = $r['body'];
	$map = sitemap_parse_xml( $body );
	unset( $r['body'] );
	if ( ! class_exists( '\DOMDocument' ) ) { $r['status'] = '未确认'; $r['note'] = '服务器缺少 XML 解析扩展。'; return $r; }
	if ( ! $map ) { $r['status'] = '内容无效'; $r['note'] = '响应不是可解析的 Sitemap XML。' . ( preg_match( '/<\s*(?:!doctype\s+html|html)\b/i', $body ) ? '收到的是 HTML。若刚切换地图组件，请核对固定链接重写规则与缓存，再检测。' : '' ); return $r; }
	$r += array( 'dates' => $map['dates'], 'kind' => $map['kind'], 'entries' => count( $map['urls'] ), 'duplicates' => $map['duplicates'], 'invalid' => $map['invalid'] );
	$final = end( $r['chain'] )['url'] ?? $url;
	$r['document'] = $final;
	$r['publisher'] = $map['publisher'];
	$r['within'] = array_slice( array_filter( $map['locations'], static function ( $loc ) { return $loc['count'] > 1; } ), 0, 8, true );
	if ( null !== $inventory && ! isset( $inventory[$final] ) ) {
		$inventory[$final] = array( 'invalid' => $map['invalid'], 'kind' => $map['kind'], 'locations' => $map['locations'], 'publisher' => $map['publisher'] );
	}
	if ( 'sitemapindex' === $map['kind'] ) {
		$visited = array_merge( $visited, array_column( $r['chain'], 'url' ) );
		$r['children'] = array();
		if ( $depth < 2 ) {
			foreach ( sitemap_sample_children( $map['urls'], $budget['preferred'] ?? array() ) as $child ) {
				if ( $budget['left'] < 1 || microtime( true ) >= $budget['deadline'] ) { break; }
				$r['children'][$child] = in_array( $child, $visited, true ) ? array( 'status' => '未确认', 'note' => '索引循环。', 'chain' => array() ) : sitemap_check_entry( $child, $budget, $depth + 1, $visited, null, $inventory );
			}
		}
		$r['note'] = '子地图仅限额抽样。';
	}
	return $r;
}

/** 仅比较实际抽样的不同最终 XML。入口重定向到同一文件时，只记一个发布文档。 */
function sitemap_cross_occurrences( array $inventory ): array {
	$locations = $cross = array();
	foreach ( $inventory as $document => $map ) {
		foreach ( $map['locations'] as $url => $row ) {
			$locations[$map['kind']][$url][$document] = $row + array( 'publisher' => $map['publisher'] );
		}
	}
	foreach ( $locations as $kind => $urls ) {
		foreach ( $urls as $url => $origins ) {
			if ( count( $origins ) < 2 ) { continue; }
			$cross[] = array( 'kind' => $kind, 'url' => $url, 'origins' => $origins );
			if ( count( $cross ) >= 12 ) { return $cross; }
		}
	}
	return $cross;
}

function sitemap_inspection_submit(): void {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== request_http_method() ) { wp_die( '没有检测权限。', '', array( 'response' => 403 ) ); }
	check_admin_referer( 'llq_sitemap' );
	$preferred = array();
	foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
		if ( ! $tax->_builtin && ! $tax->hierarchical ) { $preferred[] = 'taxonomies-' . $tax->name; }
	}
	list( $sources, , $inventory ) = sitemap_sample_bundle( image_map_preferences( $preferred ) );
	// The provider may scan an entire post type just to count pages. Only do that on explicit inspection.
	$report = array(
		'time'     => time(),
		'sources'  => $sources,
		'pages'    => map_probe_pages( $inventory ),
		'scope'    => get_option( 'llq_map_exclusions', array() ),
		'cross'    => sitemap_cross_occurrences( $inventory ),
		'children' => sitemap_links()['children'],
		'image_map' => image_map_digest( $inventory, $sources ),
	);
	set_transient( 'llq_sitemap_' . get_current_user_id(), $report, HOUR_IN_SECONDS );
	wp_safe_redirect( admin_url( 'admin.php?page=local-search-seo-settings#llq-sitemap-status' ), 303 );
	exit;
}

function render_sitemap_inspection_result( array $result ): void {
	echo wp_kses_post( workspace_status( sitemap_result_label( $result ) ) );
	foreach ( $result['chain'] ?? array() as $hop ) { echo '<div>' . esc_html( $hop['code'] . ' · ' . $hop['url'] ) . '</div>'; }
	if ( isset( $result['kind'] ) ) {
		$label = 'urlset' === $result['kind'] ? 'URL 地图 · 有效 URL ' : 'Sitemap Index · 有效子地图地址 ';
		echo '<div>' . esc_html( $label . $result['entries'] . '，重复 ' . $result['duplicates'] . '，无效 ' . $result['invalid'] ) . '</div>';
		render_sitemap_dates( $result['dates'] ?? array() );
		if ( ! empty( $result['publisher'] ) ) { echo '<div>' . esc_html( 'XML 声明来源 · ' . $result['publisher'] ) . '</div>'; }
		if ( ! empty( $result['within'] ) ) {
			echo '<details><summary>' . esc_html( 'urlset' === $result['kind'] ? '同一 XML 内重复 URL' : '同一索引内重复引用' ) . '</summary>';
			foreach ( $result['within'] as $url => $row ) { render_sitemap_occurrence( $url, $row ); }
			echo '<p>请核对该地图的生成规则。这里保留所有已观察的位置，不移除任何页面。</p></details>';
		}
	}
	if ( ! empty( $result['note'] ) ) { echo '<div>' . esc_html( $result['note'] ) . '</div>'; }
	foreach ( $result['children'] ?? array() as $url => $child ) {
		echo '<details><summary>' . wp_kses_post( workspace_status( sitemap_result_label( $child ) ) ) . ' ' . esc_html( $url ) . '</summary>';
		render_sitemap_inspection_result( $child );
		echo '</details>';
	}
}

function render_sitemap_occurrence( string $label, array $row ): void {
	echo '<div>' . esc_html( $label . ' · ' . $row['count'] . ' 次 · 条目 ' . implode( '、', $row['positions'] ) ) . '</div>';
}

function sitemap_result_label( array $result ): string {
	$status = $result['status'] ?? '';
	if ( '' === $status ) { return '尚未检测'; }
	if ( '未确认' === $status ) { return '暂时无法验证'; }
	if ( '可用' !== $status ) { return '内容无效' === $status ? '未读到有效地图' : '本次访问失败'; }
	return empty( $result['entries'] ) ? '地图为空' : '实测可访问';
}

/** Prefer an actual non-empty XML document. Never infer availability from a switch. */
function sitemap_overview( array $sources ): array {
	$groups = array();
	foreach ( $sources as $key => $source ) {
		$url = $source['url'];
		$groups[$url]['names'][] = $source['name'];
		$groups[$url]['settings'][] = null === $source['enabled'] ? '开关状态未知' : ( $source['enabled'] ? '已启用' : '已关闭' );
		$groups[$url]['enabled'] = ! empty( $groups[$url]['enabled'] ) || true === $source['enabled'];
		$groups[$url]['optional'] = ( $groups[$url]['optional'] ?? true ) && ( 'alias' === $key || is_int( $key ) );
		if ( isset( $source['result'] ) ) { $groups[$url]['result'] = $source['result']; }
	}
	$active = $verified = $other = '';
	foreach ( $groups as $url => $group ) {
		if ( $group['enabled'] && ! $active ) { $active = $url; }
		$result = $group['result'] ?? array();
		if ( '可用' !== ( $result['status'] ?? '' ) || empty( $result['entries'] ) ) { continue; }
		$direct = $url === ( $result['document'] ?? '' );
		if ( $group['enabled'] ) {
			if ( $direct ) { return array( $url, $groups ); }
			if ( ! $verified ) { $verified = $url; }
		} elseif ( ! $other || $direct ) {
			$other = $url;
		}
	}
	return array( $verified ?: ( $other ?: $active ), $groups );
}

function render_map_address( string $url, array $group ): void {
	$result = $group['result'] ?? array();
	$label = sitemap_result_label( $result );
	?>
	<div class="llq-map-entry">
		<div class="llq-panel-heading">
			<strong><?php echo esc_html( implode( '、', $group['names'] ) ); ?></strong>
			<?php echo wp_kses_post( workspace_status( $label ) ); ?>
		</div>
		<div class="llq-map-address">
			<?php if ( inspection_scope( $url ) ) : ?>
				<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $url ); ?></a>
				<button hidden type="button" class="button" data-local-seo-copy="<?php echo esc_attr( $url ); ?>">复制地址</button>
			<?php else : ?>
				<span><?php echo esc_html( $url ); ?></span>
			<?php endif; ?>
		</div>
		<?php if ( ! $group['optional'] ) : ?>
			<p class="description">
			<?php foreach ( $group['names'] as $i => $name ) {
				$prefix = count( $group['names'] ) > 1 ? $name . ' ' : '地图功能';
				echo esc_html( ( $i ? ' · ' : '' ) . $prefix . $group['settings'][$i] );
			} ?>
			</p>
		<?php endif; ?>
		<?php if ( count( $group['names'] ) > 1 ) : ?>
			<p>多个组件使用同一个地址。请展开检测详情查看公开文件标明的来源。</p>
		<?php endif; ?>
		<?php if ( $result ) : ?>
			<?php if ( '可用' === $result['status'] ) : ?>
				<p><?php echo esc_html( sprintf( '文件中有 %d 个有效%s。', $result['entries'], 'sitemapindex' === $result['kind'] ? '子地图地址' : '页面地址' ) ); ?>
				<?php if ( $result['duplicates'] || $result['invalid'] ) : ?>
					<?php echo esc_html( sprintf( '其中发现 %d 次重复，另有 %d 个无效条目。请展开详情核对。', $result['duplicates'], $result['invalid'] ) ); ?>
				<?php endif; ?></p>
				<?php if ( ! empty( $result['children'] ) ) :
					$children = array_map( __NAMESPACE__ . '\sitemap_result_label', $result['children'] );
					$read = count( array_keys( $children, '实测可访问', true ) );
					?>
					<p class="description"><?php echo esc_html( sprintf( '抽查 %d 份子地图，%d 份可访问。', count( $children ), $read ) ); ?>
					<?php if ( $read < count( $children ) ) { echo '请展开详情查看其余结果。'; } ?></p>
				<?php endif; ?>
			<?php elseif ( ! empty( $result['note'] ) ) : ?>
				<p class="description"><?php echo esc_html( $result['note'] ); ?></p>
			<?php endif; ?>
			<details class="llq-map-diagnostics"><summary>查看检测详情与跳转记录</summary>
				<?php render_sitemap_inspection_result( $result ); ?>
			</details>
		<?php endif; ?>
	</div>
	<?php
}

function render_sitemap_inspection(): void {
	$report = (array) get_transient( 'llq_sitemap_' . get_current_user_id() );
	$sources = sitemap_inspection_sources();
	$joint = 0;
	foreach ( (array) get_transient( 'llq_inspection_' . get_current_user_id() ) as $sample ) {
		$joint = max( $joint, (int) ( $sample['index_review']['time'] ?? 0 ) );
	}
	$previous = (array) ( $report['sources'] ?? array() );
	$stale = false;
	if ( $previous ) {
		$config = array_filter( $previous, 'is_string', ARRAY_FILTER_USE_KEY );
		foreach ( $config as $key => $entry ) { unset( $config[$key]['result'] ); }
		$stale = $config !== $sources || ( $report['scope'] ?? array() ) !== get_option( 'llq_map_exclusions', array() );
		if ( ! $stale ) { $sources = $previous; }
	}
	list( $primary, $groups ) = sitemap_overview( $sources );
	$children = $stale ? array() : (array) ( $report['children'] ?? array() );
	$label = sitemap_result_label( $groups[$primary]['result'] ?? array() );
	?>
	<div id="llq-sitemap-status">
		<div class="llq-panel-heading">
			<h2><?php echo wp_kses( ui_icon( 'sitemap' ), ui_icon_elements() ); ?>站点地图</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-llq-loading="正在读取公开地图，请稍候…">
				<input type="hidden" name="action" value="llq_sitemap">
				<?php wp_nonce_field( 'llq_sitemap' ); ?>
				<button class="button button-primary" type="submit"><?php echo $previous ? '重新检测' : '检测站点地图'; ?></button>
			</form>
		</div>
		<?php if ( ! $stale && ! empty( $report['pages'] ) ) : ?>
			<details open><summary>实际页面抽查 · 最多 3 个本站网址</summary>
			<?php foreach ( $report['pages'] as $url => $probe ) : ?>
				<p><strong><?php echo esc_html( $probe['code'] ? 'HTTP ' . $probe['code'] : '未验证' ); ?></strong>
				<?php echo esc_html( $url . ' · ' . implode( ' · ', $probe['notes'] ) ); ?><br>
				<small>来源 <?php echo esc_html( $probe['source'] ); ?></small></p>
			<?php endforeach; ?></details>
		<?php endif; ?>
		<?php if ( $joint > (int) ( $report['time'] ?? 0 ) ) : ?>
			<p class="description"><?php echo esc_html( wp_date( 'm-d H:i', $joint ) ); ?> 的<a href="<?php echo esc_url( inspection_url() ); ?>">单页联合抽样</a>仅核对所选地址。此处为独立的地图检测记录。</p>
		<?php endif; ?>
		<?php if ( $stale ) : ?><p>地图设置已变更，请重新检测以查看最新结果。</p>
		<?php elseif ( ! empty( $report['time'] ) ) : ?><p class="description">最近检测　<?php echo esc_html( wp_date( 'Y-m-d H:i:s T', (int) $report['time'] ) ); ?> · 结果保留一小时</p><?php endif; ?>
		<?php if ( ! get_option( 'blog_public' ) ) : ?>
			<p>本站选择了建议搜索引擎不收录。准备公开网站时，可到<a href="<?php echo esc_url( admin_url( 'options-reading.php' ) ); ?>">阅读设置</a>核对。</p>
		<?php endif; ?>
		<?php if ( '' !== $primary ) : ?>
			<section class="llq-map-main">
				<?php render_map_address( $primary, $groups[$primary] ); ?>
				<?php if ( '暂时无法验证' === $label ) : ?>
					<p>检测结果不完整。可打开地图核对，稍后重试。</p>
				<?php elseif ( ! in_array( $label, array( '尚未检测', '实测可访问' ), true ) ) : ?>
					<p>请打开地图核对。持续异常时检查地图生成组件。</p>
				<?php endif; ?>
			</section>
			<?php unset( $groups[$primary] ); ?>
		<?php else : ?>
			<div class="llq-empty-state">暂未找到已启用的主入口。<?php echo $previous && ! $stale ? '请展开下方地址查看本次访问结果。' : '可以先检测公开地址，确认是否有其他组件提供地图。'; ?></div>
		<?php endif; ?>
		<?php if ( $groups ) : ?>
			<details class="llq-map-more"><summary>其他地图入口（<?php echo count( $groups ); ?>）</summary>
				<p class="description">主入口可用时，备用地址跳转或返回 404 通常无需处理。第三方插件可能关闭核心地图。</p>
				<?php foreach ( $groups as $url => $group ) { render_map_address( (string) $url, $group ); } ?>
			</details>
		<?php endif; ?>
		<?php if ( ! empty( $sources['core']['enabled'] ) && ( $stale || ! isset( $report['children'] ) ) ) : ?>
			<p class="description">可直接打开核心地图索引。点击上方检测按钮后，这里会列出各内容类型的子地图。</p>
		<?php elseif ( $children ) : ?>
			<details class="llq-map-more"><summary>WordPress 按内容类型生成的子地图</summary>
				<p class="description">以下为最近检测时各类型的第一页。实时列表请打开 WordPress 地图索引。</p>
				<table class="widefat striped"><thead><tr><th>内容类型</th><th>子地图地址</th><th>操作</th></tr></thead>
				<tbody><?php foreach ( $children as $name => $url ) { render_sitemap_link( $name, $url ); } ?></tbody></table>
			</details>
		<?php endif; ?>
		<span class="screen-reader-text" id="local-seo-copy-status" role="status" aria-live="polite"></span>
	<?php
	if ( ! $stale && ! empty( $report['cross'] ) ) {
		echo '<h3>不同 XML 间的重复出现（抽样）</h3><p>同一 URL 可能出现在职责不同的地图。先核对地图发布者和用途，再决定是否调整提交入口。</p>';
		foreach ( $report['cross'] as $row ) {
			echo '<details><summary>' . esc_html( ( 'urlset' === $row['kind'] ? 'URL · ' : '索引引用 · ' ) . $row['url'] ) . '</summary>';
			foreach ( $row['origins'] as $document => $occurrence ) { render_sitemap_occurrence( $document . ( $occurrence['publisher'] ? ' · ' . $occurrence['publisher'] : '' ), $occurrence ); }
			echo '</details>';
		}
	}
	echo '</div>';
}

function sitemap_sample_bundle( array $preferred = array() ): array {
	$budget = array( 'preferred' => $preferred, 'deadline' => microtime( true ) + 12, 'left' => 14 );
	$sources = sitemap_inspection_sources();
	$robots = sitemap_fetch( home_url( '/robots.txt' ), $budget, 512000 );
	if ( ! empty( $robots['body'] ) && preg_match_all( '/^\s*Sitemap:[ \t]*(\S+)/mi', $robots['body'], $match ) ) {
		foreach ( array_slice( array_diff( array_unique( $match[1] ), array_column( $sources, 'url' ) ), 0, 3 ) as $url ) {
			$sources[] = array( 'name' => 'robots.txt 声明 · 来源未确认', 'url' => $url, 'enabled' => null );
		}
	}
	$results = $checked = $inventory = array();
	foreach ( $sources as $source ) {
		if ( ! isset( $results[$source['url']] ) ) { $results[$source['url']] = sitemap_fetch( $source['url'], $budget ); }
	}
	foreach ( $sources as &$source ) {
		// 对同一入口重复声明不重复抓取。优先取齐各入口，再抽样子图。
		$r = $results[$source['url']];
		if ( ! isset( $checked[$source['url']] ) ) {
			$checked[$source['url']] = sitemap_check_entry( $source['url'], $budget, 0, array(), $r, $inventory );
		}
		$source['result'] = $checked[$source['url']];
	}
	unset( $source );
	return array( $sources, $robots, $inventory );
}
