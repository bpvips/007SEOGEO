<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Capture the old permalink before WordPress updates the slug or page hierarchy. No HTTP here. */
function register_path_changes(): void {
	notice_old_paths();
	$before = array();
	add_action( 'pre_post_update', static function ( $id, $data ) use ( &$before ) {
		$post = get_post( $id );
		if ( ! $post || 'publish' !== $post->post_status || ! empty( $post->post_password )
			|| ( ( $data['post_name'] ?? $post->post_name ) === $post->post_name && (int) ( $data['post_parent'] ?? $post->post_parent ) === (int) $post->post_parent )
			|| ! route_public_post( $id ) || is_layout_type( $post->post_type ) ) { return; }
		$url = route_destination( $id );
		if ( ! $url || false !== strpos( $url, '?' ) ) { return; }
		$before[$id] = maintenance_path( (string) wp_parse_url( $url, PHP_URL_PATH ) );
	}, 10, 2 );
	add_action( 'post_updated', static function ( $id ) use ( &$before ) {
		$old = $before[$id] ?? '';
		unset( $before[$id] );
		if ( ! $old ) { return; }
		$to = route_destination( $id );
		if ( ! $to || false !== strpos( $to, '?' ) ) { return; }
		$new = maintenance_path( (string) wp_parse_url( $to, PHP_URL_PATH ) );
		if ( ! $new || untrailingslashit( $old ) === untrailingslashit( $new ) ) { return; }
		$items = path_changes();
		$key = hash( 'sha256', $old );
		unset( $items[hash( 'sha256', $new )], $items[$key] );
		$items[$key] = array( 'post' => $id, 'path' => $old, 'time' => time(), 'token' => wp_generate_uuid4() );
		set_transient( 'llq_preview_paths', array_slice( $items, -40, null, true ), 30 * DAY_IN_SECONDS );
	}, 20 );
}

function path_changes(): array {
	$items = get_transient( 'llq_preview_paths' );
	if ( ! is_array( $items ) ) { return array(); }
	return array_filter( $items, static function ( $item ) {
		return is_array( $item ) && isset( $item['post'], $item['path'], $item['token'], $item['time'] )
			&& $item['time'] > time() - 30 * DAY_IN_SECONDS && route_public_post( (int) $item['post'] );
	} );
}

function path_change_probe( string $path ): int {
	if ( ! $path || $path !== maintenance_path( $path ) ) { return 0; }
	$url = \WP_Http::make_absolute_url( $path, home_url( '/' ) );
	if ( ! site_link_probe_path( $url ) ) { return 0; }
	$result = public_probe_get( $url, 4, 131072, array(
		'Cache-Control' => 'no-cache', 'X-LLQ-Link-Check' => link_probe_stamp( $path, intdiv( time(), 60 ) ),
	) );
	return is_wp_error( $result ) ? 0 : (int) wp_remote_retrieve_response_code( $result );
}

function path_change_handle( string $cmd, array $request ) {
	$items = path_changes();
	$key = maintenance_input( $request, 'key' );
	$item = $items[$key] ?? null;
	if ( ! $item || ! hash_equals( $item['token'], maintenance_input( $request, 'token' ) ) ) {
		return new \WP_Error( 'changed', '提醒已变更或过期，请重新核对。' );
	}
	if ( 'path_dismiss' === $cmd ) {
		unset( $items[$key] );
	} else {
		$target = route_destination( (int) $item['post'] );
		if ( ! $target || ! same_url( $target, maintenance_input( $request, 'destination' ) ) || route_lookup( $item['path'] ) ) {
			return new \WP_Error( 'changed', '目标已变化或旧路径已有规则，请核对当前地址。' );
		}
		if ( 'path_apply' === $cmd && ( 404 !== ( $item['code'] ?? null ) || time() - ( $item['checked'] ?? 0 ) > 1800 || $target !== ( $item['destination'] ?? '' ) ) ) {
			return new \WP_Error( 'changed', '请重新检测旧网址并确认目标。' );
		}
		$code = path_change_probe( $item['path'] );
		$items = path_changes();
		if ( ( $items[$key]['token'] ?? '' ) !== $item['token'] || route_destination( (int) $item['post'] ) !== $target ) {
			return new \WP_Error( 'changed', '检测期间网址有变化，请刷新页面。' );
		}
		if ( 'path_apply' === $cmd && 404 === $code ) {
			$created = route_create( $item['path'], (string) $item['post'] );
			if ( is_wp_error( $created ) ) { return $created; }
			unset( $items[$key] );
		} else {
			$items[$key] = array_merge( $item, array( 'destination' => $target, 'code' => $code, 'checked' => time(), 'token' => wp_generate_uuid4() ) );
		}
	}
	if ( ! set_transient( 'llq_preview_paths', $items, 30 * DAY_IN_SECONDS ) && $items !== get_transient( 'llq_preview_paths' ) ) { return maintenance_error(); }
	if ( 'path_apply' === $cmd && isset( $items[$key] ) ) { return new \WP_Error( 'changed', '旧网址未返回 404，未添加跳转。请返回核对。' ); }
	return true;
}

function render_path_changes(): void {
	$items = path_changes();
	if ( ! $items ) { return; }
	$open = 'path_check' === query_value( 'done' ) || 'path_apply' === query_value( 'done' );
	echo '<details class="llq-panel llq-moved" id="llq-moved"' . ( $open ? ' open' : '' ) . '><summary>网址变更 · ' . count( $items ) . ' 条提醒</summary><p>显示近 30 天最多 40 条。旧网址返回 404 后可添加 301。</p>';
	foreach ( array_reverse( $items, true ) as $key => $item ) {
		$target = route_destination( (int) $item['post'] );
		if ( ! $target ) { continue; }
		$fields = array( 'key' => $key, 'token' => $item['token'], 'destination' => $target );
		$existing = route_lookup( $item['path'] );
		$recent = $target === ( $item['destination'] ?? '' ) && time() - ( $item['checked'] ?? 0 ) <= 1800;
		$code = $recent ? (int) $item['code'] : null;
		$note = '待检测或已过期';
		if ( $existing ) { $note = '已有规则，请核对启停状态'; }
		elseif ( $recent ) {
			$note = $code ? 'HTTP ' . $code . ' · ' : '';
			if ( 404 === $code ) { $note .= '请核对新网址后添加 301'; }
			elseif ( $code >= 300 && $code < 400 ) { $note .= '已跳转，请核对现有去向'; }
			elseif ( $code >= 200 && $code < 300 ) { $note .= '仍可访问，请保留现有内容'; }
			else { $note .= '未确认 404，请稍后复查'; }
		}
		echo '<article><div><strong>' . esc_html( $item['path'] ) . '</strong> → <a href="' . esc_url( $target ) . '">' . esc_html( $target ) . '</a><p>' . esc_html( $note ) . '</p></div>';
		if ( ! $existing ) {
			maintenance_form( 'path_check', $fields );
			submit_button( $recent ? '重新检测' : '检测旧网址', 'secondary', 'submit', false ); echo '</form>';
			if ( 404 === $code ) {
				maintenance_form( 'path_apply', $fields );
				submit_button( '确认添加 301', 'primary', 'submit', false ); echo '</form>';
			}
		}
		maintenance_form( 'path_dismiss', $fields );
		submit_button( '忽略提醒', 'secondary', 'submit', false ); echo '</form></article>';
	}
	echo '</details>';
}

/** Record public paths only. Never fetch or redirect while terms/posts change. */
function notice_old_paths(): void {
	$terms = $posts = array();
	$remember = static function ( $url, $reason ) {
		if ( ! is_string( $url ) || ! $url || false !== strpos( $url, '?' ) || ! canonical_input( $url ) ) { return; }
		$path = maintenance_path( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		if ( ! $path ) { return; }
		$items = (array) get_transient( 'llq_preview_old_urls' );
		$key = hash( 'sha256', $path );
		unset( $items[$key] );
		$items[$key] = array( 'path' => $path, 'reason' => $reason, 'time' => time() );
		set_transient( 'llq_preview_old_urls', array_slice( $items, -40, null, true ), 30 * DAY_IN_SECONDS );
	};
	$before = static function ( $term_id, $taxonomy ) use ( &$terms ) {
		if ( ! is_taxonomy_viewable( $taxonomy ) || ! array_intersect( (array) get_taxonomy( $taxonomy )->object_type, managed_post_types() ) ) { return; }
		$terms[get_current_blog_id()][ $term_id ] = get_term_link( (int) $term_id, $taxonomy );
	};
	add_action( 'edit_terms', $before, 10, 2 );
	add_action( 'pre_delete_term', $before, 10, 2 );
	add_action( 'edited_term', static function ( $id, $tt, $taxonomy ) use ( &$terms, $remember ) {
		$old = $terms[get_current_blog_id()][$id] ?? null;
		unset( $terms[get_current_blog_id()][$id] );
		$new = get_term_link( (int) $id, $taxonomy );
		if ( is_string( $old ) && is_string( $new ) && ! same_url( $old, $new ) ) { $remember( $old, '分类或标签改址' ); }
	}, 10, 3 );
	add_action( 'delete_term', static function ( $id ) use ( &$terms, $remember ) {
		$remember( $terms[get_current_blog_id()][$id] ?? '', '分类或标签已删除' );
		unset( $terms[get_current_blog_id()][$id] );
	} );
	$watch = static function ( $id ) use ( &$posts ) {
		if ( route_public_post( $id ) ) { $posts[get_current_blog_id()][$id] = get_permalink( $id ); }
	};
	add_action( 'wp_trash_post', $watch );
	add_action( 'before_delete_post', $watch );
	$finish = static function ( $id ) use ( &$posts, $remember ) {
		$remember( $posts[get_current_blog_id()][$id] ?? '', '内容移入回收站或删除' );
		unset( $posts[get_current_blog_id()][$id] );
	};
	add_action( 'trashed_post', $finish );
	add_action( 'deleted_post', $finish );
	add_action( 'pre_post_update', static function ( $id, $data ) use ( $remember ) {
		$post = get_post( $id );
		if ( ! $post || ! is_post_type_hierarchical( $post->post_type ) || ! route_public_post( $id )
			|| ( ( $data['post_name'] ?? $post->post_name ) === $post->post_name && (int) ( $data['post_parent'] ?? $post->post_parent ) === (int) $post->post_parent ) ) { return; }
		$children = get_posts( array( 'post_type' => $post->post_type, 'post_status' => 'publish', 'has_password' => false, 'post_parent' => $id, 'numberposts' => 20 ) );
		$old = array();
		foreach ( $children as $child ) { $old[$child->ID] = get_permalink( $child ); }
		if ( ! $old ) { return; }
		add_action( 'post_updated', static function ( $updated ) use ( $old, $remember, $id ) {
			if ( (int) $id !== (int) $updated ) { return; }
			foreach ( $old as $child => $url ) {
				$new = get_permalink( $child );
				if ( $url && $new && ! same_url( $url, $new ) ) { $remember( $url, '父页面改址' ); }
			}
		}, 21 );
	}, 9, 2 );
}

function render_old_paths(): void {
	$items = array_filter( (array) get_transient( 'llq_preview_old_urls' ), static function ( $row ) {
		return ! empty( $row['path'] ) && $row['time'] > time() - 30 * DAY_IN_SECONDS && ! route_lookup( $row['path'] );
	} );
	if ( ! $items ) { return; }
	echo '<details class="llq-panel"><summary>可能失效的旧路径 · ' . count( $items ) . '</summary><p>近 30 天最多 40 条，父级变更最多检查 20 个直接子页。请先验证响应，避免统一跳转到首页。</p>';
	foreach ( array_reverse( $items ) as $row ) {
		echo '<p>' . esc_html( $row['reason'] . ' · ' . $row['path'] ) . '　<a href="' . esc_url( maintenance_url( 'paths', array( 'source' => $row['path'] ) ) . '#llq-path-rules' ) . '">填写规则</a></p>';
	}
	echo '</details>';
}
