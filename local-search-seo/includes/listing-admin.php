<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/pagination.php';

function listing_admin_url( array $args = array() ): string {
	return add_query_arg( $args, admin_url( 'admin.php?page=local-search-seo-settings' ) ) . '#llq-listing-settings';
}

function listing_admin_rules(): array {
	$stored = get_option( 'llq_listing_rules', array() );
	if ( ! is_array( $stored ) ) { return array(); }
	return array_filter( $stored, static function ( $rule, $id ) {
		return is_int( $id ) && $id > 0 && is_array( $rule ) && is_string( $rule['key'] ?? null )
			&& is_int( $rule['total'] ?? null ) && ( ! isset( $rule['template'] ) || is_string( $rule['template'] ) );
	}, ARRAY_FILTER_USE_BOTH );
}

function listing_can_manage( int $id ): bool {
	return $id && current_user_can( 'edit_post', $id ) && route_public_post( $id ) && ! is_layout_type( get_post_type( $id ) );
}

function listing_preview_data( int $id, array $rule ): array {
	if ( ! listing_can_manage( $id ) ) { return array(); }
	$target = get_permalink( $id ) . '?' . $rule['key'] . '=2';
	$listing = listing_for_url( $id, $target, $rule );
	if ( ! $listing ) { return array(); }
	$title = resolve_title( $id, false, null, array(), listing_suffix( $listing ) );
	return array(
		'第 2 页规范网址' => $target,
		'标题示意' => owns_output( 'title', $id ) ? $title : '沿用其他组件',
		'描述' => owns_output( 'description', $id ) ? listing_description( resolve_description( $id ), $listing ) : '沿用其他组件',
	);
}

function save_listing_config(): void {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== request_http_method() ) {
		wp_die( '没有分页设置权限。', '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'llq_listing_config' );
	$rules = listing_admin_rules();
	$stage = maintenance_input( $_POST, 'stage' );
	$cache = 'llq_preview_listing_' . get_current_user_id();
	if ( 'save' === $stage ) {
		$draft = get_transient( $cache );
		if ( ! is_array( $draft ) || ! hash_equals( $draft['token'], maintenance_input( $_POST, 'token' ) )
			|| '1' !== maintenance_input( $_POST, 'confirm' ) || $draft['previous'] !== ( $rules[$draft['id']] ?? null )
			|| $draft['preview'] !== listing_preview_data( $draft['id'], $draft['rule'] ) || ! delete_transient( $cache ) ) {
			wp_die( '预览已变化或过期，请重新核对。', '', array( 'response' => 409, 'back_link' => true ) );
		}
		$rules[$draft['id']] = $draft['rule'];
	} elseif ( 'remove' === $stage ) {
		$id = absint( maintenance_input( $_POST, 'post_id' ) );
		if ( ! isset( $rules[$id] ) || '1' !== maintenance_input( $_POST, 'confirm' )
			|| ! hash_equals( wp_hash( serialize( array( $id, $rules[$id] ) ) ), maintenance_input( $_POST, 'revision' ) ) ) {
			wp_die( '规则已变化或未确认移除。', '', array( 'response' => 409, 'back_link' => true ) );
		}
		unset( $rules[$id] );
	} elseif ( 'preview' === $stage ) {
		$id = absint( maintenance_input( $_POST, 'post_id' ) );
		$key = maintenance_input( $_POST, 'parameter' );
		$number = maintenance_input( $_POST, 'total' );
		$template = seo_plain_text( maintenance_input( $_POST, 'template' ) );
		$rest = str_replace( array( '{页码}', '{总页数}', '{描述}' ), '', $template );
		if ( ! listing_can_manage( $id ) || ! pagination_parameter( $key ) || in_array( strtolower( $key ), array( 'page', 'paged' ), true )
			|| ! preg_match( '/^[1-9][0-9]{0,5}$/D', $number ) || (int) $number < 2 || mb_strlen( $template ) > 300
			|| preg_match( '/[{}]/u', $rest ) || ( '' !== $template && false === strpos( $template, '{页码}' ) ) ) {
			wp_die( '请核对公开内容编号、分页参数和页数。自定义描述必须包含 {页码}。', '', array( 'response' => 400, 'back_link' => true ) );
		}
		$rule = array( 'primary' => true, 'key' => $key, 'total' => (int) $number, 'suffix' => '1' === maintenance_input( $_POST, 'suffix' ), 'template' => $template );
		$preview = listing_preview_data( $id, $rule );
		if ( ! $preview ) {
			wp_die( '需要允许索引、使用无参数永久链接、由本站负责规范网址且没有手填规范地址的公开页面。', '', array( 'response' => 400, 'back_link' => true ) );
		}
		$token = wp_generate_uuid4();
		$previous = $rules[$id] ?? null;
		if ( ! set_transient( $cache, compact( 'token', 'id', 'rule', 'preview', 'previous' ), 10 * MINUTE_IN_SECONDS ) ) { wp_die( '预览保存失败，未修改规则。' ); }
		wp_safe_redirect( listing_admin_url( array( 'listing_preview' => $token ) ), 303 );
		exit;
	} else { wp_die( '未知操作。', '', array( 'response' => 400 ) ); }
	update_option( 'llq_listing_rules', $rules, false );
	if ( get_option( 'llq_listing_rules' ) !== $rules ) { wp_die( '分页规则保存失败。' ); }
	wp_safe_redirect( listing_admin_url( array( 'listing_saved' => 1 ) ), 303 );
	exit;
}

function listing_form( string $stage ): void {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'llq_listing_config' );
	echo '<input type="hidden" name="action" value="llq_listing_config"><input type="hidden" name="stage" value="' . esc_attr( $stage ) . '">';
}

function render_listing_config(): void {
	$rules = listing_admin_rules();
	$draft = get_transient( 'llq_preview_listing_' . get_current_user_id() );
	$edit = absint( query_value( 'listing_edit' ) );
	$default = $rules[$edit] ?? array();
	?>
	<details class="llq-audit-rules" id="llq-listing-settings" <?php if ( $edit || query_has_marker( 'listing_preview' ) || query_has_marker( 'listing_saved' ) ) { echo 'open'; } ?>>
		<summary>独立页面中的动态列表 · <?php echo count( $rules ); ?> 条规则</summary>
		<p>独立页面请填写内容编号。没有内容编号的产品目录、分类或标签请使用下方的归档分页。原生分页、混合筛选和多列表保留原有设置。</p>
		<?php if ( query_has_marker( 'listing_saved' ) ) { echo '<p role="status">规则已更新。请清理页面缓存并复检第 2 页。</p>'; } ?>
		<?php if ( query_has_marker( 'listing_preview' ) ) : ?>
			<?php if ( is_array( $draft ) && hash_equals( $draft['token'], query_value( 'listing_preview' ) ) && listing_can_manage( $draft['id'] ) ) : ?>
				<h3>预览 · #<?php echo (int) $draft['id']; ?> · 第 2 至 <?php echo (int) $draft['rule']['total']; ?> 页</h3>
				<?php foreach ( $draft['preview'] as $label => $value ) { echo '<p><strong>' . esc_html( $label ) . '</strong>　' . esc_html( $value ) . '</p>'; } ?>
				<p>只修改本站负责的分页输出。已授权的分享地址与本页一致，已启用的本站图谱按目录页输出。不会修改正文或第一页。</p>
				<?php listing_form( 'save' ); ?>
				<input type="hidden" name="token" value="<?php echo esc_attr( $draft['token'] ); ?>">
				<label><input type="checkbox" name="confirm" value="1" required> 我确认这是唯一主列表且页数正确<?php if ( $draft['previous'] ) { echo '，替换已有规则'; } ?></label>
				<button class="button button-primary">保存分页规则</button></form>
			<?php else : ?><p>预览已过期，请重新生成。</p><?php endif; ?>
		<?php endif; ?>
		<?php foreach ( $rules as $id => $rule ) :
			$link = listing_can_manage( $id ) ? get_permalink( $id ) : '';
			?>
			<hr><strong>#<?php echo (int) $id; ?> <?php echo esc_html( $link ? get_the_title( $id ) : '页面不可用' ); ?></strong>
			<p><?php echo esc_html( $rule['key'] . ' · 共 ' . $rule['total'] . ' 页' ); ?>　
			<a href="<?php echo esc_url( listing_admin_url( array( 'listing_edit' => $id ) ) ); ?>">编辑</a>
			<?php if ( $link ) : ?><a href="<?php echo esc_url( inspection_url( array( 'target' => $link . '?' . $rule['key'] . '=2' ) ) ); ?>">复检第 2 页</a><?php endif; ?></p>
			<?php listing_form( 'remove' ); ?>
			<input type="hidden" name="post_id" value="<?php echo (int) $id; ?>">
			<input type="hidden" name="revision" value="<?php echo esc_attr( wp_hash( serialize( array( $id, $rule ) ) ) ); ?>">
			<label><input type="checkbox" name="confirm" value="1" required> 恢复本页默认行为</label> <button class="button">移除规则</button></form>
		<?php endforeach; ?>
		<hr><?php listing_form( 'preview' ); ?>
		<p><label>内容编号 <input type="number" min="1" name="post_id" required value="<?php echo esc_attr( $edit ?: '' ); ?>"></label>
		<label>分页参数 <input type="text" name="parameter" required placeholder="llq_pg" value="<?php echo esc_attr( $default['key'] ?? '' ); ?>"></label>
		<label>实际总页数 <input name="total" type="number" min="2" max="999999" required value="<?php echo esc_attr( $default['total'] ?? '' ); ?>"></label></p>
		<p class="description">例如网址末尾为 ?catalog_page=2，就填 catalog_page。列表页数改变后请更新规则。</p>
		<label><input type="checkbox" name="suffix" value="1" <?php checked( ! empty( $default['suffix'] ) ); ?>> 在标题中显示页码</label>
		<p><label>分页描述（可选）<input class="large-text" name="template" maxlength="300" placeholder="{描述} · 第 {页码} 页，共 {总页数} 页" value="<?php echo esc_attr( $default['template'] ?? '' ); ?>"></label></p>
		<button class="button">预览第 2 页</button></form>
	</details>
	<?php
}
