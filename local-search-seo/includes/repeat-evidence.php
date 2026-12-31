<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Keep comparable observations separate from verified state and the resolution ledger. */
function public_repeat_fields(): array {
	return array(
		'title' => '标题', 'description' => '描述', 'canonical' => '规范网址',
		'robots' => '索引指令', 'X-Robots-Tag' => '响应头索引指令', 'dateUpdate' => '更新时间', 'schema' => 'JSON-LD',
	);
}

/** Fingerprint only complete, parsed tag values. Preserve duplicates and the scope of each robots tag. */
function public_repeat_keys( array $fields ): array {
	$keys = array();
	$found = false;
	$bytes = 0;
	foreach ( public_repeat_fields() as $name => $label ) {
		if ( ! is_array( $fields[$name] ?? null ) || count( $fields[$name] ) > 128 ) { return array(); }
		$values = array();
		foreach ( $fields[$name] as $row ) {
			if ( ! is_string( $row['value'] ?? null ) || ! empty( $row['partial'] ) || false !== strpos( $row['value'], '（展示已截断' ) ) {
				return array();
			}
			$value = trim( $row['value'] );
			$bytes += strlen( $value );
			if ( $bytes > 524288 ) { return array(); }
			if ( '' !== $value ) { $found = true; }
			// Include declaration channel and bot scope. Whitespace in JSON strings can be significant.
			$values[] = serialize( array( $row['channel'] ?? '', $row['scope'] ?? '', $row['location'] ?? '', $value ) );
		}
		sort( $values, SORT_STRING );
		$keys[$name] = $values ? hash( 'sha256', serialize( $values ) ) : '';
	}
	return $found ? $keys : array();
}

/**
 * Called once per successful anonymous inspection, never when opening a saved report.
 * Shard per site and user so a large scan updates one small transient, not all sampled URLs.
 */
function public_repeat_sample( string $url, array $fetch, array $fields, string $client = 'default', array $errors = array() ): array {
	$user = get_current_user_id();
	if ( ! $user || ! current_user_can( 'manage_options' ) || 200 !== ( $fetch['http_status'] ?? 0 )
		|| ! is_string( $fetch['body'] ?? null ) || '' === $fetch['body'] || array( $url ) !== ( $fetch['chain'] ?? null ) || ! inspection_scope( $url )
		|| ! in_array( $client, array( 'default', 'desktop' ), true )
		|| preg_grep( '/解析失败|超出解析上限|无法确认|无法解析|缺少 PHP DOM/u', $errors ) ) {
		return array();
	}
	$keys = public_repeat_keys( $fields );
	if ( ! $keys ) { return array(); }
	$id = hash( 'sha256', $client . '|' . request_target_key( $url ) );
	$shard = hexdec( substr( $id, 0, 2 ) ) % 64;
	$key = 'llq_inspection_repeat_' . get_current_blog_id() . '_' . $user . '_' . $shard;
	$bucket = get_transient( $key );
	$now = time();
	$bucket = is_array( $bucket ) ? array_filter( $bucket, static function ( $entry ) use ( $now ) {
		return is_array( $entry ) && is_int( $entry['time'] ?? null ) && $entry['time'] > $now - HOUR_IN_SECONDS
			&& $entry['time'] <= $now && is_array( $entry['keys'] ?? null );
	} ) : array();
	$old = $bucket[$id] ?? array();
	unset( $bucket[$id] );
	$bucket[$id] = array( 'time' => $now, 'keys' => $keys );
	set_transient( $key, array_slice( $bucket, -80, null, true ), HOUR_IN_SECONDS );
	if ( ! $old || $old['time'] >= $now || array_keys( $old['keys'] ) !== array_keys( $keys ) ) { return array(); }
	$changed = array();
	foreach ( $keys as $field => $hash ) {
		$before = $old['keys'][$field];
		if ( ! is_string( $before ) || ( '' !== $before && ! preg_match( '/^[a-f0-9]{64}$/D', $before ) ) ) { return array(); }
		if ( $before !== $hash ) { $changed[] = $field; }
	}
	return array( 'previous' => $old['time'], 'current' => $now, 'changed' => $changed );
}

function public_repeat_state( array $sample ): string {
	$pair = $sample['repeat'] ?? null;
	if ( ! is_array( $pair ) || ! is_int( $pair['previous'] ?? null ) || ! is_int( $pair['current'] ?? null )
		|| $pair['previous'] >= $pair['current'] || $pair['previous'] <= $pair['current'] - HOUR_IN_SECONDS
		|| $pair['current'] > time() || $pair['current'] <= time() - HOUR_IN_SECONDS
		|| ! is_array( $pair['changed'] ?? null ) || count( $pair['changed'] ) > count( public_repeat_fields() )
		|| ! in_array( public_read_state( $sample ), array( 'verified', 'uncertain' ), true ) ) { return ''; }
	foreach ( $pair['changed'] as $field ) {
		if ( ! is_string( $field ) || ! isset( public_repeat_fields()[$field] ) ) { return ''; }
	}
	return $pair['changed'] ? 'changed' : 'same';
}

/** Text only. Repeated cache hits do not confirm a fresh render, a fix, or successful indexing. */
function render_public_repeat( array $sample ): void {
	$state = public_repeat_state( $sample );
	if ( ! $state ) { return; }
	$pair = $sample['repeat'];
	$labels = array_intersect_key( public_repeat_fields(), array_flip( $pair['changed'] ) );
	$label = 'same' === $state ? '两次采样主要标签一致' : '两次采样有变化 · ' . implode( '、', $labels );
	echo '<small class="description">' . esc_html( $label . ' · 上次 ' . wp_date( 'm-d H:i:s', $pair['previous'] ) ) . '</small>';
}
