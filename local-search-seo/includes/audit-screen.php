<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/coverage.php';
require_once __DIR__ . '/coverage-screen.php';
require_once __DIR__ . '/site-links.php';
require_once __DIR__ . '/site-links-screen.php';

function register_audit_screen() {
	add_action( 'wp_ajax_llq_audit_sample', __NAMESPACE__ . '\audit_sample_ajax' );
	add_action( 'admin_post_llq_map_exclusions', __NAMESPACE__ . '\save_map_exclusions' );
	add_action( 'wp_ajax_llq_link_health', __NAMESPACE__ . '\\link_health_submit' );
	add_action( 'admin_post_llq_link_health', __NAMESPACE__ . '\\link_health_submit' );
	add_action( 'wp_ajax_llq_coverage', __NAMESPACE__ . '\\coverage_submit' );
	add_action( 'admin_post_llq_coverage', __NAMESPACE__ . '\\coverage_submit' );
	add_action( 'wp_ajax_llq_link_scan', __NAMESPACE__ . '\\public_link_step' );
	add_action( 'admin_post_local_search_seo_audit', __NAMESPACE__ . '\\audit_handle_form' );
	add_action( 'wp_ajax_local_search_seo_audit_next', __NAMESPACE__ . '\\audit_handle_ajax' );
}

function audit_screen_url( array $args = array() ): string {
	return add_query_arg( array_merge( array( 'page' => 'local-search-seo-audit' ), $args ), admin_url( 'admin.php' ) );
}

function audit_screen_value( array $input, string $name ): string {
	return isset( $input[ $name ] ) && is_string( $input[ $name ] ) ? wp_unslash( $input[ $name ] ) : '';
}

function audit_view_args( ?array $input = null ): array {
	$read = static function ( string $key ) use ( $input ): string {
		return null === $input ? query_value( $key ) : audit_screen_value( $input, $key );
	};
	$args  = array();
	$segment = absint( $read( 'audit_segment' ) );
	if ( $segment ) { $args['audit_segment'] = $segment; }
	$issue = $read( 'audit_issue' );
	$kind = $read( 'audit_kind' );
	$search = sanitize_text_field( $read( 'audit_q' ) );
	if ( '' !== $search ) { $args['audit_q'] = $search; }
	$sort = $read( 'audit_sort' );
	if ( in_array( $sort, array( 'checked', 'title' ), true ) ) { $args['audit_sort'] = $sort; }
	if ( in_array( $kind, array( 'priority', 'editorial' ), true ) ) { $args['audit_kind'] = $kind; }
	$type  = sanitize_key( $read( 'audit_type' ) );
	$group = $read( 'audit_group' );
	$desc_group = $read( 'audit_desc_group' );
	$status = $read( 'audit_status' );
	$size  = absint( $read( 'audit_size' ) );
	$page  = absint( $read( 'audit_p' ) );
	if ( in_array( $issue, array_keys( audit_rule_labels() + public_audit_labels() + relation_labels() ), true ) ) {
		$args['audit_issue'] = $issue;
	}
	if ( '' !== $type ) {
		$args['audit_type'] = $type;
	}
	if ( preg_match( '/^[a-f0-9]{64}$/D', $group ) ) {
		$args['audit_group'] = $group;
	}
	if ( preg_match( '/^[a-f0-9]{64}$/D', $desc_group ) ) { $args['audit_desc_group'] = $desc_group; }
	if ( isset( audit_status_labels()[$status] ) ) { $args['audit_status'] = $status; }
	if ( in_array( $size, array( 10, 20, 50 ), true ) ) { $args['audit_size'] = $size; }
	if ( $page > 1 ) {
		$args['audit_p'] = $page;
	}
	return $args;
}

function audit_form_fields( string $command, array $args = array() ) {
	wp_nonce_field( 'local_search_seo_audit', '_llq_audit_nonce', false );
	$fields = array_merge( $args, array( 'action' => 'local_search_seo_audit', 'command' => $command ) );
	foreach ( $fields as $key => $value ) {
		printf( '<input type="hidden" name="%s" value="%s" />', esc_attr( $key ), esc_attr( (string) $value ) );
	}
}

/** 无浏览器脚本时也可以逐批提交。 */
function audit_scan_button( $state = null ) {
	$state   = $state ?? audit_state();
	$running = 'running' === $state['status'];
	$label   = $running ? '继续检查' : ( 'complete' === $state['status'] ? '重新检查' : '开始检查' );
	?>
	<form class="llq-audit-run-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php audit_form_fields( $running ? 'next' : 'start', audit_view_args() ); ?>
		<button class="button button-primary" type="submit" title="完成后将抽查最多 3 个本站公开页面"><?php echo wp_kses( ui_icon( 'complete' === $state['status'] ? 'refresh' : 'play' ), ui_icon_elements() ) . esc_html( $label ); ?></button>
	</form>
	<?php
}

function audit_handle_form() {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== request_http_method() ) {
		wp_die( '只有管理员可提交网站检查。', '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'local_search_seo_audit', '_llq_audit_nonce' );
	$command = audit_screen_value( $_POST, 'command' );
	$args    = audit_view_args( $_POST );
	if ( 'bulk' === $command ) {
		$selected = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? filter_var( wp_unslash( $_POST['ids'] ), FILTER_VALIDATE_REGEXP, REQUEST_IDS ) : array();
		$ids = array_unique( array_filter( array_map( static function ( $id ) {
			return is_string( $id ) && ctype_digit( $id ) ? (int) $id : 0;
		}, array_slice( $selected, 0, 51 ) ) ) );
		if ( ! $ids || count( $ids ) > 20 || count( $selected ) > 50 ) {
			wp_die( '请勾选 1 至 20 个可编辑的公开页面。', '', array( 'response' => 400, 'back_link' => true ) );
		}
		foreach ( $ids as $id ) {
			if ( ! bulk_content_eligible( $id ) ) { wp_die( '所选内容已不在可编辑范围。', '', array( 'response' => 403, 'back_link' => true ) ); }
		}
		if ( '1' === audit_screen_value( $_POST, 'image_review' ) ) {
			wp_safe_redirect( maintenance_url( 'bulk', array( 'mode' => 'images', 'ids' => implode( ',', $ids ) ) ), 303 );
			exit;
		}
		if ( '1' === audit_screen_value( $_POST, 'public_review' ) ) {
			if ( count( $ids ) > 3 ) { wp_die( '每次公开复检最多选择 3 页。', '', array( 'response' => 400, 'back_link' => true ) ); }
			wp_safe_redirect( inspection_url( array( 'ids' => implode( ',', $ids ) ) ), 303 );
			exit;
		}
		wp_safe_redirect( maintenance_url( 'bulk', array( 'ids' => implode( ',', $ids ) ) ), 303 );
		exit;
	}
	if ( 'recheck' === $command ) {
		$id = audit_screen_value( $_POST, 'item_id' );
		if ( ! preg_match( '/^[0-9]+$/D', $id ) ) {
			wp_die( '无效的页面编号。', '', array( 'response' => 400 ) );
		}
		$result = audit_recheck( (int) $id );
		$args['audit_notice'] = 'rechecked';
		if ( (string) $id === audit_screen_value( $_POST, 'audit_item' ) ) { $args['audit_item'] = $id; }
	} elseif ( 'start' === $command || 'next' === $command ) {
		$result = 'start' === $command ? audit_start() : audit_state();
		$ran_step = ! is_wp_error( $result ) && 'running' === $result['status'];
		if ( $ran_step ) {
			$result = audit_step();
		}
		if ( ! is_wp_error( $result ) && 'complete' === $result['status'] && $ran_step ) {
			$args['sample_token'] = audit_queue_samples( $result );
		}
		if ( ! is_wp_error( $result ) && 'running' === $result['status'] ) {
			$args['run'] = (int) $result['run'];
			$args['resume'] = wp_create_nonce( 'llq_audit_resume_' . $args['run'] );
		}
	} else {
		wp_die( '无法识别检查操作。', '', array( 'response' => 400 ) );
	}
	if ( is_wp_error( $result ) ) {
		if ( 'audit_memory' === $result->get_error_code() ) {
			// Return to the saved report without an auto-resume token or a false success notice.
			unset( $args['audit_notice'] );
			wp_die( esc_html( $result->get_error_message() ) . ' <a href="' . esc_url( audit_screen_url( $args ) ) . '">返回网站检查</a>', '检查已暂停', array( 'response' => 409 ) );
		}
		wp_die( esc_html( $result->get_error_message() ), '网站检查', array( 'response' => 'audit_no_report' === $result->get_error_code() ? 409 : 500, 'back_link' => true ) );
	}
	wp_safe_redirect( audit_screen_url( $args ), 303 );
	exit;
}

function audit_handle_ajax() {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== request_http_method() ) {
		wp_send_json_error( array( 'message' => '当前用户没有网站检查权限。' ), 403 );
	}
	check_ajax_referer( 'local_search_seo_audit', '_llq_audit_nonce' );
	$state = audit_state();
	$run   = absint( audit_screen_value( $_POST, 'run' ) );
	if ( $run && $run === $state['run'] ) {
		$state = audit_step();
		if ( ! is_wp_error( $state ) && 'complete' === $state['status'] ) { $state['sample_token'] = audit_queue_samples( $state ); }
	}
	if ( is_wp_error( $state ) ) {
		$code = $state->get_error_code();
		wp_send_json_error( array( 'code' => $code, 'message' => $state->get_error_message() ), 'audit_memory' === $code ? 409 : 500 );
	}
	wp_send_json_success( $state );
}

/** Expiry stays in the unverified filter, without suggesting that the last request failed. */
function audit_row_status_label( array $row ): string {
	if ( 'unknown' === $row['status'] ) {
		if ( ! empty( $row['public_expired'] ) ) { return '待复检'; }
		if ( '未能读取' === ( $row['public_label'] ?? '' ) ) { return '读取失败'; }
	}
	return audit_status_labels()[$row['status']];
}

function audit_status_labels(): array {
	return array( 'passed' => '站内通过', 'action' => '待处理', 'review' => '待核对', 'advice' => '编辑建议', 'unknown' => '未验证', 'excluded' => '规则不适用' );
}

/** 已存快照和本管理员最近一次公开采样。这里不启动请求或扫描。 */
function audit_screen_rows( array $report, array $samples, array $state, ?array $pending = null ): array {
	if ( null === $pending && $state['pending'] ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 使用当前编辑队列标记报告中需要重新核对的行。
		$pending = array_fill_keys( array_map( 'intval', $wpdb->get_col( "SELECT post_id FROM {$wpdb->prefix}local_search_seo_audit_rows WHERE run_id=0" ) ), true );
	}
	$settings = (array) get_option( 'llq_output_settings' );
	$baidu = ! empty( $settings['baidu'] ) && optional_module( 'baidu' );
	foreach ( $report as $key => &$row ) {
		if ( $baidu && mb_strlen( $row['title'] ?? '', 'UTF-8' ) > 32 && owns_output( 'title', (int) $row['id'] ) ) {
			$row['issues'][] = 'baidu_length';
		}
		$tasks = audit_task_codes( $row['issues'] );
		$row['issues'] = array_merge( $tasks, array_diff( $row['issues'], $tasks ) );
		$row['basic'] = $tasks ? '待处理' : '通过';
		$row['quality'] = array_diff( $row['issues'], $tasks ) ? '有建议' : '未见提示';
		$row['status'] = $row['issues'] ? 'advice' : 'passed';
		if ( $tasks ) { $row['status'] = 'conflict' === $tasks[0] ? 'action' : 'review'; }
		if ( $state['stale'] || isset( $pending[$key] ) ) {
			$row['basic'] = $row['quality'] = '待重查';
			$row['status'] = 'unknown';
			$row['note'] = $state['stale'] ? '检查设置已有变更，请重新检查。' : '内容已修改，仍待核对。';
		}
	}
	unset( $row );

	foreach ( $samples as $index => $sample ) {
		$context = (array) ( $sample['context'] ?? array() );
		$has_content = inspection_report_has_content( $sample );
		$id = $has_content ? $sample['id'] : null;
		$standard = $has_content && ( $sample['standard'] ?? true );
		$chain = inspection_report_strings( $sample['chain'] ?? null );
		$url = $chain ? end( $chain ) : ( $sample['requested_url'] ?? '' );
		if ( ! $url && $standard ) { $url = $id ? get_permalink( $id ) : home_url( '/' ); }
		$type = $id ? ( get_post_type( $id ) ?: '' ) : ( 0 === $id ? 'home' : '' );
		$sample_note = is_string( $sample['note'] ?? null ) ? $sample['note'] : '';
		$verified = empty( $sample['needs_recheck'] ) && '已验证' === $sample['status'];
		if ( ! empty( $sample['needs_recheck'] ) ) { $sample_note = '内容或设置已变更，公开页面待复检。'; }
		$archival = in_array( $context['kind'] ?? '', array( 'category', 'tag', 'taxonomy', 'post_type_archive', 'search', 'posts_archive' ), true );
		$flags = public_audit_flags( $sample );
		$comparison = empty( $sample['audit_only'] ) ? inspection_comparison( $sample ) : array();
		$public_state = $comparison ? inspection_summary_state( $sample, $comparison ) : '';
		$schema_review = $verified && '待核对' === ( $comparison['schema']['state'] ?? '' )
			&& 'local' === ( $sample['owners']['schema'] ?? '' ) && ! empty( $comparison['schema']['expected'] );
		$public_issue = in_array( $public_state, array( '优先处理', '待处理' ), true );
		$critical = $verified && ( '优先处理' === $public_state || '待处理' === ( $comparison['robots']['state'] ?? '' ) );
		if ( $has_content && isset( $report[$id] ) && ( $standard || ( $url && same_url( $url, audit_row_url( $report[$id] ) ) ) ) ) {
			$report[$id]['sample'] = $sample;
			$report[$id]['read_state'] = public_read_state( $sample );
			$report[$id]['public_rules'] = $flags;
			if ( $flags && 'unknown' !== $report[$id]['status'] ) {
				$report[$id]['status'] = $critical || 'action' === $report[$id]['status'] ? 'action' : 'review';
				$report[$id]['note'] = ( $public_issue ? '最近一次公开复检发现问题。' : '' ) . public_audit_note( $sample, $flags );
			} elseif ( $public_issue && 'unknown' !== $report[$id]['status'] ) {
				$report[$id]['status'] = $critical || 'action' === $report[$id]['status'] ? 'action' : 'review';
				$report[$id]['note'] = '最近一次公开复检发现问题，请查看公开证据。';
			} elseif ( $schema_review && 'unknown' !== $report[$id]['status'] ) {
				if ( 'action' !== $report[$id]['status'] ) { $report[$id]['status'] = 'review'; }
				$report[$id]['note'] = '公开结构化数据与预览需要核对，请查看公开页面证据。';
			} elseif ( ! $verified && 'uncertain' !== $report[$id]['read_state'] && in_array( $report[$id]['status'], array( 'passed', 'advice' ), true ) ) {
				$report[$id]['status'] = 'unknown';
				$report[$id]['note'] = $sample_note ?: '公开响应未验证，请重新采样。';
			}
			continue;
		}

		$excluded = $verified && $archival;
		if ( $standard && $state['snapshot'] && ! $state['stale'] && $verified ) {
			$excluded = ( ! get_option( 'blog_public' ) || ( $id && ( has_local_noindex( $id ) || has_local_alternate_canonical( $id, (string) $url ) ) ) );
		}
		$key = $standard ? $id : 'sample-' . (int) $index;
		$report[$key] = array(
			'id' => $id, 'type' => $archival ? 'archive' : $type, 'url' => $url, 'title' => $context['name'] ?? $context['label'] ?? '公开采样',
			'type_label' => $archival ? ( $context['label'] ?? '归档与搜索' ) : '',
			'issues' => array(), 'group' => '', 'desc_group' => '', 'checked' => $sample['time'], 'sample' => $sample, 'read_state' => public_read_state( $sample ),
			'status' => $excluded ? 'excluded' : 'unknown',
			'note' => $excluded ? '此地址不在当前站内检查范围。' : ( $verified ? '已有公开采样，站内检查尚无此地址的记录。' : ( $sample_note ?: '公开响应未验证，请重新采样。' ) ),
		);
		$report[$key]['public_rules'] = $flags;
		if ( $flags && ! $excluded ) {
			$report[$key]['status'] = $critical ? 'action' : 'review';
			$report[$key]['note'] = public_audit_note( $sample, $flags );
		} elseif ( $public_issue ) {
			$report[$key]['status'] = $critical ? 'action' : 'review';
			$report[$key]['note'] = '最近一次公开复检发现问题，请查看公开证据。';
		}
	}
	audit_merge_public( $report );
	return $report;
}

function audit_row_type( array $row ): array {
	$id = $row['id'];
	$type = $row['type'];
	if ( ! empty( $row['type_label'] ) ) { return array( $type, $row['type_label'] ); }
	if ( 'home' === $type || ( $id && is_homepage_id( $id ) ) ) { return array( 'home', '首页' ); }
	if ( $id ) {
		$publication = (array) get_post_meta( $id, '_llq_geo_publication', true );
		$kind = $publication['kind'] ?? entity_kind( $id );
		if ( 'product' === $type || 'product' === $kind || 'product' === meta_value( $id, 'schema_kind' ) ) { return array( 'product', '产品页' ); }
		if ( in_array( $kind, array( 'organization', 'brand', 'service' ), true ) ) { return array( 'brand', '机构与服务页' ); }
		if ( ! in_array( $kind, array( 'general', 'article' ), true ) && isset( entity_types()[$kind] ) ) {
			return array( 'content', entity_types()[$kind]['label'] );
		}
		if ( in_array( $type, array( 'post', 'page' ), true ) ) { return array( 'content', '内容页' ); }
		$object = get_post_type_object( $type );
		return array( $type, $object ? $object->labels->singular_name : '内容页' );
	}
	return array( $type, '公开地址' );
}

function audit_row_url( array $row ): string {
	if ( isset( $row['url'] ) ) { return (string) $row['url']; }
	$id = $row['id'];
	return $id ? ( route_public_post( $id ) ? (string) get_permalink( $id ) : '' ) : home_url( '/' );
}

function audit_row_title( array $row ): string {
	$id = $row['id'];
	if ( 0 === $id ) { return '网站首页'; }
	return ( $id && route_public_post( $id ) ? get_the_title( $id ) : '' ) ?: ( $row['title'] ?: ( $id ? '页面 #' . $id : '公开地址' ) );
}

function audit_public_review_url( array $row, string $url ): string {
	if ( isset( $row['id'] ) && ! isset( $row['url'] ) ) { return inspection_url( array( 'ids' => $row['id'] ) ); }
	return $url ? inspection_url( array( 'target' => $url ) ) : inspection_url();
}

// Full reports materialize several copies during filtering. Bound memory on larger sites.
function audit_segment_count( array $state ): int {
	global $wpdb;
	if ( ! $state['snapshot'] ) { return 0; }
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 按当前快照的实际行数决定是否分段以控制内存。
	$total = (int) $wpdb->get_var( $wpdb->prepare(
		"SELECT COUNT(*) FROM {$wpdb->prefix}local_search_seo_audit_rows WHERE run_id=%d", $state['snapshot']
	) );
	$limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
	$room = $limit > 0 ? $limit - memory_get_usage( true ) : PHP_INT_MAX;
	$threshold = min( 30000, max( 500, intdiv( $room - 6 * MB_IN_BYTES, 8192 ) ) );
	return $total > $threshold ? (int) ceil( $total / 500 ) : 0;
}

function audit_segment_rows( array $state, int $segment, string $item ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 只取本段的编号，避免全表结果挤占报告页内存。
	$ids = ctype_digit( $item ) ? array( (int) $item ) : $wpdb->get_col( $wpdb->prepare(
		"SELECT post_id FROM {$wpdb->prefix}local_search_seo_audit_rows WHERE run_id=%d ORDER BY post_id LIMIT 500 OFFSET %d",
		$state['snapshot'], ( $segment - 1 ) * 500
	) );
	if ( $wpdb->last_error ) { return audit_db_error(); }
	// item_status_rows compares each ID with the complete site index.
	$state['stale'] = false;
	$rows = item_status_rows( $ids, $state );
	if ( is_wp_error( $rows ) ) { return $rows; }
	// Preserve non-post evidence (archives, redirects) on its own detail view or the first segment.
	if ( 1 === $segment || ( '' !== $item && ! ctype_digit( $item ) ) ) {
		$extras = array_filter( output_recent_report(), static function ( $sample ) {
			return ! inspection_report_has_content( $sample ) || empty( $sample['standard'] );
		} );
		$rows += audit_screen_rows( array(), $extras, $state, array() );
	}
	return $rows;
}

function render_audit_screen() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	if ( '1' === query_value( 'monitor' ) ) { render_monitor(); return; }
	if ( in_array( get_option( 'local_search_seo_audit_schema' ), array( '1', '2' ), true ) ) {
		$upgrade = audit_install();
		if ( is_wp_error( $upgrade ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $upgrade->get_error_message() ) . '</p></div>';
			return;
		}
	}
	if ( in_array( query_value( 'topics' ), array( 'overlap', 'age' ), true ) ) {
		render_topic_report();
		return;
	}
	if ( '1' === query_value( 'coverage' ) ) {
		render_coverage_screen();
		return;
	}
	$state = audit_state();
	$tracking = '1' === query_value( 'tracking' );
	if ( $tracking && ( ! $state['snapshot'] || $state['run'] || $state['stale'] || $state['pending'] ) ) {
		render_tasks( array(), '请先完成网站检查或处理待复查的内容，再查看任务。' );
		return;
	}
	$args = audit_view_args();
	$item = query_value( 'audit_item' );
	$segments = audit_segment_count( $state );
	if ( $segments && $tracking ) {
		render_tasks( array(), '为控制内存，本次报告按段显示，不生成不完整的全站趋势。' );
		return;
	}
	if ( $segments ) { $args['audit_segment'] = min( $segments, max( 1, $args['audit_segment'] ?? 1 ) ); }
	else { unset( $args['audit_segment'] ); }
	$report = $segments ? audit_segment_rows( $state, $args['audit_segment'], $item ) : audit_results( true, $tracking, true );
	$error = is_wp_error( $report );
	$summary = $error || $segments ? array() : audit_review_snapshot( $report, $state );
	if ( $tracking ) {
		render_tasks( $summary, $error ? '读取检查结果失败，请返回网站检查重试。' : ( count( $report ) > TASK_REPORT_LIMIT ? '超过三万页的报告暂不保存趋势。' : '趋势缓存写入失败，请核对缓存容量后重试。' ) );
		return;
	}
	$rows = $error ? array() : ( $segments ? $report : audit_screen_rows( $report, public_audit_samples( output_recent_report() ), $state ) );
	$report_size = $error ? 0 : count( $report );
	unset( $report );
	if ( $segments && $state['stale'] ) {
		foreach ( $rows as &$old ) {
			$old['status'] = 'unknown';
			$old['basic'] = $old['quality'] = $old['public_label'] = '待重查';
			$old['note'] = '规则或设置已变化，请重新检查。';
		}
		unset( $old );
	}
	$mode = $args['audit_issue'] ?? '';
	$ready = ! $error && relation_ready( $state );
	$analysis_notice = '';
	$records = $ready ? public_link_history( true ) : array();
	$groups = $ready ? relation_groups( $state['snapshot'], $records, $segments ? array_keys( $rows ) : array() ) : array();
	if ( $ready && isset( relation_labels()[$mode] ) ) {
		$matches = $groups[$mode];
		if ( is_wp_error( $matches ) ) {
			$analysis_notice = $matches->get_error_message();
			$matches = array();
		}
		foreach ( $matches as $id => $match ) {
			if ( ! isset( $rows[$id] ) || isset( $rows[$id]['url'] ) ) { continue; }
			$rows[$id]['public_rules'][] = $mode;
			if ( 'near' === $mode ) {
				$hint = sprintf( '近似正文 · %d 个候选页面，复核最高 %d%%', count( $match ), max( $match ) );
			} elseif ( 'near_pending' === $mode ) {
				$hint = '仅初筛命中，打开详情查看复核结果';
			} else {
				$hint = '未发现正文入链 · ';
				if ( is_wp_error( $groups['sources'] ) ) { $hint .= '公开入口读取失败'; }
				elseif ( isset( $groups['historical'][$id] ) ) { $hint .= '上次有入口，请重新确认'; }
				elseif ( isset( $groups['sources'][$id] ) ) {
					$recent = array_filter( array_intersect_key( $records, $groups['sources'][$id] ), static function ( $source ) { return empty( $source['historical'] ); } );
					$regions = array();
					foreach ( $recent as $source_key => $unused ) {
						$regions = array_merge( $regions, array_keys( $groups['sources'][$id][$source_key] ) );
					}
					$hint = '已见 ' . count( $recent ) . ' 个公开来源页（' . implode( '、', array_unique( $regions ) ) . '）· 保存正文未见入链';
				}
				else { $hint .= $records ? '抽样未见入口，可补查目录' : '公开入口尚未抽查'; }
			}
			$rows[$id]['note'] = $hint . ( empty( $rows[$id]['note'] ) ? '' : ' · ' . $rows[$id]['note'] );
		}
	}
	if ( $ready && '' !== $item && isset( $rows[$item] ) && ! isset( $rows[$item]['url'] ) ) {
		$rows[$item]['entries'] = is_wp_error( $groups['sources'] ) ? $groups['sources'] : ( $groups['sources'][$item] ?? array() );
		$rows[$item]['entry_records'] = $records;
		if ( is_wp_error( $groups['near'] ) ) { $rows[$item]['near_notice'] = $groups['near']->get_error_message(); }
		else {
			$rows[$item]['near'] = ( $groups['near'][$item] ?? array() ) + ( $groups['near_pending'][$item] ?? array() ) + ( $groups['below'][$item] ?? array() );
		}
	}
	?>
	<div class="wrap llq-workspace llq-site-audit">
		<?php render_seo_navigation( 'audit' ); ?>
		<?php if ( '' !== $item ) : ?>
			<?php render_audit_detail( $rows[$item] ?? null, $args, $item, $summary ); ?>
		<?php else : ?>
			<div class="llq-page-intro llq-audit-heading">
				<?php render_workspace_header( 'audit', 'SEO 优化 / 网站检查' ); ?>
				<?php render_audit_controls( $state, $args ); ?>
			</div>
			<?php if ( 'rechecked' === query_value( 'audit_notice' ) ) : ?>
				<?php workspace_message( '已更新本页及关联结果。', 'success' ); ?>
			<?php endif; ?>
			<?php $layouts = array_filter( managed_post_types(), __NAMESPACE__ . '\is_layout_type' ); ?>
			<?php if ( $state['run'] || $state['snapshot'] || $rows ) { render_audit_progress( $state, $rows, $error ); } ?>
			<?php render_coverage_link(); ?>
			<?php if ( $segments ) :
				$segment = $args['audit_segment'];
				$base = $args;
				unset( $base['audit_p'] );
				?>
				<p class="description">每段最多 500 条。进度、查重覆盖本次检查范围，统计与筛选仅限本段。</p>
				<p><?php if ( $segment > 1 ) : ?><a class="button" href="<?php echo esc_url( audit_screen_url( array( 'audit_segment' => $segment - 1 ) + $base ) ); ?>">上一段</a><?php endif; ?>
					<?php echo esc_html( sprintf( '第 %d / %d 段', $segment, $segments ) ); ?>
					<?php if ( $segment < $segments ) : ?><a class="button" href="<?php echo esc_url( audit_screen_url( array( 'audit_segment' => $segment + 1 ) + $base ) ); ?>">下一段</a><?php endif; ?>
				</p>
			<?php endif; ?>
			<div class="llq-audit-notes">
				<?php if ( $groups ) : ?>
					<details class="llq-analysis-tools"<?php if ( isset( relation_labels()[ $mode ] ) || 'links' === query_value( 'show' ) ) { echo ' open'; } ?>>
						<summary>正文分析与入口</summary>
						<?php render_relation_tools( $mode, $groups, $records ); ?>
					</details>
				<?php endif; ?>
				<?php if ( ! $error && ! $segments ) { render_audit_changes( $summary, $report_size ); } ?>
				<details class="llq-audit-rules">
					<summary>检查范围与规则</summary>
					<p>进度按检查时已发布且无密码的公开内容计算，含动态首页，排除布局模板、归档和分页。批量修改按当前条件筛选，站点地图还可包含归档网址。</p>
					<?php if ( $layouts ) : ?><p>已排除模板 <?php echo esc_html( implode( '、', $layouts ) ); ?>。调整范围后请重新检查全站。</p><?php endif; ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-profile' ) ); ?>">调整检查范围</a>
					<p>待办按页计，正文分析、入链和公开抽样另计。不索引或指定其他规范网址的普通页面可能只计入进度。</p>
					<p>完成后，浏览器逐页抽查最多 3 页，离开报告可停止后续抽查。未抽查的页面无法确认公开输出。已读取的标签可能来自缓存，修改是否生效仍需回源确认。</p>
					<p><a href="<?php echo esc_url( coverage_url() ); ?>">公开网址检查</a>可核对分类、标签、目录与模板输出。正文缺少入链时，导航或目录中仍可能有入口。</p>
					<p>标题与摘要写法、标题层级、多个 H1、目标词仅供参考，不计入站内待办。公开证据过期后仍需复检。</p>
					<ul><?php foreach ( audit_rule_labels() as $rule ) { echo '<li>' . esc_html( $rule ) . '</li>'; } ?></ul>
				</details>
				<?php if ( ! $error && ! $state['stale'] ) { render_outline_counts( $rows, $args ); } ?>
			</div>
			<?php if ( ! $ready && isset( relation_labels()[$mode] ) ) : ?><p>完成全站检查后可分析正文。</p><?php endif; ?>
			<?php if ( $error ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( $report->get_error_message() ); ?> <a href="<?php echo esc_url( audit_screen_url( $args ) ); ?>">重新读取</a></p></div>
			<?php endif; ?>
			<?php if ( $analysis_notice ) : ?>
				<p role="status"><?php echo esc_html( $analysis_notice ); ?> <a href="<?php echo esc_url( audit_screen_url() ); ?>">返回全部检查</a></p>
			<?php elseif ( ! $error && ( $state['snapshot'] || $rows ) ) : ?>
				<?php render_audit_results( $rows, $args ); ?>
			<?php elseif ( ! $error ) : ?>
				<div class="llq-panel llq-audit-blank"><div>
					<h2><?php echo $state['run'] ? '首轮检查正在建立报告' : '尚无网站检查报告'; ?></h2>
					<p><?php echo $state['run'] ? '完成本轮检查后即可查看结果。' : '检查已保存的内容，可中途暂停。'; ?></p></div>
					<?php ui_figure( 'report' ); ?>
				</div>
			<?php endif; ?>
		<?php endif; ?>
	</div>
	<?php
}

function render_outline_counts( array $rows, array $args ): void {
	$totals = array( 'headings' => 0, 'many_h1' => 0, 'public_headings' => 0 );
	foreach ( $rows as $row ) {
		foreach ( array_intersect( array_keys( $totals ), array_merge( $row['issues'], $row['public_rules'] ?? array() ) ) as $code ) { ++$totals[$code]; }
	}
	if ( ! array_sum( $totals ) ) { return; }
	$labels = array( 'headings' => '正文标题层级', 'many_h1' => '正文多个 H1', 'public_headings' => '公开标题层级' );
	echo '<p><span class="screen-reader-text">标题结构建议</span>';
	foreach ( $totals as $code => $count ) {
		if ( ! $count ) { continue; }
		$url = audit_screen_url( array( 'audit_issue' => $code ) + array_intersect_key( $args, array( 'audit_segment' => true ) ) );
		echo ' <a href="' . esc_url( $url ) . '">' . esc_html( $labels[$code] . ' · ' . $count . ' 页' ) . '</a>';
	}
	echo '</p>';
}

function render_audit_controls( array $state, array $args ): void {
	$running = 'running' === $state['status'];
	$auto = $running && (int) query_value( 'run' ) === $state['run']
		&& wp_verify_nonce( query_value( 'resume' ), 'llq_audit_resume_' . $state['run'] );
	?>
	<div id="llq-audit-controls" data-auto="<?php echo $auto ? '1' : '0'; ?>" data-run="<?php echo esc_attr( $state['run'] ); ?>" data-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-report="<?php echo esc_url( audit_screen_url( $args ) ); ?>">
		<?php audit_scan_button( $state ); ?>
		<?php if ( ! $running && query_value( 'sample_token' ) ) : ?>
			<span role="status" class="llq-audit-meta" data-sample-token="<?php echo esc_attr( query_value( 'sample_token' ) ); ?>">站内检查已完成。公开抽查需启用浏览器脚本。</span>
		<?php endif; ?>
		<?php if ( $running ) : ?><button type="button" class="button" id="llq-audit-pause" hidden>暂停检查</button><?php endif; ?>
	</div>
	<?php
}

function render_audit_progress( array $state, array $rows, bool $error ): void {
	$checked = (bool) ( $state['run'] || $state['snapshot'] );
	$total = $state['total'];
	$done = min( $total, $state['processed'] );
	$percent = $total > 0 ? (int) floor( $done * 100 / $total ) : ( $state['snapshot'] && ! $state['run'] ? 100 : 0 );
	$counts = array_count_values( array_column( $rows, 'status' ) );
	$unknown_label = '未验证';
	if ( ! empty( $counts['unknown'] ) ) {
		foreach ( $rows as $row ) {
			if ( 'unknown' !== $row['status'] ) { continue; }
			if ( empty( $row['public_expired'] ) ) { $unknown_label = '未验证'; break; }
			$unknown_label = '待复检';
		}
	}
	$summary = $state['run'] && $state['snapshot'] ? '显示上次报告与近期抽样' : ( $state['snapshot'] ? '归档和分页另查' : '仅显示公开复检' );
	?>
	<section class="llq-stats llq-audit-overview" aria-label="检查进度与状态汇总">
		<div class="llq-audit-progress-block">
			<div class="llq-dial">
				<svg viewBox="0 0 72 72" aria-hidden="true" focusable="false" width="72" height="72" fill="none" stroke-width="6">
					<defs><linearGradient id="llq-fill-progress" x1="0" y1="0" x2="1" y2=".65"><stop stop-color="#0c43c9"/><stop offset=".55" stop-color="#1975fa"/><stop offset="1" stop-color="#00b8d9"/></linearGradient></defs>
					<circle cx="36" cy="36" r="31" stroke="#e6ecf5"/>
					<circle id="llq-progress-arc" cx="36" cy="36" r="31" pathLength="100" stroke="url(#llq-fill-progress)" stroke-linecap="round" stroke-dasharray="100" stroke-dashoffset="<?php echo esc_attr( 100 - $percent ); ?>" transform="rotate(-90 36 36)"/>
				</svg>
				<strong id="llq-audit-percent"><?php echo $checked ? esc_html( $percent . '%' ) : '—'; ?></strong>
			</div>
			<div class="llq-progress-copy">
			<span class="llq-audit-kicker">站内内容检查</span>
			<div class="llq-audit-progress-values">
			<span id="llq-audit-page-count"><?php echo $checked ? esc_html( number_format_i18n( $done ) . ' / ' . number_format_i18n( $total ) . ' 页' ) : '暂无检查'; ?></span></div>
			<?php if ( $checked ) : ?><progress class="screen-reader-text" id="llq-audit-meter" max="100" value="<?php echo esc_attr( $percent ); ?>" aria-label="全站检查进度"></progress><?php endif; ?>
			<span id="llq-audit-progress" class="llq-audit-meta<?php if ( ! $state['run'] && $state['snapshot'] ) { echo ' screen-reader-text'; } ?>" role="status" aria-live="polite"><?php echo esc_html( $state['run'] ? '进度已保存' : ( $state['snapshot'] ? '已完成' : '尚未开始检查' ) ); ?></span>
			</div>
		</div>
		<?php foreach ( array( 'action' => '待处理', 'review' => '待核对', 'unknown' => $unknown_label ) as $key => $label ) : ?>
			<a class="llq-audit-count llq-count-<?php echo esc_attr( $key ); ?>" <?php if ( query_value( 'audit_status' ) === $key ) { echo 'aria-current="true"'; } ?> href="<?php echo esc_url( audit_screen_url( array( 'audit_status' => $key ) ) ); ?>" aria-label="<?php echo esc_attr( '只看' . $label . '的页面' . ( $error || ( ! $state['snapshot'] && ! $rows ) ? '' : ' · ' . number_format_i18n( $counts[$key] ?? 0 ) ) ); ?>">
				<span class="llq-stat-glyph"><?php echo wp_kses( ui_icon( array( 'action' => 'alert', 'review' => 'audit', 'unknown' => 'unknown' )[$key] ), ui_icon_elements() ); ?></span>
				<strong class="llq-stat-value"><?php echo esc_html( $error || ( ! $state['snapshot'] && ! $rows ) ? '—' : number_format_i18n( $counts[$key] ?? 0 ) ); ?></strong>
				<span><?php echo esc_html( $label ); ?></span>
			</a>
		<?php endforeach; ?>
		<div class="llq-audit-overview-note">
			<span class="llq-audit-kicker"><?php echo wp_kses( ui_icon( 'clock' ), ui_icon_elements() ); ?>最近检查</span>
			<strong><?php echo esc_html( $state['completed'] ? wp_date( 'Y-m-d H:i', $state['completed'] ) : '暂无完成记录' ); ?></strong>
			<?php if ( $summary && $rows ) : ?><span class="llq-audit-meta"><?php echo esc_html( $summary ); ?></span><?php endif; ?>
		</div>
	</section>
	<?php if ( $state['stale'] || ( $state['run'] && $state['run_stale'] ) ) : ?>
		<div class="notice notice-warning inline"><p><?php
		echo esc_html( ! empty( $state['old_defaults'] ) ? '自动描述规则已更新，原报告仍保留。' : '设置或检查规则已变化。' );
		echo esc_html( $state['run'] ? ( $state['run_stale'] ? '请完成当前批次后重新检查全站。' : '正在更新检查结果。' ) : '请重新检查全站。' );
		?></p></div>
	<?php elseif ( $state['pending'] ) : ?>
		<div class="notice notice-info inline"><p><?php echo esc_html( sprintf( '还有 %s 个页面变更待核对。', number_format_i18n( $state['pending'] ) ) ); ?> <a href="<?php echo esc_url( audit_screen_url() ); ?>">刷新并处理</a></p></div>
	<?php endif;
}

function audit_row_matches( array $row, array $args ): bool {
	if ( ! empty( $args['audit_status'] ) && $row['status'] !== $args['audit_status'] ) { return false; }
	if ( ! empty( $args['audit_issue'] ) && ! in_array( $args['audit_issue'], array_merge( $row['issues'], $row['public_rules'] ?? array() ), true ) ) { return false; }
	if ( 'priority' === ( $args['audit_kind'] ?? '' ) && 'action' !== $row['status'] ) { return false; }
	if ( 'editorial' === ( $args['audit_kind'] ?? '' ) && ! array_diff( $row['issues'], AUDIT_TASK_ORDER ) ) { return false; }
	if ( ! empty( $args['audit_group'] ) && $row['group'] !== $args['audit_group'] ) { return false; }
	if ( ! empty( $args['audit_desc_group'] ) && ( $row['desc_group'] ?? '' ) !== $args['audit_desc_group'] ) { return false; }
	if ( ! empty( $args['audit_type'] ) && $row['type'] !== $args['audit_type'] && audit_row_type( $row )[0] !== $args['audit_type'] ) { return false; }
	$search = $args['audit_q'] ?? '';
	if ( '' === $search || false !== stripos( $row['title'], $search ) || ( null !== $row['id'] && ltrim( $search, '#' ) === (string) $row['id'] ) ) { return true; }
	$url = audit_row_url( $row );
	return false !== stripos( audit_row_title( $row ), $search ) || false !== stripos( rawurldecode( $url ), $search ) || false !== stripos( $url, $search );
}

// Only warm the current page. Home and archive samples are not post IDs.
function audit_prime_visible( array $visible ): void {
	$ids = array();
	foreach ( $visible as $row ) {
		$id = (int) ( $row['id'] ?? 0 );
		if ( $id > 0 && 'archive' !== ( $row['type'] ?? '' ) ) { $ids[ $id ] = $id; }
	}
	if ( $ids ) { _prime_post_caches( array_values( $ids ), false, true ); }
}

function render_audit_results( array $rows, array $args ): void {
	$filtered = array_filter( $rows, static function ( $row ) use ( $args ) { return audit_row_matches( $row, $args ); } );
	$preferences = array_intersect_key( $args, array( 'audit_size' => true, 'audit_sort' => true ) );
	$filters_active = (bool) array_diff_key( $args, $preferences, array( 'audit_p' => true ) );
	$size = $args['audit_size'] ?? 20;
	$pages = max( 1, (int) ceil( count( $filtered ) / $size ) );
	$page = min( $pages, $args['audit_p'] ?? 1 );
	uasort( $filtered, static function ( $left, $right ) use ( $args ) {
		if ( 'checked' === ( $args['audit_sort'] ?? '' ) ) { return $right['checked'] <=> $left['checked']; }
		if ( 'title' === ( $args['audit_sort'] ?? '' ) ) { return strnatcasecmp( $left['title'], $right['title'] ); }
		$order = array( 'action' => 0, 'review' => 1, 'unknown' => 2, 'advice' => 3, 'passed' => 4, 'excluded' => 5 );
		return array( $order[$left['status']], audit_task_rank( $left['issues'] ), -$left['checked'] ) <=> array( $order[$right['status']], audit_task_rank( $right['issues'] ), -$right['checked'] );
	} );
	$visible = array_slice( $filtered, ( $page - 1 ) * $size, $size, true );
	audit_prime_visible( $visible );
	$types = array( 'home' => '首页', 'content' => '内容页', 'brand' => '机构与服务页' );
	if ( optional_module( 'product' ) || in_array( 'product', array_column( $rows, 'type' ), true ) ) { $types['product'] = '商品页'; }
	foreach ( array_unique( array_column( $rows, 'type' ) ) as $type ) {
		if ( $type && ! in_array( $type, array( 'post', 'page', 'product', 'home' ), true ) ) {
			$obj = get_post_type_object( $type );
			$types[$type] = 'archive' === $type ? '归档与搜索' : ( $obj ? $obj->labels->singular_name : $type );
		}
	}
	?>
	<section class="llq-audit-results" aria-labelledby="llq-results-title">
	<div class="llq-result-intro">
		<h2 id="llq-results-title">检查结果 <span class="llq-audit-results-count"><?php echo esc_html( sprintf( '%s 条', number_format_i18n( count( $filtered ) ) ) ); ?></span></h2>
		<?php if ( ! $filters_active && $visible && 1 === $page ) :
			$first = reset( $visible );
			if ( in_array( $first['status'], array( 'action', 'review' ), true ) ) :
				?>
				<p><a href="<?php echo esc_url( audit_screen_url( array( 'audit_item' => key( $visible ) ) ) ); ?>">查看首条建议</a></p>
			<?php endif; ?>
		<?php endif; ?>
	</div>
	<form method="get" class="llq-audit-toolbar" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
		<input type="hidden" name="page" value="local-search-seo-audit">
		<?php foreach ( array( 'audit_group', 'audit_desc_group', 'audit_size', 'audit_segment' ) as $key ) : ?>
			<?php if ( isset( $args[$key] ) ) : ?><input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $args[$key] ); ?>"><?php endif; ?>
		<?php endforeach; ?>
		<?php
		audit_filter_select( 'audit_status', '检查状态', '全部状态', array_replace( audit_status_labels(), array( 'unknown' => '未验证（含待复检）' ) ), $args );
		audit_filter_select( 'audit_issue', '命中规则', '全部规则', audit_rule_labels() + public_audit_labels() + relation_labels(), $args );
		?>
		<details class="llq-extra-filters" <?php if ( isset( $args['audit_type'] ) || isset( $args['audit_kind'] ) ) { echo 'open'; } ?>>
			<summary>更多筛选</summary>
			<?php
			audit_filter_select( 'audit_type', '内容类型', '全部内容类型', $types, $args );
			audit_filter_select( 'audit_kind', '问题类别', '全部类别', array( 'priority' => '优先处理', 'editorial' => '编辑建议' ), $args );
			?>
		</details>
		<label class="llq-audit-search"><span class="screen-reader-text">搜索页面标题或网址</span>
			<?php echo wp_kses( ui_icon( 'inspect' ), ui_icon_elements() ); ?>
			<input type="search" name="audit_q" placeholder="搜索页面标题或网址" value="<?php echo esc_attr( $args['audit_q'] ?? '' ); ?>">
		</label>
		<button class="button">筛选</button>
		<?php if ( $filters_active ) : ?><a href="<?php echo esc_url( audit_screen_url( $preferences ) ); ?>">清空筛选</a><?php endif; ?>
	</form>
	<?php if ( isset( $args['audit_group'] ) || isset( $args['audit_desc_group'] ) ) : ?>
		<p class="llq-audit-group-note"><?php echo isset( $args['audit_group'] ) ? '当前查看同组预览标题。' : '当前查看同组预览描述。'; ?></p>
	<?php endif; ?>
	<?php if ( ! $visible ) : ?>
		<div class="llq-panel llq-audit-blank"><h3><?php echo $rows ? '筛选无结果' : '暂无可列出的页面'; ?></h3>
		<?php if ( ! $rows ) : ?><p>检查完成后显示符合条件的页面。</p><?php endif; ?></div>
	<?php else : ?>
		<?php if ( ! array_diff( array_column( $visible, 'status' ), array( 'passed' ) ) && ! array_diff( array_keys( $args ), array( 'audit_size', 'audit_p' ) ) && ! array_diff( array_column( $rows, 'status' ), array( 'passed' ) ) ) : ?>
			<p class="llq-audit-group-note">站内检查通过。请另行核对未抽查的公开页面。</p>
		<?php endif; ?>
		<div class="llq-audit-table llq-audit-report">
			<table class="widefat llq-audit-grid">
				<thead><tr>
					<td class="check-column"><input type="checkbox" id="llq-audit-select-all" aria-label="选择本页可编辑内容"></td>
					<th scope="col">页面</th><th scope="col">内容类型</th><th scope="col"><?php echo isset( relation_labels()[ $args['audit_issue'] ?? '' ] ) ? '基础检查' : '检查结果'; ?></th>
					<th scope="col">问题与建议</th><th scope="col">最近核对</th><th scope="col">操作</th>
				</tr></thead>
				<tbody>
				<?php foreach ( $visible as $key => $row ) { render_audit_row( $row, (string) $key, $args ); } ?>
				</tbody>
			</table>
			<div class="llq-audit-table-footer">
				<form id="llq-audit-selection" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php audit_form_fields( 'bulk' ); ?>
					<span id="llq-audit-selected" role="status">已选 0 条</span>
					<button id="llq-audit-bulk" type="submit" class="button" disabled>加入批量修改</button>
					<button id="llq-audit-images" name="image_review" value="1" type="submit" class="button" disabled>补图片说明</button>
					<button id="llq-audit-public" name="public_review" value="1" type="submit" class="button" disabled>去公开复检（1–3 页）</button>
					<noscript><p><a href="<?php echo esc_url( maintenance_url( 'bulk' ) ); ?>">打开批量修改并选择页面</a></p></noscript>
				</form>
				<div class="llq-audit-pagination">
					<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
						<input type="hidden" name="page" value="local-search-seo-audit">
						<?php foreach ( array_diff_key( $args, array( 'audit_size' => true, 'audit_p' => true, 'audit_sort' => true ) ) as $key => $value ) : ?>
							<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>">
						<?php endforeach; ?>
						<label><span class="screen-reader-text">排序</span><select id="llq-audit-sort" name="audit_sort">
							<option value="">处理优先级</option>
							<option value="checked" <?php selected( $args['audit_sort'] ?? '', 'checked' ); ?>>最近核对</option>
							<option value="title" <?php selected( $args['audit_sort'] ?? '', 'title' ); ?>>按标题</option>
						</select></label>
						<label>每页 <select name="audit_size" aria-label="每页条数" id="llq-audit-page-size">
							<?php foreach ( array( 10, 20, 50 ) as $count ) : ?><option value="<?php echo (int) $count; ?>" <?php selected( $count, $size ); ?>><?php echo (int) $count; ?> 条</option><?php endforeach; ?>
						</select></label>
						<noscript><button class="button">应用</button></noscript>
					</form>
					<nav aria-label="检查结果分页" class="llq-audit-page-nav">
						<?php if ( $page > 1 ) : ?><a class="button" href="<?php echo esc_url( audit_screen_url( array_merge( $args, array( 'audit_p' => $page - 1 ) ) ) ); ?>">上一页</a><?php endif; ?>
						<span><?php echo esc_html( sprintf( '%d / %d 页', $page, $pages ) ); ?></span>
						<?php if ( $page < $pages ) : ?><a class="button" href="<?php echo esc_url( audit_screen_url( array_merge( $args, array( 'audit_p' => $page + 1 ) ) ) ); ?>">下一页</a><?php endif; ?>
					</nav>
				</div>
			</div>
		</div>
	<?php endif; ?>
	</section>
	<?php
}

function audit_filter_select( string $name, string $label, string $empty, array $options, array $args ): void {
	?>
	<label><span class="screen-reader-text"><?php echo esc_html( $label ); ?></span>
	<select name="<?php echo esc_attr( $name ); ?>">
		<option value=""><?php echo esc_html( $empty ); ?></option>
		<?php foreach ( $options as $value => $text ) : ?>
			<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $args[$name] ?? '', $value ); ?>><?php echo esc_html( $text ); ?></option>
		<?php endforeach; ?>
	</select></label>
	<?php
}

/** Short captions for the two lists only. Keep rule names, ordering and detail text intact. */
function audit_list_labels(): array {
	return array_replace( audit_rule_labels(), array(
		'duplicate'   => '搜索标题重复',
		'shared_desc' => '描述重复',
		'same_body'   => '正文相同',
		'no_incoming' => '缺少正文入链',
		'image_alt'   => '缺少图片 Alt',
	) );
}

function render_audit_row( array $row, string $key, array $args ): void {
	$id = $row['id'];
	$url = audit_row_url( $row );
	$edit = $id ? get_edit_post_link( $id, 'raw' ) : ( 0 === $id ? admin_url( 'admin.php?page=local-search-seo-settings#llq-home-search' ) : '' );
	$detail = audit_screen_url( $args + array( 'audit_item' => $key ) );
	$codes = audit_task_codes( $row['issues'] );
	$outline = array_intersect( array( 'headings', 'many_h1' ), $row['issues'] );
	$labels = audit_list_labels();
	$rules = array_intersect_key( $labels, array_flip( $outline ) ) + array_intersect_key( $labels, array_flip( $codes ?: $row['issues'] ) );
	$is_selectable = $id && bulk_content_eligible( $id );
	?>
	<tr>
		<td class="check-column">
			<?php if ( $is_selectable ) : ?>
				<input type="checkbox" form="llq-audit-selection" name="ids[]" value="<?php echo (int) $id; ?>" aria-label="<?php echo esc_attr( '选择 ' . audit_row_title( $row ) ); ?>">
			<?php endif; ?>
		</td>
		<th scope="row" data-label="">
			<a class="llq-audit-row-title" href="<?php echo esc_url( $detail ); ?>"><?php echo esc_html( audit_row_title( $row ) ); ?></a>
			<?php if ( $url ) : ?><a class="llq-audit-url" href="<?php echo esc_url( $url ); ?>" title="<?php echo esc_attr( $url ); ?>" dir="ltr"><?php echo esc_html( ui_page_path( $url ) ); ?></a><?php endif; ?>
		</th>
		<?php list( $type_key, $type_label ) = audit_row_type( $row ); ?>
		<td data-label="内容类型"><span class="llq-audit-type"><?php echo wp_kses( ui_icon( array( 'product' => 'product', 'home' => 'home', 'brand' => 'organization', 'archive' => 'bulk' )[ $type_key ] ?? 'file' ), ui_icon_elements() ) . esc_html( $type_label ); ?></span></td>
		<td data-label="<?php echo isset( relation_labels()[ $args['audit_issue'] ?? '' ] ) ? '基础检查' : '检查结果'; ?>"><?php echo wp_kses_post( workspace_status( audit_row_status_label( $row ) ) ); ?>
			<?php if ( isset( $row['basic'] ) ) : ?>
				<details class="llq-row-breakdown">
					<summary aria-label="<?php echo esc_attr( '查看分项状态，公开 ' . $row['public_label'] ); ?>"><?php echo esc_html( '公开 ' . $row['public_label'] ); ?></summary>
					<div class="llq-audit-meta"><?php echo esc_html( '基础 ' . $row['basic'] ); ?><br><?php echo esc_html( '内容 ' . $row['quality'] ); ?></div>
				</details>
			<?php elseif ( ! empty( $row['read_state'] ) && 'verified' !== $row['read_state'] ) : ?>
				<div class="llq-audit-meta"><?php echo esc_html( public_read_label( $row['read_state'] ) ); ?></div>
			<?php endif; ?>
		</td>
		<td data-label="问题与建议" class="llq-audit-issue-cell">
			<?php if ( ! empty( $row['note'] ) ) : ?><div><?php echo esc_html( $row['note'] ); ?></div><?php endif; ?>
			<?php if ( $rules ) : ?>
				<span><?php echo esc_html( implode( ' · ', array_slice( $rules, 0, 2 ) ) ); ?></span>
				<?php if ( count( $rules ) > 2 ) : ?><a class="llq-audit-extra" href="<?php echo esc_url( $detail ); ?>"><?php echo esc_html( sprintf( '+%d 项', count( $rules ) - 2 ) ); ?></a><?php endif; ?>
			<?php elseif ( empty( $row['note'] ) ) : ?><span class="llq-audit-meta" aria-hidden="true">—</span><span class="screen-reader-text">未发现站内问题</span><?php endif; ?>
		</td>
		<td data-label="最近核对">
			<?php if ( ! empty( $row['public_issue_time'] ) ) : ?>
				<span class="llq-audit-meta"><?php echo ! empty( $row['public_issue_stale'] ) ? '历史发现' : '公开采样'; ?></span>
				<time datetime="<?php echo esc_attr( wp_date( DATE_W3C, $row['public_issue_time'] ) ); ?>"><?php echo esc_html( wp_date( 'm-d H:i', $row['public_issue_time'] ) ); ?></time>
				<span class="llq-audit-meta">站内核对</span>
			<?php endif; ?>
			<time datetime="<?php echo esc_attr( wp_date( DATE_W3C, $row['checked'] ) ); ?>"><?php echo esc_html( wp_date( 'm-d H:i', $row['checked'] ) ); ?></time>
		</td>
		<td data-label="操作">
			<div class="llq-audit-row-tools">
				<?php $recheck = ! empty( $row['public_expired'] ) && 'unknown' === $row['status']; ?>
				<a class="button button-small" href="<?php echo esc_url( $recheck ? audit_public_review_url( $row, $url ) : $detail ); ?>"><?php echo $recheck ? '去复检' : '查看详情'; ?></a>
				<details class="llq-audit-more">
					<summary aria-label="更多操作"><span class="llq-audit-dots" aria-hidden="true"></span><span class="screen-reader-text">更多操作</span></summary>
					<div class="llq-audit-more-pop">
						<?php if ( $edit ) : ?><a href="<?php echo esc_url( $edit ); ?>">编辑原页面</a><?php endif; ?>
						<?php if ( isset( $row['id'] ) && ( $url || ! $id ) ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php audit_form_fields( 'recheck', $args ); ?>
								<button type="submit" class="button-link" name="item_id" value="<?php echo (int) $id; ?>">单页复查</button>
							</form>
						<?php endif; ?>
						<a href="<?php echo esc_url( $recheck ? $detail : audit_public_review_url( $row, $url ) ); ?>"><?php echo $recheck ? '查看详情' : '复检公开页面'; ?></a>
					</div>
				</details>
			</div>
		</td>
	</tr>
	<?php
}

function render_audit_detail( ?array $row, array $args, string $key, array $summary = array() ): void {
	?>
	<div class="llq-audit-detail">
		<p><a href="<?php echo esc_url( audit_screen_url( $args ) ); ?>">返回检查结果</a></p>
		<header class="llq-page-head"><span class="llq-page-mark"><?php echo wp_kses( ui_icon( 'file' ), ui_icon_elements() ); ?></span><h1 class="llq-page-title"><?php echo esc_html( $row ? audit_row_title( $row ) : '检查详情不可用' ); ?></h1></header>
		<?php if ( ! $row ) : ?>
			<div class="llq-panel"><p>此记录已过期、已移除或尚无检查结果。请返回列表并重新检查。</p></div>
		<?php else :
			$id = $row['id'];
			$url = audit_row_url( $row );
			$post = $id && $url ? get_post( $id ) : null;
			$edit = $post ? get_edit_post_link( $id, 'raw' ) : ( 0 === $id ? admin_url( 'admin.php?page=local-search-seo-settings#llq-home-search' ) : '' );
			?>
			<section class="llq-panel llq-audit-detail-meta">
				<div class="llq-audit-detail-facts">
					<?php echo wp_kses_post( workspace_status( audit_row_status_label( $row ) ) ); ?>
					<span class="llq-audit-type"><?php echo esc_html( audit_row_type( $row )[1] ); ?></span>
					<?php if ( isset( $row['basic'] ) ) : ?>
						<span><?php echo esc_html( '基础 ' . $row['basic'] . ' · 公开 ' . $row['public_label'] . ' · 内容 ' . $row['quality'] ); ?></span>
						<?php if ( ! empty( $row['public_issue_stale'] ) ) : ?><span><?php echo esc_html( '历史发现 ' . wp_date( 'Y-m-d H:i:s T', $row['public_issue_time'] ) ); ?></span><?php endif; ?>
						<?php if ( $row['public_time'] && ( empty( $row['public_issue_stale'] ) || $row['public_time'] !== $row['public_issue_time'] ) ) : ?><span><?php echo esc_html( '公开采样 ' . wp_date( 'Y-m-d H:i:s T', $row['public_time'] ) ); ?></span><?php endif; ?>
					<?php endif; ?>
					<time datetime="<?php echo esc_attr( wp_date( DATE_W3C, $row['checked'] ) ); ?>"><?php echo esc_html( ( isset( $row['basic'] ) ? '站内核对 ' : '公开采样 ' ) . wp_date( 'Y-m-d H:i:s T', $row['checked'] ) ); ?></time>
				</div>
				<?php if ( $url ) : ?><p><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $url ); ?></a></p><?php endif; ?>
				<?php if ( ! empty( $row['note'] ) ) : ?><p><?php echo esc_html( $row['note'] ); ?></p><?php endif; ?>
				<?php if ( 'rechecked' === query_value( 'audit_notice' ) ) { workspace_message( '已按最新保存的内容重新检查此页。', 'success' ); } ?>
				<?php if ( ! empty( $row['public_rules'] ) && array_intersect( array_keys( public_audit_labels() ), $row['public_rules'] ) ) : ?>
					<p>单页复查只查已保存的内容。核对模板请用「复检公开页面」。</p>
				<?php elseif ( in_array( $row['status'], array( 'action', 'review' ), true ) ) : ?>
					<p>保存后可单页复查，访客实际看到的内容请用公开复检。</p>
				<?php endif; ?>
				<?php if ( isset( $summary['before'][$key], $summary['current'][$key] ) ) {
					render_review_changes( audit_review_delta( $summary['before'][$key], $summary['current'][$key] ), $summary['previous'], '站内待办变化' );
				} ?>
				<div class="llq-audit-detail-actions">
					<?php if ( $edit ) : ?><a class="button button-primary" href="<?php echo esc_url( $edit ); ?>" target="_blank" rel="noopener">编辑原页面<span class="dashicons dashicons-external" aria-hidden="true"></span></a><?php endif; ?>
					<?php if ( isset( $row['id'] ) && ( $url || ! $id ) ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php audit_form_fields( 'recheck', $args + array( 'audit_item' => $key ) ); ?>
							<button type="submit" class="button" name="item_id" value="<?php echo (int) $id; ?>">单页复查</button>
						</form>
					<?php endif; ?>
					<a class="button" href="<?php echo esc_url( audit_public_review_url( $row, $url ) ); ?>">复检公开页面</a>
				</div>
			</section>
			<?php if ( $post instanceof \WP_Post ) { AI\render_setup_hint( $post ); AI\render_tools( $post, 'audit' ); } ?>
			<?php render_audit_evidence( $row, $post ); ?>
		<?php endif; ?>
	</div>
	<?php
}

/** Supplements the stored flags with evidence from the currently saved body. */
function audit_current_body_evidence( $post ): array {
	if ( ! $post ) { return array(); }
	$html = $post->post_content;
	$tags = new \WP_HTML_Tag_Processor( $html );
	$image = 0;
	$missing_alt = array();
	$headings = $skip = array();
	$ordinal = 0;
	$image_skip = array();
	while ( $tags->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
		$image_excluded = image_alt_excluded( $tags, $image_skip );
		$excluded = heading_token_excluded( $tags, $skip );
		if ( $tags->is_tag_closer() ) { continue; }
		$name = $tags->get_tag();
		if ( 'IMG' === $name ) {
			++$image;
			if ( ! $image_excluded && null === $tags->get_attribute( 'alt' ) && count( $missing_alt ) < 4 ) {
				$src = $tags->get_attribute( 'src' );
				$missing_alt[] = '正文第 ' . $image . ' 张图片缺少 alt 属性'
					. ( is_string( $src ) ? ' · src="' . $src . '"' : '。' );
			}
		} elseif ( preg_match( '/^H[1-6]$/D', $name ) ) {
			if ( ! $excluded ) { $headings[$ordinal] = $name; }
			++$ordinal;
		}
	}
	$previous = 0;
	$jumps = array();
	$seen_h1 = false;
	foreach ( $headings as $index => $heading ) {
		$level = (int) substr( $heading, 1 );
		$gap = heading_gap_label( $previous, $level );
		if ( '' !== $gap && ( 1 !== $level || ! $seen_h1 ) ) { $jumps[] = '正文第 ' . ( $index + 1 ) . ' 个标题 · ' . $gap; }
		if ( 1 === $level ) { $seen_h1 = true; }
		if ( count( $jumps ) >= 4 ) { break; }
		$previous = $level;
	}
	return array(
		'image_alt' => $missing_alt,
		'headings' => $jumps,
		'many_h1' => array( '当前正文有 ' . count( array_keys( $headings, 'H1', true ) ) . ' 个 H1。' ),
	);
}

/** 网站检查详情和原生内容列表共用处理建议。 */
function audit_issue_advice( string $issue, string $reason = '' ): string {
	switch ( $issue ) {
		case 'baidu_length':
			return '长度只是编辑参考。优先保留主题、型号和适用范围，必要时精简重复措辞。';
		case 'same_body':
			return '请对照公开内容和页面用途。不同语言、规格或模板可能需要分别保留。';
		case 'conflict':
			return 'other' === $reason ? '如希望本页独立收录，请核对规范网址。也可复检并勾选链接抽查，查看目标能否访问。' : '如果希望收录此页，请在编辑器的「规范网址与索引设置」中选择「跟随全站设置」，并核对全站是否允许收录。如果本来就要隐藏此页，请取消「重点页」标记。';
		case 'no_incoming':
			return '先核对公开入口，必要时从相关内容补充链接。';
		case 'duplicate':
			return '对照同组页面的标题和公开输出，补充能够区分内容主题的搜索标题。';
		case 'missing':
		case 'shared_desc':
			return '填写一两句能区分本页与其他页面的描述。';
		default:
			return content_rules()[$issue][2] ?? '';
	}
}

function render_audit_evidence( array $row, $post ): void {
	$rules = content_rules();
	$labels = audit_rule_labels();
	$sample = $row['sample'] ?? null;
	$id = $row['id'];
	$current_title = isset( $id ) ? (string) resolve_title( $id ) : '';
	$current_description = isset( $id ) ? (string) resolve_description( $id ) : '';
	$structural = array_intersect( $row['issues'], array( 'image_alt', 'headings', 'many_h1' ) );
	$evidence = $structural ? audit_current_body_evidence( $post ) : array();
	$bits = $post && $structural ? content_findings( $post, $current_title, $current_description ) : 0;
	?>
	<section class="llq-panel llq-audit-evidence">
	<h2>命中规则与证据</h2>
	<?php if ( ! $row['issues'] ) : ?>
		<p><?php echo 'passed' === $row['status'] ? '未命中基础规则。' : '本条没有基础规则命中记录。'; ?></p>
	<?php else : ?>
		<p class="description">结果来自上次检查，证据取自当前保存的正文。</p>
		<?php foreach ( $row['issues'] as $issue ) :
			$observations = array();
			$advice = audit_issue_advice( $issue, $row['reason'] ?? '' );
			$group_url = '';
			switch ( $issue ) {
				case 'same_body':
					$observations[] = '在已保存的正文中发现相同文字，关联页面见下方。';
					break;
				case 'conflict':
					if ( 'other' === $row['reason'] ) {
						$observations[] = '该重点页优先指向另一个网址。当前设置为 ' . meta_value( $id, 'canonical' );
						break;
					}
					$reasons = array();
					if ( in_array( $row['reason'], array( 'site', 'both' ), true ) ) { $reasons[] = '全站 WordPress 设置建议不索引。'; }
					if ( in_array( $row['reason'], array( 'page', 'both' ), true ) ) { $reasons[] = '本页由本站插件负责的索引设置建议不索引。'; }
					$observations[] = '报告中此页标记为重点页。' . implode( '', $reasons );
					break;
				case 'no_incoming':
					$observations[] = '未在其他已保存正文中找到本页链接。';
					break;
				case 'duplicate':
					$observations[] = '报告中的本站预览标题：' . $row['title'];
					if ( $row['group'] ) { $group_url = audit_screen_url( array( 'audit_group' => $row['group'] ) ); }
					break;
				case 'missing':
				case 'shared_desc':
					$observations[] = '当前本站描述预览：' . ( '' === trim( $current_description ) ? '空' : $current_description );
					if ( ! empty( $row['desc_group'] ) ) { $group_url = audit_screen_url( array( 'audit_desc_group' => $row['desc_group'] ) ); }
					break;
				case 'desc_title':
					$observations[] = '当前页面描述：' . $current_description;
					$observations[] = '当前页面标题：' . ( $post->post_title ?? '' );
					// Fall through.
				case 'baidu_length':
				case 'title_repeat':
					$observations[] = '检查标题：' . $row['title'] . '（' . mb_strlen( $row['title'], 'UTF-8' ) . ' 字）';
					break;
				case 'empty_title':
					$observations[] = '报告中的本站预览标题为空。';
					break;
				case 'focus_title':
					$phrase = $id ? meta_value( (int) $id, 'focus' ) : '';
					$observations[] = '当前已保存的目标词：' . ( $phrase ?: '无' );
					$observations[] = '报告中的本站预览标题：' . $row['title'];
					break;
				default:
					if ( isset( $rules[$issue] ) && ( $bits & $rules[$issue][0] ) ) { $observations = $evidence[$issue] ?? array(); }
					if ( ! $observations ) { $observations[] = '当前已保存内容未再次定位到该证据，请重新复查。'; }
			}
			?>
			<article class="llq-audit-evidence-item">
				<h3><?php echo esc_html( $labels[$issue] ?? $issue ); ?></h3>
				<?php if ( 'conflict' === $issue && in_array( $row['reason'], array( 'site', 'both' ), true ) ) : ?>
					<a href="<?php echo esc_url( admin_url( 'options-reading.php' ) ); ?>">查看全站阅读设置</a>
				<?php endif; ?>
				<ul class="llq-audit-evidence-items"><?php foreach ( $observations as $observation ) { echo '<li>' . esc_html( $observation ) . '</li>'; } ?></ul>
				<?php if ( $advice ) : ?><p><strong>怎么改</strong>　<?php echo esc_html( $advice ); ?></p><?php endif; ?>
				<?php if ( 'image_alt' === $issue && $id && bulk_content_eligible( $id ) ) : ?>
					<a href="<?php echo esc_url( maintenance_url( 'bulk', array( 'mode' => 'images', 'ids' => $id ) ) ); ?>">补充本页图片说明</a>
				<?php endif; ?>
				<?php if ( $group_url ) : ?><a href="<?php echo esc_url( $group_url ); ?>"><?php echo 'duplicate' === $issue ? '查看同组标题' : '查看同组描述'; ?></a><?php endif; ?>
			</article>
		<?php endforeach; ?>
	<?php endif; ?>
	<?php if ( $post && ! isset( $row['url'] ) ) :
		$connections = audit_page_connections( (int) $id );
		render_relation_detail( $post, $row, $connections );
		?>
		<h3>站内链接与相同正文</h3>
		<?php if ( ! isset( $connections[3] ) ) : ?>
			<p>该页面暂无关联索引。请核对收录设置，升级后可重新检查全站。</p>
		<?php else : ?>
			<p class="description">仅统计已保存正文，不含菜单。</p>
			<?php foreach ( array( 3 => '正文链接到本页', 2 => '正文文字相同' ) as $role => $name ) :
				if ( ! isset( $connections[$role] ) ) { continue; }
				$ids = $connections[$role];
				?>
				<details><summary><?php echo esc_html( sprintf( '%s · %d 页', $name, count( $ids ) ) ); ?></summary>
					<ul><?php foreach ( array_slice( $ids, 0, 20 ) as $source ) :
						if ( ! route_public_post( $source ) ) { continue; } ?>
						<li><a href="<?php echo esc_url( get_permalink( $source ) ); ?>"><?php echo esc_html( get_the_title( $source ) ?: '#' . $source ); ?></a>
						<?php if ( current_user_can( 'edit_post', $source ) ) : ?><a href="<?php echo esc_url( get_edit_post_link( $source, 'raw' ) ); ?>">编辑</a><?php endif; ?></li>
					<?php endforeach; ?></ul>
					<?php if ( count( $ids ) > 20 ) : ?><p>仅列出前 20 个页面。</p><?php endif; ?>
				</details>
			<?php endforeach; ?>
		<?php endif; ?>
	<?php endif; ?>
	<?php if ( is_array( $sample ) ) : ?>
		<h3>最近一次关联公开采样</h3>
		<p><?php echo esc_html( ( ! empty( $sample['needs_recheck'] ) ? '待复检 · 以下为修改前的证据' : ( '已验证' === $sample['status'] ? '已验证' : '时效未验证' ) ) . ' · ' . wp_date( 'Y-m-d H:i', $sample['time'] ) ); ?></p>
		<?php if ( ! empty( $sample['content_checks'] ) ) { render_public_checks( $sample ); } ?>
		<?php if ( ! empty( $sample['audit_only'] ) ) : ?>
			<?php foreach ( inspection_report_strings( $sample['errors'] ?? null ) as $message ) : ?><p><?php echo esc_html( $message ); ?></p><?php endforeach; ?>
		<?php endif; ?>
		<?php foreach ( ( empty( $sample['audit_only'] ) ? inspection_comparison( $sample ) : array() ) as $field ) :
			if ( '待处理' === $field['state'] ) : ?>
				<p><?php echo esc_html( $field['label'] . ' · ' . $field['note'] ); ?></p>
			<?php endif; ?>
		<?php endforeach; ?>
		<?php if ( ! empty( $sample['note'] ) && is_string( $sample['note'] ) ) : ?><p><?php echo esc_html( $sample['note'] ); ?></p><?php endif; ?>
	<?php endif; ?>
	</section>
	<?php
}
