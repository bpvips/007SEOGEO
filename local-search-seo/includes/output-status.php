<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function output_status_text( string $field, int $id, array $settings ): string {
	$detail = output_responsibility( $field, $id, $settings );
	$label = 'local' === $detail['owner'] ? '由本站插件负责' : ( 'external' === $detail['owner'] ? '由其他组件负责' : '由 ' . $detail['owner'] . ' 负责' );
	if ( 'unknown' === $detail['owner'] ) { $label = '负责方未确认'; }
	$reasons = array();
	if ( $detail['manual'] ) { $reasons[] = '全站手工让权'; }
	if ( $detail['automatic'] ) { $reasons[] = '本页自动识别'; }
	if ( $detail['provider'] ) { $reasons[] = $detail['provider'] . ' 已启用'; }
	return $label . ( $reasons ? '（' . implode( '、', $reasons ) . '）' : '' );
}

function output_blocked_switches( array $settings ): array {
	$blocked = array();
	foreach ( output_switches() as $field => list( $key, $label ) ) {
		if ( ! empty( $settings[$key] ) && output_is_manually_delegated( $field, $settings )
			&& ( 'dateUpdate' !== $field || optional_module( 'baidu' ) ) ) { $blocked[] = $label; }
	}
	return $blocked;
}

function render_output_guidance( array $settings, bool $overview = false ): void {
	$blocked = output_blocked_switches( $settings );
	if ( ! $overview ) {
		$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		$by_owner = array();
		foreach ( array( 'title' => '标题', 'description' => '描述', 'canonical' => '规范网址', 'robots' => '收录设置' ) as $field => $label ) {
			$by_owner[output_status_text( $field, $front, $settings )][] = $label;
		}
		echo '<details class="llq-question"><summary>首页的标签在哪里修改？</summary>';
		foreach ( $by_owner as $owner => $fields ) {
			echo '<p>' . esc_html( implode( '、', $fields ) . ' · ' . $owner ) . '</p>';
		}
		echo '<p>分工只说明谁应输出。若实测结果正确，保留当前设置。由其他组件负责时，请先核对主题、构造器或对应 SEO 插件。仅归档分页缺失时，可以单独检查该目录。</p>';
		echo '<a href="' . esc_url( inspection_url( array( 'ids' => '0' ) ) ) . '">复检首页</a> · <a href="#llq-archive-pages">检查归档分页</a></details>';
	}
	$profile = site_profile();
	$org = ! empty( $settings['schema'] ) && empty( $settings['organization'] ) && 'organization' === $profile['type'];
	if ( $overview && ! $blocked && ! $org ) { return; }
	if ( $blocked ) {
		echo '<div class="llq-review-changes"><strong>' . esc_html( implode( '、', $blocked ) ) . ' 已打开，但本站插件不会输出</strong>';
		echo '<p>全站已交给其他组件。请复检后再调整分工。</p>';
		if ( $overview ) { echo '<a href="' . esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-output-owner' ) ) . '">核对输出分工</a>'; }
		else { echo '<a href="' . esc_url( inspection_url() ) . '">查看公开输出</a>'; }
		echo '</div>';
	}
	if ( $org || ( ! $overview && 'auto' === $profile['type'] && empty( $settings['organization'] ) ) ) {
		echo '<p>未填机构名称，不会声明机构发布者。个人站可跳过。<a href="' . esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-organization' ) ) . '">核对机构资料</a></p>';
	}
}

function render_multiple_seo_notice(): void {
	if ( ! output_multiple_seo_providers() ) { return; }
	echo '<p class="notice notice-warning inline">同时检测到 Yoast SEO 和 Rank Math。负责方未确认，请复检公开标签和站点地图，核对是否重复。</p>';
}

function output_observed_text( string $field, ?array $item ): string {
	if ( ! $item ) { return '尚未复检或报告已过期'; }
	$when = wp_date( 'Y-m-d H:i:s T', $item['time'] );
	$note = is_string( $item['note'] ?? null ) && '' !== $item['note'] ? ' · ' . $item['note'] : '';
	$fields = is_array( $item['fields'] ?? null ) ? $item['fields'] : array();
	$read = public_read_state( $item );
	if ( 'stale' === $read ) { return '内容或设置已变化，请重新复检。'; }
	if ( ! is_array( $fields[$field] ?? null ) ) { return public_read_label( $read ) . ' · 本次没有可用的 HTML 实测结果（' . $when . '）' . $note; }
	$count = number_format_i18n( count( $fields[$field] ) );
	if ( '已验证' === $item['status'] ) { return '本次抽样 ' . $count . ' 项（' . $when . '）'; }
	return 'uncertain' === $read ? '已读取 ' . $count . ' 项 · 时效未验证（' . $when . '）' : '本次抽样尚未验证，观测到 ' . $count . ' 项（' . $when . '）' . $note;
}

function inspection_items( $report ): array {
	return is_array( $report ) ? array_filter( $report, static function ( $item ) {
		return is_array( $item ) && isset( $item['id'], $item['time'], $item['status'] )
			&& is_int( $item['id'] ) && $item['id'] >= 0 && is_int( $item['time'] ) && $item['time'] > 0
			&& is_string( $item['status'] );
	} ) : array();
}

function output_recent_report(): array {
	$items = inspection_items( get_transient( 'llq_inspection_' . get_current_user_id() ) );
	$changed = false;
	foreach ( $items as $item ) {
		if ( isset( $item['input_signature'] ) && $item['input_signature'] !== review_input_signature( $item ) ) { $changed = true; break; }
	}
	// A changed member also invalidates the other pages' cross-page conclusions.
	// Suppress obsolete format reminders in one-hour reports created before this update.
	foreach ( $items as $index => $item ) {
		if ( $changed ) { $items[$index]['needs_recheck'] = true; }
		if ( is_array( $item['content_checks'] ?? null ) ) {
			$items[$index]['content_checks'] = array_values( array_filter( $item['content_checks'], static function ( $row ) {
				// Link probes use the anchor text as their label, which can match a retired notice.
				if ( is_string( $row['detail'] ?? null ) && preg_match( '/^(?:HTTP [0-9]{3}|无法确认响应) · /', $row['detail'] ) ) { return true; }
				return ! in_array( $row['label'] ?? '', array( '语言标记或地址格式', '同一语言指向多个地址', '多语言关联' ), true );
			} ) );
		}
		if ( ! is_array( $item['geo_findings'] ?? null ) ) { continue; }
		$items[$index]['geo_findings'] = array_filter( $item['geo_findings'], static function ( $row ) {
			return ! in_array( $row['label'] ?? '', array( '核对重要陈述的出处', '文章里的数据需要注明来源吗？', '适用日期', '例外条件', '未识别到可比较的参数表' ), true );
		} );
	}
	return $items;
}

function output_settings_signature( array $settings ): string {
	return hash( 'sha256', serialize( $settings ) );
}

/** 只有按当前配置复检的标准公开地址可以用作恢复依据。 */
function output_restore_candidates( array $report, array $settings ): array {
	if ( output_seo_provider() || array_filter( array_column( $report, 'needs_recheck' ) ) ) { return array(); }
	$eligible = array();
	foreach ( output_switches() as $field => list( $switch, $label ) ) {
		if ( empty( $settings[$switch] ) || ! in_array( $field, (array) ( $settings['external'] ?? array() ), true ) ) { continue; }
		$negative = array();
		foreach ( $report as $item ) {
			$fields = is_array( $item['fields'] ?? null ) ? $item['fields'] : array();
			$rows = $fields[$field] ?? null;
			if ( is_array( $rows ) && $rows ) {
				// 其他当前样本已经发现输出，应先核对外部来源。
				$negative = array();
				break;
			}
			$previews = is_array( $item['preview'] ?? null ) ? $item['preview'] : array();
			$preview = $previews[$field] ?? null;
			if ( '已验证' !== $item['status'] || ! is_array( $rows ) || true !== ( $item['standard'] ?? false )
				|| ( $item['config_signature'] ?? '' ) !== output_settings_signature( $settings ) || ! is_string( $preview ) || '' === trim( $preview ) ) { continue; }
			$id = $item['id'];
			$url = $id ? get_permalink( $id ) : home_url( '/' );
			if ( ( $id && ! route_public_post( $id ) ) || ( $item['chain'] ?? null ) !== array( $url ) ) { continue; }
			$owner = output_responsibility( $field, $id, $settings );
			if ( 'local' === $owner['after_manual'] ) { $negative[$id] = $url; }
		}
		if ( $negative ) { $eligible[$field] = $negative; }
	}
	return $eligible;
}

/** A failed recent observation is still newer evidence than a previous success. */
function inspection_title_sample( int $id ): ?array {
	$samples = inspection_items( array( get_transient( 'llq_title_sample_' . get_current_user_id() . '_' . $id ) ) );
	if ( $samples ) { return reset( $samples ); }
	foreach ( output_recent_report() as $item ) {
		if ( $id === $item['id'] && ( $item['chain'] ?? null ) === array( get_permalink( $id ) ) ) { return $item; }
	}
	return null;
}

function render_output_restore( array $report, array $settings ): void {
	$eligible = output_restore_candidates( $report, $settings );
	if ( ! $eligible ) { return; }
	echo '<details class="llq-panel llq-danger-zone"><summary>恢复由本站插件输出</summary><p>勾选要恢复的字段，可移除对应的全站手工让权。提交前将重新核对普通访客响应。此变更影响本站可输出这些字段的页面。现有单页自动识别记录和其他输出方规则继续优先。</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="llq_inspect"><input type="hidden" name="mode" value="restore_fields">';
	echo '<input type="hidden" name="config_signature" value="' . esc_attr( output_settings_signature( $settings ) ) . '">';
	echo '<input type="hidden" name="report_signature" value="' . esc_attr( hash( 'sha256', serialize( $report ) ) ) . '">';
	wp_nonce_field( 'llq_inspect' );
	echo '<fieldset><legend>可恢复的字段</legend>';
	foreach ( $eligible as $field => $urls ) {
		echo '<p><label><input type="checkbox" name="restore_fields[]" value="' . esc_attr( $field ) . '"> ' . esc_html( output_switches()[$field][1] ) . '</label><br><span class="description">经验证为 0 项的标准地址：' . esc_html( implode( '、', $urls ) ) . '</span></p>';
	}
	echo '</fieldset>';
	echo '<p><label><input type="checkbox" name="confirm_restore" value="1" required> 我确认将所选字段的全站手工负责方改回本站插件，并提交公开复检。</label></p>';
	submit_button( '确认恢复并复检', 'primary', 'submit', false );
	echo '</form></details>';
}

/**
 * A signed head can be generated on a different path through a proxy. Before a
 * global handoff check that ordinary visitors also receive no competing tags.
 */
function restore_visitor_clear( array $urls, array $selected ): bool {
	if ( ! $urls || count( $urls ) > 3 ) { return false; }
	$deadline = microtime( true ) + 9;
	foreach ( $urls as $url ) {
		$visitor = inspection_fetch( $url, $deadline, false, false, '', '', true );
		$document = null;
		if ( empty( $visitor['body'] ) || ! empty( $visitor['render_evidence'] ) || 'cached' === ( $visitor['cache_state'] ?? '' )
			|| array_filter( $visitor['headers']['age'] ?? array(), static function ( $age ) { return '0' !== $age; } ) ) { return false; }
		list( $fields ) = inspection_parse( $visitor['body'], $visitor['headers'], $url, $document );
		if ( ! $document || 1 !== $document->query( '//head' )->length ) { return false; }
		foreach ( $selected as $field ) {
			if ( array() !== ( $fields[$field] ?? null ) ) { return false; }
		}
	}
	return true;
}

function restore_output_submit(): void {
	global $wpdb;
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== request_http_method() ) {
		wp_die( '需要站点管理权限。', '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'llq_inspect' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 恢复输出前需核对数据库中原始序列化字节以检测并发配置变动。
	$stored = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", 'llq_output_settings' ) );
	$settings = (array) maybe_unserialize( $stored );
	$report = output_recent_report();
	if ( ! hash_equals( output_settings_signature( $settings ), maintenance_input( $_POST, 'config_signature' ) )
		|| ! hash_equals( hash( 'sha256', serialize( $report ) ), maintenance_input( $_POST, 'report_signature' ) ) ) {
		wp_die( '设置或复检报告已被更新，请刷新页面并重新核对。', '', array( 'response' => 409, 'back_link' => true ) );
	}
	$eligible = output_restore_candidates( $report, $settings );
	$selected = array_unique( array_filter( (array) ( filter_var( wp_unslash( $_POST['restore_fields'] ?? array() ), FILTER_VALIDATE_REGEXP, REQUEST_KEYS ) ), 'is_string' ) );
	if ( '1' !== maintenance_input( $_POST, 'confirm_restore' ) || ! $selected || array_diff( $selected, array_keys( $eligible ) ) ) {
		wp_die( '请选择当前可以恢复的字段并确认影响范围。', '', array( 'response' => 400, 'back_link' => true ) );
	}
	$ids = array();
	foreach ( $selected as $field ) { $ids += $eligible[$field]; }
	if ( ! restore_visitor_clear( $ids, $selected ) ) {
		wp_die( '普通访客响应已出现所选字段，或无法重新核对。未修改输出分工，请复检后再试。', '', array( 'response' => 409, 'back_link' => true ) );
	}
	$settings['external'] = array_values( array_diff( $settings['external'], $selected ) );
	// 比较原始字节。一并防止其他请求在检查与写入之间覆盖该配置。
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- 以原始配置字节为写入条件，成功后清理设置缓存。
	$changed = $wpdb->query( $wpdb->prepare(
		"UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND HEX(option_value)=%s",
		maybe_serialize( $settings ), 'llq_output_settings', strtoupper( bin2hex( (string) $stored ) )
	) );
	if ( 1 !== $changed ) { wp_die( '设置未修改。请刷新并核对当前配置。', '', array( 'response' => 409, 'back_link' => true ) ); }
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'llq_output_settings', 'options' );
	inspection_save_report( inspection_collect( array_map( 'strval', array_keys( $ids ) ) ) );
	wp_safe_redirect( inspection_url( array( 'restored' => 1 ) ), 303 );
	exit;
}
