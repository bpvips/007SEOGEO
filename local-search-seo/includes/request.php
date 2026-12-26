<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

// Validate encoding and reject non-printing controls without altering text, paths,
// raw editor markup or signed data. Domain-specific cleaners run before storage.
const REQUEST_TEXT = array( 'options' => array( 'regexp' => '/^[^\x00-\x08\x0b\x0c\x0e-\x1f\x7f]*$/uD' ) );
const REQUEST_FIELDS = array( 'flags' => FILTER_REQUIRE_ARRAY ) + REQUEST_TEXT;
const REQUEST_IDS = array( 'flags' => FILTER_REQUIRE_ARRAY, 'options' => array( 'regexp' => '/^[1-9][0-9]{0,18}$/D' ) );
// Public card labels include a space and are compared to the original preview before writing.
const REQUEST_FORMATS = array( 'flags' => FILTER_REQUIRE_ARRAY, 'options' => array( 'regexp' => '/^(?:Open Graph|X Card)$/D' ) );
const REQUEST_KEYS = array( 'flags' => FILTER_REQUIRE_ARRAY, 'options' => array( 'regexp' => '/^[a-zA-Z0-9_-]{1,128}$/D' ) );

/** Read-only screen state. Never use these values to authorize writes. */
function query_value( string $key ): string {
	// Reject controls and tags instead of decoding percent-encoded paths or changing case-sensitive preview tokens.
	$pattern = '/^[^\x00-\x1f<>]{0,4096}$/uD';
	if ( in_array( $key, array( 'post', 'post_id', 'pg', 'list_page', 'history_page', 'routes_page', 'logs_page', 'images_page', 'migrate_page', 'segment', 'days', 'audit_segment', 'audit_size', 'audit_p', 'run' ), true ) ) {
		$pattern = '/^[0-9]{1,19}$/D';
	}
	$value = filter_var( wp_unslash( $_GET[ $key ] ?? '' ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => $pattern ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen filters have no nonce.
	return is_string( $value ) ? trim( $value ) : '';
}

/** A marker may have an empty value. Used only for notices and prefilled forms. */
function query_has_marker( string $key ): bool {
	return isset( $_GET[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presence only, not an authorization decision.
}

function request_http_method(): string {
	$method = filter_var( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^(?:GET|HEAD|POST)$/D' ) ) );
	return is_string( $method ) ? $method : '';
}
