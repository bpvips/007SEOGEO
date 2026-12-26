<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/content-types.php';
require_once __DIR__ . '/measurements.php';
require_once dirname( __DIR__ ) . '/modules/products.php';
require_once dirname( __DIR__ ) . '/modules/product-sources.php';

/** A registry entry supplies a label and optional Q&A fields. Keys persist in drafts. */
function entity_types(): array {
	$types = array(
		'general' => array( 'label' => __( '通用页面', 'local-search-seo' ) ),
		'article' => array( 'label' => __( '文章', 'local-search-seo' ), 'schema' => 'Article', 'fields' => array( 'date' => '日期', 'exceptions' => '例外' ) ),
		'guide' => array( 'label' => __( '指南与知识库', 'local-search-seo' ), 'schema' => 'TechArticle', 'fields' => array( 'version' => '适用版本', 'audience' => '适用读者' ) ),
		'person' => array( 'label' => __( '个人资料', 'local-search-seo' ), 'schema' => 'Person' ),
		'organization' => array( 'label' => __( '组织介绍', 'local-search-seo' ), 'schema' => 'Organization' ),
		'brand' => array( 'label' => __( '品牌', 'local-search-seo' ), 'schema' => 'Brand' ),
		'place' => array( 'label' => __( '地点', 'local-search-seo' ), 'schema' => 'Place' ),
		'service' => array( 'label' => __( '服务', 'local-search-seo' ), 'schema' => 'Service', 'fields' => array( 'area' => '地区', 'audience' => '适用对象' ) ),
		'news' => array( 'label' => __( '新闻', 'local-search-seo' ), 'schema' => 'NewsArticle', 'fields' => array( 'date' => '发生时间', 'location' => '地点' ) ),
		'course' => array( 'label' => __( '课程', 'local-search-seo' ), 'schema' => 'Course', 'fields' => array( 'audience' => '适用学员', 'duration' => '时长' ) ),
		'software' => array( 'label' => __( '软件', 'local-search-seo' ), 'schema' => 'SoftwareApplication', 'fields' => array( 'platform' => '运行平台', 'version' => '版本' ) ),
		'event' => array( 'label' => __( '活动', 'local-search-seo' ), 'schema' => 'Event', 'fields' => array( 'date' => '活动时间', 'location' => '地点' ) ),
		'custom' => array( 'label' => __( '自定义对象', 'local-search-seo' ) ),
	);
	// Keep the legacy product schema available for already published Q&A even when the module is hidden.
	$types['product'] = product_entity_definition();
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- 保留已发布的 LLQ 实体类型注册接口。
	$extra = apply_filters( 'llq_seo_entity_types', array() );
	foreach ( (array) $extra as $key => $type ) {
		if ( ! is_array( $type ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', (string) $key ) || isset( $types[$key] ) || ! is_string( $type['label'] ?? null ) ) { continue; }
		$label = sanitize_text_field( $type['label'] );
		if ( '' === $label ) { continue; }
		$types[$key] = array( 'label' => $label );
		if ( is_string( $type['schema'] ?? null ) && preg_match( '/^[A-Z][a-zA-Z0-9]+$/D', $type['schema'] ) ) { $types[$key]['schema'] = $type['schema']; }
		foreach ( (array) ( $type['fields'] ?? array() ) as $field => $label ) {
			if ( is_string( $label ) && preg_match( '/^[a-z][a-z0-9_]{0,39}$/D', (string) $field ) && ! in_array( $field, array( 'prompt', 'answer', 'source' ), true ) ) {
				$types[$key]['fields'][$field] = sanitize_text_field( $label );
			}
		}
	}
	return $types;
}

function site_profile(): array {
	$data = (array) get_option( 'llq_site_profile', array() );
	return $data + array( 'type' => 'auto', 'name' => '', 'person_url' => '', 'person_image' => '', 'person_profiles' => array(), 'facts' => array(), 'modules' => array() );
}

function optional_module( string $key, int $id = 0 ): bool {
	$profile = site_profile();
	$mode = $profile['modules'][$key] ?? 'auto';
	if ( 'auto' !== $mode ) { return 'on' === $mode; }
	if ( 'product' === $key ) {
		return function_exists( 'WC' ) || ( $id && ( inferred_product_type( (string) get_post_type( $id ) ) || 'product' === meta_value( $id, 'schema_kind' ) || '' !== meta_value( $id, 'schema_model' ) ) );
	}
	if ( 'baidu' === $key ) {
		$settings = (array) get_option( 'llq_output_settings' );
		return ! empty( $settings['baidu'] ) || ! empty( $settings['date'] ) || 0 === strpos( get_locale(), 'zh' );
	}
	return true;
}

function entity_choices( int $id, string $saved = '' ): array {
	$choices = array_map( static function ( $type ) { return $type['label']; }, entity_types() );
	if ( ! optional_module( 'product', $id ) && 'product' !== $saved ) { unset( $choices['product'] ); }
	if ( '' !== $saved && ! isset( $choices[$saved] ) ) { $choices[$saved] = $saved; }
	return $choices;
}

function entity_kind( int $id ): string {
	$saved = meta_value( $id, 'schema_kind' );
	if ( '' !== $saved ) { return $saved; }
	$post_type = get_post_type( $id );
	$mapped = type_mapping( (string) $post_type )['kind'] ?? '';
	$type = $mapped ?: ( 'post' === $post_type ? 'article' : 'general' );
	if ( ! $mapped && optional_module( 'product', $id ) && ( inferred_product_type( (string) $post_type ) || '' !== meta_value( $id, 'schema_model' ) ) ) { $type = 'product'; }
	if ( 'layout' === $type || ( 'product' === $type && ! optional_module( 'product', $id ) ) ) { $type = 'general'; }
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- 现有站点适配器通过此接口分配页面类型。
	$type = apply_filters( 'llq_seo_content_kind', $type, $id, $post_type );
	return is_string( $type ) && isset( entity_types()[$type] ) ? $type : 'general';
}

/** Keep adjacent block labels distinct even in minified markup. */
function entity_text( string $html ): string {
	$text = wp_strip_all_tags( preg_replace( '~</?(?:td|th|tr|div|p|li|h[1-6]|dt|dd|br)\b[^>]*>~i', ' ', $html ) );
	return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
}

function entity_contains( string $body, string $value ): bool {
	if ( '' === $value ) { return false; }
	$left = preg_match( '/^[a-z0-9]/i', $value ) ? '(?<![a-z0-9])' : '';
	$right = preg_match( '/[a-z0-9]$/iD', $value ) ? '(?![a-z0-9])' : '';
	return 1 === preg_match( '/' . $left . preg_quote( $value, '/' ) . $right . '/iu', $body );
}

function clean_facts( $rows ): array {
	$facts = array();
	foreach ( array_slice( (array) $rows, 0, 12 ) as $row ) {
		if ( ! is_array( $row ) ) { continue; }
		$name = is_string( $row['name'] ?? null ) ? seo_plain_text( $row['name'] ) : '';
		$value = is_string( $row['value'] ?? null ) ? seo_plain_text( $row['value'] ) : '';
		if ( '' === $name || '' === $value ) { continue; }
		$source = schema_public_url( $row['source'] ?? '' );
		$facts[] = array( 'name' => mb_substr( $name, 0, 80 ), 'value' => mb_substr( $value, 0, 500 ), 'source' => strlen( $source ) <= 2048 ? $source : '' );
	}
	return $facts;
}

function entity_facts( int $id ): array {
	$rows = $id ? (array) get_post_meta( $id, meta_key( 'facts' ), true ) : array();
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- 保留既有外部事实提供方的扩展点。
	return clean_facts( apply_filters( 'llq_seo_entity_facts', $rows, $id ) );
}

function geo_profile_signature( array $profile ): string {
	return output_settings_signature( array( $profile, site_profile() ) );
}
