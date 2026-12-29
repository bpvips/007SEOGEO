<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function register_batch_verification(): void {
	add_action( 'wp_ajax_llq_batch_verify', __NAMESPACE__ . '\batch_verification_ajax' );
}

function verification_labels(): array {
	return tdk_labels() + array( 'canonical' => '规范网址', 'noindex' => '索引意图' );
}

/** The browser supplies a batch ID and a cursor ticket, never a target list or an expected value. */
function verification_plan( array $record ): array {
	$payload = $record['payload'] ?? '';
	if ( ! is_string( $payload ) || strlen( $payload ) > 16777216 || ! wp_is_uuid( $record['id'] ?? '', 4 ) ) { return array(); }
	$rows = json_decode( $payload, true, 16 );
	if ( ! is_array( $rows ) || ! $rows || count( $rows ) > 160 ) { return array(); }
	$undo = ! empty( $record['undone'] );
	$labels = verification_labels();
	$pages = array();
	$skipped = $other = 0;
	foreach ( $rows as $row ) {
		$id = $row['post'] ?? null;
		$field = $row['field'] ?? '';
		if ( ! is_string( $field ) || ! isset( $labels[ $field ] ) ) { ++$other; continue; }
		if ( ( $undo ? 'reverted' : 'applied' ) !== ( $row['status'] ?? '' ) ) { ++$skipped; continue; }
		if ( ! is_int( $id ) || $id < 1 || isset( $pages[ $id ][ $field ] ) ) { return array(); }
		$pages[ $id ][ $field ] = $row;
	}
	if ( count( $pages ) > 20 ) { return array(); }
	$revision = hash( 'sha256', $record['id'] . '|' . ( $record['undone'] ?? 0 ) . '|' . $payload );
	return compact( 'pages', 'undo', 'revision', 'skipped', 'other' );
}

function render_batch_verification( array $record ): void {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$plan = verification_plan( $record );
	if ( ! $plan ) { return; }
	if ( empty( $plan['pages'] ) ) {
		echo '<p class="description">本批没有本次已写入的可验收搜索标签。正文、图片、内链和站内字段请按对应工具另行核对。</p>';
		return;
	}
	wp_enqueue_script( 'llq-batch-verification', plugin_dir_url( __DIR__ ) . 'assets/batch-verification.js', array(), ASSET_VERSION, true );
	?>
	<details class="llq-question" data-llq-batch-verify data-batch="<?php echo esc_attr( $record['id'] ); ?>"
		data-revision="<?php echo esc_attr( $plan['revision'] ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'llq_batch_verify' ) ); ?>">
		<summary><?php echo esc_html( ( $plan['undo'] ? '撤回后公开验收' : '批次公开验收' ) . ' · ' . count( $plan['pages'] ) . ' 页' ); ?></summary>
		<p>逐页匿名读取本站，对照本批字段与访客响应。仅保留本人一小时内的结果，不切换输出方，不替换单页复检报告。</p>
		<?php if ( $plan['other'] || $plan['skipped'] ) : ?>
			<p class="description"><?php echo esc_html( sprintf( '未写入或未撤回 %1$d 项，非搜索标签 %2$d 项，均不计入公开验收。', $plan['skipped'], $plan['other'] ) ); ?></p>
		<?php endif; ?>
		<noscript>启用 JavaScript 后可逐页验收，或使用下方的分组复检。</noscript>
		<div class="llq-actions" data-controls hidden>
			<button type="button" class="button button-primary" data-start disabled>开始验收</button>
			<button type="button" class="button" data-run hidden>继续</button>
			<button type="button" class="button" data-retry hidden>重试未通过项</button>
			<button type="button" class="button" data-read>读取进度</button>
		</div>
		<p data-status role="status" aria-live="polite"></p>
		<p data-summary></p>
		<div class="llq-table-wrap" data-report hidden>
			<table class="widefat striped"><thead><tr>
				<th>页面与字段</th><th><?php echo $plan['undo'] ? '撤回后预期' : '本批预期'; ?></th>
				<th>实测值与数量</th><th>验收结果</th><th>核对时间</th>
			</tr></thead><tbody></tbody></table>
		</div>
	</details>
	<?php
}

/** Check the field plus its exact write marker; a later save can restore the same string. */
function verification_target( int $id, array $rows, bool $undo ): array {
	$targets = array();
	if ( ! bulk_content_eligible( $id ) ) { return array(); }
	$url = get_permalink( $id );
	if ( ! $url || ! inspection_scope( $url ) ) { return array(); }
	foreach ( $rows as $key => $row ) {
		$value = $row[ $undo ? 'before' : 'after' ] ?? null;
		$mark = $row[ $undo ? 'revert_stamp' : 'undo_stamp' ] ?? '';
		$original = $row[ $undo ? 'was' : 'will' ] ?? null;
		if ( ! is_string( $mark ) || '' === $mark || ! is_string( $original ) || ! is_string( $value )
			|| $mark !== meta_value( $id, $key . '_edit_stamp' ) || $value !== meta_value( $id, $key )
			|| ( $row['source_url'] ?? $url ) !== $url ) { continue; }
		$field = 'noindex' === $key ? 'robots' : $key;
		$owner = output_owner( $field, $id );
		$route = editor_output_route( $id, $key );
		$expected = $original;
		if ( 'robots' === $field ) {
			$expected = ! get_option( 'blog_public' ) || '1' === $value ? 'noindex' : '未设置 noindex';
		} elseif ( 'canonical' === $field ) {
			$expected = resolve_canonical( $id );
			if ( ! $expected || ( '' === $value && $original !== $url ) ) { continue; }
		} elseif ( '' === $value && $original !== bulk_effective( $id, $key, $value ) ) {
			// The current automatic fallback no longer represents the accepted preview.
			continue;
		}
		$stamp = hash( 'sha256', serialize( array( $mark, $url, $owner, $route, $expected ) ) );
		$targets[ $key ] = compact( 'url', 'expected', 'owner', 'field', 'route', 'stamp' );
	}
	return $targets;
}

function verification_excerpt( string $value ): string {
	return mb_strlen( $value ) > 128 ? mb_substr( $value, 0, 128 ) . '…' : $value;
}

/** Compare full parsed values. Keep only short excerpts in the per-account transient. */
function verification_verdict( array $target, array $fields, array $errors, string $failure ): array {
	$field = $target['field'];
	$expected = $target['expected'];
	$observed = $fields[ $field ] ?? array();
	$texts = array_column( array_slice( $observed, 0, 2 ), 'value' );
	$count = count( $observed );
	if ( 'robots' === $field ) {
		$headers = $fields['X-Robots-Tag'] ?? array();
		$count += count( $headers );
		if ( $headers ) { $texts[] = 'X-Robots-Tag: ' . $headers[0]['value']; }
	}
	$actual = ! $fields ? '未取得' : ( $count ? $count . ' 项 · ' . implode( ' / ', $texts ) : '0 项' );
	$issues = inspection_rule_notes( $field, $errors );
	$note = '';
	if ( $failure ) {
		$status = '未验证';
		$note = $failure;
	} elseif ( $issues || ( count( $observed ) > 1 && 'robots' !== $field && ! ( 'canonical' === $field && canonical_agreement( $observed ) ) ) ) {
		$status = '输出冲突';
		$note = $issues[0] ?? '同一字段重复输出。';
	} elseif ( 'local' !== $target['owner'] ) {
		$status = 'unknown' === $target['owner'] || ! $target['owner'] ? '未验证' : '外部负责';
		$note = $target['route'] ?: '请核对实际输出方。';
	} elseif ( false !== strpos( implode( '', $texts ), '（展示已截断' ) || ( 'robots' === $field && ! empty( $fields['robots'][0]['partial'] ) ) ) {
		$status = '未验证';
		$note = '采样不完整。';
	} elseif ( '' === $expected ) {
		$status = $count ? '未生效' : '符合预期';
		$note = $count ? '预期不输出此项。' : '预期不输出，实测未见。';
	} else {
		$item = array( 'status' => '已验证', 'standard' => true, 'owners' => array( $field => 'local' ), 'fields' => $fields, 'chain' => array( $target['url'] ) );
		$result = inspection_field_conclusion( $field, $expected, $observed, $item, array() );
		$status = '一致' === $result['state'] ? '符合预期' : ( 'robots' === $field && '待核对' === $result['state'] ? '待核对' : '未生效' );
		$note = $result['note'];
	}
	return array(
		'status' => $status, 'note' => verification_excerpt( $note ), 'actual' => verification_excerpt( $actual ),
		'time' => time(), 'stamp' => $target['stamp'],
	);
}

function verification_sample( array $targets ): array {
	if ( ! $targets ) { return array(); }
	$url = reset( $targets )['url'];
	// Standard permalink only. Use the same anonymous proof as inspection_sample, but never follow redirects.
	$fetch = inspection_fetch( $url, microtime( true ) + 5, false, false, '', '', true, true );
	$fields = $errors = $results = array();
	$failure = '';
	if ( empty( $fetch['body'] ) ) { $failure = $fetch['note'] ?? '请求失败。'; }
	elseif ( ( $fetch['chain'] ?? null ) !== array( $url ) ) { $failure = '地址发生跳转，不能用于验收本页。'; }
	else {
		$dom = null;
		list( $fields, $errors ) = inspection_parse( $fetch['body'], $fetch['headers'], $url, $dom );
		if ( ! $dom || 1 !== $dom->query( '//head' )->length || ! $dom->query( '//body' )->length ) {
			$fields = array();
			$failure = '响应不完整，未能识别页面头部和正文。';
		} else {
			if ( '已验证' !== $fetch['status'] ) { $failure = $fetch['note'] ?? '无法确认缓存时效。'; }
			if ( isset( $targets['keywords'] ) ) {
				$fields['keywords'] = array();
				foreach ( $dom->query( '//head/meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="keywords"]' ) as $node ) {
					$fields['keywords'][] = array( 'value' => $node->getAttribute( 'content' ) );
					if ( count( $fields['keywords'] ) >= 100 ) { break; }
				}
			}
		}
	}
	foreach ( $targets as $key => $target ) {
		$results[ $key ] = verification_verdict( $target, $fields, $errors, $failure );
	}
	return $results;
}

function verification_retryable( string $status ): bool {
	return in_array( $status, array( '未生效', '输出冲突', '待核对', '未验证' ), true );
}

/** Resolve permissions and current values on every view, even when just reopening a saved job. */
function verification_view( array $plan, array $job ): array {
	$rows = $counts = $retry = array();
	$labels = verification_labels();
	foreach ( $plan['pages'] as $id => $batch ) {
		$targets = verification_target( $id, $batch, $plan['undo'] );
		foreach ( $batch as $key => $row ) {
			$sample = $job['results'][ $id ][ $key ] ?? null;
			$target = $targets[ $key ] ?? null;
			$checked = isset( $job['results'][ $id ] );
			if ( ! $target || ( $checked && ( $sample['stamp'] ?? '' ) !== $target['stamp'] ) ) {
				$sample = array( 'status' => '已失效', 'note' => $target ? '设置已变化，请重新验收。' : '内容、权限或写入标记已变化，或旧批次缺少标记。' );
			}
			$status = $sample['status'] ?? '待验收';
			$counts[ $status ] = 1 + ( $counts[ $status ] ?? 0 );
			if ( verification_retryable( $status ) ) { $retry[ $id ] = true; }
			$rows[] = array(
				'label' => '#' . $id . ' · ' . $labels[ $key ],
				'url' => $target ? inspection_url( array( 'ids' => $id ) ) : '',
				'expected' => $target ? verification_excerpt( $target['expected'] ) : '—',
				'actual' => $sample['actual'] ?? '—',
				'status' => $status, 'note' => $sample['note'] ?? '',
				'time' => isset( $sample['time'] ) ? wp_date( 'm-d H:i:s', $sample['time'] ) : '—',
			);
		}
	}
	return array( 'rows' => $rows, 'counts' => $counts, 'retry' => array_keys( $retry ) ) + verification_progress( $job, $plan );
}

function verification_progress( array $job, array $plan ): array {
	return array(
		'token' => $job['token'] ?? '', 'cursor' => $job['cursor'] ?? 0,
		'total' => count( $job['queue'] ?? $plan['pages'] ),
		'until' => $job ? wp_date( 'H:i:s', $job['expires'] ) : '',
	);
}

function verification_step( array $input ) {
	$id = maintenance_input( $input, 'batch' );
	$op = maintenance_input( $input, 'stage' );
	$stale = new \WP_Error( 'expired', '验收任务已到期、批次已撤回或另一窗口已操作。请刷新后重试。' );
	if ( ! wp_is_uuid( $id, 4 ) ) { return $stale; }
	$plan = verification_plan( (array) bulk_history( $id ) );
	if ( empty( $plan['pages'] ) || ! hash_equals( $plan['revision'], maintenance_input( $input, 'revision' ) ) ) { return $stale; }
	$key = 'llq_inspection_batch_' . get_current_user_id() . '_' . $id;
	$job = get_transient( $key );
	if ( ! is_array( $job ) || ( $job['revision'] ?? '' ) !== $plan['revision'] || ( $job['expires'] ?? 0 ) <= time() ) { $job = array(); }
	if ( 'read' === $op ) {
		return $job ? verification_view( $plan, $job ) : verification_progress( $job, $plan );
	}
	if ( ! hash_equals( $job['token'] ?? '', maintenance_input( $input, 'token' ) ) ) { return $stale; }
	if ( 'start' === $op ) {
		$job = array(
			'queue' => array_keys( $plan['pages'] ), 'cursor' => 0, 'revision' => $plan['revision'],
			'expires' => time() + HOUR_IN_SECONDS, 'results' => array(),
		);
	} elseif ( 'retry' === $op && $job && $job['cursor'] === count( $job['queue'] ) ) {
		$retry = verification_view( $plan, $job )['retry'];
		if ( ! $retry ) { return $stale; }
		$job['queue'] = $retry;
		$job['cursor'] = 0;
	} elseif ( 'next' === $op && $job && isset( $job['queue'][ $job['cursor'] ] ) ) {
		$post = $job['queue'][ $job['cursor'] ];
		if ( empty( $plan['pages'][ $post ] ) ) { return $stale; }
		$targets = verification_target( $post, $plan['pages'][ $post ], $plan['undo'] );
		$job['results'][ $post ] = verification_sample( $targets );
		++$job['cursor'];
		// Undo may have happened while the visitor request was in flight.
		$latest = verification_plan( (array) bulk_history( $id ) );
		if ( $job['revision'] !== ( $latest['revision'] ?? '' ) ) { return $stale; }
	} else { return $stale; }
	$job['token'] = wp_generate_uuid4();
	$ttl = $job['expires'] - time();
	if ( $ttl <= 0 || ! set_transient( $key, $job, $ttl ) ) { return $stale; }
	// Avoid priming all 20 posts per request. Refresh the table only on pause, read, or completion.
	return $job['cursor'] < count( $job['queue'] ) ? verification_progress( $job, $plan ) : verification_view( $plan, $job );
}

function batch_verification_ajax(): void {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== request_http_method() ) {
		wp_send_json_error( '需要管理员权限。', 403 );
	}
	check_ajax_referer( 'llq_batch_verify', 'nonce' );
	$lock = 'llq_batch_verify_lock';
	$held = get_option( $lock );
	if ( is_array( $held ) && ( $held['until'] ?? 0 ) < time() ) { delete_option( $lock ); }
	$lease = array( 'ticket' => wp_generate_uuid4(), 'until' => time() + 30 );
	if ( ! add_option( $lock, $lease, '', false ) ) { wp_send_json_error( '已有验收请求正在处理，请稍后读取进度。', 409 ); }
	try {
		$result = verification_step( $_POST );
	} finally {
		if ( get_option( $lock ) === $lease ) { delete_option( $lock ); }
	}
	if ( is_wp_error( $result ) ) { wp_send_json_error( $result->get_error_message(), 409 ); }
	wp_send_json_success( $result );
}
