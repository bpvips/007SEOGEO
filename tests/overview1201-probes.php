<?php
/** Dashboard reads exactly one user's completed coverage window and the same public H1 rows as the audit. */
namespace LocalSearchSEO;

define( 'ABSPATH', __DIR__ );
define( 'HOUR_IN_SECONDS', 3600 );
function get_current_user_id() { return $GLOBALS['viewer']; }
function get_current_blog_id() { return 1; }
function get_user_meta( $id, $key, $single ) { return $GLOBALS['pending'][$id][$key] ?? array(); }
function get_transient( $key ) { return $GLOBALS['cache'][$key] ?? false; }
function get_option( $key ) { return array(); }
function admin_url( $path ) { return '/wp-admin/' . $path; }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
function esc_url( $s ) { return htmlspecialchars( $s ); }
function esc_html( $s ) { return htmlspecialchars( $s ); }
function get_post_type( $id ) { return 'post'; }
function inspection_report_strings( $values ) { return is_array( $values ) ? array_filter( $values, 'is_string' ) : array(); }
function inspection_report_has_content( $row ) { return isset( $row['id'] ); }
function audit_task_codes( $issues ) { return array(); }
function probe( $result, $name ) {
	if ( ! $result ) { throw new \RuntimeException( $name ); }
	++$GLOBALS['checks'];
}

$root = dirname( __DIR__ ) . '/local-search-seo/includes/';
foreach ( array( 'audit-screen', 'audit-public', 'sample-state', 'overview', 'seo-actions' ) as $name ) {
	require_once $root . $name . '.php';
}
$viewer = 1;
$checks = 0;
$cache = array();
probe( ! isset( overview_coverage()['counts'] ), 'first visit' );
$now = time();
$key = coverage_cache_key();
$cache[$key . '_until'] = $now - 1;
probe( false !== strpos( overview_coverage()['label'], '已过期' ) && ! isset( overview_coverage()['counts'] ), 'expired report has no stale totals' );
$viewer = 2;
probe( false === strpos( overview_coverage()['label'], '已过期' ), 'expiry is private to the current administrator' );
$viewer = 1;
$dkey = 'llq_inspection_digest_1';
$state = array( 'run' => 'a', 'window' => 1, 'queue' => range( 1, 131 ), 'cursor' => 131, 'expires' => $now + 100 );
$counts = array( 'all' => 131, 'action' => 2, 'retry' => 5, 'review' => 17, 'uncertain' => 1 );
$cache[$key] = $state;
probe( ! isset( overview_coverage()['counts'] ), 'missing digest' );
$cache[$dkey] = array( 'run' => 'a', 'counts' => $counts );
$coverage = overview_coverage();
probe( $coverage['counts'] === $counts && false !== strpos( $coverage['label'], '第 2 段' ), 'window and counters' );
ob_start();
render_overview_coverage( $coverage );
$html = ob_get_clean();
foreach ( array( 'action', 'retry', 'review', 'uncertain' ) as $scope ) {
	probe( false !== strpos( $html, 'scope=' . $scope ) && false !== strpos( $html, '<strong>' . $counts[$scope] . '</strong>' ), 'route ' . $scope );
}
$viewer = 2;
probe( ! isset( overview_coverage()['counts'] ), 'no cross-user totals' );
$viewer = 1;
foreach ( array( 'expires' => $now - 1, 'run' => 'b', 'cursor' => 130, 'queue' => array() ) as $field => $value ) {
	$cache[$key] = array( $field => $value ) + $state;
	probe( ! isset( overview_coverage()['counts'] ), 'invalid ' . $field );
}
$cache[$key] = $state;
foreach ( array( 'all' => 132, 'action' => -1, 'retry' => null, 'review' => '3', 'uncertain' => 132 ) as $field => $value ) {
	$cache[$dkey]['counts'] = array( $field => $value ) + $counts;
	probe( ! isset( overview_coverage()['counts'] ), 'bad count ' . $field );
}
$cache[$dkey]['counts'] = array( 'action' => 0, 'review' => 0 ) + $counts;
probe( 0 === overview_coverage()['counts']['review'], 'legitimate zero' );

$report = array();
$state = array( 'pending' => 0, 'stale' => false, 'snapshot' => 1 );
foreach ( array( 3, 172, 7 ) as $id ) {
	$report[$id] = array( 'id' => $id, 'type' => 'post', 'issues' => array(), 'checked' => $now - 60 );
}
$pending[1][audit_pending_key()] = array(
	3 => array( $now, 'H1 待核对', array( 'public_h1' ) ),
	172 => array( $now - 3800, 'H1 待核对', array( 'public_h1' ) ),
	7 => array( $now - 15, '图片 Alt 待核对', array( 'public_html' ) ),
	9 => array( $now, 'H1 待核对', array( 'public_h1' ) ),
);
$cache['llq_inspection_status_1'] = array( 3 => array( $now, '已实测' ) );
$sample = array( 'id' => 3, 'time' => $now, 'standard' => true, 'audit_only' => true, 'status' => '已验证',
	'chain' => array( 'https://example.test/page/' ), 'content_checks' => array( array( 'status' => '待核对', 'rule' => 'public_h1', 'count' => 2 ) ) );
$rows = audit_screen_rows( $report, array( $sample ), $state );
$summary = overview_heading_summary( $report, array( $sample ), $state );
probe( array( 'current' => 1, 'history' => 1 ) === $summary, 'one current, one historic, deleted and unrelated excluded' );
probe( ! $rows[3]['public_issue_stale'] && $rows[172]['public_issue_stale'], 'timestamps invalidate individually' );
probe( '样本已过期' === $rows[172]['public_label'] && false !== strpos( $rows[172]['note'], 'H1' ) && false !== strpos( $rows[172]['note'], '复检' ), 'expired public issue explains why and what to do' );
probe( 'unknown' === $rows[172]['status'] && '样本已过期' !== $rows[7]['public_label'], 'recent missing evidence is not a timeout' );
probe( $rows[3]['checked'] !== $rows[3]['public_issue_time'] && $now === $rows[3]['public_issue_time'], 'local vs public time' );
probe( '待复检' === audit_row_status_label( $rows[172] ), 'expired sample displays an actionable label' );
$cache['llq_inspection_status_1'][172] = array( $now, '未能读取' );
$rows = audit_screen_rows( $report, array( $sample ), $state );
probe( $now - 3800 === $rows[172]['public_issue_time'] && $now === $rows[172]['public_time'], 'failure cannot refresh issue time' );
probe( '未能读取' === $rows[172]['public_label'] && false !== strpos( $rows[172]['note'], '未能读取' ), 'new failure more specific than age' );
probe( '读取失败' === audit_row_status_label( $rows[172] ), 'fresh failures retain their specific label' );
$pending[1][audit_pending_key()][172][0] = $now;
$cache['llq_inspection_status_1'][172][1] = '已实测';
probe( array( 'current' => 2, 'history' => 0 ) === overview_heading_summary( $report, array( $sample ), $state ), 'both rechecked' );
$report[3]['checked'] = $now + 1;
probe( array( 'current' => 1, 'history' => 1 ) === overview_heading_summary( $report, array( $sample ), $state ), 'later local scan' );
$report[3]['checked'] = $now - 60;
$sample['needs_recheck'] = true;
probe( array( 'current' => 1, 'history' => 1 ) === overview_heading_summary( $report, array( $sample ), $state ), 'changed settings invalidate evidence' );
$viewer = 2;
probe( 0 === array_sum( overview_heading_summary( $report, array(), $state ) ), 'other admin' );
echo "Overview and public audit: $checks passed\n";
