<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function seo_card_environment(): string {
	$plugins = (array) get_option( 'active_plugins', array() );
	if ( is_multisite() ) { $plugins = array_merge( $plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) ); }
	sort( $plugins );
	return hash( 'sha256', serialize( array( get_stylesheet(), $plugins ) ) );
}

function seo_card_settings( int $id ): array {
	$data = $id ? get_post_meta( $id, meta_key( 'cards' ), true ) : get_option( 'llq_home_cards', array() );
	if ( ! is_array( $data ) || ! is_array( $data['formats'] ?? null ) ) { return array(); }
	$data['formats'] = array_intersect( array( 'Open Graph', 'X Card' ), array_filter( $data['formats'], 'is_string' ) );
	return $data['formats'] ? $data : array();
}

function social_formats(): array {
	return array( 'og' => 'Open Graph', 'x' => 'X Card' );
}

function social_profile( int $id ): array {
	$profile = $id ? get_post_meta( $id, meta_key( 'social' ), true ) : get_option( 'llq_social_home' );
	return is_array( $profile ) ? $profile : array();
}

function social_preferences(): array {
	return (array) get_option( 'llq_social', array() );
}

function social_media_url( int $attachment ): string {
	if ( $attachment <= 0 ) { return ''; }
	$url = schema_attachment_url( $attachment );
	if ( ! $url || false !== strpos( $url, '?' ) || ! canonical_input( $url ) ) { return ''; }
	return $url;
}

function social_image_id( int $id, string $key = '' ): int {
	$profile = social_profile( $id );
	$settings = social_preferences();
	$candidates = array( $profile[$key]['image'] ?? 0, $profile['primary'] ?? 0 );
	if ( $id ) { $candidates[] = get_post_thumbnail_id( $id ); }
	if ( '' !== $key ) {
		$candidates[] = $settings['image'] ?? 0;
		if ( is_homepage_id( $id ) ) { $candidates[] = get_option( 'site_icon' ); }
	}
	foreach ( array_unique( array_map( 'absint', $candidates ) ) as $candidate ) {
		if ( social_media_url( $candidate ) ) { return $candidate; }
	}
	return 0;
}

function social_route( string $key, int $id ): string {
	$settings = social_preferences();
	if ( ! empty( $settings['external'][$key] ) ) { return 'external'; }
	return output_owner( 'og' === $key ? 'open_graph' : 'x_card', $id );
}

function social_approval( string $key ): string {
	return hash( 'sha256', serialize( array( seo_card_environment(), social_preferences()['revision'][$key] ?? '' ) ) );
}

function social_enabled( int $id, string $key ): bool {
	$selected = seo_card_settings( $id );
	$name = social_formats()[$key] ?? '';
	if ( ! $name || ! in_array( $name, $selected['formats'] ?? array(), true ) || 'local' !== social_route( $key, $id ) ) { return false; }
	if ( isset( $selected['approvals'][$key] ) ) { return $selected['approvals'][$key] === social_approval( $key ); }
	// Old grants must never start publishing simply because the old routing restriction was lifted.
	return empty( social_preferences()['revision'][$key] ) && ( $selected['environment'] ?? '' ) === seo_card_environment()
		&& owns_output( 'title', $id ) && owns_output( 'description', $id ) && owns_output( 'canonical', $id );
}

function social_defaults( int $id ): array {
	$title = resolve_title( $id );
	if ( ! $title && $id && 'publish' !== get_post_status( $id ) ) { $title = get_the_title( $id ); }
	return array( 'title' => $title, 'description' => resolve_description( $id ) );
}

function seo_card_values( int $id ): array {
	if ( output_seo_provider() ) { return array(); }
	$url = $id ? get_permalink( $id ) : home_url( '/' );
	if ( ! $url || ! canonical_input( $url ) || ( owns_output( 'canonical', $id ) && ! same_url( resolve_canonical( $id ), $url ) ) ) { return array(); }
	$profile = social_profile( $id );
	$defaults = social_defaults( $id );
	$values = array();
	foreach ( social_formats() as $key => $name ) {
		if ( 'local' !== social_route( $key, $id ) ) { continue; }
		$row = $profile[$key] ?? array();
		$title = $row['title'] ?? $defaults['title'];
		$description = $row['description'] ?? $defaults['description'];
		$image = social_media_url( social_image_id( $id, $key ) );
		if ( '' === $title || ( 'og' === $key && ! $image ) ) { continue; }
		$tags = 'og' === $key ? array(
			'og:type' => $id && 'post' === get_post_type( $id ) ? 'article' : 'website',
			'og:title' => $title, 'og:url' => $url, 'og:description' => $description, 'og:image' => $image,
		) : array(
			'twitter:card' => $image ? 'summary_large_image' : 'summary',
			'twitter:title' => $title, 'twitter:description' => $description, 'twitter:image' => $image,
		);
		$values[$name] = array_filter( $tags, 'strlen' );
	}
	return $values;
}

function social_robots( array $robots ): array {
	$robots['noimageindex'] = true;
	return $robots;
}

function share_marker( int $id, string $token, string $direction ): string {
	return wp_hash( implode( '|', array( 'llq-share', get_current_blog_id(), $id, $token, $direction ) ) );
}

function output_share_cards( int $id ): void {
	// Only an explicit administrator probe can request a one-response rendering receipt.
	$header = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_LLQ_CHECK'] ?? '' ) );
	if ( is_string( $header ) && preg_match( '/^([0-9]{10}\.[a-f0-9-]{36})\.([a-f0-9]{32})$/D', $header, $match )
		&& abs( time() - (int) substr( $match[1], 0, 10 ) ) <= 60 && ! is_user_logged_in() && ! is_paged() && (int) get_query_var( 'page' ) < 2
		&& hash_equals( share_marker( $id, $match[1], 'ask' ), $match[2] ) ) {
		echo '<meta name="llq-render" content="' . esc_attr( share_marker( $id, $match[1], 'answer' ) ) . '">' . "\n";
	}
	$selected = seo_card_settings( $id );
	if ( empty( $selected['formats'] ) || is_paged() || (int) get_query_var( 'page' ) > 1 ) { return; }
	$listing = current_listing( $id );
	foreach ( seo_card_values( $id ) as $format => $fields ) {
		if ( ! social_enabled( $id, 'Open Graph' === $format ? 'og' : 'x' ) ) { continue; }
		if ( $listing ) {
			$prefix = 'Open Graph' === $format ? 'og:' : 'twitter:';
			if ( isset( $fields['og:url'] ) ) { $fields['og:url'] = $listing['url']; }
			if ( listing_suffix( $listing ) ) { $fields[$prefix . 'title'] .= ' · ' . listing_suffix( $listing ); }
			$description = listing_description( $fields[$prefix . 'description'] ?? '', $listing );
			if ( '' !== $description ) { $fields[$prefix . 'description'] = $description; }
		}
		foreach ( $fields as $name => $value ) {
			echo '<meta data-llq-card="1" ', 'Open Graph' === $format ? 'property' : 'name', '="', esc_attr( $name ), '" content="', esc_attr( $value ), '">', "\n";
		}
	}
}
