<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Bare numbers in another clause and explicitly negated values are not affirmative evidence. */
function geo_fact_in_prose( string $text, string $name, string $value ): bool {
	if ( ! entity_contains( $text, $value ) ) { return false; }
	$needle = preg_quote( $value, '~' );
	if ( preg_match( '~(?:并非|不是|不在|不含|不支持|不提供|不接受|不适用|不面向|不包括|不覆盖|未覆盖|未开通|未提供|没有|否认|未曾|\b(?:not|never|without|excluding|except)\b)[^，。！？,;；!?]{0,24}' . $needle . '~iu', $text ) ) {
		return false;
	}
	if ( ! preg_match( '/\p{N}/u', $value ) ) {
		// A customer location or case study does not establish service coverage.
		if ( preg_match( '/^(?:服务地区|服务区域|上门地区|服务范围|适用对象|服务对象)$/u', $name ) ) {
			$label = preg_match( '/对象$/u', $name ) ? '(?:适用对象|服务对象|面向|适用于)' : '(?:服务地区|服务区域|上门地区|服务范围|服务覆盖|提供上门服务的地区|本服务覆盖)';
			return (bool) preg_match( '~' . $label . '\s*(?:为|包括|是|[:：])?\s*' . $needle . '(?=$|[\s市省区，。；、,;])~u', $text );
		}
		return true;
	}

	// A prose measurement needs its label in the same claim. Tables are matched by field separately.
	$names = array( preg_quote( $name, '~' ) );
	$stem = preg_replace( '/(?:年份|时间|日期)$/u', '', $name );
	if ( $stem !== $name && mb_strlen( $stem ) >= 2 ) { $names[] = preg_quote( $stem, '~' ); }
	$start = preg_match( '/^[a-z0-9]/i', $value ) ? '(?<![a-z0-9])' : '';
	$end = preg_match( '/[a-z0-9]$/iD', $value ) ? '(?![a-z0-9])' : '';
	if ( preg_match( '/\d$/D', $value ) ) { $end .= '(?!\.\d)'; }
	$bridge = '\s*(?:[:：=]|为|是|于|在|约为|为期|\b(?:is|was|in|on)\b)?\s*';
	$field = '(?:' . implode( '|', $names ) . ')' . $bridge;
	$entry = $start . $needle . $end;
	if ( ! preg_match( '~' . $field . $entry . '~iu', $text ) ) { return false; }
	// A different number under the same label may refer to another subject or period.
	return 0 === preg_match( '~' . $field . '(?!' . $entry . ')[+-]?\p{N}~iu', $text );
}

/** Collect all paragraphs of one answer. The prompt, facts and citation have their own checks. */
function geo_answer_text( \DOMNode $node, bool $has_source ): string {
	$parts = array();
	foreach ( $node->childNodes as $child ) {
		if ( XML_TEXT_NODE === $child->nodeType ) { $parts[] = $child->nodeValue; continue; }
		if ( ! ( $child instanceof \DOMElement ) || in_array( $child->nodeName, array( 'h3', 'table' ), true ) ) { continue; }
		if ( 'a' === $child->nodeName && $has_source ) { continue; } // Legacy direct citation.
		$text = '';
		foreach ( $child->childNodes as $inline ) {
			if ( $has_source && 'a' === $inline->nodeName && preg_match( '/(?:^|\s)cite(?:\s|$)/i', $inline->getAttribute( 'rel' ) ) ) { continue; }
			$text .= 'br' === $inline->nodeName ? ' ' : $inline->textContent;
		}
		$parts[] = $text;
	}
	return implode( ' ', $parts );
}

/** Accept WordPress typography only on public output. Never approximate changed words or numbers. */
function geo_answer_matches( string $expected, string $actual, bool $public ): bool {
	$actual = geo_text( $actual );
	if ( '' === $actual ) { return false; }
	if ( geo_text( $expected ) === $actual ) { return true; }
	if ( ! $public || ! function_exists( 'wptexturize' ) ) { return false; }
	$rendered = wptexturize( esc_html( $expected ) );
	return geo_text( html_entity_decode( $rendered, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) === $actual;
}

/** Resolve navigation against this content's URL. Do not request even a local URL. */
function geo_resolve_href( string $href, string $base ): string {
	$href = trim( $href );
	if ( '' === $href || strlen( $href ) > 4096 || preg_match( '/[\x00-\x20\x7f\\\\]/', $href ) ) { return ''; }
	$parent = wp_parse_url( $base );
	if ( 0 === strpos( $href, '//' ) ) { $href = ( $parent['scheme'] ?? 'https' ) . ':' . $href; }
	$link = wp_parse_url( $href );
	if ( ! is_array( $link ) || isset( $link['user'] ) || isset( $link['pass'] ) ) { return ''; }
	if ( isset( $link['scheme'] ) ) { return schema_public_url( $href ); }
	if ( empty( $parent['scheme'] ) || empty( $parent['host'] ) ) { return ''; }
	$origin = $parent['scheme'] . '://' . $parent['host'] . ( isset( $parent['port'] ) ? ':' . $parent['port'] : '' );
	$path = $parent['path'] ?? '/';
	if ( ! empty( $link['path'] ) ) {
		$path = ( '/' === $link['path'][0] ? '' : substr( $path, 0, strrpos( $path, '/' ) + 1 ) ) . $link['path'];
		$parts = array();
		foreach ( explode( '/', substr( $path, 1 ) ) as $segment ) {
			if ( '..' === $segment ) { array_pop( $parts ); }
			elseif ( '.' !== $segment ) { $parts[] = $segment; }
		}
		$path = '/' . implode( '/', $parts );
	} elseif ( ! isset( $link['query'] ) && isset( $parent['query'] ) ) {
		$link['query'] = $parent['query'];
	}
	return schema_public_url( $origin . $path . ( isset( $link['query'] ) ? '?' . $link['query'] : '' )
		. ( isset( $link['fragment'] ) ? '#' . $link['fragment'] : '' ) );
}

function geo_source_key( string $url ): string {
	$key = seo_title_url_key( $url );
	return '' === $key ? '' : $key . '#' . rawurldecode( (string) wp_parse_url( $url, PHP_URL_FRAGMENT ) );
}

/** The caller has already removed hidden nodes. Empty anchors do not let readers inspect the source. */
function geo_visible_links( \DOMXPath $xpath, \DOMNode $node, string $base ): array {
	$links = array();
	foreach ( $xpath->query( './/a[@href]', $node ) as $link ) {
		if ( ! preg_match( '/[^\p{Z}\p{C}\s]/u', $link->textContent ) ) { continue; }
		$href = geo_resolve_href( $link->getAttribute( 'href' ), $base );
		if ( '' !== $href ) { $links[ geo_source_key( $href ) ] = true; }
	}
	return $links;
}

/** Same-site sources must still resolve to the published object, not a guessed redirect. */
function geo_source_available( string $url, int $expected_id = 0 ): bool {
	if ( ! geo_local_reference( $url ) ) { return true; }
	$plain = explode( '#', $url, 2 )[0];
	$id = (int) url_to_postid( $plain );
	if ( $expected_id && $expected_id !== ( $id ?: (int) attachment_url_to_postid( $plain ) ) ) { return false; }
	$target = inspection_source( $url, $id );
	return '' !== $target && same_url( $target, $url );
}

/** Compare only the rows of this answer. Conflicting or incomplete rows cannot pass. */
function geo_answer_rows( \DOMXPath $xpath, \DOMNode $node ): ?array {
	$rows = array();
	foreach ( $xpath->query( './table//tr', $node ) as $row ) {
		$cells = $xpath->query( './th | ./td', $row );
		if ( 2 !== $cells->length ) { return null; }
		$name = geo_text( $cells->item( 0 )->textContent );
		$value = geo_text( $cells->item( 1 )->textContent );
		if ( '' === $name || '' === $value || isset( $rows[$name] ) ) { return null; }
		$rows[$name] = $value;
	}
	return $rows;
}

/** Old publication records contain the confirmed table in HTML only. */
function geo_confirmed_answer_rows( array $part ): ?array {
	if ( isset( $part['facts'] ) && is_array( $part['facts'] ) ) {
		$values = array();
		foreach ( $part['facts'] as $name => $value ) {
			if ( ! is_string( $value ) ) { return null; }
			$values[geo_text( (string) $name )] = geo_text( $value );
		}
		return $values;
	}
	$html = $part['html'] ?? '';
	if ( ! is_string( $html ) || false === stripos( $html, '<table' ) ) { return array(); }
	$dom = new \DOMDocument();
	if ( ! @$dom->loadHTML( '<?xml encoding="UTF-8"?><body>' . $html . '</body>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ) ) { return null; }
	$xpath = new \DOMXPath( $dom );
	$body = $xpath->query( '//body' )->item( 0 );
	return $body ? geo_answer_rows( $xpath, $body ) : null;
}

function geo_answer_changes( array $part, \DOMXPath $xpath, \DOMNode $node, bool $public = false ): array {
	$expected = geo_confirmed_answer_rows( $part );
	$actual = geo_answer_rows( $xpath, $node );
	if ( null === $expected || null === $actual ) { return array( '附加字段缺失或有重复，请对照确认稿。' ); }
	$changes = array();
	foreach ( array_keys( $expected + $actual ) as $key ) {
		if ( ! isset( $expected[$key], $actual[$key] ) || ! geo_answer_matches( $expected[$key], $actual[$key], $public ) ) {
			$changes[] = sprintf( '%s：确认「%s」，当前「%s」', $key, $expected[$key] ?? '未登记', $actual[$key] ?? '未找到' );
		}
	}
	return $changes;
}
