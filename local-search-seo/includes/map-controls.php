<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function map_exclusion_choices(): array {
	return array(
		'types' => array_diff_key( get_post_types( array( 'public' => true ), 'objects' ), array( 'attachment' => true ) ),
		'taxonomies' => array_filter( get_taxonomies( array( 'public' => true ), 'objects' ), 'is_taxonomy_viewable' ),
	);
}

function map_exclusion_object( string $line ): array {
	if ( preg_match( '/^(post|term):([1-9][0-9]*)$/D', $line, $m ) ) {
		$id = (int) $m[2];
		$term = 'term' === $m[1];
	} else {
		$ctx = inspection_context_for_url( $line );
		$term = ! empty( $ctx['taxonomy'] );
		$id = (int) ( $term ? $ctx['object_id'] : ( $ctx['content_id'] ?? 0 ) );
		if ( ! $id ) { return array(); }
		$url = $term ? get_term_link( $id ) : get_permalink( $id );
		if ( ! is_string( $url ) || ! same_url( $url, $line ) ) { return array(); }
	}
	if ( $term ) {
		$obj = get_term( $id );
		return $obj instanceof \WP_Term && is_taxonomy_viewable( $obj->taxonomy ) ? array( $obj->taxonomy, $id ) : array();
	}
	return route_public_post( $id ) ? array( '', $id ) : array();
}

function save_map_exclusions(): void {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		wp_die( '没有地图设置权限。', '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'llq_map_exclusions' );
	$old = get_option( 'llq_map_exclusions', array() );
	if ( ! hash_equals( wp_hash( serialize( $old ) ), maintenance_input( $_POST, 'revision' ) ) ) {
		wp_die( '设置已变化，请刷新后再试。', '', array( 'response' => 409 ) );
	}
	if ( '1' !== maintenance_input( $_POST, 'confirm' ) || ! is_string( $_POST['objects'] ?? null ) ) {
		wp_die( '请确认本次地图范围。', '', array( 'response' => 400, 'back_link' => true ) );
	}
	$rules = array();
	foreach ( map_exclusion_choices() as $key => $choices ) {
		$values = array_filter( (array) ( $_POST[$key] ?? array() ), 'is_string' );
		$rules[$key] = array_values( array_intersect( array_keys( $choices ), $values ) );
	}
	$lines = preg_split( '/\R/u', trim( wp_unslash( $_POST['objects'] ) ) );
	if ( ! is_array( $lines ) || count( $lines ) > 100 ) { wp_die( '最多填写 100 行。', '', array( 'back_link' => true ) ); }
	foreach ( $lines as $index => $line ) {
		if ( '' === trim( $line ) ) { continue; }
		$obj = map_exclusion_object( trim( $line ) );
		if ( ! $obj ) { wp_die( esc_html( sprintf( '第 %d 行无法匹配本站公开内容或分类，未保存。', $index + 1 ) ), '', array( 'response' => 400, 'back_link' => true ) ); }
		list( $tax, $id ) = $obj;
		if ( $tax ) { $rules['terms'][$tax][] = $id; }
		else { $rules['posts'][] = $id; }
	}
	update_option( 'llq_map_exclusions', $rules, false );
	if ( get_option( 'llq_map_exclusions' ) !== $rules ) { wp_die( '地图设置保存失败。' ); }
	delete_transient( 'llq_sitemap_' . get_current_user_id() );
	wp_safe_redirect( admin_url( 'admin.php?page=local-search-seo-settings&map_saved=1#llq-sitemap-status' ), 303 );
	exit;
}

function render_map_exclusions(): void {
	$rules = get_option( 'llq_map_exclusions', array() );
	$lines = array();
	foreach ( $rules['posts'] ?? array() as $id ) { $lines[] = 'post:' . $id; }
	foreach ( $rules['terms'] ?? array() as $ids ) {
		foreach ( $ids as $id ) { $lines[] = 'term:' . $id; }
	}
	if ( isset( $_GET['map_saved'] ) ) { echo '<p>核心地图设置已保存，请刷新缓存后重新检测。</p>'; }
	?>
	<details class="llq-audit-rules"><summary>WordPress 核心地图排除设置</summary>
	<p>仅影响核心文章与分类地图，不改变页面收录指令。第三方地图及独立图片地图由各自组件管理。</p>
	<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
		<input type="hidden" name="action" value="llq_map_exclusions">
		<input type="hidden" name="revision" value="<?php echo esc_attr( wp_hash( serialize( $rules ) ) ); ?>">
		<?php wp_nonce_field( 'llq_map_exclusions' ); ?>
		<?php foreach ( map_exclusion_choices() as $key => $choices ) : ?>
			<fieldset><legend><strong><?php echo 'types' === $key ? '排除内容类型' : '排除分类法'; ?></strong></legend>
			<?php foreach ( $choices as $slug => $obj ) : ?>
				<label><input type="checkbox" name="<?php echo esc_attr( $key ); ?>[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $rules[$key] ?? array(), true ) ); ?>> <?php echo esc_html( $obj->labels->name . ' (' . $slug . ')' ); ?></label>
			<?php endforeach; ?></fieldset>
		<?php endforeach; ?>
		<p><label>单独排除 · 每行一个本站永久链接或编号，最多 100 行
		<textarea class="large-text" rows="4" name="objects"><?php echo esc_textarea( implode( "\n", $lines ) ); ?></textarea></label></p>
		<p>保存后按编号跟踪。文章、页面、商品用 post:编号，分类、标签用 term:编号。清空并取消勾选即可恢复。</p>
		<label><input type="checkbox" name="confirm" value="1" required>确认使用上述排除范围</label>
		<?php submit_button( '保存地图范围', 'secondary' ); ?>
	</form></details>
	<?php
}

// Only probe same-site, replayable URLs. Share one deadline across at most three documents.
function map_probe_pages( array $inventory ): array {
	$deadline = microtime( true ) + 7;
	$pages = array();
	foreach ( $inventory as $source => $map ) {
		if ( 'urlset' !== $map['kind'] ) { continue; }
		foreach ( $map['locations'] as $url => $location ) {
			if ( count( $pages ) >= 3 || microtime( true ) >= $deadline ) { break 2; }
			if ( isset( $pages[$url] ) || ! coverage_safe_url( $url ) ) { continue; }
			$fetch = inspection_fetch( $url, $deadline, false, true );
			$code = (int) ( $fetch['http_status'] ?? 0 );
			$notes = array();
			if ( count( $fetch['chain'] ) > 1 ) { $notes[] = '跳转至 ' . end( $fetch['chain'] ); }
			if ( isset( $fetch['body'] ) ) {
				$final = end( $fetch['chain'] );
				list( $fields, $errors ) = inspection_parse( $fetch['body'], $fetch['headers'], $final );
				list( $noindex, $specific ) = inspection_robot_limits( array_merge( $fields['robots'], $fields['X-Robots-Tag'] ) );
				if ( $noindex || $specific ) { $notes[] = $noindex ? '存在禁止索引指令' : '部分爬虫禁止索引'; }
				if ( $errors ) { $notes[] = $errors[0]; }
				if ( '已验证' !== $fetch['status'] ) { $notes[] = '缓存时效未确认'; }
			} else { $notes[] = $fetch['note']; }
			$pages[$url] = array( 'source' => $source, 'code' => $code, 'notes' => $notes );
			break;
		}
	}
	return $pages;
}
