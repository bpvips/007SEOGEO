<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

const MONITOR_HOOK = 'llq_seo_observe_page';
const MONITOR_OPTION = 'llq_monitor_v1';
const MONITOR_LIMIT = 12;

/** Register hooks only. Never look up a schedule or issue requests on frontend visits. */
function register_monitor(): void {
	add_action( MONITOR_HOOK, __NAMESPACE__ . '\monitor_tick' );
	if ( is_admin() ) {
		require_once __DIR__ . '/monitor-admin.php';
		add_action( 'admin_post_llq_monitor', __NAMESPACE__ . '\monitor_submit' );
	}
}

function monitor_state(): array {
	$state = get_option( MONITOR_OPTION, array() );
	$empty = array( 'running' => false, 'owner' => 0, 'targets' => array(), 'cursor' => 0, 'pages' => array(), 'events' => array() );
	if ( ! is_array( $state ) || empty( $state['targets'] ) || ! is_array( $state['targets'] ) || count( $state['targets'] ) > MONITOR_LIMIT ) { return $empty; }
	$state += $empty;
	foreach ( $state['targets'] as $id ) {
		if ( ! is_int( $id ) || $id < 0 ) { return $empty; }
	}
	if ( ! is_array( $state['pages'] ) || ! is_array( $state['events'] ) ) { return $empty; }
	$state['targets'] = array_values( array_unique( $state['targets'] ) );
	$state['cursor'] = absint( $state['cursor'] ) % count( $state['targets'] );
	$state['running'] = true === $state['running'];
	return $state;
}

function monitor_authorized( array $state ): bool {
	return $state['running'] && is_int( $state['owner'] ) && $state['owner'] > 0 && user_can( $state['owner'], 'manage_options' );
}

function monitor_schedule(): bool {
	return wp_next_scheduled( MONITOR_HOOK ) || wp_schedule_event( time() + MINUTE_IN_SECONDS, 'hourly', MONITOR_HOOK );
}

function monitor_activate(): void {
	if ( monitor_authorized( monitor_state() ) ) { monitor_schedule(); }
}

function monitor_deactivate(): void {
	wp_unschedule_hook( MONITOR_HOOK );
}

function monitor_uninstall( bool $purge ): void {
	monitor_deactivate();
	delete_option( 'llq_monitor_run.lock' );
	if ( $purge ) {
		delete_option( MONITOR_OPTION );
		return;
	}
	// Reinstalling the plugin must not restart scheduled requests without consent.
	$state = monitor_state();
	if ( $state['running'] ) {
		$state['running'] = false;
		update_option( MONITOR_OPTION, $state, false );
	}
}

/** Only the currently scheduled, still-authorized target may request a head receipt. */
function monitor_permits_receipt( string $url ): bool {
	if ( ! wp_doing_cron() || ! doing_action( MONITOR_HOOK ) || ! function_exists( __NAMESPACE__ . '\monitor_target' ) ) { return false; }
	$state = monitor_state();
	return monitor_authorized( $state ) && '' !== $url && $url === monitor_target( $state['targets'][ $state['cursor'] ] );
}

function monitor_tick(): void {
	if ( ! wp_doing_cron() || ! doing_action( MONITOR_HOOK ) ) { return; }
	require_once __DIR__ . '/monitor-sample.php';
	monitor_run( 'scheduled' );
}
