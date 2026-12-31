<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Only omit unchanged fields from nonce-checked saves. Older forms without markers still work. */
function seo_input_signature( string $value ): string {
	return hash( 'sha256', str_replace( array( "\r\n", "\r" ), "\n", $value ) );
}

function seo_unchanged_overrides( array $input, array $initial ): array {
	$keys = array();
	foreach ( array( 'title', 'description' ) as $field ) {
		if ( is_string( $initial[$field] ?? null ) && is_string( $input[$field] ?? null ) &&
			hash_equals( $initial[$field], seo_input_signature( $input[$field] ) ) ) {
			$keys[] = $field;
		}
	}
	return $keys;
}

function seo_title_from_parts( array $parts ): string {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- 复用 WordPress 核心标题分隔符过滤器。
	$sep   = apply_filters( 'document_title_separator', '-' );
	$title = implode( " $sep ", array_filter( $parts, 'strlen' ) );
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- 使预览与核心 wp_get_document_title 的最终过滤器一致。
	return html_entity_decode( apply_filters( 'document_title', $title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

/**
 * Read a bounded excerpt without rendering blocks, loading a template or running a shortcode.
 * Do not build a description from navigation, UI controls, hidden markup or the page heading.
 */
function seo_body_excerpt( string $raw, string $title = '' ): string {
	if ( '' === $raw ) { return ''; }
	// Keep the cost of parsing a large builder document bounded on frontend requests.
	if ( strlen( $raw ) > 131072 ) {
		$raw = substr( $raw, 0, 131072 );
		while ( '' !== $raw && ! preg_match( '//u', $raw ) ) {
			$raw = substr( $raw, 0, -1 );
			if ( strlen( $raw ) < 131068 ) { return ''; }
		}
	}
	if ( '' === trim( $raw ) ) { return ''; }
	if ( false === strpos( $raw, '<' ) ) {
		$first = preg_split( '/\R\s*\R/u', $raw, 2 );
		$lead = excerpt_text( $first[0] ?? '' );
		$text = $lead !== $title && seo_complete_intro( $lead ) ? $lead : excerpt_text( $raw );
		return $text === $title ? '' : seo_description_cut( $text );
	}
	// Several previews and sharing tags may request the exact same markup during one request.
	// Cache only short plain excerpts, never a DOM, a post object or a permanent site option.
	static $cache = array();
	$blog = function_exists( 'get_current_blog_id' ) ? get_current_blog_id() : 0;
	$key = hash( 'sha256', $blog . "\0" . $title . "\0" . $raw );
	if ( isset( $cache[$key] ) ) { return $cache[$key]; }
	$text = seo_excerpt_markup( $raw, $title );
	if ( count( $cache ) >= 24 ) { array_shift( $cache ); }
	$cache[$key] = $text;
	return $text;
}

/** A coherent introduction can stand on its own. Do not pad it with the following section. */
function seo_complete_intro( string $text ): bool {
	$enough = preg_match( '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', $text ) ? 32 : 72;
	return mb_strlen( $text, 'UTF-8' ) >= $enough && preg_match( '/[。！？.!?][”’」』"]?$/uD', $text );
}

/** Keep the established ceiling, preferring the last complete sentence on truncated copies. */
function seo_description_cut( string $text ): string {
	if ( mb_strlen( $text, 'UTF-8' ) < 160 ) { return $text; }
	$short = mb_substr( $text, 0, 160, 'UTF-8' );
	if ( preg_match( '/^(.+(?:[。！？!?]|\.(?=\s|$))[”’」』"]?)/u', $short, $match ) && seo_complete_intro( $match[1] ) ) {
		return $match[1];
	}
	return $short;
}

function seo_excerpt_markup( string $raw, string $title ): string {
	if ( ! class_exists( '\DOMDocument' ) ) {
		if ( preg_match( '~<(?:nav|aside|template|form|noscript|footer|header)\b|aria-hidden|data-nosnippet|\bhidden\b|display\s*:\s*none|visibility\s*:\s*hidden|breadcrumb~i', $raw ) ) { return ''; }
		return excerpt_text( $raw );
	}
	require_once __DIR__ . '/geo-navigation.php';
	require_once __DIR__ . '/core/content-types.php';
	$doc = new \DOMDocument();
	if ( ! @$doc->loadHTML( '<?xml encoding="UTF-8"?><html><body>' . $raw . '</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ) ) { return ''; }
	$xpath = new \DOMXPath( $doc );
	$body = $xpath->query( '//body' )->item( 0 );
	if ( ! $body ) { return ''; }
	remove_noncontent_nodes( $xpath, $body );
	geo_prune_navigation( $xpath, $body );
	foreach ( $xpath->query( './/*[@class or @role or @data-nosnippet]', $body ) as $node ) {
		if ( $node->hasAttribute( 'data-nosnippet' )
			|| preg_match( '/(?:^|[\s_-])(?:byline|kicker|post-meta|entry-meta|copyright|caption|cover-cap|photo-credit|share-buttons|screen-reader-text|sr-only|pagination|cta|toc|menu)(?:$|[\s_-])/i', $node->getAttribute( 'class' ) )
			|| in_array( strtolower( $node->getAttribute( 'role' ) ), array( 'complementary', 'banner', 'contentinfo', 'button' ), true ) ) {
			if ( $node->parentNode ) { $node->parentNode->removeChild( $node ); }
		}
	}
	foreach ( $xpath->query( './/br', $body ) as $br ) {
		$br->parentNode->replaceChild( $doc->createTextNode( ' ' ), $br );
	}
	foreach ( $xpath->query( './/aside | .//header | .//footer | .//button | .//select | .//textarea | .//iframe | .//pre | .//code | .//svg | .//figcaption | .//h1 | .//h2 | .//h3 | .//h4 | .//h5 | .//h6 | .//summary', $body ) as $skip ) {
		if ( $skip->parentNode ) { $skip->parentNode->removeChild( $skip ); }
	}
	$text = '';
	$fallback = '';
	$seen = 0;
	foreach ( $xpath->query( './/p | .//li[not(.//p or .//li)] | .//div[not(*)] | ./text()[normalize-space()]', $body ) as $node ) {
		if ( ++$seen > 128 ) { break; }
		if ( $xpath->query( './/a', $node )->length ) {
			$prose = '';
			foreach ( $xpath->query( './/text()[normalize-space() and not(ancestor::a)]', $node ) as $part ) {
				$prose .= $part->nodeValue;
			}
			// Ignore category counts, punctuation and links without an accompanying statement.
			if ( ! preg_match( '/\p{L}/u', $prose ) ) { continue; }
		}
		$line = excerpt_text( htmlspecialchars( $node->textContent, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) );
		if ( '' === $line || $line === $title || ! preg_match( '/[\p{L}\p{N}]/u', $line ) ) { continue; }
		if ( 'li' === $node->nodeName ) {
			if ( mb_strlen( $fallback, 'UTF-8' ) < 160 ) { $fallback = trim( $fallback . ' ' . $line ); }
			continue;
		}
		$text = trim( $text . ' ' . $line );
		if ( mb_strlen( $text, 'UTF-8' ) >= 160 || seo_complete_intro( $text ) ) { break; }
	}
	if ( '' === $text ) { $text = $fallback; }
	// Some editors wrap text solely in spans or blockquotes.
	if ( '' === $text && ! $seen && ! $xpath->query( './/a | .//table', $body )->length ) {
		$text = excerpt_text( (string) $doc->saveHTML( $body ) );
	}
	return $text === $title ? '' : seo_description_cut( $text );
}

/** Only use public product fields from the existing adapter, never guessed attributes. */
function seo_attribute_excerpt( \WP_Post $post, string $lead = '' ): string {
	if ( ! empty( $post->post_password ) || empty( $post->ID ) || empty( $post->post_type )
		|| ! function_exists( __NAMESPACE__ . '\entity_kind' ) || 'product' !== entity_kind( (int) $post->ID ) ) { return ''; }
	$name = seo_plain_text( (string) $post->post_title );
	if ( '' === $name || mb_strlen( $name, 'UTF-8' ) > 100 ) { return ''; }
	$data = product_record( $post );
	if ( $data['conflicts'] || ( empty( $data['model'] ) && ! $data['properties'] ) ) { return ''; }
	$summary = '' !== $lead ? $lead : $name;
	$properties = $data['properties'];
	if ( ! empty( $data['model'] ) ) {
		array_unshift( $properties, array( 'name' => '型号', 'value' => $data['model'] ) );
	}
	$count = 0;
	foreach ( $properties as $property ) {
		$key = $property['name'];
		$value = $property['value'];
		if ( '' === $value || '' === $key || preg_match( '/(?:库存|促销|优惠|价格|销量|评分|密钥|密码|口令|price|stock|rating|sales|sku|api[_ -]?key|secret|password|https?:|@|\[)/iu', $key . ' ' . $value ) ) { continue; }
		if ( false !== stripos( $summary, $value ) ) { continue; }
		$next = $summary . ( $count ? '，' : ' · ' ) . $key . '：' . $value;
		if ( mb_strlen( $next, 'UTF-8' ) > 160 ) { continue; }
		$summary = $next;
		if ( ++$count >= 3 ) { break; }
	}
	return $count ? $summary : '';
}

/** One fallback chain for the editor, previews, frontend and audits. Never materialize defaults in post meta. */
function seo_description_choice( int $id, ?\WP_Post $post, array $draft = array(), bool $use_home = true ): array {
	$home = is_homepage_id( $id );
	if ( $use_home && $home ) {
		$value = home_options()['description'];
		if ( '' !== $value ) { return array( $value, '首页设置' ); }
	}
	$value = seo_post_template( $id, 'description', $draft );
	if ( '' !== $value ) { return array( $value, '类型模板' ); }
	if ( $post ) {
		$value = excerpt_text( $draft['excerpt'] ?? $post->post_excerpt );
		if ( '' !== $value ) { return array( $value, '文章摘要' ); }
		$value = seo_body_excerpt( $draft['body'] ?? $post->post_content, $draft['name'] ?? $post->post_title );
		if ( '' === $value || brief_description( $value ) ) {
			$with_properties = seo_attribute_excerpt( $post, $value );
			if ( '' !== $with_properties ) {
				return array( $with_properties, '' === $value ? '公开商品属性' : '正文 + 商品属性' );
			}
		}
		if ( '' !== $value ) { return array( $value, '正文提取' ); }
	}
	if ( $home ) {
		$value = excerpt_text( (string) get_option( 'blogdescription', '' ) );
		if ( '' !== $value ) { return array( $value, '站点副标题' ); }
	}
	return array( '', '暂无可提取内容' );
}
