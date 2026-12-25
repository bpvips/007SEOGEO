<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Patch one unique plain paragraph only. Never reserialize a block or the entire DOM. */
function seo_link_patch( string $html, string $phrase, string $target, string $base, int $target_id = 0 ): array {
	if ( '' === $phrase || ! $target || ! $base || strlen( $html ) > 1048576 || ! class_exists( '\WP_HTML_Processor' ) ) { return array(); }
	$tags = new \WP_HTML_Tag_Processor( $html );
	$target_key = audit_link_key( $target, $base );
	if ( ! $target_key || $target_key === audit_link_key( $base, $base ) ) { return array(); }
	while ( $tags->next_tag( 'A' ) ) {
		$href = $tags->get_attribute( 'href' );
		if ( ! is_string( $href ) ) { continue; }
		$key = audit_link_key( $href, $base );
		if ( $target_key === $key || ( $target_id && hash( 'sha256', 'post:' . $target_id ) === $key ) ) { return array(); }
	}
	$blocks = parse_blocks( $html );
	$left = preg_match( '/^[a-z0-9]/i', $phrase ) ? '(?<![a-z0-9])' : '';
	$right = preg_match( '/[a-z0-9]$/iD', $phrase ) ? '(?![a-z0-9])' : '';
	$ordinal = 0;
	foreach ( $blocks as $block ) {
		if ( ! in_array( $block['blockName'], array( null, 'core/paragraph' ), true ) || $block['innerBlocks'] ) { continue; }
		preg_match_all( '~<p>([^<>\[\]&]{1,3000})</p>~iu', $block['innerHTML'], $paras, PREG_SET_ORDER );
		foreach ( $paras as $para ) {
			++$ordinal;
			$text = $para[1];
			if ( ! preg_match( '/' . $left . preg_quote( $phrase, '/' ) . $right . '/iu', $text, $hit, PREG_OFFSET_CAPTURE ) ) { continue; }
			list( $word, $offset ) = $hit[0];
			$position = strpos( $html, $para[0] );
			if ( false === $position || stripos( $html, $para[0] ) !== strripos( $html, $para[0] ) ) { return array(); }
			$start = $position + 3 + $offset;
			// Shortcode wrappers can hide a plain paragraph. Unrelated blocks still work.
			if ( preg_match( '~\[([a-zA-Z_][\w-]*)\b[^\]\r\n]*\]~u', substr( $html, 0, $position ) )
				&& preg_match( '~\[/[a-zA-Z_][\w-]*\s*\]~u', substr( $html, $start ) ) ) { return array(); }
			if ( ! seo_link_position_verified( $html, $start, $phrase ) ) { return array(); }
			$open = '<a href="' . esc_url( $target ) . '">';
			$end = $start + strlen( $open . $word );
			$changed = substr_replace( $html, $open . $word . '</a>', $start, strlen( $word ) );
			return array( $changed, array( array( $start, strlen( $open ) ), array( $end, 4 ) ), $text, $word, $ordinal, $offset );
		}
	}
	return array();
}

/** Verify the exact byte position in a disposable copy. The marker never enters the saved body. */
function seo_link_position_verified( string $html, int $start, string $phrase ): bool {
	$marker = 'LLQ' . hash( 'sha256', $html ) . 'END';
	if ( false !== strpos( $html, $marker ) ) { return false; }
	$parser = \WP_HTML_Processor::create_fragment( substr_replace( $html, $marker, $start, 0 ) );
	if ( ! $parser ) { return false; }
	$matched = false;
	while ( $parser->next_token() ) {
		if ( '#text' !== $parser->get_token_type() ) { continue; }
		$value = $parser->get_modifiable_text();
		$at = strpos( $value, $marker );
		if ( false === $at ) { continue; }
		$path = $parser->get_breadcrumbs();
		if ( '#text' === end( $path ) ) { array_pop( $path ); }
		if ( $matched || array( 'HTML', 'BODY', 'P' ) !== $path || 0 !== stripos( substr( $value, $at + strlen( $marker ) ), $phrase ) ) {
			return false;
		}
		$matched = true;
	}
	return $matched && ! $parser->get_last_error();
}

function seo_link_preview( array $input ) {
	$id = absint( $input['source'] ?? 0 );
	$target = absint( $input['target'] ?? 0 );
	$phrase = is_string( $input['phrase'] ?? null ) ? trim( $input['phrase'] ) : '';
	$error = new \WP_Error( 'unsafe', '没有可安全修改的独立纯文字段落，或链接已存在、页面被锁定。请在原页面人工核对。' );
	// A shortened anchor can match a different paragraph or product specification.
	if ( '' === $phrase || mb_strlen( $phrase ) > 80 || seo_plain_text( $phrase ) !== $phrase ) { return $error; }
	if ( ! $id || ! $target || $id === $target || ! bulk_eligible( $id ) || ! bulk_eligible( $target )
		|| is_layout_type( get_post_type( $id ) ) || is_layout_type( get_post_type( $target ) ) ) { return $error; }
	if ( ! function_exists( 'wp_check_post_lock' ) ) { require_once ABSPATH . 'wp-admin/includes/post.php'; }
	if ( wp_check_post_lock( $id ) ) { return $error; }
	$url = get_permalink( $target );
	$html = get_post_field( 'post_content', $id, 'raw' );
	$patch = seo_link_patch( $html, $phrase, $url, get_permalink( $id ), $target );
	if ( ! $patch ) { return $error; }
	$response = inspection_fetch( $url, microtime( true ) + 4 );
	if ( empty( $response['body'] ) || 200 !== ( $response['http_status'] ?? 0 ) || array( $url ) !== $response['chain'] ) {
		return new \WP_Error( 'target', '目标页无法直接匿名访问或发生了跳转。请先复检目标页。' );
	}
	list( $changed, $ranges, $text, $word, $ordinal, $offset ) = $patch;
	$row = array(
		'post' => $id, 'field' => 'internal_link', 'name' => get_the_title( $id ), 'status' => 'preview',
		'target' => $target, 'url' => $url, 'phrase' => $phrase, 'ranges' => $ranges, 'text' => $text,
		'word' => $word, 'offset' => $offset, 'ordinal' => $ordinal, 'time' => time(), 'fresh' => $response['status'],
		'before' => hash( 'sha256', $html ), 'after' => hash( 'sha256', $changed ),
	);
	$token = wp_generate_uuid4();
	return set_transient( bulk_preview_key( $token ), array( $row ), 30 * MINUTE_IN_SECONDS ) ? $token : maintenance_error();
}

function render_link_change( array $row, string $status ): void {
	$start = (int) $row['offset'];
	echo '<tr><td>' . esc_html( $row['name'] . ' · 候选段落 ' . $row['ordinal'] ) . '<br><a href="' . esc_url( inspection_url( array( 'ids' => $row['post'] ) ) ) . '">复检来源页</a></td>';
	echo '<td data-label="修改前">' . esc_html( $row['text'] ) . '</td><td data-label="确认后">' . esc_html( substr( $row['text'], 0, $start ) ) .
		'<a href="' . esc_url( $row['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $row['word'] ) . '</a>' .
		esc_html( substr( $row['text'], $start + strlen( $row['word'] ) ) ) . '<br>' . esc_html( $row['url'] ) . '</td>';
	echo '<td>' . wp_kses_post( workspace_status( $status ) ) . '<br>' . esc_html( '目标 HTTP 200 · ' . wp_date( 'm-d H:i', $row['time'] ) . ' · 时效' . $row['fresh'] ) . '</td></tr>';
}
