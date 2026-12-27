<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function image_map_enabled(): bool {
	return ! empty( get_option( 'llq_image_map', array() )['enabled'] ) && get_option( 'blog_public' ) && ! output_seo_provider();
}

function register_image_map( $server ): void {
	if ( ! image_map_enabled() || ! $server->sitemaps_enabled() || ! $server->registry->get_provider( 'posts' ) ) { return; }
	require_once __DIR__ . '/image-provider.php';
	$server->registry->add_provider( 'llqimages', new Image_Provider() );
}

/** Restrict the custom serializer to our registered provider. WP's stock renderer does not serialize image:image. */
function render_image_map(): void {
	if ( 'llqimages' !== get_query_var( 'sitemap' ) || get_query_var( 'sitemap-stylesheet' ) ) { return; }
	$server = wp_sitemaps_get_server();
	$provider = $server->registry->get_provider( 'llqimages' );
	if ( ! $provider instanceof Image_Provider ) { return; }
	$page = get_query_var( 'paged' );
	$type = get_query_var( 'sitemap-subtype' );
	$entries = array();
	if ( image_map_enabled() && $server->sitemaps_enabled() && is_string( $type ) && is_scalar( $page ) && preg_match( '/^[1-9]\d{0,7}$/D', (string) $page ) ) {
		$entries = $provider->get_url_list( (int) $page, $type );
	}
	if ( ! $entries ) {
		if ( $provider->temporary ) {
			status_header( 503 );
			header( 'Retry-After: 60' );
		} else {
			status_header( 404 );
		}
		nocache_headers();
		exit;
	}
	status_header( 200 );
	header( 'Content-Type: application/xml; charset=UTF-8' );
	echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
	echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">';
	foreach ( $entries as $entry ) {
		echo "\n<url><loc>" . esc_xml( $entry['loc'] ) . '</loc>';
		foreach ( $entry['images'] as $image ) {
			echo '<image:image><image:loc>' . esc_xml( $image ) . '</image:loc></image:image>';
		}
		echo '</url>';
	}
	echo "\n</urlset>";
	exit;
}

function image_map_cache_key( string $type ): string {
	return 'llq_preview_imgmap_' . md5( $type );
}

function image_map_schedule( string $type ): void {
	$args = array( $type );
	if ( ! wp_next_scheduled( 'local_search_seo_refresh_image_map', $args ) ) {
		wp_schedule_single_event( time() + 10, 'local_search_seo_refresh_image_map', $args );
	}
}

function image_map_background( string $type ): void {
	if ( ! image_map_enabled() ) { return; }
	$provider = wp_sitemaps_get_server()->registry->get_provider( 'llqimages' );
	if ( $provider instanceof Image_Provider ) { $provider->get_max_num_pages( $type ); }
}

function image_map_dirty( string $type ): void {
	$key = image_map_cache_key( $type );
	set_transient( $key . '_dirty', wp_generate_uuid4(), 2 * DAY_IN_SECONDS );
	if ( image_map_enabled() && ( get_transient( $key . '_ready' ) || get_transient( $key . '_job' ) ) ) { image_map_schedule( $type ); }
}

function image_map_pending( string $type ): bool {
	$key = image_map_cache_key( $type );
	$ready = get_transient( $key . '_ready' );
	return get_transient( $key . '_job' ) || ( $ready && $ready['dirty'] !== (string) get_transient( $key . '_dirty' ) );
}

function image_map_invalidate( $post_id, $post ): void {
	if ( ! image_map_enabled() || ! $post instanceof \WP_Post || 'revision' === $post->post_type ) { return; }
	if ( 'attachment' === $post->post_type ) {
		clear_image_map_cache();
	} elseif ( in_array( $post->post_type, managed_post_types(), true ) ) {
		image_map_dirty( $post->post_type );
	}
}

function image_map_meta_change( $meta_id, $post_id, $key ): void {
	if ( in_array( $key, array( '_thumbnail_id', '_product_image_gallery', '_wp_attached_file', '_wp_attachment_metadata', meta_key( 'social' ), meta_key( 'canonical' ), meta_key( 'noindex' ) ), true ) && image_map_enabled() ) {
		image_map_invalidate( $post_id, get_post( $post_id ) );
	}
}

function clear_image_map_cache(): void {
	foreach ( managed_post_types() as $type ) { image_map_dirty( $type ); }
}

function image_map_register_hooks(): void {
	add_action( 'local_search_seo_refresh_image_map', __NAMESPACE__ . '\image_map_background' );
	foreach ( array( 'llq_image_map', 'llq_output_settings', 'llq_site_profile', 'llq_map_exclusions' ) as $option ) {
		add_action( 'update_option_' . $option, __NAMESPACE__ . '\\clear_image_map_cache' );
	}
	add_action( 'wp_sitemaps_init', __NAMESPACE__ . '\register_image_map', 20 );
	add_action( 'template_redirect', __NAMESPACE__ . '\render_image_map', 8 );
	add_action( 'clean_post_cache', __NAMESPACE__ . '\image_map_invalidate', 10, 2 );
	foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
		add_action( $hook, __NAMESPACE__ . '\image_map_meta_change', 10, 3 );
	}
}

function render_image_map_settings(): void {
	$settings = (array) get_option( 'llq_image_map', array() );
	$on = ! empty( $settings['enabled'] );
	$server = wp_sitemaps_get_server();
	$provider = $server->registry->get_provider( 'llqimages' );
	echo '<h2>图片 XML 地图</h2>';
	if ( 'map' === query_value( 'llq_saved' ) ) { workspace_message( '图片地图设置已保存。' ); }
	if ( output_seo_provider() || ! $server->sitemaps_enabled() || ! get_option( 'blog_public' ) || ! $server->registry->get_provider( 'posts' ) ) {
		if ( ! $on ) {
			echo '<p>未启用。当前由其他组件管理，或 WordPress 核心地图不可用。</p>';
			return;
		}
		echo '<p>图片地图已暂停。请核对核心地图、输出分工和站点可见性。</p>';
	} elseif ( $on && $provider instanceof Image_Provider ) {
		echo '<p>已启用 · <a href="' . esc_url( $server->index->get_index_url() ) . '" target="_blank" rel="noopener">查看核心地图索引</a>。查找 llqimages 子地图。</p>';
	} elseif ( $on ) {
		echo '<p>图片地图未能注册，请检查地图组件。</p>';
	} else {
		echo '<p>未启用。其他组件已提供图片地图时，无需重复开启。</p>';
	}
	echo '<details><summary>收录范围</summary><p>仅列出公开页面及可核对的本站媒体库图片。不会创建附件详情页。可在「分享与图片」排除单页。</p><p>此开关不影响常规站点地图和图片说明检查。</p></details>';
	if ( $on && $provider instanceof Image_Provider ) {
		foreach ( $provider->get_object_subtypes() as $slug => $subtype ) {
			$job = get_transient( image_map_cache_key( $slug ) . '_job' );
			if ( ! is_array( $job ) ) { continue; }
			echo '<p role="status">' . esc_html( sprintf( '%s 图片地图已扫描 %d 条。由 WordPress 定时任务分批继续，也可以重新打开地图索引推进。完成前沿用上一份完整清单，首次生成时请稍后再查。', $slug, $job['offset'] ) ) . '</p>';
		}
		$report = (array) get_transient( 'llq_sitemap_' . get_current_user_id() );
		$sample = (array) ( $report['image_map'] ?? array() );
		$recent = ( $report['time'] ?? 0 ) > time() - HOUR_IN_SECONDS && ( $report['scope'] ?? array() ) === get_option( 'llq_map_exclusions', array() );
		if ( $recent && ! empty( $sample['total'] ) ) {
			echo '<p>' . esc_html( sprintf( '本次完整读取 %d / %d 份本站图片子地图。', $sample['sampled'], $sample['total'] ) ) . '</p>';
		} else {
			echo '<p>请先检测地图，再核对图片地图覆盖情况。</p>';
		}
		echo '<p><a href="' . esc_url( coverage_url() ) . '">对照页面与图片地图</a></p>';
	}
	social_form( 'map', $settings, $on ? '停止将图片子地图列入核心地图？' : '将符合条件的本站图片列入公开 XML 子地图？请确认其他组件没有生成图片地图。' );
	echo '<input type="hidden" name="images" value="' . ( $on ? 'off' : 'on' ) . '">';
	echo '<button class="button" type="submit">' . ( $on ? '关闭图片地图' : '开启图片地图' ) . '</button></form>';
}
