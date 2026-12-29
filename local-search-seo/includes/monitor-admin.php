<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function monitor_url( string $result = '' ): string {
	$args = array( 'monitor' => '1' );
	if ( $result ) { $args['observed'] = $result; }
	return audit_screen_url( $args );
}

function monitor_submit(): void {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== request_http_method() ) { wp_die( '需要站点管理权限。', '', array( 'response' => 403 ) ); }
	check_admin_referer( 'llq_monitor' );
	require_once __DIR__ . '/monitor-sample.php';
	$op = sanitize_key( wp_unslash( $_POST['operation'] ?? '' ) );
	$stamp = sanitize_text_field( wp_unslash( $_POST['revision'] ?? '' ) );
	$input = filter_var( wp_unslash( $_POST['targets'] ?? '' ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/\A[0-9\s,，、]{0,300}\z/u' ) ) );
	if ( ! is_string( $input ) ) { wp_die( '请按提示填写内容编号。', '', array( 'response' => 400 ) ); }
	$confirm = 'yes' === sanitize_key( wp_unslash( $_POST['confirm'] ?? '' ) );
	if ( ! in_array( $op, array( 'enable', 'pause', 'clear', 'check', 'accept' ), true ) ) {
		wp_die( '无效操作。', '', array( 'response' => 400 ) );
	}
	$result = monitor_run( $op, $stamp, $input, $confirm );
	if ( is_wp_error( $result ) ) {
		wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 409, 'back_link' => true ) );
	}
	wp_safe_redirect( monitor_url( $op ) . ( in_array( $op, array( 'accept', 'check' ), true ) ? '#llq-monitor-' . (int) $input : '' ), 303 );
	exit;
}

function monitor_badge( string $status ): string {
	$labels = array(
		'stable' => '与基准一致', 'known' => '已确认现状', 'attention' => '首次发现问题',
		'changed' => '已变化', 'uncertain' => '时效未验证', 'failed' => '未能核对',
	);
	return $labels[ $status ] ?? '待首次检查';
}

function monitor_attention( array $state ): array {
	$attention = $unknown = 0;
	foreach ( $state['pages'] as $page ) {
		if ( ! empty( $page['pending'] ) || in_array( $page['status'] ?? '', array( 'changed', 'attention' ), true ) ) { ++$attention; }
		if ( in_array( $page['status'] ?? '', array( 'uncertain', 'failed' ), true ) ) { ++$unknown; }
	}
	$parts = array();
	if ( $attention ) { $parts[] = $attention . ' 页待核对'; }
	if ( $unknown ) { $parts[] = $unknown . ' 页未验证'; }
	if ( $state['running'] ) {
		$next = wp_next_scheduled( MONITOR_HOOK );
		if ( ! monitor_authorized( $state ) || ! $next ) { $parts[] = '请重新确认定时监测'; }
		elseif ( time() - $next > HOUR_IN_SECONDS ) { $parts[] = '定时任务延迟'; }
	}
	return $parts;
}

function render_monitor_notice(): void {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$state = monitor_state();
	$parts = monitor_attention( $state );
	if ( ! $parts ) { return; }
	echo '<div class="llq-review-changes"><strong>重点页监测' . esc_html( $state['running'] ? '' : '（已暂停）' ) . ' · ' . esc_html( implode( '，', $parts ) ) . '</strong>';
	echo '<a href="' . esc_url( monitor_url() ) . '">查看监测记录</a></div>';
}

function monitor_form( string $op, string $stamp, ?int $id = null ): void {
	?>
	<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" data-llq-loading="正在处理…">
		<input type="hidden" name="action" value="llq_monitor">
		<input type="hidden" name="operation" value="<?php echo esc_attr( $op ); ?>">
		<input type="hidden" name="revision" value="<?php echo esc_attr( $stamp ); ?>">
		<?php if ( null !== $id ) : ?><input type="hidden" name="targets" value="<?php echo (int) $id; ?>"><?php endif; ?>
		<?php wp_nonce_field( 'llq_monitor' ); ?>
	<?php
}

function monitor_value( array $field ): string {
	if ( ! $field ) { return '暂无证据'; }
	if ( ! $field['count'] ) { return '未见'; }
	return $field['count'] . ' 项 · ' . ( '' === $field['text'] ? '空值' : $field['text'] );
}

function render_monitor_row( int $id, array $row, string $stamp ): void {
	$sample = $row['sample'] ?? array();
	$base = $row['base'] ?? array();
	$url = monitor_target( $id );
	$title = $id ? ( $url ? get_the_title( $id ) : '非公开或不可用' ) : '首页';
	?>
	<section class="llq-panel" id="llq-monitor-<?php echo (int) $id; ?>">
		<div class="llq-panel-heading">
			<h2><?php echo esc_html( '#' . $id . ' · ' . $title ); ?></h2>
			<strong><?php echo esc_html( monitor_badge( $row['status'] ?? '' ) ); ?></strong>
		</div>
		<?php if ( $url ) : ?><a class="llq-coverage-url" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $url ); ?></a>
		<?php else : ?><p>已停止请求该地址。检查发布状态、密码和公开内容类型，或从监测列表移除。</p><?php endif; ?>
		<?php if ( $sample ) : ?>
			<p><?php echo esc_html( wp_date( 'Y-m-d H:i:s', $sample['time'] ) . ( $sample['code'] ? ' · HTTP ' . $sample['code'] : '' ) . ' · ' . $sample['note'] ); ?></p>
			<?php if ( $url ) : ?>
				<?php if ( $url !== $sample['url'] ) : ?><p>网址已变，以下是变更前的记录，请重新核对。</p><?php endif; ?>
				<?php if ( ! empty( $row['pending'] ) ) : ?><p>上次发现仍待核对 · <?php echo esc_html( wp_date( 'm-d H:i', $row['pending']['time'] ) . ' · ' . implode( '、', $row['pending']['notes'] ) ); ?>。本次未验证，不能据此消除提醒。</p><?php endif; ?>
				<?php if ( $row['changes'] ) : ?><p><strong><?php echo esc_html( ( $sample['verified'] ? '与基准不同' : '当前观测不同，待复检' ) . ' · ' . implode( '、', $row['changes'] ) ); ?></strong></p><?php endif; ?>
				<?php if ( $sample['issues'] ) : ?><p><?php echo esc_html( '本次观察 · ' . implode( '、', $sample['issues'] ) ); ?></p><?php endif; ?>
				<?php if ( $sample['fields'] || $base ) : ?>
					<details class="llq-question" <?php echo in_array( $row['status'], array( 'changed', 'attention' ), true ) ? 'open' : ''; ?>>
						<summary>对照标签 · <?php echo esc_html( $base ? '基准于 ' . wp_date( 'Y-m-d H:i:s', $base['time'] ) . ' 采集' : '暂无基准' ); ?></summary>
						<?php if ( $base && $base['url'] !== $sample['url'] ) : ?><p>基准地址 <?php echo esc_html( $base['url'] ); ?></p><?php endif; ?>
						<div class="llq-table-scroll"><table class="widefat striped">
						<thead><tr><th scope="col">检查项</th><th scope="col">基准</th><th scope="col">最近一次</th></tr></thead>
						<tbody>
						<?php foreach ( monitor_labels() as $key => $label ) : ?>
							<tr><th scope="row"><?php echo esc_html( $label . ( in_array( $label, $row['changes'], true ) ? ' · 不同' : '' ) ); ?></th>
								<td><?php echo esc_html( monitor_value( $base['fields'][ $key ] ?? array() ) ); ?></td>
								<td><?php echo esc_html( monitor_value( $sample['fields'][ $key ] ?? array() ) ); ?></td></tr>
						<?php endforeach; ?>
						</tbody></table></div>
						<p class="description">按字段内容与数量比较。长值仅展示摘要，未见 Robots 不等于禁止索引。</p>
					</details>
				<?php endif; ?>
				<?php if ( $sample['verified'] && $sample['time'] <= time() - HOUR_IN_SECONDS && in_array( $row['status'], array( 'attention', 'changed' ), true ) ) : ?>
					<p>最近样本已超过一小时。请先点击「立即核对本页」，再决定是否替换基准。</p>
				<?php elseif ( $sample['verified'] && $url === $sample['url'] && in_array( $row['status'], array( 'attention', 'changed' ), true ) ) : ?>
					<?php monitor_form( 'accept', $stamp, $id ); ?>
					<p><label><input type="checkbox" name="confirm" value="yes" required> 我已核对并接受该次公开输出，仅替换比较基准，不修改页面。</label>
					<button type="submit" class="button">设为新基准</button></p></form>
				<?php endif; ?>
			<?php endif; ?>
		<?php endif; ?>
		<div class="llq-actions">
			<?php if ( $url ) : ?>
				<?php monitor_form( 'check', $stamp, $id ); ?>
				<button class="button" type="submit">立即核对本页</button></form>
				<a href="<?php echo esc_url( inspection_url( array( 'ids' => $id ) ) ); ?>">完整复检</a>
				<?php if ( $id && current_user_can( 'edit_post', $id ) && get_edit_post_link( $id ) ) : ?><a href="<?php echo esc_url( get_edit_post_link( $id, 'raw' ) ); ?>">编辑原页面</a><?php endif; ?>
			<?php endif; ?>
		</div>
	</section>
	<?php
}

function render_monitor(): void {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	require_once __DIR__ . '/monitor-sample.php';
	$state = monitor_state();
	$stamp = monitor_stamp( $state );
	$active = $state['running'];
	$next = $active && monitor_authorized( $state ) ? wp_next_scheduled( MONITOR_HOOK ) : false;
	$messages = array( 'enable' => '已保存监测范围。', 'check' => '已更新本次核对记录。', 'pause' => '已暂停，保留基准与记录。', 'clear' => '已关闭并清空监测记录。', 'accept' => '已保存该次样本作为比较基准。' );
	?>
	<div class="wrap llq-workspace llq-site-audit llq-coverage">
		<?php render_seo_navigation( 'audit' ); ?>
		<div class="llq-page-intro">
			<?php render_workspace_header( 'seo', '网站检查 / 重点页监测' ); ?>
			<a href="<?php echo esc_url( audit_screen_url() ); ?>">返回网站检查</a>
		</div>
		<?php if ( isset( $messages[ query_value( 'observed' ) ] ) ) { workspace_message( $messages[ query_value( 'observed' ) ], 'success' ); } ?>
		<section class="llq-panel">
			<div class="llq-panel-heading"><h2>定时监测</h2><strong><?php echo esc_html( $active ? ( $next ? '已启用' : '待重新启用' ) : ( $state['targets'] ? '已暂停' : '未启用' ) ); ?></strong></div>
			<p>仅向本站匿名读取公开页面。每小时按顺序检查 1 页，不跟随跳转、不使用 AI。异常在优化总览提醒。</p>
			<?php if ( $next ) : ?>
				<p><?php echo esc_html( sprintf( '下次计划 %1$s · #%2$d · 每页约 %3$d 小时一次', wp_date( 'Y-m-d H:i', $next ), $state['targets'][ $state['cursor'] ], count( $state['targets'] ) ) ); ?></p>
				<p class="description">依赖 WordPress 定时任务，低访问量或系统未执行计划时可能延迟。可立即核对单页。</p>
			<?php elseif ( $active ) : ?><p>任务未登记或原管理员权限失效。请核对清单，重新启用。</p><?php endif; ?>
			<?php if ( $active ) : ?>
				<?php monitor_form( 'pause', $stamp ); ?><button type="submit" class="button">暂停监测</button></form>
			<?php endif; ?>
			<details class="llq-question" <?php echo ! $active || ! $next ? 'open' : ''; ?>>
				<summary>选择页面与启用</summary>
				<?php monitor_form( 'enable', $stamp ); ?>
				<p><label>内容编号，首页填 0，最多 12 页
				<input type="text" name="targets" class="regular-text" maxlength="300" required placeholder="0, 12, 34" value="<?php echo esc_attr( implode( ', ', $state['targets'] ) ); ?>"></label></p>
				<p>首次取得时效已确认且无异常的样本后自动建立基准。此后仅管理员可以确认替换。未验证的响应仅作观察。</p>
				<p><label><input type="checkbox" name="confirm" value="yes" required> 同意按上面范围定时访问。仅保留所选页的基准、最近样本和最近 24 条状态变化，移出清单将清除对应记录。</label></p>
				<button type="submit" class="button button-primary">保存并启用监测</button></form>
			</details>
			<?php if ( $state['targets'] ) : ?>
				<details class="llq-question"><summary>关闭与清空</summary>
					<?php monitor_form( 'clear', $stamp ); ?>
					<p><label><input type="checkbox" name="confirm" value="yes" required> 确认删除本站全部监测基准、计划和记录，不影响 SEO 设置与正文。</label></p>
					<button type="submit" class="button">关闭并清空</button></form>
				</details>
			<?php endif; ?>
		</section>
		<?php foreach ( $state['targets'] as $id ) { render_monitor_row( $id, $state['pages'][ $id ] ?? array(), $stamp ); } ?>
		<?php if ( $state['events'] ) : ?>
			<section class="llq-panel"><h2>最近变化</h2>
				<?php foreach ( array_reverse( $state['events'] ) as $event ) : ?>
					<p><a href="#llq-monitor-<?php echo (int) $event['id']; ?>"><?php echo esc_html( '#' . $event['id'] ); ?></a>
						<?php echo esc_html( wp_date( 'Y-m-d H:i', $event['time'] ) . ' · ' . monitor_badge( $event['status'] ) . ( $event['code'] ? ' · HTTP ' . $event['code'] : '' ) . ' · ' . implode( '、', array_merge( $event['changes'], $event['issues'] ) ) ); ?></p>
				<?php endforeach; ?>
			</section>
		<?php endif; ?>
	</div>
	<?php
}
