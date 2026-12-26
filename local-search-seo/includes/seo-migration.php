<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Read-only inventory. Only literal, lossless field values are eligible for an explicit batch. */
function migration_keys( string $vendor ): array {
	$keys = array(
		'yoast' => array( 'title' => '_yoast_wpseo_title', 'description' => '_yoast_wpseo_metadesc', 'canonical' => '_yoast_wpseo_canonical', 'noindex' => '_yoast_wpseo_meta-robots-noindex' ),
		'rank' => array( 'title' => 'rank_math_title', 'description' => 'rank_math_description', 'canonical' => 'rank_math_canonical_url', 'noindex' => 'rank_math_robots' ),
	);
	return $keys[$vendor] ?? array();
}

function migration_values( int $id, string $vendor ): array {
	$rows = array();
	foreach ( migration_keys( $vendor ) as $field => $key ) {
		$values = get_post_meta( $id, $key, false );
		if ( ! $values ) { continue; }
		$value = $values[0];
		$skip = '';
		if ( ! is_string( $value ) && ! is_array( $value ) ) { $skip = '非标准来源值'; }
		elseif ( count( $values ) !== 1 ) { $skip = '有多条来源记录'; }
		elseif ( '' !== meta_value( $id, $field ) || ( in_array( $field, array( 'title', 'description' ), true ) && '' !== text_override( $id, $field ) ) ) { $skip = '本站已有手填值'; }
		elseif ( 'noindex' === $field ) {
			if ( ( 'yoast' === $vendor && '1' === $value ) || ( 'rank' === $vendor && ( 'noindex' === $value || array( 'noindex' ) === $value ) ) ) {
				$value = '1';
			} else { $skip = '仅支持单独的 noindex'; }
		} elseif ( ! is_string( $value ) || '' === trim( $value ) ) { $skip = '空值或非文本'; }
		elseif ( 'canonical' === $field ) {
			if ( ! inspection_scope( $value ) || preg_match( '/%%|%[a-z_][a-z_0-9]*%/i', $value ) ) { $skip = '非本站有效规范网址或含变量'; }
		} elseif ( preg_match( '/%[^%]*%|[{}]|\[[^\]]+\]/u', $value ) || seo_plain_text( $value ) !== $value || mb_strlen( $value ) > 2000 ) {
			$skip = '模板或格式需人工转换';
		}
		$rows[$field] = array(
			'key' => $key, 'value' => $skip ? '' : $value, 'skip' => $skip,
			'raw' => is_string( $values[0] ) ? $values[0] : wp_json_encode( $values[0], JSON_UNESCAPED_UNICODE ),
			'signature' => hash( 'sha256', (string) maybe_serialize( $values[0] ) ),
		);
	}
	return $rows;
}

function migration_preview( array $input ) {
	$vendor = is_string( $input['vendor'] ?? null ) ? $input['vendor'] : '';
	$ids = array_unique( array_map( 'absint', array_filter( (array) ( $input['ids'] ?? array() ), 'is_scalar' ) ) );
	if ( ! migration_keys( $vendor ) || ! $ids || count( $ids ) > 20 ) { return new \WP_Error( 'selection', '请选择一个来源和 1 至 20 项内容。' ); }
	$changes = array();
	foreach ( $ids as $id ) {
		if ( ! bulk_eligible( $id ) || is_layout_type( get_post_type( $id ) ) ) { continue; }
		foreach ( migration_values( $id, $vendor ) as $field => $src ) {
			if ( $src['skip'] || ! in_array( $field, (array) ( $input['fields'] ?? array() ), true ) ) { continue; }
			$changes[] = array(
				'post' => $id, 'name' => get_the_title( $id ), 'field' => $field, 'status' => 'preview',
				'before' => '', 'after' => $src['value'], 'edit_stamp' => meta_value( $id, $field . '_edit_stamp' ),
				'was' => bulk_effective( $id, $field, '' ), 'will' => bulk_effective( $id, $field, $src['value'] ),
				'route' => editor_output_route( $id, $field ), 'vendor' => $vendor, 'origin' => $src['key'], 'signature' => $src['signature'],
			);
		}
	}
	if ( ! $changes ) { return new \WP_Error( 'empty', '没有可安全迁移的所选字段。已保留现有资料。' ); }
	$token = wp_generate_uuid4();
	return set_transient( bulk_preview_key( $token ), $changes, 30 * MINUTE_IN_SECONDS ) ? $token : maintenance_error();
}

function migration_labels(): array {
	return array( 'title' => '搜索标题', 'description' => '描述', 'canonical' => '规范网址', 'noindex' => '禁止索引（noindex）' );
}

function render_seo_migration(): void {
	$vendor = 'rank' === query_value( 'vendor' ) ? 'rank' : 'yoast';
	$page = max( 1, absint( query_value( 'migrate_page' ) ) );
	$url = maintenance_url( 'bulk', array( 'mode' => 'migration' ) );
	echo '<section class="llq-panel"><h2>旧插件数据迁移</h2><div class="llq-actions">';
	foreach ( array( 'yoast' => 'Yoast SEO', 'rank' => 'Rank Math' ) as $key => $label ) {
		echo '<a class="button ' . ( $key === $vendor ? 'button-primary' : '' ) . '" href="' . esc_url( add_query_arg( 'vendor', $key, $url ) ) . '">' . esc_html( $label ) . '</a>';
	}
	echo '</div><p>仅盘点公开内容的单页字段。跳过手填值、未知模板及复合索引指令。迁移不会停用旧插件或改变输出分工。</p>';
	$conditions = array( 'relation' => 'OR' );
	foreach ( migration_keys( $vendor ) as $key ) { $conditions[] = array( 'key' => $key, 'compare' => 'EXISTS' ); }
	$query = new \WP_Query( array( 'post_type' => audit_content_types(), 'post_status' => 'publish', 'has_password' => false,
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- 仅由管理员主动盘点指定插件的源字段，每页 20 项。
		'posts_per_page' => 20, 'paged' => $page, 'ignore_sticky_posts' => true, 'orderby' => 'ID', 'order' => 'ASC', 'meta_query' => $conditions ) );
	echo '<p>' . esc_html( sprintf( '匹配 %d 项 · 第 %d 页', $query->found_posts, $page ) ) . '</p>';
	if ( $query->posts ) {
		maintenance_form( 'migrate_preview', array( 'vendor' => $vendor ) );
		echo '<div class="llq-table-wrap"><table class="widefat striped"><thead><tr><th>选择页面</th><th>来源记录与处理方式</th></tr></thead><tbody>';
		foreach ( $query->posts as $post ) {
			if ( ! bulk_eligible( $post->ID ) ) { continue; }
			$fields = migration_values( $post->ID, $vendor );
			$can = array_filter( array_column( $fields, 'skip' ), static function ( $skip ) { return '' === $skip; } );
			echo '<tr><td><label><input type="checkbox" name="ids[]" value="' . (int) $post->ID . '" ' . disabled( ! $can, true, false ) . '> ' . esc_html( $post->post_title . ' #' . $post->ID ) . '</label></td><td>';
			foreach ( $fields as $field => $row ) {
				echo '<div><strong>' . esc_html( migration_labels()[$field] ) . '</strong> · ' . esc_html( $row['skip'] ?: '可迁移' ) . ' · ' . esc_html( wp_html_excerpt( (string) $row['raw'], 160, '…' ) ) . '</div>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div><p>选择要迁移的字段。禁止索引可能使页面退出搜索结果，请单独核对。</p>';
		foreach ( migration_labels() as $field => $name ) {
			echo '<label><input type="checkbox" name="fields[]" value="' . esc_attr( $field ) . '" ' . checked( in_array( $field, array( 'title','description' ), true ), true, false ) . '> ' . esc_html( $name ) . '</label>　';
		}
		submit_button( '预览迁移' );
		echo '</form>';
	}
	maintenance_nav( add_query_arg( 'vendor', $vendor, $url ), 'migrate_page', $page, $page < $query->max_num_pages );
	echo '</section>';
}
