<?php
/** Exercise the real public JSON-LD parser, optional advice and editor links, without HTTP or a database. */
if ( 'cli' !== PHP_SAPI ) { exit( 2 ); }
use LocalSearchSEO as S;
define( 'ABSPATH', __DIR__ . '/' );
define( 'LocalSearchSEO\PLUGIN_NAME', 'Local fixture' );
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function wp_parse_url( $value, $part = -1 ) { return parse_url( $value, $part ); }
function wp_date( $format, $stamp ) { return gmdate( $format, $stamp ); }
function wp_strip_all_tags( $text ) { return strip_tags( $text ); }
function wp_html_excerpt( $text, $count ) { return mb_substr( strip_tags( $text ), 0, $count ); }
function esc_url_raw( $url, $protocols ) { return filter_var( $url, FILTER_VALIDATE_URL ) ?: ''; }
function untrailingslashit( $value ) { return rtrim( $value, '/' ); }
function wp_safe_remote_get( $url ) { throw new RuntimeException( 'Unexpected HTTP request' ); }
function get_option( $key, $default = false ) { return $GLOBALS['options'][$key] ?? $default; }
function current_user_can( $permission, $id = 0 ) {
	return 'manage_options' === $permission ? $GLOBALS['administrator'] : 'edit_post' === $permission && 8 === $id && $GLOBALS['can_edit'];
}
function admin_url( $path ) { return 'https://example.test/wp-admin/' . $path; }
function get_edit_post_link( $id, $mode ) { return admin_url( "post.php?post=$id&action=edit" ); }
function add_query_arg( array $params, $url ) { return $url . '&' . http_build_query( $params ); }
function esc_html( $text ) { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $url ) { return esc_html( $url ); }
class WP_Http {
	public static function make_absolute_url( $url, $base ) { return '#' === $url[0] ? $base . $url : $url; }
}
$inc = dirname( __DIR__ ) . '/local-search-seo/includes/';
foreach ( array( 'core/entities', 'metadata', 'content-checks', 'schema-fields', 'inspection' ) as $module ) {
	require_once $inc . $module . '.php';
}
set_error_handler( static function ( $level, $message, $file, $line ) {
	if ( error_reporting() & $level ) { throw new ErrorException( $message, 0, $level, $file, $line ); }
} );
$administrator = $can_edit = true;
$total = 0;
function expect_identity( $valid, $reason ) {
	if ( ! $valid ) { throw new RuntimeException( $reason ); }
	++$GLOBALS['total'];
}
function identity_sample( $rows, $home = false, $owner = 'local', $node = 8 ) {
	$context = array( 'kind' => $home ? 'static_home' : 'post', 'content_id' => $node );
	$html = '<html><head>';
	foreach ( $rows as $k => $json ) {
		$marker = $owner === 'local' || ( 'mixed' === $owner && 0 === $k ) ? 'data-llq-output="schema"' : 'class="yoast-schema-graph"';
		$html .= '<script type="application/ld+json" ' . $marker . '>' . ( is_string( $json ) ? $json : json_encode( $json, JSON_HEX_TAG ) ) . '</script>';
	}
	list( $fields, $errors, $checks ) = S\inspection_parse( $html . '</head><body><main>Page</main></body></html>', array(), 'https://example.test/course/' );
	$help = S\public_schema_help( $fields, $context, array() );
	$item = array( 'id' => $node, 'standard' => true, 'fields' => $fields );
	ob_start();
	S\render_schema_help( $help, array( 'schema' => 'local' ), $item );
	return array( $help, ob_get_clean(), implode( ' ', $checks ), $errors, $fields['schema'][0]['identity'] ?? array(), $fields['schema'][0]['product_evidence'] ?? array() );
}

$author = array( '@id' => '#writer', '@type' => 'Person', 'name' => 'Author Example' );
$org = array( '@id' => '#org', '@type' => 'Organization', 'name' => 'Craft School' );
$logo = array( '@id' => '#logo', '@type' => 'ImageObject', 'contentUrl' => 'https://example.test/logo.png' );
$publisher = array( 'publisher' => array( '@id' => 'https://example.test/course/#org' ) );
$brand = $org + array( 'logo' => array( '@id' => '#logo' ) );
$site = array( '@type' => 'WebSite' ) + $publisher;
$article = array( '@type' => 'BlogPosting', 'headline' => 'Example' );
$known = $article + $publisher + array( 'author' => array( array( '@id' => '#writer' ) ) );
foreach ( array( array( $known, $author, $org ), array( $org, $author, $known ), array( array( '@graph' => array( $known, $author, $org ) ) ) ) as $arrangement ) {
	list( $help, $view, $notes, $errors, $identity ) = identity_sample( $arrangement );
	expect_identity( ! isset( $help['author'] ) && ! isset( $help['publisher'] ) && ! $errors, 'resolve people across scripts in any order' );
	expect_identity( ! isset( $help['logo'] ), 'site-wide logo is not a gap on every article' );
	expect_identity( false === strpos( json_encode( $identity ), 'Author Example' ), 'do not persist expanded data' );
}
list( $help, $view, $notes, $errors ) = identity_sample( array( $article ) );
expect_identity( isset( $help['author'], $help['publisher'] ) && ! $errors, 'missing fields optional' );
expect_identity( false !== strpos( $view, 'llq_panel=schema' ) && false !== strpos( $view, '#llq-profile' ), 'edit and publisher settings' );
list( $help, $view ) = identity_sample( array( $known ) );
expect_identity( false !== strpos( $help['publisher'], '已声明' ) && false !== strpos( $help['author'], '已声明' ), 'unresolved references are not absent' );
foreach ( array( '   ', 'mailto:writer@example.test', array( '@id' => 'https://example.test/remote' ), array( '@type' => 'Person', 'name' => '   ' ) ) as $bad ) {
	$help = identity_sample( array( $article + array( 'author' => $bad ) ) )[0];
	expect_identity( isset( $help['author'] ), 'invalid public names' );
}
$help = identity_sample( array( $article + array( 'author' => 'Existing signature', 'publisher' => 'Public name' ) ) )[0];
expect_identity( ! isset( $help['author'] ) && ! isset( $help['publisher'] ), 'named text values' );
$help = identity_sample( array( $site, $brand, $logo ), true )[0];
expect_identity( ! isset( $help['publisher'] ) && ! isset( $help['logo'] ), 'resolved publisher and logo' );
list( $help, $view ) = identity_sample( array( $site, $org ), true );
expect_identity( isset( $help['logo'] ) && false !== strpos( $view, '#llq-organization' ), 'linked site logo and settings' );
list( $help, $view, $notes ) = identity_sample( array( $site, $brand ), true );
expect_identity( false !== strpos( $help['logo'], '未解析' ) && false === strpos( $notes, '已检测到品牌标志' ), 'unresolved logo' );
$help = identity_sample( array( array( '@type' => 'WebSite' ), $org ), true )[0];
expect_identity( isset( $help['publisher'] ) && ! isset( $help['logo'] ), 'unrelated organization is not site publisher' );
$help = identity_sample( array( array( '@type' => 'WebSite', 'publisher' => $author ), $org ), true )[0];
expect_identity( ! isset( $help['publisher'] ) && ! isset( $help['logo'] ), 'no logo needed for person' );
$options['llq_site_profile']['type'] = 'none';
expect_identity( ! isset( identity_sample( array( $article ) )[0]['publisher'] ), 'explicit local opt-out' );
expect_identity( isset( identity_sample( array( $article ), false, 'external' )[0]['publisher'] ), 'local opt-out does not mask third-party observation' );
unset( $options['llq_site_profile'] );
foreach ( array( 'external', 'mixed' ) as $owner ) {
	$view = identity_sample( array( $article, $org ), false, $owner )[1];
	expect_identity( false === strpos( $view, 'llq_panel=' ) && false !== strpos( $view, '#llq-output-owner' ), 'respect actual output source' );
}
$can_edit = false;
expect_identity( false === strpos( identity_sample( array( $article ) )[1], 'post.php?' ), 'cannot edit' );
$can_edit = true;
$administrator = false;
expect_identity( false === strpos( identity_sample( array( $article ) )[1], 'href=' ), 'no settings links to nonadmin' );
$administrator = true;
$product = array( '@type' => 'Product', 'name' => 'Lamp' );
$help = identity_sample( array( $product ) )[0];
expect_identity( isset( $help['model'], $help['brand'], $help['spec'] ), 'optional model and brand' );
$help = identity_sample( array( $product + array( 'model' => array( '@id' => '#line' ), 'brand' => $org ), array( '@type' => 'ProductModel', '@id' => '#line', 'name' => 'ST-1' ) ) )[0];
expect_identity( ! isset( $help['model'] ) && ! isset( $help['brand'] ), 'linked model' );
expect_identity( ! isset( identity_sample( array( $product, $product ) )[0]['model'] ), 'ambiguous product list' );
expect_identity( ! isset( identity_sample( array( $article, $article ) )[0]['author'] ), 'ambiguous blog list' );
expect_identity( ! identity_sample( array( '{', $article ) )[0], 'malformed script' );
expect_identity( ! identity_sample( array( array( 'headline' => str_repeat( 'x', 12500 ) ) + $article ) )[0], 'truncated text' );
$spec = array( '@type' => 'PropertyValue', '@id' => '#surface', 'name' => 'Surface finish', 'value' => 'matte' );
$linked = $product + array( '@id' => '#product', 'additionalProperty' => array( array( '@id' => '#surface' ) ) );
$evidence = identity_sample( array( $linked, $spec ) )[5];
expect_identity( in_array( 'Surface finish', $evidence['names'] ?? array(), true ), 'same-document property name' );
expect_identity( false === strpos( json_encode( $evidence ), 'matte' ), 'property values not copied' );
echo "Schema identity and guidance: $total passed\n";
