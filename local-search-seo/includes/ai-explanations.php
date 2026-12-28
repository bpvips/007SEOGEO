<?php
namespace LocalSearchSEO\AI;

use LocalSearchSEO as SEO;

defined( 'ABSPATH' ) || exit;

/** Only saved, local findings. Never send editor notes, HTML, URLs, or evidence from another page. */
function local_checks( \WP_Post $post ): array {
	if ( '' !== $post->post_password || ! in_array( $post->post_status, array( 'publish', 'draft', 'pending', 'future' ), true )
		|| strlen( $post->post_content ) > SEO\EDITOR_CHECK_LIMIT || strlen( $post->post_title ) > 16384 || strlen( $post->post_excerpt ) > 16384 ) {
		return array();
	}
	$id = (int) $post->ID;
	$fields = array( 'name' => $post->post_title, 'body' => $post->post_content, 'excerpt' => $post->post_excerpt );
	foreach ( array( 'title', 'description', 'focus', 'priority', 'noindex', 'canonical' ) as $key ) {
		$fields[ $key ] = SEO\meta_value( $id, $key );
		if ( strlen( $fields[ $key ] ) > 16384 ) { return array(); }
	}

	// The existing editor checks resolve defaults and skip delegated fields.
	$report = SEO\editor_check_result( $post, $fields );
	$found  = array_fill_keys( array_column( $report['issues'], 'code' ), true );
	$labels = SEO\audit_rule_labels() + array(
		'invalid_url'      => '规范网址无效',
		'alternate'        => '重点页指向另一规范网址',
		'vague_anchor'     => '链接文字可更具体',
		'long_sentence'    => '长句可以分开表达',
		'repeat_paragraph' => '两个段落内容相同',
		'long_paragraph'   => '长段落可以拆分',
		'no_subheads'      => '长正文缺少小标题',
		'no_body_link'     => '正文未见站内链接',
		'topic_intro'      => '核对开头是否点明主题',
	);
	$checks = array_intersect_key( $labels, $found );
	if ( count( $checks ) < 5 && 'publish' === $post->post_status ) {
		$state = SEO\audit_state();
		if ( $state['snapshot'] && ! $state['run'] && ! $state['stale'] && ! $state['pending'] ) {
			// Only per-ID snapshot flags. Duplicate titles require peer URL verification.
			$flags = SEO\audit_page_issues( $id );
			if ( in_array( 'shared_desc', $flags, true ) && SEO\owns_output( 'description', $id ) ) {
				$checks['shared_desc'] = $labels['shared_desc'];
			}
			if ( in_array( 'no_incoming', $flags, true ) && '1' === $fields['priority'] ) {
				$checks['no_incoming'] = $labels['no_incoming'];
			}
		}
	}
	$first = array_flip( array_merge( array( 'invalid_url', 'alternate' ), SEO\audit_task_codes( array_keys( $checks ) ) ) );
	return array_slice( array_replace( array_intersect_key( $first, $checks ), $checks ), 0, 5, true );
}
