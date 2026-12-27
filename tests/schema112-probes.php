<?php
/** Read-only inspection of fixture HTML via the production DOM and JSON-LD paths. */
if ( PHP_SAPI !== 'cli' ) { exit( 2 ); }

use LocalSearchSEO as S;

define( 'ABSPATH', __DIR__ . '/' );
define( 'LocalSearchSEO\PLUGIN_NAME', 'Local fixture' );
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function wp_parse_url( $value, $part = -1 ) { return parse_url( $value, $part ); }
function wp_date( $format, $stamp ) { return gmdate( $format, $stamp ); }
function wp_html_excerpt( $text, $count ) { return mb_substr( strip_tags( $text ), 0, $count ); }
function esc_url_raw( $url, $protocols ) { return filter_var( $url, FILTER_VALIDATE_URL ) ?: ''; }
function untrailingslashit( $value ) { return rtrim( $value, '/' ); }
function wp_safe_remote_get( $url ) { throw new RuntimeException( 'Unexpected HTTP request' ); }
class WP_Http {
	public static function make_absolute_url( $url, $base ) {
		return '#' === $url[0] ? $base . $url : ( '/' === $url[0] ? 'https://example.test' . $url : $url );
	}
}
$inc = dirname( __DIR__ ) . '/local-search-seo/includes/';
foreach ( array( 'metadata', 'schema-fields', 'inspection' ) as $file ) {
	require_once $inc . $file . '.php';
}
set_error_handler( static function ( $level, $message, $file, $line ) {
	if ( error_reporting() & $level ) { throw new ErrorException( $message, 0, $level, $file, $line ); }
} );
$total = 0;
function confirm_schema( $ok, $label ) {
	if ( ! $ok ) { throw new RuntimeException( $label ); }
	++$GLOBALS['total'];
}
function read_graph( array $scripts, string $body = '' ) {
	$html = '<html><head>';
	foreach ( $scripts as $index => $script ) {
		$html .= '<script type="application/ld+json" class="' . ( $index ? 'rank-math-schema' : 'yoast-schema-graph' ) . '">'
			. json_encode( $script, JSON_HEX_TAG ) . '</script>';
	}
	list( $fields, $errors, $checks ) = S\inspection_parse( $html . '</head><body><main>' . $body . '</main></body></html>', array(), 'https://example.test/item/' );
	return array( $fields, implode( '|', $errors ), implode( '|', $checks ) );
}
function graph_has( $label, $notes ) { return false !== strpos( $notes, $label ); }
$trail = array( '@type' => 'BreadcrumbList', '@id' => '#nav', 'itemListElement' => array(
	array( '@type' => 'ListItem', 'position' => 1, 'name' => 'Root', 'item' => 'https://example.test/' ),
	array( '@type' => 'ListItem', 'position' => 2, 'name' => 'Item' ),
) );
$page = array( '@type' => 'WebPage', '@id' => '#page', 'breadcrumb' => $trail );
list( $fields, $errors, $checks ) = read_graph( array( $page ) );
confirm_schema( 1 === count( $fields['BreadcrumbList'] ) && ! $errors && graph_has( '两个路径', $checks ), 'nested navigation' );
confirm_schema( 1 === count( read_graph( array( $trail ) )[0]['BreadcrumbList'] ), 'top-level navigation' );
$invalid = $trail;
$invalid['itemListElement'][0]['item'] = array( 'name' => 'Root' );
confirm_schema( graph_has( '地址', read_graph( array( $invalid ) )[2] ), 'missing URL in object' );
$page['breadcrumb'] = array( '@id' => '#nav' );
list( $fields, $errors ) = read_graph( array( $page, $trail ) );
confirm_schema( ! $errors && 1 === count( $fields['BreadcrumbList'] ) && graph_has( 'Rank Math', $fields['BreadcrumbList'][0]['owner'] ), 'reference retains origin' );
$offer = array( '@id' => '#price', '@type' => 'Offer', 'price' => 10, 'priceCurrency' => 'USD' );
$product = array( '@id' => '#part', '@type' => 'Product', 'sku' => 'P44', 'name' => 'Precision part', 'image' => 'https://example.test/photo.jpg' );
$link = $product + array( 'offers' => array( '@id' => 'https://example.test/item/#price' ) );
$inline = read_graph( array( $product + array( 'offers' => $offer ) ), 'P44' );
foreach ( array( array( $link, $offer ), array( $offer, $link ), array( array( '@graph' => array( $link, $offer ) ) ) ) as $set ) {
	$external = read_graph( $set, 'P44' );
	confirm_schema( ! $external[1] && $inline[2] === $external[2], 'linked offer has the same summary' );
}
confirm_schema( graph_has( '匹配片段', $inline[2] ) && graph_has( '商家展示已见', $inline[2] ), 'body and merchant evidence' );
confirm_schema( graph_has( '未定位', read_graph( array( $product ), '<span hidden>P44</span><script>P44</script>' )[2] ), 'hidden data excluded' );
confirm_schema( graph_has( '询盘页', read_graph( array( array( '@type' => 'WebPage', 'mainEntity' => $product ) ) )[2] ), 'nested inquiry product' );
confirm_schema( ! read_graph( array( $product, array( '@id' => '#part' ) ) )[1], 'reference is not a second declaration' );
confirm_schema( graph_has( '未访问外部地址', read_graph( array( $link ) )[2] ), 'no fetch to resolve missing prices' );
$price_notes = static function ( $price ) use ( $product ) { return read_graph( array( $product + array( 'offers' => $price ) ) )[2]; };
$simple = array( '@type' => 'Offer', 'price' => 1 );
$aggregate = array( '@type' => 'AggregateOffer', 'lowPrice' => 5 );
confirm_schema( graph_has( '已见名称', $price_notes( $simple ) ) && ! graph_has( '商家展示已见', $price_notes( $simple ) ), 'currency recommended for ordinary snippets' );
confirm_schema( ! graph_has( '已见名称', $price_notes( $aggregate ) ), 'currency required for aggregate' );
confirm_schema( graph_has( '已见名称', $price_notes( $aggregate + array( 'priceCurrency' => 'EUR' ) ) ), 'aggregate with currency' );
confirm_schema( ! graph_has( '已见名称', $price_notes( array( '@type' => 'Offer' ) + $aggregate + array( 'priceCurrency' => 'USD' ) ) ), 'lowPrice cannot certify Offer' );
confirm_schema( graph_has( '已过期', $price_notes( $offer + array( 'priceValidUntil' => '2000-01-01' ) ) ), 'expired' );
confirm_schema( graph_has( '格式待核对', $price_notes( $offer + array( 'priceValidUntil' => '2000-02-31' ) ) ), 'invalid date' );
$free = $price_notes( array( 'price' => 0 ) + $offer );
confirm_schema( graph_has( '已见名称', $free ) && ! graph_has( '商家展示已见', $free ), 'zero price merchant distinction' );
confirm_schema( ! graph_has( '已见名称', $price_notes( array( 'price' => -1 ) + $offer ) ), 'negative price' );
$group = array( '@type' => 'ProductGroup', 'variesBy' => 'https://schema.org/color', 'productGroupID' => 'Group-A',
	'hasVariant' => array( array( 'color' => 'blue', 'url' => 'https://example.test/blue/', 'model' => 'Z' ) + $product,
		array( '@id' => '#part2', 'sku' => 'P45', 'color' => 'red', 'url' => 'https://example.test/red/', 'model' => 'Z' ) + $product ) );
$variants = read_graph( array( $group ) );
confirm_schema( ! $variants[1] && ! graph_has( '重复', $variants[2] ), 'same model, different credible variants' );
$group['hasVariant'][1]['sku'] = 'P44';
$group['hasVariant'][1]['color'] = 'blue';
$variants = read_graph( array( $group ) );
confirm_schema( graph_has( '重复编号', $variants[2] ) && graph_has( '重复规格', $variants[2] ), 'repeated SKU and attributes' );
$article = array( '@type' => 'Article', 'author' => array( '@type' => 'Person' ), 'image' => 'not-a-url', 'datePublished' => 'not-a-date' );
$notes = read_graph( array( $article ) )[2];
confirm_schema( graph_has( '署名', $notes ) && graph_has( '图片地址', $notes ) && graph_has( '日期格式', $notes ), 'invalid author, image and date' );
$article['datePublished'] = '2020-02-20';
$article['author'] = array( '@id' => '#by' );
$article['image'] = array( '@id' => '#picture' );
$notes = read_graph( array( $article, array( '@id' => '#by', '@type' => 'Person', 'name' => 'Writer' ),
	array( '@id' => '#picture', '@type' => 'ImageObject', 'url' => 'https://example.test/p.jpg' ) ) )[2];
confirm_schema( graph_has( '已检测到署名', $notes ), 'linked author and image' );
$loop = $product + array( 'offers' => array( '@id' => '#part' ) );
confirm_schema( graph_has( '循环引用', read_graph( array( $loop ) )[2] ), 'cycle' );
$deep = $offer;
for ( $i = 0; $i < 16; ++$i ) { $deep = array( 'mainEntity' => $deep ); }
confirm_schema( graph_has( '限制', read_graph( array( $deep ) )[2] ), 'depth limit' );
confirm_schema( graph_has( '限制', read_graph( array( array_fill( 0, 600, $offer ) ) )[2] ), 'node limit' );
$limited = read_graph( array_fill( 0, 65, array( '@id' => '#ref' ) ) );
confirm_schema( graph_has( '超过 64', $limited[2] ) && ! $limited[1], 'limits are uncertain, not malformed data' );
$comparison = S\inspection_comparison( array( 'status' => '已验证', 'fields' => $limited[0] ) );
confirm_schema( '未验证' === $comparison['schema']['state'] && '未验证' === $comparison['BreadcrumbList']['state'], 'no false missing breadcrumb on partial scan' );
confirm_schema( ! S\public_schema_help( $limited[0], array( 'content_id' => 9 ), array() ), 'partial graphs have no replacement suggestions' );
confirm_schema( ! read_graph( array( array( '@context' => array( 'data' => $product ), '@type' => 'WebSite', 'name' => 'QA' ) ) )[2], 'contexts are not real subjects' );
echo "Structured data probes: $total passed\n";
