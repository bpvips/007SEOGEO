<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

const TASK_REPORT_LIMIT = 30000;

function task_report_read( string $key ) {
	$value = get_transient( $key );
	if ( ! is_string( $value ) ) { return is_array( $value ) ? $value : false; }
	if ( 0 !== strpos( $value, 'gz:' ) || ! function_exists( 'gzuncompress' ) ) { return false; }
	$bytes = base64_decode( substr( $value, 3 ), true );
	$json = false !== $bytes ? @gzuncompress( $bytes, 12582912 ) : false;
	$report = $json ? json_decode( $json, true ) : null;
	return isset( $report['stamp'] ) && is_array( $report['current'] ?? null ) ? $report : false;
}

function task_report_store( string $key, array $summary ): bool {
	$value = $summary;
	if ( max( count( $summary['current'] ), count( $summary['before'] ) ) > 3000 && function_exists( 'gzcompress' ) && function_exists( 'gzuncompress' ) ) {
		$json = wp_json_encode( $summary );
		if ( ! $json || strlen( $json ) > 12582912 ) { return false; }
		$bytes = gzcompress( $json, 1 );
		if ( false !== $bytes ) { $value = 'gz:' . base64_encode( $bytes ); }
	}
	return set_transient( $key, $value, 720 * HOUR_IN_SECONDS ) || get_transient( $key ) === $value;
}

function task_key(): string {
	return 'llq_inspection_tasks_' . get_current_user_id();
}

function task_stamp( array $summary, int $id, array $tasks ): string {
	return wp_hash( serialize( array( get_current_blog_id(), get_current_user_id(), $summary['stamp'], $id, $tasks ) ) );
}

function task_submit(): void {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_die( '无权限。', '', array( 'response' => 403 ) ); }
	$id = maintenance_input( $_POST, 'post_id' );
	check_admin_referer( 'llq_task', '_llq_task_' . (int) $id );
	$mode = maintenance_input( $_POST, 'stage' );
	if ( ! ctype_digit( $id ) || ! in_array( $mode, array( 'working', 'later', 'reset' ), true ) ) { wp_die( '任务无效。', '', array( 'response' => 400 ) ); }
	$id = (int) $id;
	$summary = task_report_read( 'llq_inspection_local_' . get_current_user_id() );
	$tasks = get_transient( task_key() ) ?: array();
	$state = audit_state();
	if ( ! is_array( $summary ) || empty( $summary['stamp'] ) || ! is_array( $tasks )
		|| ! hash_equals( task_stamp( $summary, $id, $tasks ), maintenance_input( $_POST, 'ticket' ) )
		|| ( 'reset' !== $mode && ( empty( $summary['current'][$id] ) || $state['pending'] || $state['stale'] || $state['run']
			|| ( $summary['revision'] ?? '' ) !== task_revision( $state ) || ( $id && ! bulk_eligible( $id ) ) ) ) ) {
		wp_die( '任务或检查范围已变化。请返回网站检查，处理待复查内容后刷新。', '', array( 'response' => 409 ) );
	}
	if ( 'reset' === $mode ) { unset( $tasks[$id] ); }
	else {
		if ( ! isset( $tasks[$id] ) && count( $tasks ) >= 200 ) { wp_die( '请先清理已完成的标记，最多同时标记 200 页。' ); }
		$tasks[$id] = array( 'mode' => $mode, 'codes' => $summary['current'][$id], 'time' => time() );
	}
	if ( ! set_transient( task_key(), $tasks, 30 * DAY_IN_SECONDS ) && get_transient( task_key() ) !== $tasks ) { wp_die( '未能保存个人标记。', '', array( 'response' => 500 ) ); }
	wp_safe_redirect( audit_screen_url( array( 'tracking' => 1, 'saved' => $id ) ), 303 );
	exit;
}

function task_revision( array $state ): string {
	return implode( ':', array( $state['snapshot'], $state['updated'], $state['settings_rev'] ?? 0 ) );
}

function task_series( array $last, array $current, array $counts, int $time ): array {
	$series = (array) ( $last['series'] ?? array() );
	$series[] = array( 'time' => $time, 'total' => count( $current ), 'pages' => count( array_filter( $current, 'strlen' ) ),
		'new' => $last ? $counts['新增'] : null, 'resolved' => $last ? $counts['已解决'] : null,
		'added' => $last ? count( array_diff_key( $current, $last['current'] ) ) : null,
		'removed' => $last ? count( array_diff_key( $last['current'], $current ) ) : null );
	return array_slice( $series, -12 );
}

function render_tasks( array $summary, string $reason ): void {
	echo '<div class="wrap llq-workspace llq-site-audit llq-coverage">';
	render_seo_navigation( 'audit' );
	render_workspace_header( 'seo', '网站检查 / 我的任务与趋势' );
	echo '<a href="' . esc_url( audit_screen_url() ) . '">← 返回网站检查</a><section class="llq-panel">';
	if ( empty( $summary['series'] ) ) {
		echo '<p>' . esc_html( $reason ) . '</p></section></div>';
		return;
	}
	echo '<h2>站内问题趋势</h2><p>按完整报告中的优先问题统计，最近 12 次。新增和解决按可比较的规则数计算。范围变动单独列出。</p>';
	echo '<div class="llq-table-wrap llq-task-trend" tabindex="0" role="region" aria-label="站内问题趋势表"><table class="widefat striped"><thead><tr><th>记录时间</th><th>待办页 / 检查页</th><th>新增项</th><th>解决项</th><th>进入 / 移出范围</th></tr></thead><tbody>';
	foreach ( array_reverse( $summary['series'] ) as $point ) {
		echo '<tr><td>' . esc_html( wp_date( 'm-d H:i', $point['time'] ) ) . '</td><td>' . (int) $point['pages'] . ' / ' . (int) $point['total'] . '</td><td>' . esc_html( $point['new'] ?? '—' ) . '</td><td>' . esc_html( $point['resolved'] ?? '—' ) . '</td><td>' . ( null === $point['added'] ? '—' : (int) $point['added'] . ' / ' . (int) $point['removed'] ) . '</td></tr>';
	}
	echo '</tbody></table></div></section><section class="llq-panel"><h2>我的任务</h2>';
	if ( isset( $_GET['saved'] ) ) { workspace_message( '个人标记已更新。', 'success' ); }
	echo '<p>跟踪重复标题、重复内容、描述、图片说明、入链等优先问题，复查清除命中后才算解决。公开标签另行复检。个人记录缓存 30 天，清缓存可能提前失效。</p>';
	$tasks = get_transient( task_key() ) ?: array();
	if ( ! is_array( $tasks ) ) { $tasks = array(); }
	$labels = array( 'open' => '待处理', 'working' => '处理中', 'later' => '稍后', 'fixed' => '已解决', 'outside' => '已移出范围' );
	$groups = array_fill_keys( array_keys( $labels ), array() );
	foreach ( $summary['current'] + $tasks as $id => $codes ) {
		if ( ! isset( $summary['current'][$id] ) ) { $groups['outside'][] = $id; continue; }
		if ( '' === $codes ) {
			if ( isset( $tasks[$id] ) || ! empty( $summary['before'][$id] ) ) { $groups['fixed'][] = $id; }
			continue;
		}
		$stage = ( $tasks[$id]['codes'] ?? '' ) === $codes ? $tasks[$id]['mode'] : 'open';
		$groups[$stage][] = $id;
	}
	$mode = maintenance_input( $_GET, 'stage' );
	if ( ! isset( $labels[$mode] ) ) { $mode = 'open'; }
	echo '<nav class="llq-coverage-filters">';
	foreach ( $labels as $key => $label ) {
		echo '<a ' . ( $key === $mode ? 'aria-current="page"' : '' ) . ' href="' . esc_url( audit_screen_url( array( 'tracking' => 1, 'stage' => $key ) ) ) . '">' . esc_html( $label ) . ' ' . count( $groups[$key] ) . '</a>';
	}
	echo '</nav>';
	if ( ! $groups[$mode] ) { echo '<p>当前分组没有记录。</p>'; }
	$pg = max( 1, absint( maintenance_input( $_GET, 'pg' ) ) );
	$rules = audit_rule_labels();
	foreach ( array_slice( $groups[$mode], ( $pg - 1 ) * 20, 20 ) as $id ) {
		$visible = 'outside' !== $mode && ( ! $id || bulk_eligible( $id ) );
		echo '<div class="llq-track-row"><div><strong>' . esc_html( ! $visible ? '#' . $id : ( $id ? get_the_title( $id ) . ' · #' . $id : '首页' ) ) . '</strong>';
		$codes = $summary['current'][$id] ?? '';
		if ( $visible ) {
			echo '<small>' . esc_html( implode( '、', array_intersect_key( $rules, array_flip( explode( ',', $codes ) ) ) ) ) . '</small>';
			echo '<a href="' . esc_url( audit_screen_url( array( 'audit_item' => $id ) ) ) . '">查看详情与复查</a>';
		}
		echo '</div><form class="llq-actions" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">';
		wp_nonce_field( 'llq_task', '_llq_task_' . (int) $id, false );
		echo '<input type="hidden" name="action" value="llq_task"><input type="hidden" name="post_id" value="' . (int) $id . '"><input type="hidden" name="ticket" value="' . esc_attr( task_stamp( $summary, $id, $tasks ) ) . '">';
		if ( $visible && $codes && 'working' !== $mode ) { echo '<button class="button" name="stage" value="working">开始处理</button>'; }
		if ( $visible && $codes && 'later' !== $mode ) { echo '<button class="button" name="stage" value="later">稍后</button>'; }
		if ( isset( $tasks[$id] ) ) { echo '<button class="button-link" name="stage" value="reset">清除标记</button>'; }
		echo '</form></div>';
	}
	maintenance_nav( audit_screen_url( array( 'tracking' => 1, 'stage' => $mode ) ), 'pg', $pg, 20 * $pg < count( $groups[$mode] ) );
	echo '</section></div>';
}
