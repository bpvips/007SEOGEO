<?php
/** Only previously verified, direct responses can supply the local reference panel. */
namespace LocalSearchSEO {
	function resolve_title( $id ) { return 'Preview'; }
	function resolve_description( $id ) { return 'Fallback'; }
	function route_public_post( $id ) { return true; }
	function inspection_title_sample( $id ) { return $GLOBALS['recent']; }
	function review_input_signature( $sample ) { return 'current'; }
}
namespace {
	if ( 'cli' !== PHP_SAPI ) { exit; }
	define( 'ABSPATH', __DIR__ );
	define( 'HOUR_IN_SECONDS', 3600 );
	require dirname( __DIR__ ) . '/local-search-seo/includes/ai-editor.php';
	class WP_Post {
		public $ID = 17, $post_status = 'publish';
	}
	function wp_date( $fmt, $time ) { return gmdate( $fmt, $time ); }
	function get_permalink( $id ) { return 'https://example.invalid/post-' . $id; }
	$count = 0;
	$post = new WP_Post();
	function reference_check( $overrides, $expected = array() ) {
		global $recent, $post, $valid, $count;
		$recent = is_array( $overrides ) ? $overrides + $valid : null;
		$view = LocalSearchSEO\AI\editor_reference( $post );
		if ( array( 'title' => 'Preview', 'description' => 'Fallback' ) !== $view['preview'] ||
			$expected !== $view['public'] || ! $view['status'] ) {
			throw new RuntimeException( 'Unexpected reference for case ' . ( $count + 1 ) );
		}
		++$count;
	}
	$valid = array(
		'id' => 17, 'time' => time(), 'standard' => true, 'status' => '已验证',
		'chain' => array( get_permalink( 17 ) ), 'input_signature' => 'current',
		'fields' => array( 'title' => array( array( 'value' => 'Public' ) ), 'description' => array( array( 'value' => 'Visitor' ) ) ),
	);
	reference_check( null );
	reference_check( array(), array( 'title' => 'Public', 'description' => 'Visitor' ) );
	foreach ( array( 'id' => 18, 'standard' => false, 'time' => time() - 3602, 'status' => '未验证', 'chain' => array( 'other' ), 'needs_recheck' => true, 'input_signature' => 'old' ) as $key => $value ) {
		reference_check( array( $key => $value ) );
	}
	reference_check( array( 'chain' => array( 'other', get_permalink( 17 ) ) ) );
	reference_check( array( 'fields' => array( 'title' => array(), 'description' => array( array( 'value' => '' ) ) ) ), array( 'title' => '未发现标签', 'description' => '标签内容为空' ) );
	reference_check( array( 'fields' => array( 'title' => array( array(), array() ) ) ), array( 'title' => '发现 2 项，请复检重复输出', 'description' => '未取得该字段' ) );
	$post->post_status = 'draft';
	reference_check( array() );
	echo "Public reference: $count passed\n";
}
