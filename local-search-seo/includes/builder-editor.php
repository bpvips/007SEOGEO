<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function register_builder_editor(): void {
	add_action( 'elementor/editor/after_enqueue_scripts', __NAMESPACE__ . '\builder_editor_scripts' );
	add_action( 'elementor/editor/after_enqueue_styles', __NAMESPACE__ . '\builder_editor_styles' );
	add_action( 'elementor/editor/footer', __NAMESPACE__ . '\builder_editor_panel' );
	add_action( 'wp_ajax_llq_builder_seo', __NAMESPACE__ . '\builder_editor_save' );
}

function builder_allowed( int $id ): bool {
	$post = $id ? get_post( $id ) : null;
	return $post && 'trash' !== $post->post_status && current_user_can( 'edit_post', $id )
		&& in_array( $post->post_type, audit_content_types(), true );
}

function builder_document_id(): int {
	$editor = \Elementor\Plugin::$instance->editor ?? null;
	$id = is_callable( array( $editor, 'get_post_id' ) ) ? (int) $editor->get_post_id() : 0;
	return builder_allowed( $id ) ? $id : 0;
}

function builder_editor_scripts(): void {
	if ( ! builder_document_id() ) { return; }
	$url = plugin_dir_url( __DIR__ ) . 'assets/';
	search_preview_assets();
	wp_enqueue_script( 'llq-builder-editor', $url . 'builder-editor.js', array(), ASSET_VERSION, true );
	wp_enqueue_script( 'llq-editor-check', $url . 'editor-check.js', array( 'llq-builder-editor' ), ASSET_VERSION, true );
}

function builder_editor_styles(): void {
	if ( ! builder_document_id() ) { return; }
	$url = plugin_dir_url( __DIR__ ) . 'assets/';
	AI\enqueue_tools();
	wp_enqueue_style( 'llq-editor-check', $url . 'editor-check.css', array(), ASSET_VERSION );
	wp_enqueue_style( 'llq-builder-editor', $url . 'builder-editor.css', array( 'llq-editor-check' ), ASSET_VERSION );
}

function builder_values( int $id ): array {
	$values = array();
	foreach ( array( 'title', 'description', 'focus', 'related', 'intent', 'canonical', 'noindex', 'priority' ) as $key ) {
		$values[$key] = meta_value( $id, $key );
	}
	return $values;
}

function builder_signature( int $id, array $values ): string {
	return wp_hash( serialize( array( get_current_blog_id(), get_current_user_id(), $id, $values, array_map( static function ( $field ) use ( $id ) {
		return editor_output_route( $id, $field );
	}, array( 'title', 'description', 'canonical', 'robots' ) ) ) ) );
}

function builder_editor_panel(): void {
	$id = builder_document_id();
	if ( ! $id ) { return; }
	$post = get_post( $id );
	$values = builder_values( $id );
	?>
	<div class="llq-builder" hidden data-llq-builder data-endpoint="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
		data-base="<?php echo esc_url( get_permalink( $id ) ?: home_url( '/' ) ); ?>" data-name="<?php echo esc_attr( $post->post_title ); ?>" data-excerpt="<?php echo esc_attr( $post->post_excerpt ); ?>"
		data-ticket="<?php echo esc_attr( wp_create_nonce( 'llq_builder_save_' . $id ) ); ?>" data-signature="<?php echo esc_attr( builder_signature( $id, $values ) ); ?>">
		<button type="button" class="llq-builder-open" aria-expanded="false" aria-controls="llq-builder-fields" aria-label="打开凌凌漆 SEO">SEO</button>
		<aside id="llq-builder-fields" class="llq-editor-fields" hidden aria-label="凌凌漆 SEO">
			<header><strong>凌凌漆 SEO</strong><button type="button" data-close aria-label="关闭 SEO 面板">关闭</button></header>
			<p class="llq-builder-info">当前画布 · <?php echo esc_html( $post->post_title ?: '未命名内容' ); ?></p>
			<?php render_editor_routing( $id, true ); ?>
			<?php render_editor_check( $post ); AI\render_setup_hint( $post ); AI\render_tools( $post, 'builder' ); ?>
			<?php $native = get_edit_post_link( $id, 'raw' ); if ( $native ) : ?>
				<a target="_blank" rel="noopener" href="<?php echo esc_url( add_query_arg( 'llq_panel', 'social', $native ) ); ?>">分享与图片（原生编辑器）↗</a>
			<?php endif; ?>
			<label>搜索标题<input type="text" id="local-seo-title" placeholder="留空使用默认标题" value="<?php echo esc_attr( $values['title'] ); ?>"></label>
			<label>页面描述<textarea rows="3" id="local-seo-description" placeholder="留空使用自动摘要"><?php echo esc_textarea( $values['description'] ); ?></textarea></label>
			<label>目标词（选填）<input type="text" id="local-seo-focus" value="<?php echo esc_attr( $values['focus'] ); ?>"></label>
			<?php topic_inputs( $id ); editor_link_controls( $id ); ?>
			<details class="llq-builder-advanced"><summary>规范网址与索引</summary>
				<label>规范网址<input type="url" id="local-seo-canonical" value="<?php echo esc_attr( $values['canonical'] ); ?>" placeholder="本站完整网址，留空跟随默认"></label>
				<label>索引设置<select id="local-seo-noindex"><option value="">跟随默认</option><option value="1" <?php selected( $values['noindex'], '1' ); ?>>建议不索引</option></select></label>
				<label><input type="checkbox" name="local_search_seo[priority]" <?php checked( $values['priority'], '1' ); ?>> 标记为重点页</label>
			</details>
			<footer>
				<p>画布内容请在构造器中单独保存。</p>
				<div role="status" data-save-state></div>
				<button type="button" data-save disabled>保存 SEO 设置</button>
			</footer>
		</aside>
	</div>
	<?php
}

/** Explicit metadata-only write. Neither the canvas nor the builder document is submitted. */
function builder_editor_save(): void {
	$id = isset( $_POST['id'] ) && is_string( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	if ( 'POST' !== request_http_method() || ! builder_allowed( $id ) ) { wp_send_json_error( '没有编辑此内容的权限。', 403 ); }
	check_ajax_referer( 'llq_builder_save_' . $id, 'nonce' );
	require_once ABSPATH . 'wp-admin/includes/post.php';
	if ( wp_check_post_lock( $id ) ) { wp_send_json_error( '另一位编辑正在编辑此页，请稍后再保存。', 409 ); }
	$old = builder_values( $id );
	if ( '1' !== maintenance_input( $_POST, 'confirm' ) || ! hash_equals( builder_signature( $id, $old ), maintenance_input( $_POST, 'signature' ) ) ) {
		wp_send_json_error( 'SEO 字段已变化或输出分工已调整，请保存画布后刷新编辑器再核对。', 409 );
	}
	$next = array();
	foreach ( $old as $key => $previous ) {
		$raw = isset( $_POST[$key] ) ? filter_var( wp_unslash( $_POST[$key] ), FILTER_VALIDATE_REGEXP, REQUEST_TEXT ) : false;
		if ( ! is_string( $raw ) || strlen( $raw ) > 16384 ) {
			wp_send_json_error( '请核对字段类型或长度。', 400 );
		}
		if ( $raw === $previous ) { continue; }
		$value = trim( $raw );
		if ( 'related' === $key ) {
			$value = implode( ', ', topic_related( $value, $next['focus'] ?? $old['focus'] ) );
		} elseif ( 'intent' === $key ) {
			if ( '' !== $value && ! isset( topic_intents()[$value] ) ) { wp_send_json_error( '请核对读者意图。', 422 ); }
		} elseif ( in_array( $key, array( 'noindex', 'priority' ), true ) ) {
			if ( ! in_array( $value, array( '', '0', '1' ), true ) ) { wp_send_json_error( '无效的索引或重点页设置。', 422 ); }
			$value = '1' === $value ? '1' : '';
		} elseif ( 'canonical' === $key ) {
			if ( '' !== $value ) {
				$value = canonical_input( $value );
				if ( ! $value ) { wp_send_json_error( '规范网址必须是本站完整地址。', 422 ); }
				if ( same_url( $value, get_permalink( $id ) ) ) { $value = ''; }
			}
		} else {
			$value = seo_plain_text( $value );
		}
		if ( $previous !== $value ) { $next[$key] = $value; }
	}
	if ( $next ) {
		save_meta_values( $id, $next );
		audit_queue_page( $id );
	}
	$stored = builder_values( $id );
	if ( array_replace( $old, $next ) !== $stored ) { wp_send_json_error( '部分字段未确认保存，请刷新后核对。', 409 ); }
	if ( $next && isset( $_POST['llq_ai_pick'] ) && is_array( $_POST['llq_ai_pick'] ) ) {
		$markers = filter_var( wp_unslash( $_POST['llq_ai_pick'] ), FILTER_VALIDATE_REGEXP, REQUEST_KEYS );
		AI\record_adoption( $id, (array) $markers, $old );
	}
	wp_send_json_success( array( 'values' => $stored, 'signature' => builder_signature( $id, $stored ) ) );
}
