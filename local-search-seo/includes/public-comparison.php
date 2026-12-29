<?php
/** Compact observations for comparing public pages in the same check window. */
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function coverage_fact_labels(): array {
	return array( 'logo' => '机构标志', 'model' => '商品型号', 'brand' => '商品品牌', 'sku' => 'SKU', 'spec' => '商品规格', 'author' => '文章署名', 'published' => '发布时间', 'publisher' => '发布者', 'trail' => '栏目路径', 'service' => '服务机构', 'platform' => '适用系统' );
}

/** Only the single, complete Product for this URL can describe its published properties. */
function public_product_evidence( array $product, string $base ): array {
	if ( ! $base || ! empty( $product['isVariantOf'] ) || ! empty( $product['hasVariant'] ) ) { return array(); }
	$target = inspection_canonical_key( $base, '' );
	if ( '' === $target ) { return array(); }
	$self = false;
	foreach ( array( 'url', 'mainEntityOfPage', '@id' ) as $key ) {
		if ( empty( $product[ $key ] ) ) { continue; }
		$url = $product[ $key ];
		if ( is_array( $url ) ) { $url = $url['@id'] ?? ''; }
		if ( ! is_string( $url ) || '' === trim( $url ) || strlen( $url ) > 2048 ) { return array(); }
		$address = explode( '#', inspection_canonical_key( $url, $base ), 2 )[0];
		if ( $target !== $address ) {
			if ( '@id' === $key && $self ) { continue; }
			return array();
		}
		$self = true;
	}
	if ( ! $self ) { return array(); }
	$list = $product['additionalProperty'] ?? array();
	if ( ! is_array( $list ) ) { return array(); }
	if ( isset( $list['name'] ) ) { $list = array( $list ); }
	if ( count( $list ) > 24 ) { return array(); }
	$names = array();
	foreach ( $list as $property ) {
		if ( ! is_array( $property ) || ! is_string( $property['name'] ?? null ) || strlen( $property['name'] ) > 200 ) { return array(); }
		$name = inspection_normalize_text( wp_strip_all_tags( $property['name'] ) );
		if ( '' === $name || mb_strlen( $name ) > 40 || preg_match( '~[<>@{}]|://~', $name ) ) { return array(); }
		$value = $property['value'] ?? null;
		if ( is_array( $value ) ) { return array(); }
		$range = is_numeric( $property['minValue'] ?? null ) || is_numeric( $property['maxValue'] ?? null );
		if ( $range || ( is_scalar( $value ) && ( ! is_string( $value ) || '' !== trim( $value ) ) ) ) {
			$names[ seo_title_key( $name ) ] = $name;
		}
	}
	return array( 'names' => array_values( $names ) );
}

/** Only flag a whole title wrapped in boilerplate, never a concrete product detail. */
function product_description_shell( string $description, string $name ): bool {
	$description = seo_title_key( $description );
	$name = seo_title_key( $name );
	if ( mb_strlen( $name ) < 4 || $name === $description || 1 !== substr_count( $description, $name ) ) { return false; }
	list( $before, $after ) = explode( $name, $description, 2 );
	return (bool) preg_match( '/^(?:查看|了解|浏览|点击查看|了解更多|view|discover|learn more about|see|explore|details for)?$/uD', trim( $before ) )
		&& (bool) preg_match( '/^(?:的)?(?:产品|商品)?(?:详情|资料|信息|详细信息|详细资料|介绍|产品|商品|product details|details|information)?[。.!！]?$/uD', trim( $after ) );
}

/** Gather direct public categories once at sample time. Never load terms for an entire report. */
function coverage_product_sample( array $row, array $fields ): array {
	$info = $fields['schema'][0]['product_evidence'] ?? array();
	$id   = (int) ( $row['map_context']['content_id'] ?? 0 );
	$type = $row['map_context']['type'] ?? '';
	if ( ! $id || ! $type || ! isset( $info['names'] ) || empty( $row['fresh'] ) || $row['url'] !== $row['final']
		|| ! empty( $row['critical'] ) || ! empty( $row['noindex'] ) || ! empty( $row['alternate'] )
		|| ! empty( $row['map_context']['variant'] ) || ! empty( $row['map_context']['paged'] )
		|| ! empty( $fields['schema'][0]['partial'] ) || count( $fields['canonical'] ?? array() ) !== 1 ) { return array(); }
	$taxonomies = array();
	foreach ( get_object_taxonomies( $type, 'objects' ) as $tax ) {
		if ( $tax->hierarchical && is_taxonomy_viewable( $tax ) ) { $taxonomies[] = $tax->name; }
	}
	if ( ! $taxonomies ) { return array(); }
	$terms = wp_get_object_terms( $id, $taxonomies, array(
		'number' => 4, 'orderby' => 'term_id', 'order' => 'ASC', 'update_term_meta_cache' => false,
	) );
	if ( ! is_array( $terms ) ) { return array(); }
	$groups = array();
	foreach ( array_slice( $terms, 0, 4 ) as $term ) {
		if ( empty( $term->term_id ) || ! in_array( $term->taxonomy, $taxonomies, true ) ) { continue; }
		$key = $type . ':' . $term->taxonomy . ':' . $term->term_id;
		$groups[ $key ] = mb_substr( wp_strip_all_tags( $term->name ), 0, 60 );
	}
	return $groups ? array( 'categories' => $groups, 'names' => $info['names'] ) : array();
}

/** Compare a maximum of four reported properties per category, never infer values or a requirement. */
function coverage_product_gaps( array &$rows, array $finals ): void {
	$sets = array();
	foreach ( $finals as $offset ) {
		$row = $rows[ $offset ];
		if ( empty( $row['product']['categories'] ) || ! is_array( $row['product']['names'] ?? null ) || empty( $row['object'] ) || empty( $row['fresh'] )
			|| ! empty( $row['needs_recheck'] ) || ! empty( $row['noindex'] ) || ! empty( $row['alternate'] )
			|| $row['url'] !== $row['final'] ) { continue; }
		foreach ( $row['product']['categories'] as $key => $category ) {
			$sets[ $key ][ $row['object'] ] = $offset;
		}
	}
	foreach ( $sets as $key => $items ) {
		$peers = count( $items ) - 1;
		if ( $peers < 4 ) { continue; }
		$counts = $examples = $fields = array();
		foreach ( $items as $offset ) {
			foreach ( $rows[ $offset ]['product']['names'] as $label ) {
				$name = seo_title_key( $label );
				if ( isset( $fields[ $offset ][ $name ] ) ) { continue; }
				$fields[ $offset ][ $name ] = true;
				$counts[ $name ] = 1 + ( $counts[ $name ] ?? 0 );
				if ( ! isset( $examples[ $name ] ) ) { $examples[ $name ] = array( $offset, $label ); }
			}
		}
		arsort( $counts, SORT_NUMERIC );
		$shown = 0;
		foreach ( $counts as $name => $count ) {
			if ( $count > $peers ) { continue; }
			if ( $count < 4 || $count * 5 < $peers * 4 || ++$shown > 4 ) { break; }
			foreach ( $items as $offset ) {
				$sample = $rows[ $offset ]['product'];
				if ( isset( $fields[ $offset ][ $name ] ) ) { continue; }
				$prior = $rows[ $offset ]['review']['properties'][ $name ] ?? array();
				if ( $prior && $prior['count'] >= $count ) { continue; }
				$rows[ $offset ]['review']['properties'][ $name ] = array(
					'category' => $sample['categories'][ $key ], 'count' => $count, 'peers' => $peers,
					'example' => $rows[ $examples[ $name ][0] ]['final'], 'label' => $examples[ $name ][1],
				);
			}
		}
	}
}

/** Never treat a second page of the same listing as a new editorial subject. */
function comparison_page_kind( string $key ): string {
	if ( preg_match( '/^(?:term:[^:]+:\d+|archive:[^:]+)$/D', $key ) ) { return 'archive'; }
	if ( preg_match( '/^(?:content:\d+|home)$/D', $key ) ) { return 'content'; }
	return '';
}

function coverage_mixed_member( array $row ): string {
	if ( empty( $row['fresh'] ) || ! empty( $row['alternate'] ) || ! empty( $row['noindex'] ) || ! empty( $row['critical'] )
		|| ! empty( $row['map_context']['paged'] ) || ! empty( $row['needs_recheck'] ) || ( $row['url'] ?? '' ) !== ( $row['final'] ?? '' ) ) { return ''; }
	return comparison_page_kind( $row['object'] ?? '' );
}

function coverage_mixed_group( array $rows, array $members ): bool {
	$kinds = array();
	foreach ( $members as $id ) {
		$kind = coverage_mixed_member( $rows[ $id ] );
		if ( $kind ) { $kinds[ $kind ] = true; }
		if ( isset( $kinds['archive'], $kinds['content'] ) ) { return true; }
	}
	return false;
}

/** A recent single-page observation must be for a distinct, indexable, direct page. */
function recent_comparison_kind( array $item, string $object, string $url ): string {
	$fields = $item['fields'] ?? array();
	if ( '已验证' !== ( $item['status'] ?? '' ) || ! empty( $item['needs_recheck'] ) || empty( $item['observed_html'] )
		|| ( $item['chain'] ?? array() ) !== array( $url ) || ( $item['context']['paged'] ?? 1 ) > 1
		|| count( $fields['canonical'] ?? array() ) !== 1 || ! empty( $item['errors'] ) ) { return ''; }
	$canonical = inspection_canonical_key( $fields['canonical'][0]['value'] ?? '', $url );
	if ( '' === $canonical || inspection_canonical_key( $url, '' ) !== $canonical
		|| inspection_robot_limits( array_merge( $fields['robots'] ?? array(), $fields['X-Robots-Tag'] ?? array() ) )[0] ) { return ''; }
	return comparison_page_kind( $object );
}

/** Only a compact pair of current object types is needed to flag an earlier match. */
function recent_mixed_titles( array $history, array $items ): array {
	$keys = array();
	foreach ( $items as $item ) {
		if ( ! empty( $item['needs_recheck'] ) || empty( $item['chain'][0] ) || ! is_string( $item['chain'][0] ) ) { continue; }
		$keys[ seo_title_url_key( $item['chain'][0] ) ] = $item['time'] ?? 0;
	}
	$sets = array();
	foreach ( $history as $key => $sample ) {
		$kind = $sample['comparison'] ?? '';
		if ( ! in_array( $kind, array( 'content', 'archive' ), true ) || ! is_string( $sample['key'] ?? null )
			|| '' === $sample['key'] || ! is_string( $sample['title'] ?? null ) || ! is_string( $sample['url'] ?? null )
			|| ! is_int( $sample['time'] ?? null ) || '可比较' !== ( $sample['status'] ?? '' ) ) { continue; }
		$hash = $sample['key'];
		$sets[ $hash ][ $kind ] = $sample;
		if ( isset( $keys[ $key ] ) && $sample['time'] === $keys[ $key ] ) { $sets[ $hash ]['current'] = true; }
	}
	return array_filter( $sets, static function ( $set ) {
		return isset( $set['archive'], $set['content'], $set['current'] );
	} );
}

function render_mixed_titles( array $items ): void {
	$matches = recent_mixed_titles( inspection_title_history(), $items );
	if ( ! $matches ) { return; }
	echo '<details class="llq-question"><summary>内容与归档标题相同 · ' . count( $matches ) . ' 组</summary>';
	echo '<p>近一小时的已验证样本中，内容页和归档页使用同一标题。建议区分具体内容与目录用途。每组各举一例。</p>';
	foreach ( $matches as $pair ) {
		echo '<p><strong>' . esc_html( $pair['content']['title'] ) . '</strong><br>';
		foreach ( array( 'content' => '内容页', 'archive' => '归档页' ) as $kind => $label ) {
			$sample = $pair[ $kind ];
			echo esc_html( $label . ' · ' . wp_date( 'H:i', $sample['time'] ) ) . ' <a href="' . esc_url( inspection_url( array( 'target' => $sample['url'] ) ) ) . '">' . esc_html( $sample['url'] ) . '</a><br>';
		}
		echo '</p>';
	}
	echo '</details>';
}
