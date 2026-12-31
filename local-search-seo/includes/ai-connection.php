<?php
namespace LocalSearchSEO\AI;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/ai-client.php';
require_once __DIR__ . '/ai-view.php';

const OPTION = 'llq_ai_connection';
const DEFAULT_ANALYSIS_LIMIT = 20;
const MAX_ANALYSIS_LIMIT = 500;

function feature_labels(): array {
	return array(
		'title'       => '标题建议',
		'description' => '描述建议',
		'keywords'    => '关键词推荐',
		'intent'      => '搜索意图',
		'diagnosis'   => '内容诊断',
		'explain'     => '问题解读',
		'rewrite'     => '正文改写',
		'summary'     => '原文摘要',
		'links'       => '智能内链',
		'overlap'     => '主题重叠',
	);
}

/** Keep a canonical order for the form, analysis permissions and configuration stamp. */
function ordered_features( array $features ): array {
	return array_values( array_intersect( array_keys( feature_labels() ), array_filter( $features, 'is_string' ) ) );
}

// Independent batch permissions are never forwarded as single-page prompt tasks.
function operator_enabled( string $task ): bool {
	if ( ! current_user_can( 'manage_options' ) || ! secure_admin() || ! in_array( $task, array( 'batch', 'alt' ), true ) ) { return false; }
	$config = settings();
	return $config['enabled'] && $config['secret'] && $config['model'] && in_array( $task, $config['operators'], true );
}

function valid_analysis_limit( $limit ): bool {
	return ( is_string( $limit ) || is_int( $limit ) ) && preg_match( '/^[1-9][0-9]{0,2}$/D', (string) $limit )
		&& (int) $limit <= MAX_ANALYSIS_LIMIT;
}

/** Accept zero only as an explicit instruction to use the provider default. */
function valid_output_tokens( $value ): bool {
	return ( is_string( $value ) || is_int( $value ) )
		&& preg_match( '/^(?:0|[1-9][0-9]{0,9})$/D', (string) $value )
		&& false !== filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0, 'max_range' => MAX_OUTPUT_TOKENS ) ) );
}

/** Keep the browser-to-admin hop protected as well as the remote request. */
function secure_admin(): bool {
	if ( is_ssl() && 'https' === wp_parse_url( admin_url( 'admin-ajax.php' ), PHP_URL_SCHEME ) ) {
		return true;
	}
	return 'local' === wp_get_environment_type()
		&& in_array( wp_parse_url( admin_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true );
}

/** One configuration per site. Never register the credential for REST or settings export. */
function settings(): array {
	$stored = get_option( OPTION, array() );
	// Upgrades keep the old request sizes without writing to the option on read.
	$existing = is_array( $stored ) && ! empty( $stored );
	$config = array_merge(
		array(
			'enabled'     => false,
			'provider'    => 'official',
			'base'        => OFFICIAL,
			'model'       => '',
			'secret'      => '',
			'features'    => array(),
			'operators'   => array(),
			'daily_limit'   => DEFAULT_ANALYSIS_LIMIT,
			'output_tokens' => $existing ? SEO_TOKENS : 0,
			'image_tokens'  => $existing ? IMAGE_TOKENS : 0,
		),
		is_array( $stored ) ? $stored : array()
	);
	$config['features'] = is_array( $config['features'] ) ? ordered_features( $config['features'] ) : array();
	$config['operators'] = is_array( $config['operators'] ) ? array_values( array_intersect( array( 'batch', 'alt' ), array_filter( $config['operators'], 'is_string' ) ) ) : array();
	$config['daily_limit'] = valid_analysis_limit( $config['daily_limit'] ) ? (int) $config['daily_limit'] : DEFAULT_ANALYSIS_LIMIT;
	foreach ( array( 'output_tokens' => SEO_TOKENS, 'image_tokens' => IMAGE_TOKENS ) as $field => $fallback ) {
		$config[ $field ] = valid_output_tokens( $config[ $field ] ) ? (int) $config[ $field ] : $fallback;
	}
	return $config;
}

function stamp( array $config ): string {
	return wp_hash( wp_json_encode( array( get_current_blog_id(), $config ) ) );
}

function valid_key( string $key ): bool {
	return (bool) preg_match( '/^[\x21-\x7e]{1,1024}$/D', $key );
}

/** WP loads sodium_compat if native sodium isn't available. Bind credentials to their destination. */
function storage_key( array $config ): string {
	$info = implode( '|', array( OPTION, get_current_blog_id(), $config['provider'], $config['base'] ) );
	return hash_hkdf( 'sha256', wp_salt( 'auth' ), 32, $info );
}

function seal( string $key, array $config ): string {
	try {
		if ( ! function_exists( 'sodium_crypto_secretbox' ) ) { return ''; }
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return base64_encode( $nonce . sodium_crypto_secretbox( $key, $nonce, storage_key( $config ) ) );
	} catch ( \Throwable $failure ) {
		return '';
	}
}

function open_secret( string $cipher, array $config ): string {
	try {
		if ( ! function_exists( 'sodium_crypto_secretbox_open' ) ) { return ''; }
		$raw = base64_decode( $cipher, true );
		$len = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
		if ( false === $raw || strlen( $raw ) <= $len + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) { return ''; }
		$text = sodium_crypto_secretbox_open( substr( $raw, $len ), substr( $raw, 0, $len ), storage_key( $config ) );
		return is_string( $text ) ? $text : '';
	} catch ( \Throwable $failure ) {
		return '';
	}
}

function unseal( array $config ): string {
	$key = is_string( $config['secret'] ?? null ) ? open_secret( $config['secret'], $config ) : '';
	return valid_key( $key ) ? $key : '';
}

function saved_state( array $config ): array {
	return array(
		'enabled'     => (bool) $config['enabled'],
		'hasKey'      => ! empty( $config['secret'] ),
		'stamp'       => stamp( $config ),
		'base'        => $config['base'],
		'service'     => $config['provider'],
		'model'       => $config['model'],
		'features'    => $config['features'] ?? array(),
		'operators'   => $config['operators'] ?? array(),
		'daily_limit'   => $config['daily_limit'] ?? DEFAULT_ANALYSIS_LIMIT,
		'output_tokens' => $config['output_tokens'] ?? SEO_TOKENS,
		'image_tokens'  => $config['image_tokens'] ?? IMAGE_TOKENS,
	);
}

function persist( array $config ) {
	if ( $config ) {
		update_option( OPTION, $config, false );
	} else {
		delete_option( OPTION );
	}
	$saved = settings();
	if ( $config ? $saved !== $config : false !== get_option( OPTION, false ) ) {
		return new \WP_Error( 'write', '设置未能保存，请刷新后再试。' );
	}
	$message = ! $config ? '已删除本站 AI 密钥和连接配置。' : ( $saved['enabled'] ? '设置已保存。保存不会调用模型。' : '已停用 AI，连接资料和功能选择已保留。' );
	return array( 'message' => $message, 'saved' => saved_state( $saved ) );
}

/** A probe can use the unsaved form, but never persists it or sends page content. */
function process( array $input ) {
	$current = settings();
	if ( ! hash_equals( stamp( $current ), $input['stamp'] ) ) {
		return new \WP_Error( 'stale', '设置已变更，请刷新页面后重新核对。' );
	}
	$op = $input['operation'];
	if ( 'reset' === $op && 'yes' === $input['confirmed'] ) { return persist( array() ); }
	if ( 'disable' === $op && 'yes' === $input['confirmed'] ) {
		$current['enabled'] = false;
		return persist( $current );
	}
	if ( 'yes' !== $input['enabled'] || ! in_array( $op, array( 'save', 'models', 'test' ), true ) ) {
		return new \WP_Error( 'disabled', '请先启用 AI 接入。' );
	}
	$service = $input['provider'];
	if ( ! in_array( $service, array( 'official', 'custom' ), true ) ) {
		return new \WP_Error( 'provider', '请选择服务商。' );
	}
	$base = 'official' === $service ? OFFICIAL : base_url( $input['base'] );
	if ( '' === $base ) {
		return new \WP_Error( 'base', '请使用公网 HTTPS 域名及接口前缀，不带账号、查询参数或片段，仅支持 443 端口。' );
	}
	$model = $input['model'];
	if ( 'models' !== $op && ! valid_model( $model ) ) {
		return new \WP_Error( 'model', '请选择或填写模型 ID，最多 256 字节。' );
	}
	$new = '' !== $input['key'];
	if ( $new ) {
		$key = $input['key'];
	} else {
		if ( $service !== $current['provider'] || $base !== $current['base'] || ! $current['secret'] ) {
			return new \WP_Error( 'key', '请填写此接口的密钥。更改服务商或地址后不能沿用旧密钥。' );
		}
		$key = unseal( $current );
		if ( '' === $key ) {
			return new \WP_Error( 'decrypt', '已存密钥无法解密，请重新填写或清除设置。' );
		}
	}
	if ( ! valid_key( $key ) || false !== strpos( $model, $key ) || false !== strpos( $base, $key ) ) {
		return new \WP_Error( 'key', '请单独填写有效 API 密钥，不含 Bearer 前缀、空格或换行。' );
	}
	if ( 'save' !== $op ) {
		if ( 'yes' !== $input['confirmed'] ) {
			return new \WP_Error( 'consent', '请确认本次请求的目标和内容。' );
		}
		return request( $op, $base, $key, $model );
	}
	// A missing field from a 1.13 client keeps its saved value. An explicit empty list opts out.
	$config = $current;
	if ( array_key_exists( 'features', $input ) ) {
		if ( ! is_string( $input['features'] ) ) {
			return new \WP_Error( 'features', '请核对选择的 AI 功能。' );
		}
		$features = '' === $input['features'] ? array() : explode( ',', $input['features'] );
		$config['features'] = ordered_features( $features );
		if ( count( $features ) !== count( $config['features'] ) ) {
			return new \WP_Error( 'features', '存在未知或重复的 AI 功能，请刷新后重新选择。' );
		}
	}
	if ( array_key_exists( 'operators', $input ) ) {
		if ( ! is_string( $input['operators'] ) || ! in_array( $input['operators'], array( '', 'batch', 'alt', 'batch,alt' ), true ) ) {
			return new \WP_Error( 'operators', '批量功能选择无效，请刷新设置。' );
		}
		$config['operators'] = '' === $input['operators'] ? array() : explode( ',', $input['operators'] );
		if ( in_array( 'batch', $config['operators'], true ) && ! array_intersect( array( 'title', 'description' ), $config['features'] ) ) {
			return new \WP_Error( 'operators', '批量优化至少要开启标题建议或描述建议。' );
		}
	}
	if ( array_key_exists( 'daily_limit', $input ) ) {
		if ( ! valid_analysis_limit( $input['daily_limit'] ) ) {
			return new \WP_Error( 'daily_limit', '每日分析上限须为 1 至 500 的整数。' );
		}
		$config['daily_limit'] = (int) $input['daily_limit'];
	}
	foreach ( array( 'output_tokens' => '文字分析', 'image_tokens' => '图片说明' ) as $field => $label ) {
		if ( ! array_key_exists( $field, $input ) ) { continue; }
		if ( ! valid_output_tokens( $input[ $field ] ) ) {
			return new \WP_Error( 'tokens', sprintf( '%s的输出上限无效。请选择跟随模型，或填写 1 至 %d 的整数。', $label, MAX_OUTPUT_TOKENS ) );
		}
		$config[ $field ] = (int) $input[ $field ];
	}
	$config['enabled']  = true;
	$config['provider'] = $service;
	$config['base']     = $base;
	$config['model']    = $model;
	$config['secret'] = $new ? seal( $key, $config ) : $current['secret'];
	if ( ! $config['secret'] || ! hash_equals( $key, unseal( $config ) ) ) {
		return new \WP_Error( 'encrypt', '当前环境无法安全保存密钥，请检查 Sodium 支持。' );
	}
	return persist( $config );
}

function ajax(): void {
	if ( ! current_user_can( 'manage_options' ) || ! secure_admin() || 'POST' !== \LocalSearchSEO\request_http_method()
		|| ! check_ajax_referer( 'llq_ai_connection', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => '无管理权限或会话已过期，请刷新后重试。' ), 403 );
	}
	$input = array();
	foreach ( array( 'stamp', 'operation', 'enabled', 'confirmed', 'provider', 'base', 'model', 'key', 'features', 'operators', 'daily_limit', 'output_tokens', 'image_tokens' ) as $field ) {
		if ( in_array( $field, array( 'features', 'operators', 'daily_limit', 'output_tokens', 'image_tokens' ), true ) && ! isset( $_POST[ $field ] ) ) { continue; }
		// Reject controls, invalid encoding and arrays. Do not rewrite case-sensitive credentials or IDs.
		$value = filter_var( wp_unslash( $_POST[ $field ] ?? '' ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^[^\x00-\x1f\x7f]{0,1024}$/uD' ) ) );
		if ( ! is_string( $value ) ) {
			wp_send_json_error( array( 'message' => '输入格式无效或过长。' ), 400 );
		}
		$input[ $field ] = trim( $value );
	}
	$result = process( $input );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ), 'stale' === $result->get_error_code() ? 409 : 400 );
	}
	wp_send_json_success( $result );
}
