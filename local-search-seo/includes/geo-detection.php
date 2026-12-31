<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/geo-evidence.php';
require_once __DIR__ . '/geo-reader.php';

/** Only fall back to a uniquely identifiable content area, never the entire public body. */
function geo_public_body( \DOMXPath $xpath ): ?\DOMNode {
	foreach ( array(
		'//main | //*[@role="main"]',
		'//article',
		'//*[starts-with(@id,"product-") and contains(concat(" ",normalize-space(@class)," "), " product ")]',
		'//*[@data-elementor-type="wp-page" or @data-elementor-type="wp-post" or @data-elementor-type="single-post"]',
		'//*[contains(concat(" ",normalize-space(@class)," "), " entry-content ")]',
	) as $selector ) {
		$nodes = $xpath->query( $selector );
		if ( 1 === $nodes->length ) { return $nodes->item( 0 ); }
	}
	return null;
}

function geo_page_report( string $html, array $settings, array $context, bool $public, ?array &$parameters = null ): array {
	if ( ! class_exists( '\DOMDocument' ) || '' === trim( $html ) || strlen( $html ) >= 1048576 ) {
		return array( 'observations' => array( 'UNKNOWN · 正文无法提取，或超出检测大小限制。' ), 'findings' => array() );
	}
	$dom = new \DOMDocument();
	if ( ! @$dom->loadHTML( '<?xml encoding="UTF-8"?>' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ) ) {
		return array( 'observations' => array( 'UNKNOWN · HTML 无法解析。' ), 'findings' => array() );
	}
	$xpath = new \DOMXPath( $dom );
	$main = $public ? geo_public_body( $xpath ) : $xpath->query( '//body' )->item( 0 );
	if ( ! $main || $xpath->query( 'ancestor-or-self::*[@hidden or @aria-hidden="true"]', $main )->length ) {
		return array( 'observations' => array( 'UNKNOWN · 无法确定公开正文区域，请打开页面核对。' ), 'findings' => array() );
	}
	// Keep a snapshot before removing scripts from the visible body, including graphs inside main.
	$scripts = $public ? $xpath->query( jsonld_xpath() ) : null;
	remove_noncontent_nodes( $xpath, $main );
	geo_prune_navigation( $xpath, $main );
	// DOM textContent joins adjacent cells, turning a model and its parameter into one word.
	foreach ( $xpath->query( './/td | .//th | .//p | .//h1 | .//h2 | .//h3 | .//dt | .//dd | .//li', $main ) as $node ) {
		$node->parentNode->insertBefore( $dom->createTextNode( ' ' ), $node );
		$node->parentNode->insertBefore( $dom->createTextNode( ' ' ), $node->nextSibling );
	}
	$body = geo_text( $main->textContent );
	if ( '' === $body ) { return array( 'observations' => array( 'WARNING · 已定位正文容器，其中没有可提取文字。' ), 'findings' => array() ); }
	$headings = $xpath->query( './/h1 | .//h2 | .//h3', $main );
	$first = trim( (string) ( $headings->item( 0 )->textContent ?? '' ) );
	$result = array( 'PASS · 已提取正文文字。' );
	$result[] = '' === $first ? 'INFO · 正文没有单独的小标题，页面主标题可能由主题提供。'
		: 'PASS · 正文首个主题标题：' . wp_html_excerpt( $first, 100, '…' );
	$citations = $xpath->query( './/a[normalize-space(@href) and normalize-space(.) and contains(concat(" ",normalize-space(@rel)," "), " cite ")] | .//cite[normalize-space(.) and not(.//a[@href])]', $main )->length;
	if ( $citations ) { $result[] = 'INFO · 已找到 ' . $citations . ' 处引用标记，请核对原始资料。'; }

	$values = ( 'product' === $context['kind'] || ! empty( $context['facts'] ) ) ? visible_pairs( $xpath, $main ) : array();
	$base = $context['url'] ?? home_url( '/' );
	$references = geo_reference_candidates( $xpath, $main, $base );
	if ( $references ) {
		$result[] = 'INFO · 正文链接候选，未验证来源的真实性或与结论的关系。请对照附近的陈述核实。';
		foreach ( $references as $url => $label ) { $result[] = 'INFO · ' . $label . ' · ' . wp_html_excerpt( $url, 240, '…' ); }
	}
	$model = $context['model'];
	$models = pair_models( $values );
	$model_conflict = count( $models ) > 1 || ( $models && '' !== $model && $models[0] !== $model );
	if ( 'product' === $context['kind'] && '' === $model && 1 === count( $models ) ) {
		$model = $models[0];
		$result[] = 'INFO · 此型号来自表格，请核对是否对应当前商品。';
	}
	$record = $context['record'] ?? array();
	$dynamic = ! $public && $record && '本页资料' !== $record['source'];
	$model_visible = '' !== $model && geo_body_has( $body, $model );
	if ( '' !== $context['model'] && ! $model_conflict && ! $dynamic ) {
		$result[] = $model_visible
			? 'PASS · 已配置的产品型号可在正文中定位。'
			: 'WARNING · 已配置的产品型号未在提取的正文中定位，请核对展示参数。';
	}
	$findings = array();
	if ( 'product' === $context['kind'] ) {
		if ( ! $model_conflict ) { $findings = geo_product_findings( $xpath, $main, $model, $model_visible || $dynamic, $parameters ); }
		foreach ( $record['conflicts'] ?? array() as $conflict ) {
			$findings[] = geo_finding( '待核对', '商品数据冲突', $conflict );
		}
		if ( $public && $record ) {
			foreach ( $record['properties'] as $property ) {
				$observed = distinct_measurements( $values[$property['name']] ?? array(), $property['name'] );
				$match = $observed ? 1 === count( $observed ) && contains_measurement( $observed, $property['value'], $property['name'] ) : entity_contains( $body, $property['value'] );
				$evidence = $record['source'] . ' · ' . $property['value'] . ( $observed ? '，公开表格：' . implode( '、', array_slice( $observed, 0, 3 ) ) : ( $match ? '，正文可定位。' : '，正文未定位。' ) );
				$findings[] = geo_finding( $match ? '通过' : '待核对', $property['name'], $evidence ) + array( 'rule' => 'native:' . hash( 'sha256', $property['name'] ) );
			}
		}
		if ( $model_conflict ) {
			$findings[] = geo_finding( '待核对', '商品型号有分歧', '表格型号：' . implode( '、', array_slice( $models, 0, 5 ) ) . '。当前登记：' . $model . '。请核对是否混入其他型号。' );
		} elseif ( '' === $model && empty( $record['store'] ) ) {
			$result[] = 'INFO · 未找到唯一型号，跳过按型号比对。';
		} elseif ( $models ) {
			$result[] = 'INFO · 规格表型号：' . $model . '。';
		}
		foreach ( $values as $label => $entries ) {
			$entries = distinct_measurements( $entries, (string) $label );
			if ( count( $entries ) > 1 && ! $model_conflict && $model_visible && ! preg_match( '/^(参数名?|单位|适用条件|数值|值|value|unit|condition|parameter)$/iu', (string) $label ) ) {
				$findings[] = geo_finding( '待核对', '同名属性有不同表述', $label . '：' . implode( '、', array_slice( $entries, 0, 4 ) ) . '。请核对所属型号和适用条件。' );
			}
			if ( count( $result ) < 18 ) {
				$result[] = 'INFO · 规格表 · ' . $label . '：' . wp_html_excerpt( implode( '、', $entries ), 160, '…' );
			}
			if ( count( $result ) >= 18 && count( $findings ) >= 12 ) { break; }
		}
	} elseif ( in_array( $context['kind'], array( 'service', 'organization', 'brand' ), true ) ) {
		$findings = geo_brand_findings( $context['profile'], $body );
	}
	if ( ! empty( $context['facts'] ) ) {
		$links = array_filter( array_column( $context['facts'], 'source' ) ) ? geo_visible_links( $xpath, $main, $base ) : array();
		foreach ( $context['facts'] as $fact ) {
			$expected = geo_text( $fact['value'] );
			$observed = distinct_measurements( $values[$fact['name']] ?? array(), $fact['name'] );
			$found = $observed ? 1 === count( $observed ) && contains_measurement( $observed, $expected, $fact['name'] ) : geo_fact_in_prose( $body, $fact['name'], $expected );
			if ( $public && null !== $parameters && ! empty( $context['identity'] ) && 1 === count( $observed ) && count( $parameters ) < 100 ) {
				$key = serialize( array( 'entity', $context['identity'], $fact['name'] ) );
				$parameters[$key] = array(
					'identity' => $context['identity'], 'name' => $fact['name'], 'value' => wp_html_excerpt( reset( $observed ), 500, '…' ),
				);
			}
			$detail = '登记值「' . $expected . '」';
			if ( $observed ) { $detail .= '，同名字段「' . wp_html_excerpt( implode( '、', $observed ), 400, '…' ) . '」'; }
			elseif ( $found ) { $detail .= '可在正文找到，请核对上下文。'; }
			elseif ( entity_contains( $body, $expected ) ) { $detail .= '虽有相同文字，但没有明确的对应关系或存在否定表述，请核对主体与数值。'; }
			else { $detail .= '未在正文中找到。'; }
			$source = $fact['source'] ?? '';
			if ( $source ) {
				$linked = isset( $links[geo_source_key( $source )] );
				$available = $linked && geo_source_available( $source );
				$detail .= $linked ? ' 已定位登记的出处链接。' : ' 正文未找到相同的可见出处链接，请核对。';
				if ( $linked && ! $available ) { $detail .= ' 无法确认本站原始资料仍公开，请核对目标。'; }
				if ( $linked && ! geo_local_reference( $source ) ) { $detail .= ' 未访问外站，需人工核对资料。'; }
				$found = $found && $available;
			}
			$findings[] = geo_finding( $found ? '通过' : '待核对', $fact['name'], $detail, 'edit', $source ) + array( 'rule' => 'fact:' . hash( 'sha256', $fact['name'] ) );
		}
	}
	if ( $public ) { $result = array_merge( $result, geo_declared_entities( $xpath, $settings, $body, array( 'model' => $model ) + $context, $scripts ) ); }
	foreach ( array_slice( $context['questions'] ?? array(), 0, 3, true ) as $index => $part ) {
		if ( ! is_array( $part ) || ! is_string( $part['prompt'] ?? null ) || ! is_string( $part['answer'] ?? null ) || '' === trim( $part['answer'] ) ) { continue; }
		$anchor = 'llq-reader-answer-' . ( (int) $index + 1 );
		$regions = $xpath->query( './/*[@id="' . $anchor . '"]', $main );
		$node = 1 === $regions->length ? $regions->item( 0 ) : null;
		$source = schema_public_url( $part['source'] ?? '' );
		$answer = $node && geo_answer_matches( $part['answer'], geo_answer_text( $node, '' !== $source ), $public );
		$linked = $node && $source && isset( geo_visible_links( $xpath, $node, $base )[geo_source_key( $source )] );
		$available = $linked && geo_source_available( $source, (int) ( $part['source_id'] ?? 0 ) );
		$changes = $node ? geo_answer_changes( $part, $xpath, $node, $public ) : array();
		$questions = $node ? $xpath->query( './h3', $node ) : null;
		$matched = $questions && 1 === $questions->length && geo_answer_matches( $part['prompt'], $questions->item( 0 )->textContent, $public );
		$label = $answer ? '已定位答案' : '未定位答案';
		if ( ! $matched ) { $label = '问题已变更或缺失 · ' . $label; }
		if ( $source ) { $label .= $linked ? ' · 已定位出处链接' : ' · 未定位出处链接'; }
		if ( $linked && ! $available ) { $label .= ' · 本站原始资料未确认公开'; }
		if ( $changes ) { $label .= ' · 附加事实已变化'; }
		if ( $regions->length > 1 ) { $label .= ' · 问答锚点重复'; }
		$detail = wp_html_excerpt( $part['prompt'], 120, '…' ) . ' · 正文区域 #' . $anchor;
		if ( $changes ) { $detail .= ' · ' . implode( '；', $changes ); }
		if ( $linked && ! geo_local_reference( $source ) ) { $detail .= ' · 未访问外站，需人工核对资料。'; }
		$ok = $matched && $answer && ! $changes && ( ! $source || $available );
		$findings[] = geo_finding( $ok ? '通过' : '待处理', $label, $detail, 'questions', $source ) + array( 'rule' => 'question:' . $index . ':' . hash( 'sha256', $part['prompt'] ) );
		$result[] = wp_html_excerpt( $part['prompt'], 120, '…' ) . ' · ' . ( $public && $ok ? '已定位公开答案' : $label );
	}
	$labels = 'article' === $context['kind'] ? array( '适用日期' => array( '日期', '适用日期' ), '例外条件' => array( '例外', '例外条件' ) )
		: ( 'service' === $context['kind'] ? array( '服务地区' => array( '地区', '服务地区', '服务范围' ), '适用对象' => array( '适用对象', '服务对象' ) ) : array() );
	if ( $labels ) {
		$findings = array_merge( $findings, geo_labeled_facts( $xpath, $main, $labels, ! empty( $context['questions'] ) ) );
	}
	if ( 'service' === $context['kind'] ) {
		foreach ( array( 'alias', 'website' ) as $key ) {
			$row = $context['profile'][$key] ?? array();
			$value = $row['value'] ?? '';
			if ( ! $value || ( 'website' === $key && 'WordPress 站点地址' === ( $row['origin'] ?? '' ) ) ) { continue; }
			$found = geo_body_has( $body, $value );
			if ( 'website' === $key && ! $found ) {
				foreach ( $xpath->query( './/a[@href]', $main ) as $anchor ) {
					if ( same_url( $value, $anchor->getAttribute( 'href' ) ) ) { $found = true; break; }
				}
			}
			$findings[] = geo_finding( $found ? '通过' : '待核对', geo_brand_fields()[$key], ( $found ? '正文可定位档案值：' : '正文未定位档案值：' ) . $value, 'edit', $row['source'] ?? '' ) + array( 'rule' => 'brand:' . $key );
		}
	}
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- 已发布的 LLQ 内容检测扩展接口。
	$additional = apply_filters( 'llq_seo_geo_findings', array(), $context, $body, $public );
	foreach ( (array) $additional as $row ) {
		if ( ! is_string( $row['label'] ?? null ) || ! is_string( $row['evidence'] ?? null ) ) { continue; }
		$state = $row['status'] ?? '待核对';
		if ( in_array( $state, array( '通过', '待处理', '待核对', '未验证' ), true ) ) {
			$findings[] = geo_finding( $state, $row['label'], $row['evidence'] );
		}
	}
	if ( $public && null !== $parameters && empty( $context['identity'] ) && ! $model_conflict && empty( $context['home'] ) ) {
		geo_table_comparison( $xpath, $main, $parameters );
	}
	$reader = geo_read_page( $xpath, $main, $context, $public );
	if ( $reader['directory'] ) {
		$result[] = 'INFO · 以导航链接为主，跳过问答和段落检查。';
	}
	if ( $public && ! empty( $context['saved_lead'] ) ) {
		$missing = geo_missing_passage( $context['saved_lead'], $body );
		if ( $missing ) { $reader['issues'][] = $missing; }
	}
	return array( 'observations' => array_values( array_unique( $result ) ), 'findings' => $findings, 'reader' => $reader,
		'product_fields' => 'product' === $context['kind'] ? array_slice( array_keys( $values ), 0, 4 ) : array(),
		'model_check' => '' !== $model ? array( 'model:' . hash( 'sha256', $model ) => array( $model_visible && ! $model_conflict ? '通过' : '待核对', 'GEO · 产品型号' ) ) : array(),
	);
}

function geo_labeled_facts( \DOMXPath $xpath, \DOMNode $main, array $labels, bool $skip_answers = false ): array {
	$values = array();
	foreach ( $xpath->query( './/dt[following-sibling::*[1][self::dd]] | .//th[following-sibling::*[1][self::td]]', $main ) as $term ) {
		// Published answer rows have already been compared with their own confirmation record.
		if ( $skip_answers && $xpath->query( 'ancestor::*[starts-with(@id,"llq-reader-answer-")]', $term )->length ) { continue; }
		$key = preg_replace( '/[:：]\s*$/u', '', geo_text( $term->textContent ) );
		$value = geo_text( $xpath->query( 'following-sibling::*[1]', $term )->item( 0 )->textContent );
		if ( '' !== $value && ! isset( $values[$key] ) ) { $values[$key] = $value; }
	}
	$findings = array();
	foreach ( $labels as $label => $names ) {
		$matching = array_intersect_key( $values, array_flip( $names ) );
		if ( $matching ) { $findings[] = geo_finding( '通过', $label . '可定位', wp_html_excerpt( reset( $matching ), 1000, '…' ), '' ); }
	}
	return $findings;
}

/** Prefer references in context. A link is evidence of a URL, never proof of the claim. */
function geo_reference_candidates( \DOMXPath $xpath, \DOMNode $main, string $base = '' ): array {
	$explicit = $links = array();
	$count = 0;
	foreach ( $xpath->query( './/a[@href and normalize-space(.)]', $main ) as $link ) {
		if ( ++$count > 200 ) { break; }
		$href = trim( $link->getAttribute( 'href' ) );
		$text = geo_text( $link->textContent );
		if ( '' === $href || '#' === $href[0] || '' === $text
			|| preg_match( '/^(?:首页|主页|返回首页|联系|咨询|立即购买|加入购物车|home$|contact\b|buy now|add to cart)/iu', $text ) ) { continue; }
		$target = geo_resolve_href( $href, $base ?: home_url( '/' ) );
		if ( ! $target || isset( $explicit[$target] ) || preg_match( '/(?:nonce|token|password|signature|api_key)=/i', $target ) ) { continue; }
		$cue = $link->getAttribute( 'rel' );
		for ( $node = $link, $i = 0; $node instanceof \DOMElement && $node !== $main && $i < 4; $node = $node->parentNode, ++$i ) {
			$cue .= ' ' . $node->nodeName . ' ' . $node->getAttribute( 'class' ) . ' ' . $node->getAttribute( 'role' );
		}
		if ( preg_match( '/crumb|navigation|(?:^|[\s_-])(?:menu|toc|button|header|footer|pagination|cta)(?:$|[\s_-])/i', $cue ) ) { continue; }
		$label = wp_html_excerpt( $text, 64, '…' );
		if ( preg_match( '/cite|source|reference|footnote|出处|来源|依据|报告|公报|标准|原文|资料|文献/iu', $cue . ' ' . $label ) ) {
			$explicit[$target] = $label;
			if ( count( $explicit ) === 5 ) { break; }
		} elseif ( count( $links ) < 5 ) { $links[$target] = $label; }
	}
	return array_slice( $explicit + $links, 0, 5, true );
}

function geo_text( string $text ): string {
	return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
}

function geo_declared_entities( \DOMXPath $xpath, array $settings, string $body, array $context = array(), ?\DOMNodeList $scripts = null ): array {
	$result = array();
	$organization = trim( (string) ( $settings['organization'] ?? '' ) );
	foreach ( $scripts ?? $xpath->query( jsonld_xpath() ) as $script ) {
		$data = json_decode( $script->textContent, true, 32 );
		if ( ! is_array( $data ) ) { continue; }
		$graph = $data['@graph'] ?? ( isset( $data['@type'] ) ? array( $data ) : $data );
		if ( ! is_array( $graph ) ) { continue; }
		foreach ( $graph as $entity ) {
			if ( ! is_array( $entity ) || ! is_string( $entity['name'] ?? null ) || '' === trim( $entity['name'] ) ) { continue; }
			$type = array_intersect( array( 'Organization', 'Person', 'LocalBusiness', 'Brand', 'Product', 'Service', 'Place', 'Course', 'Event', 'SoftwareApplication' ), inspection_schema_types( $entity ) );
			if ( ! $type ) { continue; }
			$name = trim( $entity['name'] );
			$in_body = preg_match( '/' . preg_quote( $name, '/' ) . '/iu', $body );
			$result[] = ( $in_body ? 'PASS' : 'UNKNOWN' ) . ' · ' . implode( '/', $type ) . ' 声明名称「' . wp_html_excerpt( $name, 100, '…' ) . '」，' . ( $in_body ? '正文可定位。' : '提取的正文中未找到同名文字。' );
			if ( in_array( 'Organization', $type, true ) && '' !== $organization && 0 === strcasecmp( $name, $organization ) ) {
				$result[] = 'PASS · 机构声明名称与站点填写的名称一致。';
			}
			if ( $in_body && in_array( 'Product', $type, true ) && ! empty( $context['model'] ) && is_string( $entity['model'] ?? null )
				&& $context['model'] !== $entity['model'] && entity_contains( $body, $context['model'] ) ) {
				$result[] = 'WARNING · 正文型号 ' . $context['model'] . ' 与商品声明 ' . $entity['model'] . ' 不同，请核对是否为不同规格。';
			}
			if ( in_array( 'Product', $type, true ) && empty( $entity['model'] ) && empty( $entity['sku'] ) && empty( $entity['mpn'] ) ) {
				$result[] = 'WARNING · 产品实体缺少型号、SKU 或制造商零件编号，请核对正文及已知参数。';
			}
			if ( array_intersect( $type, array( 'LocalBusiness', 'Service' ) ) && empty( $entity['areaServed'] ) && empty( $entity['address'] ) ) {
				$result[] = 'UNKNOWN · 服务实体未声明地区，请核对正文是否需要说明服务范围。';
			}
			if ( count( $result ) >= 16 ) { return array_values( array_unique( $result ) ); }
		}
	}
	return array_values( array_unique( $result ) );
}

function geo_body_has( string $body, string $value ): bool {
	return entity_contains( $body, $value );
}

function geo_context( int $id, array $profile, bool $home = false, string $chosen_kind = '' ): array {
	$publication = $id ? (array) get_post_meta( $id, '_llq_geo_publication', true ) : array();
	$site = site_profile();
	$kind = $chosen_kind ?: meta_value( $id, 'schema_kind' );
	if ( '' === $kind ) { $kind = $publication['kind'] ?? ''; }
	if ( ! isset( entity_types()[$kind] ) ) { $kind = $id ? entity_kind( $id ) : 'general'; }
	if ( $home && 'general' === $kind && ! $chosen_kind && 'organization' === $site['type'] ) { $kind = 'organization'; }
	if ( $home && 'general' === $kind && ! $chosen_kind && 'auto' === $site['type'] && ( ! empty( $profile['brand']['value'] ) || ! empty( $profile['company']['value'] ) ) ) { $kind = 'brand'; }
	$product = 'product' === $kind && optional_module( 'product', $id );
	$record = $product && $id ? product_record( get_post( $id ) ) : array();
	$facts = entity_facts( $id );
	if ( $home ) {
		$facts = array_merge( $facts, $site['facts'] );
		if ( 'person' === $site['type'] ) { $facts[] = array( 'name' => '网站署名', 'value' => $site['name'], 'source' => '' ); }
	}
	return array(
		'kind' => 'product' === $kind && ! $product ? 'general' : $kind,
		'page_title' => $id ? (string) get_post_field( 'post_title', $id, 'raw' ) : '', 'home' => $home,
		'url' => $id ? (string) get_permalink( $id ) : home_url( '/' ),
		'identity' => $id ? meta_value( $id, 'entity_key' ) : '',
		'model' => $record['model'] ?? '', 'record' => $record,
		'profile' => $profile, 'questions' => (array) ( $publication['parts'] ?? array() ), 'facts' => $facts,
	);
}

function geo_finding( string $status, string $label, string $evidence, string $action = 'edit', string $source = '' ): array {
	return compact( 'status', 'label', 'evidence', 'action', 'source' );
}

function geo_brand_findings( array $profile, string $body ): array {
	$findings = array();
	foreach ( array( 'brand', 'company', 'scope' ) as $key ) {
		$row = $profile[$key];
		$label = geo_brand_fields()[$key];
		if ( '' === $row['value'] ) {
			$findings[] = geo_finding( '选填', $label . '待登记', 'GEO 品牌档案尚无该项资料。', 'brand' );
			continue;
		}
		$evidence = $row['origin'] . '「' . wp_html_excerpt( $row['value'], 120, '…' ) . '」';
		if ( geo_body_has( $body, $row['value'] ) ) {
			$findings[] = geo_finding( '通过', $label . '可在正文定位', $evidence, '', $row['source'] ) + array( 'rule' => 'brand:' . $key );
		} else {
			$findings[] = geo_finding( '待核对', $label . '未找到同名表述', $evidence . '。请核对简称、措辞和页面用途。', 'edit', $row['source'] ) + array( 'rule' => 'brand:' . $key );
		}
		if ( '' === $row['source'] ) {
			$findings[] = geo_finding( '选填', $label . '可补充出处', '品牌档案尚未登记该项的公开出处。', 'brand' );
		}
	}
	return $findings;
}

/** Only compare confirmed facts from distinct pages in this administrator's current batch. */
function geo_compare_pages( array &$report, array $pages ): void {
	$seen = array();
	foreach ( $pages as $index => $facts ) {
		$id = $report[$index]['id'];
		foreach ( $facts as $key => $fact ) {
			foreach ( $seen[$key] ?? array() as $other => $prior ) {
				$other_id = $report[$other]['id'];
				if ( $id === $other_id ) { continue; }
				$generic = isset( $fact['identity'] );
				$equal = $generic ? measurement_key( $prior['value'], $fact['name'] ) === measurement_key( $fact['value'], $fact['name'] ) : geo_decimal_key( $prior['value'] ) === geo_decimal_key( $fact['value'] );
				$pair = 'pair:' . hash( 'sha256', serialize( array( min( $other_id, $id ), max( $other_id, $id ), $key ) ) );
				$caption = sprintf( '跨页 · %s · #%d / #%d', wp_html_excerpt( $fact['name'], 60, '…' ), $other_id, $id );
				foreach ( array( $other, $index ) as $target ) {
					$report[$target]['pair_checks'][$pair] = array( $equal ? '通过' : '待核对', $caption );
				}
				if ( $equal ) { continue; }
				if ( $generic ) {
					$label = '同一对象的公开资料不同';
					$status = '待核对';
					$evidence = sprintf( '%s · %s · #%d「%s」，#%d「%s」。请核对版本、语言和单位。',
						$fact['identity'], $fact['name'], $other_id, $prior['value'], $id, $fact['value'] );
				} else {
					$label = '不同页面的同型号参数不一致';
					$status = '待处理';
					$evidence = sprintf( '%s · %s（%s，%s） # %d %s 为 %s，# %d %s 为 %s',
						$fact['model'], $fact['name'], $fact['unit'], $fact['condition'],
						$other_id, $prior['location'], $prior['value'], $id, $fact['location'], $fact['value'] );
				}
				foreach ( array( $other, $index ) as $target ) {
					$items = $report[$target]['geo_findings'];
					$items[] = geo_finding( $status, $label, $evidence );
					$report[$target]['geo_findings'] = array_slice( geo_prioritize( $items ), 0, max( 16, count( $items ) - 1 ) );
				}
			}
			$seen[$key][$index] = $fact;
		}
	}
}

function geo_decimal_key( string $value ): string {
	list( $whole, $fraction ) = explode( '.', ltrim( $value, '+-' ), 2 ) + array( 1 => '' );
	$key = ltrim( $whole, '0' ) . '.' . rtrim( $fraction, '0' );
	return '-' === $value[0] && '.' !== $key ? '-' . $key : $key;
}

function render_geo_observations( array $observations ): void {
	$labels = array( 'INFO' => '提示', 'PASS' => '通过', 'WARNING' => '待核对', 'UNKNOWN' => '未验证' );
	echo '<ul class="llq-evidence-list">';
	foreach ( $observations as $finding ) {
		if ( preg_match( '/^(UNKNOWN · (未定位显式出处标记|这次没有识别到专门的引用标记)|(?:PASS|WARNING) · 显式问答中有)/u', $finding ) ) { continue; }
		$parts = explode( ' · ', $finding, 2 );
		if ( isset( $parts[1] ) && preg_match( '/^正文标记了 (\d+) 处出处/u', $parts[1], $matches ) ) {
			echo '<li>' . wp_kses_post( workspace_status( '已找到引用' ) ) . ' 识别到 ' . (int) $matches[1] . ' 处引用标记。请核对原文。</li>';
			continue;
		}
		echo '<li>' . ( isset( $labels[$parts[0]] ) ? wp_kses_post( workspace_status( $labels[$parts[0]] ) ) . ' ' . esc_html( $parts[1] ?? '' ) : esc_html( $finding ) ) . '</li>';
	}
	echo '</ul>';
}

function geo_next_step( array $item ): string {
	if ( in_array( $item['status'], array( '通过', '已观测' ), true ) ) { return ''; }
	if ( ! empty( $item['advice'] ) && is_string( $item['advice'] ) ) { return $item['advice']; }
	if ( 'brand' === $item['action'] ) { return '只填写有公开依据的资料。'; }
	if ( 'questions' === $item['action'] ) { return '对照答案和原文，保留人工修改。确认后重新发布并复检。'; }
	if ( in_array( $item['label'], array( '同一对象的公开资料不同', '不同页面的同型号参数不一致' ), true ) ) {
		return '核对原始资料、版本和单位，修正后整组复检。';
	}
	if ( false !== strpos( $item['label'], '参数' ) || '产品型号未确认' === $item['label'] ) {
		return '按规格书核对型号、数值、单位和适用条件。';
	}
	if ( 'edit' === $item['action'] ) {
		return '对照原始资料修正登记值或正文，保存后复检。';
	}
	return '';
}

function render_geo_findings( array $findings, int $id ): void {
	$findings = array_filter( $findings, static function ( $item ) {
		return is_array( $item ) && isset( $item['status'], $item['label'], $item['evidence'], $item['action'] );
	} );
	if ( ! $findings ) { return; }
	$edit = $id && current_user_can( 'edit_post', $id ) ? get_edit_post_link( $id, 'raw' ) : '';
	$brand = current_user_can( 'manage_options' ) ? geo_brand_url() : '';
	$prefix = wp_unique_id( 'llq-evidence-' );
	echo '<div class="llq-evidence-layout" data-llq-evidence><nav aria-label="核验事项"><ul class="llq-evidence-nav">';
	foreach ( $findings as $index => $item ) {
		echo '<li><a data-llq-evidence-link href="#' . esc_attr( $prefix . '-' . $index ) . '">'
			. wp_kses_post( workspace_status( $item['status'] ) ) . '<span>' . esc_html( $item['label'] ) . '</span></a></li>';
	}
	echo '</ul></nav><aside class="llq-evidence-display" aria-label="证据与操作">';
	foreach ( $findings as $index => $item ) {
		echo '<section class="llq-evidence-pane" id="' . esc_attr( $prefix . '-' . $index ) . '" data-llq-evidence-pane tabindex="-1"><h3>' . esc_html( $item['label'] ) . '</h3>';
		inspection_value( $item['evidence'], '阅读完整证据' );
		$advice = geo_next_step( $item );
		if ( $advice ) { echo '<p><strong>下一步</strong> ' . esc_html( $advice ) . '</p>'; }
		if ( ! empty( $item['source'] ) ) { echo '<p><a href="' . esc_url( $item['source'] ) . '">' . esc_html( $item['source'] ) . '</a></p>'; }
		if ( 'brand' === $item['action'] ) {
			echo $brand ? '<a href="' . esc_url( $brand ) . '">编辑品牌档案</a>' : '请联系站点管理员';
		} elseif ( 'edit' === $item['action'] && $edit ) {
			echo '<a href="' . esc_url( $edit ) . '">编辑原页面</a>';
		} elseif ( 'questions' === $item['action'] && $edit ) {
			echo '<a href="' . esc_url( geo_url( $id ) . '#llq-geo-compose' ) . '">核对 GEO 问答</a>';
		}
		echo '</section>';
	}
	echo '</aside></div>';
}
