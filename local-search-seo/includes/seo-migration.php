<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Only literal, single-post metadata. No plugin classes or third-party tables are required. */
function migration_keys( string $vendor ): array {
	$keys = array(
		'yoast'    => array( 'title' => '_yoast_wpseo_title', 'description' => '_yoast_wpseo_metadesc', 'canonical' => '_yoast_wpseo_canonical', 'noindex' => '_yoast_wpseo_meta-robots-noindex' ),
		'rank'     => array( 'title' => 'rank_math_title', 'description' => 'rank_math_description', 'canonical' => 'rank_math_canonical_url', 'noindex' => 'rank_math_robots' ),
		'seopress' => array( 'title' => '_seopress_titles_title', 'description' => '_seopress_titles_desc', 'canonical' => '_seopress_robots_canonical', 'noindex' => '_seopress_robots_index' ),
		'tsf'      => array( 'title' => '_genesis_title', 'description' => '_genesis_description', 'canonical' => '_genesis_canonical_uri', 'noindex' => '_genesis_noindex' ),
	);
	return $keys[ $vendor ] ?? array();
}

/** Skip composite robots settings even when a provider stores them across several rows. */
function migration_robot_keys( string $vendor ): array {
	$keys = array(
		'yoast'    => array( '_yoast_wpseo_meta-robots-nofollow', '_yoast_wpseo_meta-robots-adv' ),
		'seopress' => array( '_seopress_robots_follow', '_seopress_robots_imageindex', '_seopress_robots_snippet' ),
		'tsf'      => array( '_genesis_nofollow', '_genesis_noarchive' ),
	);
	return $keys[ $vendor ] ?? array();
}

function migration_noindex( int $id, string $vendor, $value ): bool {
	$values = array( 'yoast' => '1', 'seopress' => 'yes', 'tsf' => '1' );
	if ( 'rank' === $vendor ) { return 'noindex' === $value || array( 'noindex' ) === $value; }
	if ( ! isset( $values[ $vendor ] ) || $value !== $values[ $vendor ] ) { return false; }
	foreach ( migration_robot_keys( $vendor ) as $key ) {
		foreach ( get_post_meta( $id, $key, false ) as $flag ) {
			if ( ! in_array( $flag, array( '', '0' ), true ) ) { return false; }
		}
	}
	return true;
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
			if ( migration_noindex( $id, $vendor, $value ) ) { $value = '1'; }
			else { $skip = '仅支持单独的 noindex'; }
		} elseif ( ! is_string( $value ) || '' === trim( $value ) ) { $skip = '空值或非文本'; }
		elseif ( 'canonical' === $field ) {
			if ( ! inspection_scope( $value ) || preg_match( '/%%|%[a-z_][a-z_0-9]*%|[{}]/i', $value ) ) { $skip = '非本站有效规范网址或含变量'; }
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

/** Recheck the original raw value and related flags under the existing batch transaction. */
function migration_source_current( int $post, array $row, bool $sqlite ): bool {
	global $wpdb;
	$key = migration_keys( $row['vendor'] )[ $row['field'] ] ?? '';
	if ( ! $key || $key !== ( $row['origin'] ?? '' ) || ! is_string( $row['signature'] ?? null ) || ( isset( $row['suites'] ) && $row['suites'] !== array_keys( seo_conflict_sources() ) ) ) { return false; }
	$keys = array( $key );
	if ( 'noindex' === $row['field'] ) { $keys = array_merge( $keys, migration_robot_keys( $row['vendor'] ) ); }
	$args = array_merge( array( $post ), $keys );
	$values = ( $sqlite
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the current source inside the SQLite batch write transaction.
		? $wpdb->get_results( $wpdb->prepare( "SELECT meta_key,meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ')', $args ), ARRAY_A )
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lock the original and its companion robots fields before applying a preview.
		: $wpdb->get_results( $wpdb->prepare( "SELECT meta_key,meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ') FOR UPDATE', $args ), ARRAY_A ) );
	if ( $wpdb->last_error ) { throw new \RuntimeException(); }
	$matched = false;
	foreach ( $values as $value ) {
		if ( $key === $value['meta_key'] ) {
			if ( $matched || ! hash_equals( $row['signature'], hash( 'sha256', (string) $value['meta_value'] ) ) ) { return false; }
			$matched = true;
		} elseif ( ! in_array( $value['meta_value'], array( '', '0' ), true ) ) { return false; }
	}
	return $matched;
}

function migration_preview( array $input ) {
	if ( ! current_user_can( 'manage_options' ) ) { return new \WP_Error( 'denied', '需要管理员权限。' ); }
	$vendor = is_string( $input['vendor'] ?? null ) ? $input['vendor'] : '';
	$ids = $input['ids'] ?? array();
	$fields = $input['fields'] ?? array();
	if ( ! migration_keys( $vendor ) || ! is_array( $ids ) || ! $ids || count( $ids ) > 20 ) { return new \WP_Error( 'selection', '请选择一个来源和 1 至 20 项内容。' ); }
	if ( ! is_array( $fields ) || ! $fields || count( $fields ) > count( migration_labels() ) ) { return new \WP_Error( 'selection', '请勾选要迁移的字段。' ); }
	foreach ( $fields as $field ) {
		if ( ! is_string( $field ) || ! isset( migration_labels()[ $field ] ) ) { return new \WP_Error( 'selection', '字段无效，请重新选择。' ); }
	}
	$suites = array_keys( seo_conflict_sources() );
	$seen = $changes = array();
	foreach ( $ids as $id ) {
		if ( ! ( is_int( $id ) || is_string( $id ) ) || (int) $id < 1 || (string) (int) $id !== (string) $id || isset( $seen[ $id ] ) ) {
			return new \WP_Error( 'selection', '内容编号无效或重复，请重新选择。' );
		}
		$id = (int) $id;
		$seen[ $id ] = true;
		if ( ! bulk_content_eligible( $id ) ) { continue; }
		$url = get_permalink( $id );
		if ( ! $url ) { continue; }
		foreach ( migration_values( $id, $vendor ) as $field => $src ) {
			if ( $src['skip'] || ! in_array( $field, $fields, true ) ) { continue; }
			$changes[] = array(
				'post' => $id, 'name' => get_the_title( $id ), 'source_url' => $url, 'field' => $field, 'status' => 'preview',
				'before' => '', 'after' => $src['value'], 'edit_stamp' => meta_value( $id, $field . '_edit_stamp' ),
				'was' => bulk_effective( $id, $field, '' ), 'will' => bulk_effective( $id, $field, $src['value'] ),
				'route' => editor_output_route( $id, $field ), 'vendor' => $vendor, 'suites' => $suites, 'origin' => $src['key'], 'signature' => $src['signature'],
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

function migration_url( string $vendor ): string {
	return maintenance_url( 'bulk', array( 'mode' => 'migration', 'vendor' => $vendor ) );
}

function render_migration_summary( array $rows, bool $preview ): void {
	$vendor = $rows[0]['vendor'];
	$name = seo_suite_names()[ $vendor ] ?? '旧插件';
	$count = count( array_unique( array_column( $rows, 'post' ) ) );
	echo '<p><strong>' . esc_html( $name ) . ' → 凌凌漆</strong> · ' . (int) $count . ' 页 · ' . count( $rows ) . ' 个字段</p>';
	if ( $preview ) {
		echo '<p>只复制下表字段。确认前请勿切换插件或更改来源资料。分工、来源或页面已变化的字段会跳过。</p>';
	} else {
		echo '<p>请核对每个字段的批次状态。分工是当时的记录，切换插件后请重新复检。</p>';
	}
	if ( array_intersect( array( 'canonical', 'noindex' ), array_column( $rows, 'field' ) ) ) {
		echo '<p><strong>含规范网址或禁止索引设置，可能影响收录。</strong></p>';
	}
	echo '<div class="llq-actions"><a href="' . esc_url( migration_url( $vendor ) ) . '">继续核对来源</a>';
	if ( ! $preview ) {
		echo '<a href="' . esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-output-owner' ) ) . '">检查输出分工</a>';
		echo '<a href="' . esc_url( inspection_url( array( 'ids' => 0 ) ) ) . '">复检首页</a>';
	}
	echo '</div>';
	if ( $preview ) {
		echo '<details><summary>切换前核对公开页面</summary><div class="llq-actions">';
		foreach ( array_chunk( array_unique( array_column( $rows, 'post' ) ), 3 ) as $ids ) {
			echo '<a href="' . esc_url( inspection_url( array( 'ids' => implode( ',', $ids ) ) ) ) . '" target="_blank" rel="noopener">公开复检 #' . esc_html( implode( '、', $ids ) ) . '</a>';
		}
		echo '</div></details>';
	}
}

function render_seo_migration(): void {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$active = seo_conflict_sources();
	$vendors = seo_suite_names();
	unset( $vendors['slim'] );
	$vendors['other'] = '其他插件';
	$vendor = query_value( 'vendor' );
	if ( '' === $vendor ) { $vendor = $active ? array_key_first( $active ) : 'yoast'; }
	if ( ! isset( $vendors[ $vendor ] ) ) { $vendor = 'other'; }
	$page = max( 1, absint( query_value( 'migrate_page' ) ) );
	$keys = migration_keys( $vendor );
	$transfer = maintenance_url( 'bulk', array( 'mode' => 'transfer' ) );
	echo '<section class="llq-panel"><h2>旧插件数据迁移</h2>';
	echo '<ol><li>先备份数据库和旧插件设置。保留源数据，无须重新启用已停用的插件。</li>';
	echo '<li>选择来源和字段，预览后按批确认。仅复制到凌凌漆，保留本站手填值和旧插件原记录。</li>';
	echo '<li>核对<a href="' . esc_url( maintenance_url( 'bulk' ) . '#llq-batch-history' ) . '">批次历史</a>。全部核对完再手动停用旧插件，清缓存后<a href="' . esc_url( inspection_url( array( 'ids' => 0 ) ) ) . '">复检首页</a>、内页与<a href="' . esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-sitemap-status' ) ) . '">站点地图</a>。</li></ol>';
	echo '<details><summary>迁移范围与回退</summary><p>这里只读取公开、无密码内容的单页资料。全站模板、归档、社交卡片、图谱、跳转和地图配置需另行核对。迁移不更改输出分工，已停用的来源也可能留有数据。</p>';
	echo '<p>出错时从批次历史撤回，后续人工修改会保留。如需恢复原组件，请到插件管理页重新启用旧插件并确认只由一方输出。未核实前不要卸载或清理源数据。</p></details>';
	echo '<h3>选择来源</h3><div class="llq-actions">';
	foreach ( $vendors as $key => $label ) {
		echo '<a class="button ' . ( $key === $vendor ? 'button-primary' : '' ) . '" ' . ( $key === $vendor ? 'aria-current="page"' : '' ) . ' href="' . esc_url( migration_url( $key ) ) . '">' . esc_html( $label . ( 'aioseo' === $key || 'other' === $key ? ' · 手动' : '' ) ) . '</a>';
	}
	echo '</div>';
	if ( ! $keys ) {
		echo '<p>' . esc_html( $vendors[ $vendor ] ) . ' 的数据格式不在直接迁移范围内。未读取专用数据表，请勿直接上传其他插件导出的文件。</p>';
		echo '<p>在<a href="' . esc_url( $transfer ) . '">导入与导出</a>下载本站 CSV 模板，保留 id 和 url，按列填入旧资料，使用默认的仅补空值模式预览。也可在原编辑页逐条填写。</p></section>';
		return;
	}
	if ( 'tsf' === $vendor ) { echo '<p>这些字段也可能由 Genesis 写入，请先确认来源。</p>'; }
	$results = bulk_search_page( array(
		'paged' => $page, 'orderby' => 'ID', 'order' => 'ASC',
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- 管理员主动盘点选定来源，按单页元数据键匹配并分页。
		'meta_query' => array( array( 'key' => array_values( $keys ), 'compare_key' => 'IN', 'compare' => 'EXISTS' ) ),
	) );
	$items = array();
	$eligible = $skipped = 0;
	foreach ( $results['items'] as $post ) {
		$items[ $post->ID ] = migration_values( $post->ID, $vendor );
		foreach ( $items[ $post->ID ] as $row ) {
			if ( '' === $row['skip'] ) { ++$eligible; } else { ++$skipped; }
		}
	}
	echo '<p>' . esc_html( $vendors[ $vendor ] . ( isset( $active[ $vendor ] ) ? ' · 当前启用' : ' · 检查保留数据' ) ) . ' · 匹配 ' . (int) $results['matched'] . ' 项 · 第 ' . (int) $page . ' 页</p>';
	if ( $results['hidden'] ) { echo '<p>本页有 ' . (int) $results['hidden'] . ' 条内容因权限或可见性未显示。</p>'; }
	if ( ! $items ) {
		echo '<p>本页未找到可显示的来源记录。请确认已选对来源，或查看旧站备份和<a href="' . esc_url( $transfer ) . '">CSV 导入</a>。</p>';
	} else {
		echo '<p>本页字段 · 可迁移 ' . (int) $eligible . ' · 保留或跳过 ' . (int) $skipped . '</p>';
		maintenance_form( 'migrate_preview', array( 'vendor' => $vendor ) );
		echo '<div class="llq-table-wrap"><table class="widefat striped"><thead><tr><th>选择页面</th><th>来源记录与处理方式</th></tr></thead><tbody>';
		foreach ( $results['items'] as $post ) {
			$fields = $items[ $post->ID ];
			$can = in_array( '', array_column( $fields, 'skip' ), true );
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
		if ( $eligible ) { submit_button( '预览迁移' ); }
		else { echo '<p>本页没有可安全迁移的字段，请查看跳过原因或核对下一页。</p>'; }
		echo '</form>';
	}
	maintenance_nav( migration_url( $vendor ), 'migrate_page', $page, $page < $results['pages'] );
	echo '</section>';
}
