<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Parse bounded Link fields without splitting inside quoted strings or URI references. */
function canonical_link_parts( string $text, string $delimiter ): array {
	$parts = array();
	$start = 0;
	$close = '';
	for ( $i = 0, $length = strlen( $text ); $i < $length; ++$i ) {
		$c = $text[$i];
		if ( '' !== $close ) {
			if ( '"' === $close && '\\' === $c ) { ++$i; }
			elseif ( $close === $c ) { $close = ''; }
		} elseif ( '"' === $c || '<' === $c ) {
			$close = '<' === $c ? '>' : '"';
		} elseif ( $delimiter === $c ) {
			$parts[] = trim( substr( $text, $start, $i - $start ) );
			$start = $i + 1;
		}
	}
	if ( '' !== $close ) { return array(); }
	$parts[] = trim( substr( $text, $start ) );
	return $parts;
}

/** Only retain the canonical targets for this response, never cookies or unrelated preloads. */
function canonical_link_headers( array $values ): array {
	$targets = array();
	$bytes = 0;
	foreach ( $values as $text ) {
		if ( ! is_string( $text ) || '' === $text ) { continue; }
		$bytes += strlen( $text );
		if ( $bytes > 32768 ) { return array( '' ); }
		$members = canonical_link_parts( $text, ',' );
		if ( ! $members && false !== stripos( $text, 'canonical' ) ) { $targets[] = ''; }
		foreach ( $members as $member ) {
			$params = canonical_link_parts( $member, ';' );
			$uri = array_shift( $params );
			$attr = array();
			foreach ( $params as $param ) {
				$pair = explode( '=', $param, 2 );
				$name = strtolower( trim( $pair[0] ) );
				if ( ! isset( $attr[$name] ) ) { $attr[$name] = trim( $pair[1] ?? '', " \t\"" ); }
			}
			if ( ! preg_match( '/(?:^|\s)canonical(?:\s|$)/i', $attr['rel'] ?? '' ) ) { continue; }
			if ( count( $targets ) >= 8 ) { return array( '' ); }
			// An explicit anchor changes the context of the link. Do not attribute it to this document.
			$targets[] = ! isset( $attr['anchor'] ) && preg_match( '/^<([^<>]{1,2048})>$/D', (string) $uri, $match ) ? $match[1] : '';
		}
	}
	return $targets;
}

function canonical_document_url( string $value, string $base ): string {
	$key = inspection_canonical_key( $value, $base );
	return preg_replace( '~^(https://[^/]+):443/|^(http://[^/]+):80/~i', '$1$2/', $key );
}

/** Relatives in HTML use the first base href. HTTP Link always uses the response URL. */
function canonical_evidence( array $rows, array $headers, string $url, \DOMXPath $dom, array &$errors ): array {
	$node = $dom->query( '//head/base[@href]' )->item( 0 );
	$base = $node ? canonical_document_url( $node->getAttribute( 'href' ), $url ) : '';
	foreach ( $rows as &$row ) {
		$resolved = canonical_document_url( $row['value'], $base ?: $url );
		if ( '' === $resolved && $url ) { $errors[] = 'HTML Canonical 地址为空或无法解析。'; }
		if ( $resolved && $resolved !== $row['value'] ) {
			$row['raw'] = $row['value'];
			$row['value'] = $resolved;
		}
	}
	unset( $row );
	$http = $headers['canonical-link'] ?? canonical_link_headers( (array) ( $headers['link'] ?? array() ) );
	foreach ( $http as $value ) {
		$resolved = canonical_document_url( $value, $url );
		if ( ! $resolved ) {
			$errors[] = 'HTTP Link 的 Canonical 无法确认，请核对响应头的地址、作用范围及长度。';
			continue;
		}
		$rows[] = array( 'value' => $resolved, 'owner' => 'HTTP Link · 来源未确认', 'channel' => 'http', 'raw' => $value );
	}
	return $rows;
}

/** Redundant evidence across two channels is distinct from duplicate tags in a single channel. */
function canonical_agreement( array $rows ): bool {
	return 2 === count( $rows ) && ! isset( $rows[0]['channel'] ) && 'http' === ( $rows[1]['channel'] ?? '' )
		&& '' !== $rows[0]['value'] && $rows[0]['value'] === $rows[1]['value'];
}
