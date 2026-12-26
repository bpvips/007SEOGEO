<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/**
 * Yield only editable body images, keeping all original occurrence numbers.
 * Artwork inside controls is reviewed in its component, including when a stale
 * bulk preview tries to address the thumbnail by its old ordinal.
 */
function image_bulk_nodes( \WP_HTML_Tag_Processor $tags ): \Generator {
	$index = 0;
	$container = '';
	$depth = 0;
	while ( $tags->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
		$name = $tags->get_tag();
		if ( $tags->is_tag_closer() ) {
			if ( $container === $name && 0 === --$depth ) { $container = ''; }
			continue;
		}
		if ( 'IMG' === $name ) { ++$index; }
		if ( $container ) {
			if ( $container === $name ) { ++$depth; }
			continue;
		}
		if ( 'BUTTON' === $name || in_array( strtolower( (string) $tags->get_attribute( 'role' ) ), array( 'button', 'link', 'tab', 'option', 'menuitem' ), true )
			|| ( 'A' === $name && ( $tags->get_attribute( 'aria-label' ) || $tags->get_attribute( 'aria-labelledby' ) || $tags->get_attribute( 'title' ) ) ) ) {
			if ( ! in_array( $name, array( 'IMG', 'INPUT', 'BR', 'HR', 'AREA', 'LINK', 'SOURCE', 'WBR' ), true ) ) {
				$container = $name;
				$depth = 1;
			}
			continue;
		}
		if ( 'IMG' === $name && null === $tags->get_attribute( 'alt' ) ) { yield $index; }
	}
}

/** Work on saved HTML occurrences. Keep explicit empty alt attributes and media metadata intact. */
function image_bulk_list( string $html, bool $with_preview = false ): array {
	$tags = new \WP_HTML_Tag_Processor( $html );
	$images = array();
	foreach ( image_bulk_nodes( $tags ) as $index ) {
		$src = $tags->get_attribute( 'src' );
		if ( ! is_string( $src ) || '' === trim( $src ) ) { continue; }
		$path = wp_parse_url( $src, PHP_URL_PATH );
		$label = is_string( $path ) && ! preg_match( '/^data:/i', $src ) ? mb_substr( rawurldecode( basename( $path ) ), 0, 120 ) : '内嵌图片';
		$images[$index] = $label;
		if ( $with_preview ) {
			$classes = (string) $tags->get_attribute( 'class' );
			$attachment = preg_match( '/(?:^|\s)wp-image-([1-9][0-9]*)(?:\s|$)/', $classes, $match ) ? (int) $match[1] : 0;
			$images[$index] = compact( 'label', 'attachment', 'src' );
		}
	}
	return $images;
}

/** Record only exact inserted byte ranges, so rollback restores even unusual whitespace. */
function image_bulk_patch( string $html, array $updates ): array {
	$tags = new \WP_HTML_Tag_Processor( $html );
	$ranges = array();
	foreach ( image_bulk_nodes( $tags ) as $index ) {
		if ( ! isset( $updates[$index] ) ) { continue; }
		if ( ! $tags->set_attribute( 'alt', $updates[$index] ) ) { return array(); }
		$next = $tags->get_updated_html();
		$length = strlen( $next ) - strlen( $html );
		$start = 0;
		$end = strlen( $html );
		while ( $start < $end && $next[$start] === $html[$start] ) { ++$start; }
		if ( $length < 1 || substr_replace( $next, '', $start, $length ) !== $html ) { return array(); }
		$ranges[] = array( $start, $length );
		$html = $next;
	}
	return count( $ranges ) === count( $updates ) ? array( $html, $ranges ) : array();
}

function image_bulk_preview( array $input ) {
	$changes = array();
	$total = 0;
	$pages = $input['images'] ?? array();
	if ( ! is_array( $pages ) || count( $pages ) > 20 ) { return new \WP_Error( 'images', '每批最多处理 20 页。' ); }
	foreach ( $pages as $id => $rows ) {
		if ( ! is_int( $id ) || $id < 1 || ! is_array( $rows ) || ! bulk_eligible( $id ) || is_layout_type( get_post_type( $id ) ) ) {
			return new \WP_Error( 'images', '内容不可编辑或不再公开。' );
		}
		$post = get_post( $id );
		$html = $post->post_content;
		if ( strlen( $html ) > 524288 ) { return new \WP_Error( 'size', '超过 512 KB 的正文请使用原编辑器。' ); }
		$hash = hash( 'sha256', $html );
		$values = $labels = array();
		$images = image_bulk_list( $html );
		foreach ( $rows as $index => $row ) {
			$alt = is_string( $row['alt'] ?? null ) ? seo_plain_text( $row['alt'] ) : '';
			$decorative = '1' === ( $row['decorative'] ?? '' );
			if ( '' === $alt && ! $decorative ) { continue; }
			if ( $decorative && '' !== $alt ) { return new \WP_Error( 'choice', '装饰图请清空说明，或取消装饰图勾选。' ); }
			if ( ! isset( $images[$index] ) || ! is_string( $input['source'][$id] ?? null ) || ! hash_equals( $hash, $input['source'][$id] ) ) {
				return new \WP_Error( 'changed', '正文或图片位置已变化，请刷新后重新选择。' );
			}
			if ( ++$total > 20 || mb_strlen( $alt ) > 300 ) { return new \WP_Error( 'size', '每批至多 20 张，说明至多 300 字。' ); }
			$values[$index] = $alt;
			$labels[$index] = '第 ' . $index . ' 张 · ' . $images[$index];
		}
		if ( ! $values ) { continue; }
		$patch = image_bulk_patch( $html, $values );
		if ( ! $patch ) { return new \WP_Error( 'html', '无法安全定位本页图片，请在原编辑器处理。' ); }
		$changes[] = array(
			'post' => $id, 'name' => $post->post_title, 'field' => 'image_alt', 'status' => 'preview',
			'before' => $hash, 'after' => hash( 'sha256', $patch[0] ), 'updates' => $values, 'labels' => $labels, 'ranges' => $patch[1],
		);
	}
	if ( ! $changes ) { return new \WP_Error( 'empty', '请至少填写一条图片说明，或明确勾选装饰图。' ); }
	$token = wp_generate_uuid4();
	return set_transient( bulk_preview_key( $token ), $changes, 30 * MINUTE_IN_SECONDS ) ? $token : maintenance_error();
}

/** Called inside the existing batch transaction. Lock the whole page before checking it. */
function image_bulk_write( array $row, bool $undo, bool $sqlite ): bool {
	global $wpdb;
	$id = (int) $row['post'];
	if ( ! function_exists( 'wp_check_post_lock' ) ) { require_once ABSPATH . 'wp-admin/includes/post.php'; }
	if ( ! bulk_eligible( $id ) || wp_check_post_lock( $id ) ) { return false; }
	$current = ( $sqlite
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 在批次事务中读最新正文及可见性，防止覆盖后续编辑。
		? $wpdb->get_row( $wpdb->prepare( "SELECT post_content,post_status,post_type,post_password FROM {$wpdb->posts} WHERE ID=%d", $id ), ARRAY_A )
		: $wpdb->get_row( $wpdb->prepare( "SELECT post_content,post_status,post_type,post_password FROM {$wpdb->posts} WHERE ID=%d FOR UPDATE", $id ), ARRAY_A ) );
	if ( $wpdb->last_error ) { throw new \RuntimeException(); }
	if ( ! $current || 'publish' !== $current['post_status'] || '' !== $current['post_password'] || is_layout_type( $current['post_type'] ) ) { return false; }
	$html = $current['post_content'];
	if ( ! hash_equals( $undo ? $row['after'] : $row['before'], hash( 'sha256', $html ) ) ) { return false; }
	if ( $undo ) {
		foreach ( array_reverse( $row['ranges'] ) as $range ) { $html = substr_replace( $html, '', $range[0], $range[1] ); }
	} else {
		if ( 'internal_link' === $row['field'] ) {
			if ( ! bulk_eligible( $row['target'] ) || get_permalink( $row['target'] ) !== $row['url'] ) { return false; }
			$patch = seo_link_patch( $html, $row['phrase'], $row['url'], get_permalink( $id ), $row['target'] );
		} else {
			$patch = image_bulk_patch( $html, $row['updates'] );
		}
		if ( ! $patch ) { return false; }
		$html = $patch[0];
	}
	if ( ! hash_equals( $undo ? $row['before'] : $row['after'], hash( 'sha256', $html ) ) ) { return false; }
	clean_post_cache( $id );
	if ( ! bulk_eligible( $id ) ) { return false; }
	$updated = wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $html ) ), true );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 保存后核对数据库实际正文，发现过滤器改写时回滚事务。
	if ( is_wp_error( $updated ) || ! $updated || $html !== $wpdb->get_var( $wpdb->prepare( "SELECT post_content FROM {$wpdb->posts} WHERE ID=%d", $id ) ) ) {
		throw new \RuntimeException( '图片保存结果与预览不同，已取消本批修改。' );
	}
	return true;
}

function render_image_bulk( string $selection ): void {
	$page = max( 1, (int) query_value( 'list_page' ) );
	$part = max( 1, (int) query_value( 'images_page' ) );
	$ids = array();
	$next = false;
	if ( '' !== $selection ) {
		$ids = array_slice( array_unique( array_map( 'absint', explode( ',', $selection ) ) ), 0, 20 );
	} else {
		$state = audit_state();
		if ( ! relation_ready( $state ) ) {
			echo '<p>请先完成<a href="' . esc_url( audit_screen_url() ) . '">网站检查</a>，或在检查列表中勾选页面进入。</p>';
			return;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 从自有检查快照按缺失 Alt 位和页码读取当前候选，避免全表载入。
		$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
			"SELECT post_id FROM {$wpdb->prefix}local_search_seo_audit_rows WHERE run_id=%d AND post_id>0 AND (findings & %d) <> 0 ORDER BY post_id LIMIT 11 OFFSET %d",
			$state['snapshot'], content_rules()['image_alt'][0], 10 * ( $page - 1 )
		) ) );
		if ( $wpdb->last_error ) { workspace_message( audit_db_error()->get_error_message(), 'error' ); return; }
		$next = count( $ids ) > 10;
		$ids = array_slice( $ids, 0, 10 );
	}
	echo '<section class="llq-panel"><h2>补充正文图片说明</h2><p>仅补缺少 Alt 属性的正文图片，留空跳过。已有空 Alt、按钮内的缩略图与已命名链接请在原组件核对。每批最多 20 张，不改媒体库。</p>';
	maintenance_form( 'image_preview' );
	$offset = 0;
	$shown = 0;
	foreach ( $ids as $id ) {
		if ( ! $id || ! bulk_eligible( $id ) || is_layout_type( get_post_type( $id ) ) ) { continue; }
		$post = get_post( $id );
		if ( strlen( $post->post_content ) > 524288 ) {
			echo '<p>' . esc_html( get_the_title( $post ) ) . ' 正文超过 512 KB，请在<a href="' . esc_url( get_edit_post_link( $id, 'raw' ) ) . '">原编辑器</a>处理。</p>';
			continue;
		}
		$images = image_bulk_list( $post->post_content, true );
		$header = false;
		foreach ( $images as $index => $image ) {
			if ( ++$offset <= 20 * ( $part - 1 ) || $shown >= 20 ) { continue; }
			if ( ! $header ) {
				echo '<h3><a target="_blank" rel="noopener" href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ?: '#' . $id ) . ' ↗</a></h3>';
				echo '<input type="hidden" name="source[' . (int) $id . ']" value="' . esc_attr( hash( 'sha256', $post->post_content ) ) . '">';
				$header = true;
			}
			++$shown;
			$prefix = 'images[' . $id . '][' . $index . ']';
			echo '<div class="llq-image-line">';
			$attachment = $image['attachment'];
			if ( $attachment && current_user_can( 'read_post', $attachment ) && wp_attachment_is_image( $attachment ) ) {
				$thumbnail = wp_get_attachment_image_url( $attachment, 'thumbnail' );
				if ( $thumbnail && canonical_input( $thumbnail ) ) {
					echo '<img src="' . esc_url( $thumbnail ) . '" alt="" loading="lazy" width="64" height="64" style="object-fit:contain">';
				}
			}
			echo '<label>第 ' . (int) $index . ' 张 · ' . esc_html( $image['label'] ) . '<input class="widefat" maxlength="300" type="text" name="' . esc_attr( $prefix . '[alt]' ) . '" placeholder="用一句话说明图片传达的信息"></label>';
			$suggestion = attachment_alt_suggestion( $attachment, $image['src'] );
			if ( '' !== $suggestion ) {
				echo '<button type="button" class="button" data-llq-media-alt="' . esc_attr( $suggestion ) . '">采用媒体库说明</button>';
			}
			echo '<label><input type="checkbox" name="' . esc_attr( $prefix . '[decorative]' ) . '" value="1"> 装饰图（空 Alt）</label></div>';
		}
	}
	if ( $shown ) { submit_button( '预览图片修改' ); }
	else { workspace_empty( '本组没有可补充的正文图片', '保留已有空 Alt。动态图库和模板图片请在原组件中处理。' ); }
	echo '</form>';
	$url = maintenance_url( 'bulk', array( 'mode' => 'images', 'ids' => $selection ) );
	if ( $part > 1 || $offset > $part * 20 ) { maintenance_nav( add_query_arg( 'list_page', $page, $url ), 'images_page', $part, $offset > $part * 20 ); }
	if ( $page > 1 || $next ) { maintenance_nav( $url, 'list_page', $page, $next ); }
	echo '<p><a href="' . esc_url( audit_screen_url( array( 'audit_issue' => 'image_alt' ) ) ) . '">返回网站检查并复查图片</a></p></section>';
}
