<?php
namespace LocalSearchSEO\AI;

use LocalSearchSEO as SEO;

defined( 'ABSPATH' ) || exit;

/** Local display only. This is never part of the sample, request, cache key or saved suggestions. */
function editor_reference( \WP_Post $post ): array {
	$id = (int) $post->ID;
	$view = array(
		'preview' => array( 'title' => SEO\resolve_title( $id ), 'description' => SEO\resolve_description( $id ) ),
		'public'  => array(),
		'status'  => '尚无有效的标准页样本，请先复检。',
	);
	if ( 'publish' !== $post->post_status || ! SEO\route_public_post( $id ) ) {
		$view['status'] = '当前内容未公开，没有可对照的访客页面。';
		return $view;
	}
	$sample = SEO\inspection_title_sample( $id );
	if ( ! $sample || $id !== ( $sample['id'] ?? null ) || empty( $sample['standard'] )
		|| ( $sample['chain'] ?? null ) !== array( get_permalink( $id ) ) ) { return $view; }
	$time = (int) ( $sample['time'] ?? 0 );
	if ( $time < time() - HOUR_IN_SECONDS || $time > time() ) { return $view; }
	if ( ! empty( $sample['needs_recheck'] ) || empty( $sample['input_signature'] )
		|| $sample['input_signature'] !== SEO\review_input_signature( $sample ) ) {
		$view['status'] = '内容、分工或设置已变化，请重新复检。';
		return $view;
	}
	$when = wp_date( 'm-d H:i T', $time );
	if ( '已验证' !== ( $sample['status'] ?? '' ) ) {
		$view['status'] = $when . ' · 未取得时效已验证的页面，请查看复检记录。';
		return $view;
	}
	$view['status'] = $when . ' · 公开实测';
	foreach ( array_keys( $view['preview'] ) as $field ) {
		$tags = $sample['fields'][ $field ] ?? null;
		$text = '未取得该字段';
		if ( is_array( $tags ) ) {
			if ( ! $tags ) {
				$text = '未发现标签';
			} elseif ( count( $tags ) > 1 ) {
				$text = sprintf( '发现 %d 项，请复检重复输出', count( $tags ) );
			} elseif ( is_string( $tags[0]['value'] ?? null ) ) {
				$text = trim( $tags[0]['value'] );
				if ( '' === $text ) { $text = '标签内容为空'; }
			}
		}
		$view['public'][ $field ] = $text;
	}
	return $view;
}

function enqueue_tools(): void {
	if ( ! active_features() ) { return; }
	$url = plugin_dir_url( __DIR__ ) . 'assets/';
	wp_enqueue_style( 'llq-ai-editor', $url . 'ai-editor.css', array(), \LocalSearchSEO\ASSET_VERSION );
	wp_enqueue_script( 'llq-ai-locate', $url . 'ai-locate.js', array(), \LocalSearchSEO\ASSET_VERSION, true );
	wp_enqueue_script( 'llq-ai-review', $url . 'ai-review.js', array(), \LocalSearchSEO\ASSET_VERSION, true );
	wp_enqueue_script( 'llq-ai-editor', $url . 'ai-editor.js', array( 'llq-ai-locate', 'llq-ai-review' ), \LocalSearchSEO\ASSET_VERSION, true );
}

/** No nested form or named inputs: an ordinary post save must never include the AI excerpt. */
function render_tools( \WP_Post $post, string $mode ): void {
	$features = active_features();
	$geo = 'geo' === $mode;
	if ( $geo ) {
		$features = array_intersect_key( $features, array_flip( array( 'diagnosis', 'rewrite', 'summary' ) ) );
		$mode = 'audit'; // Review/copy only. Never write to a builder document.
	}
	if ( ! $features || ! can_analyze( $post ) || ! in_array( $mode, array( 'editor', 'builder', 'audit' ), true ) ) { return; }
	$delegated = array();
	foreach ( array( 'title', 'description' ) as $field ) {
		if ( isset( $features[ $field ] ) && '' !== \LocalSearchSEO\editor_output_route( (int) $post->ID, $field ) ) { $delegated[] = $field; }
	}
	$id   = 'llq-ai-' . $mode . '-' . $post->ID;
	$edit = 'audit' === $mode ? get_edit_post_link( $post->ID, 'raw' ) : '';
	?>
	<section class="llq-ai-tools" data-llq-ai-tools="<?php echo esc_attr( $mode ); ?>" hidden
		data-endpoint="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
		<?php if ( isset( $features['links'] ) && 'editor' === $mode && 'publish' === $post->post_status ) : ?>
			data-link-endpoint="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
			data-link-nonce="<?php echo esc_attr( wp_create_nonce( 'llq_maintenance_link_preview' ) ); ?>"
		<?php endif; ?>
		data-post-id="<?php echo (int) $post->ID; ?>"
		data-ai-delegated="<?php echo esc_attr( implode( ' ', $delegated ) ); ?>"
		data-nonce="<?php echo esc_attr( wp_create_nonce( 'llq_ai_seo_' . $post->ID ) ); ?>"
		data-intents="<?php echo esc_attr( wp_json_encode( \LocalSearchSEO\topic_intents() ) ); ?>">
		<button type="button" class="llq-ai-launch" data-ai-open aria-expanded="false" aria-controls="<?php echo esc_attr( $id ); ?>">
			<?php echo wp_kses( \LocalSearchSEO\ui_icon( 'focus' ), \LocalSearchSEO\ui_icon_elements() ); ?>
			<strong><?php if ( $geo ) { esc_html_e( 'AI 内容优化', 'local-search-seo' ); } else { esc_html_e( 'AI 页面分析', 'local-search-seo' ); } ?></strong>
			<span data-ai-caption>预览发送内容</span>
			<?php echo wp_kses( \LocalSearchSEO\ui_icon( 'chevron' ), \LocalSearchSEO\ui_icon_elements() ); ?>
		</button>
		<div class="llq-ai-sheet" id="<?php echo esc_attr( $id ); ?>" hidden>
			<div class="llq-ai-bar">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-ai' ) ); ?>" target="_blank" rel="noopener">管理功能 ↗</a>
				<details class="llq-ai-log" data-ai-log>
					<summary>我的优化记录</summary>
					<div data-ai-log-items aria-live="polite"></div>
				</details>
			</div>
			<div data-ai-review hidden>
				<div class="llq-ai-plan<?php echo count( $features ) <= 3 ? ' llq-ai-plan-compact' : ''; ?>">
					<fieldset class="llq-ai-choices">
						<legend>选择任务 <span data-ai-selected></span></legend>
						<?php foreach ( feature_groups() as $group => $keys ) : ?>
							<?php $available = array_intersect_key( $features, array_flip( $keys ) ); ?>
							<?php if ( ! $available ) { continue; } ?>
							<div class="llq-ai-choice-set" role="group" aria-label="<?php echo esc_attr( $group ); ?>">
								<strong><?php echo esc_html( $group ); ?></strong>
								<div>
									<?php foreach ( $available as $feature => $label ) : ?>
										<label><input type="checkbox" data-ai-feature="<?php echo esc_attr( $feature ); ?>" <?php checked( $feature, array_key_first( $features ) ); ?>><span><?php echo esc_html( $label ); ?></span></label>
									<?php endforeach; ?>
								</div>
							</div>
						<?php endforeach; ?>
						<?php if ( isset( $features['explain'] ) ) : ?>
							<p class="llq-ai-note" data-ai-no-checks hidden>本站暂未发现可解读的问题。</p>
							<div class="llq-ai-checks" data-ai-checks hidden>
								<strong>随摘录发送的检查项</strong>
								<ul></ul>
							</div>
						<?php endif; ?>
					</fieldset>
					<div class="llq-ai-reading">
						<label class="llq-ai-part" data-ai-part-row hidden>正文分段<select data-ai-part></select></label>
						<p class="llq-ai-routing" data-ai-routing hidden>
							<span data-ai-routing-text></span>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-output-owner' ) ); ?>" target="_blank" rel="noopener noreferrer">查看输出分工 ↗</a>
						</p>
						<details data-ai-reference hidden>
							<summary>对照搜索信息 <span class="llq-ai-note">仅供查看，不发送</span></summary>
							<dl class="llq-ai-values">
								<dt>预览标题</dt><dd data-ai-local-title></dd>
								<dt>预览描述</dt><dd data-ai-local-description></dd>
							</dl>
							<p class="llq-ai-note" data-ai-observation></p>
							<dl class="llq-ai-values" data-ai-observed hidden>
								<dt>实测标题</dt><dd data-ai-public-title></dd>
								<dt>实测描述</dt><dd data-ai-public-description></dd>
							</dl>
							<?php if ( 'publish' === $post->post_status ) : ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=local-search-seo-inspect&ids=' . (int) $post->ID ) ); ?>" target="_blank" rel="noopener noreferrer">复检公开页面 ↗</a>
							<?php endif; ?>
						</details>
						<details data-ai-inputs open>
							<summary>本次发送内容 <span class="llq-ai-note">来自已保存页面</span></summary>
							<dl class="llq-ai-values">
								<?php foreach ( array( 'name' => '页面名称', 'title' => '手填标题', 'description' => '手填描述', 'focus' => '目标词' ) as $key => $label ) : ?>
									<dt><?php echo esc_html( $label ); ?></dt><dd data-ai-value="<?php echo esc_attr( $key ); ?>"></dd>
								<?php endforeach; ?>
							</dl>
							<div class="llq-ai-line">
								<label for="<?php echo esc_attr( $id . '-excerpt' ); ?>">正文摘录</label>
								<span data-ai-count></span>
							</div>
							<textarea data-ai-excerpt rows="4" id="<?php echo esc_attr( $id . '-excerpt' ); ?>" aria-describedby="<?php echo esc_attr( $id . '-note ' . $id . '-reason' ); ?>" placeholder="暂无正文。可手动输入，或保存原页面后重新读取。"></textarea>
							<p class="llq-ai-note" data-ai-location role="status"></p>
							<p class="llq-ai-note" id="<?php echo esc_attr( $id . '-note' ); ?>" data-ai-note></p>
						</details>
					</div>
				</div>
				<?php if ( isset( $features['links'] ) || isset( $features['overlap'] ) ) : ?>
					<details class="llq-ai-related" data-ai-related hidden open>
						<summary>选择对照页面 <span class="llq-ai-note" data-ai-related-count></span></summary>
						<p class="llq-ai-note" data-ai-related-note></p>
						<div data-ai-pages></div>
					</details>
				<?php endif; ?>
				<div class="llq-ai-dispatch">
					<div class="llq-ai-destination">
						<span class="llq-ai-note">发送至</span>
						<strong data-ai-model></strong><span data-ai-base dir="ltr"></span>
					</div>
					<p data-ai-estimate class="llq-ai-note"></p>
					<p data-ai-reason class="llq-ai-note" id="<?php echo esc_attr( $id . '-reason' ); ?>" role="status"></p>
					<div class="llq-ai-actions-row">
						<button type="button" data-ai-run class="llq-ai-primary" aria-describedby="<?php echo esc_attr( $id . '-reason' ); ?>">发送并分析</button>
						<button type="button" data-ai-force hidden>重新分析</button>
						<button type="button" data-ai-refresh>重新读取本站</button>
						<strong data-ai-quota></strong>
					</div>
				</div>
			</div>
			<p data-ai-status role="status" aria-live="polite" aria-atomic="true"></p>
			<button type="button" data-ai-retry hidden>重试读取本站</button>
			<div data-ai-undo hidden></div>
			<div data-ai-results role="region" aria-label="分析建议" tabindex="-1" hidden></div>
			<?php if ( $edit ) : ?>
				<a class="llq-ai-edit" href="<?php echo esc_url( add_query_arg( 'llq_panel', $geo ? 'geo' : 'seo', $edit ) ); ?>" target="_blank" rel="noopener">编辑原页面 ↗</a>
			<?php endif; ?>
		</div>
	</section>
	<?php
}
