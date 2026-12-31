<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/inspection-comparison.php';

/** Bounded starter selection, never a background fetch or a persisted setting. */
function starter_inspection_targets(): array {
	$types = audit_content_types();
	$products = array_values( array_filter( $types, __NAMESPACE__ . '\\inferred_product_type' ) );
	$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
	$targets = array();
	if ( ! $front || route_public_post( $front ) ) { $targets[0] = '首页'; }
	foreach ( array( '文章' => array( 'post' ), '商品' => $products, '页面' => array( 'page' ) ) as $label => $candidates ) {
		if ( count( $targets ) >= 3 ) { break; }
		$pick = array_values( array_intersect( $types, $candidates ) );
		if ( ! $pick ) { continue; }
		$ids = get_posts( array(
			'post_type' => $pick, 'post_status' => 'publish', 'has_password' => false,
			'fields' => 'ids', 'numberposts' => 5 + count( $targets ), 'no_found_rows' => true, 'orderby' => 'modified',
		) );
		foreach ( array_slice( array_diff( $ids, array( $front ), array_keys( $targets ) ), 0, 4 ) as $id ) {
			if ( ! current_user_can( 'edit_post', $id ) || ! route_public_post( $id ) ) { continue; }
			$targets[$id] = $label . ' · ' . ( get_the_title( $id ) ?: '#' . $id );
			break;
		}
	}
	return $targets;
}

function render_starter_inspection(): void {
	if ( query_has_marker( 'ids' ) || query_has_marker( 'target' ) ) { return; }
	$targets = starter_inspection_targets();
	if ( ! $targets ) { return; }
	echo '<div class="llq-starter"><strong>建议先看这几页</strong><ul>';
	foreach ( $targets as $label ) { echo '<li>' . esc_html( $label ) . '</li>'; }
	echo '</ul>';
	render_public_recheck( array( 'ids' => implode( ',', array_keys( $targets ) ) ), '检查推荐页面' );
	echo '</div>';
}

function inspection_edit_hint( array $item ): string {
	$context = $item['context'] ?? array();
	if ( ! empty( $item['needs_recheck'] ) ) { return ''; }
	if ( ! empty( $context['taxonomy'] ) ) { return '在分类或标签中修改名称与描述；多个归档共用主标题时，检查归档模板。'; }
	if ( ! inspection_report_has_content( $item ) ) { return ''; }
	if ( in_array( $context['kind'] ?? '', array( 'home', 'static_home' ), true ) ) { return '先核对首页标题与描述的输出方，再检查站点名称和组织资料。'; }
	$kind = entity_kind( (int) $item['id'] );
	if ( 'product' === $kind ) { return '商品资料以商城或原页面为准。修改前先核对型号、参数和品牌。'; }
	if ( in_array( $kind, array( 'article', 'news', 'guide' ), true ) || 'post' === get_post_type( $item['id'] ) ) { return '正文标题在编辑器中修改，公开署名在「结构化资料 → 文章与导航」核对。'; }
	return '正文与构造器标题请在原页面修改，页眉和栏目导航请检查模板。';
}

function render_inspection(): void {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$items = output_recent_report();
	$settings = (array) get_option( 'llq_output_settings' );
	$history = review_public_history();
	$group = review_request( $items );
	?>
	<div class="wrap llq-workspace llq-inspection">
		<?php render_seo_navigation( 'inspect' ); ?>
		<div class="llq-page-intro">
			<?php render_workspace_header( 'seo', 'SEO 优化 / 公开页面复检' ); ?>
			<div class="llq-actions">
				<a class="llq-icon-link" href="#llq-inspect-history"><?php echo wp_kses( ui_icon( 'clock' ), ui_icon_elements() ); ?>复检记录</a>
			</div>
		</div>
		<?php render_inspection_form(); ?>
		<div class="llq-inspection-sharing">
			<?php render_share_group( $items ); render_share_batch( $items ); ?>
		</div>
		<?php if ( query_has_marker( 'share_result' ) ) { render_share_result(); } ?>
		<?php if ( query_has_marker( 'share_done' ) ) { workspace_message( '分享设置已更新。请核对最新公开响应与缓存状态。', 'success' ); } ?>
		<?php if ( query_has_marker( 'restored' ) ) : ?>
			<?php workspace_message( '所选字段的全站手工让权已移除。请核对本次公开响应。' ); ?>
		<?php endif; ?>

		<?php if ( ! $items ) : ?>
			<section class="llq-panel llq-inspection-empty"><div><h2>暂无复检报告</h2>
				<p><?php echo get_transient( 'llq_inspection_last_' . get_current_user_id() ) ? '报告已过期，请重新复检。' : '复检后可对照后台设置和访客看到的页面。'; ?></p>
				<?php render_starter_inspection(); ?></div>
				<?php ui_figure( 'report' ); ?>
			</section>
		<?php else : ?>
			<div id="llq-inspect-report">
				<div class="llq-inspection-heading">
					<h2>最近复检</h2>
					<?php if ( count( $items ) > 1 ) : ?>
						<nav class="llq-inspection-samples" aria-label="跳转到复检结果">
							<?php foreach ( $items as $index => $item ) : ?>
								<a href="#llq-sample-<?php echo esc_attr( $index ); ?>"><?php echo esc_html( inspection_subject( $item ) ); ?></a>
							<?php endforeach; ?>
						</nav>
					<?php endif; ?>
				</div>
				<?php render_mixed_titles( $items ); ?>
				<?php render_output_restore( $items, $settings ); ?>
				<?php foreach ( $items as $index => $item ) { render_inspection_sample( $item, $index, $settings, $group, $history ); } ?>
			</div>
		<?php endif; ?>
		<?php render_inspection_record_history( $history ); ?>
	</div>
	<?php
}

function render_inspection_record_history( array $history ): void {
	$samples = array_reverse( inspection_title_history() );
	?>
	<details id="llq-inspect-history" class="llq-panel">
		<summary>复检记录与公开标题</summary>
		<?php render_review_history( $history ); ?>
		<p class="description">每个网址显示近一小时的最新标题。</p>
		<?php if ( $samples ) : ?>
			<div class="llq-table-scroll"><table class="widefat striped">
				<thead><tr><th scope="col">公开网址</th><th scope="col">标题</th><th scope="col">采样状态</th><th scope="col">采样时间</th></tr></thead>
				<tbody>
				<?php foreach ( $samples as $sample ) :
					$url = is_string( $sample['url'] ?? null ) ? $sample['url'] : '';
					if ( ! $url ) { continue; }
					$title = is_string( $sample['title'] ?? null ) && '' !== $sample['title'] ? $sample['title'] : '—';
					$status = is_string( $sample['status'] ?? null ) ? $sample['status'] : '未验证';
					?>
					<tr>
						<td data-label="公开网址"><a href="<?php echo esc_url( inspection_url( array( 'target' => $url ) ) ); ?>"><?php echo esc_html( $url ); ?></a></td>
						<td data-label="标题"><?php echo esc_html( $title ); ?></td>
						<td data-label="采样状态"><?php echo wp_kses_post( workspace_status( '可比较' === $status ? '已采样' : $status ) ); ?></td>
						<td data-label="采样时间"><time><?php echo esc_html( wp_date( 'm-d H:i', (int) $sample['time'] ) ); ?></time></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table></div>
		<?php else : ?>
			<?php workspace_empty( '暂无近期标题记录' ); ?>
		<?php endif; ?>
		<?php render_inspection_title_findings(); ?>
	</details>
	<?php
}

function render_inspection_form(): void {
	$target = query_value( 'target' );
	$target = $target && inspection_scope( $target ) ? $target : '';
	$ids = query_value( 'ids' );
	$by_id = '' !== $ids && ! $target;
	if ( ! $by_id && ! $target ) { $target = home_url( '/' ); }
	?>
	<form class="llq-panel llq-inspection-form" data-llq-lookup data-llq-loading="正在匿名获取页面，请稍候。" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="llq_inspect">
		<?php wp_nonce_field( 'llq_inspect' ); ?>
		<fieldset>
			<legend class="screen-reader-text">选择复检方式</legend>
			<div class="llq-inspection-target">
				<div class="llq-lookup-modes">
					<label><input type="radio" name="lookup" value="url" <?php checked( ! $by_id, true ); ?>> 本站网址</label>
					<label><input type="radio" name="lookup" value="ids" <?php checked( $by_id, true ); ?>> 内容编号</label>
				</div>
				<div class="llq-inspection-inputs">
					<div class="llq-inspection-input"><input type="url" dir="ltr" name="url" aria-label="本站网址" value="<?php echo esc_attr( $target ); ?>" placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>"></div>
					<div class="llq-inspection-input"><input name="ids" aria-label="内容编号" aria-describedby="llq-inspect-id-help" data-front-id="<?php echo 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0; ?>" data-id-max="<?php echo esc_attr( (string) PHP_INT_MAX ); ?>" placeholder="首页填 0，最多三个编号，用逗号分隔" value="<?php echo esc_attr( $ids ); ?>"></div>
					<button class="button button-primary" type="submit"><?php echo wp_kses( ui_icon( 'inspect' ), ui_icon_elements() ); ?>运行公开页面复检</button>
				</div>
			</div>
			<p class="description" id="llq-inspect-id-help" data-llq-product-compare role="status">首页填 0。一次最多 3 页，用逗号分隔。</p>
			<div class="llq-inspection-options">
				<label class="llq-check-links"><input type="checkbox" name="check_mobile" value="1">
					<span><?php esc_html_e( '对比手机与桌面 HTML', 'local-search-seo' ); ?><small><?php esc_html_e( '每页最多加查 1 次，不执行脚本', 'local-search-seo' ); ?></small></span>
				</label>
				<label class="llq-check-links"><input type="checkbox" name="check_index" value="1" <?php checked( '1', query_value( 'check_index' ) ); ?>>
					<span><?php esc_html_e( '核对 robots.txt 和站点地图', 'local-search-seo' ); ?><small><?php esc_html_e( '整批最多加查 14 次', 'local-search-seo' ); ?></small></span>
				</label>
				<label class="llq-check-links"><input type="checkbox" name="check_links" value="1">
					<span><?php esc_html_e( '抽查规范网址和内链', 'local-search-seo' ); ?><small><?php esc_html_e( '整批最多加查 5 次', 'local-search-seo' ); ?></small></span>
				</label>
			</div>
			<?php if ( $by_id && ctype_digit( $ids ) ) :
				$name = '0' === $ids ? '首页' : ( route_public_post( (int) $ids ) ? get_the_title( (int) $ids ) : '' );
				if ( $name ) : ?><p class="description" data-llq-selected-page>将复检「<?php echo esc_html( $name ); ?>」</p><?php endif; ?>
			<?php endif; ?>
		</fieldset>
		<p role="status" data-llq-loading-status hidden></p>
	</form>
	<?php
}

function inspection_subject( array $item ): string {
	$context = (array) ( $item['context'] ?? array() );
	$id = $context['content_id'] ?? ( inspection_report_has_content( $item ) ? $item['id'] : null );
	$post = $id && route_public_post( $id ) ? get_post( $id ) : null;
	return ( $post ? $post->post_title : '' ) ?: ( $context['name'] ?? $context['label'] ?? ( $id ? '内容' : '页面样本' ) );
}

function inspection_summary_state( array $item, array $comparison ): string {
	if ( ! empty( $item['needs_recheck'] ) ) { return '待复检'; }
	if ( '已验证' !== $item['status'] ) { return empty( $item['observed_html'] ) ? '未验证' : '已读取 · 时效未验证'; }
	$states = array_merge( array_column( $comparison, 'state' ), array_column( (array) ( $item['content_checks'] ?? array() ), 'status' ) );
	$errors = inspection_report_strings( $item['errors'] ?? null );
	if ( public_critical_errors( $errors ) ) { return '优先处理'; }
	if ( in_array( '待处理', $states, true ) || $errors ) { return '待处理'; }
	if ( array_intersect( array( '待核对', '未验证' ), $states ) ) { return '待核对'; }
	return in_array( '一致', $states, true ) ? '可对照项一致' : '已观测';
}

function render_inspection_sample( array $item, $index, array $settings, array $group = array(), array $history = array() ): void {
	$comparison = inspection_comparison( $item );
	$state = inspection_summary_state( $item, $comparison );
	$chain = inspection_report_strings( $item['chain'] ?? null );
	$url = $chain ? end( $chain ) : ( $item['requested_url'] ?? '' );
	$context = (array) ( $item['context'] ?? array() );
	$has_content = inspection_report_has_content( $item );
	$object = $context['object_id'] ?? ( $has_content ? $item['id'] : null );
	$id = $has_content ? $item['id'] : 0;
	$edit = $id ? get_edit_post_link( $id, 'raw' ) : ( $has_content ? admin_url( 'admin.php?page=local-search-seo-settings#llq-home-search' ) : '' );
	$is_term = ! empty( $context['taxonomy'] ) && $object && current_user_can( 'edit_term', $object );
	if ( $is_term ) { $edit = get_edit_term_link( $object, $context['taxonomy'] ); }
	$type = $id && 'product' === entity_kind( $id )
		? '产品页' : ( $context['label'] ?? '公开采样' );
	$retry = $group ?: array( 'target' => $item['requested_url'] ?? $url );
	if ( ! $group && ! isset( $item['requested_ids'] ) && $has_content && ( $item['standard'] ?? true ) ) { $retry = array( 'ids' => $id ); }
	$batch = isset( $retry['ids'] ) && false !== strpos( (string) $retry['ids'], ',' );
	$links = ! empty( $item['check_links'] ) || in_array( '链接抽查范围', array_column( (array) ( $item['content_checks'] ?? array() ), 'label' ), true );
	$read = public_read_state( $item );
	$observed = 'uncertain' === $read;
	$historic = ! empty( $item['needs_recheck'] ) || ( ! $observed && '已验证' !== $item['status'] );
	$prefix = 'llq-inspection-' . $index . '-';
	$tabs = array( 'comparison' => '核对结果', 'evidence' => '页面证据', 'headers' => '响应头', 'schema' => '结构化数据' );
	?>
	<section class="llq-inspection-result" id="llq-sample-<?php echo esc_attr( $index ); ?>">
		<div class="llq-panel llq-inspection-sheet">
			<header class="llq-inspection-subject">
				<div class="llq-inspection-subject-title"><h2><?php echo esc_html( inspection_subject( $item ) ); ?></h2><?php echo wp_kses_post( workspace_status( public_read_label( $read ) ) ); ?></div>
				<?php if ( $url ) : ?><a class="llq-inspection-address" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $url ); ?></a><?php endif; ?>
				<p class="llq-inspection-meta"><?php echo esc_html( $type . ( null !== $object ? ' · #' . $object : '' ) ); ?>
					<span>采样 <?php echo esc_html( wp_date( 'Y-m-d H:i:s T', $item['time'] ) ); ?></span>
					<?php if ( isset( $item['requested_url'] ) ) : ?><span><?php echo esc_html( ( '' === ( $item['requested_ids'] ?? '' ) ? '网址' : '编号' ) . ' · 匿名' . ( ! empty( $item['check_mobile'] ) ? '桌面与手机对照' : '复检' ) ); ?></span><?php endif; ?>
					<?php if ( isset( $item['http_status'] ) ) : ?><span>HTTP <?php echo esc_html( $item['http_status'] ); ?></span><?php endif; ?>
				</p>
				<?php render_public_repeat( $item ); ?>
			</header>
			<?php if ( ! empty( $item['requested_url'] ) && ( $map_label = map_exclusion_label( $item['requested_url'] ) ) ) : ?>
				<p><?php echo esc_html( $map_label ); ?>。排除不改变 HTTP 状态，是否存在失效引用请查看内链与死链报告。</p>
			<?php endif; ?>
			<?php render_index_review( $item ); ?>
			<?php if ( $historic ) : ?>
				<details class="llq-unverified-data"><summary><?php echo ! empty( $item['needs_recheck'] ) ? '查看修改前的采样证据' : '查看本次请求和技术细节'; ?></summary>
			<?php endif; ?>
			<div data-llq-tabs="inspection">
				<nav class="llq-inspection-tabs nav-tab-wrapper llq-tabs" aria-label="复检证据">
					<?php foreach ( $tabs as $key => $label ) : ?>
						<a class="nav-tab" href="#<?php echo esc_attr( $prefix . $key ); ?>" data-llq-tab="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</nav>
				<section id="<?php echo esc_attr( $prefix . 'comparison' ); ?>" data-llq-tab-panel="comparison" aria-label="核对结果">
					<?php render_inspection_comparison( $item, $comparison ); ?>
					<?php if ( ! empty( $item['content_checks'] ) ) { render_public_checks( $item ); } ?>
				</section>
				<section id="<?php echo esc_attr( $prefix . 'evidence' ); ?>" data-llq-tab-panel="evidence" class="llq-inspection-panel-body" aria-label="页面证据">
					<?php render_inspection_page_evidence( $item, $id, $settings ); ?>
				</section>
				<section id="<?php echo esc_attr( $prefix . 'headers' ); ?>" data-llq-tab-panel="headers" class="llq-inspection-panel-body" aria-label="响应头">
					<?php render_inspection_headers( $item ); render_device_response( $item ); ?>
				</section>
				<section id="<?php echo esc_attr( $prefix . 'schema' ); ?>" data-llq-tab-panel="schema" class="llq-inspection-panel-body" aria-label="结构化数据">
					<?php render_inspection_schema_evidence( $item, $comparison ); ?>
				</section>
			</div>
			<?php if ( $historic ) { echo '</details>'; } ?>
		</div>
		<aside class="llq-panel llq-inspection-summary" aria-label="复检结论">
			<div class="llq-inspection-summary-title"><h3>复检结论</h3><?php if ( 'verified' === $read ) { echo wp_kses_post( workspace_status( $state ) ); } ?></div>
			<?php render_inspection_summary( $item, $comparison, $settings ); ?>
			<?php if ( ! $historic ) { render_schema_help( (array) ( $item['schema_help'] ?? array() ), (array) ( $item['owners'] ?? array() ), $item ); } ?>
			<?php render_public_progress( $item, $history ); ?>
			<?php render_share_options( $item ); ?>
			<?php if ( ! $historic ) : ?>
			<?php if ( ( ! empty( $item['preview']['schema'] ) && empty( $item['fields']['schema'] ) ) || ( ! empty( $item['preview']['dateUpdate'] ) && empty( $item['fields']['dateUpdate'] ) ) ) : ?>
				<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-output-owner' ) ); ?>">检查结构化数据与日期的输出分工</a></p>
			<?php endif; ?>
			<?php if ( '产品页' === $type && ! schema_shop_handles_product( get_post( $id ) ) && is_string( $item['preview']['schema'] ?? null ) && '' !== $item['preview']['schema'] && ! in_array( 'Product', array_column( inspection_entities( $item['preview']['schema'] ), '@type' ), true ) ) : ?>
				<p>预览无商品实体，请核对商城输出、型号和字段映射。</p>
			<?php endif; ?>
			<?php foreach ( (array) ( $item['geo_findings'] ?? array() ) as $finding ) :
				if ( ! is_string( $finding['label'] ?? null ) || ( '待处理' !== ( $finding['status'] ?? '' ) && '同一对象的公开资料不同' !== $finding['label'] ) ) { continue; }
				?>
				<p><?php echo wp_kses_post( workspace_status( $finding['status'] ?? '待核对' ) ); ?> <?php echo esc_html( $finding['label'] ); ?>。请在「页面证据」中查看 GEO 详情。</p>
				<?php break; ?>
			<?php endforeach; ?>
			<?php endif; ?>
			<?php if ( $batch || $links ) : ?>
				<p class="description"><?php echo esc_html( ( $batch ? '整组复检编号 ' . $retry['ids'] . '。' : '' ) . ( $links ? '包含本站链接抽查，最多额外请求 5 次。' : '' ) ); ?></p>
			<?php endif; ?>
			<?php if ( $edit && ! $historic && ( $observed || ! empty( $item['schema_help'] ) || in_array( $state, array( '待处理', '优先处理', '待核对' ), true ) ) ) : ?>
				<?php $hint = inspection_edit_hint( $item ); ?>
				<?php if ( $hint ) : ?><details class="llq-cache-note"><summary>修改位置</summary><p><?php echo esc_html( $hint ); ?></p></details><?php endif; ?>
			<?php endif; ?>
			<div class="llq-inspection-actions">
				<?php if ( $edit ) : ?><a class="button" href="<?php echo esc_url( $edit ); ?>"><?php echo $is_term ? '编辑分类' : ( $id ? '编辑原页面' : '编辑首页设置' ); ?></a><?php endif; ?>
				<?php if ( isset( $retry['ids'] ) || ! empty( $retry['target'] ) ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-llq-loading="正在复检…">
					<input type="hidden" name="action" value="llq_inspect">
					<?php if ( ! empty( $item['check_mobile'] ) ) { echo '<input type="hidden" name="check_mobile" value="1">'; } ?>
					<?php if ( ! empty( $item['index_review'] ) ) { echo '<input type="hidden" name="check_index" value="1">'; } ?>
					<?php wp_nonce_field( 'llq_inspect' ); ?>
					<?php if ( isset( $retry['ids'] ) ) : ?>
						<input type="hidden" name="ids" value="<?php echo esc_attr( $retry['ids'] ); ?>">
					<?php else : ?>
						<input type="hidden" name="url" value="<?php echo esc_attr( $retry['target'] ); ?>">
					<?php endif; ?>
					<?php if ( $links ) : ?><input type="hidden" name="check_links" value="1"><?php endif; ?>
					<button class="button button-primary"><?php echo $batch ? '整组复检' : '再次复检'; ?></button>
				</form>
				<?php endif; ?>
			</div>
		</aside>
	</section>
	<?php
}

function inspection_structured_summary( string $value ): string {
	$types = array();
	foreach ( inspection_entities( $value ) as $entity ) { $types = array_merge( $types, inspection_schema_types( $entity ) ); }
	return $types ? implode( '、', array_slice( array_values( array_unique( $types ) ), 0, 12 ) ) : '图谱详情';
}

function render_inspection_comparison( array $item, array $comparison ): void {
	$sample = is_array( $item['fields'] ?? null ) ? $item['fields'] : array();
	$owners = (array) ( $item['owners'] ?? array() );
	?>
	<div class="llq-table-scroll llq-inspection-comparison"><table class="widefat striped">
		<thead><tr><th scope="col">检查项</th><th scope="col">采样时预览</th><th scope="col">公开实测</th><th scope="col">结论</th></tr></thead>
		<tbody>
		<?php foreach ( $comparison as $field => $row ) :
			$graph = in_array( $field, array( 'schema', 'BreadcrumbList' ), true );
			$owner = $owners['BreadcrumbList' === $field ? 'schema' : $field] ?? '';
			$optional = in_array( $field, array( 'X-Robots-Tag', 'Open Graph', 'X Card' ), true );
			$primary = in_array( $field, array( 'title', 'description', 'canonical', 'robots' ), true )
				|| in_array( $row['state'], array( '待处理', '待核对' ), true )
				|| ( '未验证' === $row['state'] && ( '已验证' === $item['status'] || ! empty( $row['observed'] ) || ! empty( $row['expected'] ) ) );
			?>
			<tr<?php if ( ! $primary ) { echo ' data-llq-technical'; } ?>>
				<th scope="row" data-label=""><?php echo esc_html( $row['label'] ); ?></th>
				<td data-label="采样时预览">
					<?php if ( $optional ) : ?><span class="description">仅查公开响应</span>
					<?php elseif ( '' !== $row['expected'] ) :
						inspection_value( $graph ? inspection_structured_summary( $row['expected'] ) : $row['expected'], '展开预览值' );
					?>
					<?php else : ?><span class="description">无预览值</span><?php endif; ?>
					<?php
					if ( ! $optional && ( $owner || inspection_report_has_content( $item ) ) ) {
						$manual = $item['preview_manual'][$field] ?? null;
						$origin = is_bool( $manual ) ? ( $manual ? '已手填' : '未手填' ) . ' · ' : '';
						$source = $item['preview_sources'][$field] ?? '';
						if ( is_string( $source ) && '' !== $source ) { $origin = $source . ' · '; }
						$route = 'local' === $owner ? '本站负责' : '分工未确认';
						if ( inspection_delegated( $owner ) ) { $route = 'external' === $owner ? '分工为其他组件' : '凌凌漆暂停 · 已启用 ' . $owner; }
						echo '<p class="description">' . esc_html( $origin . $route ) . '</p>';
					}
					?>
				</td>
				<td data-label="公开实测">
					<?php if ( $row['observed'] ) { echo '<small class="llq-tag-count">' . count( $row['observed'] ) . ' 项</small>'; } ?>
					<?php if ( ! $row['observed'] ) : ?><span class="description"><?php echo is_array( $sample[$field] ?? null ) ? '本次未发现' : '没有可用的 HTML 实测记录'; ?></span><?php endif; ?>
					<?php foreach ( $row['observed'] as $entry ) : ?>
						<div class="llq-inspection-reading">
							<?php inspection_value( $graph ? inspection_structured_summary( $entry['value'] ) : $entry['value'], '展开公开实测值' ); ?>
							<?php if ( 'canonical' === $field && ! empty( $entry['raw'] ) && $entry['value'] !== $entry['raw'] ) { echo '<small>原始地址 · ' . esc_html( $entry['raw'] ) . '</small>'; } ?>
							<?php if ( PLUGIN_NAME !== $entry['owner'] ) : ?><small><?php echo esc_html( $entry['owner'] ); ?></small><?php endif; ?>
						</div>
					<?php endforeach; ?>
				</td>
				<td data-label="结论"><?php echo wp_kses_post( workspace_status( ! empty( $item['observed_html'] ) && '未验证' === $item['status'] ? ( $row['observed'] ? '已观测' : '未发现' ) : $row['state'] ) ); ?>
					<?php if ( $row['note'] && ( '未验证' !== $item['status'] || ! empty( $item['observed_html'] ) && 0 === strpos( $row['note'], '本次观测' ) ) ) : ?><small class="llq-inspection-reason"><?php echo esc_html( $row['note'] ); ?></small><?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<button type="button" class="button-link llq-technical-toggle" hidden aria-expanded="false">查看其他检查项</button>
	</div>
	<?php
}

function render_inspection_summary( array $item, array $comparison, array $settings ): void {
	if ( ! empty( $item['needs_recheck'] ) ) {
		echo '<p>页面或设置已变更，请复检后再判断。</p>';
		return;
	}
	$heading = in_array( 'public_h1', public_audit_flags( $item ), true );
	if ( $heading ) {
		echo '<p>' . wp_kses_post( workspace_status( '待核对' ) ) . ' ' . esc_html( public_audit_note( $item, array( 'public_h1' ) ) ) . '。展开「公开正文、图片与链接」查看每处标题。</p>';
	}
	$note = is_string( $item['note'] ?? null ) ? $item['note'] : '';
	$issues = array_values( array_unique( inspection_report_strings( $item['errors'] ?? null ) ) );
	$counts = array_count_values( array_merge( array_column( $comparison, 'state' ), array_column( (array) ( $item['content_checks'] ?? array() ), 'status' ) ) );
	if ( '已验证' !== $item['status'] ) {
		if ( ! empty( $item['observed_html'] ) ) {
			$signals = array();
			foreach ( array( 'title' => '标题', 'description' => '描述', 'canonical' => '规范网址', 'schema' => '图谱' ) as $key => $label ) {
				$signals[] = $label . ' ' . count( $comparison[$key]['observed'] ?? array() );
			}
			echo '<p>' . esc_html( implode( ' · ', $signals ) ) . '</p>';
			$repeat = public_repeat_state( $item );
			if ( $repeat ) {
				echo '<p>' . esc_html( 'same' === $repeat ? '两次读取的主要标签一致，仍可能来自同一份缓存。' : '两次读取的主要标签有变化，请先核对变化字段和缓存。' ) . '</p>';
			} else {
				echo '<p>再次复检可对比近期样本。</p>';
			}
			echo '<p>' . esc_html( $note ?: freshness_note( $item ) ) . '</p>';
			echo '<details class="llq-cache-note"><summary>时效未验证的影响</summary><p>入口抽查与公开复检的时间、请求方式可能不同。本次样本暂不用于消项、跨页对比或恢复输出。请核对响应头，再复检最终网址。无需关闭缓存。</p></details>';
			$missing = array();
			foreach ( array( 'title', 'description', 'canonical', 'schema', 'dateUpdate' ) as $field ) {
				if ( ! empty( $comparison[$field]['expected'] ) && ! $comparison[$field]['observed'] ) { $missing[] = $comparison[$field]['label']; }
			}
			if ( $missing ) { echo '<p>预览有值，本次未见 ' . esc_html( implode( '、', $missing ) ) . '。</p>'; }
			foreach ( array_slice( $issues, 0, 3 ) as $issue ) { echo '<p>' . esc_html( $issue ) . '</p>'; }
			return;
		}
		echo '<p>请用无痕窗口确认页面可访问，再复检。</p>';
		echo '<p class="description">' . esc_html( $note ?: '本次公开响应未验证。' ) . '</p>';
	} else {
		if ( 'matched' === ( $item['render_evidence'] ?? '' ) ) {
			echo '<p class="description">本次页头凭据匹配。其他时间或入口抽查仍可能命中缓存。</p>';
		} elseif ( 'fresh' === ( $item['cache_state'] ?? '' ) ) {
			echo '<p class="description">本次按响应头判断时效，未取得匹配的页头凭据。</p>';
		}
		$totals = array();
		foreach ( array( '待处理', '待核对', '未验证', '一致', '与预览相同', '索引意图相同' ) as $status ) {
			if ( ! empty( $counts[ $status ] ) ) { $totals[] = $counts[ $status ] . ' 项' . $status; }
		}
		if ( $totals ) { echo '<p>' . esc_html( implode( ' · ', $totals ) ) . '</p>'; }
		$routes = array_intersect_key( (array) ( $item['owners'] ?? array() ), $comparison );
		if ( array_filter( $routes, __NAMESPACE__ . '\\inspection_delegated' ) ) {
			echo '<p class="description">值相同不代表来源已确认。外部负责的字段请在相应主题、构造器或 SEO 插件中修改。';
			routing_settings_link();
			echo '</p>';
		}
		$follow_up = array_filter( $comparison, static function ( $row ) {
			return in_array( $row['state'], array( '待处理', '待核对' ), true );
		} );
		if ( $follow_up ) {
			$urgent = array_filter( $follow_up, static function ( $row ) { return '待处理' === $row['state']; } );
			$first = $urgent ? reset( $urgent ) : reset( $follow_up );
			echo '<p><strong>先看' . esc_html( $first['label'] ) . '</strong><br>' . esc_html( $first['note'] ) . '</p>';
			$issues = array_diff( $issues, array( $first['note'] ) );
		}
		foreach ( (array) ( $item['content_checks'] ?? array() ) as $check ) {
			if ( 'public_h1' !== ( $check['rule'] ?? '' ) && in_array( $check['status'] ?? '', array( '待处理', '待核对' ), true ) ) { $issues[] = $check['label'] . ' · ' . $check['detail']; }
		}
		if ( $issues ) {
			echo '<ul class="llq-inspection-issues">';
			foreach ( array_slice( $issues, 0, 3 ) as $issue ) { echo '<li>' . esc_html( $issue ) . '</li>'; }
			echo '</ul>';
		}
	}
	if ( isset( $item['config_signature'] ) && $item['config_signature'] !== output_settings_signature( $settings ) ) {
		echo '<p class="description">设置已变更，请复检。</p>';
	}
}

function render_inspection_page_evidence( array $item, int $id, array $settings ): void {
	$hops = (array) ( $item['hops'] ?? array() );
	$chain = inspection_report_strings( $item['chain'] ?? null );
	$errors = inspection_report_strings( $item['errors'] ?? null );
	echo '<h3>请求链</h3>';
	if ( $hops || $chain ) {
		echo '<ol class="llq-evidence-list">';
		foreach ( $chain as $index => $url ) {
			$status = (int) ( $hops[$index]['status'] ?? 0 );
			echo '<li>' . ( $status ? '<strong>HTTP ' . esc_html( $status ) . '</strong> ' : '' ) . esc_html( $url ) . '</li>';
		}
		echo '</ol>';
	} else { echo '<p>本次没有发出可记录的公开请求。</p>'; }
	if ( $errors ) {
		echo '<h3>字段诊断</h3><ul>';
		foreach ( $errors as $error ) { echo '<li>' . esc_html( $error ) . '</li>'; }
		echo '</ul>';
	}
	$context = (array) ( $item['context'] ?? array() );
	if ( isset( $context['name'] ) ) {
		echo '<p>' . esc_html( '本站分类资料：' . $context['name'] . ( empty( $context['summary'] ) ? '' : ' · ' . $context['summary'] ) ) . '</p>';
	}
	$geo = inspection_report_strings( $item['geo'] ?? null );
	if ( $geo ) {
		echo '<details><summary>查看访客能读到的内容与出处（GEO）</summary>';
		render_geo_observations( $geo );
		if ( isset( $item['geo_profile_signature'] ) && $item['geo_profile_signature'] !== geo_profile_signature( geo_brand_profile( $settings ) ) ) {
			echo '<p>网站资料已变更。以下证据来自上次采样，请重新复检。</p>';
		}
		if ( is_array( $item['geo_findings'] ?? null ) ) { render_geo_findings( $item['geo_findings'], $id ); }
		echo '</details>';
	}
	if ( inspection_report_has_content( $item ) && ( $item['standard'] ?? true ) ) {
		echo '<details class="llq-danger-zone"><summary>历史自动让权记录</summary><p>清除后按当前主题、插件及全站设置判定输出。</p>';
		echo '<form data-llq-confirm="确认清除本页历史自动让权记录？" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="llq_inspect"><input type="hidden" name="mode" value="reset"><input type="hidden" name="page_id" value="' . esc_attr( $id ) . '">';
		wp_nonce_field( 'llq_inspect' );
		submit_button( '清除本页历史自动让权记录', 'secondary', 'submit', false );
		echo '</form></details>';
	}
}

function render_inspection_headers( array $item ): void {
	$headers = array_intersect_key( (array) ( $item['headers'] ?? array() ),
		array_fill_keys( array( 'content-type', 'date', 'last-modified', 'age', 'cache-control', 'cache-status', 'x-cache', 'cf-cache-status', 'x-litespeed-cache', 'x-proxy-cache', 'x-fastcgi-cache', 'x-nginx-cache', 'x-robots-tag' ), true ) );
	echo '<h3>公开响应头</h3>';
	if ( ! empty( $item['observed_html'] ) && empty( $item['needs_recheck'] ) ) {
		echo '<p>' . esc_html( freshness_note( $item ) ) . '</p>';
		echo '<p class="description">近一小时，同一账号、同一网址、同种请求方式的两次直达样本可对照标题、描述、规范网址、索引标签与响应头、更新时间及 JSON-LD。重复采样只描述标签变化，不能证明已回源或已收录。</p>';
	}
	echo '<dl class="llq-inspection-headers">';
	$shown = 0;
	foreach ( $item['hops'] ?? array() as $i => $hop ) {
		foreach ( $hop['canonical'] ?? array() as $value ) {
			++$shown;
			echo '<div><dt>Link · 第 ' . ( (int) $i + 1 ) . ' 跳</dt><dd>' . esc_html( $value ?: '规范地址未确认' ) . '</dd></div>';
		}
	}
	foreach ( $headers as $key => $values ) {
		foreach ( inspection_report_strings( (array) $values ) as $value ) {
			if ( '' === trim( $value ) ) { continue; }
			++$shown;
			echo '<div><dt><code>' . esc_html( $key ) . '</code></dt><dd>' . esc_html( $value ) . '</dd></div>';
		}
	}
	echo '</dl>';
	if ( ! $shown ) { echo '<p>没有可用的响应头记录，请重新复检。</p>'; }
}

function render_inspection_schema_evidence( array $item, array $comparison ): void {
	echo '<h3>结构化字段提示</h3>';
	$hints = inspection_report_strings( $item['schema_checks'] ?? null );
	if ( $hints ) {
		echo '<ul>';
		foreach ( $hints as $hint ) { echo '<li>' . esc_html( $hint ) . '</li>'; }
		echo '</ul>';
	}
	foreach ( array( 'schema', 'BreadcrumbList' ) as $field ) {
		$row = $comparison[$field];
		echo '<h4>' . esc_html( $row['label'] ) . '</h4>';
		if ( '' !== $row['expected'] ) { inspection_value( $row['expected'], '展开本站预览' ); }
		foreach ( $row['observed'] as $entry ) {
			echo '<p class="description">' . esc_html( '公开记录 · ' . $entry['owner'] ) . '</p>';
			inspection_value( $entry['value'], '展开公开 JSON-LD' );
		}
		if ( ! $row['observed'] ) { echo '<p>本次没有可展示的公开数据。</p>'; }
	}
}
