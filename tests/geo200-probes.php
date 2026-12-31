<?php
/** Shares the inspection suite's WordPress stand-ins and real DOM parser. No network. */
use LocalSearchSEO as SEO;

if ( 'cli' !== PHP_SAPI || ! defined( 'ABSPATH' ) ) { exit; }

function geo_check_case( $passed, $name ) {
	if ( ! $passed ) { throw new RuntimeException( 'GEO 2.0: ' . $name ); }
	++$GLOBALS['geo_checks'];
}

function geo_read_fixture( string $html, array $extra = array() ): array {
	return SEO\geo_page_report( '<main>' . $html . '</main>', array(), $extra + array( 'kind' => 'article', 'model' => '' ), true );
}

$geo_checks = 0;
foreach ( array(
	'<div>请先到 <strong>网上大厅</strong> 提交您希望办理预约的时间。</div>',
	'<div class="answer"><span>Delivery and documentation are included.</span></div>',
	'<section>在详情页底部填写报名表，提交后等待通知。</section>',
	'<h3>第一步</h3><p>请预约时间并携带申请材料。</p>',
	'<h3>Step 1</h3><p>Submit a new application.</p>',
	'<p>点击右侧的导出按钮保存当前表格。</p>',
) as $answer ) {
	$r = geo_read_fixture( '<h2>如何办理申请？</h2>' . $answer );
	geo_check_case( 1 === $r['reader']['answers'] && ! $r['reader']['issues'], 'read an answer with simple markup or numbered step' );
}
foreach ( array(
	'<details><summary>如何办理申请？</summary></details><p>以下是页面最后的公司和地址资料。</p>',
	'<h3>如何报名？</h3><h2>其他业务</h2><p>这是其他业务的介绍。</p>',
	'<h2>费用是多少？</h2><p>详情请咨询。</p>',
	'<h2>费用是多少？</h2><div><a href="/sales/"><span>联系销售了解更多详情</span></a></div>',
	'<h2>费用是多少？</h2><div><span><a href="/sales/">详情请联系销售</a></span></div>',
) as $markup ) {
	$r = geo_read_fixture( $markup );
	geo_check_case( 0 === $r['reader']['answers'] && in_array( 'reader:answer', array_column( $r['reader']['issues'], 'rule' ), true ), 'never borrow a different section or a bare CTA' );
}
$r = geo_read_fixture( '<h2>需要预约吗？</h2><div data-nosnippet><p>可以。</p></div>' );
geo_check_case( 1 === $r['reader']['answers'] && in_array( 'reader:snippet', array_column( $r['reader']['issues'], 'rule' ), true ), 'short visible answer still warns about restricted snippets' );
geo_check_case( ! in_array( 'reader:answer-text', array_column( $r['reader']['signals'], 'rule' ), true ), 'no unqualified success for restricted evidence' );
$r = geo_read_fixture( '<h2>如何报名？</h2><div><section><p>请在活动页完成预登记。</p></section></div>' );
geo_check_case( 2 === $r['reader']['blocks'] && 1 === $r['reader']['answers'], 'avoid duplicate wrappers' );
$r = geo_read_fixture( '<details><summary>需要付费吗？</summary><div><strong>不需要。</strong></div></details><details><summary>何时开放？</summary>每个工作日上午九点开放。</details>' );
geo_check_case( 2 === $r['reader']['answers'] && 2 === $r['reader']['questions'], 'folded text belongs to its own question' );
$r = geo_read_fixture( '<h2>如何报名？</h2>' . str_repeat( '<p>请在活动页申请。</p>', 660 ) );
geo_check_case( 240 === $r['reader']['blocks'] && in_array( 'reader:partial', array_column( $r['reader']['issues'], 'rule' ), true ), 'large input keeps the safety limit and partial warning' );
$plain = geo_read_fixture( '<h2>安装</h2><p>请使用系统设置菜单中的安装向导。</p>' );
geo_check_case( ! $plain['reader']['issues'] && 'reader:section' === SEO\geo_page_items( $plain )[0]['rule'], 'no prerequisite metadata, key or FAQ' );
geo_check_case( ! $plain['reader']['questions'], 'ordinary headings are not questions' );
$test = geo_read_fixture( '<h2>怎样提交？</h2><p>打开左侧的申请菜单，点击提交按钮。</p><details><summary>能撤回吗？</summary>可以。</details>' );
geo_check_case( 2 === $test['reader']['answers'] && ! $test['reader']['issues'], 'existing details and sections without retyping' );
$test = geo_read_fixture( '<h2>哪里办理？</h2><p hidden>位置在本市的市政大厅三楼。</p><nav>导航条</nav><footer><p>页脚不应成为任何回答。</p></footer>' );
geo_check_case( 0 === $test['reader']['answers'] && 'reader:answer' === $test['reader']['issues'][0]['rule'], 'hidden answers, navigation and footer' );
$home = geo_read_fixture( '<h2>从哪里开始？</h2><p><a href="/start">所有文章与说明文档</a></p>', array( 'home' => true ) );
geo_check_case( ! $home['reader']['issues'] && ! $home['reader']['questions'], 'navigation has no FAQ requirement' );
$test = geo_read_fixture( '<h2>怎样预约？</h2><p>点击此处了解更多详细信息。</p>' );
geo_check_case( 0 === $test['reader']['answers'], 'CTA alone is not an answer' );
$test = geo_read_fixture( '<h2>怎样预约？</h2><h2>能退订吗？</h2><p>可以。</p>' );
geo_check_case( 1 === $test['reader']['answers'] && 1 === count( $test['reader']['issues'] ), 'missing first response' );
$test = geo_read_fixture( '<p>点击右侧的导出按钮保存当前表格。</p>', array( 'page_title' => '怎样导出？' ) );
geo_check_case( 'reader:title-intro' === $test['reader']['signals'][0]['rule'], 'post title and opening can be checked directly' );
$test = geo_read_fixture( '<p>总重量为 55。同比增长 20%。</p><p><a href="/other/">参考资料</a></p>' );
geo_check_case( array( 'reader:unit', 'reader:claim' ) === array_column( $test['reader']['issues'], 'rule' ), 'unrelated link cannot support another paragraph' );
$test = geo_read_fixture( '<p>总重量为 55 kg。同比增长 20%，<a href="/report/">检测报告</a></p>' );
geo_check_case( ! $test['reader']['issues'], 'nearby source and units' );
$test = geo_read_fixture( '<p>处理速度提高了 50%，<a href="/buy">购买</a></p>' );
geo_check_case( 'reader:claim' === $test['reader']['issues'][0]['rule'], 'sales link is not a source' );
$test = geo_read_fixture( '<p>所有版本支持导出。</p><table><tr><th>套餐</th><th>导出</th></tr><tr><th>免费版</th><td>不支持</td></tr></table>' );
geo_check_case( 'reader:plan' === $test['reader']['issues'][0]['rule'] && '所有版本支持导出。' === $test['reader']['issues'][0]['other'], 'retain both conflicting passages' );
$test = geo_read_fixture( '<p>标准版支持导出。</p><p>免费版不支持导出。</p>' );
geo_check_case( ! $test['reader']['issues'], 'different plans can disagree' );
$test = geo_read_fixture( '<p>报名截止日期：2020年1月1日。</p><p>2019 年的客户故事</p>' );
geo_check_case( array( 'reader:date' ) === array_column( $test['reader']['issues'], 'rule' ), 'explicit expired deadline only' );
$test = geo_read_fixture( '<p>报告于 2001 年发布。</p><p>报名截止日期：2099年2月30日。</p>' );
geo_check_case( ! $test['reader']['issues'], 'historical and invalid dates do not create expiry claims' );
$test = geo_read_fixture( '<section data-nosnippet><p>这段用户可见的文字设置了摘要限制。</p></section><p>这段普通内容没有限制。</p>' );
geo_check_case( 'reader:snippet' === $test['reader']['issues'][0]['rule'] && false === strpos( $test['reader']['issues'][0]['quote'], '普通' ), 'snippet evidence is scoped' );
$test = geo_read_fixture( '<p>' . str_repeat( '很长的正文', 120 ) . '</p>' );
geo_check_case( '未验证' === $test['reader']['issues'][0]['status'], 'no all clear for an incomplete paragraph' );
$test = geo_read_fixture( str_repeat( '<p>可定位的普通正文段落。</p>', 260 ) );
geo_check_case( 240 === $test['reader']['blocks'] && '未验证' === $test['reader']['issues'][0]['status'], 'bounded page scan is explicit' );
$test = geo_read_fixture( '<p>测量开始前先断开电源，再确认已关闭自动启动开关。</p>' );
$lead = $test['reader']['lead'];
geo_check_case( ! SEO\geo_missing_passage( $lead, '正文 ' . $lead ), 'same passage' );
geo_check_case( 'reader:visibility' === SEO\geo_missing_passage( $lead, '另一份说明' )['rule'], 'missing public introduction' );
geo_check_case( ! SEO\geo_missing_passage( '目录', '正文' ), 'no short intro false alarm' );
foreach ( array( '本服务仅覆盖杭州。客户总部位于苏州。' => false, '本服务覆盖苏州。' => true, '我们不覆盖苏州。' => false, '苏州客户只能使用远程支持。' => false ) as $text => $pass ) {
	geo_check_case( $pass === SEO\geo_fact_in_prose( $text, '服务地区', '苏州' ), 'service role ' . $text );
}
$left = 1000;
$widgets = array( array( 'elements' => array(
	array( 'widgetType' => 'accordion', 'settings' => array( 'tabs' => array( array( 'tab_title' => '怎样提交？', 'tab_content' => '打开左侧申请菜单并点击提交按钮。' ) ) ) ),
	array( 'widgetType' => 'text-editor', 'settings' => array( '__dynamic__' => array( 'editor' => 'contact' ), 'editor' => 'not actual text' ) ),
	array( 'widgetType' => 'html', 'settings' => array( 'html' => 'do not run' ) ),
) ) );
$html = SEO\geo_widget_content( $widgets, $left );
geo_check_case( false === strpos( $html, 'not' ) && 1 === geo_read_fixture( $html )['reader']['answers'], 'allowlisted builder fields only' );
$bots = "User-agent: OAI-SearchBot\nDisallow: /private/\nAllow: /private/docs/\nUser-agent: GPTBot\nDisallow: /\nUser-agent: Google-Extended\nDisallow: /\n";
geo_check_case( 0 === strpos( SEO\crawl_rule( $bots, home_url( '/private/a' ), 'OAI-SearchBot' ), '限制抓取' ) && 0 !== strpos( SEO\crawl_rule( $bots, home_url( '/private/docs/' ), 'OAI-SearchBot' ), '限制抓取' ), 'specific path and exception' );
$notes = SEO\index_review_notes( array(), array( array( 'rules' => array( 'OAI-SearchBot' => '限制抓取', 'GPTBot' => '限制抓取', 'Google-Extended' => '限制抓取' ) ) ) );
geo_check_case( false !== strpos( implode( '', $notes ), 'OAI-SearchBot' ) && false === strpos( implode( '', $notes ), 'GPTBot' ) && false === strpos( implode( '', $notes ), 'Google-Extended' ), 'training preference is not a search error' );
$pages = $parameters = array();
foreach ( array( array( 'v3', '12 GB' ), array( 'v3', '14 GB' ), array( 'v2', '10 GB' ), array( '', '18 GB' ) ) as $i => $pair ) {
	$markup = '<main><table><tr><th>软件名称</th><td>云端助手</td></tr><tr><th>版本</th><td>' . $pair[0] . '</td></tr><tr><th>空间</th><td>' . $pair[1] . '</td></tr></table></main>';
	$parameters[$i] = array();
	SEO\geo_page_report( $markup, array(), array( 'kind' => 'general', 'model' => '' ), true, $parameters[$i] );
	$pages[] = array( 'id' => $i + 1, 'geo_findings' => array() );
}
SEO\geo_compare_pages( $pages, $parameters );
geo_check_case( array( 1, 1, 0, 0 ) === array_map( 'count', array_column( $pages, 'geo_findings' ) ), 'compare labelled versions without a manual id, never mix versions' );
geo_check_case( '待核对' === $pages[0]['geo_findings'][0]['status'] && false !== strpos( $pages[0]['geo_findings'][0]['evidence'], '14 GB' ), 'automatic comparison preserves both values for review' );
// Regression: saved and public evidence must agree even with a theme-injected heading.
$story = '<p class="journal-article-crumb"><a href="/">首页</a> / <a href="/docs/">文档</a> / <a href="/start/">开始</a></p>'
	. '<p>查看<a href="/manual/">使用手册</a>了解适用范围。</p><h2>如何取消预约？</h2><p>进入服务中心的预订记录，选择取消预约。</p>';
$local = SEO\geo_page_items( geo_read_fixture( $story ) );
$live = SEO\geo_page_items( geo_read_fixture( '<h1>预约与退订指南</h1>' . $story ) );
geo_check_case( 'reader:answer-text' === $local[0]['rule'] && false === strpos( json_encode( $live, JSON_UNESCAPED_UNICODE ), '首页' ), 'breadcrumbs cannot outrank a real passage' );
geo_check_case( 'reader:link' === $local[1]['rule'] && false !== strpos( $local[1]['quote'], '使用手册' ), 'real resource link preserved' );
$merged = $local;
geo_check_case( ! SEO\geo_pair_evidence( $merged, $live ) && $merged[0]['also_public'] !== $merged[0]['location'], 'same text at different ordinal is marked in both' );
$live[0]['status'] = '待核对';
$live[1]['source'] = 'https://example.test/different/';
geo_check_case( 2 === count( SEO\geo_pair_evidence( $local, $live ) ), 'different status or citation never gets hidden' );
geo_check_case( false === strpos( SEO\geo_excerpt_without_navigation( $story ), '首页' ) && false !== strpos( SEO\geo_excerpt_without_navigation( $story ), '如何取消预约' ), 'AI excerpt omits navigation but preserves the question' );
$map = '<nav><a href="#chapter">本页导航</a></nav><h2>资源中心</h2><ul>' . str_repeat( '<li><a href="/docs/">资料目录</a> (2)</li>', 5 ) . '</ul>';
$test = geo_read_fixture( $map );
geo_check_case( 5 === $test['reader']['directory'] && ! SEO\geo_page_items( $test ), 'link directory distinguished from unreadable copy' );
geo_check_case( ! geo_read_fixture( '<p>此处提供完整的操作步骤和示意图。</p>' . $map )['reader']['directory'], 'a guide may include a directory' );
geo_check_case( ! geo_read_fixture( '<p>BRAND JOURNAL</p>' )['reader']['signals'], 'English section heading does not prove a brand identity' );
geo_check_case( empty( geo_read_fixture( '<p><a href="/">一级</a> / <a href="/a/">二级</a> / <a href="/b/">三级</a></p>' )['reader']['signals'] ), 'unmarked breadcrumb trail' );
geo_check_case( ! geo_read_fixture( '<div role="navigation"><p>处理速度提高 50%。</p></div><p>正常文字。</p>' )['reader']['issues'], 'navigation excluded from claims' );
$help = '<p><a href="/test/">规格检测资料</a> · <a href="/shop/">联系商家</a></p>';
geo_check_case( false !== strpos( SEO\geo_excerpt_without_navigation( $help ), '规格检测资料' ), 'keep legitimate pair of resource links' );
geo_check_case( 'reader:entity' === geo_read_fixture( '<table><tr><th>品牌</th><td>Example</td></tr></table>' )['reader']['signals'][0]['rule'], 'explicit entity remains supported' );
echo "GEO 2.0: $geo_checks passed\n";
