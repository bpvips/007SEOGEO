<?php
/** Offline coverage / link-health round trip. No network, WordPress database or site edits. */
namespace LocalSearchSEO {
	function inspection_context_for_url( $url ) { return $GLOBALS['contexts'][$url] ?? array( 'kind' => 'unknown' ); }
	function coverage_safe_url( $url ) { return 0 === strpos( $url, 'https://example.test/' ); }
	function maintenance_path( $path ) { return $path; }
	function inspection_canonical_key( $url, $base ) { return $url; }
	function inspection_url( $args ) { return 'inspect?url=' . rawurlencode( $args['target'] ); }
	function maintenance_url( $tab, $args ) { return 'repair?source=' . rawurlencode( $args['source'] ); }
	function coverage_cache_key() { return 'scope'; }
	function coverage_state() { return $GLOBALS['state']; }
	function coverage_part( $state, $i ) { return 'part'; }
	function coverage_block_size( $state ) { return 8; }
	function coverage_finals( $rows ) { return array_flip( array_column( $rows, 'final' ) ); }
	function coverage_url( $args = array() ) { return 'coverage?' . http_build_query( $args ); }
	function audit_screen_url() { return 'audit'; }
	function public_link_history() { return array(); }
	function audit_link_key( $url, $base ) { return $url; }
	function public_paging_parts( $url ) { return array( $url, '', 1 ); }
	function public_forward_page( $from, $to ) { return false; }
	function public_read_state( $row ) { return 'verified'; }
	function audit_state() { return array(); }
	function relation_ready( $state ) { return false; }
	function link_probe_stamp( $url, $minute ) { return 'sample'; }
	function public_probe_get( $url, $timeout, $cap, $headers ) {
		\archive_expect( 131072 === $cap && 3 === $timeout && 'sample' === $headers['X-LLQ-Link-Check'], 'existing limits' );
		$GLOBALS['requests'][] = $url;
		return $GLOBALS['responses'][$url];
	}
	function query_value( $key ) { return 'view' === $key ? $GLOBALS['view'] : ''; }
	function map_exclusion_label( $url ) { return in_array( $url, $GLOBALS['excluded'], true ) ? '核心地图已按网址排除' : ''; }
	function coverage_edit_link( $object ) { return $GLOBALS['can_edit'] ? 'edit/' . $object : ''; }
	function render_link_sampler() {}
	function workspace_status( $text ) { return $text; }
}
namespace {
	use LocalSearchSEO as L;
	if ( PHP_SAPI !== 'cli' ) { exit( 2 ); }
	define( 'ABSPATH', __DIR__ . '/' );
	class WP_Term { public $count; }
	class WP_Error {}
	function get_term( $id, $tax ) { return $GLOBALS['terms'][$id] ?? null; }
	function wp_remote_retrieve_header( $response, $name ) { return $response[$name] ?? ''; }
	function wp_remote_retrieve_body( $response ) { return $response['body']; }
	function wp_remote_retrieve_response_code( $response ) { return $response['code']; }
	function is_wp_error( $object ) { return $object instanceof WP_Error; }
	function get_option( $key ) { return false; }
	function wp_parse_url( $url, $part ) { return parse_url( $url, $part ); }
	function wp_generate_uuid4() { return 'token'; }
	function get_transient( $name ) { return $GLOBALS['cache'][$name] ?? false; }
	function set_transient( $name, $data, $duration ) {
		archive_expect( 'scope_health' === $name && $duration <= 3600, 'only existing health results written' );
		$GLOBALS['cache'][$name] = $data;
		return true;
	}
	function esc_html( $str ) { return htmlspecialchars( $str, ENT_QUOTES, 'UTF-8' ); }
	function esc_attr( $str ) { return esc_html( $str ); }
	function esc_url( $url ) { return esc_html( $url ); }
	function wp_kses_post( $str ) { return $str; }
	function admin_url( $path ) { return $path; }
	function wp_date( $format, $time ) { return gmdate( $format, $time ); }
	function wp_nonce_field() {}
	function archive_expect( $ok, $label ) {
		if ( ! $ok ) { throw new RuntimeException( $label ); }
		++$GLOBALS['checks'];
	}
	function archive_dom( $html ) {
		$d = new DOMDocument();
		$d->loadHTML( '<?xml encoding="UTF-8"?>' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		return new DOMXPath( $d );
	}
	function archive_view( $name ) {
		$GLOBALS['view'] = $name;
		ob_start();
		L\render_site_links( $GLOBALS['state'] );
		return ob_get_clean();
	}
	$inc = dirname( __DIR__ ) . '/local-search-seo/includes/';
	foreach ( array( 'coverage-evidence', 'site-links', 'site-links-screen' ) as $file ) { require_once $inc . $file . '.php'; }
	set_error_handler( static function ( $level, $message, $file, $line ) {
		if ( error_reporting() & $level ) { throw new ErrorException( $message, 0, $level, $file, $line ); }
	} );
	$checks = 0;
	$terms[1] = new WP_Term();
	$terms[1]->count = 0;
	$terms[2] = new WP_Term();
	$terms[2]->count = 14;
	$zero = array( 'kind' => 'taxonomy', 'object_id' => 1, 'taxonomy' => 'subject', 'key' => 'term:subject:1' );
	$full = array( 'object_id' => 2, 'key' => 'term:subject:2' ) + $zero;
	$cpt = array( 'kind' => 'post_type_archive', 'key' => 'archive:lesson' );
	$notice = '<main><p>当前栏目暂无可展示的产品，欢迎了解订阅服务。</p></main>';
	$sample = archive_dom( $notice );
	archive_expect( false !== strpos( L\empty_archive_note( $zero, $sample ), '列表出现' ), 'zero and visible notice' );
	archive_expect( false !== strpos( L\empty_archive_note( $full, $sample ), '直接关联 14' ), 'assigned and visible notice' );
	archive_expect( false !== strpos( L\empty_archive_note( $zero, archive_dom( '<main><article>Some content</article></main>' ) ), '尚不能认定' ), 'no assignment does not mean empty' );
	archive_expect( '' !== L\empty_archive_note( $cpt, archive_dom( '<main><h2>No courses available.</h2></main>' ) ), 'custom public archive' );
	archive_expect( '' !== L\empty_archive_note( $full, archive_dom( '<div role="main"><p>No products were found matching your selection.</p></div>' ) ), 'catalog notice' );
	archive_expect( '' === L\empty_archive_note( array( 'kind' => 'post' ), $sample ), 'not a taxonomy' );
	archive_expect( '' === L\empty_archive_note( array( 'paged' => 3 ) + $zero, $sample ), 'skip secondary pages' );
	archive_expect( '' === L\empty_archive_note( array( 'object_id' => 4 ) + $zero, $sample ), 'term unavailable' );
	foreach ( array(
		'<script>暂无产品</script>', '<aside>暂无文章</aside>', '<nav>暂无商品</nav>', '<article>暂无商品</article>',
		'<blockquote>暂无商品</blockquote>', '<p hidden>暂无商品</p>', '<span aria-hidden="true">No items</span>',
		'<div style="display: none">暂无课程</div>', '<span>暂无商品评价</span>', '<p>如何修正暂无商品的提示？</p>',
		'<p>商品名</p>', '<a href="/">No products found</a>', '<p>暂无商品</p><article><a href="/items/">Item</a></article>',
		'<p>暂无商品</p><input name="post_password">', '<form id="loginform">Login</form><p>No items</p>',
	) as $markup ) {
		archive_expect( '' === L\empty_archive_note( $full, archive_dom( '<main>' . $markup . '</main>' ) ), 'ignore ' . $markup );
	}
	$origin = 'https://example.test/';
	$source = $origin . 'sitemap/';
	$seen = $origin . 'subjects/music/';
	$other = $origin . 'subjects/ceramics/';
	$dead = $origin . 'subjects/gone/';
	$expired = $origin . 'subjects/removed/';
	$redirect = $origin . 'subjects/old/';
	$contexts = array( $seen => $full, $other => $zero, $dead => $zero, $expired => $zero, $redirect => $zero );
	$excluded = array( $other, $dead );
	$ok = array( 'code' => 200, 'content-type' => 'text/html; charset=UTF-8', 'body' => $notice );
	foreach ( array( array( 'content-type' => 'image/png' ), array( 'body' => '' ), array( 'body' => '<form id="loginform">' ), array( 'body' => '<input name="post_password">' ) ) as $bad ) {
		archive_expect( ! L\site_link_archive_check( $other, $bad + $ok ), 'non-public sample' );
	}
	$oversize = array( 'body' => str_repeat( 'x', 131073 ) . $notice ) + $ok;
	archive_expect( ! L\site_link_archive_check( $seen, $oversize ), 'truncated markup is not proof' );
	$requests = array();
	$responses = array( $other => $ok, $dead => array( 'code' => 404 ) + $ok, $expired => array( 'code' => 410 ) + $ok, $redirect => array( 'code' => 301 ) + $ok );
	$links = array_fill_keys( array_keys( $contexts ), array( 'text' => 'Ceramics <hidden>', 'areas' => array( '正文' => true ) ) );
	$first = array( 'url' => $source, 'home' => false, 'label' => 'page', 'title' => array( 'value' => 'Site map' ), 'fresh' => true,
		'code' => 200, 'final' => $source, 'object' => 'content:5', 'time' => time(), 'noindex' => false, 'alternate' => false,
		'anchors' => array( 'data' => json_encode( $links ) ) );
	$second = array( 'url' => $seen, 'final' => $seen, 'object' => $full['key'], 'title' => array( 'value' => 'Music' ),
		'empty_term' => mb_substr( L\empty_archive_note( $full, $sample ), 0, 220 ),
		'anchors' => array( 'data' => '{}' ) ) + $first;
	$state = array( 'run' => 'scope', 'cursor' => 2, 'queue' => array( 0, 1 ), 'links_version' => 1, 'notes' => array(), 'expires' => time() + 3400 );
	$can_edit = true;
	foreach ( array( array( 'first_code' => 302 ), array( 'code' => 404 ), array( 'url' => $origin . 'old/' ), array( 'empty_term' => array() ) ) as $invalid ) {
		$cache['part'] = array( $first, $invalid + $second );
		archive_expect( empty( L\site_link_report( $state )['nodes'][1]['empty_term'] ), 'invalid or redirected sample never confirmed' );
	}
	$cache['part'] = array( $first, $second );
	archive_expect( 1 === substr_count( archive_view( 'empty_term' ), '可访问 · HTTP 200' ), 'stored note survives removal of public_checks' );
	$job = L\link_health_step( $state, 'start', '', 0 );
	archive_expect( ! $requests && 4 === $job['total'], 'reuse directly sampled 200 and queue only missed URLs' );
	foreach ( array( 0, 2 ) as $cursor ) {
		$job = L\link_health_step( $state, 'next', $job['run'], $cursor );
		archive_expect( $cursor + 2 === $job['cursor'], 'two at a time' );
	}
	archive_expect( $requests === array_keys( $responses ), 'one request per eligible missing target' );
	archive_expect( false === strpos( serialize( $cache['scope_health'] ), '订阅服务' ), 'never persist the body' );
	$html = archive_view( 'empty_term' );
	archive_expect( 2 === substr_count( $html, '可访问 · HTTP 200' ), 'two independent entry observations' );
	archive_expect( false !== strpos( $html, '编辑来源页' ) && false !== strpos( $html, '编辑分类或标签' ), 'editor routes' );
	archive_expect( false !== strpos( $html, '核心地图已按网址排除' ) && false === strpos( $html, '填写 301' ), 'exclusion is not a redirect' );
	archive_expect( false !== strpos( $html, 'Ceramics &lt;hidden&gt;' ) && false === strpos( $html, 'Ceramics <hidden>' ), 'escaped anchor evidence' );
	archive_expect( false !== strpos( $html, '页面时效未确认' ), 'link-only requests do not imply freshness' );
	$can_edit = false;
	$html = archive_view( 'empty_term' );
	archive_expect( false === strpos( $html, '编辑来源页' ) && false === strpos( $html, '编辑分类或标签' ), 'no edit permissions' );
	$html = archive_view( 'broken' );
	archive_expect( 2 === substr_count( $html, '死链 · HTTP' ) && false !== strpos( $html, '核心地图已按网址排除' ), '404/410 distinct from exclusion' );
	archive_expect( 1 === substr_count( $html, '填写 301' ), 'only 404 suggests 301' );
	archive_expect( false !== strpos( archive_view( 'redirect' ), '跳转 · HTTP 301' ), 'redirect isolated' );
	archive_expect( 4 === count( $requests ), 'render adds no extra requests' );
	echo "Archive entry probes: $checks passed\n";
}
