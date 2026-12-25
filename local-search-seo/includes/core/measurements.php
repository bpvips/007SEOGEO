<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Only unambiguous aliases. SI prefixes are case-sensitive (mW, MW, ml, ML). */
function measurement_units(): array {
	return array(
		'ml' => 'mL', '毫升' => 'mL', 'l' => 'L', '升' => 'L', 'cl' => 'cL', '厘升' => 'cL',
		'μl' => 'μL', 'µl' => 'μL', 'µL' => 'μL', '微升' => 'μL',
		'毫米' => 'mm', '厘米' => 'cm', '米' => 'm', '千米' => 'km',
		'毫克' => 'mg', '克' => 'g', '千克' => 'kg', '公斤' => 'kg',
	);
}

function measurement_unit( string $unit ): string {
	return measurement_units()[$unit] ?? $unit;
}

/** Exact decimal comparison using a base unit and a power of ten. Never round or rewrite the original. */
function measurement_key( string $text, string $field = '' ): string {
	$raw = 'raw:' . $text;
	if ( preg_match( '/型号|货号|编号|编码|序列号|款号|(?:^|[\s_-])(?:model|sku|id|gtin|mpn|code|serial)(?:$|[\s_-])/iu', $field ) ) { return $raw; }
	if ( ! preg_match( '/^[\s\p{Z}]*([+-]?)([0-9]{1,40})(?:\.([0-9]{1,40}))?[\s\p{Z}]*([\p{L}µ]+)[\s\p{Z}]*$/uD', $text, $parts ) ) { return $raw; }
	$units = array(
		'μL' => array( 'volume', -6 ), 'mL' => array( 'volume', -3 ), 'cL' => array( 'volume', -2 ), 'L' => array( 'volume', 0 ),
		'mg' => array( 'mass', -3 ), 'g' => array( 'mass', 0 ), 'kg' => array( 'mass', 3 ),
		'mm' => array( 'length', -3 ), 'cm' => array( 'length', -2 ), 'm' => array( 'length', 0 ), 'km' => array( 'length', 3 ),
	);
	$unit = measurement_unit( $parts[4] );
	if ( ! isset( $units[$unit] ) ) { return $raw; }
	list( $dimension, $scale ) = $units[$unit];
	$digits = ltrim( $parts[2] . $parts[3], '0' );
	if ( '' === $digits ) { return $dimension . ':0'; }
	$mantissa = rtrim( $digits, '0' );
	$power = $scale - strlen( $parts[3] ) + strlen( $digits ) - strlen( $mantissa );
	return $dimension . ':' . ( '-' === $parts[1] ? '-' : '' ) . $mantissa . 'e' . $power;
}

function distinct_measurements( array $values, string $field ): array {
	$seen = array();
	foreach ( $values as $value ) {
		$key = measurement_key( (string) $value, $field );
		if ( ! isset( $seen[$key] ) ) { $seen[$key] = $value; }
	}
	return array_values( $seen );
}

function contains_measurement( array $values, string $expected, string $field ): bool {
	$wanted = measurement_key( $expected, $field );
	foreach ( $values as $value ) {
		if ( $wanted === measurement_key( (string) $value, $field ) ) { return true; }
	}
	return false;
}
