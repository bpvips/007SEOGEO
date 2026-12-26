<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function seo_template_types(): array {
	$out = array();
	foreach ( audit_content_types() as $type ) { $out['post:' . $type] = get_post_type_object( $type )->labels->singular_name . " ($type)"; }
	if ( optional_module( 'taxonomies' ) ) {
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) {
			if ( is_taxonomy_viewable( $taxonomy->name ) ) { $out['term:' . $taxonomy->name] = '归档 · ' . $taxonomy->label . ' (' . $taxonomy->name . ')'; }
		}
	}
	return $out;
}

function seo_template_examples( string $key, array $proposal ): array {
	list( $scope, $name ) = explode( ':', $key );
	$terms = 'term' === $scope;
	$examples = $terms ? get_terms( array( 'taxonomy' => $name, 'hide_empty' => true, 'number' => 12, 'orderby' => 'term_id' ) )
		: get_posts( array( 'post_status' => 'publish', 'post_type' => $name, 'has_password' => false, 'numberposts' => 13,
			'orderby' => 'ID', 'update_post_meta_cache' => false ) );
	if ( ! $terms ) {
		$front = (int) get_option( 'page_on_front' );
		$examples = array_slice( array_filter( $examples, static function ( $post ) use ( $front ) {
			return (int) $post->ID !== $front;
		} ), 0, 12 );
	}
	if ( is_wp_error( $examples ) ) { return array(); }
	$output = array();
	$override = static function () use ( $proposal ) { return $proposal; };
	foreach ( $examples as $example ) {
		$label = $terms ? $example->name : $example->post_title;
		$id = $terms ? $example->term_id : $example->ID;
		$row = array( 'label' => $label . ' #' . $id );
		foreach ( array( 'before', 'after' ) as $phase ) {
			if ( 'after' === $phase ) { add_filter( 'pre_option_llq_seo_templates', $override ); }
			try {
				$row[$phase] = $terms ? seo_term_defaults( $example, (array) get_term_meta( $id, '_llq_term_search', true ) )
					: array( 'title' => resolve_title( $id ), 'description' => resolve_description( $id ) );
				foreach ( array( 'title', 'description' ) as $field ) {
					if ( ! ( $terms ? term_owns_output( $field, $name ) : owns_output( $field, $id ) ) ) {
						$row[$phase][$field] = '由其他组件负责，跳过';
					}
				}
			} finally {
				if ( 'after' === $phase ) { remove_filter( 'pre_option_llq_seo_templates', $override ); }
			}
		}
		$output[] = $row;
	}
	$changed = $kept = array();
	foreach ( $output as $row ) {
		if ( $row['before'] === $row['after'] ) { $kept[] = $row; } else { $changed[] = $row; }
	}
	return array_slice( array_merge( $changed, $kept ), 0, 3 );
}

function seo_template_submit(): void {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== request_http_method() ) { wp_die( '无权修改模板。', '', array( 'response' => 403 ) ); }
	check_admin_referer( 'llq_template' );
	$key = maintenance_input( $_POST, 'kind' );
	if ( ! isset( seo_template_types()[$key] ) ) { wp_die( '请重新选择内容类型。', '', array( 'response' => 400, 'back_link' => true ) ); }
	$previous = (array) get_option( 'llq_seo_templates', array() );
	$proposal = $previous;
	$allowed = array( '{站点名称}', '{分类}', '{摘要}' );
	if ( 0 === strpos( $key, 'post:' ) ) {
		$allowed = array_merge( $allowed, array( '{页面标题}', '{目标词}', '{品牌}', '{型号}', '{SKU}' ) );
	}
	$pattern = array();
	foreach ( array( 'title', 'description' ) as $field ) {
		if ( ! isset( $_POST[$field] ) || ! is_string( $_POST[$field] ) ) { wp_die( '缺少模板字段。', '', array( 'response' => 400, 'back_link' => true ) ); }
		$value = seo_plain_text( maintenance_input( $_POST, $field ) );
		$remaining = str_replace( $allowed, '', $value );
		if ( 0 === strpos( $key, 'post:' ) ) { $remaining = preg_replace( '/\{属性:[^{}:\r\n]{1,80}\}/u', '', $remaining ); }
		if ( mb_strlen( $value ) > 400 || preg_match( '/[{}]/u', $remaining ) ) { wp_die( '模板超长或包含未知变量，请返回检查。', '', array( 'response' => 400, 'back_link' => true ) ); }
		if ( '' !== $value && ! preg_match( '/\{(分类|页面标题|目标词|摘要|型号|SKU)\}/u', $value ) ) { wp_die( '请加入能区分页面内容的变量。', '', array( 'response' => 400, 'back_link' => true ) ); }
		$pattern[$field] = $value;
	}
	if ( array_filter( $pattern ) ) { $proposal[$key] = $pattern; } else { unset( $proposal[$key] ); }
	$examples = seo_template_examples( $key, $proposal );
	$signature = wp_hash( serialize( array( get_current_user_id(), $key, $previous, $proposal, $examples ) ) );
	if ( isset( $_POST['confirm'] ) ) {
		$ticket = maintenance_input( $_POST, 'ticket' );
		$preview = wp_is_uuid( $ticket, 4 ) ? get_transient( bulk_preview_key( 'tpl_' . $ticket ) ) : false;
		if ( ! $preview || ( ! $examples && array_filter( $pattern ) ) || ( $preview['signature'] ?? '' ) !== $signature || ! hash_equals( $signature, maintenance_input( $_POST, 'confirm' ) ) ) { wp_die( '模板、内容或分工已变化，请重新预览。', '', array( 'response' => 409, 'back_link' => true ) ); }
		if ( $previous !== $proposal ) {
			if ( ! update_option( 'llq_seo_templates', $proposal, false ) ) { wp_die( '保存失败，请重试。' ); }
			audit_settings_changed();
		}
		delete_transient( bulk_preview_key( 'tpl_' . $ticket ) );
		$args = array( 'template_done' => 1 );
	} else {
		$token = wp_generate_uuid4();
		if ( ! set_transient( bulk_preview_key( 'tpl_' . $token ), compact( 'pattern', 'examples', 'signature', 'key' ), 30 * MINUTE_IN_SECONDS ) ) { wp_die( '无法保存预览。' ); }
		$args = array( 'template_preview' => $token );
	}
	wp_safe_redirect( add_query_arg( $args + array( 'page' => 'local-search-seo-settings', 'kind' => $key ), admin_url( 'admin.php' ) ) . '#llq-templates', 303 );
	exit;
}

function render_seo_templates(): void {
	$types = seo_template_types();
	if ( ! $types ) { return; }
	$key = query_value( 'kind' );
	if ( ! isset( $types[$key] ) ) { $key = array_key_first( $types ); }
	$token = query_value( 'template_preview' );
	$draft = wp_is_uuid( $token, 4 ) ? get_transient( bulk_preview_key( 'tpl_' . $token ) ) : false;
	if ( ( $draft['key'] ?? '' ) !== $key ) { $draft = false; }
	$saved = (array) get_option( 'llq_seo_templates', array() );
	$values = $draft['pattern'] ?? ( $saved[$key] ?? array() );
	?>
	<section class="llq-panel" data-llq-tab-panel="output" id="llq-templates">
	<h2>搜索标题与描述模板</h2>
	<p>只补未手填的字段，跳过首页与其他组件负责的输出。清空两项并确认可停用本类型模板。</p>
	<?php if ( query_has_marker( 'template_done' ) ) { workspace_message( '模板设置已保存。请重新检查网站并抽查公开页面。', 'success' ); } ?>
	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) . '#llq-templates' ); ?>">
		<input type="hidden" name="page" value="local-search-seo-settings">
		<select name="kind" aria-label="选择模板类型"><?php foreach ( $types as $type => $label ) { echo '<option value="' . esc_attr( $type ) . '" ' . selected( $key, $type, false ) . '>' . esc_html( $label . ( isset( $saved[$type] ) ? ' · 已启用' : '' ) ) . '</option>'; } ?></select>
		<button class="button">切换类型</button>
	</form>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="llq_template"><input type="hidden" name="kind" value="<?php echo esc_attr( $key ); ?>">
		<?php wp_nonce_field( 'llq_template' ); ?>
		<p><strong><?php echo esc_html( $types[$key] ); ?></strong> · 可用变量 <code>{站点名称} {分类} {摘要}<?php if ( 0 === strpos( $key, 'post:' ) ) { echo ' {页面标题} {目标词} {品牌} {型号} {SKU} {属性:公开属性名}'; } ?></code></p>
		<?php if ( 0 === strpos( $key, 'post:' ) ) : ?><p class="description">商品示例：{页面标题} | {属性:材质} | {属性:尺寸}。按公开属性名精确匹配，缺失或有冲突的属性不填。</p><?php endif; ?>
		<?php if ( $token && ! $draft ) { workspace_message( '预览已过期，请重新预览。', 'warning' ); } ?>
		<?php foreach ( array( 'title' => '标题模板', 'description' => '描述模板' ) as $field => $label ) : ?>
			<p><label><?php echo esc_html( $label ); ?><input class="large-text" maxlength="400" placeholder="<?php echo esc_attr( 'description' === $field ? '{摘要}' : ( 0 === strpos( $key, 'term:' ) ? '{分类} | {站点名称}' : '{页面标题} | {站点名称}' ) ); ?>" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( $values[$field] ?? '' ); ?>" <?php wp_readonly( (bool) $draft ); ?>></label></p>
		<?php endforeach; ?>
		<?php if ( $draft ) : ?>
			<p>确认后影响此类型现有及今后的页面。以下为最多三条实际样本，手填值保持不变。</p>
			<?php if ( ! $draft['examples'] && array_filter( $values ) ) { echo '<p>没有符合条件的公开样本，请先发布样本后再启用。</p>'; } ?>
			<?php foreach ( $draft['examples'] as $row ) : ?>
				<div class="llq-template-example"><strong><?php echo esc_html( $row['label'] ); ?></strong>
				<?php if ( $row['before'] === $row['after'] ) { echo '<span class="description"> · 保持现值</span>'; } ?>
				<?php foreach ( array( 'before' => '当前', 'after' => '确认后' ) as $k => $name ) {
					if ( 'after' === $k && $row['before'] === $row['after'] ) { continue; }
					echo '<p>' . esc_html( $name . ' · ' . ( $row[$k]['title'] ?? '默认标题' ) . ' / ' . ( $row[$k]['description'] ?? '默认描述' ) ) . '</p>'; } ?></div>
			<?php endforeach; ?>
			<?php if ( $draft['examples'] || ! array_filter( $values ) ) : ?><input type="hidden" name="ticket" value="<?php echo esc_attr( $token ); ?>"><button class="button button-primary" name="confirm" value="<?php echo esc_attr( $draft['signature'] ); ?>">确认应用到此类型</button><?php endif; ?>
			<a href="<?php echo esc_url( remove_query_arg( 'template_preview' ) . '#llq-templates' ); ?>">返回编辑</a>
		<?php else : ?><button class="button button-primary">预览实际页面</button><?php endif; ?>
	</form></section>
	<?php
}
