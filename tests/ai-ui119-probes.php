<?php
/** Standalone rendering probes. No real posts, saved secrets or HTTP transport. */
namespace LocalSearchSEO {
	function audit_content_types() { return array( 'post', 'page', 'catalog_item' ); }
	function editor_output_route( $id, $key ) { return 'title' === $key ? 'external' : ''; }
	function ui_icon( $name ) { return ''; }
	function ui_icon_elements() { return array(); }
}

namespace {
	use LocalSearchSEO\AI as AI;
	if ( PHP_SAPI !== 'cli' ) { exit( 2 ); }
	define( 'ABSPATH', __DIR__ );
	require_once dirname( __DIR__ ) . '/local-search-seo/includes/ai-connection.php';
	require_once dirname( __DIR__ ) . '/local-search-seo/includes/ai-analysis.php';

	class WP_Post {
		public $ID = 11, $post_type = 'post', $post_status = 'publish', $post_password = '';
		public $post_content = 'private fixture body';
	}
	function current_user_can( $cap, $id = 0 ) {
		return 'manage_options' === $cap ? $GLOBALS['manager'] : ( 'edit_post' === $cap && 11 === $id && $GLOBALS['editor'] );
	}
	function is_ssl() { return $GLOBALS['https']; }
	function wp_get_environment_type() { return 'production'; }
	function wp_parse_url( $url, $part ) { return parse_url( $url, $part ); }
	function admin_url( $path = '' ) { return $GLOBALS['scheme'] . '://example.invalid/wp-admin/' . $path; }
	function get_edit_post_link( $id, $mode ) { return admin_url( 'post.php?post=' . $id ); }
	function add_query_arg( $key, $value, $url ) { return $url . '&' . $key . '=' . $value; }
	function get_option( $key, $default = false ) { return AI\OPTION === $key ? $GLOBALS['config'] : $default; }
	function wp_create_nonce( $name ) { return 'fixture-nonce'; }
	function wp_json_encode( $value ) { return json_encode( $value ); }
	function get_current_blog_id() { return 1; }
	function wp_hash( $text ) { return hash( 'sha256', $text ); }
	function esc_html( $s ) { return htmlspecialchars( $s, ENT_QUOTES, 'UTF-8' ); }
	function esc_html_e( $s, $domain ) { echo esc_html( $s ); }
	function esc_url( $s ) { return esc_html( $s ); }
	function esc_attr( $s ) { return esc_html( $s ); }
	function wp_kses( $s, $allowed ) { return $s; }
	function checked( $value, $expected = true ) { if ( $value === $expected ) { echo 'checked="checked"'; } }

	// A caught exception (for example in unseal) must not disguise a forbidden side effect.
	function unexpected_ui_work( $name ) {
		$GLOBALS['unexpected'][] = $name;
		throw new RuntimeException( $name );
	}
	function wp_salt() { unexpected_ui_work( 'credential lookup' ); }
	function wp_safe_remote_request() { unexpected_ui_work( 'remote request' ); }
	function wp_remote_request() { unexpected_ui_work( 'remote request' ); }
	function wp_safe_remote_get() { unexpected_ui_work( 'remote request' ); }
	function update_option() { unexpected_ui_work( 'configuration write' ); }
	function delete_option() { unexpected_ui_work( 'configuration deletion' ); }
	function wp_enqueue_script() { unexpected_ui_work( 'inactive AI script' ); }
	function wp_enqueue_style() { unexpected_ui_work( 'inactive AI style' ); }
	function ui_expect( $ok, $message ) {
		if ( ! $ok ) { throw new RuntimeException( $message ); }
		++$GLOBALS['checks'];
	}
	function ui_hint( $post ) {
		ob_start();
		AI\render_setup_hint( $post );
		return trim( ob_get_clean() );
	}
	function ui_tools( $post, $mode = 'editor' ) {
		ob_start();
		AI\render_tools( $post, $mode );
		return trim( ob_get_clean() );
	}

	$checks = 0;
	$unexpected = array();
	$manager = $editor = $https = true;
	$scheme = 'https';
	$post = new WP_Post();
	$config = array();
	$groups = AI\feature_groups();
	ui_expect( array( '搜索展示', '内容优化', '页面关联' ) === array_keys( $groups ), 'operator group names' );
	ui_expect( array_keys( AI\feature_labels() ) === array_merge( ...array_values( $groups ) ), 'all feature keys exactly once, in canonical order' );
	ui_expect( '' === ui_hint( $post ) && '' === ui_tools( $post ), 'new install stays quiet' );
	$config = array(
		'enabled' => true, 'secret' => base64_encode( str_repeat( 'fixture', 9 ) ),
		'model' => 'offline-model', 'features' => array(),
	);
	$hint = ui_hint( $post );
	ui_expect( false !== strpos( $hint, admin_url( 'admin.php?page=local-search-seo-settings#llq-ai' ) ), 'zero-feature setup goes to AI settings' );
	ui_expect( false === strpos( $hint, 'fixture-nonce' ) && false === strpos( $hint, $config['secret'] ) && false === strpos( $hint, $config['model'] ), 'no operational or connection data in setup link' );
	ui_expect( empty( AI\active_features() ) && '' === ui_tools( $post ), 'zero features cannot launch an analysis' );
	AI\enqueue_tools();
	foreach ( array( 'page', 'catalog_item' ) as $type ) {
		$other = clone $post;
		$other->post_type = $type;
		ui_expect( $hint === ui_hint( $other ), 'same guidance for ' . $type );
	}
	foreach ( array( 'manager', 'editor', 'https', 'scheme', 'disabled', 'password', 'private', 'trash', 'template', 'other-id' ) as $case ) {
		$other = clone $post;
		$manager = 'manager' !== $case;
		$editor = 'editor' !== $case;
		$https = 'https' !== $case;
		$scheme = 'scheme' === $case ? 'http' : 'https';
		$config['enabled'] = 'disabled' !== $case;
		if ( 'password' === $case ) { $other->post_password = 'protected'; }
		if ( 'template' === $case ) { $other->post_type = 'wp_template'; }
		if ( 'other-id' === $case ) { $other->ID = 12; }
		if ( in_array( $case, array( 'trash', 'private' ), true ) ) { $other->post_status = $case; }
		$config['features'] = array();
		ui_expect( '' === ui_hint( $other ), 'setup hidden: ' . $case );
		$config['features'] = array( 'title' );
		ui_expect( '' === ui_tools( $other ), 'analysis hidden: ' . $case );
	}
	$manager = $editor = $https = $config['enabled'] = true;
	$scheme = 'https';
	$config['features'] = array( 'overlap', 'title', 'rewrite' );
	ui_expect( '' === ui_hint( $post ), 'no setup prompt when tools are active' );
	foreach ( array( 'editor', 'builder', 'audit' ) as $mode ) {
		$html = ui_tools( $post, $mode );
		preg_match_all( '/data-ai-feature="([^"]+)"/', $html, $matches );
		ui_expect( array( 'title', 'rewrite', 'overlap' ) === $matches[1], 'only enabled tasks in ' . $mode );
		ui_expect( false !== strpos( $html, 'data-llq-ai-tools="' . $mode . '"' ), 'launcher mode: ' . $mode );
		ui_expect( false === strpos( $html, $config['secret'] ) && false === strpos( $html, $post->post_content ), 'no secret or body on page load' );
		ui_expect( false !== strpos( $html, 'data-ai-delegated="title"' ) && false !== strpos( $html, '#llq-output-owner' ), 'read-only routing guidance: ' . $mode );
		ui_expect( false === strpos( $html, '<form' ) && false === strpos( $html, ' name="' ), 'no AI fields in normal editor submissions' );
	}
	$view = AI\saved_state( AI\settings() );
	ui_expect( $view['hasKey'] && ! array_key_exists( 'secret', $view ) && false === strpos( wp_json_encode( $view ), $config['secret'] ), 'saved state exposes presence only' );
	ui_expect( ! $unexpected, 'no HTTP, credential access, writes or inactive assets' );
	echo "AI operator UI: $checks passed\n";
}
