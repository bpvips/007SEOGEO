<?php
namespace LocalSearchSEO\AI;

defined( 'ABSPATH' ) || exit;

const USAGE = 'llq_ai_usage';
const BUSY  = 'llq_ai_inflight';

/** One non-autoloaded daily aggregate. Never store prompts, responses or identities here. */
function usage_today(): array {
	$day    = wp_date( 'Y-m-d' );
	$record = get_option( USAGE );
	$usage  = array( 'day' => $day, 'calls' => 0, 'tokens' => 0, 'unknown' => 0, 'estimates' => 0 );
	if ( is_array( $record ) && ( $record['day'] ?? '' ) === $day ) {
		foreach ( array( 'calls', 'tokens', 'unknown', 'estimates' ) as $key ) {
			$usage[ $key ] = max( 0, (int) ( $record[ $key ] ?? 0 ) );
		}
	}
	return $usage;
}

/**
 * Serialize billable work without a database transaction during HTTP. Use the
 * unique option name, not add_option()'s upsert, so a second worker cannot win.
 */
function acquire_slot(): string {
	global $wpdb;
	$now = time();
	$slot = ( $now + 120 ) . ':' . wp_generate_uuid4();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This private lease is accessed only by atomic SQL.
	$added = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (option_name,option_value,autoload) VALUES (%s,%s,'no')", $wpdb->options, BUSY, $slot ) );
	if ( 1 === $added ) { return $slot; }
	if ( 0 === $added ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Recover only an expired lease, with no read/write race.
		$recovered = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value = %s WHERE option_name = %s AND option_value < %s', $wpdb->options, $slot, BUSY, (string) $now ) );
		if ( 1 === $recovered ) { return $slot; }
	}
	return '';
}

function release_slot( string $slot ): void {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Do not release a replacement lease.
	$wpdb->delete( $wpdb->options, array( 'option_name' => BUSY, 'option_value' => $slot ), array( '%s', '%s' ) );
}

/** Reserve before dispatch. A timeout may have incurred a charge at the provider. */
function reserve_analysis( int $limit, int $characters ) {
	$usage = usage_today();
	if ( $usage['calls'] >= $limit ) {
		return new \WP_Error( 'limit', '本站今天的分析次数已用完。可查看已有建议，或在站点时间次日再试。' );
	}
	++$usage['calls'];
	++$usage['unknown'];
	$usage['estimates'] += $characters;
	if ( ! update_option( USAGE, $usage, false ) ) {
		return new \WP_Error( 'quota', '无法记录分析用量，本次未发送。' );
	}
	return $usage;
}

function record_tokens( array $usage, ?int $tokens ): void {
	if ( null === $tokens ) { return; }
	$usage['tokens'] += $tokens;
	--$usage['unknown'];
	update_option( USAGE, $usage, false );
}
