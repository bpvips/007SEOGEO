<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** 供保存钩子快速判断。首次运行检查前，普通编辑只使用 WordPress 选项缓存。 */
function audit_initialized(): bool {
	return '3' === get_option( 'local_search_seo_audit_schema' );
}

/** 第一次发起检查时建表；启用插件和正常访问前台均不会触发。 */
function audit_install() {
	global $wpdb;
	if ( audit_initialized() ) {
		return true;
	}
	$state   = $wpdb->prefix . 'local_search_seo_audit_state';
	$rows    = $wpdb->prefix . 'local_search_seo_audit_rows';
	// 三张表使用事务以便同时提交本批内容及游标。每个 WordPress 站点独立存储。
	$links = $wpdb->prefix . 'local_search_seo_links';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- 首次检查或升级时建立本站游标表，依赖 InnoDB 行锁。
	if ( false === $wpdb->query( $wpdb->prepare( "CREATE TABLE IF NOT EXISTS %i (
			id tinyint unsigned NOT NULL PRIMARY KEY,
			snapshot bigint unsigned NOT NULL DEFAULT 0,
			run_id bigint unsigned NOT NULL DEFAULT 0,
			cursor_id bigint unsigned NOT NULL DEFAULT 0,
			upper_id bigint unsigned NOT NULL DEFAULT 0,
			processed bigint unsigned NOT NULL DEFAULT 0,
			total bigint unsigned NOT NULL DEFAULT 0,
			settings_rev bigint unsigned NOT NULL DEFAULT 0,
			scan_rev bigint unsigned NOT NULL DEFAULT 0,
			snapshot_rev bigint unsigned NOT NULL DEFAULT 0,
			updated bigint unsigned NOT NULL DEFAULT 0,
			completed bigint unsigned NOT NULL DEFAULT 0
		) ENGINE=InnoDB", $state ) . ' ' . $wpdb->get_charset_collate() ) ) { return audit_db_error(); }
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- 按批次与页面建立报告表及重复项索引，保留历史行。
	if ( false === $wpdb->query( $wpdb->prepare( "CREATE TABLE IF NOT EXISTS %i (
			run_id bigint unsigned NOT NULL,
			post_id bigint unsigned NOT NULL,
			content_type varchar(32) NOT NULL,
			title text NOT NULL,
			title_key char(64) NOT NULL,
			desc_key char(64) NOT NULL DEFAULT '',
			missing tinyint unsigned NOT NULL,
			findings int unsigned NOT NULL DEFAULT 0,
			conflict varchar(8) NOT NULL,
			checked bigint unsigned NOT NULL,
			PRIMARY KEY (run_id,post_id),
			KEY titles (run_id,title_key),
			KEY descriptions (run_id,desc_key)
		) ENGINE=InnoDB", $rows ) . ' ' . $wpdb->get_charset_collate() ) ) { return audit_db_error(); }
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- 建立同批次链接索引，与报告表在同一事务内提交。
	if ( false === $wpdb->query( $wpdb->prepare( "CREATE TABLE IF NOT EXISTS %i (
			run_id bigint unsigned NOT NULL, source_id bigint unsigned NOT NULL,
			wanted tinyint unsigned NOT NULL, link_key char(64) NOT NULL,
			PRIMARY KEY (run_id,source_id,wanted,link_key), KEY links (run_id,wanted,link_key)
		) ENGINE=InnoDB", $links ) . ' ' . $wpdb->get_charset_collate() ) ) { return audit_db_error(); }
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 只插入缺失的控制行，避免并发覆盖已有游标。
	if ( false === $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (id) VALUES (1)", $state ) ) ) { return audit_db_error(); }
	// 旧版快照仍可查看，新规则需要重新完整扫描。
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 读取报告表当前列，决定是否需要迁移。
	$columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $rows ) );
	if ( ! $columns || $wpdb->last_error ) { return audit_db_error(); }
	if ( ! in_array( 'findings', $columns, true )
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- 只为缺列的旧报告补充检查位，并在并发迁移后复核。
		&& false === $wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN findings int unsigned NOT NULL DEFAULT 0', $rows ) )
		&& ! in_array( 'findings', $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $rows ) ), true ) ) {
		return audit_db_error();
	}
	if ( ! in_array( 'desc_key', $columns, true )
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- 旧版缺少描述索引列，迁移失败时重新检查列名。
		&& false === $wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN desc_key char(64) NOT NULL DEFAULT ''", $rows ) )
		&& ! in_array( 'desc_key', $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $rows ) ), true ) ) {
		return audit_db_error();
	}
	if ( in_array( get_option( 'local_search_seo_audit_schema' ), array( '1', '2' ), true ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 按当前快照确定哪一批开始具备链接数据。
		$old = $wpdb->get_var( $wpdb->prepare( 'SELECT snapshot FROM %i WHERE id=1', $state ) );
		if ( $wpdb->last_error ) { return audit_db_error(); }
		update_option( 'llq_links_first_report', 1 + (int) $old, false );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 原子停止旧版未完成批次并递增规则版本。
		if ( false === $wpdb->query( $wpdb->prepare( 'UPDATE %i SET run_id = 0, settings_rev = settings_rev + 1 WHERE id = 1', $state ) ) ) {
			return audit_db_error();
		}
	}
	update_option( 'local_search_seo_audit_schema', '3', false );
	return true;
}

function audit_db_error() {
	return new \WP_Error( 'audit_storage', '无法读写本站检查记录，请检查数据库连接与权限后重试。' );
}

function audit_state(): array {
	global $wpdb;
	$row = null;
	if ( audit_initialized() ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 控制行和队列必须使用同一时刻的数据，避免复用过期游标。
		$row = $wpdb->get_row( "SELECT s.*, (SELECT COUNT(*) FROM {$wpdb->prefix}local_search_seo_audit_rows WHERE run_id = 0) AS pending
			FROM {$wpdb->prefix}local_search_seo_audit_state s WHERE s.id = 1", ARRAY_A );
	}
	$state = array_map( 'intval', wp_parse_args( $row ?: array(), array(
		'snapshot' => 0, 'run_id' => 0, 'cursor_id' => 0, 'upper_id' => 0,
		'processed' => 0, 'total' => 0, 'updated' => 0, 'completed' => 0,
		'settings_rev' => 0, 'scan_rev' => 0, 'snapshot_rev' => 0, 'pending' => 0,
	) ) );
	$state['run']    = $state['run_id'];
	$state['status'] = $state['run'] ? 'running' : ( $state['snapshot'] ? 'complete' : 'idle' );
	$first = (int) get_option( 'llq_outline_first_run', 0 );
	$first_auto = (int) get_option( 'llq_seo_default_first_run', 0 );
	$state['old_outline'] = $state['snapshot'] && ( ! $first || $state['snapshot'] < $first );
	$state['old_defaults'] = $state['snapshot'] && ( ! $first_auto || $state['snapshot'] < $first_auto );
	$state['stale'] = $state['old_outline'] || $state['old_defaults'] || ( $state['snapshot'] && $state['snapshot_rev'] !== $state['settings_rev'] );
	$state['run_stale'] = $state['run'] && ( ! $first || ! $first_auto || $state['run'] < $first_auto || $state['run'] < $first || $state['scan_rev'] !== $state['settings_rev'] );
	return $state;
}

/** 全局选项变化会影响多页的实际标题或索引状态；单页复查不会清除此标记。 */
function audit_settings_changed() {
	global $wpdb;
	if ( audit_initialized() ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 规则变化时原子递增版本，避免读改写竞争。
		return $wpdb->query( "UPDATE {$wpdb->prefix}local_search_seo_audit_state SET settings_rev = settings_rev + 1 WHERE id = 1" );
	}
	return true;
}

function audit_output_settings_changed( $old, $new ): void {
	// 已知 SEO 插件存在时，变更手工让权也不会启用本站的索引规则。
	if ( output_seo_provider() ) { return; }
	foreach ( array( 'robots', 'canonical', 'title', 'description' ) as $field ) {
		if ( output_is_manually_delegated( $field, (array) $old ) === output_is_manually_delegated( $field, (array) $new ) ) { continue; }
		if ( in_array( $field, array( 'title', 'description' ), true ) ) {
			// A saved fallback only becomes an audit input when its field returns to this plugin.
			$templates = (array) get_option( 'llq_seo_templates', array() );
			if ( ! array_filter( array_column( $templates, $field ) ) ) { continue; }
		}
		audit_settings_changed();
		return;
	}
}

/** 获取单站控制行的写锁。多个后台窗口或重试请求只能依次推进该站的游标。 */
function audit_transaction( callable $work ) {
	global $wpdb;
	$installed = audit_install();
	if ( is_wp_error( $installed ) ) {
		return $installed;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 同一连接必须原子更新游标、报告行和链接索引。
	if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
		return audit_db_error();
	}
	$committed = false;
	try {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 写入锁定本站控制行，必须在读取最新游标之前执行。
		$locked = $wpdb->query( "UPDATE {$wpdb->prefix}local_search_seo_audit_state SET id = 1 WHERE id = 1" );
		$state  = audit_state();
		if ( false === $locked || empty( $state['id'] ) ) {
			return audit_db_error();
		}
		$result = $work( $state );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 提交本批全部写入，提交失败仍需回滚。
		if ( is_wp_error( $result ) || false === $result || false === $wpdb->query( 'COMMIT' ) ) {
			return is_wp_error( $result ) ? $result : audit_db_error();
		}
		$committed = true;
	} finally {
		if ( ! $committed ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 控制行、页面或链接写入失败时撤回同一事务。
			$wpdb->query( 'ROLLBACK' );
		}
	}
	return audit_state();
}

function audit_content_types(): array {
	return array_values( array_filter( managed_post_types(), static function ( $type ) {
		return ! is_layout_type( $type ) && is_post_type_viewable( $type );
	} ) );
}

function audit_mapping_changed( $old, $new ): void {
	if ( ( $old['mappings'] ?? array() ) !== ( $new['mappings'] ?? array() ) ) { audit_settings_changed(); }
}

/** SQL 参数只来自已注册的公开类型；草稿、私密及密码保护页不进入批次。 */
/** 返回一行检查依据；不符合范围的页面不写入本地标题索引。 */
function audit_page_record( int $id ) {
	$site_blocked = ! get_option( 'blog_public' );
	$page_blocked = false;
	$alternate = false;
	$priority     = false;
	$type         = 'home';
	if ( $id ) {
		$post = get_post( $id );
		if ( ! $post || 'publish' !== $post->post_status || '' !== $post->post_password
			|| ! in_array( $post->post_type, audit_content_types(), true ) ) {
			return null;
		}
		$type         = $post->post_type;
		$page_blocked = has_local_noindex( $id );
		$priority     = '1' === meta_value( $id, 'priority' );
	} elseif ( 'posts' !== get_option( 'show_on_front' ) ) {
		return null;
	}
	$blocked = $site_blocked || $page_blocked;
	if ( $blocked && ! $priority ) {
		return null;
	}
	if ( ! $blocked && $id ) {
		$permalink = get_permalink( $id );
		if ( ! $permalink ) { return null; }
		if ( has_local_alternate_canonical( $id, $permalink ) ) {
			if ( ! $priority ) { return null; }
			$alternate = true;
		}
	}
	$blocked = $blocked || $alternate;
	$title = (string) resolve_title( $id );
	$description = $blocked ? '' : trim( resolve_description( $id ) );
	$key   = seo_title_key( $title );
	return array(
		'post_id'      => $id,
		'content_type' => $type,
		'title'        => $title,
		'title_key'    => ! $blocked && '' !== $key ? hash( 'sha256', $key ) : '',
		'desc_key'     => '' === $description ? '' : hash( 'sha256', strtolower( (string) preg_replace( '/[\\s\\p{Z}]+/u', ' ', $description ) ) ),
		'missing'      => ! $blocked && '' === $description ? 1 : 0,
		'findings'     => $blocked ? 0 : content_findings( $post ?? null, $title, $description ),
		'conflict'     => $alternate ? 'other' : ( ! $blocked ? '' : ( $site_blocked ? ( $page_blocked ? 'both' : 'site' ) : 'page' ) ),
		'checked'      => time(),
	);
}

// 这三个写入操作只能在 audit_transaction 持有本站控制行锁时调用。
function audit_delete_run( int $run ): bool {
	global $wpdb;
	if ( $run <= 0 ) { return false; } // 第 0 批是编辑队列，不能整批删除。
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 仅在持锁时清理目标批次链接，不触碰其他快照。
	if ( false === $wpdb->delete( $wpdb->prefix . 'local_search_seo_links', array( 'run_id' => $run ) ) ) { return false; }
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 删除相同批次的旧报告，避免新扫描沿用残留页面。
	return false !== $wpdb->delete( $wpdb->prefix . 'local_search_seo_audit_rows', array( 'run_id' => $run ) );
}

function audit_write_row( int $run, int $id, ?array $row ): bool {
	global $wpdb;
	if ( $run <= 0 || ( $row && (int) $row['post_id'] !== $id ) ) { return false; }
	$table = $wpdb->prefix . 'local_search_seo_audit_rows';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 以批次和页面联合主键覆盖结果或删除已退出检查范围的行。
	$result = $row ? $wpdb->replace( $table, array( 'run_id' => $run ) + $row )
		: $wpdb->delete( $table, array( 'run_id' => $run, 'post_id' => $id ) );
	return false !== $result;
}

function audit_write_progress( array $changes ): bool {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 在提交检查事务前同步保存控制行和处理进度。
	return false !== $wpdb->update( $wpdb->prefix . 'local_search_seo_audit_state', $changes, array( 'id' => 1 ) );
}

function audit_start() {
	return audit_transaction( static function ( $state ) {
		global $wpdb;
		if ( $state['run'] ) {
			return true; // 重复点击开始仅恢复当前检查。
		}
		$types = audit_content_types() ?: array( '' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 一次读取当前公开内容的编号上界和总数，保证进度分母一致。
		$bounds = $wpdb->get_row( $wpdb->prepare( "SELECT MAX(ID) AS upper_id, COUNT(*) AS total FROM {$wpdb->posts} WHERE post_status='publish' AND post_password='' AND post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ")", $types ), ARRAY_A );
		if ( ! $bounds ) {
			return false;
		}
		$run     = $state['snapshot'] + 1;
		// Record the first scan started with the expanded outline rules. Never rescan on activation.
		if ( ! get_option( 'llq_outline_first_run' ) ) { update_option( 'llq_outline_first_run', $run, false ); }
		// Only a user-started scan can establish a snapshot with the new description defaults.
		if ( ! get_option( 'llq_seo_default_first_run' ) ) { update_option( 'llq_seo_default_first_run', $run, false ); }
		if ( ! audit_delete_run( $run ) ) { return false; }
		$dynamic = 'posts' === get_option( 'show_on_front' );
		if ( $dynamic ) {
			$row = audit_page_record( 0 );
			if ( $row && ! audit_write_row( $run, 0, $row ) ) {
				return false;
			}
		}
		return audit_write_progress( array(
			'run_id'    => $run,
			'cursor_id' => 0,
			'upper_id'  => (int) $bounds['upper_id'],
			'processed' => (int) $dynamic,
			'total'     => (int) $bounds['total'] + (int) $dynamic,
			'scan_rev'  => $state['settings_rev'],
			'updated'   => time(),
		) );
	} );
}

/**
 * WordPress primes all metadata for each ID, including unrelated builder documents.
 * Estimate raw bytes in SQL first, then take a prefix without skipping large posts.
 */
function audit_fit_batch( array $ids ) {
	global $wpdb;
	if ( ! $ids ) { return array(); }
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 逐批估算当前正文与元数据字节，不能先把大对象读进缓存。
	$sizes = $wpdb->get_results( $wpdb->prepare(
		"SELECT p.ID, 2 * LENGTH(p.post_content) + LENGTH(p.post_title) + LENGTH(p.post_excerpt) + COALESCE(SUM(LENGTH(m.meta_value)),0) + COUNT(m.meta_id)*256 AS bytes
		 FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id=p.ID
		 WHERE p.ID IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ") GROUP BY p.ID", $ids
	), OBJECT_K
	);
	if ( ! is_array( $sizes ) || $wpdb->last_error ) { return audit_db_error(); }
	$limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
	$free = $limit > 0 ? max( 0, $limit - memory_get_usage( true ) ) : PHP_INT_MAX;
	return audit_batch_prefix( $ids, $sizes, $free, $limit );
}

function audit_batch_prefix( array $ids, array $sizes, int $free, int $limit = 0 ) {
	// Leave at least 2 MiB for the transaction, filters and response. Do not
	// reserve the whole remaining heap on installations with 4 MiB left.
	$reserve = min( 4 * MB_IN_BYTES, max( 2 * MB_IN_BYTES, intdiv( $free, 2 ) ) );
	$room = max( 0, $free - $reserve );
	$budget = min( 8 * MB_IN_BYTES, intdiv( $room, 3 ) );
	$take = array();
	foreach ( $ids as $id ) {
		$cost = (int) ( $sizes[$id]->bytes ?? 0 ) + 16384;
		if ( $cost > $budget ) {
			if ( $take ) { break; }
			// Large posts previously allowed to run alone keep that option when
			// there is ample room. Tight requests always require the full margin.
			if ( $free < 8 * MB_IN_BYTES || $cost > intdiv( $room, 2 ) ) {
				$memory = $limit > 0 ? sprintf( 'PHP 上限 %.1f MiB，', $limit / MB_IN_BYTES ) : '';
				return new \WP_Error( 'audit_memory', sprintf(
					'可用内存不足，已暂停在内容 #%1$d，保留进度和原报告。%2$s本次剩余 %3$.1f MiB。请先检查正文和构造器资料大小或联系主机管理员，再手动继续。',
					$id, $memory, $free / MB_IN_BYTES
				) );
			}
		}
		$take[] = $id;
		$budget -= $cost;
	}
	return $take;
}

function audit_step() {
	if ( ! audit_initialized() ) {
		return audit_state();
	}
	return audit_transaction( static function ( $state ) {
		global $wpdb;
		if ( $state['pending'] ) {
			// 手动扫描和无脚本逐批提交也能处理其间发生的文章变更。
			// Do not process both the pending queue and a scan batch under one lock.
			return audit_drain_queue( $state );
		}
		if ( ! $state['run'] ) {
			return true;
		}
		$size  = 25;
		$types = audit_content_types() ?: array( '' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 按本次锁定的游标分页，须即时排除已转私密或加密的页面。
		$ids   = $wpdb->get_col( $wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_status='publish' AND post_password='' AND post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ") AND ID > %d AND ID <= %d ORDER BY ID LIMIT %d",
			array_merge( $types, array( $state['cursor_id'], $state['upper_id'], $size + 1 ) )
		) );
		if ( $wpdb->last_error ) {
			return false;
		}
		$count = count( $ids );
		$ids = audit_fit_batch( array_slice( $ids, 0, $size ) );
		if ( is_wp_error( $ids ) ) { return $ids; }
		$until = microtime( true ) + 0.8;
		$done = array();
		if ( $ids ) {
			_prime_post_caches( $ids, false, false );
		}
		foreach ( $ids as $id ) {
			$row = audit_page_record( (int) $id );
			if ( ! audit_store_links( $state['run'], (int) $id, $row ) ) { return false; }
			if ( ! audit_write_row( $state['run'], (int) $id, $row ) ) { return false; }
			$done[] = $id;
			if ( microtime( true ) >= $until ) { break; }
		}
		$more = count( $done ) < $count;
		$next = array(
			'cursor_id' => $done ? (int) end( $done ) : $state['upper_id'],
			'processed' => $state['processed'] + count( $done ),
			'updated'   => time(),
		);
		if ( ! $more && ! $state['pending'] ) {
			$next['snapshot']  = $state['run'];
			$next['run_id']    = 0;
			$next['snapshot_rev'] = $state['scan_rev'];
			$next['completed'] = $next['updated'];
			if ( $state['snapshot'] && ! audit_delete_run( $state['snapshot'] ) ) { return false; }
		}
		return audit_write_progress( $next );
	} );
}

function audit_recheck( int $id ) {
	if ( $id < 0 || ! audit_initialized() ) {
		return new \WP_Error( 'audit_no_report', '请先运行一次全站检查，然后复查页面。' );
	}
	return audit_transaction( static function ( $state ) use ( $id ) {
		$ids = audit_fit_batch( array( $id ) );
		return is_wp_error( $ids ) ? $ids : audit_refresh_pages( $state, $ids );
	} );
}

/**
 * 普通保存和删除钩子只写一条队列记录，不开启、提交或回滚其他插件的事务。
 * run_id = 0 为保留的队列空间，报告编号从 1 开始。多次保存只保留一条记录。
 */
function audit_queue_page( int $id ) {
	global $wpdb;
	if ( $id < 0 || ! audit_initialized() ) {
		return true;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 每次保存必须换队列标识，以免旧批次误删新编辑。
	return $wpdb->replace( $wpdb->prefix . 'local_search_seo_audit_rows', array(
		'run_id' => 0, 'post_id' => $id, 'content_type' => 'pending', 'title' => '',
		'title_key' => wp_generate_uuid4(), 'missing' => 0, 'conflict' => '', 'checked' => time(),
	) );
}

/** 仅在独立的后台页面请求或“继续检查”操作中消费一批。 */
function audit_apply_pending() {
	$state = audit_state();
	if ( ! $state['pending'] ) { return $state; }
	// Opening an editor should not wait for unrelated imports or trigger a scan.
	if ( in_array( current_filter(), array( 'load-post.php', 'load-post-new.php' ), true ) ) {
		$id = absint( query_value( 'post' ) );
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) { return $state; }
		return audit_transaction( static function ( $locked ) use ( $id ) {
			return audit_drain_queue( $locked, $id );
		} );
	}
	return audit_transaction( __NAMESPACE__ . '\\audit_drain_queue' );
}

function audit_drain_queue( array $state, int $only = 0 ) {
	global $wpdb;
	$table = $wpdb->prefix . 'local_search_seo_audit_rows';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 在控制行锁内取得仍有效的待检查编号和版本标记。
	$batch = $wpdb->get_results( $wpdb->prepare(
		'SELECT post_id, title_key FROM %i WHERE run_id = 0 AND ( %d = 0 OR post_id = %d ) ORDER BY post_id LIMIT 8',
		$table, $only, $only
	), ARRAY_A );
	if ( $wpdb->last_error ) {
		return false;
	}
	if ( ! $batch ) {
		return true;
	}
	$ids = audit_fit_batch( array_map( 'intval', array_column( $batch, 'post_id' ) ) );
	if ( is_wp_error( $ids ) ) { return $ids; }
	$batch = array_slice( $batch, 0, count( $ids ) );
	if ( false === audit_refresh_pages( $state, $ids ) ) {
		return false;
	}
	foreach ( $batch as $marker ) {
		// 并发保存会换一个标记。只删除读取到的版本，把新变更留给下一批。
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 仅删除与读取时版本标记仍匹配的队列项。
		if ( false === $wpdb->delete( $table, array( 'run_id' => 0 ) + $marker ) ) {
			return false;
		}
	}
	return true;
}

/** 调用者持有本站控制行写锁；每批只重算一次进度。 */
function audit_refresh_pages( array $state, array $ids ) {
	global $wpdb;
	$runs = $state['snapshot'] ? array( $state['snapshot'] ) : array();
	if ( $state['run'] ) {
		$runs[] = $state['run'];
	}
	if ( ! $runs || ! $ids ) {
		return true;
	}
	_prime_post_caches( array_filter( $ids ), false, false );
	foreach ( $ids as $id ) {
		$row   = audit_page_record( $id );
		foreach ( $runs as $run ) {
			if ( ! audit_store_links( $run, $id, $row ) ) { return false; }
			if ( ! audit_write_row( $run, (int) $id, $row ) ) { return false; }
		}
	}
	$next = array( 'updated' => time() );
	if ( $state['run'] ) {
		// 扫描过程中仍允许发布、取消发布和删除。同步游标两端的候选数，
		// 新增文章进入本轮上界，稍后批次重写同一主键，不会重复计数。
		$next['upper_id'] = max( max( $ids ), $state['upper_id'] );
		$types = audit_content_types() ?: array( '' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 发布状态变更后一次重算已处理和总页数，避免进度漂移。
		$count = $wpdb->get_row( $wpdb->prepare(
			"SELECT COUNT(*) AS total, COUNT(CASE WHEN ID <= %d THEN 1 END) AS visited
			FROM {$wpdb->posts} WHERE post_status='publish' AND post_password='' AND post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ") AND ID <= %d", array_merge( array( $state['cursor_id'] ), $types, array( $next['upper_id'] ) )
		), ARRAY_A );
		if ( ! $count ) {
			return false;
		}
		$home = (int) ( 'posts' === get_option( 'show_on_front' ) );
		$next['total']     = (int) $count['total'] + $home;
		$next['processed'] = (int) $count['visited'] + $home;
	}
	return audit_write_progress( $next );
}

/** 单页编辑面板只读取自己的检查标记，不获取其他成员的标题或地址。 */
function audit_page_issues( int $id ): array {
	global $wpdb;
	if ( ! audit_initialized() || $id < 0 ) {
		return array();
	}
	$table = $wpdb->prefix . 'local_search_seo_audit_rows';
	$state = $wpdb->prefix . 'local_search_seo_audit_state';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 跨报告行比较同一快照的标题和描述，仅返回本页标记。
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT a.missing, a.conflict, a.findings, EXISTS (
		SELECT 1 FROM %i b WHERE b.run_id = a.run_id AND b.title_key = a.title_key
			AND b.post_id <> a.post_id AND b.title_key <> ''
		) AS is_duplicate, EXISTS (SELECT 1 FROM %i d WHERE d.run_id = a.run_id AND d.desc_key = a.desc_key AND d.post_id <> a.post_id AND a.desc_key <> '') AS shared_desc FROM %i a INNER JOIN %i s ON s.id = 1 AND s.snapshot = a.run_id
		WHERE a.post_id = %d", $table, $table, $table, $state, $id ), ARRAY_A );
	if ( ! $row ) {
		return array();
	}
	$issues = audit_issue_codes( (bool) $row['is_duplicate'], (bool) $row['missing'], '' !== $row['conflict'], (int) $row['findings'], ! empty( $row['shared_desc'] ) );
	$links = $wpdb->prefix . 'local_search_seo_links';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 从当前链接索引核对重点页缺失的正文入口。
	if ( $id && $wpdb->get_var( $wpdb->prepare(
		"SELECT w.source_id FROM %i w LEFT JOIN %i l
		ON l.run_id=w.run_id AND l.link_key=w.link_key AND l.wanted=0 AND l.source_id<>w.source_id
		WHERE w.wanted=1 AND w.source_id=%d AND w.run_id=(SELECT snapshot FROM %i WHERE id=1) AND w.run_id>=%d
		GROUP BY w.source_id HAVING COUNT(l.source_id)=0",
		$links, $links, $id, $state, (int) get_option( 'llq_links_first_report', 1 )
	) ) ) { $issues[] = 'no_incoming'; }
	return $issues;
}

function audit_issue_codes( bool $duplicate, bool $missing, bool $conflict, int $findings, bool $shared_desc ): array {
	$issues = array_keys( array_filter( compact( 'duplicate', 'missing', 'conflict' ) ) );
	foreach ( content_rules() as $code => $rule ) {
		if ( $findings & $rule[0] ) {
			$issues[] = $code;
		}
	}
	if ( $shared_desc ) {
		$issues[] = 'shared_desc';
	}
	return $issues;
}

/**
 * Always compute groups over the whole snapshot. Admin views can request
 * duplicate presence instead of an exact URL count, and keep selected clean
 * rows for public evidence without materializing every passing page.
 */
function audit_results( bool $include_passed = false, bool $tasks_only = false, bool $presence_only = false, array $also_include = array() ) {
	global $wpdb;
	if ( ! audit_state()['snapshot'] ) {
		return array();
	}
	// Keep zero (the posts homepage). Avoid unbounded IN lists on old reports.
	if ( count( $also_include ) > 512 ) { $include_passed = true; }
	$ids = $include_passed ? array() : array_values( array_unique( array_map( 'intval', $also_include ) ) );
	// Keep the prepared IN list nonempty without selecting the homepage when no IDs are requested.
	$bindings = $ids ?: array( 0 );
	$args = array( (int) $tasks_only, (int) get_option( 'llq_links_first_report', 1 ), (int) $include_passed, (int) ! empty( $ids ) );
	// A range on (run_id,wanted) rescans all body hashes per post on some MySQL plans.
	// The primary key starts with (run_id,source_id,wanted).
	// The index hint below is literal MySQL syntax; SQLite treats it as a comment.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 联表读取当前快照及未缓存的入链、标题与正文分组。
	$matches = $wpdb->get_results( $wpdb->prepare( "SELECT a.post_id,a.content_type,a.missing,a.conflict,a.findings,a.checked,
		CASE WHEN %d=1 THEN '' ELSE a.title END AS title, g.title_key AS duplicate_key, d.desc_key AS shared_desc, u.source_id AS no_incoming, copies.link_key AS body_group FROM {$wpdb->prefix}local_search_seo_audit_rows a
		INNER JOIN {$wpdb->prefix}local_search_seo_audit_state s ON s.snapshot = a.run_id AND s.id = 1
		LEFT JOIN (
			SELECT b.run_id, b.title_key FROM {$wpdb->prefix}local_search_seo_audit_rows b
			INNER JOIN {$wpdb->prefix}local_search_seo_audit_state latest ON latest.snapshot = b.run_id AND latest.id = 1
			WHERE b.title_key <> '' GROUP BY b.run_id, b.title_key HAVING COUNT(*) > 1
		) g ON g.run_id = a.run_id AND g.title_key = a.title_key
		LEFT JOIN (
			SELECT r.run_id, r.desc_key FROM {$wpdb->prefix}local_search_seo_audit_rows r
			INNER JOIN {$wpdb->prefix}local_search_seo_audit_state current_report ON current_report.snapshot = r.run_id AND current_report.id = 1
			WHERE r.desc_key <> '' GROUP BY r.run_id, r.desc_key HAVING COUNT(*) > 1
		) d ON d.run_id = a.run_id AND d.desc_key = a.desc_key " .
		"LEFT JOIN {$wpdb->prefix}local_search_seo_links body /*! FORCE INDEX (PRIMARY) */ ON body.run_id=a.run_id AND body.source_id=a.post_id AND body.wanted=2
		LEFT JOIN (
			SELECT l.run_id,l.link_key FROM {$wpdb->prefix}local_search_seo_links l INNER JOIN {$wpdb->prefix}local_search_seo_audit_state active ON active.id=1 AND active.snapshot=l.run_id
			WHERE l.wanted=2 GROUP BY l.run_id,l.link_key HAVING COUNT(*)>1
		) copies ON copies.run_id=body.run_id AND copies.link_key=body.link_key
		LEFT JOIN (
			SELECT w.source_id FROM {$wpdb->prefix}local_search_seo_links w LEFT JOIN {$wpdb->prefix}local_search_seo_links l
			ON l.run_id=w.run_id AND l.link_key=w.link_key AND l.wanted=0 AND l.source_id<>w.source_id
			WHERE w.wanted=1 AND w.run_id=(SELECT snapshot FROM {$wpdb->prefix}local_search_seo_audit_state WHERE id=1) AND w.run_id >= %d
			GROUP BY w.source_id HAVING COUNT(l.source_id)=0
		) u ON u.source_id=a.post_id
		WHERE %d = 1 OR copies.link_key IS NOT NULL OR u.source_id IS NOT NULL OR d.desc_key IS NOT NULL
			OR a.findings <> 0 OR a.missing = 1 OR a.conflict <> '' OR g.title_key IS NOT NULL
			OR ( %d = 1 AND a.post_id IN (" . implode( ',', array_fill( 0, count( $bindings ), '%d' ) ) . ") )
		ORDER BY a.post_id", array_merge( $args, $bindings ) ), ARRAY_A );
	if ( $wpdb->last_error ) {
		return audit_db_error();
	}
	$wpdb->flush();
	return audit_format_results( $matches, $include_passed, $tasks_only || $presence_only ? $matches : null, array_fill_keys( $ids, true ) );
}

/** 列表仅查询当前页。标题同组成员只用于判断是否存在不同网址。 */
function audit_format_results( array $matches, bool $include_passed, ?array $title_peers = null, array $keep = array() ): array {
	$results = array();
	$title_urls = array();
	foreach ( $title_peers ?? $matches as $row ) {
		if ( ! $row['duplicate_key'] || is_layout_type( $row['content_type'] ) ) { continue; }
		if ( null !== $title_peers && count( $title_urls[$row['duplicate_key']] ?? array() ) >= 2 ) { continue; }
		$url = $row['post_id'] ? get_permalink( (int) $row['post_id'] ) : home_url( '/' );
		$key = seo_title_url_key( (string) $url );
		if ( '' !== $key ) { $title_urls[$row['duplicate_key']][$key] = true; }
	}
	foreach ( $matches as $row ) {
		if ( is_layout_type( $row['content_type'] ) ) { continue; }
		$distinct = count( $title_urls[$row['duplicate_key'] ?? ''] ?? array() );
		$issues = audit_issue_codes( $distinct > 1, (bool) $row['missing'], '' !== $row['conflict'], (int) $row['findings'], ! empty( $row['shared_desc'] ) );
		if ( $row['body_group'] ) { $issues[] = 'same_body'; }
		if ( $row['no_incoming'] ) { $issues[] = 'no_incoming'; }
		$id = (int) $row['post_id'];
		if ( ! $include_passed && ! $issues && ! isset( $keep[ $id ] ) ) { continue; }
		$results[ $id ] = array(
			'id'      => $id,
			'type'    => $row['content_type'],
			'title'   => $row['title'],
			'issues'  => $issues,
			'group'   => $distinct > 1 ? (string) $row['duplicate_key'] : '',
			'title_urls' => $distinct,
			'reason'  => $row['conflict'],
			'checked' => (int) $row['checked'],
		);
		if ( $include_passed ) { $results[ $id ]['desc_group'] = (string) ( $row['shared_desc'] ?? '' ); }
	}
	return $results;
}
