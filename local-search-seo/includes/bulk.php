<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/image-bulk.php';

function tdk_labels(): array {
	return array( 'title' => '搜索标题', 'description' => '描述', 'keywords' => '关键词' );
}

/** 条件在数据库分页前执行。继承首页手填值的静态首页按已填写处理。 */
function tdk_missing_where( $where, $query ) {
	global $wpdb;
	$filter = $query->get( 'llq_missing' );
	$fields = array_keys( tdk_labels() );
	if ( ! in_array( $filter, array_merge( $fields, array( 'any', 'all', 'td' ) ), true ) ) { return $where; }
	if ( 'td' === $filter || 'any' === $filter ) { $fields = array( 'title', 'description' ); }
	elseif ( in_array( $filter, $fields, true ) ) { $fields = array( $filter ); }
	$home = home_options();
	$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
	$parts = array();
	foreach ( $fields as $field ) {
		$empty = $wpdb->prepare( "NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id={$wpdb->posts}.ID AND m.meta_key=%s AND TRIM(m.meta_value)<>'')", meta_key( $field ) );
		if ( $front && '' !== trim( $home[ $field ] ) ) { $empty .= $wpdb->prepare( " AND {$wpdb->posts}.ID<>%d", $front ); }
		$parts[] = '(' . $empty . ')';
	}
	return $where . ' AND (' . implode( 'any' === $filter ? ' OR ' : ' AND ', $parts ) . ')';
}

function bulk_eligible( int $id ): bool {
	return current_user_can( 'edit_post', $id ) && route_public_post( $id );
}

/** 在内存中预览覆盖或清空的效果。返回与编辑器相同的标题、描述。 */
function bulk_effective( int $id, string $field, string $value ): string {
	if ( in_array( $field, array( 'focus', 'related' ), true ) ) { return $value; }
	if ( 'intent' === $field ) { return topic_intents()[$value] ?? ''; }
	if ( 'canonical' === $field ) { return $value ?: (string) get_permalink( $id ); }
	if ( 'noindex' === $field ) { return '1' === $value ? 'noindex · 禁止索引' : '跟随全站设置'; }
	$override = static function ( $prior, $object, $key, $single ) use ( $id, $field, $value ) {
		return $id === (int) $object && meta_key( $field ) === $key ? ( $single ? $value : array( $value ) ) : $prior;
	};
	add_filter( 'get_post_metadata', $override, 99, 4 );
	try {
		if ( 'keywords' === $field ) { return text_override( $id, 'keywords' ); }
		return 'title' === $field ? resolve_title( $id ) : resolve_description( $id );
	} finally {
		remove_filter( 'get_post_metadata', $override, 99 );
	}
}

function bulk_preview( array $raw_ids, array $input ) {
	$ids = array_unique( array_map( 'absint', array_filter( $raw_ids, 'is_scalar' ) ) );
	if ( ! $ids || count( $ids ) > 20 ) { return new \WP_Error( 'selection', '请选择本页的 1 至 20 条内容。' ); }
	sort( $ids, SORT_NUMERIC );
	$changes = array();
	foreach ( $ids as $id ) {
		if ( ! bulk_eligible( $id ) ) { return new \WP_Error( 'selection', '部分内容已不可编辑，请重新选择。' ); }
		$tokens = array(
			'{页面标题}' => get_post_field( 'post_title', $id, 'raw' ), '{站点名称}' => get_option( 'blogname' ),
			'{当前搜索标题}' => resolve_title( $id ), '{当前描述}' => resolve_description( $id ),
		);
		$tokens['{目标词}'] = meta_value( $id, 'focus' );
		foreach ( array( 'title', 'description', 'keywords' ) as $field ) {
			$mode = $input[ $field . '_mode' ] ?? 'keep';
			if ( 'keep' === $mode ) { continue; }
			if ( ! in_array( $mode, array( 'set', 'fill', 'clear' ), true ) ) { return new \WP_Error( 'mode', '请选择有效的修改方式。' ); }
			if ( 'fill' === $mode && '' !== trim( text_override( $id, $field ) ) ) { continue; }
			$template = $input[ $field ] ?? '';
			if ( ! is_string( $template ) ) { return new \WP_Error( 'template', '请输入有效文本。' ); }
			$value = 'clear' === $mode ? '' : strtr( $template, $tokens );
			$after = 'keywords' === $field ? tdk_keywords( $value ) : seo_plain_text( $value );
			if ( 'fill' === $mode && '' === $after && '' !== trim( $template ) ) { continue; }
			if ( 'clear' !== $mode && '' === $after ) { return new \WP_Error( 'empty', '填写内容后再预览；恢复默认值请明确选择“清空覆盖”。' ); }
			$before = meta_value( $id, $field );
			if ( $before === $after ) { continue; }
			$changes[] = array( 'post' => $id, 'name' => $tokens['{页面标题}'], 'field' => $field, 'before' => $before, 'after' => $after,
				'route' => editor_output_route( $id, $field ), 'edit_stamp' => meta_value( $id, $field . '_edit_stamp' ), 'fill' => 'fill' === $mode,
				'was' => bulk_effective( $id, $field, $before ), 'will' => bulk_effective( $id, $field, $after ), 'status' => 'preview' );
		}
	}
	if ( ! $changes ) { return new \WP_Error( 'empty', '所选字段没有变化。' ); }
	$token = wp_generate_uuid4();
	if ( ! set_transient( bulk_preview_key( $token ), $changes, 30 * MINUTE_IN_SECONDS ) ) { return maintenance_error(); }
	return $token;
}

function bulk_preview_key( string $token ): string {
	// Older pending previews may contain truncated specifications. Applied batches use their original IDs.
	return 'llq_preview_v2_' . get_current_user_id() . '_' . $token;
}

function bulk_history( string $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}llq_seo_batches WHERE id=%s", $id ), ARRAY_A );
}

/** 在独立管理员请求中，将快照与元数据一起提交。重试同一批次不会再次执行。 */
function bulk_execute( string $id, bool $undo ) {
	global $wpdb;
	if ( ! wp_is_uuid( $id, 4 ) ) { return new \WP_Error( 'id', '无效的批次编号。' ); }
	$table = $wpdb->prefix . 'llq_seo_batches';
	$preview = $undo ? null : get_transient( bulk_preview_key( $id ) );
	if ( ! $undo && ! $preview && ! bulk_history( $id ) ) { return new \WP_Error( 'expired', '预览已过期，请重新预览。' ); }
	$sqlite = ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ) || ( defined( 'DATABASE_TYPE' ) && 'sqlite' === DATABASE_TYPE );
	if ( ! $sqlite ) {
		foreach ( array( $wpdb->posts, $wpdb->postmeta, $table, $wpdb->prefix . 'llq_seo_routes' ) as $required ) {
			$engine = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS WHERE Name=%s', $required ), ARRAY_A );
			if ( ! in_array( strtolower( $engine['Engine'] ?? '' ), array( 'innodb', 'xtradb' ), true ) ) {
				return new \WP_Error( 'engine', '此站点的文章、元数据或批次表未确认支持事务，无法保证批量修改与撤回同时保存。' );
			}
		}
	}
	if ( false === $wpdb->query( 'START TRANSACTION' ) ) { return maintenance_error(); }
	$touched = $attempted = array();
	try {
		if ( ! $undo && $preview ) {
			$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (id,actor,created,payload) VALUES (%s,%d,%d,%s)", $id, get_current_user_id(), time(), '[]' ) );
			if ( false === $inserted ) { throw new \RuntimeException(); }
		} else { $inserted = 0; }
		// 重复提交等待首个事务完成后直接读取已提交的批次，不把共享锁升级为写锁。
		if ( ! $undo && ! $inserted ) {
			$wpdb->query( 'ROLLBACK' );
			return bulk_history( $id ) ? true : maintenance_error();
		}
		if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET id=id WHERE id=%s", $id ) ) ) { throw new \RuntimeException(); }
		$record = bulk_history( $id );
		if ( ! $record ) { $wpdb->query( 'ROLLBACK' ); return new \WP_Error( 'missing', '找不到该批次。' ); }
		if ( $undo && $record['undone'] ) {
			$wpdb->query( 'ROLLBACK' );
			return true;
		}
		$rows = $undo ? json_decode( $record['payload'], true ) : $preview;
		if ( ! is_array( $rows ) || ! $rows ) { throw new \RuntimeException(); }
		foreach ( $rows as &$row ) {
			if ( $undo && 'applied' !== $row['status'] ) { continue; }
			$post = $row['post'];
			$field = $row['field'];
			if ( 'route' === $field ) {
				$row['status'] = transfer_route_write( $row, $undo ) ? ( $undo ? 'reverted' : 'applied' ) : ( $undo ? 'undo_conflict' : 'conflict' );
				continue;
			}
			if ( in_array( $field, array( 'image_alt', 'internal_link' ), true ) ) {
				$attempted[$post] = true;
				$row['status'] = $undo ? 'undo_conflict' : 'conflict';
				if ( image_bulk_write( $row, $undo, $sqlite ) ) {
					$touched[$post] = true;
					$row['status'] = $undo ? 'reverted' : 'applied';
				}
				continue;
			}
			$key = meta_key( $field );
			$expected = $undo ? $row['after'] : $row['before'];
			$wanted = $undo ? $row['before'] : $row['after'];
			$row['status'] = $undo ? 'undo_conflict' : 'conflict';
			if ( ! bulk_eligible( $post ) ) { continue; }
			if ( ! $undo && isset( $row['focus_stamp'] ) && $row['focus_stamp'] !== focus_stamp( get_post( $post ) ) ) { continue; }
			if ( ! $undo && isset( $row['source_url'] ) && get_permalink( $post ) !== $row['source_url'] ) { continue; }
			if ( ! $undo && ( $row['route'] ?? null ) !== editor_output_route( $post, $field ) ) {
				$row['status'] = 'route_changed';
				continue;
			}
			if ( ! $undo && ! empty( $row['fill'] ) && in_array( $field, array( 'title', 'description', 'keywords' ), true ) && '' !== trim( text_override( $post, $field ) ) ) { continue; }
			// MySQL 使用加锁的当前读；SQLite 已通过上方的批次写入获取写锁。
			$content = ( $sqlite
				? $wpdb->get_row( $wpdb->prepare( "SELECT post_status,post_password,post_type FROM {$wpdb->posts} WHERE ID=%d", $post ), ARRAY_A )
				: $wpdb->get_row( $wpdb->prepare( "SELECT post_status,post_password,post_type FROM {$wpdb->posts} WHERE ID=%d FOR UPDATE", $post ), ARRAY_A ) );
			if ( $wpdb->last_error ) { throw new \RuntimeException(); }
			if ( ! $content || 'publish' !== $content['post_status'] || '' !== $content['post_password'] || ! in_array( $content['post_type'], managed_post_types(), true ) ) { continue; }
			if ( ! $undo && ! empty( $row['vendor'] ) ) {
				if ( is_layout_type( $content['post_type'] ) || ( in_array( $field, array( 'title', 'description' ), true ) && '' !== text_override( $post, $field ) ) ) { continue; }
				$originals = ( $sqlite
					? $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s", $post, $row['origin'] ) )
					: $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s FOR UPDATE", $post, $row['origin'] ) ) );
				if ( $wpdb->last_error ) { throw new \RuntimeException(); }
				if ( count( $originals ) !== 1 || ! hash_equals( $row['signature'], hash( 'sha256', (string) $originals[0] ) ) ) { continue; }
			}
			$stored = ( $sqlite
				? $wpdb->get_results( $wpdb->prepare( "SELECT meta_id,meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s", $post, $key ), ARRAY_A )
				: $wpdb->get_results( $wpdb->prepare( "SELECT meta_id,meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s FOR UPDATE", $post, $key ), ARRAY_A ) );
			if ( $wpdb->last_error ) { throw new \RuntimeException(); }
			if ( count( $stored ) > 1 || ( $stored[0]['meta_value'] ?? '' ) !== $expected ) { continue; }
			$stamp_key = $key . '_edit_stamp';
			$stamp = ( $sqlite
				? $wpdb->get_row( $wpdb->prepare( "SELECT meta_id,meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s", $post, $stamp_key ), ARRAY_A )
				: $wpdb->get_row( $wpdb->prepare( "SELECT meta_id,meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s FOR UPDATE", $post, $stamp_key ), ARRAY_A ) );
			if ( $wpdb->last_error ) { throw new \RuntimeException(); }
			$expected_stamp = $undo ? ( $row['undo_stamp'] ?? $row['edit_stamp'] ?? '' ) : ( $row['edit_stamp'] ?? '' );
			if ( (string) ( $stamp['meta_value'] ?? '' ) !== $expected_stamp ) { continue; }
			if ( ! $undo && ( bulk_effective( $post, $field, $expected ) !== $row['was'] || bulk_effective( $post, $field, $wanted ) !== $row['will'] ) ) { continue; }
			if ( ! $stored ) {
				$ok = $wpdb->insert( $wpdb->postmeta, array( 'post_id' => $post, 'meta_key' => $key, 'meta_value' => $wanted ) );
			} elseif ( '' === $wanted ) {
				$ok = $wpdb->delete( $wpdb->postmeta, array( 'meta_id' => $stored[0]['meta_id'], 'meta_value' => $expected ) );
			} else {
				$ok = $wpdb->update( $wpdb->postmeta, array( 'meta_value' => $wanted ), array( 'meta_id' => $stored[0]['meta_id'], 'meta_value' => $expected ) );
			}
			if ( false === $ok ) { throw new \RuntimeException(); }
			if ( $ok ) {
				$next_stamp = wp_generate_uuid4();
				$stamped = $stamp ? $wpdb->update( $wpdb->postmeta, array( 'meta_value' => $next_stamp ), array( 'meta_id' => $stamp['meta_id'] ) )
					: $wpdb->insert( $wpdb->postmeta, array( 'post_id' => $post, 'meta_key' => $stamp_key, 'meta_value' => $next_stamp ) );
				if ( 1 !== $stamped ) { throw new \RuntimeException(); }
				if ( ! $undo ) { $row['undo_stamp'] = $next_stamp; }
				$touched[ $post ] = true;
				$row['status'] = $undo ? 'reverted' : 'applied';
			}
		}
		unset( $row );
		foreach ( array_keys( $touched ) as $post ) {
			if ( false === audit_queue_page( $post ) ) { throw new \RuntimeException(); }
		}
		$payload = wp_json_encode( $rows, JSON_UNESCAPED_UNICODE );
		if ( false === $payload || false === $wpdb->update( $table, array( 'payload' => $payload, 'undone' => $undo ? time() : 0 ), array( 'id' => $id ) )
			|| false === $wpdb->query( 'COMMIT' ) ) { throw new \RuntimeException(); }
	} catch ( \Throwable $error ) {
		$wpdb->query( 'ROLLBACK' );
		foreach ( array_keys( $attempted ) as $post ) { clean_post_cache( $post ); }
		return maintenance_error();
	}
	foreach ( array_keys( $touched ) as $post ) { clean_post_cache( $post ); }
	if ( ! $undo ) { delete_transient( bulk_preview_key( $id ) ); }
	return true;
}
