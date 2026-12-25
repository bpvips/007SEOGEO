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
echo json_encode($tests, JSON_PRETTY_PRINT) . PHP_EOL;
exit(in_array(false, $tests, true) ? 1 : 0);
}
