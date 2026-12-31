<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/archive-pagination.php';

function inspection_context( string $kind, string $label, ?int $object_id = null, ?int $content_id = null, string $key = '' ): array {
	return compact( 'kind', 'label', 'object_id', 'content_id', 'key' );
}

function inspection_content_context( int $id ): array {
	if ( ! $id ) { return inspection_context( 'home', '首页（最新文章）', null, 0, 'home' ); }
	if ( 'page' === get_option( 'show_on_front' ) && $id === (int) get_option( 'page_on_front' ) ) {
		return inspection_context( 'static_home', '静态首页', $id, $id, 'content:' . $id );
	}
	if ( 'page' === get_option( 'show_on_front' ) && $id === (int) get_option( 'page_for_posts' ) ) {
		return inspection_context( 'posts_archive', '文章列表页', $id, $id, 'content:' . $id );
	}
	$type = get_post_type( $id );
	$label = 'page' === $type ? '独立页面' : ( 'post' === $type ? '普通文章' : '自定义文章类型详情 · ' . $type );
	return inspection_context( 'page' === $type ? 'page' : 'post', $label, $id, $id, 'content:' . $id );
}

/** 只读取已保存的 WordPress rewrite 规则。不会刷新规则或替换后台查询对象。 */
function inspection_url_query( string $url, array $rules ): array {
	$path = (string) wp_parse_url( $url, PHP_URL_PATH );
	$root = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	$relative = trim( substr( $path, strlen( rtrim( $root, '/' ) ) ), '/' );
	$from_path = array();
	foreach ( $rules as $pattern => $rewrite ) {
		if ( ! preg_match( '#^' . $pattern . '#', $relative, $matches ) && ! preg_match( '#^' . $pattern . '#', rawurldecode( $relative ), $matches ) ) { continue; }
		$parts = explode( '?', $rewrite, 2 );
		if ( isset( $parts[1] ) ) { parse_str( \WP_MatchesMapRegex::apply( $parts[1], $matches ), $from_path ); }
		break;
	}
	parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
	return array_filter( $query + $from_path, 'is_string' );
}

function inspection_context_matches_url( string $url, string $base, int $page, bool $archive ): bool {
	if ( '' === $base ) { return false; }
	if ( $page < 2 ) { return same_url( $url, $base ); }
	global $wp_rewrite;
	$parameter = $archive ? 'paged' : 'page';
	if ( same_url( $url, add_query_arg( $parameter, $page, $base ) ) ) { return true; }
	if ( false !== strpos( $base, '?' ) ) { return false; }
	$suffix = ( $archive ? $wp_rewrite->pagination_base . '/' : '' ) . $page;
	return same_url( $url, user_trailingslashit( trailingslashit( $base ) . $suffix, $parameter ) );
}

function inspection_url_term( array $vars ) {
	if ( ! empty( $vars['category_name'] ) ) { return get_category_by_path( $vars['category_name'] ); }
	if ( ! empty( $vars['cat'] ) && ctype_digit( $vars['cat'] ) ) { return get_term( (int) $vars['cat'], 'category' ); }
	if ( ! empty( $vars['tag'] ) ) { return get_term_by( 'slug', $vars['tag'], 'post_tag' ); }
	if ( ! empty( $vars['tag_id'] ) && ctype_digit( $vars['tag_id'] ) ) { return get_term( (int) $vars['tag_id'], 'post_tag' ); }
	foreach ( get_taxonomies( array(), 'objects' ) as $taxonomy ) {
		if ( ! is_taxonomy_viewable( $taxonomy ) ) { continue; }
		$slug = ( $vars['taxonomy'] ?? '' ) === $taxonomy->name ? ( $vars['term'] ?? '' ) : ( $taxonomy->query_var ? ( $vars[$taxonomy->query_var] ?? '' ) : '' );
		if ( '' !== $slug ) { return get_term_by( 'slug', basename( $slug ), $taxonomy->name ); }
	}
	return null;
}

function inspection_context_for_url( string $url ): array {
	$unknown = inspection_context( 'unknown', '对象未知或不支持' );
	if ( ! inspection_scope( $url ) ) { return inspection_context( 'unknown', '站外或不受支持的 URL' ); }
	// Map a confirmed secondary listing back to its page for previews only.
	$paging = public_paging_parts( $url );
	if ( ( $paging[2] ?? 1 ) > 1 && ! in_array( $paging[1], array( '/', 'page', 'paged' ), true ) ) {
		$base = explode( '?', $url, 2 )[0];
		$main = inspection_context_for_url( $base );
		if ( 'unknown' === $main['kind'] && archive_listing_path_key( $base ) !== $base ) {
			$main = inspection_context_for_url( archive_listing_path_key( $base ) );
		}
		$id = (int) ( $main['content_id'] ?? 0 );
		$listing = $id ? listing_for_url( $id, $url ) : array();
		if ( $listing ) {
			$main['label'] .= ' · 目录第 ' . $listing['number'] . ' 页';
			$main['paged'] = $listing['number'];
			$main['listing'] = $listing;
			$main['key'] .= ':page:' . $listing['number'];
			return $main;
		}
		if ( ! $id && ( ! empty( $main['taxonomy'] ) || 'post_type_archive' === $main['kind'] ) ) {
			$target = archive_listing_target( $main );
			if ( $target && archive_listing_path_key( $target['base'] ) === archive_listing_path_key( $base ) ) {
				$main['archive_key'] = $target['key'];
				$main['paged'] = $paging[2];
				$main['label'] .= ' · 目录第 ' . $paging[2] . ' 页';
				$main['key'] .= ':page:' . $paging[2];
				$main['archive_listing'] = archive_listing_for_url( $target, $url );
				return $main;
			}
		}
		return inspection_context( 'unknown', '目录分页 · 未确认主列表' ) + array( 'paged' => $paging[2] );
	}
	$rules = (array) get_option( 'rewrite_rules', array() );
	// Core stores escaped post names in lowercase. Keep the original URL in the HTTP trace.
	$url = request_target_key( $url );
	$vars = inspection_url_query( $url, $rules );
	$paged = (int) ( $vars['paged'] ?? 1 );
	if ( isset( $vars['s'] ) ) { return inspection_context( 'search', '搜索结果页' ); }
	if ( inspection_context_matches_url( $url, home_url( '/' ), $paged, true ) ) {
		$id = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		if ( ! $id || route_public_post( $id ) ) { return inspection_content_context( $id ); }
		return $unknown;
	}
	$term = inspection_url_term( $vars );
	if ( $term instanceof \WP_Term ) {
		$link = get_term_link( $term );
		if ( ! is_string( $link ) || ! inspection_context_matches_url( $url, $link, $paged, true ) ) { return $unknown; }
		$labels = array( 'category' => array( 'category', '分类归档' ), 'post_tag' => array( 'tag', '标签归档' ) );
		list( $kind, $label ) = $labels[$term->taxonomy] ?? array( 'taxonomy', '自定义分类法归档 · ' . $term->taxonomy );
		return inspection_context( $kind, $label, (int) $term->term_id, null, 'term:' . $term->taxonomy . ':' . $term->term_id )
			+ array( 'taxonomy' => $term->taxonomy, 'paged' => $paged, 'name' => $term->name, 'summary' => mb_substr( wp_strip_all_tags( $term->description ), 0, 240, 'UTF-8' ) );
	}
	$posts = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_for_posts' ) : 0;
	if ( $posts && route_public_post( $posts ) && inspection_context_matches_url( $url, (string) get_permalink( $posts ), $paged, true ) ) {
		return inspection_content_context( $posts );
	}
	if ( ! empty( $vars['post_type'] ) && is_post_type_viewable( $vars['post_type'] ) ) {
		$type = $vars['post_type'];
		if ( inspection_context_matches_url( $url, (string) get_post_type_archive_link( $type ), $paged, true ) ) {
			return inspection_context( 'post_type_archive', '文章类型归档 · ' . $type, null, null, 'archive:' . $type );
		}
	}
	// url_to_postid() can regenerate an absent rewrite cache. Guard it; plain query IDs need no rewrite.
	$id = (int) ( $vars['p'] ?? $vars['page_id'] ?? 0 );
	if ( ! $id && $rules ) { $id = url_to_postid( $url ); }
	if ( $id && route_public_post( $id ) && inspection_context_matches_url( $url, (string) get_permalink( $id ), (int) ( $vars['page'] ?? 1 ), false ) ) {
		return inspection_content_context( $id );
	}
	return $unknown;
}

function inspection_report_has_content( array $item ): bool {
	return isset( $item['context'] ) ? is_int( $item['context']['content_id'] ?? null ) : ( $item['standard'] ?? true );
}
