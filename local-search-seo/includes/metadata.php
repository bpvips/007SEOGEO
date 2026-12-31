<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/core/url-identity.php';

require_once __DIR__ . '/request.php';
require_once __DIR__ . '/seo-templates.php';
require_once __DIR__ . '/seo-defaults.php';

require_once __DIR__ . '/content-topics.php';

function managed_post_types(): array {
	$types = get_post_types( array( 'public' => true ), 'names' );
	unset( $types['attachment'] );
	return array_values( $types );
}

function home_options(): array {
	$value = get_option( 'local_search_seo_home', array() );
	return array(
		'title'       => is_string( $value['title'] ?? null ) ? $value['title'] : '',
		'description' => is_string( $value['description'] ?? null ) ? $value['description'] : '',
		'keywords'    => is_string( $value['keywords'] ?? null ) ? $value['keywords'] : '',
	);
}

function meta_key( string $key ): string {
	return '_local_search_seo_' . $key;
}

function meta_value( int $id, string $key ): string {
	$value = $id > 0 ? get_post_meta( $id, meta_key( $key ), true ) : '';
	return is_string( $value ) ? $value : '';
}

function url_origin( array $url ): array {
	$scheme = strtolower( $url['scheme'] ?? '' );
	return array(
		$scheme,
		strtolower( $url['host'] ?? '' ),
		(int) ( $url['port'] ?? ( 'https' === $scheme ? 443 : 80 ) ),
	);
}

function same_url( $left, $right ): bool {
	$a = wp_parse_url( (string) $left );
	$b = wp_parse_url( (string) $right );
	return is_array( $a ) && is_array( $b ) && isset( $a['host'], $b['host'] )
		&& url_origin( $a ) === url_origin( $b )
		&& request_target_key( untrailingslashit( $a['path'] ?? '/' ) ) === request_target_key( untrailingslashit( $b['path'] ?? '/' ) )
		&& request_target_key( $a['query'] ?? '' ) === request_target_key( $b['query'] ?? '' );
}

/** 在本地校验本站绝对网址，避免发起 DNS 查询或 HTTP 请求。 */
function canonical_input( string $raw ): string {
	if ( ! preg_match( '~^https?://~i', $raw ) || preg_match( '/[\x00-\x20\x7f\\\\]/', $raw ) ) {
		return '';
	}
	$url  = wp_parse_url( $raw );
	$home = wp_parse_url( home_url( '/' ) );
	if ( ! is_array( $url ) || ! is_array( $home ) || empty( $url['host'] )
		|| isset( $url['user'] ) || isset( $url['pass'] ) || isset( $url['fragment'] )
		|| url_origin( $url ) !== url_origin( $home ) ) {
		return '';
	}
	// 多站点可共用同一域名，需再检查网址是否位于本站目录内。
	$base = trailingslashit( $home['path'] ?? '/' );
	$path = rawurldecode( $url['path'] ?? '/' );
	if ( 0 !== strpos( trailingslashit( $path ), $base ) || preg_match( '~(?:^|/)\.{1,2}(?:/|$)~', $path ) ) {
		return '';
	}
	return esc_url_raw( $raw, array( 'http', 'https' ) );
}

/** 规范网址无效时保留原值；清空字段时恢复默认设置。 */
function save_meta_values( int $id, array $data ): bool {
	$track = function_exists( __NAMESPACE__ . '\seo_history_add' ) && current_user_can( 'edit_post', $id );
	$old = $track ? seo_history_values( $id ) : array();
	$valid = true;
	$schema_fields = schema_post_fields();
	foreach ( array_merge( array( 'title', 'description', 'noindex', 'canonical', 'priority', 'focus', 'related', 'intent', 'keywords' ), array_keys( $schema_fields ) ) as $key ) {
		if ( ! array_key_exists( $key, $data ) || ! is_string( $data[ $key ] ) ) {
			continue;
		}
		$value = trim( $data[ $key ] );
		if ( 'canonical' === $key && '' !== $value ) {
			$value = canonical_input( $value );
			if ( '' === $value ) {
				$valid = false;
				continue;
			}
			if ( same_url( $value, get_permalink( $id ) ) ) {
				$value = '';
			}
		} elseif ( 'noindex' === $key || 'priority' === $key ) {
			$value = '1' === $value ? '1' : '';
		} elseif ( 'related' === $key ) {
			$value = implode( ', ', topic_related( $value, $data['focus'] ?? meta_value( $id, 'focus' ) ) );
		} elseif ( 'intent' === $key ) {
			if ( '' !== $value && ! isset( topic_intents()[$value] ) ) { continue; }
		} elseif ( 'keywords' === $key ) {
			$value = tdk_keywords( $value );
		} elseif ( isset( $schema_fields[$key] ) ) {
			// A temporarily disabled extension must not lose the saved type on an unrelated edit.
			if ( 'schema_kind' === $key && $value === meta_value( $id, $key ) ) { continue; }
			if ( 'schema_term' === $key && '' !== $value && ! isset( breadcrumb_terms( $id )[$value] ) ) {
				$valid = false;
				continue;
			}
			$value = schema_meta_clean( $key, $value );
		} else {
			$value = seo_plain_text( $value );
		}
		if ( '' === $value ) {
			delete_post_meta( $id, meta_key( $key ) );
		} else {
			update_post_meta( $id, meta_key( $key ), wp_slash( $value ) );
		}
	}
	if ( $track ) { seo_history_add( $id, $old ); }
	return $valid;
}

function tdk_keywords( string $input ): string {
	$words = preg_split( '/[,，;；、\r\n]+/u', $input );
	return implode( ', ', array_unique( array_filter( array_map( __NAMESPACE__ . '\seo_plain_text', $words ), 'strlen' ) ) );
}
