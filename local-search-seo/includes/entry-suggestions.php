<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Match real page titles, slugs and menu labels. Never construct a guessed path. */
function entry_page_kind( string $label ): string {
	$text = strtolower( trim( wp_strip_all_tags( $label ) ) );
	$text = (string) preg_replace( '/[\s_-]+/u', '', $text );
	if ( preg_match( '/(?:网站地图|站点地图|全站导航|站点导航|^(?:html)?sitemap$)/u', $text ) ) { return 'map'; }
	if ( preg_match( '/^(?:产品|商品|产品中心|产品目录|商品目录|全部产品|所有商品|商城|商店|资源库|课程目录|作品集|案例中心|products?|catalog(?:ue)?|shop|store|portfolio|courses|resources)$/u', $text ) ) { return 'catalog'; }
	if ( preg_match( '/^(?:新闻|资讯|文章|文章列表|内容中心|品牌内容中心|博客|新闻中心|最新动态|知识库|blog|news|journal|articles|insights)$/u', $text ) ) { return 'posts'; }
	return '';
}

function entry_suggestions( array $records ): array {
	$items = array();
	$add = static function ( $url, string $label, string $kind, int $priority ) use ( &$items ) {
		if ( ! is_string( $url ) || ! public_source_url( $url ) ) { return; }
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( preg_match( '~\.(?:xml|rss|pdf|json|zip|gz|jpg|svg|png|webp)/?$|/(?:feed|trackback|wp-content|wp-includes)(?:/|$)~i', $path ) ) { return; }
		$key = audit_link_key( $url, $url );
		if ( ! $key || ( isset( $items[$key] ) && $priority >= $items[$key]['priority'] ) ) { return; }
		$items[$key] = compact( 'label', 'kind', 'priority', 'url' ) + array( 'follow' => in_array( $kind, array( 'catalog', 'posts', 'term', 'archive' ), true ) );
	};
	$add( home_url( '/' ), '网站首页', 'home', 0 );
	$posts = (int) get_option( 'page_for_posts' );
	if ( 'page' === get_option( 'show_on_front' ) && $posts && route_public_post( $posts ) ) {
		$add( get_permalink( $posts ), '文章列表', 'posts', 4 );
	}
	$shop = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
	if ( $shop > 0 && route_public_post( $shop ) ) { $add( get_permalink( $shop ), '商店首页', 'catalog', 2 ); }
	$types = array( 'post' );
	foreach ( get_post_types( array( 'public' => true, '_builtin' => false ), 'objects' ) as $type ) {
		if ( ! is_post_type_viewable( $type ) || is_layout_type( $type->name ) ) { continue; }
		$types[] = $type->name;
		if ( ! $type->has_archive || empty( wp_count_posts( $type->name )->publish ) ) { continue; }
		$product = inferred_product_type( $type->name );
		$add( get_post_type_archive_link( $type->name ), $type->labels->name . ' · 全部内容', $product ? 'catalog' : 'archive', $product ? 2 : 5 );
	}

	// Bound discovery on large sites. Only published, unprotected page objects are eligible.
	$ids = get_posts( array(
		'post_type' => 'page', 'post_status' => 'publish', 'has_password' => false, 'numberposts' => 150,
		'fields' => 'ids', 'orderby' => array( 'menu_order' => 'ASC', 'ID' => 'ASC' ),
		'update_post_meta_cache' => false, 'update_post_term_cache' => false,
	) );
	$pages = array();
	if ( $ids ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 仅提取候选页面的标题与别名，按当前公开状态排除密码保护页面。
		$pages = $wpdb->get_results( $wpdb->prepare(
			"SELECT ID,post_title,post_name FROM {$wpdb->posts} WHERE post_status='publish' AND post_password='' AND ID IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')',
			array_map( 'absint', $ids )
		) );
	}
	$priority = array( 'map' => 1, 'catalog' => 3, 'posts' => 4 );
	foreach ( $pages as $page ) {
		$kind = entry_page_kind( $page->post_title ) ?: entry_page_kind( rawurldecode( $page->post_name ) );
		if ( $kind && route_public_post( $page->ID ) ) {
			$add( get_permalink( $page->ID ), $page->post_title ?: $page->post_name, $kind, $priority[$kind] );
		}
	}

	// Only suggest native menu objects. Custom actions and arbitrary user URLs are never preselected.
	foreach ( array_slice( array_unique( array_filter( (array) get_nav_menu_locations() ) ), 0, 3 ) as $menu ) {
		foreach ( array_slice( (array) wp_get_nav_menu_items( $menu, array( 'nopaging' => false, 'numberposts' => 40 ) ), 0, 40 ) as $item ) {
			if ( ! is_object( $item ) || 'post_type' !== $item->type || 'page' !== $item->object ) { continue; }
			$kind = entry_page_kind( $item->title );
			if ( $kind && route_public_post( $item->object_id ) ) {
				$add( get_permalink( $item->object_id ), $item->title, $kind, $priority[$kind] );
			}
		}
	}
	$taxonomies = array_filter( get_object_taxonomies( $types ), 'is_taxonomy_viewable' );
	$taxonomies = array_filter( $taxonomies, 'is_taxonomy_hierarchical' );
	if ( $taxonomies ) {
		$terms = get_terms( array( 'taxonomy' => array_values( $taxonomies ), 'hide_empty' => true, 'number' => 3, 'orderby' => 'count', 'order' => 'DESC' ) );
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) { $add( get_term_link( $term ), '分类 · ' . $term->name, 'term', 8 ); }
		}
	}
	foreach ( array_reverse( $records ) as $record ) {
		$page = public_paging_parts( $record['url'] );
		if ( ! $page || $page[2] <= 1 ) { $add( $record['url'], '上次检查的页面', 'previous', 7 ); }
	}
	uasort( $items, static function ( $a, $b ) { return $a['priority'] <=> $b['priority']; } );
	return array_slice( $items, 0, 8, true );
}

function render_entry_suggestions( array $records ): void {
	$items = entry_suggestions( $records );
	if ( ! $items ) { return; }
	$selected = 0;
	echo '<fieldset class="llq-entry-picker" data-entry-picker><legend>推荐入口</legend>';
	echo '<div class="llq-entry-options">';
	foreach ( $items as $key => $item ) {
		$default = $selected < 4 && $item['priority'] <= 5;
		if ( $default ) { ++$selected; }
		$record = $records[$key] ?? null;
		$label = $record ? ( ! empty( $record['historical'] ) ? '上次检查 ' : '近期检查 ' ) . wp_date( 'm-d H:i', $record['time'] ) : '尚未抽查';
		echo '<label><input type="checkbox" value="' . esc_attr( $item['url'] ) . '" data-follow="' . (int) $item['follow'] . '" ' . checked( $default, true, false ) . '>';
		echo '<span><strong>' . esc_html( $item['label'] ) . '</strong> <small>' . esc_html( $label ) . '</small><span>' . esc_html( rawurldecode( $item['url'] ) ) . '</span></span></label>';
	}
	echo '</div><button type="button" class="button button-primary" data-entry-start>检查所选入口</button> <span class="description">含目录分页，最多 20 页。只读，可停止。</span></fieldset>';
}
