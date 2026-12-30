<?php
/** Offline transport and settings tests. Extends the connection fixture, which never accesses the network. */
use LocalSearchSEO\AI as AI;

if ( 'cli' !== PHP_SAPI ) { exit; }
require __DIR__ . '/ai-probes.php';
$checks = 0;
$throw = false;
$calls = array();
test_ai( 0 === $defaults['output_tokens'] && 0 === $defaults['image_tokens'], 'new configurations omit both token caps' );
$old = $defaults;
unset( $old['output_tokens'], $old['image_tokens'] );
$options[ AI\OPTION ] = $old;
$legacy = AI\settings();
test_ai( 2000 === $legacy['output_tokens'] && 256 === $legacy['image_tokens'], 'old sites retain both limits' );
test_ai( $old === get_option( AI\OPTION ), 'reading legacy settings is side-effect free' );
foreach ( array( true, false, null, '', '1.2', 1.1, '00', '3e5', '-8', '+1', array(), 2147483648, str_repeat( '9', 30 ) ) as $bad ) {
	test_ai( ! AI\valid_output_tokens( $bad ), 'invalid token value cannot enable provider mode' );
	$options[ AI\OPTION ] = array( 'output_tokens' => $bad, 'image_tokens' => $bad ) + $old;
	test_ai( AI\settings() === $legacy, 'invalid stored limits keep conservative defaults' );
}
foreach ( array( 0, '0', 1, '16', '256', 2000, '64000', 2147483647 ) as $good ) {
	test_ai( AI\valid_output_tokens( $good ), 'valid integer or AJAX integer string' );
}
$options = array();
foreach ( array( 'output_tokens', 'image_tokens' ) as $field ) {
	foreach ( array( array( '1' ), '', '1.2', '0.0', '100e3', '-1', '2147483648' ) as $invalid ) {
		test_ai( 400 === response_status( array( $field => $invalid ) + $save ) && ! $options, 'invalid budget rejected before saving' );
	}
}
if ( function_exists( 'sodium_crypto_secretbox' ) ) {
	$limits = array( 'output_tokens' => '8192', 'image_tokens' => '0' );
	test_ai( 200 === response_status( $limits + $save ), 'save custom text and automatic image via AJAX' );
	$s = AI\settings();
	$public = AI\saved_state( $s );
	test_ai( 8192 === $public['output_tokens'] && 0 === $public['image_tokens'] && ! isset( $public['secret'] ), 'safe round trip' );
	test_ai( 409 === response_status( $save ), 'cannot overwrite a concurrent change' );
	$change = array( 'stamp' => $public['stamp'], 'key' => '' ) + $save;
	test_ai( 200 === response_status( $change ) && AI\settings() === $s, 'older client omitting fields does not reset caps' );
	test_ai( 200 === response_status( array( 'output_tokens' => '0', 'image_tokens' => '1024' ) + $change ), 'independent reverse combination' );
	$switched = AI\settings();
	test_ai( AI\stamp( $switched ) !== AI\stamp( $s ) && $s['secret'] === $switched['secret'], 'stamp invalidated without changing secret' );
	test_ai( $switched['daily_limit'] === $s['daily_limit'] && 0 === $switched['output_tokens'] && 1024 === $switched['image_tokens'], 'unrelated quotas unchanged' );
	test_ai( 200 === response_status( array( 'operation' => 'disable', 'stamp' => AI\stamp( $switched ) ) + $save ), 'disable' );
	test_ai( AI\settings() === array( 'enabled' => false ) + $switched, 'disable retains budgets' );
	test_ai( 200 === response_status( array( 'operation' => 'reset', 'stamp' => AI\stamp( AI\settings() ) ) + $save ) && AI\settings() === $defaults, 'reset returns to provider defaults' );
} else {
	echo "SKIP: Sodium required for save/disable integration\n";
}
test_ai( ! $calls, 'settings changes never contact the provider' );
if ( function_exists( 'curl_init' ) && defined( 'CURLOPT_RESOLVE' ) && defined( 'CURLOPT_HTTP_CONTENT_DECODING' ) ) {
	$messages = array( array( 'role' => 'user', 'content' => 'Fixture' ) );
	$reply = array( 'code' => 200, 'body' => $answer );
	foreach ( array( 'seo' => '007SEOGEO-SEO', 'image' => '007SEOGEO-Alt' ) as $purpose => $agent ) {
		foreach ( array( 0, 16, 256, 2000, 8192, 128000 ) as $budget ) {
			$count = count( $calls );
			$r = AI\api_request( AI\OFFICIAL, $key, 'example-chat', $messages, $budget, $purpose );
			test_ai( ! is_wp_error( $r ) && count( $calls ) === $count + 1, 'one request' );
			$args = $calls[$count][1];
			$body = json_decode( $args['body'], true );
			test_ai( 0 === $budget ? ! array_key_exists( 'max_tokens', $body ) : $budget === $body['max_tokens'], 'wire token parameters' );
			test_ai( $agent === $args['user-agent'] && ( 'seo' === $purpose ? 40 : 25 ) === $args['timeout'], 'role independent of budget' );
			test_ai( $messages === $body['messages'] && false === $body['stream'] && ! array_key_exists( 'max_completion_tokens', $body ), 'no other output cap or input change' );
			test_ai( $args['limit_response_size'] <= 1048577, 'response size is bounded' );
		}
	}
	$before = count( $calls );
	foreach ( array( array( -1, 'seo' ), array( 8192, 'test' ), array( 0, 'unknown' ), array( 256, 'models' ) ) as $pair ) {
		test_ai( rejected( AI\api_request( AI\OFFICIAL, $key, 'example-chat', $messages, $pair[0], $pair[1] ), 'invalid' ), 'bad call rejected' );
	}
	test_ai( $before === count( $calls ), 'no retry or dispatch after rejection' );
}
foreach ( array( 0, 8192 ) as $budget ) {
	foreach ( array( '', 'unfinished' ) as $partial ) {
		$json = json_encode( array( 'choices' => array( array( 'finish_reason' => 'length', 'message' => array( 'content' => $partial ) ) ) ) );
		$r = AI\checked_response( 200, $json, false, 65536, $budget );
		test_ai( rejected( $r, 'incomplete' ) && false !== strpos( $r->message, $budget ? '8192' : '未指定' ), 'truncated result not applied' );
	}
}
echo "Token settings and API: $checks passed\n";
