<?php
namespace LocalSearchSEO\AI;

defined( 'ABSPATH' ) || exit;

function feature_groups(): array {
	return array(
		'搜索展示' => array( 'title', 'description', 'keywords' ),
		'内容优化' => array( 'intent', 'diagnosis', 'explain', 'rewrite', 'summary' ),
		'页面关联' => array( 'links', 'overlap' ),
	);
}

/** Allow an administrator to find the missing switch without enabling any task or loading AI tools. */
function render_setup_hint( \WP_Post $post ): void {
	if ( ! current_user_can( 'manage_options' ) || ! secure_admin() ) { return; }
	$config = settings();
	if ( ! $config['enabled'] || $config['features'] || ! can_analyze( $post ) ) { return; }
	echo '<p class="llq-ai-setup-hint"><strong>AI 助手</strong> · 尚未选择单页优化功能。 <a href="' .
		esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-ai' ) ) .
		'" target="_blank" rel="noopener noreferrer">选择功能 ↗</a> 保存后刷新本页。</p>';
}

/** Keep the action label short. Descriptions explain the result an editor will see. */
function feature_descriptions(): array {
	return array(
		'title'       => '对比不同写法，挑选搜索结果里的标题',
		'description' => '用一段话说明页面能解决什么问题',
		'keywords'    => '从正文中找出适合本页的目标词',
		'intent'      => '判断读者想了解、比较还是购买',
		'diagnosis'   => '找出内容缺口和优先修改的地方',
		'explain'     => '把本站的检查结果变成具体改法',
		'rewrite'     => '逐句对照原文和建议，按需复制',
		'summary'     => '从已核对的正文中提取一至三句要点，可定位并复制',
		'links'       => '从正文定位适合添加站内链接的原句',
		'overlap'     => '比较已选页面，明确各自适合回答的问题',
	);
}

function render(): void {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	if ( ! secure_admin() ) {
		echo '<section id="llq-ai" class="llq-panel" data-llq-tab-panel="ai"><h2>AI 接入</h2>';
		echo '<p>请先为 WordPress 后台启用 HTTPS，再填写密钥。原有 SEO 和 GEO 功能仍可使用。</p></section>';
		return;
	}
	$state  = saved_state( settings() );
	$custom = 'custom' === $state['service'];
	$usage  = function_exists( __NAMESPACE__ . '\usage_today' ) ? usage_today() : null;
	$labels = feature_labels();
	$copy   = feature_descriptions();
	$token_fields = array(
		'output_tokens' => array( '单页与批量 SEO', SEO_TOKENS ),
		'image_tokens'  => array( '图片说明（Alt）', IMAGE_TOKENS ),
	);
	$icons  = array( 'inspect', 'guide', 'paths' );
	$types  = array();
	foreach ( \LocalSearchSEO\audit_content_types() as $type ) {
		$object = get_post_type_object( $type );
		if ( ! $object || ! $object->show_ui || ! $object->show_in_menu || ! current_user_can( $object->cap->edit_posts ) ) { continue; }
		// Some builders expose UI fragments as public types nested in their template libraries.
		if ( is_string( $object->show_in_menu ) ) {
			$parent = array();
			wp_parse_str( (string) wp_parse_url( $object->show_in_menu, PHP_URL_QUERY ), $parent );
			if ( is_string( $parent['post_type'] ?? null ) && \LocalSearchSEO\is_layout_type( $parent['post_type'] ) ) { continue; }
		}
		$types[ $type ] = $object->labels->name;
	}
	?>
	<section id="llq-ai" class="llq-panel llq-ai" data-llq-tab-panel="ai" aria-labelledby="llq-ai-heading">
		<form id="llq-ai-form" method="post" action="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
			data-saved="<?php echo esc_attr( wp_json_encode( $state ) ); ?>" data-official="<?php echo esc_attr( OFFICIAL ); ?>"
			data-nonce="<?php echo esc_attr( wp_create_nonce( 'llq_ai_connection' ) ); ?>" autocomplete="off">
			<header class="llq-ai-head">
				<div class="llq-ai-headline">
					<span class="llq-ai-mark" aria-hidden="true"><?php echo wp_kses( \LocalSearchSEO\ui_icon( 'pulse' ), \LocalSearchSEO\ui_icon_elements() ); ?></span>
					<div>
						<h2 id="llq-ai-heading"><?php esc_html_e( 'AI 助手', 'local-search-seo' ); ?></h2>
						<p data-ai-guide aria-live="polite">选择运营工具，按需在页面编辑器中使用。</p>
					</div>
				</div>
				<div class="llq-ai-head-actions">
					<label class="llq-ai-power">
						<span data-ai-state><?php echo $state['enabled'] ? '已启用' : '未启用'; ?></span>
						<input type="checkbox" role="switch" name="enabled" aria-label="启用 AI 接入" disabled <?php checked( $state['enabled'] ); ?>>
					</label>
					<?php if ( $types ) : ?>
						<details class="llq-ai-start" data-ai-start hidden>
							<summary class="button">选择内容 <?php echo wp_kses( \LocalSearchSEO\ui_icon( 'chevron' ), \LocalSearchSEO\ui_icon_elements() ); ?></summary>
							<div>
								<?php foreach ( $types as $type => $label ) : ?>
									<a href="<?php echo esc_url( 'post' === $type ? admin_url( 'edit.php' ) : add_query_arg( array( 'post_type' => $type ), admin_url( 'edit.php' ) ) ); ?>">
										<?php echo esc_html( $label ); ?>
									</a>
								<?php endforeach; ?>
							</div>
						</details>
					<?php endif; ?>
				</div>
			</header>
			<noscript><p>请启用 JavaScript 后管理 AI 接口。原有 SEO 和 GEO 检查不受影响。</p></noscript>
			<div class="llq-ai-layout">
				<fieldset class="llq-ai-options" data-ai-preferences disabled aria-describedby="llq-ai-access-note">
					<legend class="screen-reader-text">AI 优化功能</legend>
					<div class="llq-ai-toolbar">
						<h3>优化功能 <span data-ai-selected></span></h3>
						<div>
							<button type="button" class="llq-ai-preset" data-ai-common aria-describedby="llq-ai-common-note">添加常用三项</button>
							<button type="button" class="llq-ai-text" data-ai-clear>清空选择</button>
						</div>
					</div>
					<p id="llq-ai-common-note" class="llq-ai-common-note">常用组合包含标题建议、描述建议和内容诊断。</p>
					<?php foreach ( feature_groups() as $group_name => $features ) : ?>
						<div class="llq-ai-group llq-ai-group-<?php echo esc_attr( $features[0] ); ?>" role="group" aria-label="<?php echo esc_attr( $group_name ); ?>">
							<h4><?php echo wp_kses( \LocalSearchSEO\ui_icon( array_shift( $icons ) ), \LocalSearchSEO\ui_icon_elements() ); ?><?php echo esc_html( $group_name ); ?></h4>
							<div class="llq-ai-switches">
								<?php foreach ( $features as $feature ) : ?>
									<label class="llq-ai-toggle">
										<strong><?php echo esc_html( $labels[ $feature ] ); ?></strong>
										<span id="llq-ai-desc-<?php echo esc_attr( $feature ); ?>"><?php echo esc_html( $copy[ $feature ] ); ?></span>
										<input type="checkbox" role="switch" name="features[]" value="<?php echo esc_attr( $feature ); ?>"
											aria-label="<?php echo esc_attr( $labels[ $feature ] ); ?>" aria-describedby="llq-ai-desc-<?php echo esc_attr( $feature ); ?>"
											<?php checked( in_array( $feature, $state['features'], true ) ); ?>>
									</label>
								<?php endforeach; ?>
							</div>
						</div>
					<?php endforeach; ?>
					<div class="llq-ai-group llq-ai-group-batch" role="group" aria-label="批量操作">
						<h4><?php echo wp_kses( \LocalSearchSEO\ui_icon( 'bulk' ), \LocalSearchSEO\ui_icon_elements() ); ?>批量操作</h4>
						<div class="llq-ai-switches">
							<label class="llq-ai-toggle"><strong>批量优化</strong><span>仅启用已选的标题或描述建议，每页最多一次请求</span>
								<input type="checkbox" role="switch" name="operators[]" value="batch" aria-label="AI 批量优化" <?php checked( in_array( 'batch', $state['operators'], true ) ); ?>></label>
							<label class="llq-ai-toggle"><strong>图片说明</strong><span>发送本站小图，每张计一次。需支持图片的模型</span>
								<input type="checkbox" role="switch" name="operators[]" value="alt" aria-label="AI 图片说明" <?php checked( in_array( 'alt', $state['operators'], true ) ); ?>></label>
							<p data-ai-dependency hidden role="status">请同时开启标题建议或描述建议。</p>
							<p data-ai-batch-links hidden>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=local-search-seo-bulk' ) ); ?>" data-ai-batch-link>批量修改搜索信息 ↗</a>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=local-search-seo-bulk&mode=images' ) ); ?>" data-ai-image-link>批量核对图片说明 ↗</a>
							</p>
						</div>
					</div>
					<p class="llq-ai-access" id="llq-ai-access-note"><?php echo wp_kses( \LocalSearchSEO\ui_icon( 'setup' ), \LocalSearchSEO\ui_icon_elements() ); ?>仅限有编辑权限的管理员。发送前需确认，跨页比较还需勾选页面。</p>
				</fieldset>
				<div class="llq-ai-side">
					<div class="llq-ai-connection">
						<div class="llq-ai-row"><h3>服务与模型</h3><span data-ai-test-state></span></div>
						<fieldset disabled data-ai-fields>
							<legend class="screen-reader-text">连接设置</legend>
							<div class="llq-ai-services">
								<label>
									<input type="radio" name="provider" value="official" <?php checked( ! $custom ); ?>>
									<span class="llq-ai-logo" aria-hidden="true"></span>凌凌漆官方
								</label>
								<label><input type="radio" name="provider" value="custom" <?php checked( $custom ); ?>>自定义接口</label>
							</div>
							<div data-ai-custom <?php echo $custom ? '' : 'hidden'; ?>>
								<label for="llq-ai-base">接口地址 <span>OpenAI 兼容</span></label>
								<input type="url" id="llq-ai-base" name="base" dir="ltr" maxlength="512" value="<?php echo esc_attr( $custom ? $state['base'] : '' ); ?>" placeholder="https://api.example.com/v1" aria-describedby="llq-ai-url-note">
								<p id="llq-ai-url-note">请填公网 HTTPS 地址。只填域名时自动补 /v1。</p>
							</div>
							<label for="llq-ai-key">API 密钥 <span data-ai-key-note></span></label>
							<input type="password" id="llq-ai-key" name="key" dir="ltr" maxlength="1024" autocomplete="new-password" spellcheck="false" placeholder="填写服务商提供的 API 密钥">
							<label for="llq-ai-model">模型 ID</label>
							<div class="llq-ai-model-field">
								<input type="text" id="llq-ai-model" name="model" dir="ltr" maxlength="256" value="<?php echo esc_attr( $state['model'] ); ?>" placeholder="手填或从列表选择" spellcheck="false">
								<button type="button" data-ai-action="models" class="button">读取模型</button>
							</div>
							<div data-ai-list hidden>
								<label for="llq-ai-select" class="screen-reader-text">账号可用模型</label>
								<select id="llq-ai-select" aria-label="账号可用模型"></select>
							</div>
						</fieldset>
						<div class="llq-ai-test">
							<div class="llq-ai-address"><span>请求地址</span><bdi data-ai-target dir="ltr"><?php echo esc_html( $state['base'] ); ?></bdi></div>
							<button type="button" class="button" data-ai-action="test" disabled><?php echo wp_kses( \LocalSearchSEO\ui_icon( 'pulse' ), \LocalSearchSEO\ui_icon_elements() ); ?>测试连接</button>
						</div>
						<p class="llq-ai-caption">仅发送“<?php echo esc_html( TEST_MESSAGE ); ?>”，最多输出 <?php echo (int) TEST_TOKENS; ?> 个 token，可能计费。</p>
						<div data-ai-request-note hidden></div>
					</div>
					<div class="llq-ai-quota">
						<div class="llq-ai-row"><h3>今日用量</h3><span>全站共享</span></div>
						<?php if ( is_array( $usage ) ) : ?>
							<div class="llq-ai-usage" data-ai-used="<?php echo (int) $usage['calls']; ?>">
								<div class="llq-ai-row">
									<div>已用 <strong><?php echo (int) $usage['calls']; ?></strong> 次</div>
									<span data-ai-remaining></span>
								</div>
								<progress value="<?php echo (int) min( $usage['calls'], $state['daily_limit'] ); ?>" max="<?php echo (int) $state['daily_limit']; ?>" aria-label="今日分析使用进度"></progress>
							</div>
						<?php endif; ?>
						<label for="llq-ai-limit" class="llq-ai-limit">每日分析上限
							<span><input id="llq-ai-limit" name="daily_limit" type="number" min="1" max="<?php echo (int) MAX_ANALYSIS_LIMIT; ?>" step="1" required disabled value="<?php echo (int) $state['daily_limit']; ?>"> 次</span>
						</label>
						<p class="llq-ai-caption" data-ai-limit-note>每天按站点时区重置。读取模型和测试连接不占分析次数。</p>
						<?php if ( is_array( $usage ) && $usage['calls'] ) : ?>
							<p class="llq-ai-caption"><?php if ( $usage['calls'] > $usage['unknown'] ) { echo '已知用量 ' . esc_html( number_format_i18n( $usage['tokens'] ) ) . ' tokens。'; } ?>
								<?php if ( $usage['unknown'] ) { echo (int) $usage['unknown'] . ' 次未返回用量。'; } ?></p>
						<?php endif; ?>
						<fieldset class="llq-ai-token-limits" data-ai-tokens disabled aria-labelledby="llq-ai-tokens-heading">
							<h4 id="llq-ai-tokens-heading">单次输出 Token</h4>
							<?php foreach ( $token_fields as $name => list( $label, $preset ) ) : ?>
								<?php $cap = (int) $state[ $name ]; ?>
								<div class="llq-ai-token-row">
									<label for="llq-ai-<?php echo esc_attr( $name ); ?>-mode"><?php echo esc_html( $label ); ?></label>
									<select id="llq-ai-<?php echo esc_attr( $name ); ?>-mode" name="<?php echo esc_attr( $name ); ?>_mode" aria-describedby="llq-ai-tokens-note">
										<option value="model" <?php selected( 0 === $cap ); ?>>跟随模型</option>
										<option value="custom" <?php selected( $cap > 0 ); ?>>自定义</option>
									</select>
									<input type="number" name="<?php echo esc_attr( $name ); ?>" min="1" max="<?php echo (int) MAX_OUTPUT_TOKENS; ?>" step="1" inputmode="numeric" required
										aria-label="<?php echo esc_attr( $label . '单次输出 Token 上限' ); ?>" aria-describedby="llq-ai-tokens-error llq-ai-tokens-note"
										data-preset="<?php echo (int) $preset; ?>" value="<?php echo (int) ( $cap ?: $preset ); ?>" <?php echo $cap ? '' : 'hidden disabled'; ?>>
								</div>
							<?php endforeach; ?>
							<p id="llq-ai-tokens-error" data-ai-token-error role="alert" hidden>自定义上限请填写 1 至 <?php echo esc_html( number_format_i18n( MAX_OUTPUT_TOKENS ) ); ?> 的整数。</p>
							<p class="llq-ai-caption" id="llq-ai-tokens-note">跟随模型时不传 max_tokens，实际输出仍受服务商限制。此设置不改变每日次数和正文摘录长度。输出越长，费用可能越高。</p>
						</fieldset>
					</div>
				</div>
			</div>
			<div class="llq-ai-actions">
				<div class="llq-ai-footer-note">
					<p data-ai-result role="status" aria-live="polite" aria-atomic="true"></p>
					<span data-ai-save-hint>保存设置不会调用模型。</span>
				</div>
				<div>
					<button type="button" data-ai-discard class="llq-ai-text" hidden>放弃更改</button>
					<button type="submit" data-ai-action="save" class="button button-primary" disabled>保存设置</button>
				</div>
			</div>
			<div class="llq-ai-secondary">
				<details class="llq-ai-privacy">
					<summary>数据发送与密钥保管</summary>
					<p>读取模型使用 GET /models，测试连接和单页分析使用 POST /chat/completions。请求会向所选服务发送密钥，服务商可见服务器 IP。测试使用固定消息，分析会发送确认过的页面资料、模型 ID、任务指令及生成参数。问题解读附带本地检查项。智能内链和主题重叠仅附带勾选候选的序号、名称、目标词、摘要与链接状态。费用以服务商账单为准。</p>
					<p>批量优化逐页发送核对过的页面名称、搜索标题、描述、目标词及摘录。图片说明只在选择并确认后向当前模型逐张发送本地小图，不发送原图、网址和正文。每次新请求可能计费，与单页分析共用每日上限。</p>
					<p>每位管理员在每页最多保留 8 条加密建议摘要，最长 30 天。本站按站点和接口加密保存密钥。停用保留配置，更改服务商或地址需重新填密钥。更换 WordPress 安全密钥后可能需要重填。删除本地配置不会注销服务商账号或撤销密钥。</p>
				</details>
				<button type="button" data-ai-action="reset" class="llq-ai-text" <?php echo $state['hasKey'] ? '' : 'hidden'; ?> disabled>删除密钥与配置</button>
			</div>
		</form>
	</section>
	<?php
}
