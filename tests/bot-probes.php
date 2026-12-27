<?php
/** PHP + JS share the same directive and robots.txt examples. CLI only, no network. */
if ( PHP_SAPI !== 'cli' ) { exit( 2 ); }

use LocalSearchSEO as L;

define( 'ABSPATH', __DIR__ . '/' );
define( 'LocalSearchSEO\PLUGIN_NAME', 'Fixture' );
function wp_parse_url( $u, $part = -1 ) { return parse_url( $u, $part ); }
function esc_html( $s ) { return htmlspecialchars( $s, ENT_QUOTES, 'UTF-8' ); }
function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
function home_url( $p ) { return 'https://example.test' . $p; }
$inc = dirname( __DIR__ ) . '/local-search-seo/includes/';
foreach ( array( 'metadata', 'schema-fields', 'inspection' ) as $file ) { require_once $inc . $file . '.php'; }
set_error_handler( static function ( $type, $msg, $path, $line ) {
	if ( error_reporting() & $type ) { throw new ErrorException( $msg, 0, $type, $path, $line ); }
} );
$checks = 0;
function verify_bot( $ok, $label ) {
	if ( ! $ok ) { throw new RuntimeException( $label ); }
	++$GLOBALS['checks'];
}
$rules = array(
	array( "User-agent: Baiduspider\nDisallow: /产品/", 'Baiduspider', '/%E4%BA%A7%E5%93%81/', false ),
	array( "User-agent: *\nDisallow: /%66oo", 'Googlebot', '/foo', false ),
	array( "User-agent: *\nDisallow: /foo%2Fbar", 'Googlebot', '/foo/bar', true ),
	array( "User-agent: *\nDisallow: /x%2A", 'Googlebot', '/x*', true ),
	array( "User-agent: *\nDisallow: /x%24", 'Googlebot', '/x%24', false ),
	array( "User-agent: *\nAllow: /\nDisallow: /$", 'Googlebot', '/', false ),
	array( "User-agent: *\nAllow: /\nDisallow: /$", 'Googlebot', '/blog', true ),
	array( "User-agent: *\nDisallow: /shop/*/page$", 'Bingbot', '/shop/s/page?q=1', true ),
	array( "User-agent: *\nDisallow: /shop/*/page$", 'Bingbot', '/shop/s/page', false ),
	array( "User-agent: *\nDisallow: /\nUser-agent: Bingbot\nAllow: /", 'Bingbot', '/', true ),
	array( "User-agent: Googlebot\nDisallow: /catalog/\nUser-agent: Googlebot\nAllow: /catalog/a", 'Googlebot', '/catalog/a', true ),
	array( "User-agent: Yahoo! Slurp\nDisallow: /catalog/\nUser-agent: Slurp\nAllow: /catalog/a", 'Slurp', '/catalog/a', false ),
	array( "User-agent: *\nDisallow: /catalog/\nUser-agent: *\nAllow: /catalog/a", 'Slurp', '/catalog/a', false ),
	array( "User-agent: *\nDisallow: /\nUser-agent: Slurp\nDisallow:", 'Slurp', '/catalog/a', true ),
	array( "User-agent: *\nDisallow: /bad\nAllow: /bad", 'Googlebot', '/bad', true ),
	array( "User-agent: *\nDisallow: /*z*$", 'Googlebot', '/buzz', false ),
	array( "User-agent: *\nDisallow: bad", 'Googlebot', '/', null ),
	array( "User-agent: *\nDisallow: /*********", 'Bingbot', '/', null ),
	array( '<html>error</html>', 'Googlebot', '/', null ),
	array( '# empty file', 'Googlebot', '/', true ),
	array( "User-agent: *\nDisallow: /产品/", 'Googlebot', '/产品/', false ),
);
foreach ( $rules as $i => list( $text, $agent, $path, $expected ) ) {
	$result = L\crawl_rule( $text, home_url( $path ), $agent );
	$allowed = preg_match( '/未确认|人工核对/u', $result ) ? null : false === strpos( $result, '限制抓取' );
	verify_bot( $expected === $allowed, "robots.txt $i" );
}
$headers = array(
	array( 'noindex', true, false ),
	array( 'max-snippet:50, noindex', true, false ),
	array( 'noindex, max-snippet:50', true, false ),
	array( 'MAX-IMAGE-PREVIEW : LARGE, NoIndex', true, false ),
	array( 'max-image-preview:none', false, false ),
	array( 'googlebot: max-snippet:42, noindex', false, true ),
	array( 'bingbot: noindex', false, true ),
	array( 'googlebot-news: none', false, true ),
	array( 'noimageindex, max-video-preview:0', false, false ),
	array( 'unavailable_after: 20 Jan 2000 00:00:00 GMT', false, false ),
);
foreach ( $headers as $i => list( $header, $general, $specific ) ) {
	verify_bot( array( $general, $specific ) === L\inspection_robot_limits( array( array( 'value' => $header ) ) ), "header $i" );
}
verify_bot( array( true, false ) === L\inspection_robot_limits( array( array( 'value' => 'googlebot: nofollow' ), array( 'value' => 'noindex' ) ) ), 'scope resets at header boundary' );
function inspect_bot( string $head, string $body = '', array $headers = array() ): array {
	return L\inspection_parse( '<html><head><title>Test</title>' . $head . '</head><body>' . $body . '</body></html>', array( 'x-robots-tag' => $headers ), home_url( '/catalog/' ) );
}
$tag = '<meta name="robots" content="noindex">';
foreach ( array( 'Bingbot', 'Googlebot-News', 'Baiduspider', 'Slurp', 'Googlebot' ) as $agent ) {
	list( $fields, $errors ) = inspect_bot( str_replace( 'robots', $agent, $tag ) );
	verify_bot( array( false, true ) === L\inspection_robot_limits( $fields['robots'] ) && ! $errors && false !== strpos( L\inspection_scoped_note( $fields ), strtolower( $agent ) ), $agent );
}
list( $fields, $errors ) = inspect_bot( '', '<p>Text</p>' . $tag );
verify_bot( 'body' === $fields['robots'][0]['location'] && 'googlebot' === $fields['robots'][0]['scope'] && ! $errors, 'body scope' );
verify_bot( array( false, true ) === L\inspection_robot_limits( $fields['robots'] ), 'body is not global' );
ob_start();
L\render_robot_scope( $fields, true, false );
$rendered = ob_get_clean();
verify_bot( false !== strpos( $rendered, '正文' ) && false !== strpos( $rendered, 'Bingbot' ), 'sources and bots' );
list( $fields ) = inspect_bot( '', '<template>' . $tag . '</template><script>' . $tag . '</script><noscript>' . $tag . '</noscript>' . esc_html( $tag ) );
verify_bot( ! $fields['robots'], 'inert markup' );
list( $fields, $errors ) = inspect_bot( '<meta name="robots" content="index">', '', array( 'bingbot: noindex' ) );
verify_bot( array( 'robots 索引指令冲突（bingbot）' ) === $errors, 'only Bing conflicts' );
verify_bot( false !== strpos( L\crawl_rule( str_repeat( 'x', 512001 ), home_url( '/' ), 'Googlebot' ), '未确认' ), 'limit' );
verify_bot( false !== strpos( L\crawl_sample_rule( array( 'chain' => array( array( 'code' => 429 ) ) ), home_url( '/' ), 'Googlebot' ), '暂停' ), '429' );
echo json_encode( compact( 'rules', 'headers', 'checks' ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
