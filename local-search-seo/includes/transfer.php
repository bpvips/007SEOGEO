<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function transfer_fields(): array {
	return tdk_labels() + migration_labels() + array( 'focus' => '核心目标词', 'related' => '相关目标词', 'intent' => '读者意图' );
}

function transfer_error( string $reason ): \WP_Error {
	return new \WP_Error( 'transfer', $reason );
}

function render_transfer(): void {
	echo '<section class="llq-panel"><h2>本站备份与恢复</h2><p>每份最多 20 条。按内容编号和永久链接核对，仅处理本站公开内容。不会导出正文、密钥或私人资料。</p>';
	maintenance_form( 'export_json' );
	echo '<p><label>导出范围 <select name="kind"><option value="seo">标题、描述、关键词、Canonical、索引意图与目标词</option><option value="routes">网址规则</option></select></label></p>';
	echo '<label>批次页码 <input type="number" min="1" max="100000" name="part" value="1"></label> <button class="button">下载 JSON</button></form></section>';
	echo '<section class="llq-panel"><h2>导入预览</h2><p>导入本站导出的 JSON，最多 1 MiB。网址规则仅新增；内容默认仅补空，自动生成值不写入备份。</p>';
	echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'llq_maintenance_import_json', '_llq_nonce', false );
	echo '<input type="hidden" name="action" value="llq_maintenance"><input type="hidden" name="command" value="import_json">';
	echo '<p><label>备份文件 <input type="file" name="backup" accept=".json,application/json"></label></p><details><summary>或粘贴 JSON</summary><textarea aria-label="备份内容" name="json" class="widefat" rows="6"></textarea></details>';
	echo '<p><label><input type="checkbox" name="replace" value="1"> 按文件覆盖所列内容字段，包含空值和索引设置</label></p>';
	echo '<button class="button button-primary">预览导入</button></form></section>';
}

function transfer_export( array $request ) {
	global $wpdb;
	$kind = maintenance_input( $request, 'kind' );
	$part = (int) maintenance_input( $request, 'part' );
	if ( $part < 1 || $part > 100000 ) { return transfer_error( '请核对页码。' ); }
	$rows = array();
	if ( 'seo' === $kind ) {
		$types = audit_content_types();
		if ( ! $types ) { return transfer_error( '没有可导出的内容类型。' ); }
		$ids = get_posts( array( 'post_type' => $types, 'post_status' => 'publish', 'has_password' => false, 'fields' => 'ids',
			'numberposts' => 20, 'offset' => ( $part - 1 ) * 20, 'orderby' => 'ID', 'order' => 'ASC' ) );
		foreach ( $ids as $id ) {
			if ( ! bulk_eligible( $id ) ) { continue; }
			$values = array();
			foreach ( transfer_fields() as $field => $label ) { $values[$field] = meta_value( $id, $field ); }
			$rows[] = array( 'id' => $id, 'url' => get_permalink( $id ), 'values' => $values );
		}
	} elseif ( 'routes' === $kind ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 导出当前自有规则分段，须反映最近的停用和撤回操作。
		$data = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}llq_seo_routes ORDER BY path_key LIMIT 20 OFFSET %d", ( $part - 1 ) * 20 ), ARRAY_A );
		foreach ( $data as $rule ) {
			$rows[] = array( 'path' => $rule['path'], 'code' => (int) $rule['http_code'], 'target' => (int) $rule['target'], 'active' => route_is_active( $rule ) );
		}
	} else { return transfer_error( '未知的导出类型。' ); }
	if ( ! $rows ) { return transfer_error( '这一页没有可导出的记录。' ); }
	$payload = array( 'format' => 'llq-1', 'site' => home_url( '/' ), 'kind' => $kind, 'rows' => $rows );
	$flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
	$json = wp_json_encode( $payload, $flags );
	if ( ! $json || strlen( $json ) > 1048576 ) { return transfer_error( '数据超过单批上限，请检查过长字段。' ); }
	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Content-Disposition: attachment; filename="llq-' . $kind . '-' . $part . '.json"' );
	wp_send_json( $payload, 200, $flags );
}

function transfer_preview( array $request, ?array $file ) {
	$raw = maintenance_input( $request, 'json' );
	if ( $file && UPLOAD_ERR_NO_FILE !== $file['error'] ) {
		if ( $raw || UPLOAD_ERR_OK !== $file['error'] || $file['size'] > 1048576 || ! is_uploaded_file( $file['tmp_name'] ) ) { return transfer_error( '请仅选择一份有效的备份文件。' ); }
		$raw = file_get_contents( $file['tmp_name'], false, null, 0, 1048577 );
	}
	if ( ! $raw || strlen( $raw ) > 1048576 ) { return transfer_error( '请提供不超过 1 MiB 的 JSON。' ); }
	$data = json_decode( $raw, true, 8 );
	if ( ! is_array( $data ) || 'llq-1' !== ( $data['format'] ?? '' ) || home_url( '/' ) !== ( $data['site'] ?? '' )
		|| ! in_array( $data['kind'] ?? '', array( 'routes', 'seo' ), true ) || empty( $data['rows'] ) || ! is_array( $data['rows'] ) || count( $data['rows'] ) > 20 ) {
		return transfer_error( '请使用本站导出的备份，每批 1–20 条。' );
	}
	return transfer_plan( $data, '1' !== maintenance_input( $request, 'replace' ) );
}

function transfer_plan( array $data, bool $fill ) {
	$changes = $seen = array();
	foreach ( $data['rows'] as $item ) {
		if ( ! is_array( $item ) ) { return transfer_error( '记录无效。' ); }
		if ( 'routes' === $data['kind'] ) {
			if ( ! is_string( $item['path'] ?? null ) || ! is_int( $item['target'] ?? null ) || $item['target'] < 0 ||
				! is_bool( $item['active'] ?? null ) || ! is_int( $item['code'] ?? null ) || ( 410 === $item['code'] && $item['target'] ) ) { return transfer_error( '规则格式不正确。' ); }
			$plan = route_create( $item['path'], $item['target'] ? (string) $item['target'] : '首页', null, $item['code'], true, $item['active'] );
			if ( is_wp_error( $plan ) ) { return $plan; }
			if ( isset( $seen[$plan['path_key']] ) ) { return transfer_error( '同一旧路径只能出现一次。' ); }
			$seen[$plan['path_key']] = true;
			$changes[] = array( 'field' => 'route', 'post' => 0, 'name' => $plan['path'], 'plan' => $plan, 'status' => 'preview',
				'after' => 410 === $item['code'] ? '永久移除' : route_destination( $item['target'] ) );
			continue;
		}
		$id = $item['id'] ?? null;
		if ( ! is_int( $id ) || $id <= 0 || isset( $seen[$id] ) || ! bulk_eligible( $id ) || ( $item['url'] ?? '' ) !== get_permalink( $id )
			|| empty( $item['values'] ) || ! is_array( $item['values'] ) || array_diff_key( $item['values'], transfer_fields() ) ) {
			return transfer_error( '内容编号、网址或字段不匹配，请重新导出核对。' );
		}
		$seen[$id] = true;
		foreach ( $item['values'] as $field => $value ) {
			if ( ! is_string( $value ) || strlen( $value ) > 16384 ) { return transfer_error( '字段格式或长度无效。' ); }
			$after = seo_plain_text( $value );
			if ( 'keywords' === $field ) { $after = tdk_keywords( $value ); }
			if ( 'related' === $field ) { $after = implode( ', ', topic_related( $value ) ); }
			if ( 'canonical' === $field ) { $after = canonical_input( $value ); }
			if ( ( '' !== $value && '' === $after ) || ( 'noindex' === $field && ! in_array( $value, array( '1', '' ), true ) )
				|| ( 'intent' === $field && '' !== $value && ! isset( topic_intents()[$value] ) ) ) { return transfer_error( '请核对规范网址、读者意图或索引设置。' ); }
			$before = meta_value( $id, $field );
			if ( $before === $after || ( $fill && ( '' !== $before || ( in_array( $field, array( 'title','description','keywords' ), true ) && '' !== text_override( $id, $field ) ) ) ) ) { continue; }
			$changes[] = array( 'field' => $field, 'post' => $id, 'name' => get_the_title( $id ), 'source_url' => $item['url'],
				'before' => $before, 'after' => $after, 'was' => bulk_effective( $id, $field, $before ), 'will' => bulk_effective( $id, $field, $after ),
				'route' => editor_output_route( $id, $field ), 'edit_stamp' => meta_value( $id, $field . '_edit_stamp' ), 'fill' => $fill, 'status' => 'preview' );
		}
	}
	if ( ! $changes ) { return transfer_error( '没有可写入的变动。已填写字段默认保留。' ); }
	$ticket = wp_generate_uuid4();
	return set_transient( bulk_preview_key( $ticket ), $changes, 30 * MINUTE_IN_SECONDS ) ? $ticket : maintenance_error();
}

function transfer_route_write( array $row, bool $undo ): bool {
	global $wpdb;
	$table = $wpdb->prefix . 'llq_seo_routes';
	$plan = $row['plan'];
	if ( $undo ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 按导入时的完整行条件撤回，后续修改过的规则不会被删除。
		$ok = $wpdb->delete( $table, $plan );
	} else {
		$target = (int) $plan['target'];
		if ( 410 !== (int) $plan['http_code'] && route_destination( $target ) !== $row['after'] ) { return false; }
		$verify = route_create( $plan['path'], $target ? (string) $target : '首页', null, $plan['http_code'], true, route_is_active( $plan ) );
		if ( is_wp_error( $verify ) ) { return false; }
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- 事务内依靠自有规则表唯一键阻止重复导入。
		$ok = $wpdb->insert( $table, $plan );
	}
	if ( false === $ok ) { throw new \RuntimeException(); }
	return 1 === $ok;
}
