<?php
namespace LocalSearchSEO\AI;

use LocalSearchSEO as SEO;

defined( 'ABSPATH' ) || exit;

/** A small set of repeatable search seeds. Full phrases precede excerpts and word pairs. */
function related_terms( array $sample ): array {
	$raw = array();
	foreach ( array( 'focus', 'name', 'title' ) as $key ) {
		$part = str_replace( '【已隐藏】', ' ', (string) ( $sample[ $key ] ?? '' ) );
		if ( mb_strlen( trim( $part ) ) >= 2 && mb_strlen( $part ) <= 60 && preg_match( '/\p{L}/u', $part ) ) { $raw[] = trim( $part ); }
	}
	$text = implode( ' ', $raw ) . ' ' . mb_substr( $sample['name'] ?? '', 0, 180 ) . ' ' . mb_substr( $sample['body'] ?? '', 0, 512 );
	preg_match_all( '/(?=([\p{Han}\p{Hiragana}\p{Katakana}]{2}))|([\p{L}\p{N}][\p{Latin}\p{Cyrillic}\p{N}-]{2,40})/u', $text, $words, PREG_SET_ORDER );
	$counts = array();
	foreach ( $words as $word ) {
		$term = mb_strtolower( $word[1] ?: $word[2] );
		if ( ! preg_match( '/\p{L}/u', $term ) || in_array( $term, array( '如何', '什么', '可以', '需要', '以及', 'the', 'you', 'and', 'your', 'for', 'with', 'how', 'what', 'our', 'this' ), true ) ) { continue; }
		$counts[ $term ] = 1 + ( $counts[ $term ] ?? 0 );
	}
	arsort( $counts, SORT_NUMERIC );
	return array_slice( array_unique( array_merge( array_slice( $raw, 0, 1 ), array_slice( array_keys( $counts ), 0, 3 ), $raw, array_keys( $counts ) ) ), 0, 12 );
}

/** Use exact focus matches and bounded title/excerpt searches, independent of edit date. */
function related_pool( int $id, array $types, array $terms ): array {
	global $wpdb;
	$args = array(
		'post_type' => $types, 'post_status' => 'publish', 'has_password' => false, 'fields' => 'ids',
		'orderby' => 'ID', 'order' => 'ASC', 'numberposts' => 12,
	);
	$ids = get_posts( $args + array(
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One exact-match query scoped to a single indexed meta key and 12 IDs.
		'meta_query' => array( array( 'key' => SEO\meta_key( 'focus' ), 'value' => $terms, 'compare' => 'IN' ) ),
	) );
	foreach ( array_slice( array_values( $terms ), 0, 4 ) as $term ) {
		$ids = array_merge( $ids, get_posts( $args + array(
			's' => $term, 'sentence' => true, 'search_columns' => array( 'post_title', 'post_excerpt' ),
		) ) );
	}
	$ids = array_values( array_diff( array_unique( array_map( 'absint', $ids ) ), array( $id ) ) );
	if ( ! $ids ) { return array(); }
	// Check sizes before instantiating WP_Post or populating metadata caches for large site builders.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Only a bounded list of IDs, all bound as %d. Eligibility must be rechecked at dispatch.
	$small = $wpdb->get_col( $wpdb->prepare(
		"SELECT p.ID FROM {$wpdb->posts} p WHERE p.ID IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ")
		AND LENGTH(p.post_title)<=4096 AND LENGTH(p.post_excerpt)<=16384 AND LENGTH(p.post_content)<=131072
		AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id=p.ID AND LENGTH(m.meta_value)>131072)", $ids
	) );
	return array_slice( array_values( array_intersect( $ids, (array) $small ) ), 0, 24 );
}

/** Use only reviewed plain copy; do not transmit clickable addresses or shortcode attributes. */
function related_text( string $raw, int $limit ): string {
	$masked = $short = false;
	$text = reviewed_text( $raw, $limit, $masked, $short );
	$text = trim( str_replace( '【已隐藏】', ' ', $text ) );
	return '' !== $text && related_safe_text( $text, $limit ) ? $text : '';
}

function related_safe_text( $text, int $limit ): bool {
	return is_string( $text ) && mb_strlen( $text ) <= $limit && $text === trim( $text )
		&& mask_text( $text ) === $text
		&& ! preg_match( '~[<>\[\]\p{Cc}\p{Cf}]|【已隐藏】|(?:https?:|mailto:|data:|//)|(?:[a-z0-9-]+\.)+[a-z]{2,}(?![a-z])~iu', html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
}

/** Include known links in the saved body, including ?p=, tracking and fragment aliases. */
function related_link_keys( string $html, string $base ): array {
	$links = array();
	$tags = new \WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag( 'A' ) ) {
		$url = $tags->get_attribute( 'href' );
		if ( ! is_string( $url ) || strlen( $url ) > 2048 ) { continue; }
		$key = SEO\audit_link_key( $url, $base );
		if ( '' !== $key ) { $links[ $key ] = true; }
	}
	return $links;
}

/** Respect explicit restrictions from active providers, not stale migration fields. */
function related_blocked( int $id, string $url ): bool {
	if ( SEO\has_local_noindex( $id ) || SEO\has_local_alternate_canonical( $id, $url ) ) { return true; }
	foreach ( array_keys( SEO\seo_conflict_sources() ) as $vendor ) {
		// Only these two historical formats are supported by the related-page check.
		if ( ! in_array( $vendor, array( 'yoast', 'rank' ), true ) ) { continue; }
		$keys = SEO\migration_keys( $vendor );
		$index = get_post_meta( $id, $keys['noindex'], true );
		$canonical = get_post_meta( $id, $keys['canonical'], true );
		if ( 'yoast' === $vendor ? '1' === $index : in_array( 'noindex', (array) $index, true ) ) { return true; }
		if ( is_string( $canonical ) && '' !== trim( $canonical ) && ! SEO\same_url( $canonical, $url ) ) { return true; }
	}
	return false;
}

/** Only local, editable public content. These are leads, not an indexation or ranking claim. */
function related_candidates( \WP_Post $post, array $sample ): array {
	if ( ! get_option( 'blog_public' ) || ! can_analyze( $post ) || strlen( $post->post_content ) > 524288 ) { return array(); }
	$terms = related_terms( $sample );
	$types = SEO\audit_content_types();
	if ( ! $terms || ! $types ) { return array(); }
	$base = (string) get_permalink( $post );
	$seen = array( SEO\audit_link_key( $base, $base ) => true, hash( 'sha256', 'post:' . $post->ID ) => true );
	$links = related_link_keys( $post->post_content, $base );
	$public = SEO\public_link_history();
	foreach ( $public[ SEO\audit_link_key( $base, $base ) ]['links'] ?? array() as $target => $regions ) {
		if ( ! empty( $regions['正文'] ) ) { $links[ $target ] = true; }
	}
	$intent = SEO\meta_value( $post->ID, 'intent' );
	$rows = array();
	$scores = array();
	foreach ( related_pool( $post->ID, $types, $terms ) as $id ) {
		if ( $post->ID === $id || ! SEO\bulk_eligible( $id ) || ! in_array( get_post_type( $id ), $types, true ) ) { continue; }
		$url = SEO\route_destination( $id );
		if ( ! $url || ! SEO\inspection_scope( $url ) || related_blocked( $id, $url ) ) { continue; }
		$key = SEO\audit_link_key( $url, $url );
		if ( ! $key || isset( $seen[ $key ] ) || ! empty( $public[ $key ]['noindex'] ) || ! empty( $public[ $key ]['alternate'] ) ) { continue; }
		$target = get_post( $id );
		$name = related_text( $target->post_title, 80 );
		if ( '' === $name ) { continue; }
		$focus = related_text( SEO\meta_value( $id, 'focus' ), 60 );
		$summary = related_text( $target->post_excerpt ?: $target->post_content, 120 );
		$title = related_text( SEO\meta_value( $id, 'title' ), 80 );
		$score = 0;
		foreach ( $terms as $term ) {
			$weight = min( 12, mb_strlen( $term ) );
			if ( false !== mb_stripos( "$name $focus $title", $term ) ) { $score += 3 * $weight; }
			elseif ( false !== mb_stripos( $summary, $term ) ) { $score += $weight; }
		}
		if ( ! $score ) { continue; }
		if ( '' !== $focus && SEO\seo_title_key( $focus ) === SEO\seo_title_key( $sample['focus'] ?? '' ) ) { $score += 60; }
		if ( '' !== $intent && $intent === SEO\meta_value( $id, 'intent' ) ) { $score += 4; }
		if ( '1' === SEO\meta_value( $id, 'priority' ) ) { $score += 3; }
		$linked = isset( $links[ $key ] ) || isset( $links[ hash( 'sha256', 'post:' . $id ) ] );
		$rows[ $id ] = compact( 'id', 'name', 'focus', 'summary', 'url', 'linked' );
		$scores[ $id ] = $score;
		$seen[ $key ] = $seen[ hash( 'sha256', 'post:' . $id ) ] = true;
	}
	uksort( $rows, static function ( $a, $b ) use ( $scores ) {
		return ( $scores[ $b ] <=> $scores[ $a ] ) ?: ( $a <=> $b );
	} );
	return array_values( array_slice( $rows, 0, 6 ) );
}

/** Only these fields can cross the model boundary. Local IDs and permalinks stay in the browser preview. */
function related_payload( array $candidates ): array {
	$list = array();
	foreach ( array_slice( $candidates, 0, 6 ) as $row ) {
		$list[] = array(
			'ref' => count( $list ) + 1, 'name' => $row['name'], 'focus' => $row['focus'],
			'summary' => $row['summary'], 'linked' => $row['linked'],
		);
	}
	return $list;
}

function valid_related_payload( $list ): bool {
	if ( ! is_array( $list ) || ! $list || count( $list ) > 6 || array_values( $list ) !== $list ) { return false; }
	foreach ( $list as $index => $row ) {
		if ( ! is_array( $row ) || 5 !== count( $row ) || ( $row['ref'] ?? null ) !== $index + 1
			|| ! is_bool( $row['linked'] ?? null ) || ! related_safe_text( $row['name'] ?? null, 80 ) || '' === $row['name']
			|| ! related_safe_text( $row['focus'] ?? null, 60 ) || ! related_safe_text( $row['summary'] ?? null, 120 ) ) {
			return false;
		}
	}
	return true;
}

function validate_related( string $feature, $value, array $candidates, string $body, string $key ) {
	$error = new \WP_Error( 'related', '关联建议未通过候选、原句或内容核对，请重新检查。' );
	$links = 'links' === $feature;
	if ( ( ! $links && 'overlap' !== $feature ) || ! valid_related_payload( $candidates ) || ! is_array( $value ) || count( $value ) > 3 ) { return $error; }
	$columns = $links ? array( 'ref', 'anchor', 'reason' ) : array( 'ref', 'reason', 'action' );
	$found = $ranges = array();
	foreach ( $value as $item ) {
		if ( ! suggestion_fields( $item, $columns ) || ! is_int( $item->ref ) || $item->ref < 1 || ! isset( $candidates[ $item->ref - 1 ] )
			|| isset( $found[ $item->ref ] ) || ! editorial_text( $item->reason, 140, $key ) ) { return $error; }
		if ( $links ) {
			$needle = $item->anchor;
			if ( ! editorial_text( $needle, 80, $key ) || mb_strlen( $needle ) < 2 || ! preg_match( '/\p{L}/u', $needle )
				|| $candidates[ $item->ref - 1 ]['linked'] ) { return $error; }
			$start = strpos( $body, $needle );
			if ( false === $start || strrpos( $body, $needle ) !== $start ) { return $error; }
			$end = $start + strlen( $needle );
			if ( $start && preg_match( '/^[a-z0-9]/i', $needle ) && preg_match( '/[a-z0-9]/i', $body[ $start - 1 ] ) ) { return $error; }
			if ( isset( $body[ $end ] ) && preg_match( '/[a-z0-9]$/iD', $needle ) && preg_match( '/[a-z0-9]/i', $body[ $end ] ) ) { return $error; }
			foreach ( $ranges as list( $a, $b ) ) {
				if ( $start < $b && $end > $a ) { return $error; }
			}
			$ranges[] = array( $start, $end );
		} elseif ( ! editorial_text( $item->action, 140, $key ) ) { return $error; }
		foreach ( array( $item->reason, $item->action ?? '' ) as $text ) {
			if ( preg_match( '~排名|流量下降|已(?:经)?.{0,8}竞争|删除|下架|跳转|重定向|合并|(?:rank(?:ing)?s?|traffic\s+loss|redirect|delete|remove|unpublish|merge)\b~iu', $text ) ) { return $error; }
		}
		$found[ $item->ref ] = (array) $item;
	}
	return array_values( $found );
}
