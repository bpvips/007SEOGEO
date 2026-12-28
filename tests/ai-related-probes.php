<?php
/** Offline related-page checks. No HTTP, database or live credentials. */
namespace LocalSearchSEO {
	function audit_content_types() { return array( 'post', 'page' ); }
	function bulk_eligible( $id ) {
		$p = get_post( $id );
		return 'publish' === $p->post_status && ! $p->post_password && current_user_can( 'edit_post', $id );
	}
	function route_destination( $id ) { return canonical_input( get_permalink( $id ) ); }
	function inspection_scope( $url ) { return false === strpos( $url, 'wp-admin' ); }
	function public_link_history() { return $GLOBALS['observations']; }
}

namespace {
	use LocalSearchSEO as SEO;
	use LocalSearchSEO\AI as AI;
	if ( 'cli' !== PHP_SAPI ) { exit( 2 ); }
	define( 'ABSPATH', __DIR__ );
	class WP_Post {
		public $ID, $post_title, $post_excerpt = '', $post_content = '', $post_type = 'post', $post_password = '', $post_status = 'publish';
		function __construct( $id, $title ) { $this->ID = $id; $this->post_title = $title; }
	}
	class WP_Error {
		public $code;
		function __construct( $code, $message ) { $this->code = $code; }
	}
	class WP_Http {
		public static function make_absolute_url( $url, $base ) {
			return '/' === $url[0] ? home_url( $url ) : $url;
		}
	}
	// This fixture supplies the already parsed href list to the real link-normalization code.
	class WP_HTML_Tag_Processor {
		private $links;
		function __construct( $text ) { $this->links = $GLOBALS['hrefs']; }
		function next_tag( $tag ) { return ! empty( $this->links ); }
		function get_attribute( $attribute ) { return array_shift( $this->links ); }
	}
	function probe_related( $valid, $message ) {
		if ( ! $valid ) { throw new RuntimeException( $message ); }
		++$GLOBALS['checks'];
	}
	function is_wp_error( $v ) { return $v instanceof WP_Error; }
	function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
	function get_option( $key, $default = false ) { return $GLOBALS['options'][ $key ] ?? $default; }
	function current_user_can( $role, $id = 0 ) { return ! in_array( $id, $GLOBALS['denied'], true ); }
	function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
	function home_url( $path = '' ) { return 'https://demo.invalid' . $path; }
	function admin_url( $path = '' ) { return home_url( '/wp-admin/' . $path ); }
	function is_ssl() { return true; }
	function get_post( $id ) { return $GLOBALS['posts'][ $id ]; }
	function get_post_type( $id ) { return get_post( $id )->post_type; }
	function get_post_meta( $id, $key ) { return $GLOBALS['meta'][ $id ][ $key ] ?? ''; }
	function get_permalink( $id ) {
		$id = $id instanceof WP_Post ? $id->ID : $id;
		return $GLOBALS['urls'][ $id ] ?? home_url( '/post-' . $id . '/' );
	}
	function absint( $id ) { return abs( (int) $id ); }
	function apply_filters( $key, $v ) { return $v; }
	function esc_url_raw( $url ) { return $url; }
	function trailingslashit( $url ) { return rtrim( $url, '/' ) . '/'; }
	function untrailingslashit( $url ) { return rtrim( $url, '/' ); }
	function strip_shortcodes( $v ) { return $v; }
	function wp_strip_all_tags( $v ) { return trim( strip_tags( $v ) ); }
	function get_posts( $args ) {
		probe_related( 'ids' === $args['fields'] && 12 === $args['numberposts'] && 'publish' === $args['post_status'] && false === $args['has_password'], 'limited query' );
		$ids = array();
		foreach ( $GLOBALS['posts'] as $id => $p ) {
			if ( isset( $args['s'] ) ) {
				if ( false === mb_stripos( "$p->post_title $p->post_excerpt", $args['s'] ) ) { continue; }
			} elseif ( ! in_array( SEO\meta_value( $id, 'focus' ), $args['meta_query'][0]['value'], true ) ) { continue; }
			$ids[] = $id;
		}
		sort( $ids );
		return array_slice( $ids, 0, $args['numberposts'] );
	}
	$wpdb = new class {
		public $posts = 'fixture_posts', $postmeta = 'fixture_meta';
		function prepare( $query, $ids ) { return $ids; }
		function get_col( $ids ) { return array_filter( $ids, static function ( $id ) { return strlen( get_post( $id )->post_content ) <= 131072; } ); }
	};
	foreach ( array( 'metadata', 'output', 'incoming', 'content-checks', 'ai-connection', 'ai-analysis', 'ai-related', 'seo-migration' ) as $file ) {
		require_once dirname( __DIR__ ) . '/local-search-seo/includes/' . $file . '.php';
	}
	$checks = 0;
	$options = array( 'blog_public' => '1' );
	$posts = $meta = $urls = $observations = array();
	$hrefs = array( '/?p=106', '/post-107/?utm_source=local#section' );
	$denied = array( 103 );
	$body = '了解木质器皿和清洁步骤，按说明进行保养。';
	$sample = array( 'focus' => '木质器皿', 'name' => '清洁步骤', 'body' => $body );
	$source = $posts[101] = new WP_Post( 101, '清洁步骤' );
	foreach ( range( 102, 116 ) as $id ) { $posts[$id] = new WP_Post( $id, '木质器皿保养' ); }
	foreach ( range( 150, 250 ) as $id ) { $posts[$id] = new WP_Post( $id, 'Unrelated' ); }
	$posts[102]->post_password = 'private';
	$posts[104]->post_status = 'draft';
	$posts[105]->post_type = 'attachment';
	$meta[108][ SEO\meta_key( 'noindex' ) ] = '1';
	$meta[109][ SEO\meta_key( 'canonical' ) ] = home_url( '/alternative' );
	$urls[110] = get_permalink( 101 );
	$urls[111] = 'https://foreign.invalid/item/';
	$urls[112] = home_url( '/wp-admin/hidden/' );
	$observations[ SEO\audit_link_key( get_permalink( 113 ), home_url() ) ] = array( 'noindex' => true );
	$posts[114]->post_content = str_repeat( 'z', 131073 );
	$posts[115]->post_title = '清洁步骤进阶';
	$meta[115][ SEO\meta_key( 'focus' ) ] = '木质器皿';
	$posts[115]->post_content = '<p>先处理积水，联系 hello@example.invalid 或 https://demo.invalid/</p>';
	$rows = AI\related_candidates( $source, $sample );
	probe_related( array( 115, 106, 107 ) === array_column( $rows, 'id' ), 'older exact topic, stable ties and eligibility' );
	probe_related( array( false, true, true ) === array_column( $rows, 'linked' ), 'known plain-ID and tracked links' );
	$payload = AI\related_payload( $rows );
	probe_related( AI\valid_related_payload( $payload ), 'valid allowlisted candidates' );
	probe_related( ! preg_match( '/invalid|https|hello@|115|106|107|url|"id"/', wp_json_encode( $payload ) ), 'never send IDs URLs or emails' );
	probe_related( array( 1, 2, 3 ) === array_column( $payload, 'ref' ), 'local numbering only' );
	$requests = array(
		(object) array( 'ref' => 1, 'anchor' => '木质器皿', 'reason' => '继续了解日常清洁' ),
	);
	$overlap = array( (object) array( 'ref' => 2, 'reason' => '读者问题相近', 'action' => '区分购买与维护' ) );
	probe_related( 1 === AI\validate_related( 'links', $requests, $payload, $body, '' )[0]['ref'], 'unique anchor accepted' );
	probe_related( 2 === AI\validate_related( 'overlap', $overlap, $payload, $body, '' )[0]['ref'], 'linked topic accepted for comparison only' );
	probe_related( array() === AI\validate_related( 'links', array(), $payload, $body, '' ), 'empty answer allowed' );
	foreach ( array( array( 'ref' => 2 ), array( 'ref' => '1' ), array( 'ref' => 8 ), array( 'url' => home_url() ), array( 'anchor' => '保' ),
		array( 'anchor' => '不存在' ), array( 'reason' => '<a>' ), array( 'reason' => 'https://fake.invalid/' ) ) as $bad ) {
		$row = (object) ( $bad + (array) $requests[0] );
		probe_related( is_wp_error( AI\validate_related( 'links', array( $row ), $payload, $body, '' ) ), 'bad link rejected' );
	}
	probe_related( is_wp_error( AI\validate_related( 'links', $requests, $payload, $body . $body, '' ) ), 'ambiguous position' );
	foreach ( array( '排名下降', '自动合并', '删除旧页', 'Unpublish the page' ) as $bad ) {
		$row = (object) ( array( 'action' => $bad ) + (array) $overlap[0] );
		probe_related( is_wp_error( AI\validate_related( 'overlap', array( $row ), $payload, $body, '' ) ), 'destructive or speculative action' );
	}
	$sample['candidates'] = $payload;
	$out = AI\seo_messages( array( 'links', 'overlap' ), $sample );
	probe_related( json_decode( $out[1]['content'], true )['candidates'] === $payload, 'reviewed candidates only' );
	$leak = $payload;
	$leak[0]['id'] = 115;
	probe_related( ! AI\valid_related_payload( $leak ), 'unknown field refused' );
	$sample['candidates'] = $leak;
	probe_related( is_wp_error( AI\seo_messages( array( 'overlap' ), $sample ) ), 'fail closed on unreviewed identity' );
	$plain = AI\seo_messages( array( 'title' ), $sample );
	probe_related( ! isset( json_decode( $plain[1]['content'], true )['candidates'] ), 'no candidates for other features' );
	$wrong = array( (object) array( 'ref' => 1, 'anchor' => 'plan', 'reason' => 'Use the visitor checklist' ) );
	probe_related( is_wp_error( AI\validate_related( 'links', $wrong, $payload, 'Start planning', '' ) ), 'no partial English words' );
	$source_key = SEO\audit_link_key( get_permalink( 101 ), home_url() );
	$target_key = SEO\audit_link_key( get_permalink( 115 ), home_url() );
	$observations[ $source_key ] = array( 'links' => array( $target_key => array( '正文' => true ) ) );
	probe_related( AI\related_candidates( $source, $sample )[0]['linked'], 'public body link from builder' );
	$observations[ $source_key ]['links'][ $target_key ] = array( '导航' => true );
	probe_related( ! AI\related_candidates( $source, $sample )[0]['linked'], 'navigation not an editorial link' );
	$observations[ $target_key ] = array( 'alternate' => true );
	probe_related( ! in_array( 115, array_column( AI\related_candidates( $source, $sample ), 'id' ), true ), 'known public alternate' );
	unset( $observations[ $target_key ] );
	define( 'WPSEO_VERSION', 'fixture' );
	define( 'RANK_MATH_VERSION', 'fixture' );
	$meta[115]['_yoast_wpseo_meta-robots-noindex'] = '1';
	$meta[106]['rank_math_robots'] = array( 'noindex', 'nofollow' );
	$meta[107]['rank_math_canonical_url'] = home_url( '/preferred/' );
	$eligible = array_column( AI\related_candidates( $source, $sample ), 'id' );
	probe_related( ! array_intersect( $eligible, array( 115,106,107 ) ), 'active provider explicit restrictions' );
	probe_related( in_array( 108, $eligible, true ) && in_array( 109, $eligible, true ), 'delegated local metadata ignored' );
	foreach ( range( 150, 250 ) as $id ) { $posts[ $id ]->post_title = '城市书店'; }
	$bounded = AI\related_candidates( $source, array( 'name' => '城市书店' ) );
	probe_related( array_column( $bounded, 'id' ) === range( 150, 155 ), 'six items maximum and lower ID wins tied scores' );
	$options['blog_public'] = '0';
	probe_related( ! AI\related_candidates( $source, $sample ), 'global noindex' );
	echo "AI related pages: $checks passed\n";
}
