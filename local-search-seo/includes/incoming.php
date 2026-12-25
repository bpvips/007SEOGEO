<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/content-relations.php';

/** 只匹配本站 HTML 锚链接。保留有意义的查询参数，忽略片段和常见跟踪参数。 */
function audit_link_key( string $href, string $base ): string {
	$href = trim( explode( '#', $href, 2 )[0] );
	if ( '' === $href || preg_match( '~^(?!https?:)[a-z][a-z0-9+.-]*:~i', $href ) ) { return ''; }
	$url = \WP_Http::make_absolute_url( $href, $base );
	$parts = wp_parse_url( $url );
	$home = wp_parse_url( home_url( '/' ) );
	if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || url_origin( $parts ) !== url_origin( $home ) ) { return ''; }
	$segments = array();
	foreach ( explode( '/', $parts['path'] ?? '/' ) as $segment ) {
		$segment = rawurldecode( $segment );
		if ( '' === $segment || '.' === $segment ) { continue; }
		if ( '..' === $segment ) { array_pop( $segments ); continue; }
		$segments[] = rawurlencode( $segment );
	}
	$path = '/' . implode( '/', $segments );
	$pairs = array();
	foreach ( explode( '&', $parts['query'] ?? '' ) as $pair ) {
		if ( '' !== $pair && ! preg_match( '/^(utm_[^=]*|gclid|fbclid)=/i', $pair ) ) { $pairs[] = $pair; }
	}
	$root = untrailingslashit( $home['path'] ?? '/' );
	if ( in_array( $path, array( $root ?: '/', $root . '/index.php' ), true ) && 1 === count( $pairs ) && preg_match( '/^(?:p|page_id)=([1-9][0-9]*)$/D', $pairs[0], $m ) ) {
		return hash( 'sha256', 'post:' . $m[1] );
	}
	return hash( 'sha256', 'url:' . $path . '?' . implode( '&', $pairs ) );
}

/** 同一来源对同一目标只存一次。在扫描事务内替换，未完成的批次与已发布报告分离。 */
function audit_store_links( int $run, int $id, $record ): bool {
	global $wpdb;
	$table = $wpdb->prefix . 'local_search_seo_links';
	if ( false === $wpdb->delete( $table, array( 'run_id' => $run, 'source_id' => $id ) ) ) { return false; }
	$post = $id ? get_post( $id ) : null;
	if ( ! $post || ! route_public_post( $id ) ) { return true; }
	$url = get_permalink( $post );
	if ( ! $url ) { return true; }
	$keys = array();
	$tags = new \WP_HTML_Tag_Processor( $post->post_content );
	while ( $tags->next_tag( 'a' ) ) {
		$href = $tags->get_attribute( 'href' );
		$key = is_string( $href ) ? audit_link_key( $href, $url ) : '';
		if ( $key ) { $keys[ $key ] = true; }
	}
	$sets = array( 0 => array_keys( $keys ) );
	// Roles 0/1 are the legacy outgoing and priority keys. 2 indexes body text, 3 all targets.
	if ( $record && '' === $record['conflict'] ) {
		$text = entity_text( strip_shortcodes( $post->post_content ) );
		if ( '' !== $text ) { $sets[2] = array( hash( 'sha256', $text ) ); }
		// Roles 4–7 hold four ordered parts of the same 32-hash sketch.
		foreach ( relation_signature( $text ) as $part => $slice ) { $sets[4 + $part] = array( $slice ); }
		$sets[3] = array_unique( array_filter( array( audit_link_key( $url, $url ), hash( 'sha256', 'post:' . $id ) ) ) );
	}
	if ( $record && '' === $record['conflict'] && '1' === meta_value( $id, 'priority' ) ) {
		$sets[1] = array_unique( array_filter( array( audit_link_key( $url, $url ), hash( 'sha256', 'post:' . $id ) ) ) );
	}
	foreach ( $sets as $wanted => $set ) {
		foreach ( array_chunk( $set, 100 ) as $chunk ) {
			$values = array( $table );
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '(%d,%d,%d,%s)' ) );
			foreach ( $chunk as $key ) { array_push( $values, $run, $id, $wanted, $key ); }
			if ( false === $wpdb->query( $wpdb->prepare( "INSERT INTO %i (run_id,source_id,wanted,link_key) VALUES {$placeholders}", $values ) ) ) { return false; }
		}
	}
	return true;
}

function audit_unlinked_sql( int $only_id = 0, array $source_ids = array() ): string {
	global $wpdb;
	$table = $wpdb->prefix . 'local_search_seo_links';
	$only = $only_id ? $wpdb->prepare( ' AND w.source_id=%d', $only_id ) : '';
	if ( $source_ids ) {
		$only .= ' AND w.source_id IN (' . implode( ',', array_map( 'absint', $source_ids ) ) . ')';
	}
	return $wpdb->prepare( "SELECT w.source_id FROM {$table} w LEFT JOIN {$table} l
		ON l.run_id=w.run_id AND l.link_key=w.link_key AND l.wanted=0 AND l.source_id<>w.source_id
		WHERE w.wanted=1 AND w.run_id=(SELECT snapshot FROM {$wpdb->prefix}local_search_seo_audit_state WHERE id=1) AND w.run_id >= %d {$only}
		GROUP BY w.source_id HAVING COUNT(l.source_id)=0", (int) get_option( 'llq_links_first_report', 1 ) );
}

/** Source IDs and text matches from the same completed run. Never guess at a missing old index. */
function audit_page_connections( int $id ): array {
	global $wpdb;
	$table = $wpdb->prefix . 'local_search_seo_links';
	$state = $wpdb->prefix . 'local_search_seo_audit_state';
	$matches = $wpdb->get_results( $wpdb->prepare(
		"SELECT DISTINCT target.wanted, origin.source_id
		FROM {$table} target INNER JOIN {$state} s ON s.id=1 AND target.run_id=s.snapshot
		LEFT JOIN {$table} origin ON origin.run_id=target.run_id AND origin.link_key=target.link_key
			AND origin.source_id<>target.source_id
			AND ((target.wanted=3 AND origin.wanted=0) OR (target.wanted=2 AND origin.wanted=2))
		WHERE target.source_id=%d AND target.wanted IN (2,3) ORDER BY target.wanted,origin.source_id", $id ), ARRAY_A );
	$groups = array();
	foreach ( $matches as $row ) {
		$role = (int) $row['wanted'];
		if ( ! isset( $groups[$role] ) ) { $groups[$role] = array(); }
		if ( $row['source_id'] ) { $groups[$role][] = (int) $row['source_id']; }
	}
	return $groups;
}
