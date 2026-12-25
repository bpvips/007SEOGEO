<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function register_sitemap(): void {
	add_filter( 'wp_sitemaps_post_types', static function ( $types ) {
		return array_diff_key( $types, array_flip( get_option( 'llq_map_exclusions', array() )['types'] ?? array() ) );
	} );
	add_filter( 'wp_sitemaps_taxonomies', static function ( $taxonomies ) {
		return array_diff_key( $taxonomies, array_flip( get_option( 'llq_map_exclusions', array() )['taxonomies'] ?? array() ) );
	} );
	add_filter( 'wp_sitemaps_taxonomies_query_args', static function ( $args, $taxonomy ) {
		$rules = get_option( 'llq_map_exclusions', array() );
		$ids = $rules['terms'][$taxonomy] ?? array();
		if ( in_array( $taxonomy, $rules['taxonomies'] ?? array(), true ) ) { $args['include'] = array( 0 ); return $args; }
		if ( ! $ids ) { return $args; }
		if ( ! empty( $args['include'] ) ) {
			$args['include'] = array_values( array_diff( wp_parse_id_list( $args['include'] ), $ids ) ) ?: array( 0 );
		} else {
			$args['exclude'] = array_merge( wp_parse_id_list( $args['exclude'] ?? array() ), $ids );
		}
		return $args;
	}, 20, 2 );
	add_filter( 'wp_sitemaps_posts_query_args', __NAMESPACE__ . '\\sitemap_query_args', 10, 2 );
}

/**
 * 只检查手动指定规范网址的内容。更改别名、父页面或永久链接结构后，
 * 原先指定的规范网址可能重新指向本页。
 */
function sitemap_alternate_ids( string $post_type ): array {
	if ( output_seo_provider() || output_is_manually_delegated( 'canonical', (array) get_option( 'llq_output_settings' ) ) ) { return array(); }
	return sitemap_metadata_exclusions( $post_type, array( 'key' => meta_key( 'canonical' ), 'compare' => 'EXISTS' ), static function ( $post ) {
		return has_local_alternate_canonical( $post->ID, (string) get_permalink( $post ) );
	} );
}

/** 只扫描保存了候选值的页面，再逐页核对实际负责方。 */
function sitemap_metadata_exclusions( string $post_type, array $clause, callable $exclude ): array {
	$excluded = array();
	$batch    = 250;
	$paged    = 1;

	do {
		$posts = get_posts(
			array(
				'post_type'              => $post_type,
				'post_status'            => 'publish',
				'has_password'           => false,
				'meta_query'             => array( $clause ),
				'posts_per_page'         => $batch,
				'paged'                  => $paged,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'update_post_meta_cache' => true,
				'update_post_term_cache' => meta_key( 'canonical' ) === $clause['key'],
			)
		);
		foreach ( $posts as $post ) {
			if ( $exclude( $post ) ) {
				$excluded[] = $post->ID;
			}
		}
		++$paged;
	} while ( count( $posts ) === $batch );

	return $excluded;
}

/** WordPress 使用同一组条件计算地图页数并读取每页内容。 */
function sitemap_query_args( array $args, string $post_type ): array {
	$args['has_password'] = false;
	$rules = get_option( 'llq_map_exclusions', array() );
	if ( in_array( $post_type, $rules['types'] ?? array(), true ) ) {
		$args['post__in'] = array( 0 );
		return $args;
	}
	$excluded = array_merge( sitemap_alternate_ids( $post_type ), $rules['posts'] ?? array() );
	if ( ! output_seo_provider() && ! output_is_manually_delegated( 'robots', (array) get_option( 'llq_output_settings' ) ) ) {
		$noindex = sitemap_metadata_exclusions( $post_type, array( 'key' => meta_key( 'noindex' ), 'value' => '1' ), static function ( $post ) {
			return has_local_noindex( $post->ID );
		} );
		$excluded = array_merge( $excluded, $noindex );
	}
	if ( $excluded ) {
		if ( ! empty( $args['post__in'] ) ) {
			// WP_Query 有包含名单时会忽略排除名单，需先求差集。
			$included         = array_diff( $args['post__in'], $excluded );
			$args['post__in'] = $included ? array_values( $included ) : array( 0 );
		} else {
			$args['post__not_in'] = array_merge( $args['post__not_in'] ?? array(), $excluded );
		}
	}

	return $args;
}

/** 每种内容类型提供首个子地图地址，地图索引列出其余分页。 */
function sitemap_links(): array {
	$links  = array( 'index' => '', 'children' => array() );
	$server = wp_sitemaps_get_server();
	if ( ! $server->sitemaps_enabled() ) {
		return $links;
	}

	$links['index'] = $server->index->get_index_url();
	$provider       = $server->registry->get_provider( 'posts' );
	if ( ! $provider ) {
		return $links;
	}

	$core_labels = array( 'post' => '文章', 'page' => '页面' );
	foreach ( $provider->get_object_subtypes() as $type => $object ) {
		$pages = $provider->get_max_num_pages( $type );
		if ( $pages < 1 ) {
			continue;
		}
		// 自定义类型沿用站点设置的名称，附上标识可区分同名类型。
		$label = $core_labels[ $type ] ?? sprintf( '%s（%s）', $object->labels->name, $type );
		if ( $pages > 1 ) {
			$label .= sprintf( ' · 第 1 页，共 %s 页', number_format_i18n( $pages ) );
		}
		$links['children'][ $label ] = $provider->get_sitemap_url( $type, 1 );
	}

	return $links;
}
