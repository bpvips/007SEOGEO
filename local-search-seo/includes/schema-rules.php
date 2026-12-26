<?php
namespace LocalSearchSEO;
defined( 'ABSPATH' ) || exit;

function schema_policies(): array {
	$items = get_option( 'llq_schema_policies', array() );
	return is_array( $items ) ? array_filter( $items, 'is_array' ) : array();
}

/** Only classify the graph. Never change the saved page kind or the GEO questionnaire. */
function schema_policy_kind( \WP_Post $post, array $rules ): string {
	if ( ! $rules || is_homepage_id( $post->ID ) || meta_value( $post->ID, 'schema_kind' ) !== '' ) { return ''; }
	$found = array();
	foreach ( $rules as $item ) {
		if ( $post->post_type !== ( $item['type'] ?? '' ) || in_array( $post->ID, $item['exclude'] ?? array(), true ) ) { continue; }
		$tax = $item['tax'] ?? '';
		if ( $tax && ( ! taxonomy_exists( $tax ) || ! is_object_in_taxonomy( $post->post_type, $tax ) || true !== has_term( (int) $item['term'], $tax, $post ) ) ) { continue; }
		if ( 'product' === $item['kind'] && ! optional_module( 'product', $post->ID ) ) { continue; }
		if ( ! isset( entity_types()[$item['kind']]['schema'] ) ) { continue; }
		$found[$tax ? 1 : 0][$item['kind']] = true;
	}
	$types = $found[1] ?? $found[0] ?? array();
	return 1 === count( $types ) ? array_key_first( $types ) : '';
}

function schema_policy_submit(): void {
	if ( ! current_user_can( 'manage_options' ) || 'post' !== sanitize_key( wp_unslashrequest_http_method() ) ) { wp_die( '无权限。', '', array( 'response' => 403 ) ); }
	check_admin_referer( 'llq_schema_policy', '_llq_policy_nonce' );
	$old = schema_policies();
	$action = maintenance_input( $_POST, 'operation' );
	$next = $old;
	$back = admin_url( 'admin.php?page=local-search-seo-settings#llq-schema-policies' );
	$ticket = 'llq_preview_policies_' . get_current_user_id();
	$stamp = wp_hash( serialize( array( $old, get_current_blog_id(), get_current_user_id() ) ) );
	if ( ! hash_equals( $stamp, maintenance_input( $_POST, 'stamp' ) ) ) { wp_die( '模板已变动，请重新预览。', '', array( 'response' => 409 ) ); }
	if ( 'confirm' === $action ) {
		$p = get_transient( $ticket );
		if ( empty( $p['key'] ) || $p['stamp'] !== $stamp || ! hash_equals( $p['key'], maintenance_input( $_POST, 'key' ) ) || ! delete_transient( $ticket ) ) {
			wp_die( '模板预览失效，请重新预览。', '', array( 'response' => 409 ) );
		}
		if ( ! update_option( 'llq_schema_policies', $p['next'], false ) ) { wp_die( '未能保存模板。', '', array( 'response' => 409 ) ); }
		wp_safe_redirect( add_query_arg( 'template_saved', 1, $back ), 303 ); exit;
	}
	$target = maintenance_input( $_POST, 'remove' );
	if ( 'remove' === $action && isset( $old[$target] ) ) {
		$item = $old[$target];
		unset( $next[$target] );
	} elseif ( 'preview' === $action ) {
		$type = maintenance_input( $_POST, 'type' );
		$kind = maintenance_input( $_POST, 'kind' );
		$taxonomy = maintenance_input( $_POST, 'taxonomy' );
		$term = 0;
		$tax = '';
		$except = maintenance_input( $_POST, 'except' );
		if ( ! in_array( $type, audit_content_types(), true ) || ! isset( entity_types()[$kind]['schema'] )
			|| ! preg_match( '/^[0-9,，\s]{0,500}$/uD', $except ) ) { wp_die( '请核对内容类型、图谱和排除编号。', '', array( 'response' => 400 ) ); }
		if ( '' !== $taxonomy ) {
			$term = absint( $taxonomy );
			$t = ctype_digit( $taxonomy ) && $term ? get_term( $term ) : null;
			if ( ! $t instanceof \WP_Term || ! is_taxonomy_viewable( $t->taxonomy ) || ! is_object_in_taxonomy( $type, $t->taxonomy ) ) {
				wp_die( '该分类或标签不属于当前类型，请检查条目编号。', '', array( 'response' => 400, 'back_link' => true ) );
			}
			$tax = $t->taxonomy;
		}
		$exclude = array_values( array_unique( array_map( 'absint', preg_split( '/[，,\s]+/u', $except, -1, PREG_SPLIT_NO_EMPTY ) ) ) );
		$item = compact( 'type', 'kind', 'tax', 'term', 'exclude' );
		$next[$type . ':' . $tax . ':' . $term] = $item;
		if ( count( $next ) > 24 || $old === $next ) { wp_die( '规则无变化或超过 24 条上限。', '', array( 'response' => 409, 'back_link' => true ) ); }
	} else { wp_die( '操作无效。', '', array( 'response' => 400 ) ); }
	$key = wp_generate_uuid4();
	if ( ! set_transient( $ticket, compact( 'key','stamp','next','item','action' ), 600 ) ) { wp_die( '预览保存失败。' ); }
	wp_safe_redirect( add_query_arg( 'policy_preview', $key, $back ), 303 ); exit;
}

function policy_form( string $op, array $rules ): void {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	echo '<input type="hidden" name="action" value="llq_schema_policy"><input type="hidden" name="operation" value="' . esc_attr( $op ) . '">';
	echo '<input type="hidden" name="_llq_policy_nonce" value="' . esc_attr( wp_create_nonce( 'llq_schema_policy' ) ) . '">';
	echo '<input type="hidden" name="stamp" value="' . esc_attr( wp_hash( serialize( array( $rules, get_current_blog_id(), get_current_user_id() ) ) ) ) . '">';
}

function policy_label( array $rule ): string {
	$term = $rule['term'] ? get_term( $rule['term'], $rule['tax'] ) : null;
	$where = $term instanceof \WP_Term ? $term->name . ' #' . $term->term_id : ( $rule['term'] ? '失效条目 #' . $rule['term'] : '全部' );
	return $rule['type'] . ' · ' . $where . ' → ' . ( entity_types()[$rule['kind']]['label'] ?? $rule['kind'] ) . ( $rule['exclude'] ? ' · 排除 ' . implode( ',', $rule['exclude'] ) : '' );
}

function render_schema_policies(): void {
	$rules = schema_policies();
	echo '<section class="llq-panel" data-llq-tab-panel="profile" id="llq-schema-policies"><h2>结构化数据模板</h2>';
	echo '<p>只设置图谱类型。单页手填优先，其次为直接所属分类，再按内容类型。相同范围保存会替换旧规则。同级多种模板冲突时回到原判断。首页除外。</p>';
	if ( '1' === query_value( 'template_saved' ) ) { workspace_message( '模板已保存，建议复检匹配页面。', 'success' ); }
	if ( empty( get_option( 'llq_output_settings', array() )['schema'] ) || ! owns_output( 'schema', 0 ) ) { echo '<p>请先核对公开输出分工。模板不会开启图谱或接管其他组件。</p>'; }
	foreach ( $rules as $index => $rule ) {
		policy_form( 'remove', $rules );
		echo '<p>' . esc_html( policy_label( $rule ) ) . '　<button name="remove" class="button-link" value="' . esc_attr( $index ) . '">预览移除</button></p></form>';
	}
	$p = get_transient( 'llq_preview_policies_' . get_current_user_id() );
	if ( ! empty( $p['key'] ) && $p['key'] === query_value( 'policy_preview' ) && $p['stamp'] === wp_hash( serialize( array( $rules, get_current_blog_id(), get_current_user_id() ) ) ) ) {
		$item = $p['item'];
		$query = array( 'post_type' => $item['type'], 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => 5,
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- 管理员预览需要排除指定页面后再统计命中总量，仅读取五个样本。
			'ignore_sticky_posts' => true, 'post__not_in' => array_merge( $item['exclude'], array( (int) get_option( 'page_on_front' ) ) ) );
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- 按一个分类精确预览规则，不展开子分类。
		if ( $item['tax'] ) { $query['tax_query'] = array( array( 'taxonomy' => $item['tax'], 'terms' => array( $item['term'] ), 'include_children' => false ) ); }
		$sample = new \WP_Query( $query );
		echo '<div class="llq-review-changes"><strong>' . esc_html( ( 'remove' === $p['action'] ? '移除 ' : '应用 ' ) . policy_label( $item ) ) . '</strong>';
		echo '<p>匹配范围 ' . (int) $sample->found_posts . ' 页，含可能被单页设置或分工跳过的对象。以下最多 5 个样本，字段缺失仍会省略。</p>';
		foreach ( $sample->posts as $post ) {
			$kind = schema_policy_kind( $post, $p['next'] );
			$display = ! owns_output( 'schema', $post->ID ) ? '由其他组件负责' : ( entity_types()[$kind]['schema'] ?? '沿用原判断或单页设置' );
			echo '<p>' . esc_html( $post->post_title . ' → ' . $display ) . '</p>';
		}
		policy_form( 'confirm', $rules );
		echo '<input type="hidden" name="key" value="' . esc_attr( $p['key'] ) . '"><button class="button button-primary">确认模板变更</button>　<a href="' . esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-schema-policies' ) ) . '">取消</a></form></div>';
	}
	policy_form( 'preview', $rules );
	echo '<p><label>内容类型 <select name="type">';
	foreach ( audit_content_types() as $type ) { echo '<option value="' . esc_attr( $type ) . '">' . esc_html( get_post_type_object( $type )->labels->name ) . '</option>'; }
	echo '</select></label> <label>默认图谱 <select name="kind">';
	foreach ( entity_types() as $key => $type ) {
		if ( ! empty( $type['schema'] ) ) { echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $type['label'] . ' · ' . $type['schema'] ) . '</option>'; }
	}
	echo '</select></label></p><p><label>分类或标签编号（可选） <input name="taxonomy" list="llq-term-options" type="number" min="1"></label></p><datalist id="llq-term-options">';
	$terms = get_terms( array( 'taxonomy' => array_values( array_filter( get_object_taxonomies( audit_content_types() ), 'is_taxonomy_viewable' ) ), 'hide_empty' => false, 'number' => 80, 'orderby' => 'count', 'order' => 'DESC' ) );
	if ( ! is_wp_error( $terms ) ) {
		foreach ( $terms as $term ) {
			echo '<option value="' . (int) $term->term_id . '">' . esc_html( $term->name . ' · ' . $term->taxonomy ) . '</option>';
		}
	}
	echo '</datalist><p><label>排除内容编号（逗号分隔） <input name="except" maxlength="500"></label></p>';
	echo '<button class="button">预览匹配范围</button></form></section>';
}
