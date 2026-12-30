<?php
/**
 * 改编自 Slim SEO 4.11.7 的 src/MetaTags/{Context,Title,Description,CanonicalUrl}.php。
 * 上游版权：Copyright (C) 2010–2025 Tran Ngoc Tuan Anh. 许可证：GNU GPL v3。
 * 2026-12-01 改编：从本站读取设置和摘要。编辑器预览与公开页面共用取值规则，
 * 前台通过 WordPress 原生接口输出页头标签。
 */
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/pagination.php';
require_once __DIR__ . '/share-cards.php';
require_once __DIR__ . '/archive-pagination.php';

function register_frontend() {
	add_action( 'wp', __NAMESPACE__ . '\setup_archive_pagination', 25 );
	add_action( 'llq_seo_public_metadata', __NAMESPACE__ . '\output_share_cards' );
	add_action( 'wp', __NAMESPACE__ . '\\setup_frontend_request' );
}

function setup_frontend_request() {
	if ( is_feed() || is_embed() || is_preview() || is_404() ) {
		return;
	}
	if ( is_front_page() && is_home() ) {
		$id = 0; // 首页显示最新文章时，没有对应的页面编号。
	} elseif ( is_home() || is_singular() ) {
		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post || ! in_array( $post->post_type, managed_post_types(), true ) ) {
			return;
		}
		$id = $post->ID;
		if ( 'publish' !== $post->post_status || '' !== $post->post_password || has_local_noindex( $id ) ) {
			add_filter( 'wp_robots', __NAMESPACE__ . '\\request_noindex', 99 );
		}
		if ( 'publish' === $post->post_status && '' !== $post->post_password && defined( 'RANK_MATH_VERSION' ) ) {
			add_filter( 'rank_math/frontend/robots', __NAMESPACE__ . '\request_rank_math_noindex', 99 );
		}
		if ( 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return;
		}
	} else {
		return;
	}

	// Keep private and password-protected content safeguards above. Leave public metadata to the active suite.
	if ( output_seo_provider() ) { return; }

	if ( ! empty( social_profile( $id )['noimageindex'] ) && owns_output( 'robots', $id ) ) {
		add_filter( 'wp_robots', __NAMESPACE__ . '\\social_robots', 99 );
	}
	$listing = current_listing( $id );
	if ( owns_output( 'title', $id ) ) {
		add_filter( 'document_title_parts', static function ( $parts ) use ( $id, $listing ) {
			if ( empty( $parts['page'] ) && listing_suffix( $listing ) ) { $parts['page'] = listing_suffix( $listing ); }
			return customize_title_parts( $id, $parts );
		} );
	}
	// The theme and catalog both honor this field-specific filter. Keep their fallback
	// when no local value will be printed. Do not disable their other SEO hooks.
	$description = owns_output( 'description', $id ) ? trim( (string) resolve_description( $id ) ) : '';
	if ( $listing && owns_output( 'description', $id ) ) { $description = listing_description( $description, $listing ); }
	if ( '' !== $description ) {
		add_filter( 'llq_theme_description_meta_tag', '__return_false', 99 );
	}
	// 仅在接管页头的页面上替换 WordPress 的规范网址标签。
	if ( owns_output( 'canonical', $id ) ) { remove_action( 'wp_head', 'rel_canonical' ); }
	add_action( 'wp_head', static function () use ( $id, $description ) {
		$keywords = text_override( $id, 'keywords' );
		if ( '' !== $keywords && owns_output( 'keywords', $id ) ) {
			echo '<meta name="keywords" content="', esc_attr( $keywords ), '">', "\n";
		}
		if ( '' !== $description ) {
			echo '<meta name="description" data-llq-output="description" content="', esc_attr( $description ), '">', "\n";
		}
		$url = resolve_canonical( $id, true );
		if ( '' !== $url && owns_output( 'canonical', $id ) ) {
			echo '<link rel="canonical" data-llq-output="canonical" href="', esc_url( $url ), '">', "\n";
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- 兼容已有页头和分享标签监听器。
		do_action( 'llq_seo_public_metadata', $id );
	} );
}

function request_noindex( $robots ) {
	unset( $robots['index'], $robots['all'] );
	$robots['noindex'] = true;
	return $robots;
}

/** Rank Math renders its own meta tag and stores the index directive under the index key. */
function request_rank_math_noindex( array $robots ): array {
	foreach ( $robots as $key => $directive ) {
		if ( in_array( $directive, array( 'index', 'all', 'noindex' ), true ) ) { unset( $robots[$key] ); }
	}
	$robots['index'] = 'noindex';
	return $robots;
}

function is_homepage_id( $id ) {
	return 0 === $id || ( 'page' === get_option( 'show_on_front' ) && $id === (int) get_option( 'page_on_front' ) );
}

function text_override( $id, $key ) {
	$value = $id ? meta_value( $id, $key ) : '';
	if ( '' === $value && is_homepage_id( $id ) ) {
		$value = home_options()[ $key ];
	}
	return $value;
}

/**
 * 手填标题覆盖站点名称和副标题，分页时仍保留页码。
 * 留空时沿用 WordPress 标题，并检查站名是否重复。
 */
function customize_title_parts( $id, $parts, bool $ignore_post_override = false, array $draft = array() ) {
	$override = $ignore_post_override ? ( is_homepage_id( $id ) ? home_options()['title'] : '' ) : text_override( $id, 'title' );
	if ( '' === $override ) { $override = seo_post_template( $id, 'title', $draft ); }
	if ( '' !== $override ) {
		$parts['title'] = $override;
		unset( $parts['site'], $parts['tagline'] );
		return $parts;
	}

	$brand = html_entity_decode( $parts['site'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$title = html_entity_decode( $parts['title'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	// 若标题已以站名结尾，就无需再追加站名。
	if ( '' !== $brand && preg_match( '/(?:^|[\s\-–—|·:：])' . preg_quote( $brand, '/' ) . '\s*$/iu', $title ) ) {
		unset( $parts['site'] );
	}
	return $parts;
}

/** 返回标题的纯文本，默认预览第 1 页。 */
function resolve_title( $id, bool $ignore_post_override = false, ?string $draft_title = null, array $draft = array(), string $page_label = '' ) {
	$id   = (int) $id;
	$name = get_bloginfo( 'name', 'display' );
	if ( is_homepage_id( $id ) ) {
		$parts = array( 'title' => $name, 'tagline' => get_bloginfo( 'description', 'display' ) );
	} else {
		$parts = array( 'title' => $draft_title ?? get_post_field( 'post_title', $id, 'raw' ), 'site' => $name );
	}
	if ( '' !== $page_label ) { $parts['page'] = $page_label; }
	$parts = customize_title_parts( $id, $parts, $ignore_post_override, $draft );
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- 复用 WordPress 核心标题分隔符过滤器。
	$sep   = apply_filters( 'document_title_separator', '-' );
	$title = implode( " $sep ", array_filter( $parts, 'strlen' ) );
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- 使预览与核心 wp_get_document_title 的最终过滤器一致。
	return html_entity_decode( apply_filters( 'document_title', $title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

function resolve_description( $id ) {
	$id   = (int) $id;
	$post = $id ? get_post( $id ) : null;
	if ( $id && ( ! $post || '' !== $post->post_password ) ) {
		return '';
	}
	$manual = text_override( $id, 'description' );
	if ( '' !== $manual ) {
		return $manual;
	}
	$template = seo_post_template( $id, 'description' );
	if ( '' !== $template ) { return $template; }
	if ( $post ) {
		$excerpt = excerpt_text( $post->post_excerpt );
		if ( '' !== $excerpt ) {
			return $excerpt;
		}
		$excerpt = excerpt_text( $post->post_content );
		if ( '' !== $excerpt ) {
			return $excerpt;
		}
	}
	return is_homepage_id( $id ) ? excerpt_text( get_option( 'blogdescription', '' ) ) : '';
}

/**
 * 公开页面输出规范网址时，传入 $current_request 以识别当前页码。
 * 编辑器预览使用第 1 页地址，忽略当前请求的分页和跟踪参数。
 */
function resolve_canonical( $id, $current_request = false ) {
	$id = (int) $id;
	if ( $id && 'publish' !== get_post_status( $id ) ) {
		return '';
	}
	$url = $id ? (string) get_permalink( $id ) : home_url( '/' );
	if ( '' === $url ) {
		return '';
	}
	$override = $id ? canonical_input( meta_value( $id, 'canonical' ) ) : '';
	if ( '' !== $override && ! same_url( $override, $url ) ) {
		return $override;
	}
	if ( ! $current_request ) {
		return $url;
	}

	global $wp_rewrite;
	$listing = current_listing( $id );
	if ( $listing ) { return $listing['url']; }
	if ( is_home() ) {
		$page_number = (int) get_query_var( 'paged', 0 );
		if ( $page_number < 2 ) {
			return $url;
		}
		if ( ! $wp_rewrite->using_permalinks() ) {
			return add_query_arg( 'paged', $page_number, $url );
		}
		if ( ! $id && $wp_rewrite->using_index_permalinks() ) {
			$url = trailingslashit( $url ) . $wp_rewrite->index;
		}
		return trailingslashit( $url ) . user_trailingslashit( $wp_rewrite->pagination_base . '/' . $page_number, 'paged' );
	}
	// 静态首页的分页路径默认为 /page/N/，其他多页内容使用 /N/。
	$page_number = (int) get_query_var( 'page', 0 );
	if ( is_front_page() && $page_number > 1 && $wp_rewrite->using_permalinks() && ! get_query_var( 'cpage' ) ) {
		return trailingslashit( $url ) . user_trailingslashit( $wp_rewrite->pagination_base . '/' . $page_number, 'single_paged' );
	}
	return (string) wp_get_canonical_url( $id );
}

/** 只在能确认 WordPress 核心仍负责当前单页时，使用核心的规范网址。 */
function current_output_canonical( int $id, array $settings ): string {
	$owner = output_responsibility( 'canonical', $id, $settings );
	if ( 'local' === $owner['owner'] ) {
		return resolve_canonical( $id, true );
	}

	// 全站手工让权可以保留核心回调。已识别的外部规则并不证明核心负责。
	if ( ! $owner['manual'] || 'local' !== $owner['after_manual'] || ! $id || ! is_singular()
		|| get_queried_object_id() !== $id || false === has_action( 'wp_head', 'rel_canonical' ) ) {
		return '';
	}
	$url = wp_get_canonical_url( $id );
	return is_string( $url ) ? $url : '';
}
