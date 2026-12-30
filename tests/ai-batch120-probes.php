<?php
/** Run through the existing isolated AI provider fixture. Never call a live provider. */
namespace LocalSearchSEO {
	function bulk_content_eligible( $id ) {
		$p = get_post( $id );
		return $p && 'publish' === $p->post_status && ! $p->post_password && current_user_can( 'edit_post', $id );
	}
	function is_homepage_id( $id ) { return ! empty( $GLOBALS['front'] ); }
	function text_override( $id, $field ) { return meta_value( $id, $field ); }
	function editor_output_route( $id, $field ) { return $GLOBALS['routes'][ $field ] ?? ''; }
	function bulk_effective( $id, $field, $value ) { return $value ?: 'Default'; }
	function bulk_preview_key( $token ) { return 'llq_preview_ai_test_batch_' . $token; }
	function meta_key( $name ) { return '_local_search_seo_' . $name; }
	function seo_title_key( $text ) { return mb_strtolower( trim( $text ) ); }
	function seo_plain_text( $text ) { return trim( strip_tags( $text ) ); }
	function maintenance_url( $name, $args ) { return admin_url() . '?' . http_build_query( $args ); }
}

namespace {
	use LocalSearchSEO\AI as AI;
	if ( 'cli' !== PHP_SAPI ) { exit( 2 ); }
	function get_permalink( $id ) { return 'https://example.invalid/public/' . $id; }
	function get_post_field( $name, $id, $mode ) { return get_post( $id )->$name; }
	require __DIR__ . '/ai-analysis-probes.php';
	require dirname( __DIR__ ) . '/local-search-seo/includes/ai-batch.php';
	$checks = 0;
	$user = 1;
	$routes = $calls = $meta = $cache = array();
	$day = '2026-04-01';
	$admin = $edit = $secure = true;
	$post = new class extends WP_Post { public $post_excerpt = ''; };
	$post->post_content = '<p>How to fold a paper crane</p>';
	$options[ AI\OPTION ] = $config;
	$base = array( 'keys' => array( 'title','description' ), 'fill' => true );
	$plan = array( 'ids' => array( 7 ), 'stage' => 'plan' ) + $base;
	function batch_reject( $data, $why ) {
		probe( is_wp_error( AI\batch_process( $data ) ), $why );
	}
	batch_reject( $plan, 'old settings do not opt in' );
	probe( ! AI\operator_enabled( 'alt' ), 'vision not implicitly enabled' );
	$options[ AI\OPTION ]['operators'] = array( 'batch' );
	probe( ! AI\operator_enabled( 'alt' ), 'batch does not authorize pictures' );
	foreach ( array( 'admin', 'secure' ) as $flag ) {
		$GLOBALS[ $flag ] = false;
		batch_reject( $plan, $flag );
		$GLOBALS[ $flag ] = true;
	}
	foreach ( array( 'ids'=>array( array(), array( 7, 7 ), array( '7' ), array( 0 ), range( 1, 21 ) ),
		'keys'=>array( array( 'intent' ), array( 'title','title' ), array( array() ), array(), array( 'links' ) ),
		'stage'=>array( 'apply', array() ), 'fill'=>array( 'yes', 1 ) ) as $k => $values ) {
		foreach ( $values as $v ) { batch_reject( array( $k => $v ) + $plan, 'invalid ' . $k ); }
	}
	probe( 20 === count( AI\batch_process( array( 'ids' => range( 1, 20 ) ) + $plan )['rows'] ), 'selection ceiling' );
	foreach ( array( 'draft','private','future' ) as $status ) {
		$post->post_status = $status;
		probe( ! empty( AI\batch_process( $plan )['rows'][0]['skip'] ), 'do not send ' . $status );
	}
	$post->post_status = 'publish';
	$post->post_password = 'blocked';
	probe( ! empty( AI\batch_process( $plan )['rows'][0]['skip'] ), 'password' );
	$post->post_password = '';
	$edit = false;
	probe( ! empty( AI\batch_process( $plan )['rows'][0]['skip'] ), 'edit permission' );
	$edit = true;
	$front = true;
	probe( ! empty( AI\batch_process( $plan )['rows'][0]['skip'] ), 'home excluded' );
	$front = false;
	$meta = array( 'title' => 'Written' );
	probe( array( 'description' ) === AI\batch_process( $plan )['rows'][0]['fields'], 'protect existing title' );
	$meta = array();
	$snapshot = AI\batch_process( $plan );
	$page = $snapshot['rows'][0];
	probe( ! isset( $page['source'] ) && ! isset( $page['analysis'] ) && ! isset( $page['sample']['candidates'] ), 'minimal material' );
	$send = array( 'stage' => 'run', 'id' => 7, 'stamp' => $page['stamp'], 'body' => $page['sample']['body'], 'confirmed' => true ) + $base;
	$original = $options[ AI\OPTION ];
	$options[ AI\OPTION ]['output_tokens'] = 0;
	batch_reject( $send, 'previous plan cannot send after cap changes' );
	$auto = AI\batch_process( $plan );
	probe( 0 === $auto['max_tokens'], 'provider default in plan' );
	$options[ AI\OPTION ]['output_tokens'] = 8192;
	$limited = AI\batch_process( $plan );
	probe( 8192 === $limited['max_tokens'] && $limited['rows'][0]['stamp'] !== $auto['rows'][0]['stamp'], 'custom cap bound to plan' );
	$options[ AI\OPTION ] = $original;
	batch_reject( array( 'confirmed' => false ) + $send, 'confirm first' );
	batch_reject( array( 'stamp' => 'stale' ) + $send, 'bad signature' );
	batch_reject( array( 'keys' => array( 'title' ) ) + $send, 'task change' );
	batch_reject( array( 'body' => '<p>HTML</p>' ) + $send, 'plain excerpt only' );
	$routes['title'] = 'Other';
	batch_reject( $send, 'routing changed' );
	$routes = array();
	$user = 5;
	batch_reject( $send, 'not another user' );
	$user = 1;
	$post->post_content .= 'Updated';
	batch_reject( $send, 'changed source' );
	probe( ! $calls && ! AI\usage_today()['calls'], 'preview and errors do not use quota' );
	$post->post_content = '<p>How to fold a paper crane</p>';
	if ( ! function_exists( 'sodium_crypto_secretbox' ) || ! function_exists( 'curl_init' ) ) {
		echo "SKIP: encrypted bulk replies require sodium and cURL\n";
	} else {
		$answer = '{"title":["Paper crane tutorial"],"description":["How to fold a paper crane"]}';
		$response = AI\batch_process( $send );
		probe( is_array( $response ) && ! $response['cached'] && 1 === count( $calls ), 'one request per approved page' );
		$sent = json_decode( $calls[0]['messages'][1]['content'], true );
		probe( ! array_diff( array_keys( $sent ), array( 'name','title','description','focus','body' ) ), 'never send IDs or settings' );
		probe( AI\batch_process( $send )['cached'] && 1 === count( $calls ), 'cache reuse' );
		$choice = array( 'id' => 7, 'stamp' => $page['stamp'], 'receipt' => $response['receipt'], 'values' => array( 'title' => 'Edited heading' ) );
		$adopt = array( 'stage' => 'preview', 'rows' => array( $choice ) ) + $base;
		foreach ( array( array( 'id' => 8 ), array( 'stamp' => 'other' ), array( 'receipt' => 'bad' ),
			array( 'values' => array( 'noindex' => '1' ) ), array( 'values' => array( 'title' => '' ) ),
			array( 'values' => array( 'title' => '<b>Hi</b>' ) ), array( 'values' => array( 'title' => str_repeat( 'T', 101 ) ) ) ) as $bad ) {
			batch_reject( array( 'rows' => array( $bad + $choice ) ) + $adopt, 'invalid or unauthorized edit' );
		}
		batch_reject( array( 'rows' => array( $choice, $choice ) ) + $adopt, 'duplicate page' );
		$meta['title_edit_stamp'] = 'new';
		batch_reject( $adopt, 'intervening human edit' );
		unset( $meta['title_edit_stamp'] );
		$meta['focus'] = 'Paper';
		batch_reject( $adopt, 'changed focus' );
		unset( $meta['focus'] );
		$changes = AI\batch_process( $adopt );
		probe( is_array( $changes ) && isset( $changes['url'] ), 'preview generated' );
		$rows = $cache[ LocalSearchSEO\bulk_preview_key( 'offline' ) ];
		probe( 1 === count( $rows ) && 'Edited heading' === $rows[0]['after'] && 'title' === $rows[0]['field'] && ! $meta, 'only selected fields, no write' );
		$routes['title'] = 'external';
		$external = AI\batch_process( $plan )['rows'][0];
		$review = AI\batch_process( array( 'stamp' => $external['stamp'] ) + $send );
		probe( is_array( $review ) && ! empty( $review['receipt'] ), 'explicit external preview can be reviewed' );
		$choice['stamp'] = $external['stamp'];
		$choice['receipt'] = $review['receipt'];
		batch_reject( array( 'rows' => array( $choice ) ) + $adopt, 'never transfer external responsibility' );
		probe( $review['cached'] && 1 === count( $calls ), 'routing rechecked on cached text, no extra billing' );
		$next = AI\batch_process( array( 'stamp' => $external['stamp'], 'body' => 'Revised input' ) + $send );
		probe( ! is_wp_error( $next ) && ! $next['cached'] && 0 === $next['remaining'], 'distinct approved input consumes the final call' );
		batch_reject( array( 'stamp' => $external['stamp'], 'body' => 'Another excerpt' ) + $send, 'shared daily limit' );
		probe( 2 === count( $calls ) && 2 === AI\usage_today()['calls'] && ! $meta, 'no silent retry, no write' );
	}
	define( 'ARRAY_A', 'ARRAY_A' );
	$wpdb = new class {
		public $posts = 'posts', $postmeta = 'postmeta', $last_error = '', $failure = '', $focus = array();
		function prepare( $sql, ...$values ) { return $sql; }
		function get_row( $sql, $mode ) {
			$this->last_error = 'source' === $this->failure ? 'database error' : '';
			return $this->last_error ? null : (array) $GLOBALS['post'];
		}
		function get_col( $sql ) {
			$this->last_error = 'focus' === $this->failure ? 'database error' : '';
			return $this->focus;
		}
	};
	$routes = array();
	$locked = array( 'field'=>'title', 'ai_source'=>AI\batch_source_signature( (array) $post ), 'ai_focus'=>wp_hash( '' ) );
	foreach ( array( false, true ) as $sqlite ) {
		$wpdb->failure = '';
		probe( AI\batch_source_current( 7, $locked, $sqlite ), 'unchanged snapshot can be applied' );
		$wpdb->focus = array( 'new focus' );
		probe( ! AI\batch_source_current( 7, $locked, $sqlite ), 'changed focus after preview' );
		$wpdb->focus = array();
		$post->post_content .= '!';
		probe( ! AI\batch_source_current( 7, $locked, $sqlite ), 'changed content after preview' );
		$post->post_content = substr( $post->post_content, 0, -1 );
		foreach ( array( 'source', 'focus' ) as $failure ) {
			$wpdb->failure = $failure;
			$aborted = false;
			try { AI\batch_source_current( 7, $locked, $sqlite ); } catch ( \RuntimeException $e ) { $aborted = true; }
			probe( $aborted, 'DB read failure must abort the entire transaction' );
		}
	}
	echo "Bulk AI: $checks passed\n";
}
