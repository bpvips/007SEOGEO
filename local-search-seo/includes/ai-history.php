<?php
namespace LocalSearchSEO\AI;

use LocalSearchSEO as SEO;

defined( 'ABSPATH' ) || exit;

const LOG_FIELDS = array( 'title' => '搜索标题', 'description' => '页面描述', 'focus' => '目标词', 'intent' => '读者意图' );

/** Private, bounded history. The transcript, API key and page text are not stored. */
function log_key( int $id ): string {
	return 'llq_preview_ai_log_' . get_current_user_id() . '_' . $id;
}

function log_scope( int $id ): array {
	return array( 'provider' => 'ai-log-v1', 'base' => log_key( $id ) );
}

function history_rows( int $id ): array {
	$blob = get_transient( log_key( $id ) );
	if ( ! is_string( $blob ) || '' === $blob ) { return array(); }
	$rows = json_decode( open_secret( $blob, log_scope( $id ) ), true, 10 );
	if ( ! is_array( $rows ) ) { return array(); }
	$cutoff = time() - 30 * DAY_IN_SECONDS;
	return array_filter( $rows, static function ( $entry ) use ( $cutoff ) {
		return is_array( $entry ) && ( $entry['time'] ?? 0 ) > $cutoff;
	} );
}

function store_history( int $id, array $rows ): bool {
	$rows = array_slice( $rows, 0, 8, true );
	do {
		$json = wp_json_encode( $rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( false === $json ) { return false; }
		if ( strlen( $json ) <= 49152 ) { break; }
		array_pop( $rows );
	} while ( $rows );
	if ( ! $rows ) { return false; }
	$blob = seal( $json, log_scope( $id ) );
	return '' !== $blob && set_transient( log_key( $id ), $blob, 30 * DAY_IN_SECONDS );
}

/** Only a new successful request creates a record. Cache hits reuse the original reference. */
function record_analysis( int $id, string $identity, int $part, array $reply ): string {
	$rows = history_rows( $id );
	if ( $reply['cached'] ) {
		foreach ( $rows as $ref => $row ) {
			if ( $row['identity'] === $identity ) { return (string) $ref; }
		}
		return '';
	}
	$output = $reply['results'];
	$fields = array(
		'title'       => $output['title'] ?? array(),
		'description' => $output['description'] ?? array(),
		'focus'       => $output['keywords'] ?? array(),
		'intent'      => isset( $output['intent']['type'] ) ? array( $output['intent']['type'] ) : array(),
	);
	$notes = array();
	if ( isset( $output['summary'] ) ) {
		$notes['summary'] = array( sprintf( '原文要点 %d 条', count( $output['summary'] ) ) );
	}
	foreach ( array( 'diagnosis' => 'issue', 'explain' => 'action', 'rewrite' => 'reason', 'links' => 'reason', 'overlap' => 'action' ) as $task => $key ) {
		if ( isset( $output[ $task ] ) ) {
			$notes[ $task ] = array_map( static function ( $text ) {
				return mb_substr( $text, 0, 220, 'UTF-8' );
			}, array_column( $output[ $task ], $key ) );
		}
	}
	$ref = wp_generate_uuid4();
	$entry = array(
		'time'     => time(),
		'identity' => $identity,
		'part'     => $part,
		'fields'   => array_filter( $fields ),
		'notes'    => $notes,
		'tokens'   => $reply['tokens'],
		'saved'    => array(),
	);
	return store_history( $id, array( $ref => $entry ) + $rows ) ? $ref : '';
}

/** Called only by the nonce-checked native or builder save. A click alone is not a save. */
function record_adoption( int $id, array $markers, array $old ): void {
	$post = get_post( $id );
	if ( ! $post || ! can_analyze( $post ) || ! active_features() ) { return; }
	$rows = history_rows( $id );
	$changed = false;
	foreach ( array_intersect_key( $markers, LOG_FIELDS ) as $field => $ref ) {
		if ( ! is_string( $ref ) || empty( $rows[ $ref ]['fields'][ $field ] ) ) { continue; }
		$value = SEO\meta_value( $id, $field );
		if ( '' === $value || $value === ( $old[ $field ] ?? '' ) || ! in_array( $value, $rows[ $ref ]['fields'][ $field ], true ) ) { continue; }
		$rows[ $ref ]['saved'][ $field ] = array( 'value' => $value, 'time' => time() );
		$changed = true;
	}
	if ( $changed ) { store_history( $id, $rows ); }
}

/** Compare only a subsequent, single, verified tag at this exact canonical page address. */
function adoption_state( string $field, array $saved, string $current, ?array $sample, int $id, string $url ): string {
	if ( $current !== $saved['value'] ) { return '已保存，后续已变更'; }
	if ( ! in_array( $field, array( 'title', 'description' ), true ) ) { return '已保存 · 站内字段'; }
	if ( ! $sample || $sample['id'] !== $id || $sample['time'] <= $saved['time'] || $sample['time'] < time() - HOUR_IN_SECONDS ) {
		return '已保存 · 待复检';
	}
	if ( '' === $url || empty( $sample['standard'] ) || ( $sample['chain'] ?? array() ) !== array( $url )
		|| ! empty( $sample['needs_recheck'] ) || '已验证' !== $sample['status'] ) {
		return '已保存 · 实测未验证';
	}
	$tags = $sample['fields'][ $field ] ?? array();
	if ( ! is_array( $tags ) || ! $tags ) { return '公开字段缺失'; }
	if ( count( $tags ) !== 1 ) { return '公开字段重复'; }
	return ( $tags[0]['value'] ?? null ) === $current ? '公开实测一致' : '公开实测不同';
}

function history_summary( \WP_Post $post ): array {
	$id = (int) $post->ID;
	$summary = array();
	$public = 'publish' === $post->post_status && SEO\route_public_post( $id );
	$sample = $public ? SEO\inspection_title_sample( $id ) : null;
	// A historical match is no longer evidence after output settings or page data change.
	if ( $sample && ( empty( $sample['input_signature'] ) || $sample['input_signature'] !== SEO\review_input_signature( $sample ) ) ) {
		$sample = null;
	}
	$url = $public ? (string) get_permalink( $id ) : '';
	$labels = feature_labels();
	foreach ( history_rows( $id ) as $row ) {
		$details = array();
		foreach ( $row['fields'] as $field => $values ) {
			$saved = $row['saved'][ $field ] ?? null;
			$state = $saved ? adoption_state( $field, $saved, SEO\meta_value( $id, $field ), $sample, $id, $url ) : '未记录采用';
			$items = $saved ? array( $saved['value'] ) : $values;
			if ( 'intent' === $field ) { $items = array_intersect_key( SEO\topic_intents(), array_flip( $items ) ); }
			$details[] = array( 'label' => LOG_FIELDS[ $field ], 'state' => $state, 'text' => implode( ' / ', $items ) );
		}
		foreach ( $row['notes'] as $task => $items ) {
			$details[] = array( 'label' => $labels[ $task ], 'state' => '建议 ' . count( $items ) . ' 项', 'text' => implode( ' · ', $items ) );
		}
		$summary[] = array( 'time' => wp_date( 'Y-m-d H:i', $row['time'] ), 'part' => 1 + $row['part'], 'tokens' => $row['tokens'], 'details' => $details );
	}
	return array(
		'entries' => $summary,
		'sample'  => $sample ? wp_date( 'm-d H:i', $sample['time'] ) . ' · ' . $sample['status'] : '',
		'url'     => $public ? SEO\inspection_url( array( 'ids' => $id ) ) : '',
	);
}
