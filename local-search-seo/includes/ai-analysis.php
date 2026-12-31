<?php
namespace LocalSearchSEO\AI;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/geo-navigation.php';
require_once __DIR__ . '/ai-usage.php';
require_once __DIR__ . '/ai-history.php';
require_once __DIR__ . '/ai-explanations.php';
require_once __DIR__ . '/ai-editor.php';

const BODY_CHARS = 3200;

function active_features(): array {
	if ( ! current_user_can( 'manage_options' ) || ! secure_admin() ) { return array(); }
	$config = settings();
	if ( ! $config['enabled'] || ! $config['secret'] || ! $config['model'] ) { return array(); }
	return array_intersect_key( feature_labels(), array_flip( $config['features'] ) );
}

function can_analyze( \WP_Post $post ): bool {
	return current_user_can( 'manage_options' ) && current_user_can( 'edit_post', $post->ID )
		&& '' === $post->post_password && in_array( $post->post_status, array( 'publish', 'draft', 'pending', 'future', 'auto-draft' ), true )
		&& in_array( $post->post_type, \LocalSearchSEO\audit_content_types(), true );
}

/** Basic redaction, not a guarantee of anonymity. Always show the exact fields for review. */
function mask_text( string $text ): string {
	$patterns = array(
		'~(?:https?://|www\.)[^\s<>"，。]+~iu',
		'~[\w.+-]+@[\w.-]+\.[a-z]{2,}~iu',
		'~(?:sk-|ghp_|github_pat_|AKIA|Bearer\s+)[a-z0-9._+=/-]{6,}~iu',
		'~(?:api[_ -]?key|access[_ -]?token|password|secret|密码|口令|密钥)\s*[:=：]\s*\S+~iu',
		'~(?<!\d)(?:\+?\d[\s().-]*){10,19}(?!\d)~u',
	);
	return (string) preg_replace( $patterns, '【已隐藏】', $text );
}

/** Never render blocks, execute shortcodes or expose raw builder/configuration data. */
function reviewed_text( string $raw, int $limit, bool &$redacted, bool &$truncated, int $part = 0, ?int &$parts = null ): string {
	if ( strlen( $raw ) > 524288 ) {
		$truncated = true;
		return '';
	}
	$text = preg_replace( '~<!--.*?-->|<(script|style|template|pre|code|noscript|form)\b[^>]*>.*?</\1\s*>~is', ' ', $raw );
	if ( null !== $parts ) { $text = \LocalSearchSEO\geo_excerpt_without_navigation( (string) $text ); }
	$text = preg_replace( '~</?[a-z][^>]*>~i', ' ', strip_shortcodes( (string) $text ) );
	$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = trim( (string) preg_replace( '/[\s\p{Z}\p{Cc}]+/u', ' ', $text ) );
	$clean = mask_text( $text );
	if ( $clean !== $text ) { $redacted = true; }
	if ( mb_strlen( $clean, 'UTF-8' ) <= $limit ) { return $clean; }
	$truncated = true;
	if ( null === $parts ) { return mb_substr( $clean, 0, $limit, 'UTF-8' ); }

	// Prefer sentence boundaries for long text. Only return the one segment requested.
	$chunks = array();
	$pattern = '/(?=.{3201}).{2200,3200}(?<=[。！？.!?；])|.{1,3200}/us';
	if ( ! preg_match_all( $pattern, $clean, $chunks ) ) { return ''; }
	$parts = count( $chunks[0] );
	return trim( $chunks[0][ $part ] ?? '' );
}

function analysis_preview( \WP_Post $post, array $config, int $part = 0, bool $batch = false ): array {
	$parts = 1;
	$redacted = false;
	$truncated = false;
	$sample = array(
		'name' => 'auto-draft' === $post->post_status ? '' : reviewed_text( $post->post_title, 180, $redacted, $truncated ),
		'body' => reviewed_text( $post->post_content, BODY_CHARS, $redacted, $truncated, $part, $parts ),
	);
	foreach ( array( 'title' => 200, 'description' => 360, 'focus' => 100 ) as $field => $size ) {
		$sample[ $field ] = reviewed_text( \LocalSearchSEO\meta_value( $post->ID, $field ), $size, $redacted, $truncated );
	}
	$checks = ! $batch && in_array( 'explain', $config['features'], true ) ? local_checks( $post ) : array();
	$candidates = ! $batch && array_intersect( array( 'links', 'overlap' ), $config['features'] )
		? related_candidates( $post, $sample ) : array();
	// Bind the preview to the editor, page, complete saved body, service, model and switches.
	$binding = array( get_current_user_id(), $post->ID, $post->post_status, $post->post_modified_gmt, hash( 'sha256', $post->post_content ), stamp( $config ), $part, $sample, $checks, $candidates );
	$usage = usage_today();
	return array(
		'sample'     => $sample,
		'part'       => $part,
		'parts'      => $parts,
		'checks'     => $checks,
		'candidates' => $candidates,
		'stamp'      => wp_hash( wp_json_encode( $binding ) ),
		'base'       => $config['base'],
		'model'      => $config['model'],
		'limit'      => $config['daily_limit'],
		'remaining'  => max( 0, $config['daily_limit'] - $usage['calls'] ),
		'max_tokens' => $config['output_tokens'] ?? SEO_TOKENS,
		'redacted'   => $redacted,
		'truncated'  => $truncated,
	);
}

/** Reserve quota once, then call the selected service at most once. Cache only encrypted output. */
function analyze( \WP_Post $post, array $input, bool $batch = false ) {
	if ( ! can_analyze( $post ) || ! active_features() ) {
		return new \WP_Error( 'denied', '此页暂不可用 AI，请核对编辑权限、页面状态和 AI 开关。' );
	}
	$config = settings();
	$part = $input['part'] ?? '0';
	if ( ! is_string( $part ) || ! preg_match( '/^(?:0|[1-9][0-9]{0,3})$/D', $part ) ) {
		return new \WP_Error( 'part', '请选择有效的正文段落。' );
	}
	$preview = analysis_preview( $post, $config, (int) $part, $batch );
	if ( $preview['part'] >= $preview['parts'] ) {
		return new \WP_Error( 'stale', '正文分段已变化，请重新读取。' );
	}
	if ( 'preview' === $input['operation'] ) { return $preview; }
	if ( 'run' !== $input['operation'] || 'yes' !== $input['confirmed'] ) {
		return new \WP_Error( 'denied', '请核对本次发送内容并确认。' );
	}
	$requested = explode( ',', $input['features'] );
	$features  = ordered_features( $requested );
	if ( ( $batch && ( ! operator_enabled( 'batch' ) || array_diff( $features, array( 'title', 'description' ) ) ) ) || ! $features || count( $features ) !== count( $requested ) || array_diff( $features, $config['features'] ) ) {
		return new \WP_Error( 'denied', '所选 AI 项目未开启或无效，请刷新页面。' );
	}
	if ( ! hash_equals( $preview['stamp'], $input['stamp'] ) ) {
		return new \WP_Error( 'stale', '页面或 AI 设置已更新，请重新读取本站并核对。' );
	}
	$body = trim( $input['body'] );
	if ( '' === $body || mb_strlen( $body, 'UTF-8' ) > BODY_CHARS || wp_strip_all_tags( $body ) !== $body ) {
		return new \WP_Error( 'sample', '请填写 1 至 3200 字符的纯文本摘录。' );
	}
	$secret = unseal( $config );
	if ( '' === $secret ) { return new \WP_Error( 'key', '无法使用密钥，请到 AI 接入重新保存。' ); }
	$sample = $preview['sample'];
	$sample['body'] = $body;
	foreach ( $sample as $text ) {
		if ( mask_text( $text ) !== $text || false !== strpos( $text, $secret ) ) {
			return new \WP_Error( 'sample', '发送内容中可能含有联系方式、网址或密钥，请移除后重新确认。' );
		}
	}

	// Local rule names leave the site only when the user selects explanation.
	$characters = mb_strlen( implode( '', $sample ), 'UTF-8' );
	if ( in_array( 'explain', $features, true ) ) {
		if ( ! $preview['checks'] ) {
			return new \WP_Error( 'checks', '当前没有可解读的本地问题，请选择其他项目。' );
		}
		$sample['checks'] = $preview['checks'];
		$characters += mb_strlen( implode( '', $sample['checks'] ), 'UTF-8' );
	}
	if ( array_intersect( array( 'links', 'overlap' ), $features ) ) {
		// Use only fresh server-side rows. The browser submits positions, never URLs or candidate text.
		$selected = selected_candidates( $preview['candidates'], $input['refs'] ?? '', in_array( 'links', $features, true ) );
		if ( is_wp_error( $selected ) ) { return $selected; }
		$sample['candidates'] = related_payload( $selected );
		if ( ! valid_related_payload( $sample['candidates'] ) ) {
			return new \WP_Error( 'candidates', '候选页面内容不适合发送，请取消选择或重新读取。' );
		}
		foreach ( $sample['candidates'] as $candidate ) {
			foreach ( array( 'name', 'focus', 'summary' ) as $field ) {
				$text = $candidate[ $field ];
				if ( mask_text( $text ) !== $text || false !== strpos( $text, $secret ) ) {
					return new \WP_Error( 'candidates', '候选页面可能包含敏感资料，请取消勾选后再试。' );
				}
				$characters += mb_strlen( $text, 'UTF-8' );
			}
		}
	}
	$hash = wp_hash( wp_json_encode( array( \LocalSearchSEO\PLUGIN_VERSION, $preview['stamp'], $features, $sample ) ) );
	$cache = 'llq_preview_ai_' . $hash;
	$scope = array( 'provider' => 'analysis-cache', 'base' => $hash );
	$lease = acquire_slot();
	if ( '' === $lease ) {
		return new \WP_Error( 'busy', '本站另有分析正在处理或暂时无法锁定用量，请稍后重试。' );
	}
	try {
		// The preview may have seen a missing counter before another request finished.
		// Recheck cache and quota under the same site lease, even for identical requests.
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( USAGE, 'options' );
		wp_cache_delete( OPTION, 'options' );
		if ( ! hash_equals( stamp( $config ), stamp( settings() ) ) ) {
			return new \WP_Error( 'stale', 'AI 设置已更新，请重新读取。' );
		}
		if ( 'yes' !== $input['force'] ) {
			$value = get_transient( $cache );
			if ( is_string( $value ) && '' !== $value ) {
				$results = json_decode( open_secret( $value, $scope ), true, 8 );
				if ( is_array( $results ) && array_keys( $results ) === $features ) {
					return array( 'cached' => true, 'results' => $results, 'tokens' => 0, 'remaining' => max( 0, $config['daily_limit'] - usage_today()['calls'] ) );
				}
			}
		}
		$usage = reserve_analysis( $config['daily_limit'], $characters );
		if ( is_wp_error( $usage ) ) { return $usage; }
		$reply = suggest( $config, $features, $sample );
		if ( is_wp_error( $reply ) ) {
			$extra = $reply->get_error_data();
			record_tokens( $usage, $extra['tokens'] ?? null );
			return $reply;
		}
		record_tokens( $usage, $reply['tokens'] );
		$cipher = seal( wp_json_encode( $reply['results'] ), $scope );
		if ( $cipher ) { set_transient( $cache, $cipher, 30 * MINUTE_IN_SECONDS ); }
		return $reply + array( 'cached' => false, 'remaining' => $config['daily_limit'] - $usage['calls'] );
	} finally {
		release_slot( $lease );
	}
}

function selected_candidates( array $rows, string $refs, bool $needs_target ) {
	if ( ! preg_match( '/^[1-6](?:,[1-6]){0,5}$/D', $refs ) ) {
		return new \WP_Error( 'candidates', '请先勾选本次允许发送的候选页面。' );
	}
	$chosen = array();
	foreach ( explode( ',', $refs ) as $ref ) {
		$index = (int) $ref - 1;
		if ( ! isset( $rows[ $index ] ) || isset( $chosen[ $index ] ) ) {
			return new \WP_Error( 'candidates', '候选页面已变化或重复，请重新读取。' );
		}
		$chosen[ $index ] = $rows[ $index ];
	}
	if ( $needs_target && ! in_array( false, array_column( $chosen, 'linked' ), true ) ) {
		return new \WP_Error( 'candidates', '请选择至少一个正文尚未链接的页面。' );
	}
	return array_values( $chosen );
}

function seo_ajax(): void {
	$id = filter_var( wp_unslash( $_POST['post_id'] ?? '' ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
	if ( ! $id || 'POST' !== \LocalSearchSEO\request_http_method() || ! current_user_can( 'manage_options' )
		|| ! check_ajax_referer( 'llq_ai_seo_' . $id, 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => '无权限或页面已过期，请刷新后重试。' ), 403 );
	}
	$post = get_post( $id );
	if ( ! $post instanceof \WP_Post || ! can_analyze( $post ) || ! active_features() ) {
		wp_send_json_error( array( 'message' => '当前页面未开放 AI 分析，请核对权限和开关。' ), 403 );
	}
	$input = array();
	foreach ( array( 'operation', 'stamp', 'body', 'features', 'confirmed', 'force', 'part', 'refs' ) as $key ) {
		$pattern = 'body' === $key ? '/^[^\x00-\x08\x0b\x0c\x0e-\x1f\x7f]{0,3200}$/uD' : '/^[a-z0-9,_-]{0,128}$/iD';
		$field = filter_var( wp_unslash( $_POST[ $key ] ?? '' ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => $pattern ) ) );
		if ( ! is_string( $field ) ) {
			wp_send_json_error( array( 'message' => '输入过长或格式有误，请重新核对。' ), 400 );
		}
		$input[ $key ] = 'part' === $key && '' === $field ? '0' : $field;
	}
	if ( 'history' === $input['operation'] ) { wp_send_json_success( history_summary( $post ) ); }
	$reply = analyze( $post, $input );
	if ( is_wp_error( $reply ) ) {
		$status = array( 'stale' => 409, 'denied' => 403, 'limit' => 429, 'busy' => 409 );
		$remaining = max( 0, settings()['daily_limit'] - usage_today()['calls'] );
		wp_send_json_error( array( 'message' => $reply->get_error_message(), 'remaining' => $remaining ), $status[ $reply->get_error_code() ] ?? 400 );
	}
	if ( 'preview' === $input['operation'] ) {
		$reply['reference'] = editor_reference( $post );
	} elseif ( 'run' === $input['operation'] ) {
		$identity = wp_hash( wp_json_encode( array( $input['stamp'], $input['body'], $input['refs'], $reply['results'] ) ) );
		$reply['ticket'] = record_analysis( $id, $identity, (int) $input['part'], $reply );
	}
	wp_send_json_success( $reply );
}
