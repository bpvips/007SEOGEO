<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function inspected_list( $value ): array {
	if ( null === $value || array() === $value ) { return array(); }
	return is_array( $value ) && array_key_exists( 0, $value ) ? $value : array( $value );
}

function inspected_label( $value ): string {
	return is_string( $value ) ? trim( $value ) : '';
}

function inspected_image_url( $value ): bool {
	foreach ( inspected_list( $value ) as $image ) {
		$url = is_array( $image ) ? ( $image['contentUrl'] ?? $image['url'] ?? null ) : $image;
		if ( is_string( $url ) && schema_public_url( $url ) ) { return true; }
	}
	return false;
}

function inspected_logo_note( array $entity ): string {
	if ( empty( $entity['logo'] ) ) { return 'Organization 可补充适用的公开品牌标志。'; }
	return inspected_image_url( $entity['logo'] ) ? 'Organization 已检测到品牌标志网址。'
		: 'Organization 已声明标志，但本页未解析出公开图片网址。请核对 logo 及其关联实体。';
}

/** A reference alone is not a name. Avoid interpreting an email or URL as a byline. */
function inspected_identity_state( $value, bool $model = false ): string {
	$items = inspected_list( $value );
	if ( ! $items ) { return 'missing'; }
	foreach ( $items as $item ) {
		$label = is_array( $item ) ? ( $item['name'] ?? null ) : $item;
		if ( $model && ( is_int( $label ) || is_float( $label ) ) ) { continue; }
		$name = inspected_label( $label );
		if ( '' === $name || preg_match( '~^(?:https?://|#|mailto:|[^\s@]+@[^\s@]+$)~i', $name ) ) { return 'unclear'; }
	}
	return 'named';
}

/** Keep just status codes from the bounded, cross-script resolver. No expanded graph in reports. */
function inspect_identity_fields( array &$facts, array $entity, array $types ): void {
	$article = array_intersect( $types, array( 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle' ) );
	if ( $article || in_array( 'WebSite', $types, true ) ) {
		$kind = $article ? 'article' : 'site';
		$publishers = inspected_list( $entity['publisher'] ?? null );
		$row = array( 'publisher' => inspected_identity_state( $publishers ) );
		if ( $article ) { $row['author'] = inspected_identity_state( $entity['author'] ?? null ); }
		// A manufacturer, vendor or other organization in the same graph need not be the site's publisher.
		$publisher = $publishers[0] ?? null;
		if ( 1 === count( $publishers ) && is_array( $publisher ) && in_array( 'Organization', inspection_schema_types( $publisher ), true ) ) {
			$logo = $publisher['logo'] ?? null;
			$row['logo'] = ! $logo ? 'missing' : ( inspected_image_url( $logo ) ? 'url' : 'unclear' );
		}
		$facts[$kind] = isset( $facts[$kind] ) ? array( 'multiple' => true ) : $row;
	}
	if ( in_array( 'Product', $types, true ) ) {
		$facts['product'] = isset( $facts['product'] ) ? array( 'multiple' => true ) : array(
			'model' => inspected_identity_state( $entity['model'] ?? null, true ),
			'brand' => inspected_identity_state( $entity['brand'] ?? null ),
		);
	}
}

function inspected_article( array $entity ): array {
	$checks = $missing = array();
	$byline = inspected_list( $entity['author'] ?? null );
	if ( ! $byline ) { $missing[] = '作者'; }
	elseif ( 'named' !== inspected_identity_state( $byline ) ) { $checks[] = '作者字段未定位到公开署名，请核对作者名称或关联实体。'; }
	if ( empty( $entity['image'] ) ) { $missing[] = '代表图'; }
	elseif ( ! inspected_image_url( $entity['image'] ) ) { $checks[] = '文章代表图未见可核对的 HTTP(S) 图片地址。'; }
	if ( empty( $entity['datePublished'] ) ) { $missing[] = '发布日期'; }
	foreach ( array( 'datePublished' => '发布日期', 'dateModified' => '更新时间' ) as $field => $label ) {
		if ( ! isset( $entity[$field] ) ) { continue; }
		$value = inspected_label( $entity[$field] );
		if ( ! inspection_valid_date( $value ) ) { $checks[] = $label . '格式或时区待核对。'; }
		elseif ( strlen( $value ) > 10 ? strtotime( $value ) > time() : $value > wp_date( 'Y-m-d', time() ) ) {
			$checks[] = $label . '晚于当前时间，请核对实际发布记录和时区。';
		}
	}
	if ( $missing ) { $checks[] = '文章建议核对以下可用信息：' . implode( '、', $missing ) . '。'; }
	return $checks ?: array( '文章已检测到署名、代表图网址和发布日期，仍需与公开内容核对。' );
}

function inspected_breadcrumbs( array $entity, string $base ): string {
	$items = $entity['itemListElement'] ?? null;
	if ( ! is_array( $items ) || count( $items ) < 2 ) { return 'BreadcrumbList 至少需要两个顺序明确的节点。'; }
	foreach ( array_values( $items ) as $pos => $item ) {
		$ref = $item['item'] ?? null;
		$name = $item['name'] ?? ( is_array( $ref ) ? ( $ref['name'] ?? null ) : null );
		$url = is_array( $ref ) ? ( $ref['@id'] ?? $ref['url'] ?? null ) : $ref;
		$address = inspected_label( $url );
		if ( $base && 0 === strpos( $address, '/' ) ) { $address = inspection_canonical_key( $address, $base ); }
		$needs_url = $pos < count( $items ) - 1 || null !== $ref;
		if ( ! is_array( $item ) || ! is_numeric( $item['position'] ?? null ) || (float) $item['position'] !== (float) ( $pos + 1 )
			|| '' === inspected_label( $name ) || ( $needs_url && ! schema_public_url( $address ) ) ) {
			return 'BreadcrumbList 第 ' . ( $pos + 1 ) . ' 项缺少名称、地址或序号不连续，请核对地址格式。';
		}
	}
	return 'BreadcrumbList 已检测到至少两个路径节点。';
}

/** Compare declared variants only. A shared model is not a variant identifier. */
function inspected_variants( array $group ): array {
	$notes = $seen = array();
	$group_id = inspected_label( $group['productGroupID'] ?? null );
	if ( ! $group_id ) { $notes[] = 'ProductGroup 未见明确的系列编号。'; }
	$axes = array();
	foreach ( inspected_list( $group['variesBy'] ?? null ) as $axis ) {
		$name = preg_replace( '~^https?://schema\.org/~i', '', inspected_label( $axis ) );
		if ( '' !== $name ) { $axes[$name] = true; }
	}
	if ( ! $axes ) { $notes[] = '未声明区分规格的属性，请核对 variesBy。'; }
	$members = inspected_list( $group['hasVariant'] ?? null );
	if ( ! $members ) { $notes[] = '本页未见 hasVariant，请核对变体是否通过 isVariantOf 指向此组。'; }
	if ( count( $members ) > 50 || count( $axes ) > 12 ) { return array( '系列或属性数量较多，请逐组核对。' ); }
	foreach ( $members as $position => $member ) {
		if ( ! is_array( $member ) ) { $notes[] = '规格资料未解析，请核对变体引用。'; continue; }
		$location = $member['url'] ?? $member['offers']['url'] ?? '';
		$url = schema_public_url( inspected_label( $location ) );
		if ( ! $url ) { $notes[] = '变体未见可核对的独立网址，请检查商品或报价链接。'; }
		if ( $url && ! array_diff_key( $member, array_flip( array( '@id', '@type', 'url' ) ) ) ) {
			$notes[] = '部分规格仅提供链接。未访问变体网址，价格与属性需在对应页面复检。';
			continue;
		}
		$parent = inspected_label( $member['inProductGroupWithID'] ?? $member['isVariantOf']['productGroupID'] ?? '' );
		if ( $group_id && $parent && $parent !== $group_id ) { $notes[] = '变体声明的系列编号与 ProductGroup 不一致。'; }
		$id = '';
		foreach ( array( 'sku', 'gtin', 'gtin8', 'gtin12', 'gtin13', 'gtin14' ) as $field ) {
			if ( inspected_label( $member[$field] ?? '' ) ) { $id = $field . ':' . trim( $member[$field] ); break; }
		}
		if ( ! $id ) { $notes[] = '有变体缺少独立 SKU 或 GTIN。'; }
		$attributes = array();
		foreach ( $axes as $field => $_ ) {
			$value = $member[$field] ?? null;
			$v = inspected_label( is_array( $value ) ? ( $value['name'] ?? $value['value'] ?? null ) : $value );
			if ( $v ) { $attributes[$field] = $v; }
		}
		if ( count( $attributes ) !== count( $axes ) ) { $notes[] = '部分变体的区分属性不完整，请对照 variesBy。'; }
		$tuple = $attributes && count( $attributes ) === count( $axes ) ? hash( 'sha256', serialize( $attributes ) ) : '';
		foreach ( array( '网址' => $url, '编号' => $id, '规格组合' => $tuple ) as $key => $identity ) {
			if ( ! $identity ) { continue; }
			if ( isset( $seen[$key][$identity] ) ) { $notes[] = '同组变体出现重复' . $key . '，请核对选择规格后的实际页面。'; }
			$seen[$key][$identity] = true;
		}
	}
	return array_unique( $notes );
}

/** A literal occurrence is evidence only. Do not infer inventory or prices from unrelated text. */
function inspected_product_text( array $product, \DOMXPath $xpath ): array {
	$keys = array();
	foreach ( array( 'sku' => 'SKU', 'model' => '型号' ) as $field => $label ) {
		$value = inspected_label( $product[$field] ?? null );
		if ( '' !== $value && strlen( $value ) <= 128 ) { $keys[$label] = $value; }
	}
	if ( ! $keys ) { return array(); }
	$body = '';
	$scope = $xpath->query( '//body//main | //body//article' )->item( 0 ) ?: $xpath->query( '//body' )->item( 0 );
	if ( ! $scope ) { return array(); }
	$texts = $xpath->query( './/text()[not(ancestor::script or ancestor::style or ancestor::template or ancestor::noscript or ancestor::*[@hidden or @aria-hidden="true"])]', $scope );
	foreach ( $texts as $text ) {
		if ( strlen( $body ) > 65536 ) { break; }
		$body .= ' ' . substr( $text->nodeValue, 0, 65536 );
	}
	$checks = array();
	foreach ( $keys as $label => $value ) {
		$checks[] = $label . ( false === stripos( $body, $value ) ? ' 在已读正文文本中未定位，请核对模板、脚本和可见资料。' : ' 在正文文本中找到匹配片段，请复核实际展示。' );
	}
	return $checks;
}
