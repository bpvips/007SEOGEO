<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** A page number is only a hint for diagnostics, never authority to publish a canonical. */
function pagination_parameter( string $key ): bool {
	if ( ! preg_match( '/^[a-zA-Z0-9_-]{1,64}$/D', $key ) ) { return false; }
	if ( preg_match( '/^(?:page|paged|llq_pg|product-page|query-(?:[0-9]{1,10}-)?page|[a-z0-9_-]+_page(?:d)?)$/iD', $key ) ) { return true; }
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Public 1.11 filter uses the full local-search-seo slug with underscores. Keep external pager integrations working.
	return in_array( $key, (array) apply_filters( 'local_search_seo_pagination_keys', array() ), true );
}

/** Report evidence, not a blanket duplicate-text rule. Never retain arbitrary query strings. */
function pagination_observation( array $fields, string $url ): array {
	$parts = public_paging_parts( $url );
	if ( ( $parts[2] ?? 1 ) < 2 || ! $fields ) { return array(); }
	$notes = array();
	$number = (int) $parts[2];
	$current = inspection_canonical_key( $url, '' );
	$canonical = '';
	$og = array();
	foreach ( $fields['Open Graph'] ?? array() as $tag ) {
		if ( preg_match( '/^og:url:\s*(.+)$/iD', $tag['value'] ?? '', $match ) ) { $og[] = inspection_canonical_key( $match[1], $url ); }
	}
	if ( 1 === count( $fields['canonical'] ?? array() ) || canonical_agreement( $fields['canonical'] ?? array() ) ) {
		$canonical = inspection_canonical_key( $fields['canonical'][0]['value'] ?? '', $url );
		if ( $canonical !== $current ) { $notes[] = '规范网址未指向当前分页，请核对列表是否独立。'; }
	} else {
		$notes[] = empty( $fields['canonical'] ) ? '未见规范网址。' : '出现多个规范网址。';
	}
	if ( count( $og ) > 1 ) { $notes[] = '存在多个 og:url。'; }
	if ( $og && ( $og[0] !== $current || ( $canonical && $og[0] !== $canonical ) ) ) {
		$notes[] = '分享地址 og:url 与本页或规范网址不一致。';
	}
	foreach ( $fields['schema'] ?? array() as $schema ) {
		foreach ( inspection_entities( $schema['value'] ?? '' ) as $node ) {
			if ( ! is_array( $node ) || ! array_intersect( array( 'WebPage', 'CollectionPage' ), inspection_schema_types( $node ) ) ) { continue; }
			if ( ! empty( $node['url'] ) && is_string( $node['url'] ) && inspection_canonical_key( $node['url'], $url ) !== $current ) {
				$notes[] = '网页结构化数据的 URL 与分页不一致。';
				break 2;
			}
		}
	}
	return array( 'number' => $number, 'notes' => $notes, 'canonical' => $canonical, 'og' => $og[0] ?? '' );
}

/**
 * A single administrator-confirmed independent list, or a provider that knows
 * the actual primary list and its last page. Never derive the last page from GET.
 */
function listing_for_url( int $id, string $url, ?array $rule = null ): array {
	if ( $id < 1 || ( 'page' === get_option( 'show_on_front' ) && $id === (int) get_option( 'page_for_posts' ) )
		|| ! get_option( 'blog_public' ) || ! route_public_post( $id ) || ! owns_output( 'canonical', $id )
		|| has_local_noindex( $id ) || '' !== meta_value( $id, 'canonical' ) ) { return array(); }
	$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
	if ( ! preg_match( '/^([a-zA-Z0-9_-]{1,64})=([1-9][0-9]{0,5})$/D', $query, $match )
		|| ! pagination_parameter( $match[1] ) || in_array( strtolower( $match[1] ), array( 'page', 'paged' ), true )
		|| ! canonical_input( $url ) ) { return array(); }
	if ( null === $rule ) {
		$stored = get_option( 'llq_listing_rules', array() );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Published full-slug filter from 1.11. Changing its prefix would detach site-specific listing rules.
		$rule = apply_filters( 'local_search_seo_listing_rule', $stored[$id] ?? array(), $id, $match[1] );
	}
	$number = (int) $match[2];
	$base = get_permalink( $id );
	if ( ! is_array( $rule ) || empty( $rule['primary'] ) || $match[1] !== ( $rule['key'] ?? '' )
		|| ! is_int( $rule['total'] ?? null ) || $rule['total'] > 999999 || $number < 2 || $number > $rule['total']
		|| ! $base || false !== strpos( $base, '?' ) || ! same_url( $url, $base . '?' . $query ) ) { return array(); }
	return array(
		'url' => $base . '?' . $query, 'number' => $number, 'total' => $rule['total'],
		'suffix' => ! empty( $rule['suffix'] ),
		'template' => is_string( $rule['template'] ?? null ) ? $rule['template'] : '',
	);
}

function current_listing( int $id ): array {
	if ( ! $id || empty( $_SERVER['QUERY_STRING'] ) || ! is_singular() || get_queried_object_id() !== $id
		|| is_paged() || (int) get_query_var( 'page' ) > 1 || is_preview() || is_feed() || is_embed() || is_404() ) { return array(); }
	$query = filter_var( wp_unslash( $_SERVER['QUERY_STRING'] ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^[a-zA-Z0-9_-]{1,64}=[1-9][0-9]{0,5}$/D' ) ) );
	if ( ! $query ) { return array(); }
	return listing_for_url( $id, get_permalink( $id ) . '?' . $query );
}

function listing_suffix( array $page ): string {
	return ! empty( $page['suffix'] ) ? '第 ' . $page['number'] . ' 页' : '';
}

function listing_description( string $description, array $page ): string {
	if ( empty( $page['template'] ) ) { return $description; }
	return seo_plain_text( strtr( $page['template'], array(
		'{描述}' => $description, '{页码}' => (string) $page['number'], '{总页数}' => (string) $page['total'],
	) ) );
}

/** Use a page-specific entity; never copy the first page's product/article into the listing. */
function listing_graph( array $page ): array {
	return array( array( '@type' => 'CollectionPage', '@id' => $page['url'] . '#webpage', 'url' => $page['url'] ) );
}
