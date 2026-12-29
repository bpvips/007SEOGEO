<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/inspection.php';
require_once __DIR__ . '/coverage.php';

/** No arbitrary URL input, no unpublished items, layouts or private endpoints. */
function monitor_target( int $id ): string {
	$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
	$object = $id ?: $front;
	if ( $object && ( ! route_public_post( $object ) || ! in_array( get_post_type( $object ), audit_content_types(), true ) ) ) { return ''; }
	$url = $id ? get_permalink( $id ) : home_url( '/' );
	return is_string( $url ) && coverage_safe_url( $url ) ? $url : '';
}

function monitor_targets( string $text ): array {
	if ( ! preg_match( '/\A[0-9\s,，、]{1,300}\z/u', $text ) ) { return array(); }
	$list = preg_split( '/[\s,，、]+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
	if ( count( $list ) > MONITOR_LIMIT ) { return array(); }
	$targets = $seen = array();
	foreach ( $list as $input ) {
		$id = (int) $input;
		if ( (string) $id !== $input ) { return array(); }
		$url = monitor_target( $id );
		if ( ! $url || isset( $seen[ $url ] ) ) { return array(); }
		$targets[] = $id;
		$seen[ $url ] = true;
	}
	return $targets;
}

function monitor_labels(): array {
	return array(
		'title' => '标题', 'description' => '描述', 'canonical' => '规范网址',
		'robots' => 'Robots', 'X-Robots-Tag' => 'X-Robots-Tag',
	);
}

/** Retain bounded evidence, not an HTML response, cookies or the complete response headers. */
function monitor_extract( string $url, array $response ): array {
	$sample = array(
		'time' => time(), 'url' => $url, 'code' => (int) ( $response['http_status'] ?? 0 ),
		'verified' => false, 'issues' => array(), 'fields' => array(), 'note' => '',
	);
	if ( ! $url ) {
		$sample['note'] = '页面已不可公开访问或不在允许范围，未发送请求。';
		return $sample;
	}
	if ( 200 !== $sample['code'] || empty( $response['body'] ) || ( $response['chain'] ?? array() ) !== array( $url ) ) {
		$sample['note'] = $sample['code'] >= 300 && $sample['code'] < 400 ? '网址发生跳转，未跟随。' :
			( $sample['code'] ? '未取得可用的公开 HTML，请核对响应、权限或页面大小。' : '请求未完成，请检查本站连接或稍后重试。' );
		return $sample;
	}
	$document = null;
	list( $fields, $errors ) = inspection_parse( $response['body'], $response['headers'] ?? array(), $url, $document );
	if ( ! $document || 1 !== $document->query( '//head' )->length || ! $document->query( '//body' )->length ) {
		$sample['note'] = '未能读取完整的 HTML 页头与正文，请检查页面结构。';
		return $sample;
	}
	$sample['verified'] = '已验证' === ( $response['status'] ?? '' ) && 'fresh' === ( $response['cache_state'] ?? '' );
	$sample['note'] = freshness_note( $response );
	$partial = false;
	foreach ( monitor_labels() as $key => $label ) {
		$rows = $fields[ $key ];
		$values = array();
		foreach ( $rows as $row ) {
			$value = inspection_normalize_text( $row['value'] );
			if ( false !== strpos( $value, '（展示已截断' ) || strlen( $value ) > 12000 ) { $partial = true; }
			$values[] = $value;
		}
		sort( $values, SORT_STRING );
		$sample['fields'][ $key ] = array(
			'count' => count( $rows ),
			'digest' => hash( 'sha256', serialize( $values ) ),
			'text' => wp_html_excerpt( implode( ' ｜ ', array_slice( $values, 0, 3 ) ), 180, '…' ),
		);
		if ( in_array( $key, array( 'title', 'description', 'canonical' ), true ) ) {
			if ( empty( $values ) || in_array( '', $values, true ) ) { $sample['issues'][] = $label . '缺失或为空'; }
			if ( count( $rows ) > 1 && ( 'canonical' !== $key || ! canonical_agreement( $rows ) ) ) {
				$sample['issues'][] = $label . '重复';
			}
		}
	}
	foreach ( $errors as $error ) {
		if ( preg_match( '/(?:超出解析上限|无法确认)/u', $error ) && preg_match( '/robots|canonical/i', $error ) ) { $partial = true; }
		if ( preg_match( '/(?:指令冲突|多个 Robots|Canonical 指向冲突|Canonical 地址为空或无法解析)/iu', $error ) ) { $sample['issues'][] = $error; }
	}
	list( $blocked, $specific ) = inspection_robot_limits( array_merge( $fields['robots'], $fields['X-Robots-Tag'] ) );
	if ( $blocked || $specific ) { $sample['issues'][] = $blocked ? '禁止索引（noindex）' : '部分爬虫收到 noindex'; }
	if ( $partial ) {
		$sample['verified'] = false;
		$sample['note'] = '关键字段超出限额或不完整，不能确认变化。';
	}
	return $sample;
}

/** A later uncertain observation can never replace the trusted comparison point. */
function monitor_compare( array $prior, array $sample ): array {
	$base = $prior['base'] ?? array();
	$changes = array();
	if ( $base ) {
		if ( $sample['url'] && $sample['url'] !== $base['url'] ) { $changes[] = '访问地址'; }
		foreach ( monitor_labels() as $key => $label ) {
			if ( isset( $sample['fields'][ $key ] ) && $sample['fields'][ $key ]['digest'] !== ( $base['fields'][ $key ]['digest'] ?? '' ) ) {
				$changes[] = $label;
			}
		}
	}
	if ( ! $sample['verified'] ) {
		$status = empty( $sample['fields'] ) ? 'failed' : 'uncertain';
	} elseif ( ! $base && $sample['issues'] ) {
		$status = 'attention';
	} elseif ( $changes ) {
		$status = 'changed';
	} else {
		if ( ! $base ) { $base = $sample; }
		$status = $sample['issues'] ? 'known' : 'stable';
	}
	$row = compact( 'base', 'sample', 'changes', 'status' );
	if ( ! $sample['verified'] ) {
		// Keep outstanding evidence visible until a verified reading supersedes it.
		if ( in_array( $prior['status'] ?? '', array( 'attention', 'changed' ), true ) ) {
			$row['pending'] = array(
				'time' => $prior['sample']['time'],
				'notes' => array_merge( $prior['changes'], $prior['sample']['issues'] ),
			);
		} elseif ( ! empty( $prior['pending'] ) ) {
			$row['pending'] = $prior['pending'];
		}
	}
	return $row;
}

function monitor_accept( array $row, int $id ): array {
	$sample = $row['sample'] ?? array();
	if ( empty( $sample['verified'] ) || ! in_array( $row['status'] ?? '', array( 'changed', 'attention' ), true )
		|| $sample['time'] <= time() - HOUR_IN_SECONDS || monitor_target( $id ) !== $sample['url'] ) { return array(); }
	return monitor_compare( array( 'base' => $sample ), $sample );
}

/** One compact event on a meaningful status or field change; a rolling 24 events per site. */
function monitor_record( array $state, int $id, array $row ): array {
	$previous = $state['pages'][ $id ] ?? array();
	$state['pages'][ $id ] = $row;
	$signature = static function ( $entry ) {
		$sample = $entry['sample'] ?? array();
		return array( $entry['status'] ?? '', $sample['url'] ?? '', $sample['code'] ?? 0, array_column( $sample['fields'] ?? array(), 'digest' ) );
	};
	if ( $signature( $row ) !== $signature( $previous ) ) {
		$state['events'][] = array(
			'id' => $id, 'time' => time(), 'status' => $row['status'], 'code' => $row['sample']['code'],
			'changes' => $row['changes'], 'issues' => $row['sample']['issues'],
		);
		$state['events'] = array_slice( $state['events'], -24 );
	}
	return $state;
}

function monitor_stamp( array $state ): string {
	return wp_hash( get_current_blog_id() . '|' . serialize( $state ) );
}

function monitor_error( string $text ): \WP_Error {
	return new \WP_Error( 'llq_monitor', $text, array( 'status' => 409 ) );
}

/** A WordPress core lock serializes manual and scheduled sampling and configuration. */
function monitor_run( string $op, string $stamp = '', string $input = '', bool $confirmed = false ) {
	$cron = 'scheduled' === $op;
	if ( $cron ? ( ! wp_doing_cron() || ! doing_action( MONITOR_HOOK ) ) : ! current_user_can( 'manage_options' ) ) {
		return monitor_error( '需要管理员权限。' );
	}
	if ( ! class_exists( '\WP_Upgrader' ) ) { require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php'; }
	$until = time() + 60;
	if ( ! \WP_Upgrader::create_lock( 'llq_monitor_run', 60 ) ) { return monitor_error( '正在处理上一次操作，请稍后刷新。' ); }
	try {
		$previous = monitor_state();
		$state = $previous;
		if ( ! $cron && ! hash_equals( monitor_stamp( $previous ), $stamp ) ) { return monitor_error( '监测记录或设置已变化，请刷新后核对。' ); }
		if ( $cron && ! monitor_authorized( $state ) ) { monitor_deactivate(); return false; }
		if ( 'enable' === $op ) {
			$targets = monitor_targets( $input );
			if ( ! $confirmed || ! $targets ) { return monitor_error( '请确认范围，并填写 1–12 个不同的公开内容编号。首页用 0，排除密码页、模板及不可公开地址。' ); }
			if ( ! monitor_schedule() ) { return monitor_error( '未能建立定时任务，原配置未修改。' ); }
			$state['targets'] = $targets;
			$state['owner'] = get_current_user_id();
			$state['running'] = true;
			$state['cursor'] = 0;
			$state['pages'] = array_intersect_key( $state['pages'], array_flip( $targets ) );
			$state['events'] = array_values( array_filter( $state['events'], static function ( $event ) use ( $targets ) { return in_array( $event['id'], $targets, true ); } ) );
		} elseif ( 'pause' === $op && $state['running'] ) {
			$state['running'] = false;
		} elseif ( 'clear' === $op && $confirmed ) {
			delete_option( MONITOR_OPTION );
			if ( false !== get_option( MONITOR_OPTION, false ) ) { return monitor_error( '清理失败，请稍后重试。' ); }
			monitor_deactivate();
			return true;
		} elseif ( in_array( $op, array( 'scheduled', 'check', 'accept' ), true ) ) {
			$id = $cron ? $state['targets'][ $state['cursor'] ] : (int) $input;
			if ( ( ! $cron && (string) $id !== $input ) || ! in_array( $id, $state['targets'], true ) ) { return monitor_error( '请先保存要核对的页面编号。' ); }
			if ( 'accept' === $op ) {
				$row = $confirmed ? monitor_accept( $state['pages'][ $id ] ?? array(), $id ) : array();
				if ( ! $row ) { return monitor_error( '请先重新核对该页，并确认一小时内的有效样本。' ); }
			} else {
				$url = monitor_target( $id );
				$result = $url ? inspection_fetch( $url, microtime( true ) + 4, false, true, '', '', true, true ) : array();
				$row = monitor_compare( $state['pages'][ $id ] ?? array(), monitor_extract( $url, $result ) );
			}
			$state = monitor_record( $state, $id, $row );
			if ( $cron ) { $state['cursor'] = ( $state['cursor'] + 1 ) % count( $state['targets'] ); }
		} else { return monitor_error( '无效操作，请重新确认。' ); }
		if ( time() >= $until || $previous !== monitor_state() ) { return monitor_error( '处理期间记录发生变化，请重新检查。' ); }
		if ( ! update_option( MONITOR_OPTION, $state, false ) && $state !== monitor_state() ) {
			if ( ! $previous['running'] ) { monitor_deactivate(); }
			return monitor_error( '监测记录保存失败，请稍后重试。' );
		}
		if ( 'pause' === $op ) { monitor_deactivate(); }
		return true;
	} finally {
		if ( time() < $until ) { \WP_Upgrader::release_lock( 'llq_monitor_run' ); }
	}
}
