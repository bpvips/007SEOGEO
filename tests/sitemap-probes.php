<?php
/** Inspect XML and verify that rejected targets never enter the WordPress HTTP API. */
namespace LocalSearchSEO {
    function inspection_scope($url) { return true; } // Exercise the second, independent endpoint safety check.
}
namespace {
define('ABSPATH', __DIR__);
function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }
function add_action(...$args) {}
function remove_action(...$args) {}
class WP_Error {
    private $message;
    public function __construct($code, $message) { $this->message = $message; }
    public function get_error_message() { return $this->message; }
}
class WP_Http { public static function make_absolute_url($url, $base) { return $url; } }
function is_wp_error($value) { return $value instanceof WP_Error; }
function wp_remote_retrieve_response_code($response) { return $response['code']; }
function wp_remote_retrieve_header($response, $name) { return $response['headers'][$name] ?? ''; }
function wp_remote_retrieve_body($response) { return $response['body'] ?? ''; }
function wp_safe_remote_get($url, $args) {
    $GLOBALS['http'][] = [$url, $args];
    return $GLOBALS['fixtures'][$url] ?? new WP_Error('unexpected', 'unexpected request');
}
require ($argv[1] ?? __DIR__ . '/../local-search-seo') . '/includes/sitemap-inspection.php';

$ns = 'xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"';
$base = 'https://93.184.216.34'; // Transport is mocked, no request leaves this test.
$xml = static function ($kind, $entry, $urls) use ($ns) {
    $rows = '';
    foreach ($urls as $url) { $rows .= "<$entry><loc>$url</loc></$entry>"; }
    return "<$kind $ns>$rows</$kind>";
};
$leaf = $xml('urlset', 'url', [$base . '/article', $base . '/article', 'not-a-url', 'file:///tmp/test']);
$parse = LocalSearchSEO\sitemap_parse_xml($leaf);
$tests = [
    'urlset_counts' => ($parse['urls'] ?? []) === [$base . '/article'] && $parse['duplicates'] === 1 && $parse['invalid'] === 2,
    'empty_map' => (LocalSearchSEO\sitemap_parse_xml($xml('urlset', 'url', []))['urls'] ?? false) === [],
    'invalid_xml_and_html' => !LocalSearchSEO\sitemap_parse_xml('<urlset>') && !LocalSearchSEO\sitemap_parse_xml('<html/>'),
    'deny_dtd_and_nonprotocol_root' => !LocalSearchSEO\sitemap_parse_xml('<!DOCTYPE urlset>' . $leaf) && !LocalSearchSEO\sitemap_parse_xml('<urlset/>'),
];
$GLOBALS['http'] = [];
$budget = ['left' => 30, 'deadline' => microtime(true) + 10];
$unsafe = ['127.0.0.1', 'localhost', '10.0.0.8', '172.16.0.2', '192.168.0.2', '169.254.169.254', '100.100.100.200', '[::1]'];
foreach ($unsafe as $host) { LocalSearchSEO\sitemap_fetch('http://' . $host . '/sitemap.xml', $budget); }
$tests['private_targets_never_reach_http_api'] = !$GLOBALS['http'];
$GLOBALS['fixtures'] = [
    $base . '/start' => ['code' => 301, 'headers' => ['location' => $base . '/index']],
    $base . '/index' => ['code' => 200, 'body' => $xml('sitemapindex', 'sitemap', [$base . '/nested'])],
    $base . '/nested' => ['code' => 200, 'body' => $xml('sitemapindex', 'sitemap', [$base . '/leaf'])],
    $base . '/leaf' => ['code' => 200, 'body' => $leaf],
    $base . '/bad-target' => ['code' => 302, 'headers' => ['location' => 'http://169.254.169.254/sitemap.xml']],
    $base . '/html' => ['code' => 200, 'body' => '<html/>'],
    $base . '/redirect-html' => ['code' => 302, 'headers' => ['location' => $base . '/html']],
    $base . '/404' => ['code' => 404],
    $base . '/500' => ['code' => 500],
    $base . '/forbidden' => ['code' => 403],
    $base . '/timeout' => new WP_Error('timeout', 'timed out'),
    $base . '/oversize' => ['code' => 200, 'body' => str_repeat('x', 262145)],
    $base . '/cycle' => ['code' => 200, 'body' => $xml('sitemapindex', 'sitemap', [$base . '/cycle'])],
];
$check = LocalSearchSEO\sitemap_check_entry($base . '/start', $budget);
$tests['redirect_to_nested_sitemap'] = count($check['chain']) === 2 && $check['kind'] === 'sitemapindex' && $check['children'][$base . '/nested']['children'][$base . '/leaf']['entries'] === 1;
$before = count($GLOBALS['http']);
$bad = LocalSearchSEO\sitemap_check_entry($base . '/bad-target', $budget);
$tests['private_redirect_never_reaches_http_api'] = count($GLOBALS['http']) === $before + 1 && count($bad['chain']) === 1 && $bad['status'] === '未确认';
$tests['redirect_to_html'] = LocalSearchSEO\sitemap_check_entry($base . '/redirect-html', $budget)['status'] === '内容无效';
$tests['html_invalid'] = LocalSearchSEO\sitemap_check_entry($base . '/html', $budget)['status'] === '内容无效';
$tests['confirmed_http_errors'] = LocalSearchSEO\sitemap_check_entry($base . '/404', $budget)['status'] === '不可用' && LocalSearchSEO\sitemap_check_entry($base . '/500', $budget)['status'] === '不可用';
$tests['permissions_and_timeout_unverified'] = LocalSearchSEO\sitemap_check_entry($base . '/forbidden', $budget)['status'] === '未确认' && LocalSearchSEO\sitemap_check_entry($base . '/timeout', $budget)['status'] === '未确认';
$tests['oversized_body_unverified'] = LocalSearchSEO\sitemap_check_entry($base . '/oversize', $budget)['status'] === '未确认';
$before = count($GLOBALS['http']);
$cycle = LocalSearchSEO\sitemap_check_entry($base . '/cycle', $budget);
$tests['sitemap_cycle_never_fetches_twice'] = count($GLOBALS['http']) === $before + 1 && $cycle['children'][$base . '/cycle']['status'] === '未确认';
$withMarker = LocalSearchSEO\sitemap_parse_xml($leaf . '<!-- XML Sitemap generated by Yoast SEO -->');
$tests['verified_xml_marker_and_duplicate_positions'] = $withMarker['publisher'] === 'Yoast SEO'
    && $withMarker['locations'][$base . '/article'] === ['count' => 2, 'positions' => [1, 2]];
$GLOBALS['fixtures'][$base . '/other'] = ['code' => 200, 'body' => $xml('urlset', 'url', [$base . '/article'])];
$inventory = [];
$budget = ['left' => 15, 'deadline' => microtime(true) + 10];
LocalSearchSEO\sitemap_check_entry($base . '/start', $budget, 0, [], null, $inventory);
LocalSearchSEO\sitemap_check_entry($base . '/leaf', $budget, 0, [], null, $inventory);
$tests['redirect_alias_is_not_cross_document_duplication'] = !LocalSearchSEO\sitemap_cross_occurrences($inventory);
LocalSearchSEO\sitemap_check_entry($base . '/other', $budget, 0, [], null, $inventory);
$cross = LocalSearchSEO\sitemap_cross_occurrences($inventory);
$tests['cross_document_positions_preserve_both_sources'] = count($cross) === 1 && $cross[0]['url'] === $base . '/article'
    && $cross[0]['origins'][$base . '/leaf']['positions'] === [1, 2]
    && $cross[0]['origins'][$base . '/other']['positions'] === [1];
$index = LocalSearchSEO\sitemap_parse_xml($xml('sitemapindex', 'sitemap', [$base . '/leaf', $base . '/leaf']));
$tests['sitemap_index_has_repeated_child_with_both_positions'] = $index['duplicates'] === 1
    && count($index['urls']) === 1 && $index['locations'][$base . '/leaf']['positions'] === [1, 2];
$tests['request_scope_and_limits'] = !array_filter($GLOBALS['http'], static function ($request) { $args = $request[1]; return $args['redirection'] !== 0 || $args['timeout'] > 3 || $args['limit_response_size'] !== 262145 || $args['cookies']; });
$sources = [
    'core'=>['name'=>'WordPress', 'url'=>$base.'/wp-sitemap.xml', 'enabled'=>true],
    'alias'=>['name'=>'Alias', 'url'=>$base.'/sitemap.xml', 'enabled'=>null],
];
[$primary, $groups] = LocalSearchSEO\sitemap_overview($sources);
$tests['configured_is_not_verified'] = $primary === $sources['core']['url']
    && LocalSearchSEO\sitemap_result_label($groups[$primary]['result'] ?? []) === '尚未检测';
$sources['core']['enabled'] = false;
$sources['alias']['result'] = ['status'=>'不可用','note'=>'HTTP 404'];
$tests['optional_alias_failure_does_not_choose_primary'] = LocalSearchSEO\sitemap_overview($sources)[0] === '';
$sources['yoast'] = ['name'=>'Yoast SEO','url'=>$base.'/sitemap_index.xml','enabled'=>true,'result'=>['status'=>'可用','entries'=>4]];
$sources['rank'] = array_replace($sources['yoast'], ['name'=>'Rank Math','enabled'=>false]);
[$primary, $groups] = LocalSearchSEO\sitemap_overview($sources);
$tests['shared_vendor_url_one_verified_entry'] = $primary === $sources['yoast']['url']
    && $groups[$primary]['names'] === ['Yoast SEO','Rank Math'] && count($groups)===3
    && LocalSearchSEO\sitemap_result_label($groups[$primary]['result']) === '实测可访问';
$tests['empty_and_inconclusive_are_distinct'] = LocalSearchSEO\sitemap_result_label(['status'=>'可用','entries'=>0]) === '地图为空'
    && LocalSearchSEO\sitemap_result_label(['status'=>'未确认']) === '暂时无法验证';
// The settings screen also builds hidden tabs. Merely rendering it must not scan any subtype.
require ($argv[1] ?? __DIR__ . '/../local-search-seo') . '/includes/output.php';
require ($argv[1] ?? __DIR__ . '/../local-search-seo') . '/includes/sitemap.php';
function wp_sitemaps_get_server() { return $GLOBALS['server']; }
function get_current_user_id() { return 7; }
function get_transient($key) { return $GLOBALS['reports'][$key] ?? false; }
function get_option($key, $default=false) { return $GLOBALS['options'][$key] ?? $default; }
function home_url($path) { return $GLOBALS['base'].$path; }
function admin_url($path) { return home_url('/wp-admin/'.$path); }
function esc_url($url) { return $url; }
function esc_html($text) { return $text; }
function esc_attr($text) { return $text; }
function wp_kses($text, $tags) { return $text; }
function wp_kses_post($text) { return $text; }
function workspace_status($label) { return $label; }
function ui_icon($name) { return ''; }
function ui_icon_elements() { return []; }
function wp_nonce_field($name) {}
function number_format_i18n($n) { return (string)$n; }
function render_sitemap_link($name, $url) { echo $name, ' ', $url; }
function settings_html() {
    ob_start();
    LocalSearchSEO\render_sitemap_inspection();
    return ob_get_clean();
}
$server = new class {
    public $index, $registry, $counts=0;
    function __construct() { $this->index=$this->registry=$this; }
    function get_index_url() { return home_url('/wp-sitemap.xml'); }
    function sitemaps_enabled() { return true; }
    function get_provider($type) { return $this; }
    function get_object_subtypes() { return ['post'=>true,'page'=>true]; }
    function get_max_num_pages($type) { ++$this->counts; return $type==='post'?3:0; }
    function get_sitemap_url($type, $page) { return home_url("/wp-sitemap-$type-$page.xml"); }
};
$before=count($GLOBALS['http']);
$html=settings_html();
$tests['settings_only_reads_core_index'] = $server->counts===0 && strpos($html,$server->get_index_url())!==false;
$links=LocalSearchSEO\sitemap_links();
$reports['llq_sitemap_7']=['sources'=>LocalSearchSEO\sitemap_inspection_sources(),'children'=>$links['children']];
$html=settings_html();
$tests['settings_reuses_inspected_types_and_page_count'] = $server->counts===2 && count($links['children'])===1
    && strpos($html,'wp-sitemap-post-1.xml')!==false && strpos($html,'共 3 页')!==false;
$options['llq_map_exclusions']=['types'=>['post']];
$html=settings_html();
$tests['stale_subtypes_hidden_without_recount'] = $server->counts===2 && strpos($html,'wp-sitemap-post-1.xml')===false && count($GLOBALS['http'])===$before;

// Exercise ID pagination, local cache release and third-party cache isolation.
function meta_key($key) { return '_test_'.$key; }
function wp_using_ext_object_cache() { return $GLOBALS['external']; }
function get_posts($args) {
    $GLOBALS['queries'][]=$args;
    return array_slice(range(1,257),($args['paged']-1)*$args['posts_per_page'],$args['posts_per_page']);
}
function wp_cache_get_multiple($ids,$group) {
    $values=[];
    foreach ($ids as $id) { $values[$id]=$GLOBALS['runtime'][$group][$id] ?? false; }
    return $values;
}
function wp_cache_delete_multiple($ids,$group) {
    if (wp_using_ext_object_cache()) { throw new RuntimeException('Shared cache eviction'); }
    foreach ($ids as $id) { unset($GLOBALS['runtime'][$group][$id]); }
}
function _prime_post_caches($ids,$terms,$meta) {
    if ($meta) { throw new RuntimeException('Unexpected meta hydration'); }
    $GLOBALS['runtime']['posts']+=array_fill_keys($ids,true);
}
function update_postmeta_cache($ids) {
    $GLOBALS['runtime']['post_meta']+=array_fill_keys($ids,true);
    $GLOBALS['peak']=max($GLOBALS['peak'],count($GLOBALS['runtime']['post_meta']));
}
$external=false;
$peak=0;
$runtime=['posts'=>[3=>'warm'],'post_meta'=>[2=>'warm']];
$prior=$runtime;
$selected=LocalSearchSEO\sitemap_metadata_exclusions('post',['key'=>meta_key('canonical')],static function($id){
    return isset($GLOBALS['runtime']['posts'][$id],$GLOBALS['runtime']['post_meta'][$id]) && in_array($id,[2,3,251,257],true);
});
$tests['bounded_hydration_preserves_existing_cache_and_page_boundary'] = $selected===[2,3,251,257] && $runtime===$prior
    && $peak<=17 && count($queries)===2 && $queries[0]['fields']==='ids' && !$queries[0]['update_post_meta_cache'];
$external=true;
$selected=LocalSearchSEO\sitemap_metadata_exclusions('post',['key'=>meta_key('noindex')],static function($id){return $id===257;});
$tests['shared_cache_not_evicted_or_primed_with_unneeded_posts'] = $selected===[257] && $runtime['posts']===$prior['posts'] && count($runtime['post_meta'])===257;
echo json_encode($tests, JSON_PRETTY_PRINT) . PHP_EOL;
exit(in_array(false, $tests, true) ? 1 : 0);
}
