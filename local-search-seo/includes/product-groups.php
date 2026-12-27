<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function product_axes(): array {
	return array( 'color' => '颜色', 'size' => '尺寸', 'material' => '材质', 'pattern' => '图案' );
}

/** One real public URL per variant. Never infer siblings from similar titles or shared model prefixes. */
function product_group_data( int $id ): array {
	$code = meta_value( $id, 'schema_group_id' );
	$name = meta_value( $id, 'schema_group_name' );
	if ( '' === $code || '' === $name ) { return array(); }
	$group = array(
		'@type' => 'ProductGroup', '@id' => home_url( '/' ) . '#product-group-' . rawurlencode( $code ),
		'productGroupID' => $code, 'name' => $name, 'hasVariant' => array(),
	);
	$ids = get_posts( array( 'post_type' => get_post_type( $id ), 'post_status' => 'publish', 'has_password' => false,
		'numberposts' => 21, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC',
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- 仅为显式分组商品查询同组变体。只选 ID，超过 20 个变体即停止。
		'meta_key' => meta_key( 'schema_group_id' ), 'meta_value' => $code ) );
	if ( count( $ids ) > 20 || count( $ids ) < 2 || ! in_array( $id, $ids, true ) ) { return array(); }
	update_meta_cache( 'post', $ids );
	$axes = $seen = $current = array();
	foreach ( $ids as $member ) {
		$post = get_post( $member );
		$url = canonical_input( (string) get_permalink( $member ) );
		if ( ! $url || ! route_public_post( $member ) || 'product' !== entity_kind( $member ) || ! owns_output( 'schema', $member )
			|| has_local_noindex( $member ) || has_local_alternate_canonical( $member, $url ) || schema_shop_handles_product( $post )
			|| $code !== meta_value( $member, 'schema_group_id' ) || $name !== meta_value( $member, 'schema_group_name' ) ) { return array(); }
		$record = product_record( $post );
		if ( $record['conflicts'] || $record['managed'] || $record['store'] || ! $record['model'] || ! $record['sku'] || ! $record['brand'] ) { return array(); }
		$brand = $record['brand'];
		if ( isset( $group['brand'] ) && $group['brand']['name'] !== $brand ) { return array(); }
		$group['brand'] = array( '@type' => 'Brand', 'name' => $brand );
		$values = array();
		$text = entity_text( $post->post_title . ' ' . $post->post_content . ' ' . $post->post_excerpt );
		foreach ( product_axes() as $field => $label ) {
			$value = meta_value( $member, 'schema_variant_' . $field );
			if ( '' === $value ) { continue; }
			if ( ! entity_contains( $text, $value ) && ! in_array( $value, array_column( $record['properties'], 'value' ), true ) ) { return array(); }
			$values[$field] = $value;
		}
		if ( ! $values || ( $axes && $axes !== array_keys( $values ) ) ) { return array(); }
		$axes = array_keys( $values );
		foreach ( array( 'url' => $url, 'sku' => seo_title_key( $record['sku'] ), 'attributes' => wp_json_encode( array_map( __NAMESPACE__ . '\seo_title_key', $values ) ) ) as $key => $identity ) {
			if ( isset( $seen[$key][$identity] ) ) { return array(); }
			$seen[$key][$identity] = true;
		}
		if ( $id === $member ) {
			$current = $values;
			$group['hasVariant'][] = array( '@id' => $url . '#product' );
		} else { $group['hasVariant'][] = array( '@type' => 'Product', 'url' => $url ); }
	}
	if ( ! $current ) { return array(); }
	$group['variesBy'] = array_map( static function ( $axis ) { return 'https://schema.org/' . $axis; }, $axes );
	return array( $group, $current );
}

function rich_product_checks( array $entity ): array {
	require_once __DIR__ . '/schema-validation.php';
	$notes = array();
	$valid = $merchant = false;
	$offers = inspected_list( $entity['offers'] ?? null );
	foreach ( $offers as $offer ) {
		if ( ! is_array( $offer ) ) { $notes[] = '未识别报价对象，核对 offers。'; continue; }
		if ( isset( $offer['@id'] ) && 1 === count( $offer ) ) { $notes[] = '报价仅有引用，本次未确认报价资料。'; continue; }
		$types = inspection_schema_types( $offer );
		$aggregate = in_array( 'AggregateOffer', $types, true );
		$ordinary = in_array( 'Offer', $types, true );
		if ( ! $aggregate && ! $ordinary ) { $notes[] = '未确认报价类型，请区分 Offer 和 AggregateOffer。'; }
		$spec = ! $aggregate && ! isset( $offer['price'] ) && is_array( $offer['priceSpecification'] ?? null ) ? $offer['priceSpecification'] : array();
		$price = $aggregate ? ( $offer['lowPrice'] ?? null ) : ( $offer['price'] ?? $spec['price'] ?? null );
		$currency = $spec ? ( $spec['priceCurrency'] ?? null ) : ( $offer['priceCurrency'] ?? null );
		$money = is_string( $currency ) && schema_meta_clean( 'schema_currency', $currency );
		if ( ! $money ) {
			$notes[] = $aggregate ? '聚合报价缺少币种或币种无效。' : '公开报价缺少币种或币种无效。普通商品摘要建议提供，商家展示需要有效币种。';
		}
		if ( ! is_numeric( $price ) || ! is_finite( (float) $price ) || (float) $price < 0 ) {
			$notes[] = $aggregate ? '聚合报价缺少有效的 lowPrice。' : '公开报价缺少有效价格，请核对 price。';
			continue;
		}
		if ( $aggregate && isset( $offer['highPrice'] ) && ( ! is_numeric( $offer['highPrice'] ) || (float) $offer['highPrice'] < (float) $price ) ) {
			$notes[] = '聚合报价最高价无效或低于最低价。';
			continue;
		}
		if ( isset( $offer['priceValidUntil'] ) ) {
			$until = inspected_label( $offer['priceValidUntil'] );
			if ( 10 !== strlen( $until ) || ! inspection_valid_date( $until ) ) { $notes[] = '报价截止日期格式待核对。'; continue; }
			if ( $until < wp_date( 'Y-m-d', time() ) ) { $notes[] = '报价已过期，请先核对 priceValidUntil 与前台价格。'; continue; }
		}
		// Untyped legacy offers can supply clues, never confirm a merchant listing.
		if ( $aggregate ? $money : ( $ordinary || ( ! $types && $money ) ) ) { $valid = true; }
		if ( $ordinary && ! $aggregate && $money && (float) $price > 0 ) { $merchant = true; }
	}
	$rating = $entity['aggregateRating'] ?? array();
	$count = $rating['reviewCount'] ?? $rating['ratingCount'] ?? 0;
	if ( is_numeric( $rating['ratingValue'] ?? null ) && is_numeric( $count ) && (int) $count > 0 ) { $valid = true; }
	foreach ( inspected_list( $entity['review'] ?? null ) as $review ) {
		$by = $review['author'] ?? null;
		if ( inspected_label( is_array( $by ) ? ( $by['name'] ?? null ) : $by ) && is_numeric( $review['reviewRating']['ratingValue'] ?? null ) ) { $valid = true; }
	}
	$name = inspected_label( $entity['name'] ?? null );
	if ( $name && $valid ) {
		$notes[] = '商品摘要已见名称及报价或评价线索，仍须确认真实内容与平台要求，不保证展示。';
	} elseif ( ! $offers && ! isset( $entity['review'] ) && ! isset( $entity['aggregateRating'] ) ) {
		$notes[] = '仅核对商品身份。询盘页可不标价，勿虚构报价、库存或评价。';
	} else {
		$notes[] = '商品摘要条件待核对，请确认名称及真实报价、评价或汇总评分。';
	}
	if ( $offers ) {
		$notes[] = $merchant && $name && inspected_image_url( $entity['image'] ?? null )
			? '商家展示已见商品图、正价格和币种。请另核实直接购买流程、价格与库存，不保证展示。'
			: '商家展示仅适用于可购买页，请核对名称、商品图、有效的单项 Offer、正价格及币种。';
	}
	return array_unique( $notes );
}
