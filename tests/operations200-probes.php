<?php
/** Run via tests/inspection-probes.php local-search-seo --operations200. Offline only. */
if ( 'cli' !== PHP_SAPI || ! defined( 'ABSPATH' ) ) { exit( 2 ); }
use LocalSearchSEO as SEO;
require_once $root . '/includes/bulk.php';
require_once $root . '/includes/template-admin.php';

function absint( $n ) { return abs( (int) $n ); }
function wp_is_uuid( $value, $v ) { return 4 === $v && preg_match( '/^00000000-0000-4000-8000-\d{12}$/D', $value ); }
class WP_Term {
	public $term_id = 81, $name = '行业新闻', $taxonomy = 'category', $description = '来自各地区的公开行业资讯。';
}
function get_term( $id, $name ) { return 81 === $id && 'category' === $name ? new WP_Term() : null; }
function get_term_meta( $id, $name, $single ) { return $GLOBALS['term_data']; }
function ops_expect( $ok, $label ) {
	if ( ! $ok ) { throw new RuntimeException( $label ); }
	++$GLOBALS['n'];
}
$n = 0;
$admin = true;
$options = $business_writes = $samples = $term_data = array();
$report = false;
$settings = array( 'external' => array( 'description', 'title' ) );
$term = new WP_Term();
$context = array( 'kind' => 'category', 'object_id' => 81, 'taxonomy' => 'category', 'content_id' => null );
$sources = array();
$preview = SEO\term_inspection_preview( $context, $sources );
ops_expect( $term->description === $preview['description'] && '分类说明' === $sources['description'], 'native delegated description available in inspection' );
ops_expect( '行业新闻 - Fixture site' === $preview['title'], 'editor and inspection title agree' );
ops_expect( ! SEO\term_owns_output( 'description', 'category' ) && ! SEO\seo_term_defaults( $term, array() ), 'no front end claim' );
$item = array( 'status' => '已验证', 'id' => 0, 'context' => $context, 'owners' => array( 'description' => 'external' ) );
$results = array( array( $term->description, '与预览相同' ), array( '不同描述', '待核对' ) );
foreach ( $results as list( $value, $state ) ) {
	$actual = array( array( 'value' => $value, 'owner' => '来源未确认' ) );
	ops_expect( $state === SEO\inspection_field_conclusion( 'description', $preview['description'], $actual, $item, array() )['state'], 'delegated term observation ' . $state );
}
$term_data = array( 'title' => '专栏', 'description' => '运营已确认的介绍' );
$preview = SEO\term_inspection_preview( $context, $sources );
ops_expect( $preview === $term_data && '自定义' === $sources['description'], 'manual term values take precedence' );
ops_expect( ! SEO\term_inspection_preview( array( 'paged' => 2 ) + $context, $sources ) && ! $sources, 'no first-page bleed into paging' );

$pattern = array( 'title' => '{页面标题}', 'description' => '{摘要}' );
$external = array( array( 'delegated' => array( 'title' => true, 'description' => true ) ) );
$scope = SEO\seo_template_scope( 'post:post', array(), $pattern, $external );
ops_expect( 'backup' === $scope['mode'] && '仅保存备用模板' === SEO\seo_template_guidance( $scope )[1], 'global delegation is backup only' );
ops_expect( 'backup' === SEO\seo_template_scope( 'term:category', array(), $pattern, $external )['mode'], 'term-wide delegation' );
$settings['external'] = array( 'description' );
$partial = array( array( 'delegated' => array( 'description' => true ) ) );
$scope = SEO\seo_template_scope( 'post:post', array(), $pattern, $partial );
ops_expect( 'partial' === $scope['mode'] && array( 'description' => '描述' ) === $scope['blocked'], 'per-field delegation' );
ops_expect( 'backup' === SEO\seo_template_scope( 'post:post', array( 'title' => '{页面标题}' ), $pattern, $partial )['mode'], 'only changed field delegated' );
$settings['external'] = array();
ops_expect( 'skipped' === SEO\seo_template_scope( 'post:post', array(), $pattern, $external )['mode'], 'never infer global ownership from samples' );
ops_expect( 'active' === SEO\seo_template_scope( 'post:post', array(), $pattern, $partial )['mode'], 'eligible field retained' );
ops_expect( 'clear' === SEO\seo_template_scope( 'post:post', $pattern, array(), $partial )['mode'], 'reset available' );
$scope = SEO\seo_template_scope( 'post:post', $pattern, $pattern, $partial );
ops_expect( 'unchanged' === $scope['mode'] && '' === SEO\seo_template_guidance( $scope )[1], 'no confirmation for no-op' );

$settings['external'] = array( 'description', 'title' );
$snapshot = array( 'id' => 9, 'context' => array( 'kind' => 'post', 'content_id' => 9 ) );
$signature = SEO\review_input_signature( $snapshot );
$options['llq_seo_templates'] = array( 'post:post' => $pattern );
ops_expect( $signature === SEO\review_input_signature( $snapshot ), 'standby only does not invalidate public proof' );
$settings['external'] = array();
$signature = SEO\review_input_signature( $snapshot );
$options['llq_seo_templates']['post:page'] = $pattern;
ops_expect( $signature === SEO\review_input_signature( $snapshot ), 'other types do not invalidate article proof' );
$options['llq_seo_templates']['post:post']['title'] = '{页面标题} | {站点名称}';
ops_expect( $signature !== SEO\review_input_signature( $snapshot ), 'a changed active template needs a new sample' );
$token = '00000000-0000-4000-8000-000000000001';
$input = array(
	'bulk_filter' => array( 's' => '指南', 'sort' => 'title', 'missing' => 'any', 'ids' => '9,12,17', 'legacy' => '1', 'list_page' => '3' ),
	'title_mode' => 'fill', 'title' => '50%AB · {页面标题}', 'description_mode' => 'clear', 'description' => 'stale',
	'keywords_mode' => 'keep', 'keywords' => 'never retain', 'action' => 'apply', '_llq_nonce' => 'not form state',
);
$back = SEO\bulk_form_state( array( 9, 17 ), $input );
ops_expect( array( 9, 17 ) === $back['selected'] && '9,12,17' === $back['ids'], 'visible scope is not checked selection' );
ops_expect( '指南' === $back['s'] && 'title' === $back['sort'] && 'any' === $back['missing'] && 3 === $back['list_page'] && $back['legacy'], 'page, sort, filters retained' );
ops_expect( '50%AB · {页面标题}' === $back['fields']['title']['template'] && 'fill' === $back['fields']['title']['mode'], 'literal percentages and variables' );
ops_expect( $back['fields']['description'] === array( 'mode' => 'clear', 'template' => '' ) && ! isset( $back['fields']['keywords'] ), 'inactive templates not sent back' );
ops_expect( ! isset( $back['_llq_nonce'] ) && ! isset( $back['action'] ), 'no later action or credentials' );
$bad = SEO\bulk_form_state( array( 2 ), array( 'bulk_filter' => array( 'ids' => '7,<i>', 'sort' => 'body', 's' => array( 'bad' ) ), 'title_mode' => 'not-valid' ) );
ops_expect( '' === $bad['ids'] && '' === $bad['s'] && '' === $bad['sort'] && ! $bad['fields'], 'input allowlist' );
$samples[ SEO\bulk_preview_key( 'form_' . $token ) ] = $back;
ops_expect( ! SEO\bulk_resume_form( $token ), 'no resumed draft when preview expired' );
$samples[ SEO\bulk_preview_key( $token ) ] = array( array( 'post' => 9 ) );
ops_expect( $back === SEO\bulk_resume_form( $token ), 'private state restored' );
ops_expect( ! SEO\bulk_resume_form( 'form_' . $token ), 'reject prefixed key' );
$admin = false;
ops_expect( ! SEO\bulk_resume_form( $token ), 'admin rights required' );
ops_expect( ! $business_writes, 'preview probes never write settings or metadata' );
echo "Operator workflows: $n passed\n";
