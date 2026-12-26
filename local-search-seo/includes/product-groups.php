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
	$notes = array();
	$valid = false;
	$offers = $entity['offers'] ?? array();
	if ( isset( $offers['@type'] ) || isset( $offers['price'] ) ) { $offers = array( $offers ); }
	foreach ( (array) $offers as $offer ) {
		if ( ! is_array( $offer ) ) { continue; }
		$price = $offer['price'] ?? $offer['lowPrice'] ?? $offer['priceSpecification']['price'] ?? null;
		$currency = $offer['priceCurrency'] ?? $offer['priceSpecification']['priceCurrency'] ?? null;
		if ( ! is_numeric( $price ) || (float) $price < 0 ) { $notes[] = '公开报价缺少有效价格，请核对原文。'; }
		elseif ( ! is_string( $currency ) || ! schema_meta_clean( 'schema_currency', $currency ) ) { $notes[] = '公开报价缺少币种或币种无效。'; }
		else { $valid = true; }
	}
	$rating = $entity['aggregateRating'] ?? array();
	$count = $rating['reviewCount'] ?? $rating['ratingCount'] ?? 0;
	if ( is_numeric( $rating['ratingValue'] ?? null ) && is_numeric( $count ) && (int) $count > 0 ) { $valid = true; }
	$reviews = $entity['review'] ?? array();
	foreach ( isset( $reviews['author'] ) ? array( $reviews ) : (array) $reviews as $review ) {
		if ( ! empty( $review['author'] ) && is_numeric( $review['reviewRating']['ratingValue'] ?? null ) ) { $valid = true; }
	}
	if ( empty( $entity['name'] ) || ! $valid ) {
		$notes[] = '商品摘要条件待核对：需名称及至少一种真实报价、评价或汇总评分。询盘页可只保留商品身份，勿虚构数据。';
	} else { $notes[] = '商品摘要已见名称及报价或评价线索，仍须确认真实内容与平台要求，不保证展示。'; }
	return array_unique( $notes );
}
