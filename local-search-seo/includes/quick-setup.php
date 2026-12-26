<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/quick-setup-view.php';

function quick_setup_url( string $step = 'start', string $token = '' ): string {
	$args = array( 'page' => 'local-search-seo', 'setup' => $step );
	if ( $token ) { $args['ticket'] = $token; }
	return add_query_arg( $args, admin_url( 'admin.php' ) );
}

function quick_setup_key( string $token ): string {
	return 'llq_preview_setup_' . get_current_user_id() . '_' . $token;
}

function quick_setup_signature(): string {
	return output_settings_signature( array(
		get_option( 'llq_site_profile', array() ), get_option( 'llq_output_settings', array() ),
		get_option( 'llq_geo_brand', array() ), output_seo_providers(), output_owner( 'schema', 0 ),
		get_option( 'show_on_front' ), get_option( 'page_on_front' ),
	) );
}

function quick_setup_local(): bool {
	$settings = (array) get_option( 'llq_output_settings' );
	return ! output_seo_provider() && ! output_is_manually_delegated( 'schema', $settings );
}

/** Only offer empty fields on individually editable, public pages without another schema owner. */
function quick_setup_eligible( int $id, string $field ): bool {
	if ( ! $id || ! route_public_post( $id ) || ! current_user_can( 'edit_post', $id )
		|| ! owns_output( 'schema', $id ) || metadata_exists( 'post', $id, meta_key( $field ) ) || is_homepage_id( $id ) ) { return false; }
	$post = get_post( $id );
	if ( is_layout_type( $post->post_type ) ) { return false; }
	$kind = meta_value( $id, 'schema_kind' ) ?: entity_kind( $id );
	if ( 'schema_author' === $field ) {
		return ( in_array( $kind, array( 'article', 'news', 'guide' ), true ) || ( 'post' === $post->post_type && 'general' === $kind ) )
			&& 'wp' !== meta_value( $id, 'schema_author_source' ) && '' === meta_value( $id, 'schema_author_url' );
	}
	if ( 'schema_brand' !== $field || 'product' !== $kind || ! optional_module( 'product', $id ) ) { return false; }
	$product = product_record( $post );
	return ! $product['managed'] && ! $product['conflicts'] && '' === $product['brand'] && '' === product_field_value( $id, 'brand' );
}

function quick_setup_choices( string $field ): array {
	$types = array();
	foreach ( managed_post_types() as $type ) {
		if ( is_layout_type( $type ) ) { continue; }
		$kind = type_mapping( $type )['kind'] ?? '';
		if ( 'schema_author' === $field ? ( 'post' === $type || in_array( $kind, array( 'article', 'guide', 'news' ), true ) ) : inferred_product_type( $type ) ) {
			$types[] = $type;
		}
	}
	if ( ! $types ) { return array(); }
	$ids = get_posts( array( 'post_type' => $types, 'post_status' => 'publish', 'has_password' => false, 'numberposts' => 20, 'fields' => 'ids' ) );
	$choices = array();
	foreach ( $ids as $id ) {
		if ( quick_setup_eligible( $id, $field ) ) { $choices[$id] = get_the_title( $id ) ?: '#' . $id; }
		if ( count( $choices ) >= 10 ) { break; }
	}
	return $choices;
}

function quick_setup_post_signature( int $id, string $field ): string {
	$post = get_post( $id );
	if ( ! $post || ! current_user_can( 'edit_post', $id ) || ! route_public_post( $id ) || ! owns_output( 'schema', $id ) ) { return ''; }
	return output_settings_signature( array( $post->post_title, $post->post_content, $post->post_author, $post->post_modified_gmt,
		get_post_meta( $id, meta_key( $field ), false ), meta_value( $id, 'schema_kind' ), meta_value( $id, 'schema_author_source' ), meta_value( $id, 'schema_author_url' ) ) );
}

function quick_setup_plan( array $input ) {
	if ( ! hash_equals( quick_setup_signature(), maintenance_input( $input, 'signature' ) ) ) {
		return new \WP_Error( 'changed', '站点设置已变化，请重新打开快速配置。' );
	}
	$profile = site_profile();
	$output = (array) get_option( 'llq_output_settings', array() );
	$brand = geo_brand_profile( $output )['brand'];
	$type = maintenance_input( $input, 'publisher' );
	if ( ! in_array( $type, array( 'organization', 'person', 'auto', 'none' ), true ) ) { return new \WP_Error( 'type', '请选择网站主体。' ); }
	$values = array();
	foreach ( array( 'organization', 'name', 'brand', 'schema_author', 'schema_brand' ) as $key ) {
		$values[$key] = seo_plain_text( maintenance_input( $input, $key ) );
		if ( mb_strlen( $values[$key] ) > 120 ) { return new \WP_Error( 'length', '名称或署名不能超过 120 字。' ); }
	}
	$labels = array( 'auto' => '沿用默认', 'organization' => '组织', 'person' => '个人', 'none' => '不声明' );
	$changes = array();
	$add = static function ( string $option, string $field, $value, string $label, string $from, string $to ) use ( &$changes ) {
		if ( $from === $to ) { return; }
		$raw = (array) get_option( $option, array() );
		$changes[] = array( 'group' => $option, 'field' => $field, 'new' => $value, 'old' => $raw[$field] ?? null,
			'label' => $label, 'from' => $from, 'to' => $to );
	};
	$add( 'llq_site_profile', 'type', $type, '网站主体', $labels[$profile['type']] ?? '沿用默认', $labels[$type] );
	if ( 'person' === $type ) {
		if ( ! $values['name'] || is_email( $values['name'] ) ) { return new \WP_Error( 'person', '请填写可公开的姓名或笔名，不能使用邮箱。' ); }
		$add( 'llq_site_profile', 'name', $values['name'], '个人署名', $profile['name'], $values['name'] );
	}
	if ( 'organization' === $type && '' === $values['organization'] ) { return new \WP_Error( 'org', '请填写机构的公开全称，或选择暂不声明。' ); }
	if ( in_array( $type, array( 'auto', 'organization' ), true ) && '' !== $values['organization'] ) {
		$add( 'llq_output_settings', 'organization', $values['organization'], '机构全称', $output['organization'] ?? '', $values['organization'] );
	}
	$source = maintenance_input( $input, 'source' );
	if ( $source && ( strlen( $source ) > 2048 || ! schema_public_url( $source ) ) ) { return new \WP_Error( 'url', '请填写完整的公开出处网址。' ); }
	if ( '' !== $values['brand'] ) {
		$new = array( 'value' => $values['brand'], 'source' => schema_public_url( $source ) );
		$format = static function ( $data ) { return trim( $data['value'] . ' ' . $data['source'] ); };
		$add( 'llq_geo_brand', 'brand', $new, 'GEO 品牌与出处', $format( $brand ), $format( $new ) );
	} elseif ( $source && $source !== $brand['source'] ) { return new \WP_Error( 'brand', '请同时填写该出处所对应的品牌。' ); }
	if ( quick_setup_local() ) {
		foreach ( array( 'schema' => '本站结构化数据', 'schema_breadcrumbs' => '结构化栏目路径' ) as $field => $label ) {
			$choice = maintenance_input( $input, $field );
			if ( ! in_array( $choice, array( 'on', 'off' ), true ) ) { continue; }
			if ( 'schema_breadcrumbs' === $field && 'off' === maintenance_input( $input, 'schema' ) ) { continue; }
			$on = 'on' === $choice;
			$add( 'llq_output_settings', $field, $on, $label, ! empty( $output[$field] ) ? '开启' : '关闭', $on ? '开启' : '关闭' );
		}
		foreach ( array( 'schema_author' => '公开作者', 'schema_brand' => '商品品牌' ) as $field => $label ) {
			$raw_id = maintenance_input( $input, $field . '_id' );
			if ( '' !== $raw_id && ! preg_match( '/^[1-9][0-9]{0,17}$/D', $raw_id ) ) { return new \WP_Error( 'id', '请选择有效的内容。' ); }
			$id = (int) $raw_id;
			$text = $values[$field];
			if ( ! $id && '' === $text ) { continue; }
			if ( ! $id || '' === $text || is_email( $text ) || ! quick_setup_eligible( $id, $field ) ) {
				return new \WP_Error( 'page', '请选一篇仍可编辑的公开内容，填写该页公开的资料。已有资料、受保护或已让权的页面请在原编辑器核对。' );
			}
			$changes[] = array( 'group' => 'post', 'id' => $id, 'field' => $field, 'new' => schema_meta_clean( $field, $text ),
				'old' => null, 'label' => $label . ' · ' . get_the_title( $id ) . ' (#' . $id . ')', 'from' => '', 'to' => $text );
		}
	}
	if ( ! $changes ) { return new \WP_Error( 'empty', '目前没有需要保存的改动。可直接检查公开页面。' ); }
	return $changes;
}

function quick_setup_stamp( array $changes ): string {
	$keys = array( quick_setup_signature() );
	foreach ( $changes as $row ) {
		if ( 'post' !== $row['group'] ) { continue; }
		$stamp = quick_setup_post_signature( $row['id'], $row['field'] );
		if ( ! $stamp ) { return ''; }
		$keys[] = $stamp;
	}
	return output_settings_signature( $keys );
}

/** Preserve every unselected key, including fields from older versions and inactive modules. */
function quick_setup_save_options( string $option, array $patch ): bool {
	$current = (array) get_option( $option, array() );
	$expected = $current;
	foreach ( $patch as $key => $value ) {
		if ( null === $value ) { unset( $expected[$key] ); }
		else { $expected[$key] = $value; }
	}
	$merge = static function ( $validated ) use ( $current, $patch ) {
		$merged = $current;
		foreach ( $patch as $key => $value ) {
			if ( null === $value ) { unset( $merged[$key] ); }
			elseif ( isset( $validated[$key] ) ) { $merged[$key] = $validated[$key]; }
		}
		return $merged;
	};
	$hook = 'sanitize_option_' . $option;
	add_filter( $hook, $merge, PHP_INT_MAX );
	try {
		// The registered profile validator requires a subject even when undoing the first selection.
		$input = 'llq_site_profile' === $option ? $expected + array( 'type' => 'auto' ) : $expected;
		update_option( $option, $input );
	} finally {
		remove_filter( $hook, $merge, PHP_INT_MAX );
	}
	return get_option( $option, array() ) === $expected;
}

function quick_setup_write( array $changes, bool $undo ): bool {
	$options = $posts = array();
	foreach ( $changes as $row ) {
		if ( 'post' === $row['group'] ) { $posts[] = $row; }
		else { $options[$row['group']][$row['field']] = $undo ? $row['old'] : $row['new']; }
	}
	foreach ( $options as $name => $patch ) {
		if ( ! quick_setup_save_options( $name, $patch ) ) { return false; }
	}
	foreach ( $posts as $row ) {
		$id = $row['id'];
		$key = meta_key( $row['field'] );
		if ( $undo ) {
			if ( ! delete_post_meta( $id, $key, wp_slash( $row['new'] ) ) ) { return false; }
		} else {
			if ( ! add_post_meta( $id, $key, wp_slash( $row['new'] ), true ) ) { return false; }
		}
	}
	return true;
}

/** Commit the approved fields together. Issue the undo ticket only after a successful commit. */
function quick_setup_commit( string $token, array $state ): bool {
	global $wpdb;
	$sqlite = ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ) || ( defined( 'DATABASE_TYPE' ) && 'sqlite' === DATABASE_TYPE );
	if ( ! $sqlite ) {
		foreach ( array( $wpdb->options, $wpdb->postmeta ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 提交前重新检查设置和元数据表的事务支持。
			$row = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS WHERE Name=%s', $table ), ARRAY_A );
			if ( ! in_array( strtolower( $row['Engine'] ?? '' ), array( 'innodb', 'xtradb' ), true ) ) { return false; }
		}
	}
	$names = array( 'llq_site_profile', 'llq_output_settings', 'llq_geo_brand' );
	$ids = array_filter( array_map( 'intval', array_column( $state['changes'], 'id' ) ) );
	$invalidate = static function () use ( $names, $ids ) {
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		foreach ( $names as $name ) { wp_cache_delete( $name, 'options' ); }
		foreach ( $ids as $id ) { clean_post_cache( $id ); }
	};
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- 将快速配置与撤回凭据纳入同一事务。
	if ( false === $wpdb->query( 'START TRANSACTION' ) ) { return false; }
	try {
		if ( false === ( $sqlite
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- 事务内按固定顺序锁定配置行，阻止预览后的并发覆盖。
			? $wpdb->query( "SELECT option_id FROM {$wpdb->options} WHERE option_name IN ('llq_site_profile','llq_output_settings','llq_geo_brand') ORDER BY option_id" )
			: $wpdb->query( "SELECT option_id FROM {$wpdb->options} WHERE option_name IN ('llq_site_profile','llq_output_settings','llq_geo_brand') ORDER BY option_id FOR UPDATE" ) ) ) { throw new \RuntimeException(); }
		foreach ( $ids as $id ) {
			if ( false === ( $sqlite
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- 按文章和字段行锁定确认范围，再核对当前预览签名。
				? $wpdb->query( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID=%d", $id ) )
				: $wpdb->query( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID=%d FOR UPDATE", $id ) ) )
				|| false === ( $sqlite
					? $wpdb->query( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id=%d", $id ) )
					: $wpdb->query( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id=%d FOR UPDATE", $id ) ) ) ) { throw new \RuntimeException(); }
		}
		$invalidate();
		$undo = 'undo' === $state['phase'];
		if ( ! hash_equals( $state['stamp'], quick_setup_stamp( $state['changes'] ) )
			|| ! quick_setup_write( $state['changes'], $undo ) ) { throw new \RuntimeException(); }
		$state['phase'] = $undo ? 'done' : 'undo';
		$state['stamp'] = quick_setup_stamp( $state['changes'] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- 仅在新状态可签名时提交整组变更。
		if ( ! $state['stamp'] || false === $wpdb->query( 'COMMIT' ) ) { throw new \RuntimeException(); }
	} catch ( \Throwable $error ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- 核验或写入失败时回滚全部设置及字段。
		$wpdb->query( 'ROLLBACK' );
		$invalidate();
		return false;
	}
	$invalidate();
	$key = quick_setup_key( $token );
	// Reset the preview's shorter expiration, including on sites without an external object cache.
	delete_transient( $key );
	if ( ! set_transient( $key, $state, DAY_IN_SECONDS ) ) {
		wp_die( '资料已保存，但无法保留本次操作记录。请到系统设置与原编辑器核对。', '', array( 'response' => 500 ) );
	}
	set_transient( 'llq_preview_setup_last_' . get_current_user_id(), $token, DAY_IN_SECONDS );
	return true;
}

function quick_setup_submit(): void {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== request_http_method() ) { wp_die( '需要管理员权限。', '', array( 'response' => 403 ) ); }
	$phase = sanitize_text_field( wp_unslash( $_POST['phase'] ?? '' ) );
	$token = sanitize_text_field( wp_unslash( $_POST['ticket'] ?? '' ) );
	check_admin_referer( 'llq_quick_' . $phase . '_' . $token );
	$stop = static function ( string $message ) {
		wp_die( esc_html( $message ) . ' <a href="' . esc_url( quick_setup_url() ) . '">重新核对</a>', '快速配置', array( 'back_link' => true, 'response' => 409 ) );
	};
	if ( 'preview' === $phase ) {
		$changes = quick_setup_plan( $_POST );
		if ( is_wp_error( $changes ) && 'empty' === $changes->get_error_code() ) {
			wp_safe_redirect( quick_setup_url( 'unchanged' ), 303 );
			exit;
		}
		if ( is_wp_error( $changes ) ) { $stop( $changes->get_error_message() ); }
		$token = wp_generate_uuid4();
		$state = array( 'changes' => $changes, 'stamp' => quick_setup_stamp( $changes ), 'phase' => 'apply' );
		if ( ! $state['stamp'] || ! set_transient( quick_setup_key( $token ), $state, 30 * MINUTE_IN_SECONDS ) ) { $stop( '无法生成预览，请重新核对。' ); }
	} else {
		$state = wp_is_uuid( $token, 4 ) ? get_transient( quick_setup_key( $token ) ) : false;
		if ( ! in_array( $phase, array( 'apply', 'undo' ), true ) || ! $state || $phase !== $state['phase'] ) { $stop( '记录已过期或操作已完成。' ); }
		if ( ! hash_equals( $state['stamp'], quick_setup_stamp( $state['changes'] ) ) ) { $stop( '资料、输出分工或权限已变化，已停止操作。' ); }
		if ( 'apply' === $phase && '1' !== maintenance_input( $_POST, 'confirmed' ) ) { $stop( '请先确认资料与公开页面相符。' ); }
		foreach ( $state['changes'] as $row ) {
			if ( 'post' === $row['group'] && 'apply' === $phase && ! quick_setup_eligible( $row['id'], $row['field'] ) ) { $stop( '目标内容已变化，请重新核对。' ); }
		}
		if ( ! quick_setup_commit( $token, $state ) ) { $stop( '未能安全保存本次改动，已停止。请核对页面、权限和数据库是否支持事务。' ); }
	}
	wp_safe_redirect( quick_setup_url( 'review', $token ), 303 );
	exit;
}
