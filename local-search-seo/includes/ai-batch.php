<?php
namespace LocalSearchSEO\AI;

use LocalSearchSEO as SEO;

defined( 'ABSPATH' ) || exit;

const BATCH_FIELDS = array( 'title' => '搜索标题', 'description' => '页面描述' );

function batch_allowed(): array {
	return operator_enabled( 'batch' ) ? array_intersect_key( BATCH_FIELDS, active_features() ) : array();
}

function enqueue_batch( string $assets ): void {
	if ( ! batch_allowed() ) { return; }
	wp_enqueue_style( 'llq-ai-batch', $assets . 'ai-batch.css', array( 'local-search-seo-brand' ), SEO\ASSET_VERSION );
	wp_enqueue_script( 'llq-ai-batch', $assets . 'ai-batch.js', array( 'local-search-seo-workspace' ), SEO\ASSET_VERSION, true );
}

/** Every control is unnamed and scoped to the existing selection. Never submit an excerpt with the template form. */
function render_batch(): void {
	if ( ! current_user_can( 'manage_options' ) || ! secure_admin() ) { return; }
	$allowed = batch_allowed();
	if ( ! $allowed ) {
		echo '<p class="description">需要逐页生成标题和描述？<a href="' . esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-ai' ) ) . '">设置 AI 批量优化</a></p>';
		return;
	}
	?>
	<details class="llq-panel llq-ai-batch" data-llq-ai-batch data-nonce="<?php echo esc_attr( wp_create_nonce( 'llq_ai_batch' ) ); ?>">
		<summary>AI 批量优化 <span data-status role="status"></span></summary>
		<noscript>请启用 JavaScript 后使用 AI 批量优化。</noscript>
		<div data-controls hidden>
			<div class="llq-actions">
				<?php foreach ( $allowed as $key => $name ) : ?>
					<label><input type="checkbox" checked data-task="<?php echo esc_attr( $key ); ?>"> <?php echo esc_html( $name ); ?></label>
				<?php endforeach; ?>
				<label><input type="checkbox" checked data-fill> 仅补未手填项</label>
				<button type="button" class="button" data-prepare disabled>预览发送内容</button>
			</div>
			<p class="description">先勾选上方页面，每批最多 20 页。预览只读取本站，确认后逐页请求模型。下方模板不参与本次操作。</p>
			<div data-review hidden>
				<div class="llq-ai-batch-line"><strong data-service></strong><span data-budget></span></div>
				<div data-items></div>
				<p class="description" data-guidance>逐页核对发送内容，移除敏感信息。离开本页后需重新选择。</p>
				<p role="status" class="llq-ai-batch-warn" data-duplicate hidden></p>
				<div class="llq-actions">
					<button type="button" class="button" data-run disabled>确认发送并分析</button>
					<button type="button" class="button" data-pause hidden>暂停</button>
					<button type="button" class="button button-primary" data-preview disabled>预览选中修改</button>
				</div>
			</div>
			<p data-feedback role="status" aria-live="polite"></p>
		</div>
	</details>
	<?php
}

function batch_source_signature( array $row ): string {
	return wp_hash( serialize( array( $row['post_title'], $row['post_excerpt'], $row['post_content'], $row['post_modified_gmt'] ) ) );
}

/** Called under the existing batch transaction, after the post row lock, only for new AI edits. */
function batch_source_current( int $id, array $row, bool $sqlite ): bool {
	global $wpdb;
	if ( ! isset( batch_allowed()[ $row['field'] ] ) || '' !== SEO\editor_output_route( $id, $row['field'] ) ) { return false; }
	$source = ( $sqlite
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Re-read locked content in the SQLite batch write transaction.
		? $wpdb->get_row( $wpdb->prepare( "SELECT post_title,post_excerpt,post_content,post_modified_gmt FROM {$wpdb->posts} WHERE ID=%d", $id ), ARRAY_A )
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Avoid cached pre-transaction post data.
		: $wpdb->get_row( $wpdb->prepare( "SELECT post_title,post_excerpt,post_content,post_modified_gmt FROM {$wpdb->posts} WHERE ID=%d FOR UPDATE", $id ), ARRAY_A ) );
	if ( $wpdb->last_error ) { throw new \RuntimeException(); }
	if ( ! $source || ! hash_equals( batch_source_signature( $source ), $row['ai_source'] ) ) { return false; }
	$key = SEO\meta_key( 'focus' );
	$focus = ( $sqlite
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A cached focus phrase may have changed after the preview.
		? $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s LIMIT 2", $id, $key ) )
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Check the current rows under lock, rejecting duplicate metadata.
		: $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s LIMIT 2 FOR UPDATE", $id, $key ) ) );
	if ( $wpdb->last_error ) { throw new \RuntimeException(); }
	return is_array( $focus ) && count( $focus ) <= 1
		&& hash_equals( wp_hash( (string) ( $focus[0] ?? '' ) ), $row['ai_focus'] ?? '' );
}

function batch_error( string $message ) {
	return new \WP_Error( 'batch', $message );
}

/** Snapshot held values locally. The model only gets the existing, reviewed five-field sample. */
function batch_review( int $id, array $requested, bool $fill ) {
	if ( $id < 1 ) { return batch_error( '请指定内容编号。' ); }
	$post = get_post( $id );
	if ( ! $post instanceof \WP_Post || ! can_analyze( $post ) || ! SEO\bulk_content_eligible( $id ) || SEO\is_homepage_id( $id ) ) {
		return batch_error( '仅支持有编辑权限的已发布公开内容。首页请单独设置。' );
	}
	$preview = analysis_preview( $post, settings(), 0, true );
	$fields = $held = $routes = array();
	foreach ( $requested as $field ) {
		$before = SEO\meta_value( $id, $field );
		if ( $fill && '' !== trim( SEO\text_override( $id, $field ) ) ) { continue; }
		$fields[] = $field;
		$routes[ $field ] = SEO\editor_output_route( $id, $field );
		$held[ $field ] = array( $before, SEO\meta_value( $id, $field . '_edit_stamp' ), $routes[ $field ], SEO\bulk_effective( $id, $field, $before ) );
	}
	if ( ! $fields ) { return batch_error( '所选字段均已手填，已跳过。' ); }
	$stamp = wp_hash( serialize( array( 'ai-batch-v1', $preview['stamp'], $held, $fill, get_permalink( $id ) ) ) );
	return array(
		'id' => $id, 'fields' => $fields, 'fill' => $fill, 'routes' => $routes,
		'stamp' => $stamp, 'sample' => $preview['sample'], 'analysis' => $preview['stamp'],
		'truncated' => $preview['truncated'], 'redacted' => $preview['redacted'],
		'parts' => $preview['parts'], 'source' => batch_source_signature( (array) $post ),
	);
}

function batch_plan( array $data, array $allowed ) {
	if ( ! is_array( $data['ids'] ?? null ) || ! $data['ids'] || count( $data['ids'] ) > 20 ) {
		return batch_error( '请选择 1 至 20 个页面。' );
	}
	$rows = array();
	foreach ( $data['ids'] as $id ) {
		if ( ! is_int( $id ) || $id < 1 || isset( $rows[ $id ] ) ) { return batch_error( '编号无效或重复，请重新勾选。' ); }
		$row = batch_review( $id, $allowed, $data['fill'] );
		if ( is_wp_error( $row ) ) {
			$rows[ $id ] = array( 'id' => $id, 'skip' => $row->get_error_message() );
		} else {
			unset( $row['analysis'], $row['source'] );
			$rows[ $id ] = $row;
		}
	}
	$cfg = settings();
	return array(
		'rows' => array_values( $rows ), 'base' => $cfg['base'], 'model' => $cfg['model'],
		'remaining' => max( 0, $cfg['daily_limit'] - usage_today()['calls'] ), 'max_tokens' => $cfg['output_tokens'] ?? SEO_TOKENS,
	);
}

function batch_match( array $data, array $keys ) {
	$id = $data['id'] ?? null;
	if ( ! is_int( $id ) || $id < 1 || ! is_string( $data['stamp'] ?? null ) ) { return batch_error( '请重新预览发送材料。' ); }
	$row = batch_review( $id, $keys, $data['fill'] );
	if ( is_wp_error( $row ) || ! hash_equals( $row['stamp'], $data['stamp'] ) ) {
		return batch_error( '页面、权限、配置或输出分工已变化，请重新预览。' );
	}
	return $row;
}

function batch_suggest( array $data, array $keys ) {
	if ( true !== ( $data['confirmed'] ?? false ) || ! is_string( $data['body'] ?? null ) ) { return batch_error( '请先确认发送材料。' ); }
	$row = batch_match( $data, $keys );
	if ( is_wp_error( $row ) ) { return $row; }
	$answer = analyze( get_post( $row['id'] ), array(
		'operation' => 'run', 'body' => $data['body'], 'features' => implode( ',', $row['fields'] ),
		'stamp' => $row['analysis'], 'confirmed' => 'yes', 'force' => '',
	), true );
	if ( is_wp_error( $answer ) ) { return $answer; }
	$time = time();
	$answer['receipt'] = $time . '.' . wp_hash( 'llq-ai-reviewed|' . $time . '|' . $row['stamp'] );
	return $answer;
}

/** The operator may edit suggestions, but may never expand the set of pages or fields actually analyzed. */
function batch_prepare_changes( array $data, array $keys ) {
	$rows = $data['rows'] ?? array();
	if ( ! is_array( $rows ) || ! $rows || count( $rows ) > 20 ) { return batch_error( '请选择本批需要写入的建议。' ); }
	$changes = $seen = $copies = array();
	foreach ( $rows as $item ) {
		if ( ! is_array( $item ) || empty( $item['values'] ) || ! is_array( $item['values'] ) ) { return batch_error( '所选建议无效。' ); }
		$item['fill'] = $data['fill'];
		$row = batch_match( $item, $keys );
		if ( is_wp_error( $row ) ) { return $row; }
		$id = $row['id'];
		$receipt = $item['receipt'] ?? null;
		if ( isset( $seen[ $id ] ) || ! is_string( $receipt ) || ! preg_match( '/^(\d{10})\.([a-f0-9]{32,128})$/D', $receipt, $m )
			|| $m[1] > time() || $m[1] < time() - 30 * MINUTE_IN_SECONDS || ! hash_equals( wp_hash( 'llq-ai-reviewed|' . $m[1] . '|' . $row['stamp'] ), $m[2] ) ) {
			return batch_error( '分析凭据已过期或重复，请重新核对。' );
		}
		$seen[ $id ] = true;
		foreach ( $item['values'] as $field => $raw ) {
			if ( ! in_array( $field, $row['fields'], true ) || $row['routes'][ $field ] || ! is_string( $raw ) ) {
				return batch_error( '所选字段未获授权或由其他组件负责。' );
			}
			$value = SEO\seo_plain_text( $raw );
			$max = 'title' === $field ? 100 : 250;
			if ( '' === $value || mb_strlen( $value ) > $max || wp_strip_all_tags( $raw ) !== trim( $raw ) || mask_text( $value ) !== $value ) {
				return batch_error( '#' . $id . ' 请核对内容是否为空、超长或含敏感信息。' );
			}
			$before = SEO\meta_value( $id, $field );
			$copy = SEO\seo_title_key( $value );
			if ( isset( $copies[ $field ][ $copy ] ) ) {
				return batch_error( sprintf( '#%1$d 和 #%2$d 的%3$s相同。请先区分文案，或只勾选一页。', $copies[ $field ][ $copy ], $id, BATCH_FIELDS[ $field ] ) );
			}
			$copies[ $field ][ $copy ] = $id;
			if ( $value === $before ) { continue; }
			$changes[] = array(
				'post' => $id, 'name' => get_post_field( 'post_title', $id, 'raw' ), 'field' => $field,
				'before' => $before, 'after' => $value, 'route' => '', 'edit_stamp' => SEO\meta_value( $id, $field . '_edit_stamp' ),
				'fill' => $data['fill'], 'was' => SEO\bulk_effective( $id, $field, $before ),
				'will' => SEO\bulk_effective( $id, $field, $value ), 'status' => 'preview',
				'ai_source' => $row['source'], 'ai_focus' => wp_hash( SEO\meta_value( $id, 'focus' ) ), 'source_url' => get_permalink( $id ),
			);
		}
	}
	if ( ! $changes ) { return batch_error( '所选字段没有变化。' ); }
	$token = wp_generate_uuid4();
	if ( ! set_transient( SEO\bulk_preview_key( $token ), $changes, 30 * MINUTE_IN_SECONDS ) ) { return SEO\maintenance_error(); }
	return array( 'url' => SEO\maintenance_url( 'bulk', array( 'preview' => $token ) ) );
}

function batch_process( array $data ) {
	$allowed = batch_allowed();
	$keys = $data['keys'] ?? array();
	if ( ! $allowed || ! is_string( $data['stage'] ?? null ) || ! is_array( $keys ) || ! $keys || count( $keys ) > 2 || ! is_bool( $data['fill'] ?? null )
		|| array_filter( $keys, 'is_string' ) !== $keys || array_values( array_intersect( array_keys( $allowed ), $keys ) ) !== $keys ) {
		return batch_error( '请核对 AI 批量开关、标题或描述的授权。' );
	}
	switch ( $data['stage'] ?? '' ) {
		case 'plan': return batch_plan( $data, $keys );
		case 'run': return batch_suggest( $data, $keys );
		case 'preview': return batch_prepare_changes( $data, $keys );
		default: return batch_error( '无效操作。' );
	}
}

function batch_ajax(): void {
	if ( 'POST' !== SEO\request_http_method() || ! current_user_can( 'manage_options' ) || ! secure_admin() || ! check_ajax_referer( 'llq_ai_batch', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => '需要站点管理权限并刷新登录会话。' ), 403 );
	}
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate the bounded JSON structure and each typed field before use. Preserve reviewed punctuation.
	$json = wp_unslash( $_POST['payload'] ?? '' );
	$data = is_string( $json ) && strlen( $json ) <= 131072 ? json_decode( $json, true, 7 ) : null;
	if ( ! is_array( $data ) ) { wp_send_json_error( array( 'message' => '批量请求格式或长度无效。' ), 400 ); }
	$result = batch_process( $data );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message(), 'code' => $result->get_error_code(), 'remaining' => max( 0, settings()['daily_limit'] - usage_today()['calls'] ) ), 409 );
	}
	wp_send_json_success( $result );
}
