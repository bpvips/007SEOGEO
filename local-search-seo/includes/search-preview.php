<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function search_preview_assets(): void {
	$url = plugin_dir_url( __DIR__ ) . 'assets/';
	wp_enqueue_style( 'llq-search-preview', $url . 'search-preview.css', array(), ASSET_VERSION );
	wp_enqueue_script( 'llq-search-preview', $url . 'search-preview.js', array(), ASSET_VERSION, true );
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
	$title = $term ? $term->name : resolve_title( $id );
	$description = $term ? excerpt_text( $term->description ) : resolve_description( $id );
	if ( $term ) {
		$defaults = seo_term_defaults( $term, array() );
		$title = $defaults['title'] ?? $title;
		$description = $defaults['description'] ?? $description;
	}
	$draft = ! $term && $id && 'publish' !== get_post_status( $id );
	$blocked = ! get_option( 'blog_public' ) || ( $id && '' !== (string) get_post_field( 'post_password', $id, 'raw' ) );
	$sample = ! $term && ! $draft && current_user_can( 'manage_options' ) ? inspection_title_sample( $id ) : null;
	$sample = $sample && ! $blocked && ( $sample['chain'] ?? array() ) === array( $url ) ? $sample : null;
	$baidu = ! empty( get_option( 'llq_output_settings', array() )['baidu'] );
	?>
	<section class="llq-serp" aria-label="搜索结果预览" aria-description="根据当前输入模拟，使用已保存的网址。搜索引擎可能改写标题和摘要。" data-mode="<?php echo esc_attr( $mode ); ?>" data-engine="<?php echo $baidu ? 'baidu' : 'google'; ?>" data-view="desktop">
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
				<div class="llq-serp-title" data-title data-empty="<?php echo '' === $title ? '1' : '0'; ?>"><?php echo esc_html( $title ?: '标题待填写' ); ?></div>
				<div class="llq-serp-desc" data-description data-empty="<?php echo '' === $description ? '1' : '0'; ?>"><?php echo esc_html( $description ?: '描述待补充' ); ?></div>
			</div>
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
