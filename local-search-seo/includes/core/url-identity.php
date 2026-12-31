<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Match WordPress slugs and HTTP request targets without decoding delimiters or changing path text. */
function request_target_key( string $value ): string {
	if ( ! preg_match( '/[%\x80-\xff]/', $value ) ) { return $value; }
	return preg_replace_callback( '/%[a-f0-9]{2}|[\x80-\xff]/i', static function ( $part ) {
		return strtolower( '%' === $part[0][0] ? $part[0] : rawurlencode( $part[0] ) );
	}, $value );
}

/** Direct samples require one exact request target, including the slash and query. */
function direct_sample_url( $chain, $url ): bool {
	return is_array( $chain ) && 1 === count( $chain ) && is_string( $chain[0] ?? null )
		&& is_string( $url ) && '' !== $url && request_target_key( $chain[0] ) === request_target_key( $url );
}
