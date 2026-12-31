<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/core/url-identity.php';

require_once __DIR__ . '/seo-suites.php';

require_once __DIR__ . '/canonical-evidence.php';

function inspection_field_labels(): array {
	return array(
		'title' => '标题 (Title)', 'description' => '描述 (Description)', 'canonical' => '规范网址 (Canonical)',
		'robots' => '索引意图 (Robots)', 'X-Robots-Tag' => 'HTTP 索引指令', 'dateUpdate' => '更新时间 (dateUpdate)',
		'schema' => '结构化数据 (JSON-LD)', 'BreadcrumbList' => '面包屑 (JSON-LD)',
		'Open Graph' => 'Open Graph', 'X Card' => 'X Card',
	);
}

function inspection_field_rows( $rows ): array {
	return is_array( $rows ) ? array_values( array_filter( $rows, static function ( $row ) {
		return is_array( $row ) && is_string( $row['value'] ?? null ) && is_string( $row['owner'] ?? null );
	} ) ) : array();
}

require_once __DIR__ . '/schema-inspection.php';

function inspection_json_value( $value ) {
	if ( $value instanceof \stdClass ) {
		$fields = get_object_vars( $value );
		ksort( $fields );
		return (object) array_map( __NAMESPACE__ . '\inspection_json_value', $fields );
	}
	return is_array( $value ) ? array_map( __NAMESPACE__ . '\inspection_json_value', $value ) : $value;
}

function inspection_json_equal( string $expected, string $actual ): ?bool {
	$left = json_decode( $expected );
	$right = json_decode( $actual );
	if ( ! ( is_object( $left ) || is_array( $left ) ) || ! ( is_object( $right ) || is_array( $right ) ) ) { return null; }
	return json_encode( inspection_json_value( $left ), JSON_PRESERVE_ZERO_FRACTION ) === json_encode( inspection_json_value( $right ), JSON_PRESERVE_ZERO_FRACTION );
}

function inspection_rule_notes( string $field, array $errors ): array {
	$patterns = array(
		'title' => '/多个 title/u', 'description' => '/重复 description/u', 'canonical' => '/canonical/ui',
		'robots' => '/robots/ui', 'X-Robots-Tag' => '/robots.*冲突/ui', 'dateUpdate' => '/dateUpdate/u',
		'schema' => '/JSON-LD/u', 'BreadcrumbList' => '/重复声明实体.*BreadcrumbList/ui',
		'Open Graph' => '/重复分享标签 og:/ui', 'X Card' => '/重复分享标签 twitter:/ui',
	);
	return isset( $patterns[$field] ) ? array_values( preg_grep( $patterns[$field], $errors ) ) : array();
}

/**
 * Keep scope within one tag/header. A parameter value (e.g. max-image-preview:none)
 * is not a standalone directive. Accept both comma and whitespace separators.
 */
function inspection_robot_rules( array $rows ): array {
	$rules = array();
	$parameters = array( 'max-snippet', 'max-video-preview', 'max-image-preview', 'unavailable_after' );
	foreach ( $rows as $row ) {
		if ( ! is_string( $row['value'] ?? null ) ) { continue; }
		$meta = isset( $row['scope'] ) && is_string( $row['scope'] );
		$scope = $meta ? $row['scope'] : 'robots';
		$content = $meta ? ( explode( ':', $row['value'], 2 )[1] ?? '' ) : $row['value'];
		$value = preg_replace( '/\s*:\s*/', ':', strtolower( $content ) );
		foreach ( preg_split( '/[,\s]+/', $value, -1, PREG_SPLIT_NO_EMPTY ) as $token ) {
			if ( preg_match( '/^([a-z*][\w*-]*):(.*)$/D', $token, $match ) ) {
				if ( 'unavailable_after' === $match[1] ) { $rules[$scope]['expiry'] = true; }
				if ( $meta || in_array( $match[1], $parameters, true ) ) { continue; }
				$scope = '*' === $match[1] ? 'robots' : $match[1];
				$token = $match[2];
			}
			if ( in_array( $token, array( 'all', 'none' ), true ) ) {
				$prefix = 'none' === $token ? 'no' : '';
				$rules[$scope][$prefix . 'index'] = true;
				$rules[$scope][$prefix . 'follow'] = true;
			} elseif ( in_array( $token, array( 'index', 'noindex', 'follow', 'nofollow' ), true ) ) {
				$rules[$scope][$token] = true;
			}
		}
	}
	return $rules;
}

function inspection_robot_limits( array $rows ): array {
	$rules = inspection_robot_rules( $rows );
	$general = isset( $rules['robots']['noindex'] );
	unset( $rules['robots'] );
	return array( $general, (bool) array_column( $rules, 'noindex' ) );
}

/** A scoped restriction is not evidence of a site-wide noindex. */
function inspection_scoped_note( array $fields ): string {
	$rules = inspection_robot_rules( array_merge( $fields['robots'] ?? array(), $fields['X-Robots-Tag'] ?? array() ) );
	$labels = array();
	foreach ( $rules as $name => $rule ) {
		if ( 'robots' !== $name && ! empty( $rule['noindex'] ) && empty( $rules['robots']['noindex'] ) ) {
			$labels[] = substr( $name, 0, 64 );
		}
	}
	if ( $labels ) { return '特定爬虫收到不索引指令（' . implode( '、', array_slice( $labels, 0, 8 ) ) . '），请核对适用范围。'; }
	return array_column( $rules, 'expiry' ) ? '发现 unavailable_after 截止时间，请核对适用爬虫、日期与时区。' : '';
}

function inspection_conclusion( string $state, string $note = '' ): array {
	return compact( 'state', 'note' );
}

function inspection_normalize_text( string $value ): string {
	return trim( (string) preg_replace( '/[\s\p{Z}]+/u', ' ', $value ) );
}

/** Compare the resolved addresses without altering the observed URL, its path case or trailing slash. */
function inspection_canonical_key( string $url, string $base ): string {
	$url = request_target_key( trim( $url ) );
	if ( '' === $url || preg_match( '/[\x00-\x20\x7f\\\\]/', $url ) ) { return ''; }
	$parts = wp_parse_url( $url );
	if ( ! is_array( $parts ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) { return ''; }
	if ( ! isset( $parts['scheme'] ) ) {
		$parent = wp_parse_url( request_target_key( $base ) );
		if ( empty( $parent['host'] ) || empty( $parent['scheme'] ) ) { return ''; }
		$parts['scheme'] = $parent['scheme'];
		if ( ! isset( $parts['host'] ) ) {
			$parts['host'] = $parent['host'];
			if ( isset( $parent['port'] ) ) { $parts['port'] = $parent['port']; }
			$path = $parent['path'] ?? '/';
			if ( ! isset( $parts['path'] ) || '' === $parts['path'] ) {
				$parts['path'] = $path;
				if ( ! isset( $parts['query'] ) && isset( $parent['query'] ) ) { $parts['query'] = $parent['query']; }
			} elseif ( '/' !== $parts['path'][0] ) {
				$parts['path'] = substr( $path, 0, strrpos( $path, '/' ) + 1 ) . $parts['path'];
			}
		}
	}
	list( $scheme, $host, $port ) = url_origin( $parts );
	if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || '' === $host ) { return ''; }
	$path = $parts['path'] ?? '/';
	$segments = array();
	foreach ( explode( '/', substr( $path, 1 ) ) as $segment ) {
		if ( '..' === $segment ) { array_pop( $segments ); }
		elseif ( '.' !== $segment ) { $segments[] = $segment; }
	}
	if ( preg_match( '~/(?:\.|\.\.)$~D', $path ) ) { $segments[] = ''; }
	return $scheme . '://' . $host . ':' . $port . '/' . implode( '/', $segments )
		. ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' )
		. ( isset( $parts['fragment'] ) ? '#' . $parts['fragment'] : '' );
}

/** strtotime alone silently rolls invalid dates into the following month. */
function inspection_valid_date( string $value ): bool {
	$pattern = '/^(\d{4})-(\d{2})-(\d{2})(?:[T ](?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d(?:Z|[+-](?:(?:0\d|1[0-3]):?[0-5]\d|14:?00)))?$/D';
	return preg_match( $pattern, $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
}

/** Routing is a preference. It cannot identify the author of an observed tag. */
function inspection_delegated( $owner ): bool {
	return 'external' === $owner || in_array( $owner, seo_suite_names(), true );
}

function inspection_field_conclusion( string $field, string $expected, array $observed, array $item, array $issues ): array {
	if ( '已验证' !== $item['status'] ) {
		$note = $issues ? '本次观测：' . $issues[0] . '。页面时效未验证。' : '公开响应未确认，暂不作一致性判断。';
		return inspection_conclusion( '未验证', $note );
	}
	if ( $issues ) { return inspection_conclusion( '待处理', $issues[0] ); }
	if ( in_array( $field, array( 'schema', 'BreadcrumbList' ), true ) && is_string( $item['fields']['schema'][0]['partial'] ?? null ) ) {
		return inspection_conclusion( '未验证', $item['fields']['schema'][0]['partial'] );
	}
	$optional = in_array( $field, array( 'Open Graph', 'X Card', 'X-Robots-Tag' ), true );
	if ( $optional ) {
		return $observed ? inspection_conclusion( '已观测', '按公开响应记录此项。' )
			: inspection_conclusion( '未发现', '此项可选。' );
	}
	if ( ! inspection_report_has_content( $item ) && ( empty( $item['context']['taxonomy'] ) || '' === $expected )
		&& ! ( 'canonical' === $field && ! empty( $item['context']['archive_listing']['url'] ) )
		&& ! ( 'description' === $field && ! empty( $item['context']['archive_listing']['url'] ) && ! empty( $item['context']['archive_listing']['description'] ) ) ) {
		return inspection_conclusion( $observed ? '已观测' : '未发现', '文章级设置不适用。' );
	}
	$owners = (array) ( $item['owners'] ?? array() );
	$owner = $owners['BreadcrumbList' === $field ? 'schema' : $field] ?? '';
	if ( in_array( $field, array( 'title', 'description' ), true ) && ! array_filter( $observed, static function ( $row ) {
		return '' !== inspection_normalize_text( $row['value'] );
	} ) ) {
		return inspection_conclusion( '待处理', 'title' === $field ? '公开页面缺少标题。' : '公开页面缺少描述。' );
	}
	$delegated = inspection_delegated( $owner );
	if ( 'local' !== $owner && ! $delegated ) {
		return inspection_conclusion( '待核对', '输出分工未确认，请核对实际标签来源。' );
	}
	if ( $delegated ) {
		if ( ! in_array( $field, array( 'title', 'description', 'canonical', 'robots' ), true ) || '' === trim( $expected ) ) {
			return inspection_conclusion( '待核对', '请核对负责组件的设置和公开输出。' );
		}
		if ( ! empty( $item['needs_recheck'] ) ) { return inspection_conclusion( '待复检', '原样本已过期。' ); }
		foreach ( $observed as $entry ) {
			$source = $entry['owner'] ?? '';
			$marked = preg_match( '/^(Yoast SEO|Rank Math)（公开区块标记）$/u', $source, $provider );
			if ( PLUGIN_NAME === $source || ( $marked && 'external' !== $owner && $owner !== $provider[1] ) ) {
				return inspection_conclusion( '待核对', '公开标签的来源标记与采样时分工不符。' );
			}
		}
	}

	if ( 'robots' === $field ) {
		$fields = is_array( $item['fields'] ?? null ) ? $item['fields'] : array();
		$headers = inspection_field_rows( $fields['X-Robots-Tag'] ?? null );
		if ( $delegated ) {
			if ( ! is_array( $fields['X-Robots-Tag'] ?? null ) || count( $headers ) !== count( $fields['X-Robots-Tag'] ) ) {
				return inspection_conclusion( '未验证', 'HTTP 索引指令记录不完整。' );
			}
			if ( ! in_array( $expected, array( 'noindex', '未设置 noindex' ), true ) ) {
				return inspection_conclusion( '待核对', '没有可对照的索引意图。' );
			}
			foreach ( $observed as $entry ) {
				if ( empty( $entry['scope'] ) || ! is_string( $entry['scope'] ) || '' === trim( explode( ':', $entry['value'], 2 )[1] ?? '' ) ) {
					return inspection_conclusion( '待核对', '公开索引指令为空或作用范围不明。' );
				}
			}
			if ( count( array_unique( array_column( $observed, 'scope' ) ) ) !== count( $observed ) ) {
				return inspection_conclusion( '待核对', '同一爬虫范围内存在多个 Robots 标签。' );
			}
		}
		list( $restricted, $scoped ) = inspection_robot_limits( array_merge( $observed, $headers ) );
		$wanted = 'noindex' === $expected;
		if ( $wanted && ! $restricted && $scoped ) {
			return inspection_conclusion( '待核对', '仅观测到针对特定爬虫的限制，需核对适用范围。' );
		}
		if ( $wanted !== $restricted ) {
			if ( $delegated ) {
				return inspection_conclusion( '待核对', $restricted ? '公开响应含通用 noindex，请核对负责组件的意图。' : '未见本站预览中的通用 noindex，请核对负责组件。' );
			}
			return inspection_conclusion( '待处理', $restricted ? '公开响应限制索引，与后台意图不同。' : '公开响应未发现预期的通用 noindex。' );
		}
		$note = inspection_scoped_note( array( 'robots' => $observed, 'X-Robots-Tag' => $headers ) );
		if ( $note ) { return inspection_conclusion( '待核对', $note ); }
		if ( $delegated ) {
			if ( ! $observed && ! $headers ) { return inspection_conclusion( '已观测', '未见索引指令，不能据此确认负责组件。' ); }
			return inspection_conclusion( '索引意图相同', $restricted ? '均为通用 noindex。' : '仅对照是否存在 noindex。' );
		}
		return inspection_conclusion( '一致', '已对照 noindex 索引意图。' );
	}

	if ( '' === trim( $expected ) ) {
		return $observed ? inspection_conclusion( '已观测', '此字段没有可对照的本站预览。' ) : inspection_conclusion( '无需输出' );
	}
	$json = in_array( $field, array( 'schema', 'BreadcrumbList' ), true );
	if ( $json && ! $observed && 'local' !== ( $owners['canonical'] ?? '' ) ) {
		return inspection_conclusion( '待核对', '结构化输出取决于公开规范网址，请先核对 Canonical。' );
	}
	if ( $json && ! $observed ) {
		$chain = inspection_report_strings( $item['chain'] ?? null );
		$canonical = ( (array) ( $item['preview'] ?? array() ) )['canonical'] ?? '';
		if ( $chain && is_string( $canonical ) && $canonical && ! same_url( $canonical, end( $chain ) ) ) {
			return inspection_conclusion( '无需输出', '本站只在自指规范网址上输出图谱。' );
		}
	}
	if ( ! $observed ) {
		return $delegated ? inspection_conclusion( '待核对', '未见规范网址，请核对负责组件。' )
			: inspection_conclusion( '待处理', '公开响应缺少预期字段。' );
	}
	if ( $json ) {
		$local = array_values( array_filter( $observed, static function ( $row ) { return PLUGIN_NAME === $row['owner']; } ) );
		if ( 1 !== count( $local ) ) {
			return inspection_conclusion( '待核对', '无法从公开脚本确认唯一的本站图谱。' );
		}
		$equal = inspection_json_equal( $expected, $local[0]['value'] );
		return true === $equal ? inspection_conclusion( '一致' )
			: inspection_conclusion( '待核对', null === $equal ? '记录可能已截断，无法完整比较图谱。' : '公开图谱与本站预览有差异。' );
	}
	if ( 'canonical' === $field && canonical_agreement( $observed ) ) { $observed = array( $observed[0] ); }
	if ( count( $observed ) > 1 ) { return inspection_conclusion( '待核对', '公开响应有多个可对照值。' ); }
	$value = $observed[0]['value'];
	if ( 'canonical' === $field ) {
		$chain = inspection_report_strings( $item['chain'] ?? null );
		$base = $chain ? end( $chain ) : '';
		$actual = inspection_canonical_key( $value, $base );
		$equal = '' !== $actual && $actual === inspection_canonical_key( $expected, $base );
		if ( $equal && trim( $expected ) !== trim( $value ) ) {
			return inspection_conclusion( $delegated ? '与预览相同' : '一致', '原文写法不同，解析后的规范网址相同。' );
		}
	} elseif ( 'dateUpdate' === $field ) {
		$actual = trim( $value );
		$expected = trim( $expected );
		if ( ! inspection_valid_date( $actual ) || ! inspection_valid_date( $expected ) ) {
			return inspection_conclusion( '待核对', '日期或时区无效，请核对原始时间。' );
		}
		$precise = strlen( $expected ) > 10 && strlen( $actual ) > 10;
		$timestamp = $precise ? strtotime( $actual ) : false;
		$equal = $expected === $actual || ( false !== $timestamp && strtotime( $expected ) === $timestamp );
	} else {
		$equal = inspection_normalize_text( $expected ) === inspection_normalize_text( $value );
	}
	if ( $delegated ) {
		return $equal ? inspection_conclusion( '与预览相同' ) : inspection_conclusion( '待核对', '与本站预览不同，请核对负责组件中的设置。' );
	}
	return $equal ? inspection_conclusion( '一致' ) : inspection_conclusion( '待核对', '公开值与本站预览有差异。' );
}

function inspection_comparison( array $item ): array {
	$fields = array();
	$sample = is_array( $item['fields'] ?? null ) ? $item['fields'] : array();
	$preview = (array) ( $item['preview'] ?? array() );
	$errors = inspection_report_strings( $item['errors'] ?? null );
	foreach ( inspection_entities( is_string( $preview['schema'] ?? null ) ? $preview['schema'] : '' ) as $entity ) {
		if ( in_array( 'BreadcrumbList', inspection_schema_types( $entity ), true ) ) {
			$preview['BreadcrumbList'] = wp_json_encode( $entity, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE );
			break;
		}
	}
	foreach ( inspection_field_labels() as $key => $label ) {
		$raw = $sample[$key] ?? null;
		$observed = inspection_field_rows( $raw );
		$expected = is_string( $preview[$key] ?? null ) ? $preview[$key] : '';
		$issues = 'X-Robots-Tag' === $key && ! $observed ? array() : inspection_rule_notes( $key, $errors );
		$fields[$key] = array( 'label' => $label, 'expected' => $expected, 'observed' => $observed ) + (
			! is_array( $raw ) || count( $raw ) !== count( $observed ) ?
			inspection_conclusion( '未验证', '实测字段记录不完整。' ) :
			inspection_field_conclusion( $key, $expected, $observed, $item, $issues )
		);
	}
	return $fields;
}
