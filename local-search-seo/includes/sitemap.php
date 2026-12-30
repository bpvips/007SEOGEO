<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

// Preserve saved rules during a switch without applying them to another suite's sitemap.
function sitemap_active_exclusions(): array {
	$rules = (array) get_option( 'llq_map_exclusions', array() );
	return $rules && output_seo_provider() ? array() : $rules;
}

// Unresolvable exclusions are exact path rules. Never fetch them or guess a term from its slug.
function map_literal_allowed( string $url ): bool {
	if ( strlen( $url ) > 2048 || ! inspection_scope( $url ) || ! coverage_safe_url( $url ) ) { return false; }
	$path = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
	return '' !== trim( $path, '/' ) && ! same_url( $url, home_url( '/' ) ) &&
		! preg_match( '~(?:^|/)\.{1,2}(?:/|$)|//~', $path ) &&
		! preg_match( '~[?#]~', $url );
}

function map_literal_filter( $entries, $subtype, $page ) {
	static $reading = false;
	if ( $reading || ! $subtype ) { return $entries; }
	$urls = sitemap_active_exclusions()['urls'] ?? array();
	if ( ! $urls ) { return $entries; }
	$group = 'wp_sitemaps_posts_pre_url_list' === current_filter() ? 'posts' : 'taxonomies';
	$provider = wp_sitemaps_get_server()->registry->get_provider( $group );
	$core = 'posts' === $group ? 'WP_Sitemaps_Posts' : 'WP_Sitemaps_Taxonomies';
	if ( ! $provider || get_class( $provider ) !== $core ) { return $entries; }
	if ( null === $entries ) {
		$reading = true;
		try {
			$entries = $provider->get_url_list( $page, $subtype );
		} finally {
			$reading = false;
		}
	}
	if ( ! is_array( $entries ) ) { return $entries; }
	$paths = array();
	foreach ( $urls as $url ) {
		if ( is_string( $url ) ) { $paths[ untrailingslashit( $url ) ] = true; }
	}
	return array_values( array_filter( $entries, static function ( $row ) use ( $paths ) {
		return ! isset( $paths[ untrailingslashit( (string) ( $row['loc'] ?? '' ) ) ] );
	} ) );
}

// Core counts rows before entry filters run. Do not advertise an empty trailing page.
// Probe at most N+1 items per subtype for N literal exclusions, keeping core's offset.
function map_literal_pages( $total, $subtype ) {
	static $counting = false;
	if ( $counting || null !== $total || ! $subtype ) { return $total; }
	$rules = sitemap_active_exclusions()['urls'] ?? array();
	if ( ! $rules ) { return $total; }
	$posts = 'wp_sitemaps_posts_pre_max_num_pages' === current_filter();
	$group = $posts ? 'posts' : 'taxonomies';
	$provider = wp_sitemaps_get_server()->registry->get_provider( $group );
	if ( ! $provider || get_class( $provider ) !== ( $posts ? 'WP_Sitemaps_Posts' : 'WP_Sitemaps_Taxonomies' ) ) { return $total; }
	$counting = true;
	try {
		$pages = $provider->get_max_num_pages( $subtype );
		$hook = 'wp_sitemaps_' . $group . '_query_args';
		$remaining = count( $rules );
		while ( $pages > 0 && $remaining > 0 ) {
			$limit = static function ( $args, $type ) use ( $posts, $subtype, $pages, $remaining ) {
				if ( $type !== $subtype ) { return $args; }
				$key = $posts ? 'posts_per_page' : 'number';
				$size = (int) ( $args[$key] ?? 0 );
				if ( $size > $remaining ) {
					if ( $posts ) { $args['offset'] = $args['offset'] ?? ( $pages - 1 ) * $size; }
					$args[$key] = $remaining + 1;
				}
				return $args;
			};
			add_filter( $hook, $limit, PHP_INT_MAX, 2 );
			try {
				$entries = $provider->get_url_list( $pages, $subtype );
			} finally {
				remove_filter( $hook, $limit, PHP_INT_MAX );
			}
			if ( $entries ) { break; }
			--$pages;
			--$remaining;
		}
		return $pages;
	} finally {
		$counting = false;
	}
}

function register_sitemap(): void {
	add_filter( 'wp_sitemaps_posts_pre_max_num_pages', __NAMESPACE__ . '\map_literal_pages', PHP_INT_MAX, 2 );
	add_filter( 'wp_sitemaps_taxonomies_pre_max_num_pages', __NAMESPACE__ . '\map_literal_pages', PHP_INT_MAX, 2 );
	add_filter( 'wp_sitemaps_posts_pre_url_list', __NAMESPACE__ . '\map_literal_filter', PHP_INT_MAX, 3 );
	add_filter( 'wp_sitemaps_taxonomies_pre_url_list', __NAMESPACE__ . '\map_literal_filter', PHP_INT_MAX, 3 );
	add_filter( 'wp_sitemaps_post_types', static function ( $types ) {
		return array_diff_key( $types, array_flip( sitemap_active_exclusions()['types'] ?? array() ) );
	} );
	add_filter( 'wp_sitemaps_taxonomies', static function ( $taxonomies ) {
		return array_diff_key( $taxonomies, array_flip( sitemap_active_exclusions()['taxonomies'] ?? array() ) );
	} );
	add_filter( 'wp_sitemaps_taxonomies_query_args', static function ( $args, $taxonomy ) {
		$rules = sitemap_active_exclusions();
		$ids = $rules['terms'][$taxonomy] ?? array();
		if ( in_array( $taxonomy, $rules['taxonomies'] ?? array(), true ) ) { $args['include'] = array( 0 ); return $args; }
		if ( ! $ids ) { return $args; }
		if ( ! empty( $args['include'] ) ) {
			$args['include'] = array_values( array_diff( wp_parse_id_list( $args['include'] ), $ids ) ) ?: array( 0 );
		} else {
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- WordPress 分类地图分页前应用管理员明确指定的排除编号。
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
	return sitemap_metadata_exclusions( $post_type, array( 'key' => meta_key( 'canonical' ), 'compare' => 'EXISTS' ), static function ( $id ) {
		return has_local_alternate_canonical( $id, (string) get_permalink( $id ) );
	} );
}

/** 只扫描保存了候选值的页面，再逐页核对实际负责方。 */
function sitemap_metadata_exclusions( string $post_type, array $clause, callable $exclude ): array {
	$excluded = array();
	$batch    = 250;
	$paged    = 1;

	do {
		$ids = get_posts(
			array(
				'post_type'              => $post_type,
				'post_status'            => 'publish',
				'has_password'           => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- 地图仅分批选择存在相应 SEO 字段的内容编号，避免加载全站正文。
				'meta_query'             => array( $clause ),
				'posts_per_page'         => $batch,
				'paged'                  => $paged,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'cache_results'          => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		// WordPress loads all meta for a single key, including large builder documents.
		// Keep the ID query efficient, but hydrate only a small group at a time.
		foreach ( array_chunk( $ids, 16 ) as $chunk ) {
			$release = array();
			if ( ! wp_using_ext_object_cache() ) {
				$release['post_meta'] = array_keys( wp_cache_get_multiple( $chunk, 'post_meta' ), false, true );
			}
			if ( meta_key( 'canonical' ) === $clause['key'] ) {
				if ( ! wp_using_ext_object_cache() ) {
					$release['posts'] = array_keys( wp_cache_get_multiple( $chunk, 'posts' ), false, true );
				}
				_prime_post_caches( $chunk, true, false );
			}
			update_postmeta_cache( $chunk );
			foreach ( $chunk as $id ) {
				if ( $exclude( (int) $id ) ) { $excluded[] = (int) $id; }
			}
			// Never evict data already cached by another component or a persistent backend.
			foreach ( $release as $group => $new_ids ) {
				if ( $new_ids ) { wp_cache_delete_multiple( $new_ids, $group ); }
			}
		}
		++$paged;
	} while ( count( $ids ) === $batch );

	return $excluded;
}

/** WordPress 使用同一组条件计算地图页数并读取每页内容。 */
function sitemap_query_args( array $args, string $post_type ): array {
	// The image provider tests local noindex and canonical on each candidate and again before serving.
	$image_scope = ! empty( $args['_local_search_seo_image_scope'] );
	unset( $args['_local_search_seo_image_scope'] );
	// Core includes published posts protected by passwords. Keep this privacy guard even while switching.
	$args['has_password'] = false;
	$rules = sitemap_active_exclusions();
	if ( in_array( $post_type, $rules['types'] ?? array(), true ) ) {
		$args['post__in'] = array( 0 );
		return $args;
	}
	$excluded = array_merge( $image_scope ? array() : sitemap_alternate_ids( $post_type ), $rules['posts'] ?? array() );
	if ( ! $image_scope && ! output_seo_provider() && ! output_is_manually_delegated( 'robots', (array) get_option( 'llq_output_settings' ) ) ) {
		$noindex = sitemap_metadata_exclusions( $post_type, array( 'key' => meta_key( 'noindex' ), 'value' => '1' ), static function ( $id ) {
			return has_local_noindex( $id );
		} );
		$excluded = array_merge( $excluded, $noindex );
	}
	if ( $excluded ) {
		if ( ! empty( $args['post__in'] ) ) {
			// WP_Query 有包含名单时会忽略排除名单，需先求差集。
			$included         = array_diff( $args['post__in'], $excluded );
			$args['post__in'] = $included ? array_values( $included ) : array( 0 );
		} else {
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- 由核心地图查询先排除 noindex 和非首选地址，再进行计数与分页。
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
