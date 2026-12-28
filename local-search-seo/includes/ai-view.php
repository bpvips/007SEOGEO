<?php
namespace LocalSearchSEO\AI;

defined( 'ABSPATH' ) || exit;

function render(): void {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	if ( ! secure_admin() ) {
		echo '<section id="llq-ai" class="llq-panel" data-llq-tab-panel="ai"><h2>AI 接入</h2>';
		echo '<p>请先为 WordPress 后台启用 HTTPS，再填写密钥。原有 SEO 和 GEO 功能仍可使用。</p></section>';
		return;
	}
	$config = settings();
	$state  = saved_state( $config );
	$custom = 'custom' === $state['service'];
	$usage  = function_exists( __NAMESPACE__ . '\usage_today' ) ? usage_today() : null;
	?>
	<section id="llq-ai" class="llq-panel llq-ai" data-llq-tab-panel="ai" aria-labelledby="llq-ai-heading">
		<form id="llq-ai-form" method="post" action="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
			data-saved="<?php echo esc_attr( wp_json_encode( $state ) ); ?>" data-official="<?php echo esc_attr( OFFICIAL ); ?>"
			data-nonce="<?php echo esc_attr( wp_create_nonce( 'llq_ai_connection' ) ); ?>" autocomplete="off">
			<div class="llq-ai-heading">
				<div>
					<h2 id="llq-ai-heading"><?php esc_html_e( 'AI 接入', 'local-search-seo' ); ?></h2>
					<span data-ai-state><?php echo $state['enabled'] ? '已启用' : '未启用'; ?></span>
				</div>
				<label class="llq-ai-toggle">启用 AI 接入<input type="checkbox" role="switch" name="enabled" disabled <?php checked( $state['enabled'] ); ?>></label>
			</div>
			<noscript><p>请启用 JavaScript 后管理 AI 接口。原有 SEO 和 GEO 检查不受影响。</p></noscript>
			<p class="llq-ai-intro">保存设置不会调用模型。停用后保留密钥和已保存的功能选择。</p>
			<div class="llq-ai-columns">
				<fieldset disabled data-ai-fields>
					<legend class="screen-reader-text">服务与模型</legend>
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
						<p id="llq-ai-url-note">填写公网 HTTPS 基础地址。只填域名时自动补 /v1，其他前缀请写完整。</p>
					</div>
					<label for="llq-ai-key">API 密钥 <span data-ai-key-note></span></label>
					<input type="password" id="llq-ai-key" name="key" dir="ltr" maxlength="1024" autocomplete="new-password" spellcheck="false" placeholder="填写服务商提供的 API 密钥">
					<label for="llq-ai-model">模型 ID</label>
					<div class="llq-ai-model-field">
						<input type="text" id="llq-ai-model" name="model" dir="ltr" maxlength="256" value="<?php echo esc_attr( $state['model'] ); ?>" placeholder="手填模型 ID，或读取后选择" spellcheck="false">
						<button type="button" data-ai-action="models" class="button">读取模型</button>
					</div>
					<div data-ai-list hidden>
						<label for="llq-ai-select" class="screen-reader-text">账号可用模型</label>
						<select id="llq-ai-select" aria-label="账号可用模型"></select>
					</div>
				</fieldset>
				<aside class="llq-ai-test" aria-labelledby="llq-ai-test-heading">
					<h3 id="llq-ai-test-heading"><?php echo wp_kses( \LocalSearchSEO\ui_icon( 'pulse' ), \LocalSearchSEO\ui_icon_elements() ); ?>连接测试</h3>
					<dl>
						<dt>目标接口</dt>
						<dd data-ai-target dir="ltr"><?php echo esc_html( $state['base'] ); ?></dd>
						<dt>测试消息</dt>
						<dd lang="en"><?php echo esc_html( TEST_MESSAGE ); ?></dd>
					</dl>
					<p>发送一次聊天请求，最多输出 <?php echo (int) TEST_TOKENS; ?> 个 token。服务商可能计费。</p>
					<button type="button" class="button" data-ai-action="test" disabled>测试连接</button>
					<p data-ai-result role="status" aria-live="polite" aria-atomic="true"></p>
				</aside>
			</div>
			<div class="llq-ai-analysis">
				<fieldset data-ai-preferences disabled aria-describedby="llq-ai-access-note">
					<legend>AI 优化功能</legend>
					<p id="llq-ai-access-note">仅有页面编辑权限的管理员可用。跨页分析需额外勾选候选页面。</p>
					<div class="llq-ai-switches">
						<?php foreach ( feature_labels() as $feature => $label ) : ?>
							<label class="llq-ai-toggle">
								<?php echo esc_html( $label ); ?>
								<input type="checkbox" role="switch" name="features[]" value="<?php echo esc_attr( $feature ); ?>" <?php checked( in_array( $feature, $state['features'], true ) ); ?>>
							</label>
						<?php endforeach; ?>
					</div>
					<div class="llq-ai-quota">
						<label for="llq-ai-limit">全站每日分析上限
							<input id="llq-ai-limit" name="daily_limit" type="number" min="1" max="<?php echo (int) MAX_ANALYSIS_LIMIT; ?>" step="1" required value="<?php echo (int) $state['daily_limit']; ?>">
							次
						</label>
						<?php if ( is_array( $usage ) ) : ?>
							<p class="llq-ai-usage">
								今日已计 <strong><?php echo (int) $usage['calls']; ?></strong> 次
								<?php if ( $usage['calls'] > $usage['unknown'] ) : ?>
									· 已知用量 <?php echo esc_html( number_format_i18n( $usage['tokens'] ) ); ?> tokens
								<?php endif; ?>
								<?php if ( $usage['unknown'] ) : ?>
									· <?php echo (int) $usage['unknown']; ?> 次未返回用量
								<?php endif; ?>
							</p>
						<?php endif; ?>
					</div>
				</fieldset>
			</div>
			<div class="llq-ai-actions">
				<button type="submit" data-ai-action="save" class="button button-primary" disabled>保存设置</button>
				<button type="button" data-ai-action="reset" class="button-link button-link-delete" <?php echo $state['hasKey'] ? '' : 'hidden'; ?> disabled>删除密钥与配置</button>
			</div>
			<details class="llq-ai-privacy">
				<summary>数据发送与密钥保管</summary>
				<p>读取模型使用 GET /models，测试连接和单页分析使用 POST /chat/completions。请求会向所选服务发送密钥，服务商可见服务器 IP。测试使用固定消息，分析会发送确认过的页面资料、模型 ID、任务指令及生成参数。问题解读附带本地检查项。智能内链和主题重叠仅附带勾选候选的序号、名称、目标词、摘要与链接状态。</p>
				<p>读取模型和测试连接不占分析次数。每日上限控制分析请求次数，费用以服务商账单为准。每位管理员在每页最多保留 8 条加密建议摘要，最长 30 天。</p>
				<p>本站按站点和接口加密保存密钥。停用保留配置，更改服务商或地址需重新填密钥。更换 WordPress 安全密钥后可能需要重填。删除本地配置不会注销服务商账号或撤销密钥。</p>
			</details>
		</form>
	</section>
	<?php
}
