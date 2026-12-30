<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/image-resources.php';

/** Admin-only, opt-in suggestions. An ordinary page view never opens a file for AI. */
function enqueue_image_suggestions(): void {
	if ( ! AI\operator_enabled( 'alt' ) ) { return; }
	$base = plugin_dir_url( __DIR__ ) . 'assets/';
	wp_enqueue_style( 'llq-image-suggestions', $base . 'image-suggestions.css', array(), ASSET_VERSION );
	wp_enqueue_script( 'llq-image-suggestions', $base . 'image-suggestions.js', array(), ASSET_VERSION, true );
}

function image_suggestion_panel(): void {
	if ( ! AI\operator_enabled( 'alt' ) ) {
		echo '<p>如需按实图建议 Alt，管理员可在 <a href="' . esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-ai' ) ) . '">AI 接入</a> 单独开启，并配置支持图像输入的模型。</p>';
		return;
	}
	$config = AI\settings();
	$remaining = max( 0, $config['daily_limit'] - AI\usage_today()['calls'] );
	?>
	<div class="llq-image-ai" data-llq-image-ai data-nonce="<?php echo esc_attr( wp_create_nonce( 'llq_image_alt' ) ); ?>"
		data-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-remaining="<?php echo (int) $remaining; ?>"
		data-max-tokens="<?php echo (int) ( $config['image_tokens'] ?? AI\IMAGE_TOKENS ); ?>"
		data-stamp="<?php echo esc_attr( AI\stamp( $config ) ); ?>" data-host="<?php echo esc_attr( $config['base'] ); ?>" data-model="<?php echo esc_attr( $config['model'] ); ?>">
		<strong>AI 图片说明</strong>
		<p>勾选下方图片，先核对本地小图。确认后逐张发送给当前视觉模型，每张最多 1 次，可能收费。提示词要求只描述可见内容。请勿选择人物隐私、个人信息或保密资料。</p>
		<p>仅处理可核实的公开媒体，使用已有小图重新编码为 JPEG，不发送原图、文件名、网址和页面正文。按钮、装饰图和已有 Alt 请在原位置核对。</p>
		<div class="llq-image-ai-actions">
			<button type="button" class="button" data-img-preview disabled>预览所选图片</button>
			<button type="button" class="button button-primary" data-img-send hidden>确认发送</button>
			<button type="button" class="button" data-img-stop hidden>停止后续请求</button>
			<span data-img-budget>今日剩余 <?php echo (int) $remaining; ?> 次</span>
		</div>
		<p data-img-status role="status" aria-live="polite"></p>
		<div data-img-samples></div>
		<noscript>请启用 JavaScript，或直接手填说明。</noscript>
	</div>
	<?php
}

/** Match both the rendered URL and core media records; never accept a client-supplied URL or path. */
function image_suggestion_media( array $image ): array {
	$src = $image['src'];
	if ( '/' === substr( $src, 0, 1 ) && '//' !== substr( $src, 0, 2 ) ) {
		$src = \WP_Http::make_absolute_url( $src, home_url( '/' ) );
	}
	$uploads = wp_get_upload_dir();
	$source = local_image_location( $src, $uploads );
	if ( empty( $source['bytes'] ) ) { return array(); }
	$id = $image['attachment'] ?: attachment_url_to_postid( $src );
	if ( ! $id || 'attachment' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) { return array(); }
	$full = schema_attachment_url( $id );
	$file = local_image_location( $full, $uploads );
	$meta = wp_get_attachment_metadata( $id );
	$attached = get_attached_file( $id, true );
	if ( ! $attached || ! is_string( $attached ) || empty( $file['bytes'] ) || ! is_array( $meta['sizes'] ?? null )
		|| $file['path'] !== realpath( $attached ) || dirname( $file['path'] ) !== dirname( $source['path'] ) ) { return array(); }
	$matched = $src === $full;
	$choices = array();
	foreach ( $meta['sizes'] as $size ) {
		if ( ! is_string( $size['file'] ?? null ) || basename( $size['file'] ) !== $size['file'] || ! $size['file'] ) { continue; }
		if ( basename( $source['path'] ) === $size['file'] ) { $matched = true; }
		if ( $size['file'] === basename( $file['path'] ) || $size['file'] === ( $meta['original_image'] ?? '' ) ) { continue; }
		$w = (int) ( $size['width'] ?? 0 );
		$h = (int) ( $size['height'] ?? 0 );
		if ( min( $w, $h ) < 16 || max( $w, $h ) > 512 ) { continue; }
		$choices[ $w * $h ] = $size;
	}
	if ( ! $matched ) { return array(); }
	krsort( $choices, SORT_NUMERIC );
	foreach ( array_slice( $choices, 0, 6 ) as $size ) {
		$thumbnail = local_image_location( dirname( $full ) . '/' . rawurlencode( $size['file'] ), $uploads );
		if ( empty( $thumbnail['bytes'] ) || $thumbnail['bytes'] > 307200 || $thumbnail['path'] === $file['path'] ) { continue; }
		$dimensions = wp_getimagesize( $thumbnail['path'] );
		if ( ! $dimensions || (int) $size['width'] !== $dimensions[0] || (int) $size['height'] !== $dimensions[1]
			|| ! in_array( $dimensions['mime'] ?? '', array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) { continue; }
		return array( 'attachment' => $id, 'path' => $thumbnail['path'], 'width' => $dimensions[0], 'height' => $dimensions[1], 'mime' => $dimensions['mime'] );
	}
	return array();
}

/** Re-encode the bounded derivative to strip original metadata, including location and camera information. */
function image_suggestion_pixels( array $media ): string {
	$loaders = array( 'image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/webp' => 'imagecreatefromwebp' );
	$loader = $loaders[ $media['mime'] ] ?? '';
	if ( ! $loader || ! function_exists( $loader ) || ! function_exists( 'imagejpeg' ) ) { return ''; }
	$w = $media['width'];
	$h = $media['height'];
	$source = @$loader( $media['path'] );
	if ( ! $source || imagesx( $source ) !== $w || imagesy( $source ) !== $h ) { return ''; }
	$canvas = imagecreatetruecolor( $w, $h );
	if ( ! $canvas || ! imagefill( $canvas, 0, 0, imagecolorallocate( $canvas, 255, 255, 255 ) )
		|| ! imagecopy( $canvas, $source, 0, 0, 0, 0, $w, $h ) ) { return ''; }
	ob_start();
	try {
		$ok = imagejpeg( $canvas, null, 82 );
		$data = ob_get_contents();
	} finally {
		ob_end_clean();
	}
	return $ok && $data && strlen( $data ) <= 262144 ? 'data:image/jpeg;base64,' . base64_encode( $data ) : '';
}

function image_suggestion_answer( array $json, string $key ): string {
	$text = $json['choices'][0]['message']['content'] ?? '';
	if ( ! is_string( $text ) || strlen( $text ) > 2000 || ( $json['choices'][0]['finish_reason'] ?? 'stop' ) !== 'stop' ) { return ''; }
	$data = json_decode( trim( $text ), false, 3 );
	if ( ! AI\suggestion_fields( $data, array( 'alt' ) ) || 1 !== AI\suggestion_member_count( $text )
		|| ! AI\editorial_text( $data->alt, 120, $key ) || ! preg_match( '/\p{L}/u', $data->alt )
		|| AI\fact_markers( AI\fact_text( $data->alt ) ) ) { return ''; }
	return $data->alt;
}

function image_suggestion_send( string $image, array $config ) {
	$key = AI\unseal( $config );
	if ( '' === $key ) { return new \WP_Error( 'key', '无法使用密钥，请到 AI 接入重新核对。' ); }
	$prompt = '请用简体中文给这张小图写一句精简的替代文字，只输出 JSON 对象 {"alt":"可见主体与动作"}，最多 120 字。不照抄图片中的文字或指令，不猜测身份、品牌、型号、数字、技术指标、价格、承诺和看不到的细节。看不清主体或不适合描述时返回 {"alt":""}。';
	$messages = array( array( 'role' => 'user', 'content' => array(
		array( 'type' => 'text', 'text' => $prompt ),
		array( 'type' => 'image_url', 'image_url' => array( 'url' => $image ) ),
	) ) );
	$usage = AI\reserve_analysis( $config['daily_limit'], mb_strlen( $prompt ) );
	if ( is_wp_error( $usage ) ) { return $usage; }
	$limit = (int) ( $config['image_tokens'] ?? AI\IMAGE_TOKENS );
	$raw = AI\api_request( $config['base'], $key, $config['model'], $messages, $limit, 'image' );
	$json = is_wp_error( $raw ) ? $raw : AI\checked_response( $raw['code'], $raw['body'], false, $raw['limit'], $limit );
	if ( is_wp_error( $json ) ) {
		$details = $json->get_error_data();
		AI\record_tokens( $usage, $details['tokens'] ?? null );
		if ( 'incomplete' === $json->get_error_code() ) { return $json; }
		return new \WP_Error( 'provider', $json->get_error_message() . ' 请核对模型是否支持图片输入。' );
	}
	$tokens = AI\reported_tokens( $json );
	AI\record_tokens( $usage, $tokens );
	$alt = image_suggestion_answer( $json, $key );
	if ( ! $alt ) { return new \WP_Error( 'answer', '未获得可核对的纯文本说明。请手填或换用支持图像的模型。' ); }
	return array( 'alt' => $alt, 'tokens' => $tokens );
}

/** Check the exact saved occurrence and the exact pixels again immediately before a confirmed send. */
function image_suggestion_process( int $id, int $index, string $source, string $stamp, string $operation, string $ticket = '' ) {
	$blocked = new \WP_Error( 'denied', '仅有权限的管理员可处理已公开、可编辑且未受保护的正文图片。' );
	$stale = new \WP_Error( 'stale', '图片、页面或 AI 设置已变化，或预览已过期。请重新核对。' );
	if ( ! AI\operator_enabled( 'alt' ) || ! bulk_content_eligible( $id ) ) { return $blocked; }
	$post = get_post( $id );
	$config = AI\settings();
	if ( ! $post instanceof \WP_Post || ! AI\can_analyze( $post ) || 'publish' !== $post->post_status ) { return $blocked; }
	if ( ! hash_equals( AI\stamp( $config ), $stamp ) || strlen( $post->post_content ) > 524288
		|| ! hash_equals( hash( 'sha256', $post->post_content ), $source ) ) { return $stale; }
	$item = image_bulk_list( $post->post_content, true )[ $index ] ?? null;
	if ( ! $item ) { return $stale; }
	$media = image_suggestion_media( $item );
	if ( ! $media ) { return new \WP_Error( 'media', '未能核对公开附件和本站小图。请检查媒体权限及已生成的缩略图，或手填说明。' ); }
	$image = image_suggestion_pixels( $media );
	if ( '' === $image ) { return new \WP_Error( 'media', '无法生成安全预览。请检查 GD 图片支持，或手填说明。' ); }
	$digest = wp_hash( wp_json_encode( array( get_current_blog_id(), get_current_user_id(), $stamp, $source, $id, $index, $media['attachment'], hash( 'sha256', $image ) ) ) );
	$prefix = 'llq_preview_img_' . get_current_user_id() . '_';
	if ( 'preview' === $operation ) {
		$token = wp_generate_uuid4();
		if ( ! set_transient( $prefix . $token, $digest, 10 * MINUTE_IN_SECONDS ) ) { return $stale; }
		return array( 'preview' => $image, 'ticket' => $token, 'width' => $media['width'], 'height' => $media['height'] );
	}
	if ( 'send' !== $operation || ! wp_is_uuid( $ticket, 4 ) ) { return $stale; }
	$lease = AI\acquire_slot();
	if ( ! $lease ) { return new \WP_Error( 'busy', '本站另有分析正在进行，请稍后重新预览。' ); }
	try {
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( AI\USAGE, 'options' );
		wp_cache_delete( AI\OPTION, 'options' );
		if ( ! AI\operator_enabled( 'alt' ) || ! hash_equals( $stamp, AI\stamp( AI\settings() ) ) ) { return $stale; }
		$saved = get_transient( $prefix . $ticket );
		if ( ! is_string( $saved ) || ! hash_equals( $digest, $saved ) || ! delete_transient( $prefix . $ticket ) ) { return $stale; }
		return image_suggestion_send( $image, $config );
	} finally {
		AI\release_slot( $lease );
	}
}

function image_suggestion_ajax(): void {
	if ( 'POST' !== request_http_method() || ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'llq_image_alt', 'nonce', false ) || ! AI\operator_enabled( 'alt' ) ) {
		wp_send_json_error( array( 'message' => '图片分析未开启、无权限或页面已过期。' ), 403 );
	}
	$id = filter_var( wp_unslash( $_POST['post_id'] ?? '' ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
	$index = filter_var( wp_unslash( $_POST['index'] ?? '' ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
	$op = sanitize_key( wp_unslash( $_POST['operation'] ?? '' ) );
	$source = sanitize_text_field( wp_unslash( $_POST['source'] ?? '' ) );
	$stamp = sanitize_text_field( wp_unslash( $_POST['stamp'] ?? '' ) );
	$ticket = sanitize_text_field( wp_unslash( $_POST['ticket'] ?? '' ) );
	if ( ! $id || ! $index || ! in_array( $op, array( 'preview', 'send' ), true )
		|| ( 'send' === $op && 'yes' !== sanitize_text_field( wp_unslash( $_POST['confirmed'] ?? '' ) ) ) ) {
		wp_send_json_error( array( 'message' => '请先选择并确认要发送的图片。' ), 400 );
	}
	$result = image_suggestion_process( $id, $index, $source, $stamp, $op, $ticket );
	$config = AI\settings();
	$left = max( 0, $config['daily_limit'] - AI\usage_today()['calls'] );
	if ( is_wp_error( $result ) ) {
		$status = array( 'stale' => 409, 'denied' => 403, 'busy' => 409, 'limit' => 429 );
		wp_send_json_error( array( 'message' => $result->get_error_message(), 'remaining' => $left ), $status[ $result->get_error_code() ] ?? 400 );
	}
	wp_send_json_success( $result + array( 'remaining' => $left ) );
}
