<?php
/** Standalone behavioral probes for the real report and JSON-LD parser. */
declare(strict_types=1);

namespace LocalSearchSEO {
    function excerpt_text($text) { return trim(strip_tags($text)); }
    function route_public_post($id) { return $id > 0; }
    function gethostbynamel($host) { return $GLOBALS['dns'][$host] ?? ['93.184.216.34']; }
}

namespace {
define('ABSPATH', __DIR__ . '/');
define('PLUGIN_NAME', 'Local SEO test');
define('HOUR_IN_SECONDS', 3600);
define('DAY_IN_SECONDS', 86400);
define('MB_IN_BYTES',1048576);

function esc_html__($value,$domain) { return esc_html($value); }
function esc_html_e($value,$domain) { echo esc_html($value); }
function __($value, $domain) { return $value; }
function has_filter($hook) { return isset($GLOBALS['filters'][$hook]); }
function get_locale() { return 'zh_CN'; }
function current_user_can($permission) { return ($permission === 'manage_options' || (!empty($GLOBALS['archive_editor']) && in_array($permission,['edit_posts','edit_term'],true))) && $GLOBALS['admin']; }
function checked($value, $expected, $display = true) {
    $attribute = (string)$value === (string)$expected ? 'checked="checked"' : '';
    if ($display) { echo $attribute; }
    return $attribute;
}
function admin_url($path) { return 'https://example.test/wp-admin/' . $path; }
function add_query_arg(array $args, string $url) {
    return $args ? $url . (strpos($url, '?') === false ? '?' : '&') . http_build_query($args) : $url;
}
function home_url($path) { return 'https://example.test' . $path; }
function get_permalink($id) { return home_url('/page-' . $id . '/'); }
function get_current_user_id() { return 1; }
function get_current_blog_id() { return 1; }
function get_user_meta($uid,$key,$single) {return $GLOBALS['evidence'][$uid][$key]??[];}
function update_user_meta($uid,$key,$value) {$GLOBALS['evidence'][$uid][$key]=$value;}
function get_post_types() { return ['post'=>'post','page'=>'page']; }
function is_post_type_viewable($type) { return true; }
function get_posts($args) { return []; }
function wp_create_nonce($action) { return 'probe'; }
function get_transient($key) {
    if (array_key_exists($key, $GLOBALS['samples'] ?? [])) { return $GLOBALS['samples'][$key]; }
    if (strpos($key, 'llq_inspection_status_')===0) return false;
    $stored = $GLOBALS['report'];
    return is_array($stored) && isset($stored['expires']) && $stored['expires'] < time() ? false : $stored;
}
function get_option($key, $default = false) { return $key === 'llq_output_settings' ? $GLOBALS['settings'] : ($GLOBALS['options'][$key] ?? $default); }
function get_post_meta($id, $key, $single) { return $GLOBALS['meta'][$id][$key] ?? ''; }
function update_option($key, $value, $autoload = null) {
    $GLOBALS['business_writes'][] = $key;
    $GLOBALS['options'][$key] = $value;
    return true;
}
function update_post_meta($id, $key, $value) {
    $GLOBALS['business_writes'][] = $key;
    $GLOBALS['meta'][$id][$key] = $value;
}
function set_transient($key, $value, $expiration) { $GLOBALS['samples'][$key] = $value; return true; }
function get_bloginfo($key, $filter = 'raw') { return 'Fixture site'; }
function get_post_type($id) { return $GLOBALS['post_types'][$id] ?? 'post'; }
function get_post_type_object($type) { return $GLOBALS['post_type_objects'][$type] ?? null; }
function is_protected_meta($key, $type) { return $key[0]==='_' || $key==='private_key'; }
class WP_Http {
    public static function make_absolute_url($url, $base) {
        if (preg_match('~^https?://~', $url)) { return $url; }
        return $url[0] === '#' ? $base . $url : home_url($url);
    }
}
function get_post($id) { return null; }
function get_post_field($field, $id, $context) { return 'Fixture article'; }
function get_post_status($id) { return 'publish'; }
function wp_json_encode($value, $flags) { return json_encode($value, $flags); }
function add_action(...$args) {}
function remove_action(...$args) {}
function wp_html_excerpt($text, $count, $more) { return mb_substr(strip_tags($text), 0, $count); }
function sanitize_textarea_field($text) { return trim(strip_tags($text)); }
function url_to_postid($url) { return 0; }
function attachment_url_to_postid($url) { return 0; }
function sanitize_text_field($text) { return trim(strip_tags($text)); }
function get_edit_post_link($id, $context) { return admin_url('post.php?post=' . $id . '&action=edit'); }
class WP_Error {
    private $message;
    public function __construct($code, $message) { $this->message = $message; }
    public function get_error_message() { return $this->message; }
}
function wp_safe_remote_get($url, $args) {
    $GLOBALS['transport_calls'][] = [$url, $args];
    if (isset($GLOBALS['archive_transport'])) return $GLOBALS['archive_transport']($url,$args);
    if (isset($GLOBALS['mobile_fixture'][$url]) && strpos($args['user-agent']??'', 'Mobile')!==false) return $GLOBALS['mobile_fixture'][$url];
    if (isset($GLOBALS['http_fixture'][$url])) { return $GLOBALS['http_fixture'][$url]; }
    return ['body' => $GLOBALS['public_pages'][$url], 'headers' => ['content-type' => 'text/html', 'cache-control' => 'no-store']];
}
function is_wp_error($value) { return $value instanceof WP_Error; }
function wp_remote_retrieve_response_code($response) { return $response['status'] ?? 200; }
function wp_remote_retrieve_body($response) { return $response['body']; }
function wp_remote_retrieve_header($response, $name) { return $response['headers'][$name] ?? ''; }
function apply_filters($name, $value, ...$args) { return ($GLOBALS['filters'][$name] ?? static function ($v) { return $v; })($value, ...$args); }
function wp_nonce_field($action) { echo '<input name="test_nonce" value="' . esc_attr($action) . '">'; }
function submit_button($text, ...$args) { echo '<button>' . esc_html($text) . '</button>'; }
function wp_date($format, $time) { return gmdate($format, $time); }
function number_format_i18n($n) { return (string) $n; }
// The standalone probe has no WordPress runtime. Reject unexpected tags instead of masking unsafe output.
function wp_kses($text,$tags) {
    if (preg_match('/<\s*(?:script|iframe|style)\b|\son\w+\s*=|javascript:/i',$text)) { throw new RuntimeException('Unsafe UI markup'); }
    if (preg_match_all('/<\/?([a-z0-9]+)\b/i',$text,$m) && array_diff($m[1],array_keys($tags))) { throw new RuntimeException('Unexpected markup'); }
    return $text;
}
function wp_kses_post($text) { return wp_kses($text,array_fill_keys(['span','a','li','b','strong','small'],true)); }
function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function esc_attr($text) { return esc_html($text); }
function esc_url($text) { return esc_attr($text); }
function wp_unslash($text) { return $text; }
function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }
function is_multisite() { return false; }
function trailingslashit($path) { return rtrim($path, '/\\') . '/'; }
function untrailingslashit($path) { return rtrim($path, '/\\'); }
function is_singular() { return !empty($GLOBALS['singular_id']); }
function get_queried_object_id() { return $GLOBALS['singular_id'] ?? 0; }
function has_action($tag, $callback) { return $GLOBALS['core_canonical_priority'] ?? false; }
function wp_get_canonical_url($id) { return $GLOBALS['core_canonical_url'] ?? false; }
function esc_url_raw($url, $protocols) { return filter_var($url, FILTER_VALIDATE_URL) ?: ''; }
if (!function_exists('mb_substr')) {
    function mb_substr($s, $start, $length = null, $encoding = null) { return iconv_substr($s, $start, $length ?? strlen($s), $encoding ?? 'UTF-8'); }
}

set_error_handler(static function ($severity, $message, $file, $line) {
    if (error_reporting() & $severity) {
        throw new ErrorException($message, 0, $severity, $file, $line);
    }
    return false;
}, E_WARNING | E_NOTICE);

$root = $argv[1] ?? __DIR__ . '/../local-search-seo';
require_once $root.'/includes/audit.php';
require_once $root.'/includes/share-cards.php';
foreach (['incoming', 'modules/taxonomies', 'core/entities', 'core/profile-admin', 'metadata', 'schema-fields', 'output', 'output-status', 'content-checks', 'maintenance-admin', 'inspection', 'geo-compose', 'admin', 'overview'] as $dependency) {
    require $root . '/includes/' . $dependency . '.php';
}

if (in_array('--comparison1201', $argv, true)) {
    require __DIR__ . '/comparison1201-probes.php';
    exit;
}

if (in_array('--operations200', $argv, true)) {
    require __DIR__ . '/operations200-probes.php';
    exit;
}

if (in_array('--geo200', $argv, true)) {
    require __DIR__ . '/geo200-probes.php';
    exit;
}

if (in_array('--comparison', $argv, true)) {
    require __DIR__ . '/comparison118-probes.php';
    exit;
}

if (in_array('--render-evidence', $argv, true)) {
    require __DIR__ . '/render-evidence-probes.php';
    exit;
}

if (in_array('--archive-workflow', $argv, true)) {
    require __DIR__ . '/archive-workflow.php';
    exit;
}

function render($report, bool $admin = true): string {
    $GLOBALS['admin'] = $admin;
    $GLOBALS['report'] = $report;
    $GLOBALS['settings'] = [];
    $GLOBALS['meta'] = [];
    ob_start();
    try {
        LocalSearchSEO\render_inspection();
        return ob_get_contents();
    } finally {
        ob_end_clean();
    }
}

function contains(string $needle, string $html): bool {
    return strpos($html, $needle) !== false;
}

$row = [
    'id' => 0, 'time' => 1765000000, 'status' => '已验证', 'note' => 'Sample',
    'chain' => ['https://example.test/'], 'errors' => [], 'preview' => ['title' => 'Preview'],
    'fields' => ['title' => [['owner' => 'fixture', 'value' => '<b>Public title</b>']]],
];
$bad = array_merge($row, ['chain' => 42, 'errors' => 'bad', 'geo' => false, 'fields' => ['title' => [false, ['owner' => [], 'value' => false]]]]);
$empty = static function ($value) {
    $html = render($value);
    return contains('运行公开页面复检', $html) && contains('暂无复检报告', $html) && !contains(' · #', $html);
};
$replay = [
    'old_and_new_observations_distinguish_access' => static function () {
        $cases=[
          'skipped'=>['fresh'=>false,'url'=>''],
          'failed'=>['fresh'=>false,'url'=>'https://example.test/failure/','code'=>200],
          'uncertain'=>['fresh'=>false,'title'=>['count'=>0]],
          'verified'=>['status'=>'已验证','observed_html'=>true],
          'stale'=>['status'=>'已验证','needs_recheck'=>true],
          'unknown'=>['status'=>'未验证'],
        ];
        foreach ($cases as $expected=>$sample) if (LocalSearchSEO\public_read_state($sample)!==$expected) return false;
        return true;
    },
    'optional_fields_and_empty_alt_do_not_block' => static function () {
        $base=['title'=>['count'=>1],'fresh'=>true,'images'=>['empty'=>3]];
        $extras=['review'=>['facts'=>'SKU','sharing'=>'X Card']];
        return LocalSearchSEO\coverage_priority($base)==='passed'
            && LocalSearchSEO\coverage_priority($base+$extras)==='optional'
            && LocalSearchSEO\coverage_priority($base+$extras+['groups'=>['title'=>false]])==='review'
            && LocalSearchSEO\coverage_priority($base+$extras+['errors'=>['robots 索引指令冲突（googlebot）']])==='action'
            && LocalSearchSEO\coverage_priority(['noindex'=>true]+$base)==='info';
    },
    'unknown_freshness_does_not_prove_success_or_conflict' => static function () {
        $unconfirmed=['title'=>['count'=>1],'fresh'=>false];
        return LocalSearchSEO\coverage_priority($unconfirmed)==='info'
            && LocalSearchSEO\coverage_priority($unconfirmed+['errors'=>['Canonical 指向冲突']])==='review'
            && LocalSearchSEO\coverage_priority(['url'=>'https://example.test/','fresh'=>false])==='retry';
    },
    'cached_html_keeps_stored_light_separate' => static function () {
        require_once $GLOBALS['root'].'/includes/audit-screen.php';
        require_once $GLOBALS['root'].'/includes/item-status.php';
        $GLOBALS['admin']=true;
        $GLOBALS['settings']=[];
        $state=['stale'=>false,'pending'=>0];
        $sample=['id'=>22,'status'=>'未验证','observed_html'=>true,'standard'=>true,'chain'=>[get_permalink(22)],'audit_only'=>true];
        foreach ([['passed','good',[]],['advice','advice',['headings']],['review','review',['duplicate']],['action','urgent',['conflict']]] as [$status,$tone,$issues]) {
            $report=[22=>['id'=>22,'issues'=>$issues,'reason'=>'','checked'=>100]];
            $rows=LocalSearchSEO\audit_screen_rows($report,[$sample],$state);
            $light=LocalSearchSEO\item_status_result(22,$state,$rows);
            if ($rows[22]['status']!==$status || $light[0]!==$tone || strpos(implode(' ',$light[2]),'缓存时效未验证')===false) return false;
            if ('passed'===$status && '站内通过'!==$light[1]) return false;
        }
        $sample['needs_recheck']=true;
        $report[22]['issues']=[];
        return LocalSearchSEO\audit_screen_rows($report,[$sample],$state)[22]['status']==='unknown';
    },
    'missing' => static function () use ($empty) { return $empty(false); },
    'expired' => static function () use ($empty, $row) { return $empty(['expires' => time() - 30, $row]); },
    'wrong_top_level' => static function () use ($empty) { return $empty('bad') && $empty([]); },
    'all_malformed' => static function () use ($empty) { return $empty([false, 8, 'bad', ['id' => 0, 'time' => []]]); },
    'mixed_report' => static function () use ($row) {
        $html = render([false, $row, 'bad']);
        return contains('Public title', $html) && substr_count($html, ' · #') === 1;
    },
    'unknown_sample' => static function () use ($row) {
        $html = render([array_merge($row, ['status' => '未验证', 'note' => 'timeout', 'fields' => []])]);
        return contains('timeout', $html) && contains('没有可用的 HTML', $html);
    },
    'nested_and_batch' => static function () use ($row, $bad) {
        return contains('记录不完整', render([$bad])) && substr_count(render([$row, $row, $row]), 'Public title') === 3;
    },
    'escaping_and_permissions' => static function () use ($row) {
        $html = render([$row]); return contains('&lt;b&gt;Public title&lt;/b&gt;', $html) && !contains('<b>Public title</b>', $html) && render([$row], false) === '';
    },
];

$contracts = [
    'inspection_comparison_keeps_observations_distinct_from_site_expectations' => static function () {
        $owner = 'Fixture SEO';
        $item = [
            'id'=>12, 'standard'=>true, 'status'=>'已验证', 'chain'=>[get_permalink(12)],
            'owners'=>['title'=>'local','description'=>'Yoast SEO','canonical'=>'local','robots'=>'local'],
            'preview'=>['title'=>"Example\u{00A0}title",'description'=>'Local description','canonical'=>get_permalink(12),'robots'=>'未设置 noindex'],
            'fields'=>['title'=>[['value'=>'Example title','owner'=>$owner]], 'description'=>[['value'=>'Actual description','owner'=>$owner]],
                'canonical'=>[['value'=>'/page-12/','owner'=>$owner]],'robots'=>[],'X-Robots-Tag'=>[],'Open Graph'=>[]],
        ];
        $result = LocalSearchSEO\inspection_comparison($item);
        $uncertain = LocalSearchSEO\inspection_comparison(array_replace($item, ['status'=>'未验证']));
        return $result['title']['state']==='一致' && $result['canonical']['state']==='一致'
            && $result['description']['state']==='待核对' && $result['robots']['state']==='一致'
            && $result['Open Graph']['state']==='未发现' && $uncertain['title']['state']==='未验证';
    },
    'inspection_robots_considers_headers_without_equating_single_crawler_with_general_noindex' => static function () {
        $entry = static function ($v) { return ['value'=>$v,'owner'=>'HTTP']; };
        $sample = ['id'=>12,'status'=>'已验证','owners'=>['robots'=>'local'],'fields'=>['X-Robots-Tag'=>[$entry('googlebot: noindex')]]];
        $scoped=LocalSearchSEO\inspection_field_conclusion('robots','noindex',[], $sample, []);
        $sample['fields']['X-Robots-Tag']=[$entry('noindex')];
        $conflict=LocalSearchSEO\inspection_field_conclusion('robots','未设置 noindex',[], $sample, []);
        $match=LocalSearchSEO\inspection_field_conclusion('robots','noindex',[], $sample, []);
        return $scoped['state']==='待核对' && $conflict['state']==='待处理' && $match['state']==='一致';
    },
    'inspection_structured_output_compares_owned_graph_only_and_explains_expected_suppression' => static function () {
        $sample = ['id'=>12,'status'=>'已验证','owners'=>['schema'=>'local','canonical'=>'local'],'chain'=>[get_permalink(12)],
            'preview'=>['canonical'=>get_permalink(12)]];
        $expect='{"@type":"WebPage","name":"Example"}';
        $rows=[['owner'=>PLUGIN_NAME,'value'=>'{"name":"Example","@type":"WebPage"}'],['owner'=>'Store','value'=>'{"@type":"Product"}']];
        $match=LocalSearchSEO\inspection_field_conclusion('schema',$expect,$rows,$sample,[]);
        $sample['preview']['canonical']=get_permalink(8);
        $suppressed=LocalSearchSEO\inspection_field_conclusion('schema',$expect,[],$sample,[]);
        $archive=LocalSearchSEO\inspection_field_conclusion('title','',[$rows[0]],array_replace($sample,['standard'=>false]),[]);
        return $match['state']==='一致' && $suppressed['state']==='无需输出' && $archive['state']==='已观测';
    },
    'per_field_ownership' => static function () {
        $GLOBALS['settings'] = ['external' => ['schema']];
        $GLOBALS['meta'] = [12 => ['_llq_foreign_output' => ['dateUpdate']]];
        return !LocalSearchSEO\owns_output('schema', 0) && LocalSearchSEO\owns_output('dateUpdate', 0)
            && !LocalSearchSEO\owns_output('dateUpdate', 12) && LocalSearchSEO\owns_output('title', 12);
    },
    'verified_empty_sample_and_scope' => static function () {
        $settings = ['schema' => true, 'date' => true, 'external' => ['schema', 'dateUpdate']];
        $item = [
            'id' => 23, 'status' => '已验证', 'standard' => true, 'chain' => [get_permalink(23)],
            'config_signature' => LocalSearchSEO\output_settings_signature($settings),
            'preview' => ['schema' => 'graph', 'dateUpdate' => 'date'],
            'fields' => ['schema' => [], 'dateUpdate' => [['value' => 'already present']]],
        ];
        $choices = LocalSearchSEO\output_restore_candidates([$item], $settings);
        $cached = array_replace($item, ['status' => '未验证']);
        return array_keys($choices) === ['schema']
            && !LocalSearchSEO\output_restore_candidates([$cached], $settings)
            && !LocalSearchSEO\output_restore_candidates([$item], $settings + ['organization' => 'new'])
            && LocalSearchSEO\inspection_scope('https://example.test/page-23/')
            && !LocalSearchSEO\inspection_scope('https://other.example/page-23/')
            && !LocalSearchSEO\inspection_scope('https://example.test/wp-login.php');
    },
    'invalid_restore_evidence' => static function () {
        $settings = ['schema' => true, 'external' => ['schema']];
        $item = [
            'id' => 23, 'status' => '已验证', 'standard' => true, 'chain' => [get_permalink(23)],
            'config_signature' => LocalSearchSEO\output_settings_signature($settings),
            'preview' => ['schema' => 'graph'], 'fields' => ['schema' => []],
        ];
        $wrongType = array_replace($item, ['standard' => 'false']);
        $wrongPreview = array_replace($item, ['preview' => ['schema' => ['graph']]]);
        $wrongContainer = array_replace($item, ['fields' => (object) ['schema' => []]]);
        $otherHasOutput = array_replace($item, ['preview' => null, 'fields' => ['schema' => [['value' => 'already present']]]]);
        return !LocalSearchSEO\output_restore_candidates([$wrongType], $settings)
            && !LocalSearchSEO\output_restore_candidates([$wrongPreview], $settings)
            && !LocalSearchSEO\output_restore_candidates([$wrongContainer], $settings)
            && !LocalSearchSEO\output_restore_candidates([$item, $otherHasOutput], $settings);
    },
    'latest_failed_title_is_not_replaced' => static function () use ($row) {
        $older = array_replace($row, ['id' => 23, 'chain' => [get_permalink(23)]]);
        $latest = array_replace($older, ['time' => $older['time'] + 10, 'status' => '未验证', 'fields' => [], 'note' => 'timeout']);
        $GLOBALS['samples'] = ['llq_title_sample_1_23' => $latest, 'llq_inspection_1' => [$older]];
        try {
            return LocalSearchSEO\inspection_title_sample(23) === $latest;
        } finally {
            unset($GLOBALS['samples']);
        }
    },
    'object_fields_are_unknown' => static function () use ($row) {
        $object = array_replace($row, ['fields' => (object) ['title' => []]]);
        return contains('没有可用的 HTML', render([$object]));
    },
    'schema_independent_graphs' => static function () {
        $markup = '<script type="application/ld+json">{"@type":"Product","@id":"https://example.test/#p"}</script>'
            . '<script type="application/ld+json">{"@type":"WebPage","@id":"https://example.test/#page"}</script>';
        [$fields, $errors] = LocalSearchSEO\inspection_parse($markup, ['x-robots-tag' => []], home_url('/'));
        return count($fields['schema']) === 2 && !$errors;
    },
    'schema_duplicate_and_invalid_json' => static function () {
        $entity = '<script type="application/ld+json">{"@type":"Organization","@id":"https://example.test/#org"}</script>';
        [$fields, $errors] = LocalSearchSEO\inspection_parse($entity . $entity . '<script type="application/ld+json">{invalid}</script>', ['x-robots-tag' => []]);
        return count($fields['schema']) === 3 && count($errors) === 2 && contains('重复声明', implode(' ', $errors)) && contains('解析失败', implode(' ', $errors));
    },
    'offer_inputs' => static function () {
        return LocalSearchSEO\schema_meta_clean('schema_price', '0') === '0'
            && LocalSearchSEO\schema_meta_clean('schema_price', '-1') === ''
            && LocalSearchSEO\schema_meta_clean('schema_currency', 'usd') === 'USD'
            && LocalSearchSEO\schema_meta_clean('schema_currency', 'ZZZ') === '';
    },
    'product_public_modes' => static function () {
        require_once $GLOBALS['root'] . '/includes/schema.php';
        $id = 12;
        $GLOBALS['meta'] = [$id => [
            '_local_search_seo_schema_model' => 'P-100',
            '_local_search_seo_schema_price' => '99.00',
            '_local_search_seo_schema_currency' => 'USD',
        ]];
        $post = (object) ['ID' => $id, 'post_type' => 'page', 'post_excerpt' => 'Irrigation pump', 'post_content' => 'Pump P-100. USD 99.00.'];
        $inquiry = LocalSearchSEO\schema_product_node($post, get_permalink($id), 'Pump P-100', [], []);
        $GLOBALS['meta'][$id]['_local_search_seo_schema_offer_mode'] = 'sale';
        $sale = LocalSearchSEO\schema_product_node($post, get_permalink($id), 'Pump P-100', [], []);
        return ($inquiry['model'] ?? '') === 'P-100' && !isset($inquiry['offers']) && ($sale['offers']['price'] ?? '') === '99.00';
    },
    'inspection_keeps_output_ownership' => static function () {
        require_once $GLOBALS['root'] . '/includes/frontend.php';
        require_once $GLOBALS['root'] . '/includes/schema.php';
        $GLOBALS['settings'] = ['schema' => true, 'external' => ['keywords']];
        $GLOBALS['options'] = ['show_on_front' => 'posts', 'blog_public' => 1, 'llq_foreign_home' => ['dateUpdate']];
        $GLOBALS['meta'] = [12 => ['_local_search_seo_title' => 'Saved title'], 13 => ['_llq_foreign_output' => ['canonical']]];
        $GLOBALS['samples'] = $GLOBALS['business_writes'] = [];
        $conflict = static function ($url) {
            $entity = ['@type' => 'WebPage', '@id' => $url . '#webpage'];
            return '<html><head><title>Public title</title>'
                . '<meta name="description" data-llq-output="description" content="Local description">'
                . '<meta name="description" content="Theme description">'
                . '<script type="application/ld+json" data-llq-output="schema">' . json_encode($entity) . '</script>'
                . '<script type="application/ld+json">' . json_encode($entity) . '</script></head></html>';
        };
        $GLOBALS['public_pages'] = [
            home_url('/') => $conflict(home_url('/')),
            get_permalink(12) => $conflict(get_permalink(12)),
            get_permalink(13) => '<html><head><title>Previous delegation</title></head></html>',
        ];
        $snapshot = static function () {
            $owners = [];
            foreach ([0, 12, 13] as $id) {
                foreach (LocalSearchSEO\output_fields() as $field) {
                    $owners[$id][$field] = LocalSearchSEO\output_owner($field, $id);
                }
            }
            return [$owners, $GLOBALS['settings'], $GLOBALS['options'], $GLOBALS['meta']];
        };
        $before = $snapshot();
        for ($run = 0; $run < 2; $run++) {
            $report = LocalSearchSEO\inspection_collect(['0', '12', '13']);
            LocalSearchSEO\inspection_save_report($report);
            if (array_column($report, 'status') !== ['已验证', '已验证', '已验证']
                || !in_array('重复 description', $report[1]['errors'], true)
                || !contains('JSON-LD 重复声明实体', implode(' ', $report[1]['errors']))) {
                return false;
            }
        }
        return $snapshot() === $before && !$GLOBALS['business_writes']
            && LocalSearchSEO\output_recent_report() === $report
            && (LocalSearchSEO\inspection_title_sample(12)['fields']['title'][0]['value'] ?? '') === 'Public title';
    },
    'static_home_aliases_produce_one_public_observation' => static function () {
        $old=$GLOBALS['options'];
        $GLOBALS['options']['show_on_front']='page';
        $GLOBALS['options']['page_on_front']=12;
        try {
            foreach ([['0','12','13'],['12','0','13']] as $ids) {
                $report=LocalSearchSEO\inspection_collect($ids);
                if (array_column($report,'id') !== [12,13] || $report[0]['requested_ids'] !== $ids[0]) { return false; }
            }
            return true;
        } finally { $GLOBALS['options']=$old; }
    },
    'local_index_rules_require_ownership' => static function () {
        $id = 12;
        $GLOBALS['settings'] = [];
        $GLOBALS['meta'] = [$id => ['_local_search_seo_noindex' => '1', '_local_search_seo_canonical' => get_permalink(13)]];
        if (!LocalSearchSEO\has_local_noindex($id) || !LocalSearchSEO\has_local_alternate_canonical($id, get_permalink($id))) {
            return false;
        }
        $GLOBALS['settings'] = ['external' => ['robots', 'canonical']];
        if (LocalSearchSEO\has_local_noindex($id) || LocalSearchSEO\has_local_alternate_canonical($id, get_permalink($id))) {
            return false;
        }
        $GLOBALS['settings'] = [];
        $GLOBALS['filters']['llq_seo_output_owner'] = static function () { return 'external'; };
        try {
            if (LocalSearchSEO\has_local_noindex($id) || LocalSearchSEO\has_local_alternate_canonical($id, get_permalink($id))) {
                return false;
            }
        } finally {
            unset($GLOBALS['filters']['llq_seo_output_owner']);
        }
        foreach (['', '0', 0, false, null] as $legacy) {
            $GLOBALS['meta'][$id]['_local_search_seo_noindex'] = $legacy;
            if (LocalSearchSEO\has_local_noindex($id)) { return false; }
        }
        unset($GLOBALS['meta'][$id]['_local_search_seo_noindex']);
        $GLOBALS['meta'][$id]['_local_search_seo_canonical'] = 'https://outside.test/';
        return !LocalSearchSEO\has_local_noindex($id) && !LocalSearchSEO\has_local_alternate_canonical($id, get_permalink($id));
    },
    'canonical_for_schema_follows_known_core_callback' => static function () {
        require_once $GLOBALS['root'] . '/includes/frontend.php';
        $id = 12;
        $GLOBALS['meta'] = [$id => ['_local_search_seo_canonical' => get_permalink(13)]];
        $settings = ['external' => ['canonical']];
        $GLOBALS['singular_id'] = $id;
        $GLOBALS['core_canonical_priority'] = 0;
        $GLOBALS['core_canonical_url'] = get_permalink($id);
        try {
            if (LocalSearchSEO\current_output_canonical($id, $settings) !== get_permalink($id)
                || LocalSearchSEO\current_output_canonical($id, []) !== get_permalink(13)) { return false; }
            $GLOBALS['core_canonical_url'] = get_permalink(14);
            if (LocalSearchSEO\current_output_canonical($id, $settings) !== get_permalink(14)) { return false; }
            $GLOBALS['core_canonical_url'] = false;
            if (LocalSearchSEO\current_output_canonical($id, $settings) !== '') { return false; }
            $GLOBALS['core_canonical_url'] = get_permalink($id);
            $GLOBALS['meta'][$id]['_llq_foreign_output'] = ['canonical'];
            if (LocalSearchSEO\current_output_canonical($id, $settings) !== '') { return false; }
            unset($GLOBALS['meta'][$id]['_llq_foreign_output']);
            $GLOBALS['core_canonical_priority'] = false;
            return LocalSearchSEO\current_output_canonical($id, $settings) === ''
                && LocalSearchSEO\current_output_canonical(0, $settings) === '';
        } finally {
            unset($GLOBALS['singular_id'], $GLOBALS['core_canonical_priority'], $GLOBALS['core_canonical_url']);
        }
    },
    'audit_revision_changes_only_for_index_ownership' => static function () {
        require_once $GLOBALS['root'] . '/includes/audit.php';
        $GLOBALS['options'] = ['local_search_seo_audit_schema' => '3'];
        $db = new class {
            public $prefix = 'wp_';
            public $revision = 0;
            public function query($sql) {
                if (strpos($sql, 'SET settings_rev = settings_rev + 1') !== false) { ++$this->revision; }
                return 1;
            }
        };
        $GLOBALS['wpdb'] = $db;
        LocalSearchSEO\audit_output_settings_changed(false, ['schema' => true, 'external' => ['schema']]);
        if ($db->revision !== 0) { return false; }
        LocalSearchSEO\audit_output_settings_changed([], ['external' => ['robots', 'canonical']]);
        LocalSearchSEO\audit_output_settings_changed(['external' => ['robots', 'canonical']], ['external' => ['canonical', 'robots', 'dateUpdate']]);
        if ($db->revision !== 1) { return false; }
        LocalSearchSEO\audit_output_settings_changed(['external' => ['canonical', 'robots']], 0);
        if ($db->revision !== 2) { return false; }
        $savedOptions = $GLOBALS['options'];
        $GLOBALS['options']['llq_seo_templates'] = ['post:post' => ['description' => '{摘要}']];
        LocalSearchSEO\audit_output_settings_changed([], ['external' => ['title']]);
        $unchanged = $db->revision === 2;
        LocalSearchSEO\audit_output_settings_changed(['external' => ['description']], []);
        $GLOBALS['options'] = $savedOptions;
        unset($GLOBALS['wpdb']);
        return $unchanged && $db->revision === 3;
    },
    'title_normalization_preserves_width_and_punctuation' => static function () {
        [$fields] = LocalSearchSEO\inspection_parse('<html><head><title>中文&nbsp;ÉQUIPE &amp; Co.</title></head></html>', ['x-robots-tag' => []]);
        $title = LocalSearchSEO\seo_title_key($fields['title'][0]['value']);
        return $title === LocalSearchSEO\seo_title_key(" 中文\néquipe & co. ")
            && $title !== LocalSearchSEO\seo_title_key('中文 équipe & co')
            && LocalSearchSEO\seo_title_key('Ａ') !== LocalSearchSEO\seo_title_key('A');
    },
    'protected_rank_math_robots_keeps_existing_directives' => static function () {
        require_once $GLOBALS['root'] . '/includes/frontend.php';
        $robots = LocalSearchSEO\request_rank_math_noindex(['index' => 'index', 'follow' => 'nofollow', 'custom' => 'all', 'limit' => 'max-snippet:0']);
        return $robots === ['follow' => 'nofollow', 'limit' => 'max-snippet:0', 'index' => 'noindex'];
    },
    'public_title_findings_distinguish_identity_and_structure' => static function () {
        $sample = static function ($path, $object) {
            return ['url' => home_url($path), 'object' => $object, 'type' => '样本', 'title' => 'Same title', 'key' => 'same', 'status' => '可比较'];
        };
        $one = $sample('/one/', 'post:12');
        $alias = $sample('/one', 'post:12');
        $two = $sample('/two/', 'page:13');
        $paged = $sample('/one/2/', 'post:12');
        $unknown = $sample('/unknown/', '');
        return !LocalSearchSEO\inspection_title_findings([$one, $alias])
            && array_column(LocalSearchSEO\inspection_title_findings([$one, $two]), 'status') === ['实测重复标题']
            && array_column(LocalSearchSEO\inspection_title_findings([$one, $paged]), 'status') === ['同一内容或归档的多个 URL · 核对分页']
            && array_column(LocalSearchSEO\inspection_title_findings([$one, $unknown]), 'status') === ['疑似重复标题（URL 关系未确认）'];
    },
    'public_title_missing_empty_and_unverified_are_distinct' => static function () {
        $GLOBALS['samples'] = [];
        $item = static function ($id, $status, array $titles) {
            return ['id' => $id, 'time' => time(), 'status' => $status, 'standard' => true, 'chain' => [get_permalink($id)], 'fields' => ['title' => $titles]];
        };
        LocalSearchSEO\remember_inspection_titles([$item(21, '已验证', []), $item(22, '已验证', [['value' => '   ']]), $item(23, '未验证', [])]);
        return array_column(LocalSearchSEO\inspection_title_findings(LocalSearchSEO\inspection_title_history()), 'status') === ['标题标签缺失', '标题为空'];
    },
    'public_dual_conflicts_use_only_observed_fields_and_sources' => static function () {
        $nodes = '<title>Shared title</title><meta name="description" content="Fixture">';
        $markup = '<html><head><!-- This site is optimized with the Yoast SEO plugin -->' . $nodes
            . '<link rel="canonical" href="/one/"><meta name="robots" content="index, follow">'
            . '<script type="application/ld+json" class="yoast-schema-graph">{"@type":"BreadcrumbList","@id":"#path"}</script><!-- / Yoast SEO plugin. -->'
            . '<!-- Search Engine Optimization by Rank Math - https://rankmath.com/ -->' . $nodes
            . '<link rel="canonical" href="/two/"><meta name="robots" content="noindex, follow">'
            . '<script type="application/ld+json" class="rank-math-schema">{"@type":"BreadcrumbList","@id":"#path"}</script><!-- /Rank Math WordPress SEO plugin -->'
            . '<!-- This site is optimized with the Yoast SEO plugin --><meta name="dateUpdate" content="2026-12-07"></head></html>';
        [$fields, $issues] = LocalSearchSEO\inspection_parse($markup, ['x-robots-tag' => []], home_url('/example/'));
        return count($fields['title']) === 2 && count($fields['description']) === 2 && count($fields['BreadcrumbList']) === 2
            && array_column($fields['title'], 'owner') === ['Yoast SEO（公开区块标记）', 'Rank Math（公开区块标记）']
            && array_column($fields['BreadcrumbList'], 'owner') === ['Yoast SEO（图谱标记）', 'Rank Math（图谱标记）']
            && $fields['dateUpdate'][0]['owner'] === '来源未确认'
            && in_array('Canonical 指向冲突', $issues, true) && in_array('robots 索引指令冲突（googlebot）', $issues, true)
            && contains('JSON-LD 重复声明实体', implode(' ', $issues));
    },
    'page_probe_blocks_private_dns_and_cross_site_redirect' => static function () {
        $url = home_url('/start/');
        $GLOBALS['dns']['example.test'] = ['93.184.216.34', '192.168.1.1'];
        $GLOBALS['transport_calls'] = [];
        $blocked = LocalSearchSEO\inspection_fetch($url, microtime(true) + 3);
        unset($GLOBALS['dns']['example.test']);
        if ($blocked['status'] !== '未验证' || $GLOBALS['transport_calls']) { return false; }
        $GLOBALS['http_fixture'][$url] = ['status' => 302, 'headers' => ['location' => 'https://outside.test/end/']];
        $redirect = LocalSearchSEO\inspection_fetch($url, microtime(true) + 3);
        unset($GLOBALS['http_fixture'][$url]);
        return $redirect['status'] === '未验证' && count($GLOBALS['transport_calls']) === 1
            && $GLOBALS['transport_calls'][0][1]['cookies'] === []
            && $GLOBALS['transport_calls'][0][1]['redirection'] === 0
            && $GLOBALS['transport_calls'][0][1]['limit_response_size'] === 1048577;
    },
    'summary_matches_inspection_with_unexpected_noindex_or_missing_canonical' => static function () {
        $url = home_url('/page-3/');
        $canonical = '<link rel="canonical" href="'.$url.'">';
        foreach ([$canonical, '', $canonical.'<meta name="robots" content="noindex">'] as $index=>$extra) {
            $html = '<head><title>Demo</title><meta name="description" content="Overview">'.$extra.'</head>';
            [$fields,$errors] = LocalSearchSEO\inspection_parse($html,['x-robots-tag'=>[]],$url);
            $sample = ['id'=>3,'status'=>'已验证','fields'=>$fields,'errors'=>$errors,'owners'=>array_fill_keys(array_keys($fields),'local'),
                'chain'=>[$url],'preview'=>['title'=>'Demo','description'=>'Overview','canonical'=>$url,'robots'=>'未设置 noindex']];
            $expected = $index ? '待处理' : '可对照项一致';
            if (LocalSearchSEO\inspection_summary_state($sample, LocalSearchSEO\inspection_comparison($sample)) !== $expected
                || LocalSearchSEO\overview_sample_outcomes($sample,'')[0][0] !== $expected) { return false; }
        }
        return true;
    },
    'ordinary_article_is_not_a_failed_check_or_faq' => static function () {
        $html = '<main><h2>品牌故事</h2><p>我们成立于 2016 年。</p><details><summary>下载清单</summary>文件</details><cite></cite></main>';
        $r = LocalSearchSEO\geo_page_report($html,[],['kind'=>'article','model'=>''],true);
        return !$r['findings'] && !contains('1/1',implode(' ', $r['observations'])) && !contains('1 处出处',implode(' ', $r['observations']));
    },
    'compact_cells_and_separate_tables_have_the_same_conflict' => static function () {
        $head = '<table><tr><th>Model</th><th>Parameter</th><th>Value</th><th>Unit</th><th>Condition</th></tr>';
        $a = '<tr><td>SX-4</td><td>Diameter</td><td>12</td><td>mm</td><td>25 C</td></tr>';
        $b = str_replace('12','13',$a);
        foreach ([$head.$a.$b.'</table>', $head.$a.'</table>'.$head.$b.'</table>'] as $html) {
            $r = LocalSearchSEO\geo_page_report('<main>'.$html.'</main>',[],['kind'=>'product','model'=>'SX-4'],true);
            if (array_column($r['findings'],'status') !== ['待处理']) {return false;}
        }
        return true;
    },
    'minimal_questions_and_optional_sources' => static function () {
        $q = ['prompt'=>'支持定制吗？','answer'=>'可以定制包装。'];
        foreach (['product','article','service'] as $type) {
            $draft = LocalSearchSEO\geo_compile([$q], $type);
            if ($draft['missing'] || contains('<table>', $draft['parts'][0]['html'])) { return false; }
            $r = LocalSearchSEO\geo_page_report(LocalSearchSEO\geo_region($draft['parts'],false),[],['kind'=>'article','model'=>'','questions'=>$draft['parts']],false);
            if (array_column($r['findings'],'status') !== ['通过']) { return false; }
        }
        $source = 'https://standards.example.org/paper#section';
        $external = LocalSearchSEO\geo_compile([$q+['source'=>$source]],'article');
        $unsafe = LocalSearchSEO\geo_compile([$q+['source'=>'javascript:bad']],'article');
        return !$external['missing'] && contains($source,$external['parts'][0]['html']) && !empty($unsafe['missing']);
    },
    'published_vertical_facts_compared_by_model_name_unit_and_scope' => static function () {
        $params = [];
        $pages = [];
        foreach ([12,13,13] as $id=>$value) {
            $q = ['prompt'=>'尺寸？','answer'=>'见参数','parameter'=>'直径','value'=>(string)$value,'unit'=>'mm','model'=>'SX-4','condition'=>$id===2?'室外':'室内'];
            $draft = LocalSearchSEO\geo_compile([$q],'product');
            $html = '<div class="entry-content">'.LocalSearchSEO\geo_region($draft['parts'],false).'</div>';
            $params[$id]=[];
            $r = LocalSearchSEO\geo_page_report($html,[],['kind'=>'product','model'=>'SX-4'],true,$params[$id]);
            if ($r['findings'] || count($params[$id])!==1) { return false; }
            $pages[]=['id'=>$id+1,'geo_findings'=>[]];
        }
        LocalSearchSEO\geo_compare_pages($pages,$params);
        return $pages[0]['geo_findings'][0]['status']==='待处理' && $pages[1]['geo_findings'][0]['status']==='待处理'
            && !$pages[2]['geo_findings'] && contains('13',$pages[0]['geo_findings'][0]['evidence']);
    },
    'retired_flags_never_reappear_in_legacy_audit_tasks' => static function () {
        $codes = LocalSearchSEO\audit_issue_codes(false,false,false,16|32|128|64|4|8,false);
        return $codes === ['headings','many_h1','focus_title'] && !LocalSearchSEO\audit_task_codes($codes)
            && LocalSearchSEO\audit_task_codes(array_merge($codes,['image_alt','conflict']))===['conflict','image_alt'];
    },
    'light_baidu_length_is_optional_and_local' => static function () {
        require_once $GLOBALS['root'].'/includes/audit-screen.php';
        $previous=$GLOBALS['settings'];
        try {
            $state=['pending'=>0,'stale'=>false];
            $row=['id'=>8,'title'=>str_repeat('页',33),'issues'=>[]];
            $GLOBALS['settings']=['baidu'=>false];
            $off=LocalSearchSEO\audit_screen_rows([8=>$row],[],$state);
            $GLOBALS['settings']=['baidu'=>true];
            $on=LocalSearchSEO\audit_screen_rows([8=>$row],[],$state);
            $GLOBALS['settings']['external']=['title'];
            $delegated=LocalSearchSEO\audit_screen_rows([8=>$row],[],$state);
            return $off[8]['status']==='passed' && $on[8]['status']==='advice' &&
                   $on[8]['issues']===['baidu_length'] && $delegated[8]['status']==='passed';
        } finally { $GLOBALS['settings']=$previous; }
    },
    'light_verified_schema_agrees_with_review_not_geo' => static function () {
        $state=['pending'=>0,'stale'=>false];
        $report=[8=>['id'=>8,'issues'=>[]]];
        $sample=['id'=>8,'status'=>'已验证','standard'=>true,'chain'=>[get_permalink(8)],
            'owners'=>['schema'=>'local','canonical'=>'local'],
            'preview'=>['schema'=>'{"@type":"Article"}'],
            'fields'=>['schema'=>[['owner'=>PLUGIN_NAME,'value'=>'{"@type":"Product"}']]],
            'geo_findings'=>[['status'=>'待处理','label'=>'参数冲突']]];
        $different=LocalSearchSEO\audit_screen_rows($report,[$sample],$state);
        $sample['fields']['schema'][0]['value']=$sample['preview']['schema'];
        $same=LocalSearchSEO\audit_screen_rows($report,[$sample],$state);
        return $different[8]['status']==='review' && $same[8]['status']==='passed';
    },
    'audit_separates_optional_advice_and_prioritizes_public_evidence' => static function () {
        require_once $GLOBALS['root'].'/includes/audit-screen.php';
        $report = [
            7 => ['id'=>7,'issues'=>['headings']],
            8 => ['id'=>8,'issues'=>[]],
            9 => ['id'=>9,'issues'=>['focus_title','duplicate']],
        ];
        $sample = ['id'=>8,'status'=>'已验证','standard'=>true,'chain'=>[get_permalink(8)],
            'fields'=>['robots'=>[['owner'=>'HTTP','value'=>'robots: noindex']]],'owners'=>['robots'=>'local'],
            'preview'=>['robots'=>'未设置 noindex']];
        $rows = LocalSearchSEO\audit_screen_rows($report,[$sample],['pending'=>0,'stale'=>false]);
        return $rows[7]['status']==='advice' && $rows[8]['status']==='action'
            && $rows[9]['status']==='review' && $rows[9]['issues'][0]==='duplicate';
    },
    'geo_body_fallback_never_treats_navigation_or_ambiguous_articles_as_evidence' => static function () {
        $ctx = ['kind'=>'product','model'=>'A-4'];
        $ambiguous = LocalSearchSEO\geo_page_report('<article>A-4</article><article>A-4</article>',[],$ctx,true);
        $single = LocalSearchSEO\geo_page_report('<nav>A-4</nav><div data-elementor-type="wp-page"><h1>A-40</h1></div>',[],$ctx,true);
        return !$ambiguous['findings'] && contains('UNKNOWN', $ambiguous['observations'][0])
            && $single['findings'][0]['label']==='产品型号未确认';
    },
    'geo_extracts_evidence_without_counting_hidden_or_navigation_content' => static function () {
        $html = '<head><script type="application/ld+json">{"@graph":[{"@type":"Organization","name":"Fixture Company"},{"@type":"Product","name":"Travel Kit"},{"@type":"Service","name":"Repair"}]}</script></head>'
            . '<main><nav>Fixture Company</nav><h1>Travel Kit</h1><div hidden>M-12</div><p>Model M-120</p><details><summary>How long?</summary><p>Three days.</p></details><details><summary>Where?</summary></details><a rel="cite" href="/source/">Source</a></main>';
        $report = LocalSearchSEO\geo_page_report($html, ['organization' => 'Fixture Company'], ['kind' => '', 'model' => 'M-12'], true);
        $joined = implode(' ', $report['observations']);
        return !contains('1/2', $joined) && contains('已找到 1 处引用标记', $joined) && contains('WARNING · 已配置的产品型号未在', $joined)
            && contains('产品实体缺少型号', $joined) && contains('服务实体未声明地区', $joined)
            && contains('UNKNOWN · Organization 声明名称', $joined) && contains('机构声明名称与站点填写的名称一致', $joined);
    },
    'geo_brand_profile_reuses_existing_settings_without_writes_and_allows_clearing' => static function () {
        $GLOBALS['options']['llq_geo_brand'] = ['scope'=>['value'=>'<b>工业配件</b>', 'source'=>'https://example.test/about/']];
        $GLOBALS['business_writes'] = [];
        $before = LocalSearchSEO\geo_brand_profile(['organization'=>'旧企业', 'organization_alternate'=>'旧别名']);
        $GLOBALS['options']['llq_geo_brand']['company'] = ['value'=>'', 'source'=>'javascript:alert(1)'];
        $after = LocalSearchSEO\geo_brand_profile(['organization'=>'旧企业']);
        unset($GLOBALS['options']['llq_geo_brand']);
        return $before['company']['value'] === '旧企业' && $before['company']['origin'] === '现有结构化资料'
            && $before['website']['value'] === home_url('/') && $before['scope']['value'] === '工业配件'
            && $after['company']['value'] === '' && $after['company']['source'] === '' && !$GLOBALS['business_writes'];
    },
    'geo_parameter_conflicts_require_same_model_unit_condition_and_exact_values' => static function () {
        $table = '<main><table><tr><th>型号</th><th>参数</th><th>数值</th><th>单位</th><th>条件</th></tr>'
            . '<tr><td>A-12</td><td>长度</td><td>100000000000.100001</td><td>mm</td><td>室温</td></tr>'
            . '<tr><td>A-12</td><td>长度</td><td>100000000000.1000010</td><td>mm</td><td>室温</td></tr>'
            . '<tr><td>B-12</td><td>长度</td><td>8</td><td>mm</td><td>室温</td></tr>'
            . '<tr><td>A-12</td><td>长度</td><td>9</td><td>mm</td><td>高温</td></tr>'
            . '<tr><td>A-12</td><td>长度</td><td>100000000000.100002</td><td>mm</td><td>室温</td></tr>'
            . '<tr><td>A-12</td><td>重量</td><td>5</td><td></td><td></td></tr></table></main>';
        $report = LocalSearchSEO\geo_page_report($table, [], ['kind'=>'product','model'=>'A-12'], true);
        $issues = $report['findings'];
        return count($issues) === 2 && $issues[0]['status'] === '待处理' && contains('第 6 行', $issues[0]['evidence'])
            && contains('第 2 行', $issues[0]['evidence']) && $issues[1]['status'] === '待核对'
            && LocalSearchSEO\geo_decimal_key('02.000') === LocalSearchSEO\geo_decimal_key('2');
    },
    'geo_brand_and_question_findings_keep_source_and_ignore_hidden_answers' => static function () {
        $GLOBALS['options']['llq_geo_brand'] = ['brand'=>['value'=>'示例品牌','source'=>home_url('/about/')]];
        $profile = LocalSearchSEO\geo_brand_profile([]);
        unset($GLOBALS['options']['llq_geo_brand']);
        $html = '<main><h1>示例品牌</h1><div id="llq-reader-answer-1" hidden>Three days</div>'
            . '<div id="llq-reader-answer-2">Ten days <a href="https://example.test/source/#wrong">Source</a></div></main>';
        $questions = [['prompt'=>'One','answer'=>'Three days','source'=>home_url('/source/#one')],
            ['prompt'=>'Two','answer'=>'Ten days','source'=>home_url('/source/#two')]];
        $report = LocalSearchSEO\geo_page_report($html, [], ['kind'=>'service','model'=>'','profile'=>$profile,'questions'=>$questions], true);
        return $report['findings'][0]['status'] === '通过' && $report['findings'][0]['source'] === home_url('/about/')
            && $report['findings'][1]['action'] === 'brand' && $report['findings'][3]['label'] === '问题已变更或缺失 · 未定位答案 · 未定位出处链接'
            && $report['findings'][4]['label'] === '问题已变更或缺失 · 已定位答案 · 未定位出处链接';
    },
    'geo_source_hint_handles_ordinary_links_and_older_reports' => static function () {
        $sample = LocalSearchSEO\geo_page_report('<main><h1>Guide</h1><a href="/report/">资料</a></main>', [], ['kind'=>'article','model'=>''], true);
        ob_start();
        LocalSearchSEO\render_geo_observations(array_merge($sample['observations'], ['UNKNOWN · 未定位显式出处标记。对需要证据支持的陈述请人工核对。']));
        $html = ob_get_clean();
        return !$sample['findings'] && !contains('未定位显式出处标记', $html) && !contains('出处提示', $html)
            && contains('已提取正文文字', $html);
    },
    'unchanged_home_preview_preserves_inheritance' => static function () {
        $GLOBALS['options']['local_search_seo_home'] = ['title'=>'','description'=>'','keywords'=>'old'];
        $values = LocalSearchSEO\sanitize_home_settings([
            'title'=>'Automatic', 'auto_title'=>LocalSearchSEO\home_preview_hash('Automatic'),
            'description'=>'New description','auto_description'=>LocalSearchSEO\home_preview_hash('Excerpt'),
        ]);
        unset($GLOBALS['options']['local_search_seo_home']);
        return $values === ['title'=>'','description'=>'New description','keywords'=>'old'];
    },
    'geo_labeled_dates_and_exceptions_are_observed_from_visible_content' => static function () {
        $html = '<main><h1>Guide</h1><dl><dt>适用日期：</dt><dd>2026-12-10</dd>'
            . '<dt hidden>例外条件</dt><dd>Obsolete</dd></dl></main>';
        $report = LocalSearchSEO\geo_page_report($html, [], ['kind'=>'article','model'=>''], true);
        $findings = array_column($report['findings'], 'evidence', 'label');
        return ($findings['适用日期可定位'] ?? '') === '2026-12-10'
            && !isset($findings['例外条件']) && !isset($findings['例外条件可定位']);
    },
    'dashboard_preserves_independent_seo_geo_states_and_prioritizes_observed_conflicts' => static function () {
        $sample = ['status'=>'已验证', 'context'=>['content_id'=>5], 'fields'=>['title'=>[['value'=>'Verified title']], 'description'=>[['value'=>'Verified summary']]],
            'geo'=>['PASS · 已提取正文文字。'], 'geo_profile_signature'=>'same',
            'errors'=>['Canonical 指向冲突'], 'geo_findings'=>[['status'=>'待核对','label'=>'参数范围需要核对']]];
        [$seo,$geo] = LocalSearchSEO\overview_sample_outcomes($sample, 'same');
        [, $stale] = LocalSearchSEO\overview_sample_outcomes($sample, 'updated');
        [, $archive] = LocalSearchSEO\overview_sample_outcomes(array_replace($sample, ['context'=>['kind'=>'category']]), 'same');
        [$invalid,$unknown] = LocalSearchSEO\overview_sample_outcomes(array_replace($sample, ['status'=>'未验证','note'=>'缓存未确认']), 'same');
        return $seo === ['优先处理',['Canonical 指向冲突']] && $geo === ['待核对',['参数范围需要核对']]
            && $stale[0] === '待复检' && $archive[0] === '单页规则不适用' && $invalid[0] === '未验证' && $unknown[0] === '未验证';
    },
    'social_fields_record_optional_values_and_multiple_images' => static function () {
        $html = '<head><meta property="og:title" content="Demo"><meta property="og:image" content="a.png"><meta property="og:image" content="b.png"><meta name="twitter:card" content="summary"></head>';
        [$fields, $errors] = LocalSearchSEO\inspection_parse($html, ['x-robots-tag' => []]);
        return count($fields['Open Graph']) === 3 && $fields['X Card'][0]['value'] === 'twitter:card: summary' && !$errors;
    },
    'registry_supports_extensions_and_protects_builtin_types' => static function () {
        $GLOBALS['filters']['llq_seo_entity_types'] = static function () {
            return ['recipe'=>['label'=>'食谱','schema'=>'Recipe','fields'=>['yield'=>'份量','source'=>'覆盖出处']],
                'article'=>['label'=>'替换'], 'Not Valid'=>['label'=>'非法类型']];
        };
        try {
            $types = LocalSearchSEO\entity_types();
            $draft = LocalSearchSEO\geo_compile([['prompt'=>'几人份？','answer'=>'两人份','yield'=>'2']], 'recipe');
            return $types['article']['schema']==='Article' && !isset($types['Not Valid'])
                && $types['recipe']['fields']===['yield'=>'份量'] && !$draft['missing']
                && contains('份量',LocalSearchSEO\geo_region($draft['parts'], false));
        } finally { unset($GLOBALS['filters']['llq_seo_entity_types']); }
    },
    'product_mode_is_optional_and_preserves_legacy_values' => static function () {
        $GLOBALS['meta'][801] = [];
        $GLOBALS['options']['llq_site_profile'] = [];
        try {
            if (isset(LocalSearchSEO\entity_choices(801)['product'])) { return false; }
            $GLOBALS['meta'][801]['_local_search_seo_schema_model']='X30';
            if (LocalSearchSEO\entity_kind(801)!=='product') { return false; }
            $GLOBALS['options']['llq_site_profile'] = ['modules'=>['product'=>'off']];
            return !isset(LocalSearchSEO\entity_choices(801)['product'])
                && isset(LocalSearchSEO\entity_choices(801,'product')['product'])
                && LocalSearchSEO\meta_value(801,'schema_model')==='X30';
        } finally { unset($GLOBALS['options']['llq_site_profile'],$GLOBALS['meta'][801]); }
    },
    'entity_text_separates_compact_table_cells_and_identifiers' => static function () {
        $text=LocalSearchSEO\entity_text('<table><tr><th>Version</th><td>R40</td></tr></table>');
        return $text==='Version R40' && LocalSearchSEO\entity_contains($text,'R40')
            && !LocalSearchSEO\entity_contains($text,'R4') && !LocalSearchSEO\entity_contains($text,'40');
    },
    'cross_page_facts_require_both_an_explicit_identity_and_a_unique_value' => static function () {
        $pages = $params = [];
        foreach (['Guide','Guide','Other','','Guide'] as $i=>$identity) {
            $ctx=['kind'=>'guide','model'=>'','identity'=>$identity,'facts'=>[['name'=>'Version','value'=>'2','source'=>'']]];
            $params[$i]=[];
            $html='<main><dl><dt>Version</dt><dd>'.($i+1).'</dd>'.($i===4?'<dt>Version</dt><dd>6</dd>':'').'</dl></main>';
            LocalSearchSEO\geo_page_report($html,[],$ctx,true,$params[$i]);
            $pages[]=['id'=>$i+1,'geo_findings'=>[]];
        }
        LocalSearchSEO\geo_compare_pages($pages,$params);
        return array_map(static function ($page) { return count($page['geo_findings']); }, $pages)===[1,1,0,0,0]
            && $pages[0]['geo_findings'][0]['status']==='待核对';
    },
    'changed_question_with_unchanged_answer_is_not_verified' => static function () {
        $ctx=['kind'=>'general','model'=>'','questions'=>[['prompt'=>'Expected','answer'=>'Answer']]];
        $report=LocalSearchSEO\geo_page_report('<main><div id="llq-reader-answer-1"><h3>Changed</h3><p>Answer</p></div></main>',[],$ctx,true);
        return $report['findings'][0]['status']==='待处理' && contains('问题已变更',$report['findings'][0]['label']);
    },
    'public_checks_distinguish_empty_alt_and_missing_alt_without_http' => static function () {
        $html='<html><head><meta name="robots" content="nosnippet"><link rel="alternate" hreflang="fr" href="https://example.test/fr/"></head>'
            .'<body><main><img alt="" src="decorative"><img src="chart"><p data-nosnippet>Note</p></main></body></html>';
        $before=$GLOBALS['transport_calls']??[];
        $xpath=null;
        [$fields]=LocalSearchSEO\inspection_parse($html,['x-robots-tag'=>[]],home_url('/'),$xpath);
        $report=LocalSearchSEO\public_content_report($xpath,$fields,home_url('/'),['kind'=>'home']);
        $details=array_column($report['checks'],'detail','label');
        return isset($details['摘要使用受限'],$details['局部摘要限制']) && !isset($details['多语言关联'])
            && contains('缺少 Alt 属性 1 张，空 Alt 1 张',$details['公开图片'])
            && $before===($GLOBALS['transport_calls']??[]);
    },
    'deferred_language_checks_ignore_old_settings_and_hreflang_markup' => static function () {
        $GLOBALS['options']['llq_site_profile']=['modules'=>['languages'=>'on','taxonomies'=>'off']];
        try {
            $saved=LocalSearchSEO\clean_site_profile(['type'=>'auto','modules'=>['languages'=>'off','taxonomies'=>'off']]);
            if (isset(LocalSearchSEO\profile_modules()['languages']) || $saved['modules']['languages']!=='on' || $saved['modules']['taxonomies']!=='off') { return false; }
            $cases=['','<link rel="alternate" hreflang="fr" href="/fr/"><link rel="alternate" hreflang="fr" href="https://example.test/fr/">'];
            foreach ($cases as $i=>$links) {
                $xpath=null;
                [$fields]=LocalSearchSEO\inspection_parse('<html><head>'.$links.'</head><body><main>Test</main></body></html>', ['x-robots-tag'=>[]],home_url('/'),$xpath);
                $checks[$i]=LocalSearchSEO\public_content_report($xpath,$fields,home_url('/'),['kind'=>'home']);
            }
            return $checks[0]===$checks[1];
        } finally { unset($GLOBALS['options']['llq_site_profile']); }
    },
    'cached_language_notices_do_not_affect_current_reports' => static function () use ($row) {
        $link=LocalSearchSEO\public_check('待处理','多语言关联','HTTP 404 · https://example.test/missing/');
        $other=LocalSearchSEO\public_check('提示','公开图片','图片');
        $cache=[$row+['content_checks'=>[LocalSearchSEO\public_check('待核对','多语言关联','缺少自指链接'),$link,$other]]];
        $GLOBALS['samples']['llq_inspection_1']=$cache;
        try {
            return LocalSearchSEO\output_recent_report()[0]['content_checks']===[$link,$other]
                && $GLOBALS['samples']['llq_inspection_1']===$cache;
        } finally { unset($GLOBALS['samples']['llq_inspection_1']); }
    },
    'retry_preserves_the_entire_id_group_and_link_choice' => static function () use ($row) {
        $report=[$row+['requested_ids'=>'0','check_links'=>true],['id'=>8,'requested_ids'=>'8','check_links'=>true]+$row];
        $html=render($report);
        return substr_count($html,'name="ids" value="0,8"')===2
            && substr_count($html,'name="check_links" value="1"')===3
            && contains('整组复检',$html);
    },
    'manual_retry_preserves_original_url_without_silent_probe' => static function () use ($row) {
        $report=[$row+['requested_ids'=>'','requested_url'=>home_url('/requested/'),'standard'=>false,'check_links'=>false]];
        $html=render($report);
        return contains('name="url" value="'.home_url('/requested/').'"',$html)
            && substr_count($html,'name="check_links" value="1"')===1;
    },
    'only_positive_evidence_closes_an_open_finding' => static function () {
        $prior=['image'=>['通过','图片'],'link'=>['待处理','原链接'],'title'=>['待核对','标题'],'qa'=>['待处理','问答']];
        $now=['title'=>['一致','标题'],'qa'=>['未验证','问答'],'image'=>['待核对','图片']];
        $diff=LocalSearchSEO\review_changes($prior,$now);
        return $diff['已解决']===['标题'] && $diff['新增']===['图片']
            && $diff['待验证']===['原链接','问答'] && !$diff['仍存在'];
    },
    'stale_sample_cannot_trigger_recovery_or_claim_current_success' => static function () use ($row) {
        $row['needs_recheck']=true;
        $s=['schema'=>true,'external'=>['schema']];
        $row['config_signature']=LocalSearchSEO\output_settings_signature($s);
        $row['fields']['schema']=[];$row['preview']['schema']='{}';$row['standard']=true;
        $states=LocalSearchSEO\overview_sample_outcomes($row,'');
        return $states[0][0]==='待复检' && $states[1][0]==='待复检'
            && !LocalSearchSEO\output_restore_candidates([$row],$s);
    },
    'review_history_retains_unsampled_link_until_same_target_is_verified' => static function () use ($row) {
        $key='llq_inspection_progress_1';
        unset($GLOBALS['samples'][$key]);
        $item=$row+['group_ids'=>'0,3','requested_url'=>home_url('/'),'sample_stamp'=>'sample'];
        $item['time']=time();
        $url=home_url('/lesson/');
        $item['content_checks']=[['label'=>'Guide','status'=>'待处理','target'=>$url]];
        $record=LocalSearchSEO\review_public_key($item);
        LocalSearchSEO\review_public_update([$item]);
        $item['content_checks']=[['label'=>'Guide','status'=>'通过','target'=>home_url('/other/')]];
        LocalSearchSEO\review_public_update([$item]);
        $diff=LocalSearchSEO\review_public_history()[$record]['changes'];
        if ($diff['已解决'] || count($diff['待验证'])!==1) { return false; }
        $item['status']='未验证';
        $item['content_checks'][0]['target']=$url;
        LocalSearchSEO\review_public_update([$item]);
        if (LocalSearchSEO\review_public_history()[$record]['changes']!==$diff) { return false; }
        $item['status']='已验证';
        $item['group_ids']='3,0';
        LocalSearchSEO\review_public_update([$item]);
        $diff=LocalSearchSEO\review_public_history()[$record]['changes'];
        unset($GLOBALS['samples'][$key]);
        return count($diff['已解决'])===1 && contains('/lesson/',$diff['已解决'][0]);
    },
    'audit_delta_counts_only_core_rules_on_shared_pages' => static function () {
        $state=['snapshot'=>1,'run'=>0,'stale'=>false,'pending'=>0,'updated'=>1];
        $key='llq_inspection_local_1';
        unset($GLOBALS['samples'][$key]);
        $initial=[1=>['issues'=>['missing','headings']],2=>['issues'=>['image_alt']],3=>['issues'=>['duplicate']]];
        LocalSearchSEO\audit_review_snapshot($initial,$state);
        $state['snapshot']=2;
        $new=[1=>['issues'=>['empty_title']],3=>['issues'=>['conflict']],4=>['issues'=>['missing']]];
        $pending=LocalSearchSEO\audit_review_snapshot($new,['pending'=>1]+$state);
        $diff=LocalSearchSEO\audit_review_snapshot($new,$state);
        unset($GLOBALS['samples'][$key]);
        return !$pending && $diff['counts']===['已解决'=>1,'仍存在'=>0,'新增'=>2,'范围变化'=>1];
    },
    'public_signature_changes_after_metadata_only_edit_and_preserves_raw_report' => static function () use ($row) {
        $key='llq_inspection_1';
        $item=['id'=>707]+$row;
        $item['input_signature']=LocalSearchSEO\review_input_signature($item);
        $GLOBALS['samples'][$key]=[$item];
        $GLOBALS['meta'][707]['_local_search_seo_description']='Edited after the probe';
        $display=LocalSearchSEO\output_recent_report();
        $valid=!empty($display[0]['needs_recheck']) && $GLOBALS['samples'][$key]===[$item];
        unset($GLOBALS['samples'][$key],$GLOBALS['meta'][707]);
        return $valid;
    },
    'geo_feedback_targets_sources_not_automatic_publication' => static function () {
        $step=LocalSearchSEO\geo_next_step(LocalSearchSEO\geo_finding('待核对','同一对象的公开资料不同',''));
        $ok=LocalSearchSEO\geo_next_step(LocalSearchSEO\geo_finding('通过','已核对',''));
        return contains('版本和单位',$step) && contains('整组复检',$step) && $ok==='';
    },
    'generic_product_recognition_and_explicit_overrides' => static function () {
        $GLOBALS['post_types']=[1701=>'store_product',1702=>'equipment',1703=>'product_review'];
        $GLOBALS['options']['llq_site_profile']=['mappings'=>['equipment'=>['kind'=>'product']]];
        try {
            if (LocalSearchSEO\entity_kind(1701)!=='product' || LocalSearchSEO\entity_kind(1702)!=='product'
                || LocalSearchSEO\entity_kind(1703)!=='general') { return false; }
            $GLOBALS['meta'][1701]['_local_search_seo_schema_kind']='guide';
            $GLOBALS['options']['llq_site_profile']['modules']['product']='off';
            return LocalSearchSEO\entity_kind(1701)==='guide' && LocalSearchSEO\entity_kind(1702)==='general';
        } finally { unset($GLOBALS['post_types'],$GLOBALS['meta'][1701],$GLOBALS['options']['llq_site_profile']); }
    },
    'templates_outside_default_audit_allow_explicit_reclassification' => static function () {
        if (!LocalSearchSEO\is_layout_type('elementor_library') || LocalSearchSEO\is_layout_type('page')) { return false; }
        $GLOBALS['options']['llq_site_profile']=['mappings'=>['elementor_library'=>['kind'=>'general'],'blocks'=>['kind'=>'layout']]];
        try { return !LocalSearchSEO\is_layout_type('elementor_library') && LocalSearchSEO\is_layout_type('blocks'); }
        finally { unset($GLOBALS['options']['llq_site_profile']); }
    },
    'mapped_product_excludes_nonpublic_or_unrelated_values' => static function () {
        $GLOBALS['options']['llq_site_profile']=['mappings'=>['post'=>['kind'=>'product','model'=>'instrument_model','brand'=>'brand','sku'=>'sku']]];
        $GLOBALS['meta'][812]=['instrument_model'=>['TR-7'],'sku'=>['Unpublished'],'brand'=>['TestLab']];
        $p=(object)['ID'=>812,'post_type'=>'post','post_title'=>'TestLab TR-7','post_content'=>'<p>Manual</p>','post_excerpt'=>''];
        try {
            $node=LocalSearchSEO\schema_product_node($p,get_permalink(812),$p->post_title,[],[]);
            return ($node['model']??'')==='TR-7' && !isset($node['sku']) && ($node['brand']['name']??'')==='TestLab'
                && !LocalSearchSEO\schema_product_node($p,get_permalink(812),'Another model',[],[])
                && !array_filter(array_map('LocalSearchSEO\public_product_key',['_internal','private_key','access_token','foo[bad]','apiKey']));
        } finally { unset($GLOBALS['meta'][812],$GLOBALS['options']['llq_site_profile']); }
    },
    'visible_table_generated_schema_no_conflicts_or_fake_offers' => static function () {
        $html='<table><tr><th>型号</th><td>RA-10</td></tr><tr><th>精度</th><td>0.2 mm</td></tr></table>';
        $p=(object)['ID'=>813,'post_type'=>'page','post_title'=>'Guide','post_content'=>$html,'post_excerpt'=>''];
        $GLOBALS['meta'][813]=['_local_search_seo_facts'=>[['name'=>'精度','value'=>'0.2 mm'],['name'=>'产地','value'=>'Example']]];
        try {
            $node=LocalSearchSEO\schema_product_node($p,get_permalink(813),'Instrument',[],[]);
            if (($node['model']??'')!=='RA-10' || count($node['additionalProperty']??[])!==1 || isset($node['offers']) || isset($node['aggregateRating'])) { return false; }
            $p->post_content.='<dl><dt>型号</dt><dd>RB-20</dd></dl>';
            if (LocalSearchSEO\schema_product_node($p,get_permalink(813),'Instrument',[],[])) { return false; }
            $p->post_content='<div hidden>'.$html.'</div><div style="display: none">'.$html.'</div>';
            return !LocalSearchSEO\schema_product_node($p,get_permalink(813),'Instrument',[],[]);
        } finally { unset($GLOBALS['meta'][813]); }
    },
    'geo_extracts_visible_specifications_and_treats_links_as_candidates' => static function () {
        $page='<main><table><tr><td>Model</td><td>SP-3</td></tr><tr><td>Range</td><td>50 m</td></tr></table>'
            .'<a href="https://example.org/record/">Source</a><a href="javascript:void(0)">not a source</a></main>';
        $r=LocalSearchSEO\geo_page_report($page,[],['kind'=>'product','model'=>''],true);
        $text=implode(' ', $r['observations']);
        return contains('规格表型号：SP-3',$text) && contains('50 m',$text) && contains('正文链接候选',$text)
            && contains('https://example.org/record/',$text) && !contains('javascript:',$text);
    },
    'references_keep_citations_ahead_of_navigation_and_ignore_sensitive_query_links' => static function () {
        $html='<main><p class="article-crumbs"><a href="/catalog/">Catalog</a></p><a href="/cta/">咨询服务</a>'
            .'<a href="/download/?token=abc">Secret</a><a href="/example/">Example</a><p class="references"><a href="/paper/">Paper</a></p></main>';
        $r=LocalSearchSEO\geo_page_report($html,[],['kind'=>'article','model'=>''],true);
        $text=implode(' ',$r['observations']);
        return !contains('Catalog',$text) && !contains('咨询服务',$text) && !contains('Secret',$text)
            && contains('Paper',$text) && strpos($text,'Paper')<strpos($text,'Example');
    },
    'unknown_cache_retains_observations_not_recovery_or_success' => static function () {
        $url=get_permalink(889);
        $old=$GLOBALS['settings'];
        $GLOBALS['settings']=['external'=>['schema','dateUpdate'],'schema'=>true,'date'=>true];
        $GLOBALS['http_fixture'][$url]=['headers'=>['content-type'=>'text/html'],'body'=>'<html><head><title>Cached</title></head><body><main><h1>GEO</h1><img src="chart.jpg"></main></body></html>'];
        try {
            $batch=LocalSearchSEO\inspection_collect(['889']);
            $item=$batch[0];
            return $item['status']==='未验证' && $item['observed_html'] && $item['fields']['title'][0]['value']==='Cached'
                && contains('GEO',implode(' ',$item['geo'])) && $item['content_checks'][1]['status']==='待核对'
                && !LocalSearchSEO\output_restore_candidates($batch,$GLOBALS['settings'])
                && count(LocalSearchSEO\output_blocked_switches($GLOBALS['settings']))===2;
        } finally { unset($GLOBALS['http_fixture'][$url]); $GLOBALS['settings']=$old; }
    },
    'public_product_adapter_links_model_and_properties_without_writing' => static function () {
        $post=(object)['ID'=>820,'post_type'=>'catalog','post_title'=>'仪器','post_content'=>'<p>选型指南</p>','post_excerpt'=>''];
        $GLOBALS['filters']['llq_seo_product_data']=static function($row,$id) {
            return ['model'=>'PX-11','properties'=>[['name'=>'测量范围','value'=>'1 m'],['name'=>'测量范围','value'=>'1 m']],'source'=>'自定义目录'];
        };
        try {
            $node=LocalSearchSEO\schema_product_node($post,get_permalink(820),'仪器',[],[]);
            $GLOBALS['meta'][820]['_local_search_seo_schema_model']='PX-12';
            $conflict=LocalSearchSEO\schema_product_node($post,get_permalink(820),'仪器',[],[]);
            return ($node['model']??'')==='PX-11' && count($node['additionalProperty'])===1
                && !isset($node['offers']) && !$conflict && !empty(LocalSearchSEO\product_record($post)['conflicts']);
        } finally { unset($GLOBALS['filters']['llq_seo_product_data'],$GLOBALS['meta'][820]); }
    },
    'external_provider_owns_product_and_broken_provider_fails_closed' => static function () {
        $post=(object)['ID'=>821,'post_type'=>'custom','post_title'=>'Pump','post_content'=>'<p>PX-11</p>','post_excerpt'=>''];
        try {
            foreach ([static function(){return ['model'=>'PX-11','owns_schema'=>true];},static function(){throw new RuntimeException('test');}] as $hook) {
                $GLOBALS['filters']['llq_seo_product_data']=$hook;
                if (LocalSearchSEO\schema_product_node($post,get_permalink(821),'Pump',[],[])) { return false; }
            }
            return true;
        } finally { unset($GLOBALS['filters']['llq_seo_product_data']); }
    },
    'unique_graph_nodes_and_broken_main_entity_detected' => static function () {
        $url=get_permalink(824);
        $page=['@type'=>'WebPage','@id'=>$url.'#webpage','url'=>$url,'mainEntity'=>['@id'=>$url.'#product']];
        $thing=['@type'=>'Product','@id'=>$url.'#product','name'=>'Pump','url'=>$url];
        $nodes=LocalSearchSEO\schema_unique_nodes([$page,$thing,$thing,['@type'=>'Product','url'=>$url,'@id'=>$url.'#second'],['@type'=>'WebSite','url'=>home_url('/')]],$url);
        return count($nodes)===3 && !LocalSearchSEO\graph_link_issues($nodes) && count(LocalSearchSEO\graph_link_issues([$page]))===1;
    },
    'breadcrumb_positions_and_partial_product_diagnostics' => static function () {
        $crumb=['@type'=>'BreadcrumbList','itemListElement'=>[['name'=>'Root','position'=>1,'item'=>home_url('/')],['name'=>'Here','position'=>3]]];
        $product=['@type'=>'Product','offers'=>['price'=>'2.00']];
        $notes=implode(' ',array_merge(LocalSearchSEO\schema_entity_checks($crumb),LocalSearchSEO\schema_entity_checks($product)));
        return contains('序号不连续',$notes) && contains('缺少名称',$notes) && contains('报价缺少币种',$notes) && contains('型号',$notes);
    },
    'person_schema_and_organization_are_mutually_exclusive' => static function () {
        $old=$GLOBALS['settings'];
        $GLOBALS['settings']=['organization'=>'Team'];
        try {
            $GLOBALS['options']['llq_site_profile']=['type'=>'person','name'=>'Writer','person_image'=>'https://example.test/p.jpg','person_profiles'=>['https://example.test/about/']];
            $nodes=LocalSearchSEO\schema_graph(0,home_url('/'),true);
            $GLOBALS['options']['llq_site_profile']=['type'=>'none'];
            $none=LocalSearchSEO\schema_graph(0,home_url('/'),true);
            return array_column($nodes,'@type')===['Person','WebSite','WebPage'] && $nodes[0]['@id']===$nodes[1]['publisher']['@id']
                && !empty($nodes[0]['sameAs']) && !empty($nodes[0]['image']) && array_column($none,'@type')===['WebSite','WebPage'] && !isset($none[0]['publisher']);
        } finally {unset($GLOBALS['options']['llq_site_profile']);$GLOBALS['settings']=$old;}
    },
    'distinct_variants_are_not_duplicates_and_real_conflicts_show_both_sources' => static function () {
        $a=['@type'=>'Product','url'=>home_url('/catalog/'),'sku'=>'V-1','name'=>'First','@id'=>'#v1'];
        $b=array_replace($a,['sku'=>'V-2','@id'=>'#v2']);
        $c=array_replace($a,['name'=>'Changed']);
        $script=static function($entry,$owner){ return '<script type="application/ld+json" class="'.$owner.'">'.json_encode($entry).'</script>'; };
        [$fields,$issues]=LocalSearchSEO\inspection_parse($script($a,'yoast-schema-graph').$script($b,'rank-math-schema'),['x-robots-tag'=>[]],home_url('/catalog/'));
        if ($issues || count($fields['schema'])!==2) {return false;}
        [$fields,$issues]=LocalSearchSEO\inspection_parse($script($a,'yoast-schema-graph').$script($c,'rank-math-schema'),['x-robots-tag'=>[]],home_url('/catalog/'));
        $msg=implode(' ',$issues);
        return contains('Yoast SEO',$msg) && contains('Rank Math',$msg) && contains('name 不一致',$msg);
    },
    'quantities_use_exact_scale_and_safe_case' => static function () {
        $key='LocalSearchSEO\\measurement_key';
        foreach ([['150 ml','150 mL'],['150.00毫升','0.150 L'],['0.001 kg','1 g'],['1.0cm','10 mm'],['+000.000 L','-0 毫升'],["150\u{00A0}ml",'150mL']] as [$a,$b]) {
            if ($key($a)!==$key($b)) {return false;}
        }
        foreach ([['150 ml','160 ml'],['150 ml','150 ML'],['1 g','1 G'],['1 mm','1 mL'],['1 mW','1 MW'],['1 L (冷)','1 L (热)'],['12–14 ml','14 ml'],['0.00000000000000001 kg','0 kg']] as [$a,$b]) {
            if ($key($a)===$key($b)) {return false;}
        }
        return $key('150ml','型号')!==$key('150mL','型号') && $key('150ml','SKU')!==$key('150mL','SKU');
    },
    'product_uses_first_raw_spelling_and_blocks_actual_difference' => static function () {
        $post=(object)['ID'=>920,'post_type'=>'sample_product','post_title'=>'Gauge','post_excerpt'=>'','post_content'=>'<table><tr><td>容量</td><td>150 mL</td></tr></table>'];
        $GLOBALS['filters']['llq_seo_product_data']=static function(){return ['model'=>'Y-1','properties'=>[['name'=>'容量','value'=>'150 ml']]];};
        try {
            $node=LocalSearchSEO\schema_product_node($post,get_permalink(920),'Gauge',[],[]);
            $post->post_content=str_replace('150','160',$post->post_content);
            return ($node['additionalProperty'][0]['value']??'')==='150 ml' && count($node['additionalProperty'])===1
                && !LocalSearchSEO\schema_product_node($post,get_permalink(920),'Gauge',[],[]);
        } finally {unset($GLOBALS['filters']['llq_seo_product_data']);}
    },
    'geo_equivalent_units_do_not_raise_false_conflict' => static function () {
        $pairs=[];$items=[];
        foreach(['150 mL','0.15 L','160 ml'] as $i=>$v) {
            $ctx=['kind'=>'product','model'=>'AA-1','identity'=>'item','facts'=>[['name'=>'容量','value'=>'150毫升','source'=>'']],
                'record'=>['source'=>'Catalog','properties'=>[['name'=>'容量','value'=>'150 ml']]]];
            $html='<main>AA-1<table><tr><th>型号</th><td>AA-1</td></tr><tr><th>容量</th><td>'.$v.'</td></tr></table></main>';
            $pairs[$i]=[];
            $r=LocalSearchSEO\geo_page_report($html,[],$ctx,true,$pairs[$i]);
            if (array_unique(array_column($r['findings'],'status'))!==[$i===2?'待核对':'通过']) {return false;}
            $items[]=['id'=>$i+1,'geo_findings'=>[]];
        }
        LocalSearchSEO\geo_compare_pages($items,$pairs);
        return array_map(static function($row){return count($row['geo_findings']);},$items)===[1,1,2];
    },
    'heading_levels_allow_siblings_and_returning_to_ancestors' => static function () {
        foreach ([[0,1],[0,2],[2,2],[2,3],[3,4],[4,5],[5,6],[6,2],[4,3],[1,1]] as [$before,$next]) {
            if (''!==LocalSearchSEO\heading_gap_label($before,$next)) return false;
        }
        foreach ([3,4,5,6] as $first) {
            if (!contains('首个标题 H'.$first,LocalSearchSEO\heading_gap_label(0,$first))) return false;
        }
        return LocalSearchSEO\heading_gap_label(2,4)==='H2 → H4'
            && LocalSearchSEO\heading_gap_label(1,3)==='H1 → H3'
            && contains('主标题后置',LocalSearchSEO\heading_gap_label(2,1));
    },
    'public_outline_reaches_coverage_and_website_review_without_overwriting_h1' => static function () {
        $html='<body><main><article><h1>Guide</h1><h2>Chapters</h2>'
            .'<div class="elementor-widget-heading"><h4><em>Installation</em></h4></div>'
            .'<h6>Details</h6><h2>Appendix</h2></article></main></body>';
        $context=['kind'=>'post'];
        [$fields]=LocalSearchSEO\inspection_parse($html,[],get_permalink(34),$xpath);
        $checks=LocalSearchSEO\public_content_report($xpath,$fields,get_permalink(34),$context)['checks'];
        $by_rule=array_column($checks,null,'rule');
        $outline=$by_rule['public_headings'];
        $sample=['id'=>34,'time'=>time(),'observed_html'=>true,'status'=>'未验证','audit_only'=>true,'content_checks'=>$checks];
        $rows=LocalSearchSEO\audit_screen_rows([34=>['id'=>34,'issues'=>[]]],[$sample],['pending'=>0,'stale'=>false]);
        $review=LocalSearchSEO\coverage_review($xpath,$fields,$context,$checks);
        return $by_rule['public_h1']['status']==='提示' && $outline['count']===2
            && contains('第 3 个标题 · H2 → H4「Installation」',$outline['detail'])
            && contains('H4 → H6',$outline['detail']) && !contains('H6 → H2',$outline['detail'])
            && $review['heading']===$outline['detail']
            && LocalSearchSEO\coverage_priority(['fresh'=>true,'title'=>['count'=>1],'review'=>$review])==='review'
            && LocalSearchSEO\public_audit_flags($sample)===['public_headings'] && $rows[34]['status']==='review'
            && LocalSearchSEO\audit_row_matches($rows[34],['audit_issue'=>'public_headings']);
    },
    'public_outline_ignores_navigation_recommendations_and_hidden_sections' => static function () {
        $html='<body><header><h5>Site</h5></header><main><h1>Guide</h1><h2>Chapters</h2>'
            .'<aside><h5>Other</h5></aside><nav><h6>Links</h6></nav><section class="related products"><h6>More</h6></section>'
            .'<div hidden><h5>A</h5></div><template><h6>B</h6></template><section aria-hidden="true"><h6>C</h6></section>'
            .'<h5 style="display: none !important">D</h5><h3>Part</h3><h2>More</h2><footer><h6>Footer</h6></footer>'
            .'</main></body>';
        [$fields]=LocalSearchSEO\inspection_parse($html,[],get_permalink(34),$xpath);
        $checks=LocalSearchSEO\public_content_report($xpath,$fields,get_permalink(34),['kind'=>'page'])['checks'];
        return !in_array('public_headings',array_column($checks,'rule'),true);
    },
    'public_outline_caps_examples_and_skips_archive_cards' => static function () {
        $html='<body><main><h4>First</h4><h1>Late</h1>'.str_repeat('<h2>Parts</h2><h4>Item</h4>',5).'</main></body>';
        [$fields]=LocalSearchSEO\inspection_parse($html,[],get_permalink(34),$xpath);
        $checks=LocalSearchSEO\public_content_report($xpath,$fields,get_permalink(34),['kind'=>'static_home'])['checks'];
        $outline=array_column($checks,null,'rule')['public_headings'];
        $archive=LocalSearchSEO\public_content_report($xpath,$fields,get_permalink(34),['kind'=>'post_type_archive'])['checks'];
        return $outline['count']===7 && contains('首个标题 H4',$outline['detail']) && contains('主标题后置',$outline['detail'])
            && contains('仅列前四处',$outline['detail']) && !in_array('public_headings',array_column($archive,'rule'),true);
    },
    'public_heading_distinguishes_template_body_and_hidden_nodes' => static function () {
        $html='<article><h1>Notice</h1><div class="elementor-widget-heading"><h1>Notice</h1></div>'
             .'<div hidden><h1>Hidden</h1></div><div aria-hidden="true"><h1>X</h1></div><template><h1>Y</h1></template>'
             .'<h1 style="display: none!important">Z</h1></article>';
        $doc=new DOMDocument();@$doc->loadHTML($html);
        $h=LocalSearchSEO\public_heading_check(new DOMXPath($doc));
        return $h['count']===2 && $h['status']==='待核对' && contains('同名',$h['detail']) && contains('疑似模板',$h['detail'])
            && contains('构建器标题组件',$h['detail']) && !contains('Hidden',$h['detail']);
    },
    'public_h1_survives_other_batches_but_not_stale_or_fixed_reports' => static function () {
        $item=['id'=>33,'status'=>'未验证','standard'=>true,'observed_html'=>true,'chain'=>[get_permalink(33)],'requested_url'=>get_permalink(33),'time'=>time(),
            'content_checks'=>[['status'=>'待核对','rule'=>'public_h1','count'=>2,'detail'=>'2 H1','label'=>'公开主标题']]];
        $item['input_signature']=LocalSearchSEO\review_input_signature($item);
        $cache='llq_inspection_audit_1';
        try {
            $GLOBALS['samples'][$cache]=[];
            LocalSearchSEO\remember_public_audit([$item]);
            $history=LocalSearchSEO\public_audit_samples([]);
            $rows=LocalSearchSEO\audit_screen_rows([33=>['id'=>33,'issues'=>[]]],$history,['pending'=>0,'stale'=>false]);
            if ($rows[33]['status']!=='review' || !contains('时效未验证',$rows[33]['note']) || !LocalSearchSEO\audit_row_matches($rows[33],['audit_issue'=>'public_h1'])) {return false;}
            $GLOBALS['meta'][33]['_local_search_seo_title']='changed';
            if (empty(LocalSearchSEO\public_audit_samples([])[0]['needs_recheck'])) {return false;}
            $item['content_checks'][0]['status']='提示';
            LocalSearchSEO\remember_public_audit([$item]);
            return !LocalSearchSEO\public_audit_samples([]);
        } finally {unset($GLOBALS['samples'][$cache],$GLOBALS['meta'][33]);}
    },
    'public_heading_changes_require_positive_recheck' => static function () use ($row) {
        $row['content_checks']=[['label'=>'公开主标题','rule'=>'public_h1','status'=>'待核对']];
        $previous=LocalSearchSEO\review_observations($row);
        $row['content_checks'][0]['status']='提示';
        $delta=LocalSearchSEO\review_changes($previous,LocalSearchSEO\review_observations($row));
        return $delta['已解决']===['公开页 H1'];
    },
    'source_query_and_paging_boundaries' => static function () {
        $source=home_url('/catalog/');
        $second=$source.'?catalog_widget_page=2';
        return LocalSearchSEO\public_next_page($source,$second)
          && LocalSearchSEO\public_next_page($second,$source.'?catalog_widget_page=3')
          && LocalSearchSEO\public_next_page($source,$source.'page/2/')
          && !LocalSearchSEO\public_next_page($source,$source.'page/3/')
          && !LocalSearchSEO\public_next_page($second,$source.'?another_page=3')
          && !LocalSearchSEO\public_next_page($source,home_url('/checkout/page/2/'))
          && !LocalSearchSEO\public_next_page($source,'https://elsewhere.example/catalog/page/2/')
          && !LocalSearchSEO\public_source_url($source.'?preview=true')
          && !LocalSearchSEO\public_source_url($source.'?source=private&page=2')
          && !LocalSearchSEO\public_source_url(home_url('/wp-admin/'))
          && LocalSearchSEO\public_source_url(home_url('/?page_id=23'));
    },
    'observed_sources_are_deduplicated_and_scoped' => static function () {
        $dom=new DOMDocument();
        @$dom->loadHTML('<html><body><nav><a href="/bird/">Bird</a></nav><main><div class="product-grid"><a href="/bird/#top">Photo</a><a href="/bird/?utm_source=widget">Bird</a></div></main>'
           .'<aside hidden><a href="/hidden/">Hidden</a></aside><a href="https://elsewhere.example/">Outside</a>'
           .'<a href="/catalog/">Self</a><a href="?directory_page=2">Next</a><a href="?directory_page=13">Last</a></body></html>');
        $url=home_url('/catalog/');
        $r=LocalSearchSEO\public_link_sample(new DOMXPath($dom),$url,[],false);
        $key=LocalSearchSEO\audit_link_key('/bird/',$url);
        return isset($r['links'][$key]['导航'],$r['links'][$key]['列表']) && count($r['links'])===2
            && !$r['fresh'] && $r['next']===$url.'?directory_page=2';
    },
    'source_cache_failure_and_expiry' => static function () {
        $key='llq_inspection_links_1';
        $prior=$GLOBALS['samples'][$key]??false;
        $url=home_url('/guide/');
        try {
            $GLOBALS['samples'][$key]=['expired'=>['time'=>time()-3700,'url'=>$url,'links'=>[]]];
            if(LocalSearchSEO\public_link_history())return false;
            LocalSearchSEO\remember_link_sample($url,['time'=>time(),'url'=>$url,'links'=>['key'=>['页面'=>true]]]);
            if(count(LocalSearchSEO\public_link_history())!==1)return false;
            LocalSearchSEO\remember_link_sample($url,[]);
            return !LocalSearchSEO\public_link_history();
        }finally{$GLOBALS['samples'][$key]=$prior;}
    },
    'entry_recommendations_use_page_semantics' => static function () {
        return LocalSearchSEO\entry_page_kind('HTML Sitemap')==='map'
          && LocalSearchSEO\entry_page_kind('品牌内容中心')==='posts'
          && LocalSearchSEO\entry_page_kind('课程目录')==='catalog'
          && LocalSearchSEO\entry_page_kind('Service agreement')==='';
    },
    'entry_retention_and_disjoint_history' => static function () {
        $key='llq_inspection_links_1';
        $prior=$GLOBALS['samples'][$key]??false;
        try {
            $now=time();
            $rows=[];
            foreach(['a'=>50,'b'=>3700,'c'=>7*DAY_IN_SECONDS+2,'d'=>-100,'e'=>4] as $id=>$age) {
                $rows[$id]=['time'=>$now-$age,'url'=>home_url('/'.$id.'/'),'links'=>[]];
            }
            $rows['e']['failed_at']=$now;
            $GLOBALS['samples'][$key]=$rows;
            $stored=LocalSearchSEO\public_link_history(true);
            if(array_keys($stored)!==['a','b','e']||array_keys(LocalSearchSEO\public_link_history())!==['a'])return false;
            $groups=LocalSearchSEO\public_entry_groups([1=>true,2=>true,3=>true,4=>true],
                 [1=>['b'=>[],'a'=>[]],2=>['b'=>[]],3=>['e'=>[]],6=>['a'=>[]]],$stored);
            return array_keys($groups['linked'])===[1] && array_keys($groups['historical'])===[2,3] && array_keys($groups['unseen'])===[4];
        }finally{$GLOBALS['samples'][$key]=$prior;}
    },
    'entry_refetch_replaces_history_without_duplicate' => static function () {
        $key='llq_inspection_links_1';
        $prior=$GLOBALS['samples'][$key]??false;
        try {
            $url=home_url('/topics/');
            $id=LocalSearchSEO\audit_link_key($url,$url);
            $GLOBALS['samples'][$key]=[$id=>['time'=>time()-4000,'url'=>$url,'links'=>['old'=>[]]]];
            LocalSearchSEO\remember_link_sample($url,['time'=>time(),'url'=>$url,'links'=>['new'=>[]]]);
            $current=LocalSearchSEO\public_link_history(true);
            if(count($current)!==1||$current[$id]['historical']||array_keys($current[$id]['links'])!==['new'])return false;
            LocalSearchSEO\remember_link_sample($url,[]);
            return !LocalSearchSEO\public_link_history() && LocalSearchSEO\public_link_history(true)[$id]['historical'];
        }finally{$GLOBALS['samples'][$key]=$prior;}
    },
    'near_real_sketch_75_review_72_excluded' => static function () {
        $texts = [
            1 => implode(' ', range(1208,1307)),
            2 => implode(' ', array_merge(range(1208,1291),range(1608,1623))),
        ];
        $sketch = array_map(static function($text){return implode('', LocalSearchSEO\relation_signature($text));},$texts);
        $exact = array_map(static function($text){return hash('sha256',$text);},$texts);
        $pairs = LocalSearchSEO\relation_candidates($sketch,$exact);
        $groups = LocalSearchSEO\relation_refine($pairs,$texts,$exact);
        return $pairs[1][2]===75 && $groups['below'][1][2]===72 && $groups['below'][2][1]===72
            && !$groups['near'] && !$groups['near_pending'];
    },
    'model_can_supply_an_unlinked_phrase' => static function () {
        $terms=LocalSearchSEO\relation_phrases('自动气象监测仪','天气站',['WX-902','00001']);
        return $terms===['天气站','WX-902','自动气象监测仪']
          && LocalSearchSEO\relation_snippet('<p>用 WX-902 记录风速。</p>','WX-902')!==''
          && LocalSearchSEO\relation_snippet('<p>用 WX-9022 记录风速。</p>','WX-902')==='';
    },
    'source_sample_limits_and_ambiguous_pagination' => static function () {
        $dom=new DOMDocument();
        $html='<a href="?paged=2">Next</a><a href="?widget_page=2">Other listing</a>';
        for($i=1;$i<230;$i++)$html.='<a href="/item-'.$i.'/">Go</a>';
        @$dom->loadHTML('<html><body>'.$html.'</body></html>');
        $sample=LocalSearchSEO\public_link_sample(new DOMXPath($dom),home_url('/gallery/'),['kind'=>'taxonomy'],true);
        return $sample['limited'] && count($sample['links'])===200 && $sample['ambiguous'] && $sample['next']==='';
    },
    'near_secondary_review_filters_false_positives' => static function () {
        $first=implode(' ',range(120,400));
        $texts=[1=>$first,2=>$first.' change',3=>implode(' ',range(652,920))];
        $exact=array_map(static function($text){return hash('sha256',$text);},$texts);
        $m=LocalSearchSEO\relation_refine([1=>[2=>100,3=>81,4=>87],3=>[1=>81]],$texts,$exact);
        return $m['near'][1][2]>=75 && !isset($m['near'][3]) && $m['below'][1][3]<75
            && $m['below'][3][1]===$m['below'][1][3] && $m['near_pending'][1][4]===87;
    },
    'crawl_rules_groups_wildcards_case_and_end_anchor' => static function () {
        $rules="User-agent: *\nDisallow: /private\nAllow: /private/docs$\nUser-agent: googlebot\nDisallow: /topics/*/print$\nUser-agent: Googlebot\nAllow: /topics/free/print$";
        $run=static function($path,$agent='Googlebot')use($rules){return LocalSearchSEO\crawl_rule($rules,'https://example.test'.$path,$agent);};
        return contains('限制抓取',$run('/private','Baiduspider')) && contains('允许',$run('/private/docs','Baiduspider'))
          && contains('限制抓取',$run('/private/docs?x=1','Baiduspider')) && contains('未见',$run('/private'))
          && contains('未见',$run('/Private','Baiduspider')) && contains('允许',$run('/topics/free/print'))
          && contains('限制抓取',$run('/topics/a/print')) && contains('未确认',LocalSearchSEO\crawl_rule('<html>error</html>',home_url('/'),'Googlebot'));
    },
    'index_evidence_exact_url_and_positions' => static function () {
        $d='https://example.test/map.xml';
        $u='https://example.test/a/';
        $data=[$d=>['kind'=>'urlset','locations'=>[$u=>['positions'=>[3,9]]]]];
        $node=['children'=>[['document'=>$d]]];
        return LocalSearchSEO\index_map_evidence($node,$data,$u)===[$d.' · 第 3、9 项']
           && !LocalSearchSEO\index_map_evidence($node,$data,$u.'?page=2')
           && !LocalSearchSEO\index_map_evidence($node,$data,rtrim($u,'/'));
    },
    'index_blocked_and_anonymous_observations_are_distinct' => static function () {
        $rows=[['hop'=>home_url('/a/'),'listed'=>true,'rules'=>['Googlebot'=>'限制抓取 · disallow /a/']]];
        $item=['status'=>'已验证','fields'=>['X-Robots-Tag'=>[['value'=>'googlebot: noindex']],'canonical'=>[['value'=>home_url('/b/')]]]];
        $notes=implode(' ',LocalSearchSEO\index_review_notes($item,$rows));
        $item['needs_recheck']=true;
        $stale=implode(' ',LocalSearchSEO\index_review_notes($item,$rows));
        return contains('无法抓取',$notes) && contains('地图列出',$notes) && contains('其他网址',$notes)
          && contains('未验证',$stale) && !contains('地图列出',$stale);
    },
    'template_omits_absent_parts_and_repeated_brand' => static function () {
        $v=['{页面标题}'=>'蓝色手册 - 课堂','{站点名称}'=>'课堂','{型号}'=>'','{品牌}'=>''];
        return '蓝色手册 - 课堂'===LocalSearchSEO\seo_template_expand('{页面标题} | {型号} | {站点名称}',$v)
            && ''===LocalSearchSEO\seo_template_expand('产品 {型号} | {站点名称}',$v);
    },
    'share_singletons_and_repeatable_images' => static function () {
        $piece='<meta property="og:title" content="a"><meta property="og:image" content="b">';
        $body='<html><head>'.$piece.$piece.'</head><body></body></html>';
        [, $errors]=LocalSearchSEO\inspection_parse($body,['x-robots-tag'=>[]],home_url('/'));
        return contains('重复分享标签 og:title',implode(' ',$errors)) && !contains('og:image',implode(' ',$errors));
    },
    'service_software_field_gaps_are_optional' => static function () {
        $fields=['schema'=>[['value'=>json_encode(['@graph'=>[['@type'=>'Service'],['@type'=>'SoftwareApplication']]])]]];
        $help=LocalSearchSEO\public_schema_help($fields,['kind'=>'post','content_id'=>4],[]);
        return isset($help['platform'],$help['service']);
    },
    'schema_optional_gaps_do_not_fabricate_identity' => static function () {
        $ctx=['kind'=>'post','content_id'=>45];
        $fields=['schema'=>[['value'=>json_encode(['@graph'=>[['@type'=>'BlogPosting'],['@type'=>'Product']]])]]];
        $help=LocalSearchSEO\public_schema_help($fields,$ctx,[]);
        $fields['schema'][0]['value']=json_encode(['@graph'=>[['@type'=>'BlogPosting','author'=>'A','publisher'=>['@id'=>'#publisher']],['@type'=>'Product','brand'=>'B'],['@type'=>'BreadcrumbList']]]);
        return isset($help['author'],$help['publisher'],$help['brand'],$help['trail'])
           && !LocalSearchSEO\public_schema_help($fields,$ctx,[]) && !LocalSearchSEO\public_schema_help(['schema'=>[['value'=>'{']]],$ctx,[]);
    },
    'near_unicode_candidate_and_exact_suppression' => static function () {
        $body=implode('',array_map(static function($i){return "第{$i}次观测后记录天气和潮汐变化";},range(1,80)));
        $a=implode('',LocalSearchSEO\relation_signature($body));
        $b=implode('',LocalSearchSEO\relation_signature($body.'小幅补充'));
        $pairs=LocalSearchSEO\relation_candidates([1=>$a,2=>$b,3=>$a],[1=>'a',2=>'b',3=>'a']);
        return strlen($a)===256 && $pairs[1][2]>=75 && $pairs[2][1]===$pairs[1][2] && !isset($pairs[1][3]);
    },
    'unrelated_and_low_information_text_not_matched' => static function () {
        $a=LocalSearchSEO\relation_signature(implode(' ',range(1234,1520)));
        $b=LocalSearchSEO\relation_signature(implode(' ',range(6123,6810)));
        return $a && $b && !LocalSearchSEO\relation_candidates([1=>implode('',$a),2=>implode('',$b)],[])
          && !LocalSearchSEO\relation_signature('Short') && !LocalSearchSEO\relation_signature(str_repeat('一',400));
    },
    'first_difference_is_utf8_safe_and_shows_suffix' => static function () {
        $prefix=str_repeat('简要介绍',70);
        $pair=LocalSearchSEO\relation_difference($prefix.'九月',$prefix.'九日');
        $tail=LocalSearchSEO\relation_difference($prefix,$prefix.'新增');
        return strpos($pair[0],'九月')!==false && strpos($pair[1],'九日')!==false
          && strpos($tail[1],'新增')!==false && !LocalSearchSEO\relation_difference('原文','原文');
    },
    'review_score_uses_distinct_shared_samples' => static function () {
        return LocalSearchSEO\relation_score(['a'=>1,'b'=>1],['a'=>1,'c'=>1])===33
          && LocalSearchSEO\relation_score([],[])===0;
    },
    'link_advice_uses_unlinked_visible_phrases' => static function () {
        $html='<nav>Source</nav><p hidden>Source</p><a href="/">Source</a><code>Source</code><p>Resources</p>';
        return LocalSearchSEO\relation_snippet($html,'Source')===''
          && LocalSearchSEO\relation_snippet($html.'<p>New source text</p>','Source')==='New source text'
          && LocalSearchSEO\relation_phrases('A','夏令营')===['夏令营'];
    },
    'archive_explicit_preview_compared_without_post_identity' => static function () {
        $item=['status'=>'已验证','context'=>['taxonomy'=>'genre','content_id'=>null],'owners'=>['title'=>'local']];
        $obs=[['value'=>'Painting']];
        return !LocalSearchSEO\inspection_report_has_content($item)
          && LocalSearchSEO\inspection_field_conclusion('title','Painting',$obs,$item,[])['state']==='一致'
          && LocalSearchSEO\inspection_field_conclusion('title','Writing',$obs,$item,[])['state']==='待核对'
          && LocalSearchSEO\inspection_field_conclusion('description','',[],$item,[])['state']==='未发现';
    },
    'public_conflicts_survive_cache_and_only_verified_fix_clears' => static function () {
        $rows=$samples=[];
        $GLOBALS['evidence']=[];
        $GLOBALS['samples']=[];
        $GLOBALS['settings']=[];
        for ($id=101;$id<=150;++$id) {
            $rows[$id]=['id'=>$id,'issues'=>[]];
            $samples[]=['id'=>$id,'time'=>time(),'observed_html'=>true,'status'=>'未验证','errors'=>['重复 description'],
                'requested_url'=>get_permalink($id),'chain'=>[get_permalink($id)],'input_signature'=>'fixture'];
        }
        foreach (array_chunk($samples,3) as $batch) LocalSearchSEO\remember_public_audit($batch);
        $state=['pending'=>0,'stale'=>false];
        $fresh=LocalSearchSEO\audit_screen_rows($rows,[],$state);
        if (array_count_values(array_column($fresh,'status'))!==['review'=>50]) return false;
        $GLOBALS['samples']=[];
        $stale=LocalSearchSEO\audit_screen_rows($rows,[],$state);
        if (array_count_values(array_column($stale,'status'))!==['unknown'=>50]) return false;
        foreach ($samples as &$sample) $sample['errors']=[];
        unset($sample);
        LocalSearchSEO\remember_public_audit($samples);
        if (count(LocalSearchSEO\audit_pending_public())!==50) return false;
        foreach ($samples as &$sample) $sample['status']='已验证';
        unset($sample);
        $samples[0]['chain'][]=get_permalink(103);
        LocalSearchSEO\remember_public_audit($samples);
        return array_keys(LocalSearchSEO\audit_pending_public())===[101];
    },
    'map_samples_preserve_source_and_distinguish_noindex_redirect_404' => static function () {
        $urls=[get_permalink(201),get_permalink(202),get_permalink(203)];
        $GLOBALS['http_fixture']=[
            $urls[0]=>['status'=>404,'headers'=>[],'body'=>''],
            $urls[1]=>['status'=>301,'headers'=>['location'=>$urls[2]],'body'=>''],
            $urls[2]=>['status'=>200,'headers'=>['content-type'=>'text/html','cache-control'=>'no-store'],
              'body'=>'<html><head><meta name="robots" content="noindex"></head><body>Fixture</body></html>'],
        ];
        $inventory=[];
        foreach ($urls as $i=>$url) $inventory['map'.$i]=['kind'=>'urlset','locations'=>[$url=>[]]];
        $out=LocalSearchSEO\map_probe_pages($inventory);
        return $out[$urls[0]]['code']===404 && $out[$urls[0]]['source']==='map0'
            && contains('跳转至',implode(' ',$out[$urls[1]]['notes']))
            && contains('禁止索引',implode(' ',$out[$urls[2]]['notes']));
    },
    'public_related_cards_are_not_stored_body_links' => static function () {
        $dom=new DOMDocument();
        @$dom->loadHTML('<html><body><section class="related products"><a href="/related/">Related</a></section></body></html>');
        return '相关推荐'===LocalSearchSEO\public_anchor_region($dom->getElementsByTagName('a')->item(0),false);
    },
    'cache_missing_headers_do_not_prove_failure_or_freshness' => static function() {
        return LocalSearchSEO\inspection_cache_state([])==='unknown'
            && LocalSearchSEO\inspection_cache_state(['age'=>['0'],'cache-control'=>['no-cache']])==='unknown'
            && LocalSearchSEO\inspection_cache_state(['x-litespeed-cache'=>['miss']])==='fresh'
            && LocalSearchSEO\inspection_cache_state(['x-cache'=>['HIT'],'cf-cache-status'=>['MISS']])==='cached'
            && LocalSearchSEO\inspection_cache_state(['age'=>['0','55'],'x-cache'=>['MISS']])==='cached'
            && LocalSearchSEO\inspection_cache_state(['age'=>['invalid'],'x-cache'=>['MISS']])==='unknown'
            && LocalSearchSEO\inspection_cache_state(['cache-control'=>['no-store'],'x-proxy-cache'=>['STALE']])==='cached';
    },
    'external_description_uses_actual_single_value' => static function(){
        $short=[['value'=>'产品参数介绍']];
        return contains('原组件',LocalSearchSEO\public_description_advice($short,'external'))
            && ''===LocalSearchSEO\public_description_advice(array_merge($short,$short),'external')
            && ''===LocalSearchSEO\public_description_advice([['value'=>str_repeat('A',20)]],'external')
            && ''===LocalSearchSEO\public_description_advice([],'external');
    },
    'scan_batch_limits_preserve_order_and_cursor' => static function(){
        $ids=range(101,150);
        $sizes=array_fill_keys($ids,(object)['bytes'=>350000]);
        $chunk=LocalSearchSEO\audit_batch_prefix($ids,$sizes,14*MB_IN_BYTES);
        $seen=[];
        while($ids){
            $batch=LocalSearchSEO\audit_batch_prefix($ids,$sizes,14*MB_IN_BYTES);
            if(!is_array($batch)||!$batch||count($batch)>10)return false;
            $seen=array_merge($seen,$batch);$ids=array_slice($ids,count($batch));
        }
        return $seen===range(101,150) && $chunk===array_slice($seen,0,count($chunk));
    },
    'oversize_post_pauses_instead_of_being_skipped' => static function(){
        $sizes=[2=>(object)['bytes'=>32*MB_IN_BYTES]];
        return LocalSearchSEO\audit_batch_prefix([1,2,3],$sizes,16*MB_IN_BYTES)===[1]
            && is_wp_error(LocalSearchSEO\audit_batch_prefix([2,3],$sizes,16*MB_IN_BYTES))
            && LocalSearchSEO\audit_batch_prefix([2,3],$sizes,128*MB_IN_BYTES)===[2];
    },
    'public_request_filters_keep_card_names_urls_and_nested_facts' => static function() {
        $original=$_GET;
        try {
            $_GET=['rest_route'=>['malformed'],'post_id'=>'17x','source'=>'/example/%20/','test'=>'<script>'];
            $labels=[5=>['Open Graph','X Card']];
            $facts=[['prompt'=>'What size?', 'value'=>"5' 10\"", 'answer'=>"A\nB", 'source'=>'https://example.org/a%20b']];
            return LocalSearchSEO\query_has_marker('rest_route')
                && LocalSearchSEO\query_value('post_id')===''
                && LocalSearchSEO\query_value('source')==='/example/%20/'
                && LocalSearchSEO\query_value('test')===''
                && filter_var($labels,FILTER_VALIDATE_REGEXP,LocalSearchSEO\REQUEST_FORMATS)===$labels
                && filter_var($facts,FILTER_VALIDATE_REGEXP,LocalSearchSEO\REQUEST_FIELDS)===$facts
                && filter_var(['Other'],FILTER_VALIDATE_REGEXP,LocalSearchSEO\REQUEST_FORMATS)===[false]
                && filter_var("bad\x00value",FILTER_VALIDATE_REGEXP,LocalSearchSEO\REQUEST_TEXT)===false;
        } finally {$_GET=$original;}
    },
    'listing_settings_have_no_placeholder_or_malformed_rules' => static function () {
        require_once $GLOBALS['root'].'/includes/listing-admin.php';
        $GLOBALS['options'] = [];
        if (LocalSearchSEO\listing_admin_rules()!==[]) return false;
        $valid = ['primary'=>true,'total'=>3,'key'=>'shop_page'];
        $GLOBALS['options']['llq_listing_rules'] = [false,12=>$valid,45=>['key'=>'shop_page']];
        return LocalSearchSEO\listing_admin_rules()===[12=>$valid];
    },
    'listing_positive_confirmation_and_single_url_only' => static function () {
        $GLOBALS['settings'] = $GLOBALS['meta'] = [];
        $GLOBALS['options'] = ['blog_public'=>1];
        $base = get_permalink(15);
        $url = $base.'?llq_pg=2';
        if (LocalSearchSEO\listing_for_url(15,$url)) return false;
        $rule = ['key'=>'llq_pg','total'=>3,'primary'=>true,'suffix'=>true,'template'=>'{描述} · 第 {页码} 页，共 {总页数} 页'];
        $GLOBALS['options']['llq_listing_rules'] = [15=>$rule];
        $p = LocalSearchSEO\listing_for_url(15,$url);
        if (!$p || LocalSearchSEO\listing_suffix($p)!=='第 2 页'
            || LocalSearchSEO\listing_description('甲',$p)!=='甲 · 第 2 页，共 3 页'
            || LocalSearchSEO\listing_graph($p)[0]['url']!==$url) return false;
        foreach (['','?llq_pg=1','?llq_pg=0','?llq_pg=02','?llq_pg=4','?llq_pg=2&sort=price','?llq_pg=2&llq_pg=3','?paged=2','?llq_pg=2#abc'] as $query) {
            if (LocalSearchSEO\listing_for_url(15,$base.$query)) return false;
        }
        return !LocalSearchSEO\listing_for_url(15,'https://other.test/page-15/?llq_pg=2')
            && !LocalSearchSEO\listing_for_url(15,get_permalink(16).'?llq_pg=2')
            && !LocalSearchSEO\listing_for_url(15,$url,['primary'=>false]+$rule);
    },
    'listing_respects_canonical_and_noindex' => static function () {
        $GLOBALS['options'] = ['blog_public'=>1];
        $rule = ['key'=>'shop_page','total'=>3,'primary'=>true];
        $url = get_permalink(15).'?shop_page=3';
        $GLOBALS['meta'] = $GLOBALS['settings'] = [];
        if (!LocalSearchSEO\listing_for_url(15,$url,$rule)) return false;
        foreach (['_local_search_seo_noindex'=>'1','_local_search_seo_canonical'=>get_permalink(21)] as $k=>$v) {
            $GLOBALS['meta'] = [15=>[$k=>$v]];
            if (LocalSearchSEO\listing_for_url(15,$url,$rule)) return false;
        }
        $GLOBALS['meta'] = [];
        $GLOBALS['settings'] = ['external'=>['canonical']];
        if (LocalSearchSEO\listing_for_url(15,$url,$rule)) return false;
        $GLOBALS['settings'] = [];
        $GLOBALS['options']['blog_public'] = 0;
        return !LocalSearchSEO\listing_for_url(15,$url,$rule);
    },
    'listing_rejects_wordpress_posts_index_and_native_parameters' => static function () {
        $GLOBALS['options'] = ['blog_public'=>1,'show_on_front'=>'page','page_for_posts'=>15];
        $rule = ['key'=>'catalog_page','primary'=>true,'total'=>3];
        if (LocalSearchSEO\listing_for_url(15,get_permalink(15).'?catalog_page=2',$rule)) return false;
        $GLOBALS['options']['show_on_front'] = 'posts';
        foreach (['page','paged'] as $key) {
            if (LocalSearchSEO\listing_for_url(15,get_permalink(15).'?'.$key.'=2',['key'=>$key]+$rule)) return false;
        }
        $GLOBALS['filters']['document_title_separator'] = static function () {return '·';};
        try {
            return LocalSearchSEO\resolve_title(15,false,null,[],'第 2 页') === 'Fixture article · Fixture site · 第 2 页';
        } finally {unset($GLOBALS['filters']['document_title_separator']);}
    },
    'listing_observation_checks_component_urls' => static function () {
        $base = get_permalink(15);
        $url = $base.'?catalog_page=2';
        $fields = static function ($target) {
            return ['canonical'=>[['value'=>$target]],'Open Graph'=>[['value'=>'og:url: '.$target]],
                    'schema'=>[['value'=>json_encode(['@type'=>'CollectionPage','url'=>$target])]]];
        };
        return count(LocalSearchSEO\pagination_observation($fields($base),$url)['notes'])===3
            && LocalSearchSEO\pagination_observation($fields($url),$url)['notes']===[]
            && !LocalSearchSEO\pagination_observation($fields($base),$base.'?view=2');
    },
    'dead_link_evidence_is_url_specific_and_independent_of_map_exclusion' => static function () {
        require_once $GLOBALS['root'].'/includes/site-links.php';
        $url = get_permalink(15);
        $GLOBALS['options'] = ['llq_map_exclusions'=>['urls'=>[$url],'terms'=>['genre'=>[8]]]];
        $state = ['run'=>'links','cursor'=>1,'links_version'=>1];
        $cache = LocalSearchSEO\coverage_part($state,0);
        $source = get_permalink(18);
        $rows = [['url'=>$url,'code'=>404,'map_context'=>['content_id'=>15]],
                 ['url'=>get_permalink(16),'code'=>410,'map_context'=>['taxonomy'=>'genre','object_id'=>8]],
                 ['url'=>get_permalink(17),'first_code'=>301,'code'=>404]];
        $GLOBALS['samples'][$cache] = [['final'=>$source,'anchors'=>['data'=>json_encode([home_url('/?p=15')=>1,rtrim($url,'/')=>1])]]];
        LocalSearchSEO\coverage_map_evidence($rows,$state);
        if (empty($rows[0]['map_excluded']) || !empty($rows[0]['broken_sources']) || $rows[0]['retired_http']!==404
            || empty($rows[1]['map_excluded']) || $rows[1]['retired_http']!==410 || isset($rows[2]['retired_http'])) return false;
        $GLOBALS['samples'][$cache][0]['anchors']['data'] = json_encode([$url.'#part'=>1,$url=>1]);
        LocalSearchSEO\coverage_map_evidence($rows,$state);
        return $rows[0]['broken_sources']===[$source=>$source] && empty($rows[1]['broken_sources']);
    },
    'canonical_uses_link_header_only_for_current_response' => static function () {
        $url = get_permalink(122);
        $next = get_permalink(123);
        $GLOBALS['transport_calls'] = [];
        $GLOBALS['http_fixture'][$url]=['status'=>301,'headers'=>['location'=>$next,'link'=>'<https://example.test/old/>; rel=canonical']];
        $GLOBALS['http_fixture'][$next]=['headers'=>['link'=>'<https://example.test/asset>; rel=preload; title="prefix, rel=canonical", <./>; rel="canonical"', 'content-type'=>'text/html'],
          'body'=>'<html><head><link rel="canonical" href="./"></head><body>News</body></html>'];
        $fetch=LocalSearchSEO\inspection_fetch($url,microtime(true)+5);
        unset($GLOBALS['http_fixture'][$url],$GLOBALS['http_fixture'][$next]);
        [$fields,$errors]=LocalSearchSEO\inspection_parse($fetch['body'],$fetch['headers'],$next);
        return count($GLOBALS['transport_calls'])===2 && $fetch['hops'][0]['canonical']===['https://example.test/old/']
            && $fetch['headers']['canonical-link']===['./'] && LocalSearchSEO\canonical_agreement($fields['canonical']) && !$errors;
    },
    'canonical_disagreement_and_valid_base' => static function () {
        $url=get_permalink(12);
        $html='<html><head><base href="https://example.test/else/"><link rel="canonical" href="./"></head></html>';
        [$fields,$errors]=LocalSearchSEO\inspection_parse($html,['link'=>'<./>; rel=canonical'],$url);
        return array_column($fields['canonical'],'value')===['https://example.test/else/',$url]
            && in_array('Canonical 指向冲突',$errors,true);
    },
    'header_canonical_only_malformed_cross_origin_no_follow' => static function () {
        $html='<html><head><title>Test</title></head></html>';
        $before=$GLOBALS['transport_calls'];
        [$fields,$issues]=LocalSearchSEO\inspection_parse($html,['link'=>'<https://elsewhere.test/index?p=a,b>; title="x; y"; rel="canonical"'],home_url('/'));
        [, $bad]=LocalSearchSEO\inspection_parse($html,['link'=>'<x>; anchor="/alternate"; rel=canonical'],home_url('/'));
        return $fields['canonical'][0]['value']==='https://elsewhere.test/index?p=a,b' && !$issues && $bad && $before===$GLOBALS['transport_calls'];
    },
    'device_compare_requests_opt_in_and_never_records_raw_body' => static function () {
        $url=get_permalink(889);
        $GLOBALS['meta']=$GLOBALS['settings']=[];
        $GLOBALS['options']=['blog_public'=>1];
        $head=['content-type'=>'text/html','cache-control'=>'no-store'];
        $GLOBALS['http_fixture'][$url]=['headers'=>$head,'body'=>'<html><head><title>One</title></head><body><main>Ordinary public sample</main></body></html>'];
        $GLOBALS['mobile_fixture'][$url]=['headers'=>$head,'body'=>'<html><head><title>Two</title><meta name="bingbot" content="noindex"></head><body><main>UniqueBodyMarker<a href="/articles/">Read</a><img src="a.jpg" alt="Map"></main></body></html>'];
        $GLOBALS['transport_calls']=[];
        $before=$GLOBALS['business_writes']??[];
        $normal=LocalSearchSEO\inspection_collect(['889'])[0];
        if (isset($normal['mobile_response']) || count($GLOBALS['transport_calls'])!==1) return false;
        $r=LocalSearchSEO\inspection_collect(['889'],'',false,false,12,true)[0];
        $rows=array_column($r['content_checks'],null,'label');
        $m=$rows['手机与桌面'];
        if(count($GLOBALS['transport_calls'])!==3 || $m['status']!=='待核对' || isset($r['desktop']) || contains('UniqueBodyMarker',serialize($r))) return false;
        foreach(['标题不同','索引与跟随不同','主要文字不同','内容图片说明不同','站内链接不同','viewport'] as $hint)if(!contains($hint,$m['detail']))return false;
        foreach ([1,2] as $i) if($GLOBALS['transport_calls'][$i][1]['cookies']!==[] || $GLOBALS['transport_calls'][$i][1]['redirection']!==0) return false;
        $GLOBALS['mobile_fixture'][$url]['headers']=['content-type'=>'text/html'];
        $r=LocalSearchSEO\inspection_collect(['889'],'',false,false,12,true)[0];
        if (array_column($r['content_checks'],null,'label')['手机与桌面']['status']!=='未验证')return false;
        $GLOBALS['mobile_fixture'][$url]=['status'=>302,'headers'=>['location'=>'https://elsewhere.test/']];
        $r=LocalSearchSEO\inspection_collect(['889'],'',false,false,12,true)[0];
        unset($GLOBALS['http_fixture'][$url],$GLOBALS['mobile_fixture'][$url]);
        return count($GLOBALS['transport_calls'])===7 && $r['mobile_response']['code']===302
            && array_column($r['content_checks'],null,'label')['手机与桌面']['status']==='未验证' && $before===($GLOBALS['business_writes']??[]);
    },
    'lastmod_and_clock_evidence_independent_of_url_validation' => static function () {
        $dates=['2023-01-01','2025-02-30','2099-05-04','2020-01-01T19:02:45+08:00','bad','','double'];
        $xml='<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach($dates as $i=>$d) $xml.='<url><loc>'.get_permalink($i+1).'</loc>'.($d==='double'?'<lastmod>2022-03-14</lastmod><lastmod>2020-01-01</lastmod>':($d?'<lastmod>'.$d.'</lastmod>':'')).'</url>';
        $map=LocalSearchSEO\sitemap_parse_xml($xml.'</urlset>');
        $item=['observed_html'=>true,'chain'=>[get_permalink(1)],'date_evidence'=>['dateModified'=>'2025-01-01']];
        LocalSearchSEO\review_map_dates($item,[$map]);
        $d=$map['dates'];
        return $map['invalid']===0 && $d['valid']===2 && $d['invalid']===2 && $d['future']===1 && $d['multiple']===1 && $d['missing']===1
            && $item['content_checks'][0]['label']==='地图时间滞后';
    },
    'date_evidence_and_material_toggle' => static function () {
        $checks=LocalSearchSEO\date_evidence_checks(['datePublished'=>'2022-01-01','dateModified'=>'2024-01-01','页面更新'=>'2023-01-02']);
        $key=static function($css,$text){return LocalSearchSEO\material_builder_key(json_encode([['widgetType'=>'heading','settings'=>['title'=>$text,'color'=>$css]]]));};
        $entry=['lastmod'=>'2022-09-06'];
        return $checks[0]['status']==='待核对' && $key('red','A')===$key('blue','A') && $key('red','A')!==$key('red','B')
            && LocalSearchSEO\schema_sitemap_date($entry,(object)['ID'=>55])===$entry;
    },
    'public_quality_detects_soft_errors_without_mechanical_penalties' => static function () {
        $check=static function($title,$content){
            $url=get_permalink(11);
            $html='<html><head><title>'.$title.'</title></head><body><main>'.$content.'</main></body></html>';
            [$fields]=LocalSearchSEO\inspection_parse($html,[],$url,$dom);
            return array_column(LocalSearchSEO\public_content_report($dom,$fields,$url,['kind'=>'page'])['checks'],'rule');
        };
        return in_array('quality_soft404',$check('Catalogue','<h1>Page not found</h1><p>This item no longer exists.</p>'),true)
            && !in_array('quality_soft404',$check('How to fix 404','<h1>Fixing 404 issues</h1><p>Page not found</p>'),true)
            && !in_array('quality_soft404',$check('Article','<h1>暂时缺货</h1>'),true)
            && in_array('quality_empty',$check('Landing','<div id="app"></div>'),true)
            && in_array('quality_interactive',$check('List','<button data-next="/list/">Next</button>'),true)
            && in_array('quality_slot_标题',$check('List | {品牌}','<h1>List</h1>'),true)
            && in_array('quality_download',$check('Download','<p>Test</p>'),true)
            && in_array('quality_repeat',$check('Home | Brand | Brand','<p>Test</p>'),true);
    },
    'template_copy_excludes_variants_and_unconfirmed_responses' => static function () {
        $rows=[];
        foreach(range(1,5) as $i) $rows[$i]=['fresh'=>$i!==4,'object'=>'post:'.$i,'map_context'=>['type'=>'post','variant'=>$i===5],
            'title'=>['value'=>'Extensive product information '.$i,'key'=>'tag'.$i]];
        LocalSearchSEO\quality_template_groups($rows,array_keys($rows));
        return !empty($rows[1]['quality']) && !empty($rows[3]['quality']) && empty($rows[4]['quality']) && empty($rows[5]['quality']);
    },
    'active_dual_identifies_candidates_without_assigning_owner' => static function () {
        define('WPSEO_VERSION', '26.1');
        define('RANK_MATH_VERSION', '1.0.283');
        $GLOBALS['settings'] = [];
        $GLOBALS['meta'] = [];
        $GLOBALS['options'] = [];
        return LocalSearchSEO\output_seo_providers() === ['Yoast SEO', 'Rank Math']
            && LocalSearchSEO\output_owner('canonical', 12) === 'unknown'
            && !LocalSearchSEO\owns_output('schema', 12)
            && contains('负责方未确认', LocalSearchSEO\output_status_text('title', 12, []));
    },
];

function wp_strip_all_tags($text) { return strip_tags($text); }

$cases = in_array('--replay-only', $argv, true) ? $replay : $replay + $contracts;
$results = [];
foreach ($cases as $name => $run) {
    try {
        $results[$name] = (bool) $run();
    } catch (Throwable $error) {
        $results[$name] = false;
        fwrite(STDERR, $name . ': ' . $error->getMessage() . PHP_EOL);
    }
}
echo json_encode($results, JSON_PRETTY_PRINT) . PHP_EOL;
exit(in_array(false, $results, true) ? 1 : 0);
}
