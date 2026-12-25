<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/schema-details.php';

require_once __DIR__ . '/product-groups.php';

function schema_profile_fields(): array {
	return array(
		'organization' => '机构名称',
		'organization_logo' => '品牌标志的公开图片网址',
		'organization_alternate' => '公开的品牌别名',
		'organization_profiles' => '官方资料网址（每行一个）',
	);
}

/** Accept declared public URLs without fetching them. */
function schema_public_url( $value ): string {
	if ( ! is_string( $value ) || ! preg_match( '~^https?://~i', trim( $value ) ) ) { return ''; }
	$url = esc_url_raw( trim( $value ), array( 'http', 'https' ) );
	$parts = wp_parse_url( $url );
	return ! empty( $parts['host'] ) && ! empty( $parts['scheme'] ) && ! isset( $parts['user'] ) && ! isset( $parts['pass'] ) ? $url : '';
}

function schema_profiles( $values ): array {
	if ( is_string( $values ) ) { $values = preg_split( '/\r\n|\r|\n/', $values ); }
	$values = array_slice( (array) $values, 0, 20 );
	return array_values( array_unique( array_filter( array_map( __NAMESPACE__ . '\schema_public_url', $values ) ) ) );
}

function schema_post_fields(): array {
	return array(
		'schema_kind' => '结构化内容类型',
		'schema_author' => '正文中公开的作者名',
		'schema_author_url' => '作者公开简介网址',
		'schema_author_source' => '使用已在本站公开展示的 WordPress 署名',
		'schema_image' => '正文中公开的本站代表图网址',
		'schema_parent' => '系列页或上级页面编号',
		'schema_term' => '面包屑主分类（先保存页面分类）',
		'schema_model' => '产品型号（须出现在公开标题或正文）',
		'schema_sku' => '公开的商品货号（SKU）',
		'schema_brand' => '公开的产品品牌',
		'schema_group_id' => '系列编号（同组共用）',
		'schema_group_name' => '系列名称',
		'schema_variant_color' => '颜色', 'schema_variant_size' => '尺寸',
		'schema_variant_material' => '材质', 'schema_variant_pattern' => '图案',
		'schema_offer_mode' => '销售方式',
		'schema_price' => '页面公布的价格',
		'schema_currency' => '货币代码',
		'schema_availability' => '页面公布的库存状态',
	);
}

function schema_availability_values(): array {
	return array( 'InStock' => '有货', 'OutOfStock' => '无货', 'PreOrder' => '预售', 'BackOrder' => '可延后交付', 'SoldOut' => '售罄', 'Discontinued' => '已停产' );
}

function schema_meta_clean( string $key, string $value ): string {
	switch ( $key ) {
		case 'schema_kind':
			return isset( entity_types()[$value] ) ? $value : '';
		case 'schema_image':
			return canonical_input( $value );
		case 'schema_author_url':
			return schema_public_url( $value );
		case 'schema_author_source':
			return 'wp' === $value ? 'wp' : '';
		case 'schema_term':
			return preg_match( '/^[a-z0-9_-]{1,32}:[1-9][0-9]{0,17}$/D', $value ) ? $value : '';
		case 'schema_parent':
			return preg_match( '/^[1-9][0-9]{0,17}$/D', $value ) ? $value : '';
		case 'schema_offer_mode':
			return 'sale' === $value ? 'sale' : '';
		case 'schema_price':
			return preg_match( '/^[0-9]{1,12}(?:\.[0-9]{1,6})?$/D', $value ) ? $value : '';
		case 'schema_currency':
			$value = strtoupper( $value );
			// ISO 4217 circulating currencies. No commodity, test or no-currency codes.
			$codes = 'AED AFN ALL AMD AOA ARS AUD AWG AZN BAM BBD BDT BHD BIF BMD BND BOB BRL BSD BTN BWP BYN BZD CAD CDF CHF CLP CNY COP CRC CUP CVE CZK DJF DKK DOP DZD EGP ERN ETB EUR FJD FKP GBP GEL GHS GIP GMD GNF GTQ GYD HKD HNL HTG HUF IDR ILS INR IQD IRR ISK JMD JOD JPY KES KGS KHR KMF KPW KRW KWD KYD KZT LAK LBP LKR LRD LSL LYD MAD MDL MGA MKD MMK MNT MOP MRU MUR MVR MWK MXN MYR MZN NAD NGN NIO NOK NPR NZD OMR PAB PEN PGK PHP PKR PLN PYG QAR RON RSD RUB RWF SAR SBD SCR SDG SEK SGD SHP SLE SOS SRD SSP STN SVC SYP SZL THB TJS TMT TND TOP TRY TTD TWD TZS UAH UGX USD UYU UZS VED VES VND VUV WST XAF XCD XCG XOF XPF YER ZAR ZMW ZWG';
			return in_array( $value, explode( ' ', $codes ), true ) ? $value : '';
		case 'schema_availability':
			return isset( schema_availability_values()[$value] ) ? $value : '';
		default:
			return seo_plain_text( $value );
	}
}

function inspection_schema_types( array $entity ): array {
	return array_map( static function ( $type ) { return preg_replace( '~^https?://schema\.org/~i', '', $type ); },
		array_filter( (array) ( $entity['@type'] ?? array() ), 'is_string' ) );
}

function inspection_entity_keys( array $entity, string $base = '' ): array {
	$keys = array();
	$types = inspection_schema_types( $entity );
	if ( ! $types ) { return $keys; }
	$main = $entity['mainEntityOfPage'] ?? '';
	if ( is_array( $main ) ) { $main = $main['@id'] ?? $main['url'] ?? ''; }
	foreach ( array( '@id', 'url', 'mainEntityOfPage' ) as $field ) {
		$value = 'mainEntityOfPage' === $field ? $main : ( $entity[$field] ?? '' );
		if ( ! is_string( $value ) || '' === trim( $value ) ) { continue; }
		$value = trim( $value );
		if ( $base && in_array( $value[0], array( '/', '#' ), true ) ) { $value = \WP_Http::make_absolute_url( $value, $base ); }
		if ( '@id' === $field ) { $keys['id:' . $value] = $value; continue; }
		foreach ( $types as $type ) {
			if ( in_array( $type, array( 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle' ), true ) ) {
				$type = 'Article';
			} elseif ( 'mainEntityOfPage' === $field ) {
				continue;
			}
			// Variants with separate identities may legitimately share a landing page.
			$variant = '';
			if ( 'Product' === $type ) {
				foreach ( array( 'sku', 'gtin', 'model' ) as $field_key ) {
					$code = $entity[$field_key] ?? '';
					if ( is_string( $code ) && '' !== trim( $code ) ) { $variant = ':' . $field_key . ':' . trim( $code ); break; }
				}
			}
			$keys['url:' . $type . ':' . explode( '#', $value, 2 )[0] . $variant] = $type . ' ' . $value;
		}
	}
	if ( in_array( 'BreadcrumbList', $types, true ) && is_array( $entity['itemListElement'] ?? null ) ) {
		$links = array();
		$items = array_values( $entity['itemListElement'] );
		foreach ( $items as $index => $item ) {
			$link = is_array( $item ) ? ( $item['item'] ?? '' ) : '';
			if ( is_array( $link ) ) { $link = $link['@id'] ?? $link['url'] ?? ''; }
			if ( '' === $link && count( $items ) - 1 === $index ) { $link = $base; }
			if ( ! is_string( $link ) || '' === $link ) { $links = array(); break; }
			if ( $base && '/' === $link[0] ) { $link = \WP_Http::make_absolute_url( $link, $base ); }
			$links[] = untrailingslashit( $link );
		}
		if ( count( $links ) >= 2 ) { $keys['trail:' . hash( 'sha256', serialize( $links ) )] = 'BreadcrumbList（相同导航路径）'; }
	}
	return $keys;
}
