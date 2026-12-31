<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/public-comparison.php';

require_once __DIR__ . '/sample-state.php';
require_once __DIR__ . '/render-evidence.php';
require_once __DIR__ . '/inspection-context.php';
require_once __DIR__ . '/index-review.php';
require_once __DIR__ . '/schema-guidance.php';
require_once __DIR__ . '/review-progress.php';
require_once __DIR__ . '/public-content.php';
require_once __DIR__ . '/device-review.php';
require_once __DIR__ . '/public-links.php';
require_once __DIR__ . '/sitemap-inspection.php';
require_once __DIR__ . '/map-controls.php';
require_once __DIR__ . '/geo-detection.php';
require_once __DIR__ . '/geo-brand.php';
require_once __DIR__ . '/inspection-workbench.php';

function inspection_scope( string $url ): bool {
	$checked = canonical_input( $url );
	if ( '' === $checked || $url !== $checked ) { return false; }
	$path = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
	$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
	$keys = array();
	parse_str( $query, $keys );
	if ( preg_match( '~(?:^|/)(?:wp-admin|wp-login\.php|xmlrpc\.php|wp-json|wp-cron\.php)(?:/|$)~i', $path )
		|| array_intersect( array_keys( array_change_key_case( $keys ) ), array( 'preview', 'preview_id', 'preview_nonce', 'rest_route', 'action', '_wpnonce' ) )
		|| preg_match( '/[\x00-\x20\x7f\\\\%]/', $path ) ) { return false; }
	if ( is_multisite() && ! is_subdomain_install() ) {
		$site = get_site_by_path( (string) wp_parse_url( $url, PHP_URL_HOST ), $path );
		if ( $site && (int) $site->blog_id !== get_current_blog_id() ) { return false; }
	}
	return true;
}

// Reading HTML and confirming freshness are distinct results. Any conflicting signal wins.
function inspection_cache_state( array $headers ): string {
	$origin = false;
	$unknown_age = false;
	foreach ( $headers['age'] ?? array() as $line ) {
		foreach ( explode( ',', $line ) as $age ) {
			if ( ! ctype_digit( trim( $age ) ) ) { $unknown_age = true; }
			elseif ( (int) $age > 0 ) { return 'cached'; }
		}
	}
	foreach ( array( 'x-cache', 'cf-cache-status', 'x-litespeed-cache', 'x-proxy-cache', 'x-fastcgi-cache', 'x-nginx-cache' ) as $key ) {
		foreach ( $headers[$key] ?? array() as $line ) {
			foreach ( explode( ',', strtolower( $line ) ) as $layer ) {
				if ( preg_match( '/(?:^|[\s:_-])(?:hit|stale|expired|updating)(?:$|[\s:;_-])/', trim( $layer ) ) ) { return 'cached'; }
				if ( preg_match( '/^(?:(?:tcp|proxy|cache)[_-])?(?:miss|bypass|dynamic|revalidated)(?:$|[ :;])/', trim( $layer ) ) ) { $origin = true; }
			}
		}
	}
	foreach ( $headers['cache-status'] ?? array() as $layer ) {
		if ( preg_match( '/;\s*hit(?:\s*=\s*\?1)?\s*(?:;|,|$)/i', $layer ) ) { return 'cached'; }
	}
	$policy = implode( ',', $headers['cache-control'] ?? array() );
	if ( preg_match( '/(?:^|,)\s*no-store\s*(?:,|$)/i', $policy ) ) { $origin = true; }
	return $origin && ! $unknown_age ? 'fresh' : 'unknown';
}

function inspection_fetch( string $url, float $deadline, bool $directory = false, bool $coverage = false, string $share_check = '', string $device = '', bool $direct_only = false, bool $observe = false ): array {
	$chain = $hops = array();
	$challenge = $observe && ! $share_check && ! $directory ? render_challenge( $url ) : array();
	for ( $hop = 0; $hop < 4; ++$hop ) {
		if ( ! inspection_scope( $url ) || ( $directory && ! public_source_url( $url ) ) || ( $coverage && ! coverage_safe_url( $url ) ) || in_array( $url, $chain, true ) ) {
			return array( 'status' => '未验证', 'note' => '跳转到登录入口、超出本站范围或发生循环。', 'chain' => $chain, 'hops' => $hops );
		}
		$chain[] = $url;
		$time = $deadline - microtime( true );
		if ( $time < 0.25 ) { break; }
		$send = array( 'Accept' => 'text/html', 'Cache-Control' => 'no-cache', 'Pragma' => 'no-cache' );
		if ( $device ) { $send['User-Agent'] = device_user_agent( $device ); }
		if ( ! $hop && $challenge ) { $send['X-LLQ-Observe'] = $challenge['ask']; }
		if ( ! $hop && $share_check ) { $send['X-LLQ-Check'] = $share_check; }
		if ( ! $hop && $direct_only && $observe && ! $share_check ) {
			$path = maintenance_path( (string) wp_parse_url( $url, PHP_URL_PATH ) );
			if ( $path ) { $send['X-LLQ-Link-Check'] = link_probe_stamp( $path, intdiv( time(), 60 ) ); }
		}
		$response = public_probe_get( $url, min( 4, $time ), 1048576, $send );
		if ( is_wp_error( $response ) ) {
			return array( 'status' => '未验证', 'note' => $response->get_error_message(), 'chain' => $chain, 'hops' => $hops );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$http_links = canonical_link_headers( (array) wp_remote_retrieve_header( $response, 'link' ) );
		$hops[] = array( 'url' => $url, 'status' => $code, 'canonical' => $http_links );
		if ( in_array( $code, array( 301, 302, 303, 307, 308 ), true ) ) {
			if ( $direct_only ) {
				return array( 'status' => '未验证', 'http_status' => $code, 'note' => '响应发生跳转，未跟随。', 'chain' => $chain, 'hops' => $hops );
			}
			if ( 'mobile' === $device ) {
				return array( 'status' => '未验证', 'http_status' => $code, 'note' => '手机响应发生跳转，未跟随，请核对跳转目标。', 'chain' => $chain, 'hops' => $hops );
			}
			$next = wp_remote_retrieve_header( $response, 'location' );
			if ( ! is_string( $next ) || '' === trim( $next ) ) { break; }
			$url = \WP_Http::make_absolute_url( explode( '#', $next, 2 )[0], $url );
			continue;
		}
		$body = wp_remote_retrieve_body( $response );
		$headers = array();
		foreach ( array( 'content-type', 'date', 'last-modified', 'age', 'cache-control', 'cache-status', 'x-cache', 'cf-cache-status', 'x-litespeed-cache', 'x-proxy-cache', 'x-fastcgi-cache', 'x-nginx-cache', 'x-robots-tag' ) as $header ) {
			$values = (array) wp_remote_retrieve_header( $response, $header );
			$headers[$header] = array_values( array_filter( array_map( 'trim', array_filter( $values, 'is_string' ) ), 'strlen' ) );
		}
		if ( $http_links ) { $headers['canonical-link'] = $http_links; }
		$trace = array( 'chain' => $chain, 'hops' => $hops, 'http_status' => $code, 'headers' => $headers );
		if ( 200 !== $code || strlen( $body ) > 1048576 || false === stripos( (string) wp_remote_retrieve_header( $response, 'content-type' ), 'text/html' )
			|| preg_match( '/\bid=["\']loginform["\']|name=["\']post_password["\']/i', $body ) ) {
			return array( 'status' => '未验证', 'note' => 'HTTP ' . $code . '，公开 HTML 不可用、超过大小限制或页面要求登录/密码。' ) + $trace;
		}
		$trace['cache_state'] = inspection_cache_state( $headers );
		if ( ! $hop && $challenge && 'cached' !== $trace['cache_state'] ) {
			$proof = render_evidence_state( $body, $headers, $challenge );
			$trace['render_evidence'] = $proof;
			if ( 'matched' === $proof ) {
				$trace['cache_state'] = 'fresh';
			} elseif ( 'mismatch' === $proof || 'age' === $proof ) {
				$trace['cache_state'] = 'unknown';
			}
		} elseif ( 'cached' !== $trace['cache_state'] && false !== strpos( $body, '<!--llq-observe:' ) ) {
			// A receipt served to a request that did not ask for one is evidence of reuse.
			$trace['render_evidence'] = 'mismatch';
			$trace['cache_state'] = 'unknown';
		}
		$fresh = 'fresh' === $trace['cache_state'];
		$cached = 'cached' === $trace['cache_state'];
		if ( $share_check && ! $hop && ! $cached && empty( $trace['render_evidence'] ) && ! array_filter( $headers['age'], static function ( $age ) { return '0' !== $age; } ) ) {
			$trace['share_cache_clear'] = true;
		}
		$note = ( $fresh ? '' : '已读取公开 HTML。' ) . freshness_note( $trace );
		return array( 'status' => $fresh ? '已验证' : '未验证', 'note' => $note, 'body' => $body ) + $trace;
	}
	return array( 'status' => '未验证', 'note' => '已达到请求时限、跳转上限，或响应缺少跳转地址。', 'chain' => $chain, 'hops' => $hops );
}

/** Attribute only elements enclosed in a complete, unambiguous vendor marker pair. */
function inspection_head_sources( \DOMXPath $xpath ): array {
	$stack = $sources = array();
	foreach ( $xpath->query( '//head/* | //head/comment()' ) as $node ) {
		if ( $node instanceof \DOMComment ) {
			$marker = trim( $node->nodeValue );
			$who = '';
			if ( preg_match( '/^This site is optimized with the Yoast SEO\b/i', $marker ) ) { $who = 'Yoast SEO'; }
			if ( preg_match( '/^Search Engine Optimization by Rank Math\b/i', $marker ) ) { $who = 'Rank Math'; }
			if ( $who ) { $stack[] = array( 'owner' => $who, 'paths' => array() ); continue; }
			if ( ! preg_match( '/^\/\s*(Yoast SEO)(?: Premium)? plugin\.?$|^\/\s*(Rank Math) WordPress SEO plugin\.?$/i', $marker, $match ) ) { continue; }
			$last = end( $stack );
			if ( ! $last ) { continue; }
			$close = ( $match[1] ?? '' ) ?: ( $match[2] ?? '' );
			if ( 0 !== strcasecmp( $last['owner'], $close ) ) { $stack = array(); continue; }
			array_pop( $stack );
			foreach ( $last['paths'] as $path ) { $sources[$path] = $last['owner'] . '（公开区块标记）'; }
		} elseif ( 1 === count( $stack ) ) {
			$stack[0]['paths'][] = $node->getNodePath();
		}
	}
	return $sources;
}

/** Use the same MIME test for SEO, GEO and scripts inside the article. */
function jsonld_xpath( string $prefix = '//' ): string {
	return $prefix . 'script[translate(normalize-space(substring-before(concat(@type,";"),";")),"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="application/ld+json"]';
}

function inspection_parse( string $html, array $headers, string $base = '', ?\DOMXPath &$document = null ): array {
	$fields = array_fill_keys( array( 'title', 'description', 'canonical', 'robots', 'X-Robots-Tag', 'dateUpdate', 'schema', 'BreadcrumbList', 'Open Graph', 'X Card' ), array() );
	$errors = array();
	if ( ! class_exists( '\DOMDocument' ) ) { return array( $fields, array( '服务器缺少 PHP DOM 扩展。' ), array() ); }
	$dom = new \DOMDocument();
	$parsed = @$dom->loadHTML( '<?xml encoding="UTF-8"?>' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
	if ( ! $parsed ) { return array( $fields, array( 'HTML 解析失败。' ), array() ); }
	$xpath = new \DOMXPath( $dom );
	$document = $xpath;
	$head_sources = inspection_head_sources( $xpath );
	$schema_scripts = $schema_checks = array();
	$queries = array(
		'title' => array( '//head/title', '' ), 'description' => array( '//head/meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="description"]', 'content' ),
		'canonical' => array( '//head/link[contains(concat(" ",normalize-space(translate(@rel,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz"))," ")," canonical ")]', 'href' ),
		'robots' => array( '//head/meta[@name] | //body//meta[@name and not(ancestor::template or ancestor::noscript or ancestor::svg or ancestor::math or ancestor::textarea or ancestor::script or ancestor::style)]', 'content' ),
		'dateUpdate' => array( '//head/meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="dateupdate"]', 'content' ),
		'schema' => array( jsonld_xpath(), '' ),
	);
	foreach ( $queries as $field => list( $query, $attribute ) ) {
		foreach ( $xpath->query( $query ) as $node ) {
			$value = $attribute ? $node->getAttribute( $attribute ) : $node->textContent;
			$owner = $node->getAttribute( 'data-llq-output' ) === $field ? PLUGIN_NAME : ( $head_sources[$node->getNodePath()] ?? '来源未确认' );
			if ( 'robots' === $field ) {
				$name = strtolower( trim( $node->getAttribute( 'name' ) ) );
				$body = 'head' !== $node->parentNode->nodeName;
				$agents = $body ? array( 'robots', 'googlebot', 'googlebot-news' )
					: array( 'robots', 'googlebot', 'googlebot-news', 'baiduspider', 'bingbot', 'slurp' );
				if ( ! in_array( $name, $agents, true ) ) { continue; }
				if ( count( $fields['robots'] ) >= 128 || strlen( $value ) > 12000 ) {
					$errors[] = 'Robots 声明超出解析上限，请人工核对。';
					continue;
				}
				// Only Google documents body-level support. Preserve the original name and source.
				$fields[$field][] = array(
					'value' => $name . ': ' . $value,
					'owner' => $body ? '来源未确认（正文，仅核对 Google）' : $owner,
					'location' => $body ? 'body' : 'head',
					'scope' => $body && 'robots' === $name ? 'googlebot' : $name,
				);
				continue;
			}
			if ( 'schema' === $field ) {
				if ( count( $schema_scripts ) >= 64 ) {
					$fields['schema'][0]['partial'] = 'JSON-LD 超过 64 段，未完整核对。';
					break;
				}
				if ( strpos( ' ' . $node->getAttribute( 'class' ) . ' ', ' yoast-schema-graph ' ) !== false ) { $owner = 'Yoast SEO（图谱标记）'; }
				elseif ( strpos( ' ' . $node->getAttribute( 'class' ) . ' ', ' rank-math-schema ' ) !== false ) { $owner = 'Rank Math（图谱标记）'; }
				$schema_scripts[] = compact( 'value', 'owner' );
			}
			$excerpt = mb_substr( $value, 0, 12000, 'UTF-8' );
			$fields[$field][] = array( 'value' => $excerpt === $value ? $value : $excerpt . ' …（展示已截断，解析使用完整字段）', 'owner' => $owner );
		}
	}
	if ( $schema_scripts ) {
		$schema_checks = inspect_schema_scripts( $schema_scripts, $base, $fields, $errors, $xpath );
		unset( $schema_scripts );
	}
	foreach ( $xpath->query( '//head/meta[@name or @property]' ) as $node ) {
		$key = strtolower( trim( $node->getAttribute( 'property' ) ?: $node->getAttribute( 'name' ) ) );
		if ( 0 === strpos( $key, 'og:' ) ) { $field = 'Open Graph'; }
		elseif ( 0 === strpos( $key, 'twitter:' ) ) { $field = 'X Card'; }
		else { continue; }
		$fields[$field][] = array( 'value' => mb_substr( $key . ': ' . $node->getAttribute( 'content' ), 0, 2500, 'UTF-8' ),
			'owner' => '1' === $node->getAttribute( 'data-llq-card' ) ? PLUGIN_NAME : ( $head_sources[$node->getNodePath()] ?? '来源未确认' ) );
	}
	foreach ( array( 'Open Graph', 'X Card' ) as $family ) {
		$counts = array_count_values( array_map( static function ( $row ) { return explode( ': ', $row['value'], 2 )[0]; }, $fields[$family] ) );
		foreach ( array( 'og:title','og:description','og:url','og:type','twitter:card','twitter:title','twitter:description' ) as $key ) {
			if ( ( $counts[$key] ?? 0 ) > 1 ) { $errors[] = '重复分享标签 ' . $key . '，请检查输出来源。'; }
		}
	}
	foreach ( (array) ( $headers['x-robots-tag'] ?? array() ) as $value ) {
		if ( is_string( $value ) && '' !== trim( $value ) ) {
			$fields['X-Robots-Tag'][] = array( 'value' => trim( $value ), 'owner' => '来源未确认（HTTP 响应头）' );
		}
	}
	$fields['canonical'] = canonical_evidence( $fields['canonical'], $headers, $base, $xpath, $errors );
	foreach ( array( 'description' => '重复 description', 'canonical' => '多个 canonical', 'title' => '多个 title' ) as $key => $label ) {
		if ( 'canonical' === $key && canonical_agreement( $fields[$key] ) ) { continue; }
		if ( count( $fields[$key] ) > 1 ) { $errors[] = $label; }
	}
	$canonicals = array_map( static function ( $item ) use ( $base ) {
		return inspection_canonical_key( $item['value'], $base );
	}, $fields['canonical'] );
	if ( count( array_unique( array_filter( $canonicals ) ) ) > 1 ) { $errors[] = 'Canonical 指向冲突'; }
	$robots_names = array_map( static function ( $item ) { return $item['scope']; }, $fields['robots'] );
	foreach ( array_count_values( $robots_names ) as $name => $total ) {
		if ( $total > 1 ) { $errors[] = '同一爬虫范围内的多个 Robots meta · ' . $name; }
	}
	$rules = inspection_robot_rules( array_merge( $fields['robots'], $fields['X-Robots-Tag'] ) );
	foreach ( array( 'googlebot', 'baiduspider', 'bingbot', 'slurp', 'googlebot-news' ) as $agent ) {
		if ( ! isset( $rules[$agent] ) && 'googlebot-news' === $agent ) { continue; }
		$effective = ( $rules['robots'] ?? array() ) + ( $rules[$agent] ?? array() );
		if ( isset( $effective['index'], $effective['noindex'] ) ) { $errors[] = "robots 索引指令冲突（{$agent}）"; }
		if ( isset( $effective['follow'], $effective['nofollow'] ) ) { $errors[] = "robots 链接跟随指令冲突（{$agent}）"; }
	}
	$dates = array_map( static function ( $item ) {
		$raw = trim( $item['value'] );
		$stamp = strtotime( $raw );
		return false === $stamp ? $raw : (string) $stamp;
	}, $fields['dateUpdate'] );
	if ( count( array_unique( $dates ) ) > 1 ) { $errors[] = 'dateUpdate 实测值冲突。'; }
	return array( $fields, array_values( array_unique( $errors ) ), array_values( array_unique( $schema_checks ) ) );
}

/** Report observable fields separately from parser and conflict errors. */
function share_missing_fields( array $fields ): array {
	$missing = array();
	foreach ( array( 'Open Graph' => array( 'og:title', 'og:type', 'og:url', 'og:image' ), 'X Card' => array( 'twitter:card' ) ) as $format => $keys ) {
		$seen = array();
		foreach ( $fields[$format] ?? array() as $row ) {
			$pair = explode( ': ', (string) ( $row['value'] ?? '' ), 2 );
			if ( '' !== trim( $pair[1] ?? '' ) ) { $seen[] = 'og:image:url' === $pair[0] ? 'og:image' : $pair[0]; }
		}
		$absent = array_diff( $keys, $seen );
		if ( $absent ) { $missing[$format] = $seen ? implode( '、', $absent ) : $format; }
	}
	return $missing;
}

function schema_entity_checks( array $entity, string $base = '' ): array {
	$types = inspection_schema_types( $entity );
	$checks = array();
	$recommend = array(
		'Service' => array( 'serviceType' => '服务类别', 'provider' => '服务机构', 'areaServed' => '服务地区' ),
		'Course' => array( 'provider' => '开课机构', 'description' => '课程介绍' ),
		'SoftwareApplication' => array( 'operatingSystem' => '操作系统', 'applicationCategory' => '应用类别' ),
		'Event' => array( 'startDate' => '开始日期', 'location' => '场地' ),
		'LocalBusiness' => array( 'address' => '地址', 'telephone' => '公开电话' ),
	);
	foreach ( array_intersect( $types, array_keys( $recommend ) ) as $type ) {
		$missing = array();
		foreach ( $recommend[$type] as $key => $label ) {
			if ( empty( $entity[$key] ) ) { $missing[] = $label; }
		}
		if ( $missing ) { $checks[] = $type . ' 可核对公开资料：' . implode( '、', $missing ) . '。'; }
	}
	if ( in_array( 'Event', $types, true ) && isset( $entity['startDate'], $entity['endDate'] )
		&& is_string( $entity['startDate'] ) && is_string( $entity['endDate'] )
		&& inspection_valid_date( $entity['startDate'] ) && inspection_valid_date( $entity['endDate'] )
		&& strtotime( $entity['endDate'] ) < strtotime( $entity['startDate'] ) ) { $checks[] = '活动结束时间早于开始时间。'; }
	if ( array_intersect( $types, array( 'Person', 'Organization', 'Product', 'WebSite' ) ) && empty( $entity['name'] ) ) {
		$checks[] = implode( '、', $types ) . ' 缺少名称，请核对原始资料。';
	}
	if ( in_array( 'Person', $types, true ) && empty( $entity['url'] ) && empty( $entity['sameAs'] ) ) { $checks[] = '个人资料可补充公开简介或本人资料链接。'; }
	if ( in_array( 'Organization', $types, true ) ) {
		$checks[] = inspected_logo_note( $entity );
	}
	if ( array_intersect( $types, array( 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle' ) ) ) {
		$checks = array_merge( $checks, inspected_article( $entity ) );
	}
	if ( in_array( 'BreadcrumbList', $types, true ) ) {
		$checks[] = inspected_breadcrumbs( $entity, $base );
	}
	if ( in_array( 'ProductGroup', $types, true ) ) {
		$checks = array_merge( $checks, inspected_variants( $entity ) );
	}
	if ( in_array( 'Product', $types, true ) ) {
		if ( empty( $entity['model'] ) && empty( $entity['sku'] ) && empty( $entity['mpn'] ) && empty( $entity['gtin'] ) ) { $checks[] = 'Product 未见明确的型号或商品标识。'; }
		if ( empty( $entity['image'] ) ) { $checks[] = 'Product 可补充真实公开的商品图片。'; }
		$checks = array_merge( $checks, rich_product_checks( $entity ) );
	}
	return $checks;
}

function inspection_url( array $args = array() ): string {
	return add_query_arg( $args, admin_url( 'admin.php?page=local-search-seo-inspect' ) );
}

function inspect_submit(): void {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== request_http_method() ) { wp_die( '需要站点管理权限。', '', array( 'response' => 403 ) ); }
	check_admin_referer( 'llq_inspect' );
	$mode = maintenance_input( $_POST, 'mode' );
	if ( 'restore_fields' === $mode ) { restore_output_submit(); }
	if ( 'reset' === $mode ) {
		confirm_write( '清除本页历史自动让权记录？', inspection_url(), wp_unslash( $_POST ) );
		$id = absint( maintenance_input( $_POST, 'page_id' ) );
		if ( $id ) { delete_post_meta( $id, '_llq_foreign_output' ); } else { delete_option( 'llq_foreign_home' ); }
		wp_safe_redirect( inspection_url( array( 'ids' => $id ) ), 303 ); exit;
	}
	$input = maintenance_input( $_POST, 'ids' );
	$override = maintenance_input( $_POST, 'url' );
	$method = maintenance_input( $_POST, 'lookup' );
	if ( '' !== $input && '' !== $override ) {
		if ( 'url' === $method ) { $input = ''; }
		if ( 'ids' === $method ) { $override = ''; }
	}
	$tokens = preg_split( '/[\s,，]+/', $input, -1, PREG_SPLIT_NO_EMPTY );
	if ( ( '' === $override && ! $tokens ) || count( $tokens ) > ( '' === $override ? 3 : 1 ) ) {
		wp_die( '请填写 1 至 3 个内容编号（首页用 0），或单独输入一个本站 URL。', '', array( 'response' => 400, 'back_link' => true ) );
	}
	inspection_save_report( inspection_collect( $tokens, $override, '1' === maintenance_input( $_POST, 'check_links' ), '1' === maintenance_input( $_POST, 'check_index' ), 12, '1' === maintenance_input( $_POST, 'check_mobile' ) ) );
	wp_safe_redirect( inspection_url(), 303 );
	exit;
}

function inspection_collect( array $tokens, string $override = '', bool $check_links = false, bool $check_index = false, int $seconds = 12, bool $mobile = false ): array {
	$report = $page_parameters = $targets = array();
	$config = (array) get_option( 'llq_output_settings' );
	$profile = geo_brand_profile( $config );
	$deadline = microtime( true ) + max( 1, min( 12, $seconds ) );
	$manual = '' !== $override;
	if ( $manual ) { $tokens = array( '0' ); }
	// Validate the entire batch before the first HTTP request. ID 0 and the static front page share one target.
	$targets_by_id = array();
	foreach ( $tokens as $token ) {
		if ( ! is_scalar( $token ) || ! preg_match( '/^(?:0|[1-9][0-9]*)$/D', (string) $token ) || (string) (int) $token !== (string) $token ) {
			wp_die( '存在无效的内容编号。', '', array( 'response' => 400, 'back_link' => true ) );
		}
		$id = (int) $token;
		if ( ! $manual && ! $id && 'page' === get_option( 'show_on_front' ) ) { $id = (int) get_option( 'page_on_front' ); }
		if ( ! isset( $targets_by_id[$id] ) ) { $targets_by_id[$id] = (string) $token; }
	}
	foreach ( $targets_by_id as $id => $token ) {
		$url = $manual ? $override : ( $id ? get_permalink( $id ) : home_url( '/' ) );
		if ( ! $manual && ( ( $id && ! route_public_post( $id ) ) || ! $url ) ) {
			$report[] = array( 'id' => $id, 'time' => time(), 'status' => '未验证', 'note' => '内容未公开、受密码保护或不存在。', 'fields' => array(), 'errors' => array(), 'preview' => array(), 'chain' => array(),
				'context' => inspection_context( 'unknown', '不可公开采样的内容', $id ), 'requested_ids' => $token );
			continue;
		}
		$fetched = inspection_sample( (string) $url, $deadline, false, $mobile ? 'desktop' : '' );
		$chain = $fetched['chain'];
		$final = $chain ? end( $chain ) : $url;
		$standard = ! $manual && same_url( $url, $final );
		if ( $standard ) { $context = inspection_content_context( $id ); }
		elseif ( 404 === ( $fetched['http_status'] ?? 0 ) ) { $context = inspection_context( 'not_found', '404 页面' ); }
		elseif ( isset( $fetched['body'] ) ) { $context = inspection_context_for_url( $final ); }
		else { $context = inspection_context( 'unknown', '对象未知或未验证' ); }
		$content_id = $context['content_id'];
		$term_sources = array();
		$preview = null === $content_id ? term_inspection_preview( $context, $term_sources ) : inspection_content_preview( $content_id, $config );
		if ( $term_sources ) { $fetched['preview_sources'] = $term_sources; }
		if ( null !== $content_id ) {
			// Snapshot only the origin flag. A later edit must not relabel a historical preview.
			foreach ( array( 'title', 'description' ) as $key ) {
				$fetched['preview_manual'][$key] = '' !== text_override( $content_id, $key );
			}
		}
		if ( ! empty( $context['listing'] ) ) {
			$listing = $context['listing'];
			$preview['canonical'] = $listing['url'];
			if ( listing_suffix( $listing ) ) { $preview['title'] = resolve_title( $content_id, false, null, array(), listing_suffix( $listing ) ); }
			$preview['description'] = listing_description( $preview['description'], $listing );
			$preview['schema'] = empty( $config['schema'] ) ? '' : schema_json( listing_graph( $listing ) );
			foreach ( output_fields() as $field ) {
				$fetched['owners'][$field] = output_responsibility( $field, $content_id, $config )['owner'];
			}
		}
		if ( ! empty( $context['taxonomy'] ) ) {
			foreach ( array_keys( $preview ) as $field ) {
				$fetched['owners'][$field] = term_owns_output( $field, $context['taxonomy'] ) ? 'local' : 'external';
			}
		}
		$expected_url = null === $content_id ? '' : ( $content_id ? get_permalink( $content_id ) : home_url( '/' ) );
		if ( $expected_url && same_url( $expected_url, $final ) ) {
			foreach ( output_fields() as $field ) {
				if ( array_key_exists( $field, $preview ) ) {
					$fetched['owners'][$field] = output_responsibility( $field, $content_id, $config )['owner'];
				}
			}
		}
		if ( ! empty( $context['archive_listing']['url'] ) ) {
			$preview['canonical'] = $context['archive_listing']['url'];
			$fetched['owners']['canonical'] = 'local';
			if ( ! empty( $context['archive_listing']['description'] ) ) {
				$preview['description'] = $context['archive_listing']['description'];
				$fetched['owners']['description'] = 'local';
			}
		}
		$fields = $errors = array();
		if ( isset( $fetched['body'] ) ) {
			$document = null;
			list( $fields, $errors, $fetched['schema_checks'] ) = inspection_parse( $fetched['body'], $fetched['headers'], end( $fetched['chain'] ), $document );
			if ( in_array( '服务器缺少 PHP DOM 扩展。', $errors, true ) || in_array( 'HTML 解析失败。', $errors, true ) ) {
				$fetched['status'] = '未验证';
				$fields = array();
			}
			if ( $document instanceof \DOMXPath && $fields ) {
				$fetched['observed_html'] = true;
				$fetched['repeat'] = public_repeat_sample( (string) $url, $fetched, $fields, $mobile ? 'desktop' : 'default', $errors );
				if ( $mobile ) { $fetched['desktop'] = device_sample( $document, $fields, $final ); }
				$fetched['link_sample'] = public_link_sample( $document, $final, $context, '已验证' === $fetched['status'], $fields, $fetched['cache_state'] ?? '' );
				$fetched['schema_checks'] = array_values( array_unique( array_merge( $fetched['schema_checks'], inspection_schema_advice( $fields, $preview, $context ) ) ) );
				$fetched['schema_help'] = public_schema_help( $fields, $context, $config );
				$parameters = array();
				$details = public_content_report( $document, $fields, $final, $context );
				$fetched['content_checks'] = $details['checks'];
				$fetched['date_evidence'] = $details['dates'] ?? array();
				if ( $check_links ) { $targets[count( $report )] = $details['targets']; }
				$geo_context = geo_context( $content_id ?? 0, $profile, null !== $content_id && is_homepage_id( $content_id ) );
				if ( '已验证' === $fetched['status'] && $standard && $content_id && current_user_can( 'edit_post', $content_id ) ) {
					$original = get_post( $content_id );
					if ( $original instanceof \WP_Post && ! $original->post_password && 'publish' === $original->post_status && false === strpos( $original->post_content, '<!--nextpage' ) ) {
						$saved = geo_saved_report( $original, $geo_context );
						$geo_context['saved_lead'] = $saved['reader']['lead'] ?? '';
					}
				}
				$geo = geo_page_report( $fetched['body'], $config, $geo_context, true, $parameters );
				if ( $parameters || 'product' === $geo_context['kind'] || '' !== $geo_context['identity'] ) {
					$geo['observations'][] = 'INFO · ' . ( $standard ?
						( $parameters ? sprintf( '可用于跨页比较的同条件数据 %d 组（上限 100 组）。', count( $parameters ) ) : '跨页比较暂缺同一对象、同一条件的数据组合。单页属性核对结果见下方。' )
						: '跨页比较需按内容编号复检标准地址。' );
				}
				if ( '已验证' === $fetched['status'] && $standard && $content_id && $parameters ) { $page_parameters[count( $report )] = $parameters; }
				$fetched['geo'] = $geo['observations'];
				$fetched['geo_findings'] = geo_page_items( $geo );
				$fetched['model_check'] = $geo['model_check'] ?? array();
				$fetched['geo_profile_signature'] = geo_profile_signature( $profile );
			}
		}
		if ( empty( $fetched['observed_html'] ) ) { $fetched['geo'] = array( 'UNKNOWN · 公开响应尚未验证，正文检测结论暂不可用。' ); }
		unset( $fetched['body'], $fields['schema'][0]['product_evidence'] );
		$report[] = $fetched + array( 'id' => $content_id ?? 0, 'time' => time(), 'fields' => $fields, 'errors' => $errors, 'preview' => $preview, 'standard' => $standard,
			'context' => $context, 'requested_url' => $url, 'requested_ids' => $manual ? '' : $token,
			'config_signature' => output_settings_signature( $config ) );
	}
	if ( $mobile ) {
		foreach ( $report as &$pair ) {
			device_review( $pair, $deadline );
			unset( $pair['desktop'] );
		}
		unset( $pair );
	}
	geo_compare_pages( $report, $page_parameters );
	if ( $targets ) { check_public_targets( $report, $targets, $deadline ); }
	foreach ( $report as &$sample ) {
		if ( empty( $sample['observed_html'] ) || '已验证' === $sample['status'] ) { continue; }
		// Diagnostic observations never become proof of a fix, a takeover or cross-page consistency.
		$sample['geo'] = preg_replace( '/^PASS · /u', 'INFO · 本次观测：', $sample['geo'] );
		foreach ( array( 'geo_findings', 'content_checks' ) as $section ) {
			foreach ( $sample[$section] as $i => $row ) {
				if ( '通过' === $row['status'] ) { $sample[$section][$i]['status'] = '已观测'; }
			}
		}
	}
	unset( $sample );
	if ( $check_index ) { collect_index_review( $report ); }
	$group = review_request( $report );
	foreach ( $report as $index => $item ) {
		$report[$index]['group_ids'] = $group['ids'] ?? '';
		$report[$index]['check_links'] = $check_links;
		$report[$index]['input_signature'] = review_input_signature( $item );
		$report[$index]['sample_stamp'] = output_settings_signature( $report[$index] );
	}
	return $report;
}

function inspection_content_preview( int $id, array $config ): array {
	$preview = array(
		'title' => resolve_title( $id ), 'description' => resolve_description( $id ), 'canonical' => resolve_canonical( $id ),
		'robots' => ! get_option( 'blog_public' ) || '1' === meta_value( $id, 'noindex' ) ? 'noindex' : '未设置 noindex',
		'X-Robots-Tag' => '由 HTTP 响应决定', 'dateUpdate' => '', 'schema' => '',
	);
	$dates = schema_dates( $id );
	if ( optional_module( 'baidu' ) && ! empty( $config['date'] ) && $dates ) { $preview['dateUpdate'] = $dates['dateModified'] ?? $dates['datePublished']; }
	if ( ! empty( $config['schema'] ) && $preview['canonical'] ) { $preview['schema'] = schema_json( schema_graph( $id, $preview['canonical'], is_homepage_id( $id ) ) ); }
	return $preview;
}

function inspection_save_report( array $report ): void {
	if ( set_transient( 'llq_inspection_' . get_current_user_id(), $report, HOUR_IN_SECONDS ) ) {
		foreach ( $report as $item ) {
			if ( ! empty( $item['requested_url'] ) ) { remember_link_sample( $item['requested_url'], $item['link_sample'] ?? array() ); }
		}
		review_public_update( $report );
		remember_public_audit( $report );
		set_transient( 'llq_inspection_last_' . get_current_user_id(), time(), 7 * DAY_IN_SECONDS );
	}
	remember_inspection_titles( $report );
	foreach ( $report as $item ) {
		// 标题读数只关联到该内容的标准地址，分页与手工网址保留在完整报告。
		if ( ! empty( $item['standard'] ) ) {
			$compact = array_intersect_key( $item, array_flip( array( 'id', 'time', 'status', 'note', 'chain', 'standard', 'input_signature' ) ) );
			$compact['fields'] = array_intersect_key( $item['fields'], array( 'title' => true, 'description' => true ) );
			set_transient( 'llq_title_sample_' . get_current_user_id() . '_' . $item['id'], $compact, HOUR_IN_SECONDS );
		}
	}
}

function inspection_value( string $value, string $label ): void {
	$long = strlen( $value ) > 200;
	if ( $long ) { echo '<details data-llq-evidence-drawer><summary>' . esc_html( $label ) . '</summary>'; }
	echo '<div class="llq-evidence-value">' . esc_html( '' === $value ? '—' : $value ) . '</div>';
	if ( $long ) { echo '</details>'; }
}

function inspection_report_strings( $values ): array {
	return is_array( $values ) ? array_filter( $values, 'is_string' ) : array();
}

function register_output_settings(): void {
	register_setting( 'llq_geo_brand', 'llq_geo_brand', array( 'sanitize_callback' => __NAMESPACE__ . '\geo_brand_clean' ) );
	register_setting( 'llq_output', 'llq_output_settings', array( 'sanitize_callback' => static function ( $input ) {
		$input = is_array( $input ) ? $input : array();
		return array(
			'schema' => ! empty( $input['schema'] ), 'date' => ! empty( $input['date'] ), 'baidu' => ! empty( $input['baidu'] ),
			'organization' => seo_plain_text( is_string( $input['organization'] ?? null ) ? $input['organization'] : '' ),
			'organization_logo' => schema_public_url( $input['organization_logo'] ?? '' ),
			'organization_alternate' => seo_plain_text( is_string( $input['organization_alternate'] ?? null ) ? $input['organization_alternate'] : '' ),
			'organization_profiles' => schema_profiles( $input['organization_profiles'] ?? '' ),
			'schema_breadcrumbs' => ! empty( $input['schema_breadcrumbs'] ),
			'visible_breadcrumbs' => ! empty( $input['visible_breadcrumbs'] ),
			'schema_featured_image' => ! empty( $input['schema_featured_image'] ),
			'external' => array_values( array_intersect( output_fields(), array_filter( (array) ( $input['external'] ?? array() ), 'is_string' ) ) ),
		);
	} ) );
}

function render_output_settings(): void {
	$s = (array) get_option( 'llq_output_settings' );
	$report = output_recent_report();
	$samples = array_filter( $report, __NAMESPACE__ . '\\inspection_report_has_content' );
	echo '<h2>输出分工</h2>';
	render_output_guidance( $s );
	echo '<form id="llq-output-settings" data-llq-output-settings method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '">';
	settings_fields( 'llq_output' );
	foreach ( output_switches() as $field => list( $key, $label ) ) {
		if ( 'dateUpdate' === $field ) {
			if ( ! optional_module( 'baidu' ) ) { continue; }
			echo '<details' . ( ! empty( $s['date'] ) && output_is_manually_delegated( 'dateUpdate', $s ) ? ' open' : '' ) . '><summary>百度设置</summary>';
		}
		$enabled = ! empty( $s[$key] );
		$manual = in_array( $field, (array) ( $s['external'] ?? array() ), true );
		$provider = output_seo_provider();
		$help = 'schema' === $field ? '启用本站结构化数据' : '输出百度更新时间';
		echo '<p><label><input type="checkbox" data-llq-output-switch="' . esc_attr( $field ) . '" data-llq-provider="' . esc_attr( $provider ) . '" name="llq_output_settings[' . esc_attr( $key ) . ']" value="1" ' . checked( $enabled, true, false ) . '> ' . esc_html( $help . '（' . $label . '）' ) . '</label> <strong class="description" data-llq-output-conflict="' . esc_attr( $field ) . '" role="status"' . ( $enabled && ( $manual || $provider ) ? '' : ' hidden' ) . '>本站插件不会输出此字段。</strong></p>';
		$owner_label = output_multiple_seo_providers() ? '负责方未确认' : ( $provider ? '已暂停 · ' . $provider . ' 已启用，实际来源待复检' : '本站负责' );
		echo '<p data-llq-owner-line="' . esc_attr( $field ) . '">' . esc_html( ( $enabled ? '已启用' : '已关闭' ) . ' · ' . ( $manual ? '已指定其他组件' : $owner_label ) ) . '</p>';
		if ( ! $provider ) {
			echo '<button type="button" class="button" hidden data-llq-assign="' . esc_attr( $field ) . '">准备交回本站（保存后生效）</button>';
		}
		if ( $samples ) {
			$open = $enabled && ( $manual || $provider );
			foreach ( $samples as $item ) {
				if ( 'verified' !== public_read_state( $item ) || ( $enabled && empty( $item['fields'][$field] ) ) ) {
					$open = true;
					break;
				}
			}
			echo '<details' . ( $open ? ' open' : '' ) . '><summary>' . esc_html( $label ) . ' 复检记录 · ' . count( $samples ) . ' 页</summary>';
			foreach ( $samples as $item ) {
				echo '<p class="description">' . esc_html( ( $item['id'] ? '内容 #' . $item['id'] : '首页' ) . ' · ' . output_status_text( $field, $item['id'], $s ) . ' · ' . output_observed_text( $field, $item ) ) . '</p>';
			}
			echo '</details>';
		} else {
			echo '<p class="description">' . esc_html( output_observed_text( $field, null ) ) . '</p>';
		}
	}
	if ( optional_module( 'baidu' ) ) {
		echo '<p><label><input type="checkbox" name="llq_output_settings[baidu]" value="1" ' . checked( ! empty( $s['baidu'] ), true, false ) . '> 百度标题提醒（参考值 32 字）</label></p></details>';
	} else {
		foreach ( array( 'baidu', 'date' ) as $field ) {
			if ( ! empty( $s[$field] ) ) { echo '<input type="hidden" name="llq_output_settings[' . esc_attr( $field ) . ']" value="1">'; }
		}
	}
	echo '<p><a href="' . esc_url( inspection_url() ) . '">公开页面复检</a></p>';
	$labels = array( 'title' => '标题', 'description' => '页面描述', 'canonical' => '规范网址', 'robots' => '收录设置', 'keywords' => '关键词', 'dateUpdate' => '百度更新时间', 'schema' => '结构化数据' );
	echo '<details' . ( ! empty( $s['external'] ) ? ' open' : '' ) . '><summary>交给其他组件输出</summary><fieldset><legend>勾选后，本插件在全站停止输出对应字段。</legend>';
	foreach ( output_fields() as $field ) {
		echo '<label style="margin-right:12px"><input type="checkbox" name="llq_output_settings[external][]" value="' . esc_attr( $field ) . '" ' . checked( in_array( $field, (array) ( $s['external'] ?? array() ), true ), true, false ) . '> ' . esc_html( $labels[$field] ?? $field ) . '</label>';
	}
	echo '</fieldset></details>';
	echo '<p>调整影响全站，保存后请复检。规范网址未确认时跳过图谱。</p>';
	echo '<p role="status" data-llq-owner-preview></p>';
	submit_button( '保存输出设置' ); echo '</form>';
	render_output_restore( $report, $s );
}

function render_organization_settings(): void {
	$s = (array) get_option( 'llq_output_settings' );
	if ( empty( $s['organization'] ) && in_array( site_profile()['type'], array( 'auto', 'organization' ), true ) ) {
		echo '<p class="llq-review-changes">机构网站请填写机构全称，个人站可留空。</p>';
	}
	echo '<h2>机构资料与页面导航</h2>';
	$profile = site_profile();
	if ( in_array( $profile['type'], array( 'none', 'person' ), true ) ) {
		echo '<p>当前设置不会以机构名义发布。<a href="' . esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-profile' ) ) . '">核对网站主体</a></p>';
	} else {
		echo '<p>标志和资料链接均可选。</p>';
	}
	echo '<div class="llq-form-grid">';
	foreach ( schema_profile_fields() as $key => $label ) {
		echo '<label>' . esc_html( $label );
		if ( 'organization_profiles' === $key ) {
			echo '<textarea form="llq-output-settings" name="llq_output_settings[organization_profiles]" rows="3">' . esc_textarea( implode( "\n", schema_profiles( $s[$key] ?? array() ) ) ) . '</textarea>';
		} else {
			echo '<input form="llq-output-settings" name="llq_output_settings[' . esc_attr( $key ) . ']" value="' . esc_attr( $s[$key] ?? '' ) . '">';
		}
		echo '</label>';
	}
	echo '</div>';
	echo '<h3>图片与面包屑</h3><p>主题已有导航时，可只启用搜索引擎面包屑。</p>';
	echo '<details><summary>栏目路径规则</summary><p>首页不生成面包屑。多个分类时请在编辑器选择主分类。商城和构造器的导航由原组件管理。</p></details>';
	if ( empty( $s['schema'] ) || output_seo_provider() || output_is_manually_delegated( 'schema', $s ) ) {
		echo '<p>本站图谱未开启或由其他组件输出。勾选面包屑不会接管。<a href="' . esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-output-owner' ) ) . '">查看输出分工</a></p>';
	}
	foreach ( array( 'schema_featured_image' => '未指定代表图时使用公开特色图', 'schema_breadcrumbs' => '搜索引擎面包屑（BreadcrumbList）', 'visible_breadcrumbs' => '在正文上方显示面包屑导航' ) as $key => $label ) {
		$enabled = 'visible_breadcrumbs' === $key ? schema_visible_breadcrumbs_enabled( $s ) : ! empty( $s[$key] );
		echo '<p><label><input form="llq-output-settings" type="checkbox" name="llq_output_settings[' . esc_attr( $key ) . ']" value="1" ' . checked( $enabled, true, false ) . '> ' . esc_html( $label ) . '</label></p>';
	}
	echo '<button type="submit" form="llq-output-settings" class="button button-primary">保存机构与导航设置</button> ';
	echo '<a class="button" href="' . esc_url( inspection_url( array( 'ids' => 0 ) ) ) . '">复检首页主体</a> <a class="button" href="' . esc_url( audit_screen_url() ) . '">选择内页检查路径</a>';
}

function render_editor_output_preview( int $id ): void {
	$title = resolve_title( $id );
	$s = (array) get_option( 'llq_output_settings' );
	$sample = inspection_title_sample( $id );
	$owner = output_owner( 'title', $id );
	echo '<p>拟保存的 SEO 标题：<strong data-llq-title-preview data-llq-fallback="' . esc_attr( resolve_title( $id, true ) ) . '">' . esc_html( $title ) . '</strong></p>';
	echo '<p>最近一次公开 &lt;title&gt;：' . esc_html( output_observed_text( 'title', $sample ) ) . '</p>';
	$title_fields = is_array( $sample['fields'] ?? null ) ? $sample['fields'] : array();
	foreach ( (array) ( $title_fields['title'] ?? array() ) as $entry ) {
		if ( is_array( $entry ) && is_string( $entry['value'] ?? null ) ) { echo '<p><strong>' . esc_html( $entry['value'] ) . '</strong></p>'; }
	}
	if ( 'local' !== $owner ) {
		echo '<p><strong>' . esc_html( output_status_text( 'title', $id, $s ) ) . '</strong>。' . ( 'unknown' === $owner ? '请先复检公开标题，确认输出来源。' : ( 'external' === $owner ? '请在搜索设置核对 title 的负责方，再到主题或负责组件编辑标题。' : '请在对应 SEO 插件的本页标题设置中编辑。' ) ) . '</p>';
	}
	if ( optional_module( 'baidu' ) && ! empty( $s['baidu'] ) ) {
		echo '<p data-llq-baidu-hint>' . ( mb_strlen( $title, 'UTF-8' ) > 32 ? '标题超过 32 字，请按需精简并保留重要型号和限定条件。' : '32 字仅为编辑参考，请优先准确表达主题。' ) . '</p>';
	} else {
		echo '<p>搜索标题可能随查询及设备被截断。</p>';
	}
}

function render_editor_schema( int $id ): void {
	$settings = (array) get_option( 'llq_output_settings' );
	$route = editor_output_route( $id, 'schema' );
	if ( empty( $settings['schema'] ) || '' !== $route ) {
		$reason = empty( $settings['schema'] ) ? '本站 JSON-LD 未开启' : $route;
		echo '<div class="llq-routing" role="note">' . esc_html( $reason ) . '。保存资料不会开启本站图谱。';
		if ( current_user_can( 'manage_options' ) ) {
			echo ' <a target="_blank" rel="noopener" href="' . esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-output-owner' ) ) . '">查看公开输出</a>';
		}
		echo '</div>';
	}
	echo '<p><label>结构化内容类型 <select name="local_search_seo[schema_kind]">';
	$saved = meta_value( $id, 'schema_kind' );
	foreach ( array( '' => __( '按 WordPress 类型', 'local-search-seo' ) ) + entity_choices( $id, $saved ) as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '" ' . selected( meta_value( $id, 'schema_kind' ), $key, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></label></p>';
	if ( 'product' === entity_kind( $id ) && optional_module( 'product', $id ) ) {
		render_product_record( product_record( get_post( $id ) ) );
	}
	render_schema_details( $id, $saved );
	render_schema_editor_fields( $id );
}

function render_schema_editor_fields( int $id ): void {
	$labels = schema_post_fields();
	$choices = array(
		'schema_author_source' => array( '' => '沿用手填作者', 'wp' => '手填优先，留空时使用公开署名' ),
		'schema_offer_mode' => array( '' => '询盘或未公布售价', 'sale' => '确认本页已公开销售价格和币种' ),
		'schema_availability' => array( '' => '省略库存信息' ) + schema_availability_values(),
	);
	$groups = array(
		'文章与导航' => array( 'schema_author', 'schema_author_url', 'schema_author_source', 'schema_image', 'schema_parent' ),
		'产品与公开报价' => array( 'schema_model', 'schema_sku', 'schema_brand', 'schema_offer_mode', 'schema_price', 'schema_currency', 'schema_availability' ),
	);
	$post = get_post( $id );
	if ( $post && ! catalog_module( $post ) && ! schema_shop_handles_product( $post ) ) {
		$terms = breadcrumb_terms( $id );
		if ( $terms ) {
			$groups['文章与导航'][] = 'schema_term';
			$choices['schema_term'] = array( '' => '自动（有多个分类时请选择）' );
			foreach ( $terms as $key => $term ) { $choices['schema_term'][$key] = $term->name . ' · ' . $term->taxonomy; }
		}
	}
	if ( ! optional_module( 'product', $id ) ) { unset( $groups['产品与公开报价'] ); }
	elseif ( $post && ! schema_shop_handles_product( $post ) ) {
		$groups['多规格商品（每种规格独立页面）'] = array( 'schema_group_id', 'schema_group_name', 'schema_variant_color', 'schema_variant_size', 'schema_variant_material', 'schema_variant_pattern' );
	}
	foreach ( $groups as $label => $keys ) {
		echo '<details><summary>' . esc_html( $label ) . '</summary>';
		if ( '多规格商品（每种规格独立页面）' === $label ) {
			echo '<p>同类型 2–20 个公开商品使用相同系列编号、名称、品牌和规格维度，各填独立 SKU、型号和页面可核对的规格值。信息不完整时保留单品输出。</p>';
			if ( meta_value( $id, 'schema_group_id' ) ) { echo '<p>' . ( product_group_data( $id ) ? '系列资料已匹配，发布后请复检图谱。' : '尚未组成有效系列，请核对关联商品、重复 SKU 和规格原文。' ) . '</p>'; }
		}
		if ( '产品与公开报价' === $label ) {
			echo '<p>询盘模式不显示报价。公开销售需填写有效价格和币种。</p>';
		}
		foreach ( $keys as $key ) {
			$name = 'local_search_seo[' . esc_attr( $key ) . ']';
			$value = meta_value( $id, $key );
			echo '<p><label>' . esc_html( $labels[$key] ) . ' ';
			if ( isset( $choices[$key] ) ) {
				echo '<select name="' . esc_attr( $name ) . '">';
				foreach ( $choices[$key] as $option => $caption ) {
					echo '<option value="' . esc_attr( $option ) . '" ' . selected( $value, $option, false ) . '>' . esc_html( $caption ) . '</option>';
				}
				echo '</select>';
			} else {
				echo '<input class="widefat" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
			}
			echo '</label></p>';
		}
		echo '</details>';
	}
}
