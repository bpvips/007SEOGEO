<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/link-editor.php';
require_once __DIR__ . '/seo-migration.php';

function maintenance_url( string $section, array $args = array() ): string {
	return add_query_arg( array( 'page' => 'local-search-seo-' . $section ) + $args, admin_url( 'admin.php' ) );
}

function maintenance_input( array $args, string $key ): string {
	return isset( $args[ $key ] ) && is_string( $args[ $key ] ) ? trim( wp_unslash( $args[ $key ] ) ) : '';
}

function maintenance_warnings(): array {
	return array( 'route' => '规则只用于返回 404 的旧路径。410 表示永久移除，不会跳转。确认添加？', 'edit_route' => '确认更改旧路径的响应方式？', 'path_apply' => '将再次确认旧地址返回 404，再创建此 301。继续吗？', 'remove' => '确认移除这条跳转规则？', 'undo' => '确认撤回本批次中仍可恢复的字段？', 'purge' => '确认清理超过 30 天的 404 记录？' );
}

function maintenance_form( string $command, array $fields = array() ): void {
	$confirmation = maintenance_warnings();
	echo '<form method="post" data-llq-loading="正在处理…"' . ( isset( $confirmation[$command] ) ? ' data-llq-confirm="' . esc_attr( $confirmation[$command] ) . '"' : '' ) . ' action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'llq_maintenance_' . $command, '_llq_nonce', false );
	foreach ( array( 'action' => 'llq_maintenance', 'command' => $command ) + $fields as $key => $value ) {
		echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
	}
}

/**
 * Only accept PHP's own upload temporary file. PHP does not slash $_FILES.
 * Do not pass client-provided filenames, paths or content types to importers.
 */
function maintenance_upload( array $files, string $field ): ?array {
	if ( ! isset( $files[$field] ) ) { return null; }
	$file = $files[$field];
	if ( ! is_array( $file ) || ! is_int( $file['error'] ?? null ) || ! is_int( $file['size'] ?? null )
		|| $file['size'] < 0 || ! is_string( $file['tmp_name'] ?? null )
		|| ( UPLOAD_ERR_OK === $file['error'] && ! is_uploaded_file( $file['tmp_name'] ) ) ) {
		return array( 'error' => UPLOAD_ERR_PARTIAL, 'size' => 0, 'tmp_name' => '' );
	}
	return array_intersect_key( $file, array_flip( array( 'error', 'size', 'tmp_name' ) ) );
}

function maintenance_submit(): void {
	global $wpdb;
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== request_http_method() ) { wp_die( '需要管理员权限。', '', array( 'response' => 403 ) ); }
	$cmd = sanitize_text_field( wp_unslash( $_POST['command'] ?? '' ) );
	check_admin_referer( 'llq_maintenance_' . $cmd, '_llq_nonce' );
	$warnings = maintenance_warnings();
	if ( isset( $warnings[$cmd] ) ) {
		$batch = 'undo' === $cmd ? maintenance_input( $_POST, 'batch' ) : '';
		confirm_write( $warnings[$cmd] . ( $batch ? ' 批次 ' . $batch : '' ), $batch ? maintenance_url( 'bulk', array( 'batch' => $batch ) ) : maintenance_url( 'paths' ), wp_unslash( $_POST ) );
	}
	$result = maintenance_install();
	$url = maintenance_url( 'paths' );
	if ( ! is_wp_error( $result ) ) {
		switch ( $cmd ) {
			case 'focus_preview':
				$result = focus_batch_preview( wp_unslash( $_POST ) );
				if ( ! is_wp_error( $result ) ) { $url = maintenance_url( 'bulk', array( 'preview' => $result ) ); }
				break;
			case 'export_csv':
				csv_export_pages( $_POST );
				break;
			case 'import_csv':
				$result = csv_preview_part( $_POST, maintenance_upload( $_FILES, 'sheet' ) );
				if ( ! is_wp_error( $result ) ) { $url = maintenance_url( 'bulk', array( 'preview' => $result ) ); }
				break;
			case 'export_json':
				$result = transfer_export( $_POST );
				break;
			case 'restore_preview':
				$result = history_preview( $_POST );
				if ( ! is_wp_error( $result ) ) { $url = maintenance_url( 'bulk', array( 'preview' => $result ) ); }
				break;
			case 'import_json':
				$result = transfer_preview( $_POST, maintenance_upload( $_FILES, 'backup' ) );
				if ( ! is_wp_error( $result ) ) { $url = maintenance_url( 'bulk', array( 'preview' => $result ) ); }
				break;
			case 'migrate_preview':
				$result = migration_preview( wp_unslash( $_POST ) );
				if ( ! is_wp_error( $result ) ) { $url = maintenance_url( 'bulk', array( 'preview' => $result ) ); }
				break;
			case 'link_preview':
				$result = seo_link_preview( wp_unslash( $_POST ) );
				if ( ! is_wp_error( $result ) ) { $url = maintenance_url( 'bulk', array( 'preview' => $result ) ); }
				break;
			case 'image_preview':
				$result = image_bulk_preview( wp_unslash( $_POST ) );
				if ( ! is_wp_error( $result ) ) { $url = maintenance_url( 'bulk', array( 'preview' => $result ) ); }
				break;
			case 'preview':
				$ids = filter_var( wp_unslash( $_POST['ids'] ?? array() ), FILTER_VALIDATE_REGEXP, REQUEST_IDS );
				$result = bulk_preview( is_array( $ids ) ? $ids : array(), wp_unslash( $_POST ) );
				if ( ! is_wp_error( $result ) ) { $url = maintenance_url( 'bulk', array( 'preview' => $result ) ); }
				break;
			case 'apply':
			case 'undo':
				$id = maintenance_input( $_POST, 'batch' );
				$result = bulk_execute( $id, 'undo' === $cmd );
				$url = maintenance_url( 'bulk', array( 'batch' => $id ) );
				break;
			case 'path_check':
			case 'path_apply':
			case 'path_dismiss':
				$result = path_change_handle( $cmd, $_POST );
				$url = add_query_arg( 'done', $cmd, $url ) . '#llq-moved';
				break;
			case 'route':
			case 'edit_route':
				$previous = 'edit_route' === $cmd ? array( 'rev' => maintenance_input( $_POST, 'rev' ), 'key' => maintenance_input( $_POST, 'key' ), 'target' => absint( maintenance_input( $_POST, 'old_target' ) ), 'created' => absint( maintenance_input( $_POST, 'created' ) ) ) : null;
				$status = isset( $_POST['http_code'] ) ? maintenance_input( $_POST, 'http_code' ) : '301';
				$result = route_create( maintenance_input( $_POST, 'source' ), maintenance_input( $_POST, 'target' ), $previous, in_array( $status, array( '301', '302', '307', '410' ), true ) ? (int) $status : 0 );
				break;
			case 'remove':
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 按自有规则的版本和原目标条件删除，避免移除已修改的规则。
				$result = $wpdb->delete( $wpdb->prefix . 'llq_seo_routes', array( 'rule_rev' => maintenance_input( $_POST, 'rev' ), 'path_key' => maintenance_input( $_POST, 'key' ), 'target' => absint( $_POST['target'] ?? 0 ), 'created' => absint( $_POST['created'] ?? 0 ) ) );
				if ( 0 === $result ) { $result = new \WP_Error( 'changed', '规则已变更或已移除，请刷新列表。' ); }
				break;
			case 'toggle_route':
				$enabled = maintenance_input( $_POST, 'enabled' );
				if ( ! in_array( $enabled, array( '0', '1' ), true ) ) { wp_die( '规则状态无效。', '', array( 'response' => 400 ) ); }
				$enabled = (int) $enabled;
				$code = (int) maintenance_input( $_POST, 'old_code' ) ?: 301;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 按规则版本切换状态，须立即识别并发变更。
				$result = $wpdb->update( $wpdb->prefix . 'llq_seo_routes', route_storage( absint( $_POST['target'] ?? 0 ), $code, ! $enabled ), array(
					'path_key' => maintenance_input( $_POST, 'key' ), 'target' => absint( $_POST['target'] ?? 0 ), 'http_code' => $code,
					'created' => absint( $_POST['created'] ?? 0 ), 'rule_rev' => maintenance_input( $_POST, 'rev' ), ( 301 === $code ? 'enabled' : 'extra_enabled' ) => $enabled,
				) );
				if ( 0 === $result ) { $result = new \WP_Error( 'changed', '规则已变更，请刷新后核对。' ); }
				break;
			case 'logging':
				$enable = '1' === maintenance_input( $_POST, 'enabled' );
				update_option( 'llq_log_404', $enable ? '1' : '0', false );
				if ( get_option( 'llq_log_404' ) !== ( $enable ? '1' : '0' ) ) { $result = maintenance_error(); break; }
				if ( $enable ) { restore_404_schedule(); } else { unschedule_404_cleanup(); }
				break;
			case 'purge':
				$result = purge_old_404();
				break;
			default:
				wp_die( '未知操作。', '', array( 'response' => 400 ) );
		}
	}
	if ( false === $result ) { $result = maintenance_error(); }
	if ( is_wp_error( $result ) ) {
		$code = $result->get_error_code();
		if ( in_array( $code, array( 'storage', 'engine' ), true ) ) { $status = 500; }
		elseif ( in_array( $code, array( 'expired', 'changed', 'missing', 'exists', 'live', 'unsafe', 'native' ), true ) ) { $status = 409; }
		else { $status = 422; }
		wp_die( esc_html( $result->get_error_message() ), '操作未完成', array( 'response' => (int) $status, 'back_link' => true ) );
	}
	if ( in_array( $cmd, array( 'route', 'edit_route', 'remove', 'toggle_route', 'logging', 'purge' ), true ) ) {
		$url = add_query_arg( 'done', $cmd, $url );
	}
	if ( in_array( $cmd, array( 'logging', 'purge' ), true ) ) { $url .= '#llq-path-logs'; }
	wp_safe_redirect( $url, 303 );
	exit;
}

function maintenance_nav( string $url, string $key, int $page, bool $next ): void {
	echo '<nav class="llq-pagination" aria-label="分页">';
	if ( $page > 1 ) { echo '<a class="button" href="' . esc_url( add_query_arg( $key, $page - 1, $url ) ) . '">上一页</a>'; }
	echo '<span aria-current="page">第 ' . (int) $page . ' 页</span>';
	if ( $next ) { echo '<a class="button" href="' . esc_url( add_query_arg( $key, $page + 1, $url ) ) . '">下一页</a>'; }
	echo '</nav>';
}

function render_bulk_page(): void {
	global $wpdb;
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	echo '<div class="wrap llq-workspace">';
	render_seo_navigation( 'bulk' );
	echo '<div class="llq-page-intro">';
	render_workspace_header( 'bulk', 'SEO 优化 / 批量修改' );
	echo '</div>';
	$db = maintenance_install();
	if ( is_wp_error( $db ) ) { workspace_message( $db->get_error_message(), 'error' ); echo '</div>'; return; }
	$id = query_value( 'batch' );
	$preview = query_value( 'preview' );
	if ( $id || $preview ) {
		$record = $id && wp_is_uuid( $id, 4 ) ? bulk_history( $id ) : null;
		$rows = $id ? ( $record ? json_decode( $record['payload'], true ) : array() )
			: ( wp_is_uuid( $preview, 4 ) ? get_transient( bulk_preview_key( $preview ) ) : false );
		echo '<section class="llq-panel"><div class="llq-panel-heading"><h2>' . ( $id ? '批次结果' : '修改预览' ) . '</h2>';
		if ( $record && $record['undone'] ) { echo wp_kses_post( workspace_status( '撤回已处理' ) ); }
		if ( ! $rows && $preview ) { echo wp_kses_post( workspace_status( '已过期' ) ); }
		echo '</div>';
		if ( ! $rows ) { workspace_empty( $id ? '找不到该批次' : '预览已失效', $id ? '返回批次历史查看仍可用的记录。' : '重新选择页面并生成预览。' ); }
		else {
			if ( ! empty( $rows[0]['vendor'] ) ) {
				render_migration_summary( $rows, ! $id );
			}
			if ( 'image_alt' === ( $rows[0]['field'] ?? '' ) ) {
				echo '<p>图片说明按页写入或撤回。跳过已改动、被锁定或无权限的页面。操作后请在<a href="' . esc_url( audit_screen_url() ) . '">网站检查</a>复查。</p>';
			}
			if ( ! $id && empty( $rows[0]['vendor'] ) && ! empty( $rows[0]['source_url'] ) && array_intersect( array( 'canonical', 'noindex' ), array_column( $rows, 'field' ) ) ) { echo '<p><strong>包含收录设置或规范网址，可能影响页面索引。请逐项核对。</strong></p>'; }
			if ( isset( $rows[0]['ai_source'] ) ) {
				echo '<p class="description">AI 批量优化 · 仅处理选中的搜索字段。已保存的原文、输出分工或字段有变化时跳过对应修改。</p>';
			}
			bulk_render_changes( $rows );
			if ( $record ) {
				render_batch_verification( $record );
				$check = array();
				foreach ( $rows as $row ) {
					$post_id = (int) $row['post'];
					if ( ( $record['undone'] ? 'reverted' : 'applied' ) === $row['status'] && current_user_can( 'edit_post', $post_id ) && route_public_post( $post_id ) ) {
						$check[$post_id] = $post_id;
					}
				}
				if ( $check ) {
					echo '<details class="llq-question"><summary>复检已变更的页面（' . count( $check ) . '）</summary><p>每组最多 3 页。</p><div class="llq-actions">';
					foreach ( array_chunk( $check, 3 ) as $batch ) {
						render_public_recheck( array( 'ids' => implode( ',', $batch ) ), '复检 #' . implode( '、#', $batch ) );
					}
					echo '</div></details>';
				}
			}
			if ( $preview && ! $id ) {
				echo '<p>预览有效期 30 分钟，确认后写入。</p>';
				maintenance_form( 'apply', array( 'batch' => $preview ) ); submit_button( '确认应用这批修改' ); echo '</form>';
			} elseif ( $record && ! $record['undone'] && in_array( 'applied', array_column( $rows, 'status' ), true ) ) {
				echo '<details class="llq-danger-zone"><summary>撤回这批修改</summary><p>仅恢复本批次修改的字段，跳过后续改动。</p>';
				maintenance_form( 'undo', array( 'batch' => $id ) ); submit_button( '撤回这批修改', 'secondary' ); echo '</form></details>';
			}
		}
		$back = ! $id && $rows && bulk_resume_form( $preview ) ? array( 'resume' => $preview ) : array();
		echo '<p><a href="' . esc_url( maintenance_url( 'bulk', $back ) ) . '">返回批量修改</a>';
		if ( $back ) { echo ' <span class="description">保留本次选择和模板</span>'; }
		echo '</p></section></div>';
		return;
	}
	$suggest = 'suggest' === query_value( 'mode' );
	$transfer = 'transfer' === query_value( 'mode' );
	$migration = 'migration' === query_value( 'mode' );
	$images = 'images' === query_value( 'mode' );
	echo '<nav class="llq-relations" aria-label="修改内容"><a href="' . esc_url( maintenance_url( 'bulk' ) ) . '"' . ( $suggest || $images || $migration || $transfer ? '' : ' aria-current="page"' ) . '>' . wp_kses( ui_icon( 'file' ), ui_icon_elements() ) . '搜索信息</a>';
	echo '<a href="' . esc_url( maintenance_url( 'bulk', array( 'mode' => 'suggest' ) ) ) . '"' . ( $suggest ? ' aria-current="page"' : '' ) . '>目标词推荐</a>';
	echo '<a href="' . esc_url( maintenance_url( 'bulk', array( 'mode' => 'images' ) ) ) . '"' . ( $images ? ' aria-current="page"' : '' ) . '>' . wp_kses( ui_icon( 'image' ), ui_icon_elements() ) . '图片说明</a>';
	echo '<a href="' . esc_url( maintenance_url( 'bulk', array( 'mode' => 'migration' ) ) ) . '"' . ( $migration ? ' aria-current="page"' : '' ) . '>旧插件迁移</a>';
	echo '<a href="' . esc_url( maintenance_url( 'bulk', array( 'mode' => 'transfer' ) ) ) . '"' . ( $transfer ? ' aria-current="page"' : '' ) . '>导入与导出</a></nav>';
	if ( 'versions' === query_value( 'mode' ) ) {
		render_seo_history( absint( query_value( 'post_id' ) ) );
		echo '</div>';
		return;
	}
	if ( $suggest ) { render_focus_batch(); echo '</div>'; return; }
	if ( $transfer ) { render_transfer(); render_csv_tools(); echo '</div>'; return; }
	if ( $migration ) { render_seo_migration(); echo '</div>'; return; }
	if ( $images ) {
		render_image_bulk( query_value( 'ids' ) );
		echo '</div>';
		return;
	}
	$resume = query_value( 'resume' );
	$form = $resume ? bulk_resume_form( $resume ) : array();
	if ( $resume && ! $form ) { workspace_message( '预览已过期或已使用，请重新选择页面。', 'warning' ); }
	$search = $form['s'] ?? sanitize_text_field( query_value( 's' ) );
	$selection = $form['ids'] ?? query_value( 'ids' );
	$page = $form['list_page'] ?? max( 1, absint( query_value( 'list_page' ) ) );
	$args = array( 's' => $search, 'paged' => $page, 'orderby' => 'ID', 'order' => 'DESC' );
	$sort = $form['sort'] ?? query_value( 'sort' );
	if ( 'title' === $sort ) { $args['orderby'] = array( 'title' => 'ASC', 'ID' => 'ASC' ); }
	if ( 'modified' === $sort ) { $args['orderby'] = array( 'modified' => 'DESC', 'ID' => 'DESC' ); }
	if ( '' !== $selection ) { $args['post__in'] = array_slice( array_map( 'absint', explode( ',', $selection ) ), 0, 20 ); }
	$missing = $form['missing'] ?? query_value( 'missing' );
	$legacy = ( $form['legacy'] ?? ( '1' === query_value( 'legacy' ) ) ) || in_array( $missing, array( 'keywords', 'all' ), true );
	$fields = tdk_labels();
	$filters = array( '' => '全部', 'any' => '标题或描述未自定义', 'title' => '标题未自定义', 'description' => '描述未自定义', 'td' => '标题和描述均未自定义' );
	if ( $legacy ) {
		$filters += array( 'keywords' => '关键词未填', 'all' => '三项都未填' );
	} else {
		unset( $fields['keywords'] );
	}
	$missing = isset( $filters[ $missing ] ) ? $missing : '';
	$args['llq_missing'] = $missing;
	$results = bulk_search_page( $args );
	echo '<section class="llq-panel llq-bulk-find"><h2 class="screen-reader-text">查找公开页面</h2>';
	echo '<form class="llq-audit-filters" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="local-search-seo-bulk"><label>查找内容 <input type="search" name="s" value="' . esc_attr( $search ) . '"></label> <label>自定义情况 <select name="missing">';
	foreach ( $filters as $code => $label ) { echo '<option value="' . esc_attr( $code ) . '" ' . selected( $missing, $code, false ) . '>' . esc_html( $label ) . '</option>'; }
	echo '</select></label> ';
	echo '<label>排序 <select name="sort"><option value="">最新添加</option><option value="modified" ' . selected( $sort, 'modified', false ) . '>最近修改</option><option value="title" ' . selected( $sort, 'title', false ) . '>标题</option></select></label> ';
	if ( $selection ) { echo '<input type="hidden" name="ids" value="' . esc_attr( $selection ) . '">'; }
	if ( $legacy ) { echo '<input type="hidden" name="legacy" value="1">'; }
	echo '<button class="button">筛选</button>';
	if ( '' !== $search || $missing || $selection || $sort || $legacy || $page > 1 ) {
		echo ' <a href="' . esc_url( maintenance_url( 'bulk' ) ) . '">重置</a>';
	}
	echo '</form>';
	$toggle = maintenance_url( 'bulk', array( 'legacy' => (int) ! $legacy, 'ids' => $selection, 's' => $search, 'sort' => $sort ) );
	echo '<div class="llq-actions"><details><summary>筛选范围</summary><p>按当前筛选实时查询已发布、无密码的公开内容，排除布局模板、归档和分页。可包含不索引页。只列出你能编辑的内容，未自定义不等于公开页缺失。自动内容随页面更新。</p></details>';
	echo '<a href="' . esc_url( $toggle ) . '">' . ( $legacy ? '隐藏旧版关键词' : '显示旧版关键词' ) . '</a><a href="#llq-batch-history">批次历史</a></div></section>';
	maintenance_form( 'preview', array(
		'bulk_filter[s]' => $search, 'bulk_filter[sort]' => $sort, 'bulk_filter[missing]' => $missing,
		'bulk_filter[ids]' => $selection, 'bulk_filter[list_page]' => $page, 'bulk_filter[legacy]' => (int) $legacy,
	) );
	if ( $form ) {
		// Re-run the current public/editable query. A changed page must not select its replacement.
		$missing_rows = array_diff( $form['selected'], wp_list_pluck( $results['items'], 'ID' ) );
		if ( $missing_rows ) {
			workspace_message( sprintf( '有 %d 条原选内容已不在当前可编辑结果中，未勾选其他页面替代。请重新核对。', count( $missing_rows ) ), 'warning' );
		}
	}
	echo '<section class="llq-panel"><div class="llq-panel-heading"><h2>筛选匹配 ' . (int) $results['matched'] . ' 页</h2><span class="llq-filter-count" data-llq-selected role="status">每批最多 20 页</span></div>';
	if ( $results['hidden'] ) {
		echo '<p class="description">' . esc_html( sprintf( '本页可编辑 %1$d 条，另有 %2$d 条因权限或可见性未列出。', count( $results['items'] ), $results['hidden'] ) ) . '</p>';
	}
	if ( 'posts' === get_option( 'show_on_front' ) && ! $selection && '' === $search && 1 === $page ) {
		$blank = array_keys( array_filter( array_intersect_key( home_options(), $fields ), static function ( $v ) { return '' === trim( $v ); } ) );
		$show = '' === $missing || ( 'any' === $missing && array_intersect( $blank, array( 'title', 'description' ) ) ) || ( 'all' === $missing && 3 === count( $blank ) ) || ( 'td' === $missing && ! array_diff( array( 'title', 'description' ), $blank ) ) || in_array( $missing, $blank, true );
		if ( $show ) {
			echo '<p class="llq-actions"><a href="' . esc_url( home_url( '/' ) ) . '">动态首页（单独设置，不计入匹配数）</a>';
			if ( $blank ) { echo '<span>未手填 ' . esc_html( implode( '、', array_intersect_key( tdk_labels(), array_flip( $blank ) ) ) ) . '</span>'; }
			echo '<a href="' . esc_url( admin_url( 'admin.php?page=local-search-seo-settings' ) ) . '">编辑首页</a></p>';
		}
	}
	if ( ! $results['items'] ) {
		workspace_empty( $results['matched'] ? '本页没有可编辑的内容' : '没有匹配的公开页面', $results['pages'] > 1 ? '请翻页或调整筛选条件。' : '调整筛选条件，或从网站检查带入要修改的页面。' );
	} else {
		$routes = $shared = $groups = array();
		foreach ( $fields as $field => $label ) {
			foreach ( $results['items'] as $item ) {
				$routes[ $field ][ $item->ID ] = editor_output_route( (int) $item->ID, $field );
			}
			$owners = array_unique( $routes[ $field ] );
			if ( 1 === count( $owners ) && '' !== reset( $owners ) ) {
				$shared[ $field ] = true;
				$groups[ reset( $owners ) ][] = $label;
			}
		}
		echo '<p class="description">表格显示本站插件的手填值或默认预览。';
		foreach ( $groups as $owner => $labels ) {
			echo '<br><strong>' . esc_html( implode( '、', $labels ) ) . '</strong> · ' . esc_html( $owner ) . '。本页所列内容只保存本地值，请到负责组件修改公开输出。';
		}
		if ( $groups ) { routing_settings_link(); }
		echo '</p>';
		echo '<div class="llq-table-wrap"><table class="widefat striped"><thead><tr><th class="check-column"><input type="checkbox" data-llq-bulk-all hidden aria-label="全选本页内容"></th><th>页面与网址</th><th>搜索标题</th><th>页面描述</th>' . ( $legacy ? '<th>关键词</th>' : '' ) . '</tr></thead><tbody>';
	}
	foreach ( $results['items'] as $post ) {
		$url = (string) get_permalink( $post );
		echo '<tr><td class="check-column"><input type="checkbox" name="ids[]" value="' . (int) $post->ID . '" ' . checked( $form ? in_array( (int) $post->ID, $form['selected'], true ) : '' !== $selection, true, false ) . ' aria-label="' . esc_attr( '选择 ' . $post->post_title ) . '"></td><td><strong>' . esc_html( $post->post_title ) . '</strong> <span class="description">#' . (int) $post->ID . '</span><br><a class="llq-bulk-url" href="' . esc_url( $url ) . '" title="' . esc_attr( $url ) . '" dir="ltr">' . esc_html( ui_page_path( $url ) ) . '</a></td>';
		foreach ( $fields as $field => $label ) {
			$manual = text_override( $post->ID, $field );
			$value = bulk_effective( $post->ID, $field, meta_value( $post->ID, $field ) );
			$route = $routes[ $field ][ $post->ID ];
			echo '<td>';
			if ( ! isset( $shared[ $field ] ) && '' !== $route ) {
				echo '<small class="llq-local-only">仅存本站 · ' . esc_html( $route ) . '</small><br>';
			}
			$origin = '' !== trim( $manual ) ? '自定义' : ( '' === $value ? ( 'keywords' === $field ? '选填' : '暂无可用内容' ) : '自动' );
			echo '<span class="description">' . esc_html( $origin . ( '' !== $value ? ' · ' : '' ) ) . '</span>';
			echo esc_html( $value ) . '</td>';
		}
		echo '</tr>';
	}
	if ( $results['items'] ) { echo '</tbody></table></div>'; }
	maintenance_nav( maintenance_url( 'bulk', array( 's' => $search, 'ids' => $selection, 'missing' => $missing, 'sort' => $sort, 'legacy' => (int) $legacy ) ), 'list_page', $page, $page < $results['pages'] );
	echo '</section>';
	if ( $results['items'] ) { AI\render_batch(); }
	echo '<section class="llq-panel"><h2>修改方式</h2><p>批量填写会保存固定值，已有自动内容无需补填。';
	if ( current_user_can( 'manage_options' ) ) {
		echo '<a href="' . esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-templates' ) ) . '">按内容类型设置自动模板</a>';
	}
	echo '</p><div class="llq-form-grid" data-llq-bulk-fields>';
	foreach ( $fields as $key => $label ) {
		$input = $form['fields'][$key] ?? array();
		echo '<div><label>' . esc_html( $label ) . ' <select name="' . esc_attr( $key ) . '_mode">';
		foreach ( array( 'keep' => '保持现值', 'fill' => '仅补未自定义项', 'set' => '统一填写或替换', 'clear' => '清除自定义，恢复自动' ) as $mode => $text ) {
			echo '<option value="' . esc_attr( $mode ) . '" ' . selected( $input['mode'] ?? 'keep', $mode, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select></label><input class="regular-text" placeholder="输入新内容或选择变量" aria-label="' . esc_attr( $label . '模板' ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $input['template'] ?? '' ) . '">';
		render_seo_variable_buttons( array( '页面标题', '站点名称', '当前搜索标题', '当前描述', '目标词' ), $label );
		echo '</div>';
	}
	echo '</div><noscript><p>模板变量 <code>{页面标题} {站点名称} {当前搜索标题} {当前描述} {目标词}</code></p></noscript>';
	echo '<p class="description" data-llq-bulk-hint role="status"></p>';
	submit_button( '预览所选修改' ); echo '</section></form><section id="llq-batch-history" class="llq-panel"><h2>批次历史</h2>';
	$hp = max( 1, absint( query_value( 'history_page' ) ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 从自有批次表读取实时撤回状态，不能复用旧操作记录。
	$history = $wpdb->get_results( $wpdb->prepare( "SELECT id,created,undone,actor FROM {$wpdb->prefix}llq_seo_batches ORDER BY created DESC,id DESC LIMIT 21 OFFSET %d", ( $hp - 1 ) * 20 ) );
	if ( ! $history ) { workspace_empty( '暂无批次记录', '确认写入后可在此撤回。' ); }
	else { echo '<div class="llq-table-wrap"><table class="widefat striped"><thead><tr><th scope="col">执行时间</th><th scope="col">操作者</th><th scope="col">撤回状态</th><th scope="col">操作</th></tr></thead><tbody>'; }
	foreach ( array_slice( $history, 0, 20 ) as $h ) {
		$user = get_userdata( $h->actor );
		echo '<tr><td><time datetime="' . esc_attr( wp_date( DATE_W3C, $h->created ) ) . '">' . esc_html( wp_date( 'Y-m-d H:i:s', $h->created ) ) . '</time></td><td>' . esc_html( $user ? $user->display_name : '已删除用户' ) . '</td><td>' . wp_kses_post( workspace_status( $h->undone ? '撤回已处理' : '未撤回' ) ) . '</td><td><a href="' . esc_url( maintenance_url( 'bulk', array( 'batch' => $h->id ) ) ) . '">查看批次</a></td></tr>';
	}
	if ( $history ) { echo '</tbody></table></div>'; }
	if ( $hp > 1 || count( $history ) > 20 ) { maintenance_nav( maintenance_url( 'bulk' ), 'history_page', $hp, count( $history ) > 20 ); }
	echo '</section></div>';
}

function bulk_render_changes( array $rows ): void {
	$status = array( 'preview' => '待确认', 'route_changed' => '已跳过：分工已变更或预览过旧，请重新预览', 'applied' => '已修改', 'conflict' => '已跳过：字段或页面已变化', 'reverted' => '已恢复', 'undo_conflict' => '撤回跳过：保留当前值或页面不可编辑' );
	echo '<div class="llq-table-wrap"><table class="widefat striped"><thead><tr><th>页面与字段</th><th>修改前</th><th>本站插件预览值</th><th>状态</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		if ( 'route' === $r['field'] ) {
			echo '<tr><td>' . esc_html( $r['name'] ) . '</td><td>无规则</td><td>' . (int) $r['plan']['http_code'] . ' · ' . esc_html( $r['after'] ) . ( route_is_active( $r['plan'] ) ? ' · 启用' : ' · 暂停' ) . '</td><td>' . wp_kses_post( workspace_status( $status[$r['status']] ) ) . '</td></tr>';
			continue;
		}
		if ( 'internal_link' === $r['field'] ) { render_link_change( $r, $status[$r['status']] ); continue; }
		if ( 'image_alt' === $r['field'] ) {
			foreach ( $r['updates'] as $index => $alt ) {
				echo '<tr><td>' . esc_html( $r['name'] ) . ' (#' . (int) $r['post'] . ')<br>' . esc_html( $r['labels'][$index] ) . '</td>';
				echo '<td>缺少 Alt 属性</td><td>' . esc_html( '' === $alt ? '装饰图（空 Alt）' : $alt ) . '</td><td>' . wp_kses_post( workspace_status( $status[ $r['status'] ] ) ) . '</td></tr>';
			}
			continue;
		}
		echo '<tr><td>' . esc_html( $r['name'] ) . ' (#' . (int) $r['post'] . ')<br>' . esc_html( transfer_fields()[ $r['field'] ] ) . '</td>';
		foreach ( array( 'before' => 'was', 'after' => 'will' ) as $key => $effective ) {
			echo '<td data-label="' . ( 'before' === $key ? '修改前' : '确认后' ) . '">' . esc_html( '' === $r[ $effective ] ? '（空）' : $r[ $effective ] ) . '<br><small>' . ( '' === $r[ $key ] ? '使用默认值' : '手动覆盖' ) . '</small></td>';
		}
		echo '<td>' . wp_kses_post( workspace_status( $status[ $r['status'] ] ) );
		if ( 'preview' === $r['status'] && ( $r['route'] ?? null ) !== editor_output_route( (int) $r['post'], $r['field'] ) ) {
			echo '<br><strong>分工已变更或预览过旧，此项将跳过。</strong>';
		} elseif ( ! empty( $r['route'] ) ) {
			echo '<br><strong>' . esc_html( $r['route'] ) . '</strong><br>仅保存本地值，未接管公开输出。';
		}
		echo '</td></tr>';
	}
	echo '</tbody></table></div>';
}

function render_paths_page(): void {
	global $wpdb;
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	echo '<div class="wrap llq-workspace">';
	render_seo_navigation( 'paths' );
	echo '<div class="llq-page-intro">';
	render_workspace_header( 'paths', 'SEO 优化 / 网址维护' );
	echo '</div>';
	$db = maintenance_install();
	if ( is_wp_error( $db ) ) { workspace_message( $db->get_error_message(), 'error' ); echo '</div>'; return; }
	$base = maintenance_url( 'paths' );
	$notices = array( 'path_check' => '已核对旧网址，未修改跳转。', 'path_apply' => '已添加 301 规则。', 'path_dismiss' => '已忽略本条提醒。', 'route' => '已添加跳转规则。', 'edit_route' => '已保存网址规则。', 'remove' => '已移除规则。', 'toggle_route' => '已更新跳转规则状态。', 'logging' => '已保存 404 记录设置。', 'purge' => '已完成过期记录清理。' );
	$done = query_value( 'done' );
	if ( isset( $notices[ $done ] ) ) { workspace_message( $notices[ $done ], 'success' ); }
	echo '<div data-llq-tabs="paths"><nav class="llq-tabs llq-tabs-secondary" aria-label="网址维护分组"><a href="#llq-path-rules" data-llq-tab="rules">' . wp_kses( ui_icon( 'paths' ), ui_icon_elements() ) . '跳转规则</a><a href="#llq-path-logs" data-llq-tab="logs">' . wp_kses( ui_icon( 'alert' ), ui_icon_elements() ) . '404 记录</a></nav>';
	echo '<div id="llq-path-rules" data-llq-tab-panel="rules">';
	render_path_changes();
	render_old_paths();
	$source = query_value( 'source' );
	$edit = '1' === query_value( 'edit' ) && $source ? route_lookup( $source ) : null;
	echo '<section class="llq-panel llq-rule-input"><div class="llq-panel-heading"><h2>' . ( $edit ? '修改规则' : '新增规则' ) . '</h2>';
	echo '<a href="' . esc_url( maintenance_url( 'bulk', array( 'mode' => 'transfer' ) ) ) . '">导入与导出</a></div>';
	echo '<p>仅对返回 404 的旧路径生效。保留原有末尾斜杠。</p>';
	maintenance_form( $edit ? 'edit_route' : 'route', $edit ? array( 'rev' => $edit['rule_rev'], 'key' => $edit['path_key'], 'old_target' => $edit['target'], 'created' => $edit['created'] ) : array() );
	echo '<p><label>响应方式 <select name="http_code" data-llq-route-code>';
	foreach ( array( 301 => '301 永久跳转', 302 => '302 临时跳转', 307 => '307 临时跳转（保留请求方法）', 410 => '410 永久移除（无需目标）' ) as $code => $label ) {
		echo '<option value="' . (int) $code . '" ' . selected( (int) ( $edit['http_code'] ?? 301 ), $code, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></label></p>';
	echo '<p><label>旧路径 <input class="regular-text" name="source" required placeholder="/old-product/" value="' . esc_attr( $source ) . '" ' . ( $edit ? 'readonly' : '' ) . '></label></p><p><label>目标页面 <input class="regular-text" name="target" value="' . esc_attr( $edit && 410 !== (int) $edit['http_code'] ? ( $edit['target'] ?: '首页' ) : '' ) . '" placeholder="本站网址、内容编号或“首页”"></label></p>';
	submit_button( $edit ? '保存规则' : '添加规则' ); echo '</form></section><section class="llq-panel"><h2>已有规则</h2>';
	$page = max( 1, absint( query_value( 'routes_page' ) ) );
	$search = sanitize_text_field( query_value( 'route_q' ) );
	$filter = query_value( 'route_state' );
	$order = 'old' === query_value( 'route_order' ) ? 'ASC' : 'DESC';
	$state = in_array( $filter, array( '0', '1' ), true ) ? (int) $filter : -1;
	$pattern = '%' . $wpdb->esc_like( $search ) . '%';
	$offset = ( $page - 1 ) * 20;
	if ( 'ASC' === $order ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 读取自有规则表升序页，编辑表单必须使用最新规则版本。
		$rules = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}llq_seo_routes WHERE path LIKE %s AND (%d=-1 OR (CASE WHEN http_code=301 THEN enabled ELSE extra_enabled END)=%d) ORDER BY created ASC,path_key LIMIT 21 OFFSET %d",
			$pattern, $state, $state, $offset
		), ARRAY_A );
	} else {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 读取自有规则表降序页，编辑表单必须使用最新规则版本。
		$rules = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}llq_seo_routes WHERE path LIKE %s AND (%d=-1 OR (CASE WHEN http_code=301 THEN enabled ELSE extra_enabled END)=%d) ORDER BY created DESC,path_key LIMIT 21 OFFSET %d",
			$pattern, $state, $state, $offset
		), ARRAY_A );
	}
	$filtered = '' !== $search || -1 !== $state || $page > 1;
	if ( $rules || $filtered ) {
		echo '<form method="get" class="llq-audit-filters"><input type="hidden" name="page" value="local-search-seo-paths">';
		echo '<label>旧路径 <input type="search" name="route_q" value="' . esc_attr( $search ) . '"></label> ';
		echo '<label>状态 <select name="route_state"><option value="">全部</option><option value="1" ' . selected( $filter, '1', false ) . '>已启用</option><option value="0" ' . selected( $filter, '0', false ) . '>已暂停</option></select></label> ';
		echo '<label>排序 <select name="route_order"><option value="new">最新添加</option><option value="old" ' . selected( $order, 'ASC', false ) . '>最早添加</option></select></label> <button class="button">筛选规则</button></form>';
	}
	if ( ! $rules ) {
		workspace_empty( $filtered ? '没有匹配的规则' : '暂无规则' );
	} else {
		echo '<div class="llq-table-wrap"><table class="widefat striped"><thead><tr><th>旧路径</th><th>目标</th><th>状态</th><th>添加时间</th><th>操作</th></tr></thead><tbody>';
		foreach ( array_slice( $rules, 0, 20 ) as $r ) {
			$code = (int) $r['http_code'];
			$url = 410 === $code ? '' : checked_route_target( $r );
			echo '<tr><td><code>' . esc_html( $r['path'] ) . '</code></td><td>';
			echo '<strong>' . (int) $code . '</strong> ';
			if ( 410 === $code ) { echo '永久移除'; } elseif ( is_wp_error( $url ) ) { echo esc_html( $url->get_error_message() ); } else { echo '<a href="' . esc_url( $url ) . '">' . esc_html( $url ) . '</a>'; }
			$enabled = (int) route_is_active( $r );
			echo '</td><td>' . wp_kses_post( workspace_status( $enabled ? '已启用' : '已暂停' ) ) . '</td><td>' . esc_html( wp_date( 'Y-m-d H:i', (int) $r['created'] ) ) . '</td><td><a href="' . esc_url( add_query_arg( array( 'source' => rawurlencode( $r['path'] ), 'edit' => 1 ), $base ) ) . '">编辑规则</a>';
			maintenance_form( 'toggle_route', array( 'rev' => $r['rule_rev'], 'old_code' => $code, 'key' => $r['path_key'], 'target' => $r['target'], 'created' => $r['created'], 'enabled' => $enabled ) );
			echo '<button type="submit" class="button">' . ( $enabled ? '暂停' : '启用' ) . '</button></form>';
			echo '<details class="llq-danger-zone"><summary>移除规则</summary><p>移除后，旧路径将不再应用此规则。</p>';
			maintenance_form( 'remove', array( 'rev' => $r['rule_rev'], 'old_code' => $code, 'key' => $r['path_key'], 'target' => $r['target'], 'created' => $r['created'] ) );
			echo '<button type="submit" class="button">移除规则</button></form></details></td></tr>';
		}
		echo '</tbody></table></div>';
	}
	if ( $page > 1 || count( $rules ) > 20 ) { maintenance_nav( add_query_arg( array( 'route_q' => $search, 'route_state' => $filter, 'route_order' => 'ASC' === $order ? 'old' : 'new' ), $base ), 'routes_page', $page, count( $rules ) > 20 ); }
	echo '</section></div><div id="llq-path-logs" data-llq-tab-panel="logs"><section class="llq-panel"><h2>404 路径</h2><p>30 天未再出现的路径将清理。</p>';
	maintenance_form( 'logging' );
	echo '<label><input type="checkbox" name="enabled" value="1" ' . checked( (bool) get_option( 'llq_log_404' ), true, false ) . '> 启用 404 路径记录</label> <button class="button">保存</button></form>';
	$page = max( 1, absint( query_value( 'logs_page' ) ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 按自有 404 日志的实时次数和最近访问时间分页。
	$logs = $wpdb->get_results( $wpdb->prepare( "SELECT path,hits,last_seen FROM {$wpdb->prefix}llq_seo_not_found WHERE last_seen >= %d ORDER BY hits DESC,last_seen DESC,path_key LIMIT 21 OFFSET %d", time() - 30 * DAY_IN_SECONDS, ( $page - 1 ) * 20 ) );
	if ( $logs ) {
		echo '<div class="llq-table-wrap"><table class="widefat striped"><thead><tr><th>路径</th><th>次数</th><th>最近出现</th><th>操作</th></tr></thead><tbody>';
		foreach ( array_slice( $logs, 0, 20 ) as $r ) {
			echo '<tr><td><code>' . esc_html( $r->path ) . '</code></td><td>' . (int) $r->hits . '</td><td>' . esc_html( wp_date( 'Y-m-d H:i', $r->last_seen ) ) . '</td><td><a href="' . esc_url( add_query_arg( 'source', rawurlencode( $r->path ), $base ) ) . '">设置跳转</a></td></tr>';
		}
		echo '</tbody></table></div>';
	} else { workspace_empty( '此页暂无记录' ); }
	if ( $page > 1 || count( $logs ) > 20 ) { maintenance_nav( $base . '#llq-path-logs', 'logs_page', $page, count( $logs ) > 20 ); }
	echo '<details class="llq-danger-zone"><summary>清理过期记录</summary>';
	maintenance_form( 'purge' ); submit_button( '清理超过 30 天的记录', 'secondary' ); echo '</form></details></section></div></div></div>';
}
