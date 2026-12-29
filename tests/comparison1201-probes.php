<?php
/** Use inspection-probes.php fixtures and the shipped HTML parser, no network. */
use LocalSearchSEO as S;
if ( ! defined( 'ABSPATH' ) ) {
	$argv = array( __FILE__, dirname( __DIR__ ) . '/local-search-seo', '--comparison1201' );
	require __DIR__ . '/inspection-probes.php';
	exit;
}

$n = 0;
$expect = static function ( $ok, $label ) use ( &$n ) {
	if ( ! $ok ) { throw new RuntimeException( $label ); }
	++$n;
};

$admin = true;
$sample = static function ( $owner = 'external', $extra = '', $headers = array() ) {
	$url = get_permalink( 12 );
	$head = '<head><title>City   guide</title><meta name="description" content="Walks and tours"><link rel="canonical" href="/page-12/"><meta name="robots" content="max-image-preview:large">' . $extra . '</head>';
	list( $fields, $errors ) = S\inspection_parse( $head, array( 'x-robots-tag' => $headers ), $url );
	$preview = array( 'title' => 'City guide', 'description' => 'Walks and tours', 'canonical' => $url, 'robots' => '未设置 noindex' );
	$owners = array_fill_keys( array_keys( $fields ), 'local' );
	foreach ( $preview as $key => $_ ) { $owners[$key] = $owner; }
	return compact( 'fields', 'errors', 'preview', 'owners' ) + array(
		'id' => 12, 'status' => '已验证', 'observed_html'=>true, 'chain' => array( $url ), 'http_status' => 200,
		'cache_state' => 'fresh', 'render_evidence' => 'matched', 'requested_ids' => '12', 'time' => time(),
	);
};
foreach ( array( 'external', 'Yoast SEO', 'Rank Math' ) as $owner ) {
	$item = $sample( $owner );
	$rows = S\inspection_comparison( $item );
	foreach ( array( 'title', 'description', 'canonical' ) as $key ) {
		$expect( '与预览相同' === $rows[$key]['state'], $owner . ' ' . $key );
	}
	$expect( '索引意图相同' === $rows['robots']['state'], 'no restriction' );
	$expect( '已观测' === S\inspection_summary_state( $item, $rows ), 'observation only' );
	$item['preview']['title'] = 'Different title';
	$item['preview']['robots'] = 'noindex';
	$rows = S\inspection_comparison( $item );
	$expect( '待核对' === $rows['title']['state'] && '待核对' === $rows['robots']['state'], 'mismatch' );
}
foreach ( array( 'unknown', '', null, array(), 'unregistered' ) as $owner ) {
	$r = S\inspection_comparison( $sample( $owner ) );
	$expect( '待核对' === $r['title']['state'], 'unknown ownership' );
}
foreach ( array( 'title'=>'<title>City guide</title>', 'description'=>'<meta name="description" content="Another">', 'canonical'=>'<link rel="canonical" href="/different/">', 'robots'=>'<meta name="robots" content="index">' ) as $key=>$extra ) {
	$r = S\inspection_comparison( $sample( 'external', $extra ) );
	$expect( '待处理' === $r[$key]['state'], 'duplicate ' . $key );
}
foreach ( array( 'googlebot: noindex', 'noindex', 'unavailable_after: 2026-01-01' ) as $header ) {
	$r = S\inspection_comparison( $sample( 'external', '', array( $header ) ) );
	$expect( '待核对' === $r['robots']['state'], 'header ' . $header );
}
$item = $sample( 'external', '', array( 'noindex' ) );
$item['preview']['robots'] = 'noindex';
$expect( '索引意图相同' === S\inspection_comparison( $item )['robots']['state'], 'header noindex' );
foreach ( array( 'title','description','canonical' ) as $key ) {
	$item = $sample();
	$item['fields'][$key] = array();
	$expect( in_array( S\inspection_comparison( $item )[$key]['state'], array( '待核对', '待处理' ), true ), 'missing ' . $key );
	$item['fields'][$key] = array( false );
	$expect( '未验证' === S\inspection_comparison( $item )[$key]['state'], 'corrupt ' . $key );
}
$item = $sample();
$item['fields']['X-Robots-Tag'] = array( false );
$expect( '未验证' === S\inspection_comparison( $item )['robots']['state'], 'corrupt header' );
$item = $sample();
$item['needs_recheck'] = true;
$expect( '待复检' === S\inspection_summary_state( $item, S\inspection_comparison( $item ) ), 'stale' );
$item = $sample();
$item['preview_manual'] = array( 'title'=>false, 'description'=>true );
ob_start();
S\render_inspection_comparison( $item, S\inspection_comparison( $item ) );
S\render_inspection_summary( $item, S\inspection_comparison( $item ), array() );
$html = ob_get_clean();
foreach ( array( '未手填', '已手填', '来源未确认', '查看输出分工', '与预览相同', '索引意图相同', '本次页头' ) as $s ) {
	$expect( false !== strpos( $html, $s ), 'render ' . $s );
}
$expect( false === strpos( $html, '项待核对' ), 'no phantom review tasks' );
$item['status'] = '未验证';
$item['render_evidence'] = 'mismatch';
$item['cache_state'] = 'unknown';
$item['note'] = S\freshness_note( $item );
$rows = S\inspection_comparison( $item );
$expect( '未验证' === $rows['title']['state'], 'unverified sample' );
ob_start();
S\render_inspection_summary( $item, $rows, array() );
$html = ob_get_clean();
$expect( false !== strpos( $html, '凭据与本次请求不符' ) && false === strpos( $html, '与预览相同' ), 'no positive result from stale cache' );
$item = $sample( 'Yoast SEO' );
foreach ( array( PLUGIN_NAME, 'Rank Math（公开区块标记）' ) as $source ) {
	$item['fields']['title'][0]['owner'] = $source;
	$expect( '待核对' === S\inspection_comparison( $item )['title']['state'], 'conflicting source ' . $source );
}
$item['fields']['title'][0]['owner'] = 'Yoast SEO（公开区块标记）';
$expect( '与预览相同' === S\inspection_comparison( $item )['title']['state'], 'attributed externally' );
$item['fields']['robots'][] = $item['fields']['robots'][0];
$expect( '待核对' === S\inspection_comparison( $item )['robots']['state'], 'duplicate in legacy report' );
$item['fields']['robots'] = array();
$expect( '已观测' === S\inspection_comparison( $item )['robots']['state'], 'no instruction is not proof of output' );
$item['fields']['canonical'][0]['value'] = 'javascript:alert(1)';
$expect( '待核对' === S\inspection_comparison( $item )['canonical']['state'], 'invalid Canonical' );
$item = $sample();
$item['render_evidence'] = 'absent';
ob_start();
S\render_inspection_summary( $item, S\inspection_comparison( $item ), array() );
$expect( false !== strpos( ob_get_clean(), '本次按响应头判断时效' ), 'cache header without receipt' );
$changes = S\review_changes( array( 'seo:title'=>array( '待核对', 'Title' ) ), S\review_observations( $item ) );
$expect( ! $changes['已解决'] && in_array( 'Title', $changes['待验证'], true ), 'new label cannot close historic findings' );
require_once $root . '/includes/frontend.php';
require_once $root . '/includes/schema.php';
$settings = array( 'external'=>array( 'title','description','robots','canonical' ) );
$options = array( 'show_on_front'=>'posts', 'blog_public'=>1 );
$meta = array( 12=>array( '_local_search_seo_title'=>'City guide' ) );
$public_pages = array( get_permalink( 12 )=>'<html><head><title>City guide</title><meta name="description" content="Walks"></head></html>' );
$report = $business_writes = $samples = array();
$report = S\inspection_collect( array( '12' ) );
$expect( array( 'title'=>true, 'description'=>false ) === $report[0]['preview_manual'], 'saved values identified at sampling time' );
$expect( ! $business_writes, 'ordinary check is read only' );
echo "External preview and freshness: $n passed\n";
