<?php
/** php tests/seo200-defaults.php — fast, read-only preview tests with local WordPress stand-ins. */
namespace LocalSearchSEO {
	function site_profile() { return array(); }
	function owns_output( $key, $id ) { return ! in_array( $key, $GLOBALS['delegated'], true ); }
	function term_owns_output( $key, $name ) { return owns_output( $key, 0 ); }
	function entity_kind( $id ) { return 'product' === get_post_type( $id ) ? 'product' : 'article'; }
	function product_record( $post, $name = null ) { return $GLOBALS['product']; }
}
namespace {
	use LocalSearchSEO as SEO;
	if ( PHP_SAPI !== 'cli' ) { exit; }
	define( 'ABSPATH', __DIR__ . '/' );
	class WP_Post {
		public $ID = 72, $post_type = 'post', $post_password = '', $post_status = 'publish';
		public $post_title = '山间步道', $post_content = '', $post_excerpt = '';
	}
	class WP_Term {
		public $name = '出行', $description = '带上适合季节的装备。', $taxonomy = 'category', $term_id = 55;
	}
	function current_theme_supports( $key ) { return $GLOBALS['supports_title']; }
	function wp_normalize_path( $path ) { return str_replace( '\\', '/', $path ); }
	function has_action( $name, $callback ) { return $GLOBALS['title_priority']; }
	function add_action( $name, $callback, $priority ) { $GLOBALS['scheduled'][] = $callback; }
	function remove_action( $name, $callback, $priority ) { $GLOBALS['removed'][] = array( $name, $callback, $priority ); }
	function did_filter( $key ) { return $GLOBALS['title_calls']; }
	function get_post( $id ) { return $id === $GLOBALS['test_post']->ID ? $GLOBALS['test_post'] : null; }
	function get_post_type( $id ) { return get_post( $id )->post_type; }
	function get_post_field( $key, $id, $scope ) { return get_post( $id )->$key; }
	function get_post_meta( $id, $key, $single ) { return $GLOBALS['test_meta'][$key] ?? ''; }
	function get_option( $key, $default = false ) { return $GLOBALS['options'][$key] ?? $default; }
	function get_bloginfo( $key, $context = '' ) { return get_option( 'blog' . $key ); }
	function apply_filters( $key, $arg ) { return $arg; }
	function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
	function strip_shortcodes( $text ) { return str_replace( '[private]', '', $text ); }
	function get_object_taxonomies() { return array(); }
	function wp_strip_all_tags( $text ) { return trim( strip_tags( $text ) ); }
	function auto_assert( $actual, $expected, string $label ) {
		if ( $actual !== $expected ) { throw new RuntimeException( $label . ': ' . json_encode( $actual, JSON_UNESCAPED_UNICODE ) ); }
		++$GLOBALS['assertions'];
	}
	$assertions = 0;
	$test_post = new WP_Post();
	$id = $test_post->ID;
	$options = array( 'blogname' => '自然通讯', 'blogdescription' => '户外装备与路线', 'show_on_front' => 'posts' );
	$test_meta = $delegated = array();
	$base = __DIR__ . '/../local-search-seo/includes/';
	foreach ( array( 'metadata', 'frontend', 'excerpt', 'content-checks', 'search-preview' ) as $file ) { require_once $base . $file . '.php'; }

	$input = array( 'title' => '', 'description' => "说明\r\n第二句" );
	$initial = array( 'title' => SEO\seo_input_signature( '' ), 'description' => SEO\seo_input_signature( "说明\n第二句" ) );
	auto_assert( SEO\seo_unchanged_overrides( $input, $initial ), array( 'title', 'description' ), 'untouched automatic and manual field both preserved' );
	auto_assert( SEO\seo_unchanged_overrides( $input, array() ), array(), 'older form can still clear' );
	auto_assert( SEO\seo_unchanged_overrides( array( 'title' => '自定义' ) + $input, $initial ), array( 'description' ), 'one changed field' );
	auto_assert( SEO\seo_unchanged_overrides( $input, array( 'title' => '' ) ), array(), 'explicit restore after same editor save' );
	$source = '';
	auto_assert( SEO\resolve_title( $id, false, null, array(), '', $source ), '山间步道 - 自然通讯', 'native title' );
	auto_assert( $source, '页面标题 + 站点名称', 'native title source' );
	$test_post->post_title = '山间步道 | 自然通讯';
	auto_assert( SEO\resolve_title( $id ), $test_post->post_title, 'brand deduplication' );
	$test_post->post_title = '山间步道';
	auto_assert( SEO\resolve_title( $id, false, null, array(), '第 2 页' ), '山间步道 - 自然通讯 - 第 2 页', 'pagination retained' );
	$test_post->post_content = '<nav>首页 / 路线</nav><h2>山间步道</h2><p class="entry-meta">时间 2025</p>'
		. '<p hidden>Private</p><p aria-hidden="true">not visible</p><p style="display:none">secret</p><pre>code</pre><button>下载</button>'
		. '<p class="post-breadcrumb"><a href="/">首页</a> / <a href="/a/">专题</a></p>'
		. '<p>晨光中的山林，适合<strong>短距离</strong>徒步。</p><script>bad()</script><style>.none{}</style>'
		. '<footer>footer</footer><p>出发前请查询天气。</p>';
	$auto = '晨光中的山林，适合短距离徒步。 出发前请查询天气。';
	auto_assert( SEO\resolve_description( $id, $source ), $auto, 'skip navigation, hidden text, code and controls' );
	auto_assert( $source, '正文提取', 'body origin' );
	auto_assert( SEO\seo_body_excerpt( '<p><a href="/buy">购买</a></p>' ), '', 'link-only' );
	auto_assert( SEO\seo_body_excerpt( '<h1>目录</h1><ul><li>含地图</li><li>含语音</li></ul>' ), '含地图 含语音', 'list fallback' );
	auto_assert( SEO\seo_body_excerpt( '<p>山间步道</p><p>行程介绍</p>', '山间步道' ), '行程介绍', 'do not repeat the title' );
	auto_assert( SEO\seo_body_excerpt( '[private]' ), '', 'shortcode is never executed' );
	auto_assert( SEO\seo_body_excerpt( '<div data-nosnippet><p>hidden</p></div><p>下一站<br>山顶</p>' ), '下一站 山顶', 'nested snippet exclusion and break' );
	auto_assert( SEO\seo_body_excerpt( '<section class="screen-reader-text"><p>skip</p></section><p>保留<em>强调</em>内容</p>' ), '保留强调内容', 'inline emphasis without spurious spaces' );
	auto_assert( SEO\seo_body_excerpt( '<p>同样的正文</p>', '同样的正文' ), '', 'title not used as sole description' );
	auto_assert( SEO\seo_body_excerpt( '<p>同样的正文</p>', '另一个标题' ), '同样的正文', 'excerpt cache separated by title' );
	auto_assert( mb_strlen( SEO\seo_body_excerpt( str_repeat( '夜间观测', 50000 ) ) ), 160, 'large UTF-8 bounded' );
	auto_assert( SEO\seo_body_excerpt( '<p>效率 50%AB &amp; 材料</p>' ), '效率 50%AB & 材料', 'entities and percent' );
	$lead = '开放实验室为学生提供入门课程，读者可以在此了解报名条件、时间安排和适用对象。';
	auto_assert( SEO\seo_body_excerpt( '<p>' . $lead . '</p><p>下一节提供操作规则。</p>' ), $lead, 'complete intro before unrelated sections' );
	auto_assert( SEO\seo_body_excerpt( $lead . "\n\n其他内容。" ), $lead, 'classic plain paragraph' );
	auto_assert( SEO\seo_body_excerpt( '<p>' . $lead . str_repeat( '附件说明', 70 ) . '</p>' ), $lead, 'drop trailing partial sentence when an introduction is complete' );
	auto_assert( SEO\seo_body_excerpt( '<h2>导航</h2><ul><li><a href="/">资料</a> (22)</li><li><a href="/go">路线</a> · <a href="/de">更多</a></li></ul>' ), '', 'do not publish a menu or archive counts' );
	auto_assert( SEO\seo_body_excerpt( '<p>下载<a href="/a">课件</a>查看讲义。</p>' ), '下载课件查看讲义。', 'keep inline links in prose' );
	auto_assert( SEO\seo_body_excerpt( '<p class="photo-caption">封面照片</p><p>介绍。</p>' ), '介绍。', 'caption omitted' );
	$test_post->post_excerpt = '这是作者自己的摘要。';
	auto_assert( SEO\resolve_description( $id, $source ), $test_post->post_excerpt, 'native excerpt first' );
	auto_assert( $source, '文章摘要', 'excerpt origin' );
	$options['llq_seo_templates']['post:post'] = array( 'title' => '{页面标题} | {目标词} | {站点名称}', 'description' => '{页面标题} — {摘要}' );
	auto_assert( SEO\resolve_title( $id, false, null, array(), '', $source ), '山间步道 | 自然通讯', 'no keyword required' );
	auto_assert( $source, '类型模板', 'template title source' );
	auto_assert( SEO\resolve_description( $id, $source ), '山间步道 — 这是作者自己的摘要。', 'description template' );
	auto_assert( $source, '类型模板', 'template description source' );
	$test_meta = array( SEO\meta_key( 'title' ) => '手动标题', SEO\meta_key( 'description' ) => '手动描述' );
	$before = $test_meta;
	auto_assert( SEO\resolve_title( $id, false, null, array(), '', $source ), '手动标题', 'manual title priority' );
	auto_assert( $source, '自定义', 'manual title source' );
	auto_assert( SEO\resolve_description( $id, $source ), '手动描述', 'manual description priority' );
	auto_assert( $source, '自定义', 'manual description source' );
	$draft = array( 'name' => '新标题', 'excerpt' => '', 'body' => '<p>未保存的段落</p>', 'focus' => '山林' );
	auto_assert( SEO\resolve_title( $id, true, $draft['name'], $draft ), '新标题 | 山林 | 自然通讯', 'unsaved title and focus' );
	auto_assert( SEO\seo_description_choice( $id, $test_post, $draft )[0], '新标题 — 未保存的段落', 'unsaved body template' );
	auto_assert( $test_meta, $before, 'no metadata changes while previewing' );
	$test_meta = array();
	$delegated = array( 'title', 'description' );
	auto_assert( SEO\resolve_title( $id ), '山间步道 - 自然通讯', 'delegated no local template' );
	auto_assert( SEO\resolve_description( $id ), '这是作者自己的摘要。', 'delegated stored preview only' );
	$delegated = array();
	$options['show_on_front'] = 'page';
	$options['page_on_front'] = (string) $id;
	$options['local_search_seo_home'] = array( 'title' => '站点首页', 'description' => '首页说明' );
	auto_assert( SEO\resolve_title( $id, false, null, array(), '', $source ), '站点首页', 'site overrides template' );
	auto_assert( $source, '首页设置', 'home title origin' );
	auto_assert( SEO\resolve_description( $id, $source ), '首页说明', 'site description' );
	$test_meta[ SEO\meta_key( 'description' ) ] = '固定页覆盖';
	auto_assert( SEO\resolve_description( $id ), '固定页覆盖', 'static page priority' );
	auto_assert( SEO\home_preview_defaults( $id )['description'], '这是作者自己的摘要。', 'reset renders automatic home excerpt' );
	auto_assert( SEO\home_preview_defaults( 0 )['description'], $options['blogdescription'], 'blog home fallback' );
	auto_assert( SEO\home_preview_defaults( 0 )['title'], '自然通讯 - 户外装备与路线', 'blog home auto title' );
	$test_post->post_password = 'protected';
	auto_assert( SEO\resolve_description( $id ), '', 'protected post' );
	$test_post->post_password = '';
	$options['show_on_front'] = 'posts';
	$test_meta = array();
	$test_post->post_type = 'product';
	$test_post->post_content = $test_post->post_excerpt = '';
	$test_post->post_title = '专业头灯';
	$product = array( 'conflicts' => array(), 'properties' => array(
		array( 'name' => '功率', 'value' => '4 W' ), array( 'name' => '库存', 'value' => '12' ),
		array( 'name' => '材料', 'value' => '铝合金' ), array( 'name' => '促销', 'value' => '30%' ),
	) );
	auto_assert( SEO\resolve_description( $id, $source ), '专业头灯 · 功率：4 W，材料：铝合金', 'public attributes without stock' );
	auto_assert( $source, '公开商品属性', 'product origin' );
	$product['model'] = 'USB-F5';
	$test_post->post_content = '<p>轻量头灯</p>';
	auto_assert( SEO\resolve_description( $id, $source ), '轻量头灯 · 型号：USB-F5，功率：4 W，材料：铝合金', 'sparse product details' );
	auto_assert( $source, '正文 + 商品属性', 'product supplement origin' );
	$test_post->post_excerpt = '用户确认';
	auto_assert( SEO\resolve_description( $id ), '用户确认', 'explicit short excerpt retained' );
	$test_post->post_content = $test_post->post_excerpt = '';
	$product['conflicts'][] = 'different versions';
	auto_assert( SEO\resolve_description( $id ), '', 'conflicting attributes' );
	$term = new WP_Term();
	$values = SEO\term_preview_defaults( $term );
	auto_assert( $values['description'], $term->description, 'native archive description' );
	auto_assert( $values['title'], '出行 - 自然通讯', 'default archive title' );
	$options['llq_seo_templates']['term:category'] = array( 'title' => '{分类} | {站点名称}', 'description' => '{分类} · {摘要}' );
	$values = SEO\term_preview_defaults( $term );
	auto_assert( $values['title'], '出行 | 自然通讯', 'taxonomy template' );
	auto_assert( $values['description'], '出行 · 带上适合季节的装备。', 'term description via template' );
	auto_assert( SEO\seo_term_defaults( $term, array( 'description' => '手填分类说明' ) )['description'], '手填分类说明', 'term manual first' );
	$delegated = array( 'title', 'description' );
	auto_assert( SEO\seo_term_defaults( $term, array() ), array(), 'external term owner' );
	foreach ( array( 'category', 'post_tag', 'catalog_topic' ) as $taxonomy ) {
		$term->taxonomy = $taxonomy;
		$values = SEO\term_preview_defaults( $term );
		auto_assert( $values['description'], $term->description, 'delegation retains the native ' . $taxonomy . ' preview' );
		auto_assert( $values['sources']['description'], 'post_tag' === $taxonomy ? '标签说明' : '分类说明', 'native source label ' . $taxonomy );
		auto_assert( SEO\seo_term_defaults( $term, array() ), array(), 'preview never takes over ' . $taxonomy );
	}
	$term->taxonomy = 'category';
	$delegated = array( 'description' );
	$values = SEO\term_preview_defaults( $term );
	auto_assert( $values['title'], '出行 | 自然通讯', 'owned title template remains active' );
	auto_assert( $values['description'], $term->description, 'never promote a delegated template to an active one' );
	$term->description = '';
	$values = SEO\term_preview_defaults( $term );
	auto_assert( $values['description'], '', 'empty term does not invent a summary' );
	auto_assert( $values['sources']['description'], '暂无分类说明', 'empty label reserved for missing explanation' );
	$delegated = array( 'title', 'description' );
	$scheduled = $removed = array();
	$supports_title = false;
	$title_priority = 1;
	$title_calls = 0;
	$base_canvas = '/plugins/local-builder/';
	$canvas = $base_canvas . 'modules/page-templates/templates/canvas.php';
	auto_assert( SEO\guard_canvas_title( $canvas ), $canvas, 'builder missing' );
	auto_assert( count( $scheduled ), 0, 'no hook without builder' );
	define( 'ELEMENTOR_PATH', $base_canvas );
	SEO\guard_canvas_title( '/theme/canvas.php' );
	auto_assert( count( $scheduled ), 0, 'unrelated template' );
	$supports_title = true;
	SEO\guard_canvas_title( $canvas );
	auto_assert( count( $scheduled ), 0, 'standard theme support' );
	$supports_title = false;
	$title_priority = false;
	SEO\guard_canvas_title( $canvas );
	auto_assert( count( $scheduled ), 0, 'missing core block title' );
	$title_priority = 1;
	auto_assert( SEO\guard_canvas_title( $canvas ), $canvas, 'preserve Canvas template' );
	auto_assert( count( $scheduled ), 1, 'specific hook only' );
	$scheduled[0]();
	auto_assert( count( $removed ), 0, 'no document title requested yet' );
	++$title_calls;
	$scheduled[0]();
	auto_assert( $removed, array( array( 'wp_head', '_block_template_render_title_tag', 1 ) ), 'suppress duplicate core title only' );
	echo "Automatic SEO: $assertions passed\n";
}
