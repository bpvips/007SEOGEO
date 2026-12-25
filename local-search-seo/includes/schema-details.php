<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Only properties explicitly entered for this type may be added to its existing graph node. */
function schema_detail_fields(): array {
	return array(
		'service' => array( 'serviceType' => '服务类别', 'provider' => '服务机构', 'areaServed' => '服务地区', 'audience' => '适用对象' ),
		'course' => array( 'courseCode' => '课程编号', 'provider' => '开课机构', 'educationalLevel' => '课程程度', 'description' => '课程介绍' ),
		'software' => array( 'applicationCategory' => '应用类别', 'operatingSystem' => '操作系统', 'softwareVersion' => '版本号' ),
		'event' => array( 'startDate' => '开始日期', 'endDate' => '结束日期', 'venue' => '场地名称', 'address' => '场地地址', 'organizer' => '主办机构' ),
		'place' => array( 'business' => '地点性质', 'address' => '详细地址', 'telephone' => '公开电话', 'openingHours' => '营业时间' ),
		'person' => array( 'jobTitle' => '公开职务', 'worksFor' => '任职机构', 'description' => '公开简介' ),
		'organization' => array( 'legalName' => '登记全称', 'foundingDate' => '成立日期', 'address' => '办公地址', 'telephone' => '公开电话' ),
		'brand' => array( 'alternateName' => '品牌别名', 'slogan' => '品牌标语', 'description' => '品牌介绍' ),
		'product' => array( 'mpn' => '制造商零件编号（MPN）', 'gtin' => '商品条码（GTIN）' ),
	);
}

function schema_gtin_valid( string $value ): bool {
	if ( ! preg_match( '/^(?:\d{8}|\d{12,14})$/D', $value ) || ! trim( $value, '0' ) ) { return false; }
	$sum = 0;
	foreach ( str_split( strrev( $value ) ) as $pos => $digit ) {
		$sum += (int) $digit * ( $pos % 2 ? 3 : 1 );
	}
	return 0 === $sum % 10;
}

function schema_details_clean( string $kind, array $input ) {
	$out = array();
	foreach ( schema_detail_fields()[$kind] ?? array() as $key => $label ) {
		if ( ! isset( $input[$key] ) ) { continue; }
		if ( ! is_string( $input[$key] ) ) { return new \WP_Error( 'format', $label . '格式无效。' ); }
		$value = seo_plain_text( $input[$key] );
		if ( '' === $value ) { continue; }
		if ( mb_strlen( $value ) > 300 ) { return new \WP_Error( 'length', $label . '最多 300 字。' ); }
		if ( in_array( $key, array( 'startDate', 'endDate', 'foundingDate' ), true ) &&
			( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) ) {
			return new \WP_Error( 'date', $label . '需为有效日期。' );
		}
		if ( 'gtin' === $key && ! schema_gtin_valid( $value ) ) { return new \WP_Error( 'gtin', '请核对商品条码的位数和校验位。' ); }
		if ( 'business' === $key && 'local' !== $value ) { return new \WP_Error( 'type', '请选择有效的地点性质。' ); }
		$out[$key] = $value;
	}
	if ( isset( $out['endDate'] ) && ( ! isset( $out['startDate'] ) || $out['endDate'] < $out['startDate'] ) ) {
		return new \WP_Error( 'order', '请填写开始日期，结束日期不能早于开始日期。' );
	}
	if ( isset( $out['business'] ) && empty( $out['address'] ) ) { return new \WP_Error( 'address', '本地商家需要公开地址。' ); }
	if ( isset( $out['openingHours'] ) && ( empty( $out['business'] ) || ! preg_match( '/^(?:Mo|Tu|We|Th|Fr|Sa|Su)(?:[-,](?:Mo|Tu|We|Th|Fr|Sa|Su))* (?:[01]\d|2[0-3]):[0-5]\d-(?:[01]\d|2[0-3]):[0-5]\d$/D', $out['openingHours'] ) ) ) {
		return new \WP_Error( 'hours', '仅本地商家可填营业时间，格式例如 Mo-Fr 09:00-18:00。' );
	}
	return $out;
}

function schema_extra_node( int $id, string $kind, array $node, array $publisher ): array {
	if ( ! isset( schema_detail_fields()[$kind] ) ) { return $node; }
	$groups = get_post_meta( $id, meta_key( 'schema_details' ), true );
	$values = schema_details_clean( $kind, (array) ( $groups[$kind] ?? array() ) );
	if ( ! is_array( $values ) || ! $values ) { return $node; }
	if ( isset( $values['business'] ) ) {
		$node['@type'] = 'LocalBusiness';
		unset( $values['business'] );
	}
	if ( 'event' === $kind && ( isset( $values['address'] ) || isset( $values['venue'] ) ) ) {
		$node['location'] = array_filter( array( '@type' => 'Place', 'name' => $values['venue'] ?? '', 'address' => $values['address'] ?? '' ), 'strlen' );
		unset( $values['venue'], $values['address'] );
	}
	foreach ( $values as $key => $value ) {
		if ( in_array( $key, array( 'provider', 'organizer', 'worksFor' ), true ) ) {
			$value = 'Organization' === ( $publisher['@type'] ?? '' ) && $value === ( $publisher['name'] ?? '' )
				? array( '@id' => $publisher['@id'] ) : array( '@type' => 'Organization', 'name' => $value );
		} elseif ( 'audience' === $key ) {
			$value = array( '@type' => 'Audience', 'audienceType' => $value );
		}
		$node[$key] = $value;
	}
	return $node;
}

/** Invoked only from the native editor's nonce- and capability-checked save hook. */
function save_schema_details( int $id, array $input ): void {
	$kind = entity_kind( $id );
	if ( ! isset( schema_detail_fields()[$kind], $input[$kind] ) || ! is_array( $input[$kind] ) ) { return; }
	if ( 'product' === $kind && ( ! optional_module( 'product', $id ) || schema_shop_handles_product( get_post( $id ) ) ) ) { return; }
	$row = $input[$kind];
	$notice = 'local_seo_invalid_details_' . get_current_user_id() . '_' . $id;
	$groups = (array) ( get_post_meta( $id, meta_key( 'schema_details' ), true ) ?: array() );
	$previous = $groups[$kind] ?? array();
	$ticket = $row['_stamp'] ?? null;
	$session = $row['_editor'] ?? '';
	if ( ! is_string( $session ) || ! wp_is_uuid( $session ) || ! is_string( $ticket ) ) { return; }
	// Gutenberg may save the same mounted metabox several times without refreshing its HTML.
	$key = 'llq_preview_details_' . get_current_user_id() . '_' . $id . '_' . $kind . '_' . $session;
	$stamp = schema_details_stamp( $id, $kind, (array) $previous );
	if ( ! hash_equals( $stamp, $ticket ) && ! hash_equals( $stamp, (string) get_transient( $key ) ) ) {
		set_transient( $notice, '资料已在其他窗口改变，请刷新后再核对。', 120 );
		return;
	}
	$clean = schema_details_clean( $kind, $row );
	if ( is_wp_error( $clean ) ) {
		set_transient( $notice, $clean->get_error_message() . ' 本组资料保留原值。', 120 );
		return;
	}
	if ( $clean === $previous ) {
		delete_transient( $notice );
		return;
	}
	if ( 'place' === $kind && empty( $clean['business'] ) ) { $row['openingHours'] = ''; }
	if ( array_diff_key( (array) $previous, $row ) ) { return; }
	if ( $clean ) { $groups[$kind] = $clean; }
	else { unset( $groups[$kind] ); }
	if ( $groups ) { update_post_meta( $id, meta_key( 'schema_details' ), wp_slash( $groups ) ); }
	else { delete_post_meta( $id, meta_key( 'schema_details' ) ); }
	if ( ( get_post_meta( $id, meta_key( 'schema_details' ), true ) ?: array() ) !== $groups ) {
		set_transient( $notice, '补充资料未能确认保存，请刷新后核对。', 120 );
		return;
	}
	set_transient( $key, schema_details_stamp( $id, $kind, $clean ), HOUR_IN_SECONDS );
	delete_transient( $notice );
}

function schema_details_stamp( int $id, string $kind, array $values ): string {
	return wp_hash( serialize( array( get_current_user_id(), $id, $kind, $values ) ) );
}

function render_schema_details( int $id, string $saved ): void {
	$groups = get_post_meta( $id, meta_key( 'schema_details' ), true );
	$type = (string) get_post_type( $id );
	$default = '' === $saved ? entity_kind( $id ) : ( type_mapping( $type )['kind'] ?? '' );
	if ( '' === $default && ( inferred_product_type( $type ) || '' !== meta_value( $id, 'schema_model' ) ) && optional_module( 'product', $id ) ) {
		$default = 'product';
	}
	echo '<div data-llq-schema-details data-default="' . esc_attr( $default ) . '">';
	foreach ( schema_detail_fields() as $kind => $fields ) {
		if ( 'product' === $kind && ( ! optional_module( 'product', $id ) || schema_shop_handles_product( get_post( $id ) ) ) ) { continue; }
		$values = (array) ( $groups[$kind] ?? array() );
		$prefix = 'llq_details[' . $kind . ']';
		echo '<fieldset data-type="' . esc_attr( $kind ) . '" ' . ( ( $saved ?: $default ) !== $kind ? 'hidden' : '' ) . '>';
		echo '<legend>补充公开资料（选填）</legend><p>只填写访客在本页能核对的内容。留空不输出。</p>';
		foreach ( $fields as $key => $label ) {
			$value = $values[$key] ?? '';
			$name = esc_attr( $prefix . '[' . $key . ']' );
			echo '<label>' . esc_html( $label );
			if ( 'business' === $key ) {
				echo '<select name="' . esc_attr( $name ) . '"><option value="">普通地点</option><option value="local" ' . selected( $value, 'local', false ) . '>本地商家（有公开地址）</option></select>';
			} else {
				$type = in_array( $key, array( 'startDate', 'endDate', 'foundingDate' ), true ) ? 'date' : 'text';
				echo '<input type="' . esc_attr( $type ) . '" maxlength="300" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" ' . ( 'openingHours' === $key ? 'placeholder="Mo-Fr 09:00-18:00"' : '' ) . '>';
			}
			echo '</label>';
		}
		echo '<input type="hidden" name="' . esc_attr( $prefix . '[_editor]' ) . '" value="' . esc_attr( wp_generate_uuid4() ) . '">';
		echo '<input type="hidden" name="' . esc_attr( $prefix . '[_stamp]' ) . '" value="' . esc_attr( schema_details_stamp( $id, $kind, $values ) ) . '">';
		echo '<p role="status" class="description" data-schema-note></p></fieldset>';
	}
	echo '</div>';
}
