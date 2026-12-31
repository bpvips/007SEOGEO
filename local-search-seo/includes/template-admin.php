<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function seo_template_types(): array {
	$out = $auxiliary = array();
	foreach ( audit_content_types() as $type ) {
		$label = get_post_type_object( $type )->labels->singular_name . " ($type)";
		// Keep existing builder templates editable, outside the normal content choices.
		if ( 'e-floating-buttons' === $type && empty( type_mapping( $type )['kind'] ) ) {
			$auxiliary['post:' . $type] = '构造器辅助类型 · ' . $label;
			continue;
		}
		$out['post:' . $type] = $label;
	}
	if ( optional_module( 'taxonomies' ) ) {
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) {
			if ( is_taxonomy_viewable( $taxonomy->name ) ) { $out['term:' . $taxonomy->name] = '归档 · ' . $taxonomy->label . ' (' . $taxonomy->name . ')'; }
		}
	}
	return $out + $auxiliary;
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
		$row = array( 'label' => $label . ' #' . $id, 'delegated' => array() );
		foreach ( array( 'before', 'after' ) as $phase ) {
			if ( 'after' === $phase ) { add_filter( 'pre_option_llq_seo_templates', $override ); }
			try {
				$row[$phase] = $terms ? seo_term_defaults( $example, (array) get_term_meta( $id, '_llq_term_search', true ) )
					: array( 'title' => resolve_title( $id ), 'description' => resolve_description( $id ) );
				foreach ( array( 'title', 'description' ) as $field ) {
					if ( ! ( $terms ? term_owns_output( $field, $name ) : owns_output( $field, $id ) ) ) {
						$row['delegated'][$field] = true;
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

function seo_template_scope( string $key, array $previous, array $pattern, array $examples ): array {
	$changed = array();
	foreach ( array( 'title' => '标题', 'description' => '描述' ) as $field => $label ) {
		if ( ( $previous[$field] ?? '' ) !== ( $pattern[$field] ?? '' ) ) { $changed[$field] = $label; }
	}
	$blocked = array_intersect_key( seo_template_delegated( $key ), $changed );
	$all_skipped = (bool) $examples;
	foreach ( $examples as $example ) {
		if ( array_diff_key( $changed, $example['delegated'] ?? array() ) ) { $all_skipped = false; break; }
	}
	if ( ! $changed ) { $mode = 'unchanged'; }
	elseif ( ! array_filter( $pattern ) ) { $mode = 'clear'; }
	elseif ( $changed === $blocked ) { $mode = 'backup'; }
	elseif ( $all_skipped ) { $mode = 'skipped'; }
	else { $mode = $blocked ? 'partial' : 'active'; }
	return compact( 'mode', 'changed', 'blocked' );
}

function seo_template_guidance( array $scope ): array {
	$fields = implode( '、', $scope['blocked'] );
	switch ( $scope['mode'] ) {
		case 'unchanged':
			return array( '与已保存的模板相同，无需再次保存。', '' );
		case 'clear':
			return array( '移除该类型的模板。本站负责且没有手填值的字段将恢复默认，其他组件的输出不变。', '确认清除模板' );
		case 'backup':
			return array( $fields . '当前不由本插件输出。本次只保存备用设置，不会改变公开页面。以后交回本插件时，模板将用于未自定义的字段。', '仅保存备用模板' );
		case 'skipped':
			return array( '所列样本均跳过本次调整。其他由本站负责且未自定义的页面仍可能使用此模板。', '确认保存模板' );
		case 'partial':
			return array( $fields . '只保存为备用。' . implode( '、', array_diff_key( $scope['changed'], $scope['blocked'] ) ) . '仅影响本站负责且未自定义的页面。', '确认保存模板' );
	}
	return array( '模板用于此类型中由本站负责且未自定义的字段，手填值保持不变。', '确认应用到此类型' );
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
	$scope = seo_template_scope( $key, $previous[$key] ?? array(), $pattern, $examples );
	$signature = wp_hash( serialize( array( get_current_user_id(), $key, $previous, $proposal, $examples, $scope ) ) );
	if ( isset( $_POST['confirm'] ) ) {
		$ticket = maintenance_input( $_POST, 'ticket' );
		$preview = wp_is_uuid( $ticket, 4 ) ? get_transient( bulk_preview_key( 'tpl_' . $ticket ) ) : false;
		if ( 'unchanged' === $scope['mode'] || ! $preview || ( ! $examples && array_filter( $pattern ) ) || ( $preview['signature'] ?? '' ) !== $signature || ! hash_equals( $signature, maintenance_input( $_POST, 'confirm' ) ) ) { wp_die( '模板、内容或分工已变化，请重新预览。', '', array( 'response' => 409, 'back_link' => true ) ); }
		if ( $previous !== $proposal ) {
			if ( ! update_option( 'llq_seo_templates', $proposal, false ) ) { wp_die( '保存失败，请重试。' ); }
			if ( array_diff_key( $scope['changed'], $scope['blocked'] ) ) { audit_settings_changed(); }
		}
		delete_transient( bulk_preview_key( 'tpl_' . $ticket ) );
		$args = array( 'template_done' => $scope['mode'] );
	} else {
		$token = wp_generate_uuid4();
		if ( ! set_transient( bulk_preview_key( 'tpl_' . $token ), compact( 'pattern', 'examples', 'signature', 'key', 'scope' ), 30 * MINUTE_IN_SECONDS ) ) { wp_die( '无法保存预览。' ); }
		$args = array( 'template_preview' => $token );
	}
	wp_safe_redirect( add_query_arg( $args + array( 'page' => 'local-search-seo-settings', 'kind' => $key ), admin_url( 'admin.php' ) ) . '#llq-templates', 303 );
	exit;
}

/** Insert at the caret, never save or change the template until its regular confirmation. */
function render_seo_variable_buttons( array $variables, string $field ): void {
	echo '<span class="llq-insert-variable" hidden>';
	foreach ( $variables as $label ) {
		echo '<button type="button" data-insert-seo="' . esc_attr( '{' . $label . '}' ) . '" aria-label="' . esc_attr( '在' . $field . '中插入' . $label ) . '">+ ' . esc_html( $label ) . '</button>';
	}
	echo '<small role="status"></small></span>';
}

function render_seo_templates(): void {
	$types = seo_template_types();
	if ( ! $types ) { return; }
	$key = query_value( 'kind' );
	if ( ! isset( $types[$key] ) ) { $key = array_key_first( $types ); }
	$token = query_value( 'template_preview' );
	$draft = wp_is_uuid( $token, 4 ) ? get_transient( bulk_preview_key( 'tpl_' . $token ) ) : false;
	if ( ( $draft['key'] ?? '' ) !== $key || empty( $draft['scope'] ) ) { $draft = false; }
	$saved = (array) get_option( 'llq_seo_templates', array() );
	$values = $draft['pattern'] ?? ( $saved[$key] ?? array() );
	?>
	<section class="llq-panel" data-llq-tab-panel="output" id="llq-templates">
	<h2>搜索标题与描述模板</h2>
	<p>默认使用页面标题和摘要。需统一格式时选择下方样式，只影响本站负责且未自定义的字段，首页单独设置。</p>
	<?php if ( query_has_marker( 'template_done' ) ) {
		$messages = array(
			'backup' => '备用模板已保存。公开输出未改变。',
			'partial' => '模板设置已保存。其他组件负责的字段仅作备用，请复检本站负责的字段。',
			'skipped' => '模板设置已保存。本次样本均已跳过，请复检其他适用页面。',
			'clear' => '已清除此类型的模板。手填值和输出分工保持不变。',
		);
		workspace_message( $messages[query_value( 'template_done' )] ?? '模板设置已保存。请重新检查网站并抽查公开页面。', 'success' );
	} ?>
	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) . '#llq-templates' ); ?>">
		<input type="hidden" name="page" value="local-search-seo-settings">
		<select name="kind" aria-label="选择模板类型"><?php foreach ( $types as $type => $label ) { echo '<option value="' . esc_attr( $type ) . '" ' . selected( $key, $type, false ) . '>' . esc_html( $label . ( isset( $saved[$type] ) ? ' · 已保存' : '' ) ) . '</option>'; } ?></select>
		<button class="button">切换类型</button>
	</form>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="llq_template"><input type="hidden" name="kind" value="<?php echo esc_attr( $key ); ?>">
		<?php wp_nonce_field( 'llq_template' ); ?>
		<?php if ( ! $draft ) :
			$delegated = seo_template_delegated( $key );
			if ( $delegated ) {
				echo '<p><strong>' . esc_html( implode( '、', $delegated ) . '当前不由本站插件输出。可先保存备用模板。' ) . '</strong>';
				routing_settings_link();
				echo '</p>';
			}
			$term = 0 === strpos( $key, 'term:' );
			$name = $term ? '{分类}' : '{页面标题}';
			$presets = array(
				'跟随系统默认' => array( '', '' ),
				'仅用原始名称' => array( $name, '{摘要}' ),
				'名称 + 站点名' => array( $name . ' | {站点名称}', '{摘要}' ),
			);
			if ( ! $term ) {
				$presets['加上分类'] = array( '{页面标题} | {分类} | {站点名称}', '{摘要}' );
				if ( inferred_product_type( substr( $key, 5 ) ) ) {
					$presets['加上型号'] = array( '{页面标题} | {型号} | {站点名称}', '{摘要}' );
				}
			}
			?>
			<div class="llq-seo-patterns" data-seo-patterns hidden>
				<?php foreach ( $presets as $label => $pair ) : ?>
					<button type="button" class="button" data-pattern="<?php echo esc_attr( wp_json_encode( $pair ) ); ?>" aria-pressed="false"><?php echo esc_html( $label ); ?></button>
				<?php endforeach; ?>
				<button type="button" class="button-link" data-restore-pattern hidden>撤销</button>
			</div>
			<p data-pattern-status role="status"></p>
		<?php endif; ?>
		<details class="llq-template-fields" <?php echo $draft || array_filter( $values ) ? 'open' : ''; ?>><summary>查看或自定义模板</summary>
		<noscript><p>可用变量 <code>{站点名称} {分类} {摘要}<?php if ( 0 === strpos( $key, 'post:' ) ) { echo ' {页面标题} {目标词} {品牌} {型号} {SKU} {属性:公开属性名}'; } ?></code></p></noscript>
		<?php if ( 0 === strpos( $key, 'post:' ) && inferred_product_type( substr( $key, 5 ) ) ) : ?><p class="description">商品可使用 {属性:公开属性名}，缺失或有冲突的属性会跳过。</p><?php endif; ?>
		<?php if ( $token && ! $draft ) { workspace_message( '预览已过期，请重新预览。', 'warning' ); } ?>
		<?php foreach ( array( 'title' => '标题模板', 'description' => '描述模板' ) as $field => $label ) : ?>
			<p class="llq-pattern-row"><label><?php echo esc_html( $label ); ?><input class="large-text" maxlength="400" placeholder="<?php echo esc_attr( 'description' === $field ? '{摘要}' : ( 0 === strpos( $key, 'term:' ) ? '{分类} | {站点名称}' : '{页面标题} | {站点名称}' ) ); ?>" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( $values[$field] ?? '' ); ?>" <?php wp_readonly( (bool) $draft ); ?>></label>
			<?php if ( ! $draft ) {
				$variables = $term ? array( '分类', '摘要', '站点名称' ) : array( '页面标题', '站点名称', '摘要', '分类', '目标词', '型号', '品牌', 'SKU' );
				render_seo_variable_buttons( $variables, $label );
			} ?></p>
		<?php endforeach; ?>
		</details>
		<?php if ( $draft ) : ?>
			<?php list( $message, $button ) = seo_template_guidance( $draft['scope'] ); ?>
			<p role="status"><strong><?php echo esc_html( $message ); ?></strong><?php if ( $draft['scope']['blocked'] || 'skipped' === $draft['scope']['mode'] ) { routing_settings_link(); } ?></p>
			<?php if ( ! $draft['examples'] && array_filter( $values ) ) { echo '<p>没有符合条件的公开样本，请先发布样本后再启用。</p>'; } ?>
			<?php foreach ( $draft['examples'] as $row ) : ?>
				<div class="llq-template-example"><strong><?php echo esc_html( $row['label'] ); ?></strong>
				<?php if ( $row['before'] === $row['after'] ) { echo '<span class="description"> · 保持现值</span>'; } ?>
				<?php foreach ( array( 'before' => '当前', 'after' => '确认后' ) as $k => $name ) {
					if ( 'after' === $k && $row['before'] === $row['after'] ) { continue; }
					echo '<p>' . esc_html( $name . ' · ' . ( $row[$k]['title'] ?? '默认标题' ) . ' / ' . ( $row[$k]['description'] ?? '默认描述' ) ) . '</p>'; } ?></div>
			<?php endforeach; ?>
			<?php if ( $button && ( $draft['examples'] || ! array_filter( $values ) ) ) : ?><input type="hidden" name="ticket" value="<?php echo esc_attr( $token ); ?>"><button class="button button-primary" name="confirm" value="<?php echo esc_attr( $draft['signature'] ); ?>"><?php echo esc_html( $button ); ?></button><?php endif; ?>
			<a href="<?php echo esc_url( remove_query_arg( 'template_preview' ) . '#llq-templates' ); ?>">返回编辑</a>
		<?php else : ?><button class="button button-primary">预览实际页面</button><?php endif; ?>
	</form></section>
	<?php
}
