<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/pagination.php';

/** Browser input may show Unicode or uppercase escape sequences. Preserve encoded separators and path case. */
function archive_listing_path_key( string $value ): string {
	return preg_replace_callback( '/%[a-f0-9]{2}|[\x80-\xff]/i', static function ( $part ) {
		return strtolower( '%' === $part[0][0] ? $part[0] : rawurlencode( $part[0] ) );
	}, $value );
}

/** Rebuild the address from the current site. Never use a submitted URL as a route. */
function archive_listing_target( array $context ): array {
	$key = $context['archive_key'] ?? $context['key'] ?? '';
	if ( ! is_string( $key ) ) { return array(); }
	$type = $taxonomy = '';
	$term_id = 0;
	if ( preg_match( '/^archive:([a-z0-9_-]{1,20})$/D', $key, $parts ) ) {
		$type = $parts[1];
		$object = get_post_type_object( $type );
		if ( ! $object || ! $object->has_archive || ! is_post_type_viewable( $object ) ) { return array(); }
		$base = get_post_type_archive_link( $type );
		$label = '内容类型归档 · ' . $object->labels->name;
	} elseif ( preg_match( '/^term:([a-z0-9_-]{1,32}):([1-9][0-9]*)$/D', $key, $parts ) ) {
		$taxonomy = $parts[1];
		$term_id = (int) $parts[2];
		if ( (string) $term_id !== $parts[2] || ! is_taxonomy_viewable( $taxonomy ) ) { return array(); }
		$term = get_term( $term_id, $taxonomy );
		if ( ! $term instanceof \WP_Term || $taxonomy !== $term->taxonomy ) { return array(); }
		$base = get_term_link( $term );
		$label = '分类归档 · ' . $term->name;
	} else { return array(); }
	if ( ! is_string( $base ) || ! $base || canonical_input( $base ) !== $base || false !== strpos( $base, '?' )
		|| same_url( $base, home_url( '/' ) ) ) { return array(); }
	return compact( 'key', 'base', 'type', 'taxonomy', 'term_id', 'label' );
}

/** Existing field grants are never inherited by another theme or plugin set. */
function archive_listing_environment(): string {
	$theme = wp_get_theme();
	$parent = $theme->parent();
	return hash( 'sha256', serialize( array(
		get_current_blog_id(), seo_card_environment(), get_template(), $theme->get( 'Version' ),
		$parent ? $parent->get( 'Version' ) : '', get_option( 'permalink_structure' ),
	) ) );
}

/** The catalog explicitly skips its archive canonical on its own component parameters only. */
function archive_catalog_pager( array $target ): bool {
	$module = 'Elementor\Modules\ProductCatalog\Module';
	$catalog = 'Elementor\Modules\ProductCatalog\Classes\Catalog_SEO';
	if ( ! class_exists( $module, false ) || ! class_exists( $catalog, false )
		|| ! is_callable( array( $catalog, 'enabled' ) ) || ! $catalog::enabled() ) { return false; }
	if ( $target['type'] ) { return defined( $module . '::CPT' ) && $target['type'] === $module::CPT; }
	return ( defined( $module . '::TAX_CAT' ) && $target['taxonomy'] === $module::TAX_CAT )
		|| ( defined( $module . '::TAX_TAG' ) && $target['taxonomy'] === $module::TAX_TAG );
}

function archive_listing_access( array $target ): array {
	$deny = static function ( string $reason ): array {
		return array( 'allowed' => false, 'title' => false, 'handoff' => false, 'reason' => $reason );
	};
	if ( empty( $target['key'] ) || ! get_option( 'blog_public' ) ) { return $deny( '请先确认公开归档及网站可见性。' ); }
	if ( output_seo_provider() || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' )
		|| defined( 'THE_SEO_FRAMEWORK_VERSION' ) ) { return $deny( '已检测到其他 SEO 插件，请在原组件核对分页输出。' ); }
	$settings = (array) get_option( 'llq_output_settings' );
	$route = output_responsibility( 'canonical', 0, $settings );
	if ( 'local' !== $route['after_manual'] ) { return $deny( '存在历史让权或其他组件分工，无法确认分页规范网址负责人。' ); }
	$title = owns_output( 'title', 0 );
	$tax = $target['taxonomy'];
	$catalog = archive_catalog_pager( $target );
	if ( $tax ) {
		if ( ! optional_module( 'taxonomies' ) ) { return $deny( '本站未开启分类和标签模块。' ); }
		if ( 'local' !== term_filtered_owner( 'canonical', $tax ) ) { return $deny( '分类规范网址已有其他负责人或分工未确认。' ); }
		$values = (array) get_term_meta( $target['term_id'], '_llq_term_search', true );
		if ( ! empty( $values['noindex'] ) || ! empty( $values['canonical'] ) ) {
			return $deny( '归档已有手填规范网址或不收录设置，请先核对原设置。' );
		}
		if ( in_array( $tax, array( 'category', 'post_tag' ), true ) && has_action( 'wp_head', 'llq_theme_archive_meta_tags' )
			&& function_exists( 'llq_theme_native_seo_enabled' ) && llq_theme_native_seo_enabled() ) {
			return $deny( '当前主题已负责此类归档的规范网址，请在主题中核对。' );
		}
		$title = $title && term_owns_output( 'title', $tax );
	}
	return array(
		'allowed' => true, 'title' => $title, 'handoff' => $route['manual'] || $catalog, 'reason' => '',
		'catalog' => $catalog,
	);
}

/** Bind an explicit scoped exception to this field's actual provider and copy. */
function archive_copy_owner( array $target, string $field ): string {
	$route = output_responsibility( $field, 0, (array) get_option( 'llq_output_settings' ) );
	if ( 'local' !== $route['after_manual'] || ( $target['taxonomy'] && 'local' !== term_filtered_owner( $field, $target['taxonomy'] ) ) ) { return ''; }
	$catalog_active = archive_catalog_pager( $target );
	$binding = array( $route['manual'], $catalog_active, get_option( 'blogname' ) );
	if ( 'description' === $field ) {
		// Only this adapter has a known switch to suppress the existing tag. Never buffer arbitrary themes.
		$catalog = 'Elementor\Modules\ProductCatalog\Classes\Catalog_SEO';
		if ( ! $catalog_active || ! defined( $catalog . '::OPTION' ) || false === has_action( 'wp_head', array( $catalog, 'render' ) ) ) { return ''; }
		$binding[] = defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '';
		if ( $target['term_id'] ) {
			$term = get_term( $target['term_id'], $target['taxonomy'] );
			if ( ! $term instanceof \WP_Term ) { return ''; }
			$binding[] = array( $term->name, $term->description );
		} else {
			$binding[] = get_option( $catalog::OPTION );
		}
	}
	return hash( 'sha256', serialize( $binding ) );
}

function archive_copy_label( string $description, int $number, int $total ): string {
	return sprintf( '第 %1$d 页，共 %2$d 页。%3$s', $number, $total, $description );
}

function archive_paging_query( string $query ): array {
	if ( ! preg_match( '/^([a-zA-Z0-9_-]{1,64})=([1-9][0-9]{0,5})$/D', $query, $match )
		|| (int) $match[2] < 2 || in_array( strtolower( $match[1] ), array( 'page', 'paged' ), true )
		|| ! pagination_parameter( $match[1] ) ) { return array(); }
	return array( $match[1], (int) $match[2] );
}

/** A preview and the frontend must agree on the exact archive, parameter and approval. */
function archive_listing_for_url( array $target, string $url, ?array $rule = null ): array {
	if ( empty( $target['key'] ) || empty( $target['base'] ) ) { return array(); }
	if ( null === $rule ) {
		$rules = get_option( 'llq_archive_listing_rules', array() );
		$rule = $rules[$target['key']] ?? array();
	}
	if ( ! is_array( $rule ) || true !== ( $rule['primary'] ?? null ) || true !== ( $rule['verified'] ?? null )
		|| $target['base'] !== ( $rule['base'] ?? null ) || ! is_int( $rule['total'] ?? null ) || $rule['total'] > 999999 ) { return array(); }
	$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
	$parts = archive_paging_query( $query );
	if ( ! $parts || $parts[0] !== ( $rule['key'] ?? null ) || $parts[1] > $rule['total']
		|| archive_listing_path_key( $url ) !== archive_listing_path_key( $target['base'] . '?' . $query ) ) { return array(); }
	$url = $target['base'] . '?' . $query;
	if ( canonical_input( $url ) !== $url ) { return array(); }
	$access = archive_listing_access( $target );
	if ( ! $access['allowed'] || $access['handoff'] !== ( $rule['handoff'] ?? false )
		|| ( ! empty( $access['catalog'] ) && 'llq_pg' !== $parts[0] && 0 !== strpos( $parts[0], 'llq_dir_' ) )
		|| ( $rule['environment'] ?? null ) !== archive_listing_environment() ) { return array(); }
	$description = '';
	$numbered = $access['title'] && ! empty( $rule['suffix'] );
	if ( ! empty( $rule['title_grant'] ) ) {
		if ( empty( $rule['suffix'] ) || $rule['title_grant'] !== archive_copy_owner( $target, 'title' ) ) { return array(); }
		$numbered = true;
	}
	if ( ! empty( $rule['description_grant'] ) ) {
		if ( $rule['description_grant'] !== archive_copy_owner( $target, 'description' ) ) { return array(); }
		if ( ! empty( $rule['description'] ) && is_string( $rule['description'] ) ) {
			$description = archive_copy_label( $rule['description'], $parts[1], $rule['total'] );
		}
	}
	return array(
		'url' => $url, 'number' => $parts[1], 'total' => $rule['total'],
		'suffix' => $numbered, 'template' => '', 'description' => $description,
	);
}

/** The header can request a short-lived proof only for this exact archive page. */
function archive_listing_receipt( string $identity, string $header ): void {
	if ( ! preg_match( '/^([0-9]{10}\.[a-f0-9-]{36})\.([a-f0-9]{32})$/D', $header, $match )
		|| abs( time() - (int) substr( $match[1], 0, 10 ) ) > 60 || is_user_logged_in()
		|| ! hash_equals( share_marker( 0, $match[1], 'archive-ask:' . $identity ), $match[2] ) ) { return; }
	// Observe actual hook execution without altering the unsigned page or publishing a preview.
	$title_seen = $description_seen = false;
	add_filter( 'document_title_parts', static function ( $parts ) use ( &$title_seen ) {
		if ( doing_action( 'wp_head' ) && empty( $parts['page'] ) ) { $title_seen = true; }
		return $parts;
	}, 97 );
	add_filter( 'llq_theme_description_meta_tag', static function ( $enabled ) use ( &$description_seen ) {
		if ( doing_action( 'wp_head' ) && $enabled ) { $description_seen = true; }
		return $enabled;
	}, 97 );
	add_action( 'wp_head', static function () use ( $match, $identity, &$title_seen, &$description_seen ) {
		echo '<meta name="llq-render" data-title="' . (int) $title_seen . '" data-description="' . (int) $description_seen .
			'" content="' . esc_attr( share_marker( 0, $match[1], 'archive-answer:' . $identity ) ) . '">' . "\n";
	}, 100 );
}

function setup_archive_pagination(): void {
	if ( empty( $_SERVER['QUERY_STRING'] ) || ! is_archive() || is_paged() || is_feed() || is_preview() || is_embed()
		|| is_search() || is_404() || is_author() || is_date() || (int) get_query_var( 'page' ) > 1 ) { return; }
	$query = filter_var( wp_unslash( $_SERVER['QUERY_STRING'] ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^[a-zA-Z0-9_-]{1,64}=[1-9][0-9]{0,5}$/D' ) ) );
	$parts = archive_paging_query( (string) $query );
	if ( ! $parts ) { return; }
	$object = get_queried_object();
	if ( $object instanceof \WP_Term && ( is_category() || is_tax() || is_tag() ) ) {
		$key = 'term:' . $object->taxonomy . ':' . $object->term_id;
	} elseif ( $object instanceof \WP_Post_Type && is_post_type_archive() ) {
		$key = 'archive:' . $object->name;
	} else { return; }
	$header = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_LLQ_CHECK'] ?? '' ) );
	$rules = get_option( 'llq_archive_listing_rules', array() );
	if ( ! $header && ! isset( $rules[$key] ) ) { return; }
	$target = archive_listing_target( array( 'key' => $key ) );
	if ( ! $target ) { return; }
	$uri = filter_var( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '~^/[^\s?#]{0,2048}\?[a-zA-Z0-9_-]+=[0-9]+$~D' ) ) );
	$path = wp_parse_url( $target['base'], PHP_URL_PATH ) . '?' . $query;
	if ( ! $uri || archive_listing_path_key( $uri ) !== archive_listing_path_key( $path ) ) { return; }
	if ( $header ) { archive_listing_receipt( $key . ':' . $parts[0] . ':' . $parts[1], $header ); }
	$page = archive_listing_for_url( $target, $target['base'] . '?' . $query );
	if ( ! $page ) { return; }
	if ( listing_suffix( $page ) ) {
		add_filter( 'document_title_parts', static function ( $title ) use ( $page ) {
			if ( empty( $title['page'] ) && false === strpos( implode( ' ', $title ), listing_suffix( $page ) ) ) {
				$title['page'] = listing_suffix( $page );
			}
			return $title;
		}, 98 );
	}
	$replace = false;
	if ( $page['description'] ) {
		// Suppress only this supported archive tag. A provider that already opted out stays silent.
		add_filter( 'llq_theme_description_meta_tag', static function ( $enabled ) use ( &$replace ) {
			if ( ! $enabled || ! doing_action( 'wp_head' ) ) { return $enabled; }
			$replace = true;
			return false;
		}, PHP_INT_MAX );
	}
	$blocked = false;
	add_filter( 'wp_robots', static function ( $directives ) use ( &$blocked ) {
		$blocked = ! empty( $directives['noindex'] ) || ! empty( $directives['none'] );
		return $directives;
	}, PHP_INT_MAX );
	add_action( 'wp_head', static function () use ( $page, &$blocked, &$replace ) {
		if ( $replace ) {
			echo '<meta name="description" data-llq-output="description" content="' . esc_attr( $page['description'] ) . '">' . "\n";
		}
		if ( $blocked ) { return; }
		foreach ( headers_list() as $line ) {
			if ( preg_match( '/^Link:.*\bcanonical\b|^X-Robots-Tag:.*\b(?:noindex|none)\b/i', $line ) ) { return; }
		}
		echo '<link rel="canonical" data-llq-output="canonical" href="' . esc_url( $page['url'] ) . '">' . "\n";
	}, 99 );
}
