<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Preserve literal percent sequences while still using WordPress text sanitization. Never for URLs. */
function seo_plain_text( string $value, bool $multiline = false ): string {
	$sanitize = $multiline ? 'sanitize_textarea_field' : 'sanitize_text_field';
	if ( ! preg_match( '/%[a-fA-F0-9]{2}/', $value ) ) { return $sanitize( $value ); }
	$token = 'LLQPCT' . hash( 'sha256', $value ) . 'END';
	return str_replace( $token, '%', $sanitize( str_replace( '%', $token, $value ) ) );
}

function seo_textarea( string $value ): string {
	return seo_plain_text( $value, true );
}

/** Strip optional labels in the pattern, never in a substituted product name or title. */
function seo_template_omit( string $piece, string $token ): string {
	$label = preg_replace( '/^属性:/u', '', trim( $token, '{}' ) );
	$name = 'SKU' === $label ? '(?:货号\s*SKU|货号|SKU)' : preg_quote( $label, '~' );
	$field = '(?:' . $name . '\s*[：:]?\s*)?' . preg_quote( $token, '~' );
	$separator = '(?:\s*[,，、;；/|｜—–]\s*|\s+-\s+)';
	// Remove only wrappers belonging to the absent token. Preserve punctuation in actual values.
	$piece = preg_replace( '~\s*(?:（\s*' . $field . '\s*）|\(\s*' . $field . '\s*\)|【\s*' . $field . '\s*】|\[\s*' . $field . '\s*\])~iu', '', $piece );
	$piece = preg_replace( '~(^|[（(【\[])\s*' . $field . $separator . '~iu', '$1', $piece );
	return preg_replace( '~(?:' . $separator . ')?' . $field . '~iu', '', $piece );
}

/** Only expand named local values. No callbacks, shortcodes or arbitrary metadata. */
function seo_template_expand( string $pattern, array $values ): string {
	// A separator inside a bracketed group belongs to that group, not the whole title.
	$groups = '(?:（[^（）]*）|\([^()]*\)|【[^【】]*】|\[[^\[\]]*\])';
	$pieces = preg_split( '~' . $groups . '(*SKIP)(*F)|(\s*[|｜—–]\s*|\s+[-/]\s+)~u', $pattern, -1, PREG_SPLIT_DELIM_CAPTURE );
	$seen = array();
	$output = '';
	$context = false;
	foreach ( $pieces as $i => $piece ) {
		if ( $i % 2 ) { continue; }
		$tokens = array_filter( array_keys( $values ), static function ( $token ) use ( $piece ) { return false !== strpos( $piece, $token ); } );
		if ( $tokens && ! array_filter( array_intersect_key( $values, array_flip( $tokens ) ), 'strlen' ) ) { continue; }
		foreach ( $tokens as $token ) {
			if ( '' === trim( (string) $values[$token] ) ) { $piece = seo_template_omit( $piece, $token ); }
		}
		// Validate syntax before expansion: braces can be legitimate source text.
		if ( preg_match( '/[{}]/u', str_replace( array_keys( $values ), '', $piece ) ) ) { continue; }
		$text = trim( strtr( $piece, $values ) );
		if ( $output && $text === $values['{站点名称}'] && preg_match( '/(?:^|[\s\-–—|·:：])' . preg_quote( $text, '/' ) . '$/iu', $output ) ) { continue; }
		$key = seo_title_key( $text );
		if ( '' === $text || isset( $seen[$key] ) ) { continue; }
		foreach ( $tokens as $token ) {
			if ( '{站点名称}' !== $token && '' !== trim( (string) $values[$token] ) ) { $context = true; }
		}
		$seen[$key] = true;
		$output .= ( '' === $output ? '' : $pieces[$i-1] ) . $text;
	}
	return $context ? seo_plain_text( $output ) : '';
}

function seo_post_template( int $id, string $field, array $draft = array(), ?array $proposal = null ): string {
	$templates = $proposal ?? get_option( 'llq_seo_templates', array() );
	if ( ! $id || ! $templates || is_homepage_id( $id ) ) { return ''; }
	$post = get_post( $id );
	$pattern = $post ? ( $templates['post:' . $post->post_type][$field] ?? '' ) : '';
	if ( ! $pattern || ! owns_output( $field, $id ) || is_layout_type( $post->post_type ) ) { return ''; }
	$values = array(
		'{页面标题}' => $draft['name'] ?? $post->post_title,
		'{站点名称}' => get_option( 'blogname' ), '{目标词}' => $draft['focus'] ?? meta_value( $id, 'focus' ),
		'{分类}' => '', '{摘要}' => '', '{型号}' => '', '{品牌}' => '', '{SKU}' => '',
	);
	if ( false !== strpos( $pattern, '{摘要}' ) ) {
		$values['{摘要}'] = excerpt_text( $draft['excerpt'] ?? $post->post_excerpt );
		if ( '' === $values['{摘要}'] ) {
			$values['{摘要}'] = seo_body_excerpt( $draft['body'] ?? $post->post_content, $values['{页面标题}'] );
		}
	}
	if ( false !== strpos( $pattern, '{分类}' ) ) {
		foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $taxonomy ) {
			if ( ! $taxonomy->public || ! $taxonomy->hierarchical ) { continue; }
			$terms = get_the_terms( $id, $taxonomy->name );
			if ( $terms && ! is_wp_error( $terms ) ) { $values['{分类}'] = $terms[0]->name; break; }
		}
	}
	preg_match_all( '/\{属性:([^{}:\r\n]{1,80})\}/u', $pattern, $attributes );
	foreach ( $attributes[0] as $token ) { $values[$token] = ''; }
	if ( ( $attributes[0] || preg_match( '/\{(型号|品牌|SKU)\}/u', $pattern ) ) && 'product' === entity_kind( $id ) ) {
		$product = product_record( $post, $values['{页面标题}'] );
		if ( ! $product['conflicts'] ) {
			foreach ( $product['properties'] ?? array() as $property ) {
				$token = '{属性:' . $property['name'] . '}';
				if ( isset( $values[$token] ) ) { $values[$token] = $property['value']; }
			}
			foreach ( array( '型号' => 'model', '品牌' => 'brand', 'SKU' => 'sku' ) as $token => $key ) {
				$values['{' . $token . '}'] = $product[$key] ?? '';
			}
		}
	}
	$rendered = seo_template_expand( $pattern, $values );
	return $rendered === $values['{站点名称}'] ? '' : $rendered;
}

function seo_term_defaults( \WP_Term $term, array $values, ?array $proposal = null, ?array &$sources = null, bool $preview = false ): array {
	$sources = array( 'title' => '分类名称 + 站点名称', 'description' => '暂无分类说明' );
	$templates = $proposal ?? get_option( 'llq_seo_templates', array() );
	$template = $templates['term:' . $term->taxonomy] ?? array();
	foreach ( array( 'title', 'description' ) as $field ) {
		if ( ( isset( $values[$field] ) && '' !== $values[$field] ) || empty( $template[$field] ) || ! term_owns_output( $field, $term->taxonomy ) ) { continue; }
		$text = seo_template_expand( $template[$field], array( '{分类}' => $term->name, '{摘要}' => seo_body_excerpt( $term->description, $term->name ), '{站点名称}' => get_option( 'blogname' ) ) );
		if ( '' !== $text && get_option( 'blogname' ) !== $text ) {
			$values[$field] = $text;
			$sources[$field] = '类型模板';
		}
	}
	// A native description remains useful in the editor even if another component publishes it.
	if ( '' === ( $values['description'] ?? '' ) && '' !== trim( (string) $term->description )
		&& ( $preview || term_owns_output( 'description', $term->taxonomy ) ) ) {
		$description = seo_body_excerpt( $term->description, $term->name );
		if ( '' !== $description ) {
			$values['description'] = $description;
			$sources['description'] = '分类说明';
		} elseif ( $preview ) {
			$sources['description'] = '分类说明无可提取文字';
		}
	}
	return $values;
}

/** The term editor and public comparison share a preview. Neither path writes an override. */
function term_preview_defaults( \WP_Term $term ): array {
	$sources = array();
	$values = seo_term_defaults( $term, array(), null, $sources, true );
	if ( 'post_tag' === $term->taxonomy ) {
		$sources = array_map( static function ( $value ) { return str_replace( '分类', '标签', $value ); }, $sources );
	}
	return array(
		'title' => $values['title'] ?? seo_title_from_parts( array( 'title' => $term->name, 'site' => get_bloginfo( 'name', 'display' ) ) ),
		'description' => $values['description'] ?? '',
		'sources' => $sources,
	);
}

function term_preview_overrides( array $preview, array $saved ): array {
	foreach ( array( 'title', 'description' ) as $field ) {
		if ( is_string( $saved[$field] ?? null ) && '' !== trim( $saved[$field] ) ) {
			$preview[$field] = $saved[$field];
			$preview['sources'][$field] = '自定义';
		}
	}
	return $preview;
}

/** Site/type ownership and a sample's ownership are different scopes. Never extrapolate from three rows. */
function seo_template_delegated( string $key ): array {
	list( $kind, $name ) = explode( ':', $key, 2 );
	$settings = (array) get_option( 'llq_output_settings' );
	$blocked = array();
	foreach ( array( 'title' => '标题', 'description' => '描述' ) as $field => $label ) {
		$external = 'term' === $kind ? ! term_owns_output( $field, $name )
			: ( output_is_manually_delegated( $field, $settings ) || '' !== output_seo_provider() );
		if ( $external ) { $blocked[$field] = $label; }
	}
	return $blocked;
}
