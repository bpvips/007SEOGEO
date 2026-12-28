<?php
/** Offline POST regressions. Use the real entry points and confirmation logic, without a database or network. */
namespace LocalSearchSEO {
	const EDITOR_CHECK_LIMIT = 524288;
	function audit_content_types() { return array( 'post' ); }
	function bulk_eligible( $id ) { return 17 === $id && $GLOBALS['edit']; }
	function entity_text( $html ) { return strip_tags( $html ); }
	function entity_types() { return array( 'article' => array( 'schema' => 'Article' ) ); }
	function share_render_probe( $id ) {
		++$GLOBALS['probes'];
		$tags = array();
		foreach ( get_option( 'llq_site_tags', array() ) as $name => $value ) {
			$tags[ $name ] = array( array( 'value' => $value, 'own' => true ) );
		}
		return $GLOBALS['verified'] ? array( 'site_tags' => $tags ) : array();
	}
}

namespace {
	if ( 'cli' !== PHP_SAPI ) { exit; }
	define( 'ABSPATH', __DIR__ );
	define( 'MINUTE_IN_SECONDS', 60 );
	define( 'HOUR_IN_SECONDS', 3600 );
	$inc = __DIR__ . '/../local-search-seo/includes/';
	foreach ( array( 'request', 'confirm', 'maintenance-admin', 'editor-links', 'schema-rules', 'site-tags', 'team-report' ) as $name ) {
		require_once $inc . $name . '.php';
	}

	class Response extends RuntimeException {
		public $data;
		public function __construct( $status, $data = null ) {
			parent::__construct( 'HTTP ' . $status, $status );
			$this->data = $data;
		}
	}
	function wp_die( $text, $title = '', $args = array() ) { throw new Response( $args['response'] ?? 500 ); }
	function wp_send_json_error( $data, $status ) { throw new Response( $status, $data ); }
	function wp_send_json_success( $data ) { throw new Response( 200, $data ); }
	function wp_safe_redirect( $url, $status ) { throw new Response( $status, $url ); }
	function add_query_arg( $key, $value, $url ) { return $url . '&' . $key . '=' . $value; }
	function admin_url( $path ) { return '/wp-admin/' . $path; }
	function current_user_can( $cap ) { return 'manage_options' === $cap && $GLOBALS['admin']; }
	function get_current_user_id() { return 9; }
	function get_current_blog_id() { return 1; }
	function wp_get_session_token() { return 'fixture'; }
	function wp_hash( $s ) { return hash( 'sha256', $s ); }
	function wp_create_nonce( $action ) { return 'nonce-' . $action; }
	function check_admin_referer( $action, $key ) {
		if ( ( $_POST[ $key ] ?? null ) !== wp_create_nonce( $action ) ) { throw new Response( 403 ); }
	}
	function check_ajax_referer( $action, $key ) { check_admin_referer( $action, $key ); }
	function wp_generate_uuid4() { return sprintf( '00000000-0000-4000-8000-%012d', ++$GLOBALS['sequence'] ); }
	function wp_is_uuid( $s ) { return preg_match( '/^00000000-0000-4000-8000-\d{12}$/D', $s ); }
	function wp_unslash( $input ) { return $input; }
	function sanitize_key( $key ) { return strtolower( $key ); }
	function esc_html( $s ) { return $s; }
	function absint( $n ) { return abs( (int) $n ); }
	function wp_roles() {
		return (object) array( 'roles' => array( 'editor' => array( 'name' => 'Editor', 'capabilities' => array( 'edit_posts' => true ) ) ) );
	}
	function translate_user_role( $label ) { return $label; }
	function get_option( $name, $default = false ) { return $GLOBALS['options'][ $name ] ?? $default; }
	function update_option( $name, $value, $autoload ) {
		$GLOBALS['options'][ $name ] = $value;
		return true;
	}
	function get_transient( $key ) { return $GLOBALS['cache'][ $key ] ?? false; }
	function set_transient( $key, $value, $ttl ) { $GLOBALS['cache'][ $key ] = $value; return true; }
	function delete_transient( $key ) { unset( $GLOBALS['cache'][ $key ] ); return true; }
	function get_post_type( $id ) { return 'post'; }
	function get_post_field( $field, $id, $context ) { return '<p>Saved text</p>'; }
	function get_posts( $args ) { return array( 17 ); }

	$checks = $probes = $sequence = 0;
	$admin = $edit = $verified = true;
	$options = $cache = array();
	$failures = array();
	function verify( $passed, $name ) {
		++$GLOBALS['checks'];
		if ( ! $passed ) { $GLOBALS['failures'][] = $name; }
	}
	function submit( $name, $fields, $expected, $method = 'POST' ) {
		$_SERVER['REQUEST_METHOD'] = $method;
		$_POST = $fields;
		try {
			call_user_func( 'LocalSearchSEO\\' . $name );
			throw new RuntimeException( $name . ' returned without a response' );
		} catch ( Response $response ) {
			verify( $expected === $response->getCode(), "$name $method expected $expected, got " . $response->getCode() );
			return $response->data;
		}
	}
	$links = array( 'id' => '17', 'nonce' => wp_create_nonce( 'llq_matches_17' ) );
	$rules = array(
		'_llq_policy_nonce' => wp_create_nonce( 'llq_schema_policy' ), 'operation' => 'preview',
		'stamp' => wp_hash( serialize( array( array(), 1, 9 ) ) ), 'type' => 'post', 'kind' => 'article', 'except' => '2, 3',
	);
	$tags = array(
		'_llq_site_nonce' => wp_create_nonce( 'llq_site_tags' ), 'intent' => 'test',
		'stamp' => wp_hash( serialize( array( array(), 0 ) ) ),
	);
	$roles = array( '_llq_team_nonce' => wp_create_nonce( 'llq_team' ), 'stamp' => wp_hash( serialize( array() ) ), 'roles' => array( 'editor' ) );
	$handlers = array( 'editor_link_matches' => $links, 'schema_policy_submit' => $rules, 'site_tag_submit' => $tags, 'save_team_options' => $roles );
	foreach ( $handlers as $handler => $fields ) {
		try {
			submit( $handler, array(), 403 ); // Missing nonce must reach the nonce check, never an undefined function.
			submit( $handler, $fields, 'editor_link_matches' === $handler ? 405 : 403, 'GET' );
			$admin = $edit = false;
			submit( $handler, $fields, 403 );
		} catch ( Throwable $error ) {
			$failures[] = $handler . ': ' . $error->getMessage();
		} finally {
			$admin = $edit = true;
		}
	}
	if ( $failures ) { throw new RuntimeException( implode( "\n", $failures ) ); }
	verify( ! $options && ! $cache && ! $probes, 'preflight rejects without side effects' );
	foreach ( array_slice( $handlers, 1 ) as $handler => $fields ) {
		submit( $handler, array( 'stamp' => 'outdated' ) + $fields, 409 );
	}

	$result = submit( 'editor_link_matches', $links, 200 );
	verify( array() === $result['items'] && wp_create_nonce( 'llq_maintenance_link_preview' ) === $result['ticket'], 'admin link suggestions' );
	$admin = false;
	$result = submit( 'editor_link_matches', $links, 200 );
	verify( '' === $result['ticket'] && '' === $result['endpoint'], 'editor has no admin action' );
	$admin = true;

	submit( 'schema_policy_submit', array( 'kind' => 'unknown' ) + $rules, 400 );
	submit( 'schema_policy_submit', $rules, 303 );
	$pending = get_transient( 'llq_preview_policies_9' );
	verify( ! $options && array( 2, 3 ) === $pending['item']['exclude'], 'schema preview is read only' );
	$confirm = array( 'operation' => 'confirm', 'key' => $pending['key'] ) + $rules;
	submit( 'schema_policy_submit', array( 'key' => 'wrong' ) + $confirm, 409 );
	submit( 'schema_policy_submit', $confirm, 303 );
	verify( 'article' === $options['llq_schema_policies']['post::0']['kind'], 'confirmed template' );
	submit( 'schema_policy_submit', $confirm, 409 );

	submit( 'site_tag_submit', $tags, 303 );
	verify( 1 === $probes && ! get_option( 'llq_site_tags' ), 'inspection does not publish a tag' );
	$values = array_fill_keys( array_keys( LocalSearchSEO\site_tag_names() ), '' );
	$values['google-site-verification'] = 'test-value';
	$save = array( 'intent' => 'save', 'tags' => $values ) + $tags;
	$token = submit( 'site_tag_submit', array( '_llq_prepare' => '1' ) + $save, 200 );
	verify( 1 === $probes && ! get_option( 'llq_site_tags' ), 'tag confirmation pending' );
	$verified = false;
	submit( 'site_tag_submit', array( '_llq_approved' => $token['token'] ) + $save, 409 );
	verify( 2 === $probes && ! get_option( 'llq_site_tags' ), 'no tag without a verified response' );
	$verified = true;
	$token = submit( 'site_tag_submit', array( '_llq_prepare' => '1' ) + $save, 200 );
	submit( 'site_tag_submit', array( '_llq_approved' => $token['token'] ) + $save, 303 );
	verify( array( 'google-site-verification' => 'test-value' ) === get_option( 'llq_site_tags' ) && 4 === $probes, 'tag save and recheck' );

	// Invalid entries must not be silently filtered to an empty selection (which clears every viewer).
	foreach ( array( 'editor', array( 'bad role' ), array( 'editor', 'invalid role' ), array( array( 'editor' ) ) ) as $invalid ) {
		submit( 'save_team_options', array( '_llq_prepare' => '1', 'roles' => $invalid ) + $roles, 409 );
	}
	submit( 'save_team_options', array( 'roles' => array( 'administrator' ) ) + $roles, 409 );
	$token = submit( 'save_team_options', array( '_llq_prepare' => '1' ) + $roles, 200 );
	verify( ! get_option( 'llq_report_roles' ), 'role confirmation pending' );
	$approved = array( '_llq_approved' => $token['token'] );
	submit( 'save_team_options', $approved + array( 'roles' => array() ) + $roles, 409 );
	submit( 'save_team_options', $approved + $roles, 303 );
	verify( array( 'editor' ) === get_option( 'llq_report_roles' ), 'confirmed role' );
	submit( 'save_team_options', $approved + $roles, 409 );

	$clear = array( '_llq_team_nonce' => $roles['_llq_team_nonce'], 'stamp' => wp_hash( serialize( array( 'editor' ) ) ) );
	$token = submit( 'save_team_options', array( '_llq_prepare' => '1' ) + $clear, 200 );
	submit( 'save_team_options', array( '_llq_approved' => $token['token'] ) + $clear, 303 );
	verify( array() === get_option( 'llq_report_roles' ), 'confirmed empty selection still clears viewers' );

	if ( $failures ) { throw new RuntimeException( implode( "\n", $failures ) ); }
	echo "Admin submission probes: $checks passed\n";
}
