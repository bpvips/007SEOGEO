<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function search_preview_assets(): void {
	$url = plugin_dir_url( __DIR__ ) . 'assets/';
	wp_enqueue_style( 'llq-search-preview', $url . 'search-preview.css', array(), ASSET_VERSION );
	wp_enqueue_script( 'llq-search-preview', $url . 'search-preview.js', array(), ASSET_VERSION, true );
}

/** Manual overrides are the only named inputs. The computed preview is never submitted as metadata. */
function render_search_overrides( int $id, string $mode, array $values, ?\WP_Term $term = null ): void {
	$builder = 'builder' === $mode;
	$taxonomy = 'term' === $mode && $term;
	$custom = '' !== ( $values['title'] ?? '' ) || '' !== ( $values['description'] ?? '' );
	?>
	<details class="llq-overrides" data-seo-overrides <?php echo $custom ? 'open' : ''; ?>>
		<summary>
			<span><?php esc_html_e( '自定义标题和描述', 'local-search-seo' ); ?></span>
			<small data-seo-count><?php echo $custom ? '已自定义' : '自动跟随'; ?></small>
		</summary>
		<?php foreach ( array( 'title' => '搜索标题', 'description' => '页面描述' ) as $field => $label ) :
			$input = ( $taxonomy ? 'llq-term-' : 'local-seo-' ) . $field;
			$name = ( $taxonomy ? 'llq_term' : 'local_search_seo' ) . '[' . $field . ']';
			$value = $values[$field] ?? '';
			$placeholder = 'title' === $field ? '跟随默认标题' : '跟随自动描述';
			?>
			<div class="llq-override" data-seo-key="<?php echo esc_attr( $field ); ?>">
				<?php if ( ! $builder ) : ?>
					<input type="hidden" data-seo-initial name="llq_seo_initial[<?php echo esc_attr( $field ); ?>]" value="<?php echo esc_attr( seo_input_signature( $value ) ); ?>">
				<?php endif; ?>
				<div class="llq-override-head">
					<label for="<?php echo esc_attr( $input ); ?>"><?php echo esc_html( $label ); ?><?php if ( $taxonomy ) { routing_badge( term_owns_output( $field, $term->taxonomy ) ); } ?></label>
					<button type="button" class="button-link" data-seo-reset hidden>恢复自动</button>
					<button type="button" class="button-link" data-seo-use hidden>从预览开始编辑</button>
					<button type="button" class="button-link" data-seo-undo hidden>撤销</button>
				</div>
				<?php if ( 'title' === $field ) : ?>
					<input class="widefat" type="text" id="<?php echo esc_attr( $input ); ?>" <?php if ( ! $builder ) : ?>name="<?php echo esc_attr( $name ); ?>"<?php endif; ?> placeholder="<?php echo esc_attr( $placeholder ); ?>" value="<?php echo esc_attr( $value ); ?>">
				<?php else : ?>
					<textarea class="widefat" id="<?php echo esc_attr( $input ); ?>" <?php if ( ! $builder ) : ?>name="<?php echo esc_attr( $name ); ?>"<?php endif; ?> rows="3" placeholder="<?php echo esc_attr( $placeholder ); ?>"><?php echo esc_textarea( $value ); ?></textarea>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
		<small data-seo-message role="status" aria-live="polite">留空会随内容更新。自定义后请保存。</small>
	</details>
	<?php
}

function render_post_search( \WP_Post $post, bool $builder = false ): void {
	$id = (int) $post->ID;
	render_editor_routing( $id, $builder );
	render_search_preview( $id );
	render_search_overrides( $id, $builder ? 'builder' : 'editor', array(
		'title' => meta_value( $id, 'title' ), 'description' => meta_value( $id, 'description' ),
	) );
	render_editor_check( $post );
	AI\render_setup_hint( $post );
	AI\render_tools( $post, $builder ? 'builder' : 'editor' );
}

function term_preview_ajax(): void {
	if ( 'POST' !== request_http_method() ) { wp_send_json_error( null, 405 ); }
	$id = isset( $_POST['id'] ) && is_string( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	check_ajax_referer( 'llq_term_' . $id, 'nonce' );
	if ( ! $id || ! current_user_can( 'edit_term', $id ) || ! optional_module( 'taxonomies' ) ) { wp_send_json_error( null, 403 ); }
	$term = get_term( $id );
	if ( ! $term instanceof \WP_Term || ! is_taxonomy_viewable( $term->taxonomy ) ) { wp_send_json_error( null, 403 ); }
	$draft = clone $term;
	foreach ( array( 'name' => 2048, 'description' => 65536 ) as $key => $limit ) {
		if ( ! isset( $_POST[$key] ) || ! is_string( $_POST[$key] ) ) { wp_send_json_error( null, 400 ); }
		$value = filter_var( wp_unslash( $_POST[$key] ), FILTER_VALIDATE_REGEXP, REQUEST_TEXT );
		if ( ! is_string( $value ) ) { wp_send_json_error( null, 400 ); }
		if ( strlen( $value ) > $limit ) { wp_send_json_error( null, 413 ); }
		$draft->$key = 'name' === $key ? seo_plain_text( $value ) : $value;
	}
	wp_send_json_success( term_preview_defaults( $draft ) );
}

/** The home settings form edits the site fallback. A static page override stays read-only here. */
function home_preview_defaults( int $id ): array {
	$post = $id ? get_post( $id ) : null;
	$sources = array( 'title' => '站点资料', 'description' => '受保护' );
	$title = seo_title_from_parts( array( 'title' => get_bloginfo( 'name', 'display' ), 'tagline' => get_bloginfo( 'description', 'display' ) ) );
	$description = '';
	if ( ! $post || ( '' === $post->post_password && 'private' !== $post->post_status ) ) {
		list( $description, $sources['description'] ) = seo_description_choice( $id, $post, array(), false );
	}
	return compact( 'title', 'description', 'sources' );
}

function render_search_preview( int $id, string $mode = 'editor', ?\WP_Term $term = null ): void {
	$url = $term ? get_term_link( $term ) : ( $id ? get_permalink( $id ) : home_url( '/' ) );
	$url = ! is_string( $url ) || ! $url ? '' : $url;
	$site = get_bloginfo( 'name' ) ?: wp_parse_url( home_url(), PHP_URL_HOST );
	// Do not load third-party images or contact search engines for previews.
	$icon = get_site_icon_url( 32 );
	if ( $icon && ! canonical_input( $icon ) ) { $icon = ''; }
	$labels = array( 'title' => '标题', 'description' => '描述' );
	$delegated = array();
	foreach ( $labels as $field => $label ) {
		if ( ! ( $term ? term_owns_output( $field, $term->taxonomy ) : owns_output( $field, $id ) ) ) { $delegated[] = $label; }
	}
	$sources = array();
	if ( $term ) {
		$fallback = term_preview_defaults( $term );
		$saved = (array) get_term_meta( $term->term_id, '_llq_term_search', true );
		$current = term_preview_overrides( $fallback, $saved );
		$title = $current['title'];
		$description = $current['description'];
		$sources = $current['sources'];
	} else {
		$title = resolve_title( $id, false, null, array(), '', $sources['title'] );
		$description = resolve_description( $id, $sources['description'] );
		if ( 'editor' === $mode && 'auto-draft' === get_post_status( $id ) && ! is_homepage_id( $id ) && '' === meta_value( $id, 'title' ) ) {
			$title = '';
			$sources['title'] = '等待页面标题';
		}
		$fallback = 'home' === $mode ? home_preview_defaults( $id ) : array();
		if ( 'home' === $mode ) {
			foreach ( $sources as $key => $source ) {
				if ( '自定义' === $source ) { $sources[$key] = '固定首页编辑器'; }
			}
		}
	}
	$draft = ! $term && $id && 'publish' !== get_post_status( $id );
	$blocked = ! get_option( 'blog_public' ) || ( $id && '' !== (string) get_post_field( 'post_password', $id, 'raw' ) );
	$sample = ! $term && ! $draft && current_user_can( 'manage_options' ) ? inspection_title_sample( $id ) : null;
	$sample = $sample && ! $blocked && direct_sample_url( $sample['chain'] ?? null, $url ) ? $sample : null;
	$baidu = ! empty( get_option( 'llq_output_settings', array() )['baidu'] );
	?>
	<section class="llq-serp" aria-label="搜索结果预览" aria-description="根据当前输入模拟，使用已保存的网址。搜索引擎可能改写标题和摘要。" data-mode="<?php echo esc_attr( $mode ); ?>" data-engine="<?php echo $baidu ? 'baidu' : 'google'; ?>" data-view="desktop"
		data-defaults="<?php echo esc_attr( wp_json_encode( $fallback ) ); ?>"
		<?php if ( $term ) : ?>data-term-id="<?php echo (int) $term->term_id; ?>"<?php endif; ?>>
		<div class="llq-serp-bar">
			<strong>搜索结果预览</strong>
			<div class="llq-serp-switch" role="group" aria-label="搜索引擎">
				<button type="button" data-engine="google" aria-pressed="<?php echo $baidu ? 'false' : 'true'; ?>">Google</button>
				<button type="button" data-engine="baidu" aria-pressed="<?php echo $baidu ? 'true' : 'false'; ?>">百度</button>
			</div>
			<div class="llq-serp-switch" role="group" aria-label="预览设备">
				<button type="button" data-view="desktop" aria-pressed="true"><svg width="15" height="15" aria-hidden="true" viewBox="0 0 20 20"><rect x="1" y="2" width="18" height="12" rx="2"/><path d="M10 14v4m-4 0h8"/></svg>桌面</button>
				<button type="button" data-view="mobile" aria-pressed="false"><svg width="15" height="15" aria-hidden="true" viewBox="0 0 20 20"><rect x="5" y="1" width="10" height="18" rx="2"/><path d="M9 16h2"/></svg>手机</button>
			</div>
		</div>
		<div class="llq-serp-canvas">
			<div class="llq-serp-result">
				<div class="llq-serp-site">
					<?php if ( $icon ) : ?><img loading="lazy" width="24" height="24" alt="" src="<?php echo esc_url( $icon ); ?>">
					<?php else : ?><span aria-hidden="true"><?php echo esc_html( mb_substr( $site, 0, 1 ) ); ?></span><?php endif; ?>
					<div><b><?php echo esc_html( $site ); ?></b><small dir="ltr" title="<?php echo esc_attr( $url ); ?>"><?php echo esc_html( $draft ? '发布后生成网址' : ( preg_replace( '~^https?://~i', '', $url ) ?: '网址待确认' ) ); ?></small></div>
				</div>
				<div class="llq-serp-title" data-title data-empty="<?php echo '' === $title ? '1' : '0'; ?>"><?php echo esc_html( $title ?: '等待页面标题' ); ?></div>
				<div class="llq-serp-desc" data-description data-empty="<?php echo '' === $description ? '1' : '0'; ?>"><?php echo esc_html( $description ?: '暂无可用描述' ); ?></div>
			</div>
		</div>
		<div class="llq-serp-origins">
			<?php foreach ( $labels as $key => $label ) : ?>
				<span><span><?php echo esc_html( $label ); ?></span><strong data-origin="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $sources[$key] ); ?></strong></span>
			<?php endforeach; ?>
		</div>
		<div class="llq-serp-caption"><span data-measure role="status">模拟预览</span><button type="button" data-full aria-expanded="false" hidden>查看全文</button></div>
		<?php if ( $delegated && 'home' !== $mode ) : ?><p class="llq-serp-note"><?php echo esc_html( implode( '、', $delegated ) ); ?>非本插件输出，请复检确认。</p><?php endif; ?>
		<?php if ( $blocked ) : ?><p class="llq-serp-note">站点限制索引或内容受保护，预览不代表可收录。</p><?php endif; ?>
		<div class="llq-serp-note" data-index hidden>本页选择了建议不收录，请复检实际指令。</div>
		<?php if ( $sample ) : ?>
			<details class="llq-serp-sample"><summary><?php echo esc_html( '公开实测 · ' . wp_date( 'm-d H:i', $sample['time'] ) . ' · ' . $sample['status'] ); ?></summary>
			<?php foreach ( $labels as $field => $label ) :
				$entries = $sample['fields'][$field] ?? array();
				$values = is_array( $entries ) ? array_filter( array_column( $entries, 'value' ), 'is_string' ) : array();
				echo '<p>' . esc_html( $label . ' · ' . ( $values ? implode( ' / ', $values ) : '无可用读数' ) ) . '</p>';
			endforeach; ?>
			</details>
		<?php endif; ?>
		<small class="llq-serp-foot">网址取自已保存内容。搜索引擎可能改写标题和摘要。</small>
	</section>
	<?php
}
