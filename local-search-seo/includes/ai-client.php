<?php
namespace LocalSearchSEO\AI;

defined( 'ABSPATH' ) || exit;

const OFFICIAL = 'https://newapi.bpvips.com/v1';
const TEST_MESSAGE = 'Reply with OK.';
const TEST_TOKENS = 16;
const MODEL_LIMIT = 1000;

require_once __DIR__ . '/ai-seo-model.php';

/** A bare origin means /v1. Preserve explicit compatible API prefixes. */
function base_url( string $value ): string {
	if ( strlen( $value ) > 512 || ! preg_match( '~^https://([a-z0-9.-]+)(?::443)?((?:/[a-z0-9._-]+)*/?)$~iD', $value, $parts ) ) {
		return '';
	}
	$host = strtolower( $parts[1] );
	if ( ! filter_var( $host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME )
		|| ! preg_match( '/\.[a-z][a-z0-9-]+$/D', $host )
		|| preg_match( '/\.(?:localhost|local|internal|home|lan)$/D', $host )
		|| array_intersect( array( '.', '..' ), explode( '/', $parts[2] ) ) ) {
		return '';
	}
	$prefix = preg_replace( '~/(?:chat/completions|models)$~D', '', rtrim( $parts[2], '/' ) );
	return 'https://' . $host . ( '' === $prefix ? '/v1' : $prefix );
}

function valid_model( string $id ): bool {
	return strlen( $id ) <= 256 && '' !== $id && trim( $id ) === $id
		&& (bool) preg_match( '~^[\p{L}\p{N}\p{M} ._:/@+()\[\],#=-]+$~uD', $id );
}

/** The settings screen may list models or send the fixed connection probe only. */
function request( string $operation, string $base, string $key, string $model ) {
	$list = 'models' === $operation;
	if ( ! $list && 'test' !== $operation ) {
		return new \WP_Error( 'invalid', '请检查接口、密钥和模型 ID。' );
	}
	$messages = $list ? array() : array( array( 'role' => 'user', 'content' => TEST_MESSAGE ) );
	$reply    = api_request( $base, $key, $model, $messages, TEST_TOKENS );
	return is_wp_error( $reply ) ? $reply : parse_response( $reply['code'], $reply['body'], $list, $key, $reply['limit'] );
}

/** One explicit action, one request. Empty messages select GET /models. */
function api_request( string $base, string $key, string $model, array $messages, int $tokens ) {
	$list = ! $messages;
	if ( '' === $base || base_url( $base ) !== $base || ! valid_key( $key )
		|| ( ! $list && ( ! valid_model( $model ) || $tokens < 1 || $tokens > SEO_TOKENS ) ) ) {
		return new \WP_Error( 'invalid', '请检查接口、密钥和模型 ID。' );
	}
	if ( ! function_exists( 'curl_init' ) || ! defined( 'CURLOPT_RESOLVE' ) || ! defined( 'CURLOPT_HTTP_CONTENT_DECODING' ) ) {
		return new \WP_Error( 'transport', '请在服务器启用支持安全连接的 PHP cURL。' );
	}
	$url   = $base . ( $list ? '/models' : '/chat/completions' );
	$limit = $list ? 1048576 : 65536;
	$marker = wp_generate_uuid4();
	$proxy_blocked = false;
	$args  = array(
		'method'              => $list ? 'GET' : 'POST',
		'user-agent'          => $tokens === SEO_TOKENS ? '007SEOGEO-SEO' : ( $tokens === TEST_TOKENS ? '007SEOGEO-Connection-Test' : '007SEOGEO-Alt' ),
		'headers'             => array( 'Accept' => 'application/json', 'Accept-Encoding' => 'identity', 'X-LLQ-Request' => $marker ),
		'cookies'             => array(),
		'redirection'         => 0,
		'sslverify'           => true,
		'timeout'             => $list ? 12 : ( $tokens === SEO_TOKENS ? 40 : 25 ),
		'limit_response_size' => $limit + 1,
		'llq_ai_request'      => true,
	);
	if ( ! $list ) {
		$args['headers']['Content-Type'] = 'application/json';
		$args['body'] = wp_json_encode( array(
			'model'      => $model,
			'messages'   => $messages,
			'max_tokens' => $tokens,
			'stream'     => false,
		) );
		if ( false === $args['body'] ) {
			return new \WP_Error( 'invalid', '请求编码失败，请检查输入内容。' );
		}
	}
	// Use the WP transport. Pin only the validated public address on this request.
	$transport = static function ( &$address, &$headers, &$data, &$type, &$options ) use ( $url, $marker, $key, &$proxy_blocked ) {
		if ( ( $headers['X-LLQ-Request'] ?? null ) !== $marker ) { return; }
		unset( $headers['X-LLQ-Request'] );
		if ( $address !== $url ) {
			throw new \WpOrg\Requests\Exception( 'Unexpected destination', 'llq_ai_destination' );
		}
		// A forward proxy can resolve the destination itself. Do not override the site's policy.
		if ( ! empty( $options['proxy'] ) || getenv( 'HTTPS_PROXY' ) || getenv( 'https_proxy' ) || getenv( 'ALL_PROXY' ) || getenv( 'all_proxy' ) ) {
			$proxy_blocked = true;
			throw new \WpOrg\Requests\Exception( 'Proxy not supported', 'llq_ai_proxy' );
		}
		// Attach credentials here, keeping them out of the WP HTTP arguments sent to http_api_debug.
		$headers['Authorization'] = 'Bearer ' . $key;
		$options['transport']        = \WpOrg\Requests\Transport\Curl::class;
		$options['follow_redirects'] = false;
		$options['verifyname']       = true;
		if ( empty( $options['verify'] ) ) { $options['verify'] = true; }
	};
	$pin = static function ( $handle, $params, $address ) use ( $url ) {
		if ( empty( $params['llq_ai_request'] ) ) { return; }
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		$ips  = gethostbynamel( $host );
		if ( $url !== $address || ! $ips || array_filter( $ips, 'LocalSearchSEO\sitemap_public_ip' ) !== $ips ) {
			throw new \WpOrg\Requests\Exception( 'Destination unavailable', 'llq_ai_destination' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt_array -- Bind the WP HTTP transport to the vetted IP. No separate request.
		if ( ! curl_setopt_array( $handle, array(
			CURLOPT_RESOLVE               => array( $host . ':443:' . $ips[0] ),
			CURLOPT_FOLLOWLOCATION        => false,
			CURLOPT_HTTP_CONTENT_DECODING => false,
			CURLOPT_SSL_VERIFYPEER        => true,
			CURLOPT_SSL_VERIFYHOST        => 2,
		) ) ) {
			throw new \WpOrg\Requests\Exception( 'Transport unavailable', 'llq_ai_pin' );
		}
	};
	$encoding = static function ( &$raw, $address ) use ( $url ) {
		if ( $url === $address && preg_match( '/^Content-Encoding[ \t]*:/mi', $raw ) ) {
			throw new \WpOrg\Requests\Exception( 'Expected uncompressed JSON', 'llq_ai_encoding' );
		}
	};
	add_action( 'requests-requests.before_request', $transport, PHP_INT_MAX, 5 );
	add_action( 'http_api_curl', $pin, PHP_INT_MAX, 3 );
	add_action( 'requests-requests.before_parse', $encoding, PHP_INT_MAX, 2 );
	try {
		$response = wp_safe_remote_request( $url, $args );
	} catch ( \Throwable $error ) {
		$response = new \WP_Error( 'transport' );
	} finally {
		remove_action( 'requests-requests.before_request', $transport, PHP_INT_MAX );
		remove_action( 'http_api_curl', $pin, PHP_INT_MAX );
		remove_action( 'requests-requests.before_parse', $encoding, PHP_INT_MAX );
	}
	if ( $proxy_blocked ) {
		return new \WP_Error( 'proxy', '此请求使用了出站代理，无法固定服务地址。请联系服务器管理员核对连接策略。' );
	}
	if ( is_wp_error( $response ) ) {
		return new \WP_Error( 'transport', '无法连接。请检查公网地址、HTTPS 证书、服务器出站限制及超时。接口需支持未压缩响应。' );
	}
	return array(
		'code'  => (int) wp_remote_retrieve_response_code( $response ),
		'body'  => wp_remote_retrieve_body( $response ),
		'limit' => $limit,
	);
}

/** Internal envelope. The provider's raw JSON or error body must not reach the UI. */
function checked_response( int $code, string $body, bool $list, int $limit ) {
	if ( 200 !== $code ) {
		$reasons = array(
			400 => '请核对模型 ID 和接口是否支持本次请求参数。',
			401 => '密钥无效或已失效，请重新填写。',
			402 => '请核对服务账户的可用额度。',
			403 => '访问被拒绝，请检查密钥权限或服务访问策略。',
			404 => $list ? '接口不提供模型列表时，可手填模型 ID 后测试。' : '请检查模型 ID 和聊天接口地址。',
			429 => '请求受限，请检查额度或稍后再试。',
		);
		$tip = $code >= 300 && $code < 400 ? '为保护密钥，未跟随跳转。请直接填写最终接口地址。' : ( $reasons[ $code ] ?? '请核对接口地址与服务状态。' );
		return new \WP_Error( 'response', 'HTTP ' . $code . ' · ' . $tip );
	}
	if ( strlen( $body ) > $limit ) {
		return new \WP_Error( 'size', $list ? '模型列表过大，请手填模型 ID。' : '接口响应过大，未能验证。' );
	}
	$json = json_decode( $body, true, 16 );
	if ( ! is_array( $json ) || ! empty( $json['error'] ) || ( isset( $json['success'] ) && false === $json['success'] ) ) {
		return new \WP_Error( 'format', '未收到有效的接口结果，请确认服务兼容 OpenAI 格式。' );
	}
	if ( ! $list ) {
		$text = $json['choices'][0]['message']['content'] ?? null;
		if ( ! is_string( $text ) || '' === trim( $text ) || ( isset( $json['choices'][0]['message']['role'] ) && 'assistant' !== $json['choices'][0]['message']['role'] ) ) {
			return new \WP_Error( 'empty', '没有收到可验证的文本，请核对模型是否支持聊天及当前输出上限。本次可能计费。', array( 'tokens' => reported_tokens( $json ) ) );
		}
	}
	return $json;
}

/** Only safe model identifiers or a fixed status may reach the administrator. */
function parse_response( int $code, string $body, bool $list, string $key, int $limit ) {
	$json = checked_response( $code, $body, $list, $limit );
	if ( is_wp_error( $json ) ) { return $json; }
	if ( ! $list ) {
		return array( 'message' => '连接成功，聊天接口已返回文本。' );
	}
	$ids = array();
	$more = false;
	foreach ( is_array( $json['data'] ?? null ) ? $json['data'] : array() as $row ) {
		$id = $row['id'] ?? null;
		if ( ! is_string( $id ) || ! valid_model( $id ) || false !== strpos( $id, $key ) || isset( $ids[ $id ] ) ) { continue; }
		if ( count( $ids ) >= MODEL_LIMIT ) { $more = true; break; }
		$ids[ $id ] = $id;
	}
	if ( ! $ids ) {
		return new \WP_Error( 'empty', '未读取到可用模型，请检查权限或直接填写模型 ID。' );
	}
	return array(
		'models'  => array_values( $ids ),
		'message' => $more ? '仅显示前 1000 个模型，其余可手填。' : sprintf( '已读取 %d 个模型，请选择或手填。', count( $ids ) ),
	);
}
