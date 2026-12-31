<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/geo-status.php';
require_once __DIR__ . '/seo-filter.php';

/** 原生内容列表使用 WordPress 的列选项，快速编辑返回的行也走相同钩子。 */
function register_item_status(): void {
	global $pagenow;
	add_action( 'wp_ajax_llq_geo_lights', __NAMESPACE__ . '\geo_light_ajax' );
	if ( ! in_array( $pagenow, array( 'edit.php', 'post.php', 'post-new.php', 'upload.php', 'admin-ajax.php' ), true ) ) { return; }
	if ( 'edit.php' === $pagenow ) {
		add_action( 'restrict_manage_posts', __NAMESPACE__ . '\seo_filter_control', 15, 2 );
		if ( '' !== query_value( 'llq_seo_light' ) ) { add_filter( 'posts_where', __NAMESPACE__ . '\seo_filter_where', 20, 2 ); }
	}
	foreach ( audit_content_types() as $type ) {
		add_filter( "manage_edit-{$type}_columns", __NAMESPACE__ . '\item_status_column', 50 );
		add_action( "manage_{$type}_posts_custom_column", __NAMESPACE__ . '\render_item_status_column', 10, 2 );
	}
	add_filter( 'manage_media_columns', __NAMESPACE__ . '\item_status_column', 50 );
	add_action( 'manage_media_custom_column', __NAMESPACE__ . '\render_item_status_column', 10, 2 );
	add_action( 'attachment_submitbox_misc_actions', __NAMESPACE__ . '\render_item_editor_status' );
	add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\item_status_assets' );
}

function item_status_assets( string $hook ): void {
	$screen = get_current_screen();
	$media  = 'upload.php' === $hook;
	$list   = $media || 'edit.php' === $hook;
	if ( ! $screen || ( ! $list && ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) ) { return; }
	if ( ! $media && 'attachment' !== $screen->post_type && ! in_array( $screen->post_type, audit_content_types(), true ) ) { return; }
	$base = plugins_url( 'assets/item-status', dirname( __DIR__ ) . '/local-search-seo.php' );
	wp_enqueue_style( 'llq-item-status', $base . '.css', array(), PLUGIN_VERSION );
	if ( $list ) {
		$deps = $media && wp_script_is( 'media-grid', 'enqueued' ) ? array( 'media-grid' ) : array();
		wp_enqueue_script( 'llq-item-status', $base . '.js', $deps, PLUGIN_VERSION, true );
		if ( ! $media ) {
			wp_localize_script( 'llq-item-status', 'llqItemStatus', array( 'nonce' => wp_create_nonce( 'llq_geo_lights' ) ) );
		}
	}
}

function item_status_column( array $columns ): array {
	$screen = get_current_screen();
	$media = $screen && ( 'upload' === $screen->base || 'attachment' === $screen->post_type );
	$columns['llq_seo'] = $media ? '图片 Alt' : '凌凌漆 SEO';
	if ( ! $media ) { $columns['llq_geo'] = '凌凌漆 GEO'; }
	return $columns;
}

/** 仅按当前页主键查完整快照。通过全站索引查同组，不能只比较可见的几行。 */
function item_status_rows( array $ids, array $state, ?array $recent = null ) {
	global $wpdb;
	if ( ! $ids || ! $state['snapshot'] || $state['stale'] ) { return array(); }
	$items = $wpdb->prefix . 'local_search_seo_audit_rows';
	$links = $wpdb->prefix . 'local_search_seo_links';
	$run   = (int) $state['snapshot'];
	$ids = array_map( 'absint', $ids );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 列表只查可见编号，重复项和入链须与全站同一快照比较。
	$matches = $wpdb->get_results( $wpdb->prepare( "SELECT a.*, pending.post_id AS queued, u.source_id AS no_incoming,
		CASE WHEN a.title_key <> '' AND EXISTS (
			SELECT 1 FROM %i t WHERE t.run_id=a.run_id AND t.title_key=a.title_key AND t.post_id<>a.post_id
		) THEN a.title_key ELSE '' END AS duplicate_key,
		CASE WHEN a.desc_key <> '' AND EXISTS (
			SELECT 1 FROM %i d WHERE d.run_id=a.run_id AND d.desc_key=a.desc_key AND d.post_id<>a.post_id
		) THEN a.desc_key ELSE '' END AS shared_desc,
		EXISTS (SELECT 1 FROM %i b INNER JOIN %i other
			ON other.run_id=b.run_id AND other.wanted=2 AND other.link_key=b.link_key AND other.source_id<>b.source_id
			WHERE b.run_id=a.run_id AND b.source_id=a.post_id AND b.wanted=2) AS body_group
		FROM %i a
		LEFT JOIN %i pending ON pending.run_id=0 AND pending.post_id=a.post_id
		LEFT JOIN (
			SELECT w.source_id FROM %i w LEFT JOIN %i l
			ON l.run_id=w.run_id AND l.link_key=w.link_key AND l.wanted=0 AND l.source_id<>w.source_id
			WHERE w.wanted=1 AND w.run_id=%d AND w.run_id >= %d
				AND w.source_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ")
			GROUP BY w.source_id HAVING COUNT(l.source_id)=0
		) u ON u.source_id=a.post_id
		WHERE a.run_id=%d AND a.post_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ")",
		array_merge(
			array( $items, $items, $links, $links, $items, $items, $links, $links, $run, (int) get_option( 'llq_links_first_report', 1 ) ),
			$ids, array( $run ), $ids
		)
	), ARRAY_A );
	if ( $wpdb->last_error ) { return audit_db_error(); }
	$keys = array_unique( array_filter( array_column( $matches, 'duplicate_key' ) ) );
	$peers = array();
	if ( $keys ) {
		// A broken title template can put an entire catalog in the same group.
		// Keep at most two distinct, non-layout permalinks per candidate key.
		$wanted = array_fill_keys( $keys, true );
		$cursor = -1;
		$seen = array();
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 按游标核实同组不同网址，限制每次读取量并避开旧快照。
			$batch = $wpdb->get_results( $wpdb->prepare(
				"SELECT post_id,content_type,title_key AS duplicate_key FROM %i WHERE run_id=%d AND post_id>%d AND title_key IN (" . implode( ',', array_fill( 0, count( $wanted ), '%s' ) ) . ") ORDER BY post_id LIMIT 500",
				array_merge( array( $items, $run, $cursor ), array_keys( $wanted ) )
			), ARRAY_A );
			if ( $wpdb->last_error ) { return audit_db_error(); }
			foreach ( $batch as $peer ) {
				$cursor = (int) $peer['post_id'];
				$key = $peer['duplicate_key'];
				if ( ! isset( $wanted[$key] ) || is_layout_type( $peer['content_type'] ) ) { continue; }
				$url = seo_title_url_key( (string) ( $cursor ? get_permalink( $cursor ) : home_url( '/' ) ) );
				if ( '' === $url || isset( $seen[$key][$url] ) ) { continue; }
				$seen[$key][$url] = true;
				$peers[] = $peer;
				if ( count( $seen[$key] ) >= 2 ) { unset( $wanted[$key] ); }
			}
		} while ( $wanted && count( $batch ) === 500 );
	}
	$pending = array_fill_keys( array_filter( array_column( $matches, 'queued' ) ), true );
	$report  = audit_format_results( $matches, true, $peers );
	$samples = array();
	if ( $report && current_user_can( 'manage_options' ) ) {
		foreach ( $recent ?? public_audit_samples( output_recent_report() ) as $sample ) {
			if ( inspection_report_has_content( $sample ) && isset( $report[ $sample['id'] ] ) ) { $samples[] = $sample; }
		}
	}
	return audit_screen_rows( $report, $samples, $state, $pending );
}

/** 请求内共享当前列表的查询。编辑器、快速编辑和单独渲染的行按单篇读取。 */
function item_status_for_post( \WP_Post $post ): array {
	global $wp_query;
	static $cache = array();
	$id = (int) $post->ID;
	if ( 'attachment' === $post->post_type ) {
		if ( ! wp_attachment_is_image( $post ) ) {
			return array( 'neutral', '非图片', array( '此文件不适用图片替代文字检查。' ) );
		}
		$alt = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		return '' !== $alt
			? array( 'good', '已填写', array( '媒体库替代文字：' . $alt, '已插入正文的图片可能使用不同的文字。' ) )
			: array( 'review', '待核对', array( '替代文字为空。有信息的图片请描述图意，纯装饰图可留空。' ) );
	}
	if ( '' !== $post->post_password || 'private' === $post->post_status ) {
		return array( 'neutral', '受保护', array( '私密和密码保护内容不参加公开页面检查。' ) );
	}
	if ( 'publish' !== $post->post_status ) {
		return array( 'neutral', '未发布', array( '网站检查只包含已发布的公开内容。' ) );
	}
	$key = get_current_blog_id() . ':' . get_current_user_id();
	if ( ! isset( $cache[$key][$id] ) ) {
		$ids = array( $id );
		$screen = get_current_screen();
		if ( $screen && 'edit' === $screen->base && ! wp_doing_ajax() ) {
			foreach ( $wp_query->posts ?? array() as $item ) {
				if ( $item instanceof \WP_Post && $item->post_type === $post->post_type && 'publish' === $item->post_status
					&& '' === $item->post_password && current_user_can( 'edit_post', $item->ID ) ) {
					$ids[] = (int) $item->ID;
				}
			}
		}
		$ids = array_unique( $ids );
		$state = audit_state();
		$rows = item_status_rows( $ids, $state );
		foreach ( $ids as $item_id ) {
			$cache[$key][$item_id] = item_status_result( $item_id, $state, $rows );
		}
	}
	return $cache[$key][$id];
}

function item_status_result( int $id, array $state, $rows ): array {
	if ( is_wp_error( $rows ) ) {
		return array( 'neutral', '读取失败', array( '无法读取检查结果，请稍后重新打开网站检查。' ) );
	}
	if ( $state['stale'] ) {
		return array( 'neutral', '需重查', array( '网站设置已变更，请重新完成网站检查。' ) );
	}
	if ( ! isset( $rows[$id] ) ) {
		if ( '1' !== meta_value( $id, 'priority' ) ) {
			if ( ! get_option( 'blog_public' ) || has_local_noindex( $id ) ) {
				return array( 'neutral', '不索引', array( '当前索引设置将此页排除在站内检查范围外。' ) );
			}
			if ( meta_value( $id, 'canonical' ) && has_local_alternate_canonical( $id, (string) get_permalink( $id ) ) ) {
				return array( 'neutral', '另有首选页', array( '此页指定了其他规范网址，不参加站内检查。' ) );
			}
		}
		return $state['run']
			? array( 'neutral', '待完成', array( '当前批次尚未完成，暂时没有此页的完整结果。' ) )
			: array( 'neutral', '未检查', array( '暂无此页的检查记录。请由管理员完成网站检查。' ) );
	}
	$row = $rows[$id];
	$tones = array( 'action' => 'urgent', 'review' => 'review', 'advice' => 'advice', 'passed' => 'good' );
	$status = $row['status'];
	$reasons = empty( $row['note'] ) ? array() : array( $row['note'] );
	if ( 'unknown' !== $status && 'excluded' !== $status ) {
		$labels = audit_rule_labels();
		foreach ( $row['issues'] as $code ) {
			if ( isset( $labels[$code] ) ) { $reasons[] = $labels[$code]; }
		}
	}
	if ( 'passed' === $status ) { $reasons[] = '本次站内检查未发现问题。'; }
	$advice = empty( $row['note'] ) && ! empty( $row['issues'] ) && isset( $tones[$status] )
		? audit_issue_advice( $row['issues'][0], $row['reason'] ) : '';
	$label = audit_row_status_label( $row );
	if ( 'uncertain' === ( $row['read_state'] ?? '' ) ) {
		if ( 'passed' === $status ) { $label = '站内通过'; }
		$reasons[] = '已读取公开页面，缓存时效未验证。此灯不代表网站已收录。';
	} elseif ( 'failed' === ( $row['read_state'] ?? '' ) && 'unknown' === $status && ! $state['pending'] ) {
		$label = '读取失败';
	}
	return array( $tones[$status] ?? 'neutral', $label, $reasons, $row['checked'], $advice );
}

function item_light_markup( array $result ): string {
	return '<span class="llq-light llq-light--' . esc_attr( $result[0] ) . '"><span aria-hidden="true"></span>' . esc_html( $result[1] ) . '</span>';
}

function render_item_reasons( array $result, int $id, bool $media, bool $geo = false ): void {
	echo '<ul class="llq-light-reasons">';
	foreach ( $result[2] as $reason ) { echo '<li>' . esc_html( $reason ) . '</li>'; }
	echo '</ul>';
	if ( $media ) { return; }
	if ( ! empty( $result[4] ) ) {
		echo '<p class="llq-light-tip">' . esc_html( $result[4] ) . '</p>';
	}
	if ( $geo ) {
		if ( current_user_can( 'manage_options' ) && route_public_post( $id ) ) {
			echo '<a class="llq-light-report" href="' . esc_url( inspection_url( array( 'ids' => $id ) ) ) . '" target="_blank" rel="noopener">复检公开页面<span class="dashicons dashicons-external" aria-hidden="true"></span></a>';
		}
		return;
	}
	if ( ! empty( $result[3] ) ) {
		echo '<p class="llq-light-when">站内检查 · ' . esc_html( wp_date( 'Y-m-d H:i', (int) $result[3] ) ) . '</p>';
	}
	if ( current_user_can( 'manage_options' ) && route_public_post( $id ) ) {
		$detail = ! empty( $result[3] ) && 'neutral' !== $result[0];
		echo '<a class="llq-light-report" href="' . esc_url( audit_screen_url( $detail ? array( 'audit_item' => $id ) : array() ) ) . '" target="_blank" rel="noopener">';
		echo $detail ? '查看检查详情' : '打开网站检查';
		echo '<span class="dashicons dashicons-external" aria-hidden="true"></span></a>';
	}
}

function render_item_status_column( $column, $id ): void {
	if ( 'llq_seo' !== $column && 'llq_geo' !== $column ) { return; }
	$post = get_post( $id );
	if ( ! $post || ! current_user_can( 'edit_post', $id ) || 'trash' === $post->post_status ) {
		echo '<span aria-label="不可编辑">—</span>';
		return;
	}
	if ( 'llq_geo' === $column ) {
		if ( 'attachment' === $post->post_type ) { return; }
		$target = current_user_can( 'edit_posts' ) ? geo_url( $id ) : get_edit_post_link( $id, 'raw' ) . '#llq-editor-geo';
		echo '<span class="llq-geo-cell" data-llq-geo-id="' . (int) $id . '"><a href="' . esc_url( $target ) . '">核对 GEO</a></span>';
		return;
	}
	render_item_light_link( $post, item_status_for_post( $post ), false );
}

function render_item_light_link( \WP_Post $post, array $result, bool $geo ): void {
	$id = $post->ID;
	$media = 'attachment' === $post->post_type;
	if ( $media && ! wp_attachment_is_image( $post ) ) {
		echo wp_kses_post( item_light_markup( $result ) );
		return;
	}
	$edit = get_edit_post_link( $id, 'raw' );
	$panel = $geo ? 'geo' : 'seo';
	$url = $edit ? ( $media ? $edit . '#attachment_alt' : add_query_arg( 'llq_panel', $panel, $edit ) . '#llq-editor-' . $panel ) : '';
	$can_geo = ! $media && current_user_can( 'edit_posts' ) && route_public_post( $id );
	$destination = $geo && $can_geo ? geo_url( $id ) : $url;
	$title = trim( $post->post_title ) ?: '#' . (int) $id;
	$label = $media ? '图片替代文字' : ( $geo ? 'GEO 核验' : 'SEO 检查' );
	?>
	<a class="llq-light-open" href="<?php echo esc_url( $destination ); ?>" aria-label="<?php echo esc_attr( $title . ' · ' . $label . ' · ' . $result[1] ); ?>" title="<?php echo esc_attr( wp_html_excerpt( $result[2][0] ?? '', 96, '…' ) ); ?>">
		<?php echo wp_kses_post( item_light_markup( $result ) ); ?><span class="llq-light-more" aria-hidden="true"></span>
	</a>
	<template class="llq-light-template">
		<div class="llq-light-heading">
			<strong><?php echo esc_html( $label ); ?></strong>
			<?php echo wp_kses_post( item_light_markup( $result ) ); ?>
			<button type="button" class="llq-light-close" aria-label="关闭"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
		</div>
		<h2 id="llq-light-title"><?php echo esc_html( $title ); ?></h2>
		<?php render_item_reasons( $result, (int) $id, $media, $geo ); ?>
		<div class="llq-light-actions">
			<?php if ( $geo && $can_geo ) : ?><a class="button button-primary" href="<?php echo esc_url( geo_url( $id ) ); ?>">核对 GEO</a><?php endif; ?>
			<?php if ( $url ) : ?><a class="button<?php echo $geo && $can_geo ? '' : ' button-primary'; ?>" href="<?php echo esc_url( $url ); ?>"><?php echo $media ? '编辑替代文字' : ( $geo ? '编辑事实与出处' : '编辑 SEO' ); ?></a><?php endif; ?>
			<?php if ( ! $geo && $can_geo ) : ?>
				<a class="button" href="<?php echo esc_url( geo_url( (int) $id ) ); ?>">核对 GEO</a>
			<?php endif; ?>
		</div>
	</template>
	<?php
}

function render_item_editor_status( $post, ?array $geo_report = null, ?array $samples = null ): void {
	if ( ! $post instanceof \WP_Post || 'auto-draft' === $post->post_status || ! current_user_can( 'edit_post', $post->ID ) ) { return; }
	$media = 'attachment' === $post->post_type;
	if ( $media ? ! wp_attachment_is_image( $post ) : ! in_array( $post->post_type, audit_content_types(), true ) ) { return; }
	$results = array( 'seo' => item_status_for_post( $post ) );
	if ( ! $media ) { $results['geo'] = geo_light_result( $post, $samples ?? geo_light_samples(), $geo_report ); }
	echo '<div class="llq-editor-lights">';
	foreach ( $results as $kind => $result ) :
		$geo = 'geo' === $kind;
	?>
	<details class="llq-light-editor"<?php echo $geo && in_array( $result[0], array( 'urgent', 'review' ), true ) ? ' open' : ''; ?>>
		<summary><?php echo $media ? '已保存的 Alt' : ( $geo ? 'GEO 核验' : '上次 SEO 检查' ); ?>　<?php echo wp_kses_post( item_light_markup( $result ) ); ?></summary>
		<?php render_item_reasons( $result, (int) $post->ID, $media, $geo ); ?>
	</details>
	<?php
	endforeach;
	echo '</div>';
}
