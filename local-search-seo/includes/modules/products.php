<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function product_entity_definition(): array {
	return array(
		'label' => __( '商品', 'local-search-seo' ),
		'schema' => 'Product',
		'fields' => array( 'model' => '型号', 'parameter' => '参数名', 'value' => '数值', 'unit' => '单位', 'condition' => '适用条件' ),
	);
}

/** Read horizontal specifications and vertical key/value tables, including previously published answers. */
function geo_table_parameters( \DOMXPath $xpath, \DOMElement $table, string $model ): \Generator {
	$headers = array(
		'参数' => 'name', '参数名' => 'name', '项目' => 'name', '规格' => 'name', 'parameter' => 'name',
		'型号' => 'model', 'model' => 'model', '值' => 'value', '数值' => 'value', 'value' => 'value',
		'单位' => 'unit', 'unit' => 'unit', '适用条件' => 'condition', '条件' => 'condition', 'condition' => 'condition',
	);
	$rows = $xpath->query( './tr | ./thead/tr | ./tbody/tr', $table );
	$columns = $vertical = array();
	$caption = $xpath->query( './caption', $table )->item( 0 );
	$caption_model = $caption && in_array( geo_text( $caption->textContent ), array( $model, $model . ' 参数' ), true );
	foreach ( $rows as $index => $row ) {
		if ( $xpath->query( './*[@rowspan or @colspan]', $row )->length ) { return; }
		$cells = array();
		foreach ( $xpath->query( './th | ./td', $row ) as $cell ) { $cells[] = geo_text( $cell->textContent ); }
		if ( ! $index ) {
			foreach ( $cells as $offset => $text ) {
				$field = $headers[strtolower( $text )] ?? '';
				if ( ! $field ) { continue; }
				if ( isset( $columns[$field] ) ) { return; }
				$columns[$field] = $offset;
			}
			if ( isset( $columns['name'], $columns['value'] ) ) { continue; }
		}
		if ( isset( $columns['name'], $columns['value'] ) ) {
			$values = array( 'line' => $index + 1 );
			foreach ( $columns as $field => $offset ) { $values[$field] = $cells[$offset] ?? ''; }
			if ( ! isset( $values['model'] ) && $caption_model ) { $values['model'] = $model; }
			if ( '' !== $values['name'] ) { yield $values; }
		} elseif ( 2 === count( $cells ) ) {
			$field = $headers[strtolower( rtrim( $cells[0], ':' ) )] ?? '';
			if ( ! $field ) { continue; }
			if ( isset( $vertical[$field] ) ) { return; }
			$vertical[$field] = $cells[1];
			if ( 'value' === $field ) { $vertical['line'] = $index + 1; }
		}
	}
	if ( isset( $vertical['value'] ) && ( isset( $vertical['model'] ) || isset( $vertical['name'] ) ) ) {
		if ( ! isset( $vertical['model'] ) && $caption_model ) { $vertical['model'] = $model; }
		yield $vertical;
	}
}

function geo_product_findings( \DOMXPath $xpath, \DOMNode $body, string $model, bool $model_visible, ?array &$parameters = null ): array {
	$findings = $previous = array();
	if ( ! $model_visible && '' !== $model ) {
		$findings[] = geo_finding( '待核对', '产品型号未确认', '已填写的型号未在正文中定位。' );
	}
	foreach ( $xpath->query( './/table[not(ancestor::table)]', $body ) as $table_index => $table ) {
		foreach ( geo_table_parameters( $xpath, $table, $model ) as $values ) {
			if ( count( $findings ) >= 12 ) { return $findings; }
			$name = $values['name'] ?? '';
			$value = $values['value'];
			$unit = $values['unit'] ?? '';
			$condition = $values['condition'] ?? '';
			$location = sprintf( '表格 %d，第 %d 行', $table_index + 1, $values['line'] );
			$here = $location . '「' . wp_html_excerpt( $name, 80, '…' ) . '」';
			$numeric = preg_match( '/^[+-]?\d+(?:\.\d+)?$/D', $value );
			if ( '' === $name ) { continue; } // Older Q&A tables have no parameter name.
			if ( '' === $value || ( $numeric && ( '' === $unit || '' === $condition ) ) ) {
				$findings[] = geo_finding( '待核对', '参数值、单位或条件待核对', $here . '。如该参数有单位或适用条件，请核对是否写清。' );
				continue;
			}
			if ( ! $model_visible || ( $values['model'] ?? '' ) !== $model || ! $numeric || strlen( $value ) > 40 ) { continue; }
			$key = serialize( array( $model, $name, measurement_unit( $unit ), $condition ) );
			$fact = compact( 'model', 'name', 'unit', 'condition', 'value', 'location' );
			if ( isset( $previous[$key] ) && geo_decimal_key( $previous[$key]['value'] ) !== geo_decimal_key( $value ) ) {
				if ( null !== $parameters ) { unset( $parameters[$key] ); }
				$findings[] = geo_finding( '待处理', '同单位、同条件下有不同参数值',
					$here . '为 ' . $value . '，' . $previous[$key]['location'] . ' 为 ' . $previous[$key]['value'] . ' ' . $unit . '。型号：' . $model . '。条件：' . $condition );
			} elseif ( ! isset( $previous[$key] ) ) {
				$previous[$key] = $fact;
				if ( null !== $parameters && count( $parameters ) < 100 ) { $parameters[$key] = $fact; }
			}
		}
	}
	return $findings;
}
