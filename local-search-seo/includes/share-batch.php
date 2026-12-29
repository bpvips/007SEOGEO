<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function render_share_batch( array $items = array() ): void {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$recent = array_keys( share_group_items( $items ) );
	?>
	<details id="llq-share-batch" class="llq-panel llq-share-batch" data-llq-share-batch data-nonce="<?php echo esc_attr( wp_create_nonce( 'llq_share_batch' ) ); ?>">
		<summary>批量检查分享标签</summary>
		<p>逐页匿名检查 Open Graph 和 X Card，最多 30 页。检查不修改设置。预览 30 分钟内有效，仅补勾选的整组缺失标签。</p>
		<noscript>请启用 JavaScript 或使用上方复检。</noscript>
		<div data-controls hidden>
			<label>内容编号（空格、逗号或换行分隔，首页填 0）
				<textarea rows="2" class="large-text" data-ids maxlength="1024" placeholder="12, 34, 56"></textarea>
			</label>
			<div class="llq-batch-actions">
				<?php if ( $recent ) : ?>
					<button type="button" class="button" data-recent="<?php echo esc_attr( implode( ', ', $recent ) ); ?>">填入最近复检的 <?php echo count( $recent ); ?> 页</button>
				<?php endif; ?>
				<button type="button" class="button button-primary" data-start>检查并预览</button>
				<button type="button" class="button" data-run hidden>继续</button>
				<button type="button" class="button" data-refresh>读取进度</button>
			</div>
			<p role="status" data-status></p>
			<div data-preview hidden>
				<div class="llq-batch-actions">
					<label><input type="checkbox" data-all> 全选可开启的标签组</label>
					<button type="button" class="button button-primary" data-apply disabled>确认开启所选并复检</button>
				</div>
			</div>
			<div data-rows></div>
			<div data-history></div>
		</div>
	</details>
	<?php
}

function share_batch_ids( string $raw ): array {
	if ( '' === $raw || strlen( $raw ) > 1024 ) { return array(); }
	$tokens = preg_split( '/[\s,，]+/u', $raw, -1, PREG_SPLIT_NO_EMPTY );
	if ( ! $tokens || count( $tokens ) > 30 ) { return array(); }
	$ids = array();
	foreach ( $tokens as $token ) {
		if ( ! ctype_digit( $token ) || (string) (int) $token !== $token ) { return array(); }
		$id = (int) $token;
		if ( ! $id && 'page' === get_option( 'show_on_front' ) ) {
			$id = (int) get_option( 'page_on_front' );
			if ( ! $id ) { return array(); }
		}
		$ids[$id] = $id;
	}
	return array_values( $ids );
}

function share_batch_allowed( int $id ): bool {
	return $id ? bulk_eligible( $id ) && ! is_layout_type( get_post_type( $id ) ) : 'posts' === get_option( 'show_on_front' );
}

function share_batch_history_key(): string {
	return '_llq_share_history_' . get_current_blog_id();
}

function share_batch_history(): array {
	$history = get_user_meta( get_current_user_id(), share_batch_history_key(), true );
	return is_array( $history ) ? $history : array();
}

// Always compare the exact stored array. Normalization would drop numeric keys on some old grants.
function share_batch_raw( int $id ) {
	$value = $id ? get_post_meta( $id, meta_key( 'cards' ), true ) : get_option( 'llq_home_cards', array() );
	return '' === $value ? array() : $value;
}

function share_batch_guard( int $id, array $raw ): string {
	return wp_hash( serialize( array(
		$id, $raw, seo_card_environment(), social_preferences(), social_profile( $id ), seo_card_values( $id ),
		$id ? get_permalink( $id ) : home_url( '/' ),
	) ) );
}

/** Get only the public fields needed by a single row. Never overwrite the inspection workbench. */
function share_batch_public( int $id ): array {
	$url = $id ? get_permalink( $id ) : home_url( '/' );
	if ( ! $url ) { return array(); }
	$response = inspection_fetch( $url, microtime( true ) + 4 );
	if ( empty( $response['body'] ) || array( $url ) !== $response['chain'] ) { return array(); }
	list( $fields ) = inspection_parse( $response['body'], $response['headers'], $url, $dom );
	if ( ! $dom || ! $fields ) { return array(); }
	return array(
		'fields' => $fields, 'chain' => array( $url ), 'status' => $response['status'],
		'observed_html' => true, 'standard' => true, 'time' => time(), 'id' => $id,
	);
}

function share_batch_preview( int $id ): array {
	if ( output_seo_provider() || ( 'local' !== social_route( 'og', $id ) && 'local' !== social_route( 'x', $id ) ) ) {
		return array( 'message' => '分享输出已让权或分工未确认，已跳过。' );
	}
	$raw = share_batch_raw( $id );
	if ( ! is_array( $raw ) || (bool) $raw !== (bool) seo_card_settings( $id ) || strlen( serialize( $raw ) ) > 4096 ) {
		return array( 'message' => '现有分享设置异常，请单独核对。' );
	}
	$visible = share_batch_public( $id );
	if ( ! $visible ) { return array( 'message' => '无法读取标准公开页面，请核对网址、跳转和网络。' ); }
	$review = share_review( $id, $visible );
	if ( ! $review['values'] ) { return array( 'message' => $review['message'] ); }
	if ( strlen( serialize( $review['values'] ) ) > 16384 ) {
		return array( 'message' => '标签内容过长，请在单页复检中核对。' );
	}
	return $review + array( 'guard' => share_batch_preview_guard( $id, $raw ) );
}

// The rollback digest must remain compatible with batches recorded before 1.17.
function share_batch_preview_guard( int $id, array $raw ): string {
	return wp_hash( serialize( array( share_batch_guard( $id, $raw ), share_sources( $id ) ) ) );
}

/** Journal the exact rollback data before changing the grant; make retries identifiable. */
function share_batch_apply( int $id, array $row, string $batch ): string {
	$before = share_batch_raw( $id );
	if ( output_seo_provider() || ! is_array( $before ) || share_batch_preview_guard( $id, $before ) !== $row['guard'] ) {
		return '内容、分享资料或分工已变化，未修改。';
	}
	$wanted = $row['values'];
	$live = share_review( $id, share_batch_public( $id ) )['values'];
	if ( ! $wanted || $wanted !== array_intersect_key( $live, $wanted ) || $before !== share_batch_raw( $id ) || share_batch_preview_guard( $id, $before ) !== $row['guard'] ) {
		return '最新渲染、规范地址或标签已变化，未修改。';
	}
	$after = share_grant( $id, array_keys( $wanted ), seo_card_settings( $id ) );
	$after['batch'] = $batch;
	$history = share_batch_history();
	if ( ! isset( $history[$batch] ) ) { $history[$batch] = array( 'time' => time(), 'changes' => array() ); }
	$history[$batch]['changes'][$id] = array( 'before' => $before, 'guard' => share_batch_guard( $id, $after ) );
	// Prune only after a successful change. A failed sixth batch must not discard a valid rollback.
	$user = get_current_user_id();
	$key = share_batch_history_key();
	update_user_meta( $user, $key, wp_slash( $history ) );
	if ( $history !== share_batch_history() ) { return '无法保存撤回记录，未修改。'; }
	$written = share_swap( $id, $before, $after );
	if ( $written && share_verified_output( share_render_probe( $id ), $wanted ) ) {
		if ( count( $history ) > 5 ) {
			update_user_meta( $user, $key, wp_slash( array_slice( $history, -5, null, true ) ) );
		}
		return '已开启 ' . implode( '、', array_keys( $wanted ) ) . '，本次渲染复检通过。访客缓存请另行核对。';
	}
	if ( $written && ! share_swap( $id, $after, $before ) ) {
		return '复检未通过，无法安全回退，请立即单独核对。';
	}
	unset( $history[$batch]['changes'][$id] );
	if ( ! $history[$batch]['changes'] ) { unset( $history[$batch] ); }
	update_user_meta( $user, $key, wp_slash( $history ) );
	return $written ? '复检未通过，已恢复原设置。' : '设置已变化或写入失败，请重新核对。';
}

function share_batch_undo( int $id, string $batch ): string {
	$history = share_batch_history();
	$change = $history[$batch]['changes'][$id] ?? null;
	$current = share_batch_raw( $id );
	if ( ! $change || ! is_array( $current ) || ( $current['batch'] ?? '' ) !== $batch
		|| $change['guard'] !== share_batch_guard( $id, $current ) || output_seo_provider() ) {
		return '设置、分享内容或负责人已变化，已跳过。';
	}
	if ( ! share_swap( $id, $current, $change['before'] ) ) { return '设置有变动或撤回失败，请单独核对。'; }
	unset( $history[$batch]['changes'][$id] );
	if ( ! $history[$batch]['changes'] ) { unset( $history[$batch] ); }
	update_user_meta( get_current_user_id(), share_batch_history_key(), wp_slash( $history ) );
	return '已撤回本批的分享授权。';
}

/** A different token on every transition rejects stale clicks and concurrent tabs. */
function share_batch_step( array $input ) {
	$key = 'llq_preview_share_batch_' . get_current_user_id();
	$job = get_transient( $key );
	if ( ! is_array( $job ) || ( $job['expires'] ?? 0 ) <= time() ) { $job = array(); }
	$action = maintenance_input( $input, 'stage' );
	$stale = new \WP_Error( 'expired', '进度已变化或预览已过期，请读取进度。' );
	if ( 'read' === $action ) { return $job; }
	if ( ! hash_equals( $job['token'] ?? '', maintenance_input( $input, 'token' ) ) ) { return $stale; }
	if ( 'start' === $action || 'undo' === $action ) {
		if ( 'undo' === $action ) {
			$batch = maintenance_input( $input, 'batch' );
			$ids = array_keys( share_batch_history()[$batch]['changes'] ?? array() );
			if ( ! $ids || 'yes' !== maintenance_input( $input, 'confirm' ) ) { return $stale; }
		} else {
			$ids = share_batch_ids( maintenance_input( $input, 'ids' ) );
			$batch = wp_generate_uuid4();
			if ( ! $ids ) { return new \WP_Error( 'invalid', '请输入 1 至 30 个有效的内容编号。' ); }
		}
		$job = array(
			'phase' => 'undo' === $action ? 'undo' : 'scan', 'batch' => $batch, 'queue' => $ids,
			'cursor' => 0, 'rows' => array(), 'expires' => time() + 30 * MINUTE_IN_SECONDS,
		);
	} elseif ( 'apply' === $action && 'preview' === ( $job['phase'] ?? '' ) ) {
		$choices = $input['chosen'] ?? null;
		if ( ! is_array( $choices ) || ! $choices || count( $choices ) > 60 || 'yes' !== maintenance_input( $input, 'confirm' ) ) { return $stale; }
		$selected = array();
		foreach ( $choices as $choice ) {
			if ( ! is_string( $choice ) || ! preg_match( '/^(0|[1-9][0-9]{0,18}):(og|x)$/D', $choice, $match ) ) { return $stale; }
			$name = social_formats()[ $match[2] ];
			if ( ! isset( $job['rows'][ $match[1] ]['values'][$name] ) ) { return $stale; }
			$selected[ $match[1] ][$name] = true;
		}
		foreach ( $job['rows'] as $id => &$row ) {
			if ( ! empty( $row['values'] ) && isset( $selected[$id] ) ) {
				$row['values'] = array_intersect_key( $row['values'], $selected[$id] );
				$row['message'] = '等待重新验证并开启';
			} elseif ( ! empty( $row['values'] ) ) {
				unset( $row['values'] );
				$row['message'] = '未选择，已跳过。';
			}
		}
		unset( $row );
		$job['phase'] = 'apply';
		$job['queue'] = array_keys( $selected );
		$job['cursor'] = 0;
	} elseif ( 'next' === $action && in_array( $job['phase'] ?? '', array( 'scan', 'apply', 'undo' ), true ) ) {
		$phase = $job['phase'];
		$id = $job['queue'][ $job['cursor'] ];
		$row = array( 'message' => '内容不可公开或你没有编辑权限，已跳过。' );
		if ( share_batch_allowed( $id ) ) {
			$row['title'] = $id ? get_the_title( $id ) : '首页';
			if ( 'scan' === $phase ) {
				$row = share_batch_preview( $id ) + $row;
			} elseif ( 'apply' === $phase ) {
				$row['message'] = share_batch_apply( $id, $job['rows'][$id], $job['batch'] );
			} else {
				$row['message'] = share_batch_undo( $id, $job['batch'] );
			}
		}
		$job['rows'][$id] = $row;
		if ( ++$job['cursor'] === count( $job['queue'] ) ) { $job['phase'] = 'scan' === $phase ? 'preview' : 'done'; }
	} else {
		return $stale;
	}
	$job['token'] = wp_generate_uuid4();
	if ( ! set_transient( $key, $job, max( 1, $job['expires'] - time() ) ) ) { return $stale; }
	return $job;
}

function share_batch_ajax(): void {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== request_http_method() ) {
		wp_send_json_error( '没有管理分享标签的权限。', 403 );
	}
	check_ajax_referer( 'llq_share_batch', 'nonce' );
	$lock = 'llq_share_batch_lock';
	$held = get_option( $lock );
	if ( is_array( $held ) && ( $held['until'] ?? 0 ) < time() ) { delete_option( $lock ); }
	$lease = array( 'token' => wp_generate_uuid4(), 'until' => time() + 60 );
	if ( ! add_option( $lock, $lease, '', false ) ) { wp_send_json_error( '另一个分享批次正在处理，请稍后读取进度。', 409 ); }
	try {
		$job = share_batch_step( $_POST );
	} finally {
		if ( get_option( $lock ) === $lease ) { delete_option( $lock ); }
	}
	if ( is_wp_error( $job ) ) { wp_send_json_error( $job->get_error_message(), 409 ); }
	$history = array();
	foreach ( array_reverse( share_batch_history(), true ) as $batch => $record ) {
		$history[] = array( 'id' => $batch, 'time' => wp_date( 'Y-m-d H:i', $record['time'] ), 'ids' => array_keys( $record['changes'] ) );
	}
	$rows = array();
	foreach ( $job['rows'] ?? array() as $id => $row ) {
		$entry = array( 'id' => $id, 'title' => $row['title'] ?? '', 'message' => $row['message'], 'choices' => array() );
		if ( 'preview' === $job['phase'] ) {
			foreach ( social_formats() as $code => $label ) {
				if ( isset( $row['values'][$label] ) ) {
					$entry['choices'][$code] = array( 'label' => $label, 'tags' => $row['values'][$label] );
				}
			}
		}
		$rows[] = $entry;
	}
	wp_send_json_success( array(
		'token' => $job['token'] ?? '', 'phase' => $job['phase'] ?? 'idle', 'cursor' => $job['cursor'] ?? 0,
		'total' => count( $job['queue'] ?? array() ), 'rows' => $rows, 'history' => $history,
	) );
}
