<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Only suggest field names whose values can be matched in a public post. No raw metadata is returned. */
function mapping_check(): void {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) ) { wp_send_json_error( null, 403 ); }
	check_ajax_referer( 'llq_mapping_check', 'nonce' );
	$type = maintenance_input( $_POST, 'kind' );
	if ( ! in_array( $type, audit_content_types(), true ) ) { wp_send_json_error( '此类型不可公开检查。', 400 ); }
	$fields = product_mapping_fields();
	$requested = array();
	foreach ( $fields as $field => $label ) {
		$value = maintenance_input( $_POST, $field );
		if ( '' !== $value && ! public_product_key( $value ) ) { wp_send_json_error( '仅可核对公开的简单字段名。', 400 ); }
		if ( '' !== $value ) { $requested[$field] = $value; }
	}
	$posts = get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'has_password' => false, 'numberposts' => 12, 'orderby' => 'ID', 'order' => 'DESC' ) );
	$counts = $suggestions = array();
	$total = 0;
	foreach ( $posts as $post ) {
		if ( ! bulk_eligible( $post->ID ) || strlen( $post->post_content ) > 524288 ) { continue; }
		++$total;
		list( $body ) = product_evidence( $post->post_content );
		$text = entity_text( $post->post_title ) . ' ' . $body;
		$meta = get_post_meta( $post->ID );
		$keys = $requested;
		foreach ( array_slice( array_keys( $meta ), 0, 200 ) as $name ) {
			if ( public_product_key( $name ) && preg_match( '/(?:^|[_-])(brand|model|sku)(?:[_-]?(?:name|number|code))?$/iD', $name ) ) { $keys[] = $name; }
		}
		foreach ( array_unique( $keys ) as $key ) {
			$values = get_post_meta( $post->ID, $key, false );
			if ( ! is_array( $values ) || 1 !== count( $values ) || ! is_string( $values[0] ) || mb_strlen( $values[0] ) > 120 ) { continue; }
			$value = seo_plain_text( $values[0] );
			if ( '' === $value || ! entity_contains( $text, $value ) ) { continue; }
			$counts[$key] = 1 + ( $counts[$key] ?? 0 );
		}
	}
	arsort( $counts );
	foreach ( $fields as $field => $label ) {
		$key = $requested[$field] ?? '';
		$choices = array();
		foreach ( $counts as $name => $count ) {
			if ( preg_match( '/(?:^|[_-])' . $field . '(?:[_-]?(?:name|number|code))?$/iD', $name ) ) {
				$choices[] = array( 'key' => $name, 'count' => $count );
				if ( count( $choices ) >= 3 ) { break; }
			}
		}
		$suggestions[$field] = array( 'label' => $label, 'current' => $key, 'matched' => $counts[$key] ?? 0, 'choices' => $choices );
	}
	wp_send_json_success( array( 'total' => $total, 'fields' => $suggestions ) );
}
