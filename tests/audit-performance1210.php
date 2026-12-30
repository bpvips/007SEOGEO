<?php
/** Compare exact reports with the projections used by the dashboard and list. */
namespace LocalSearchSEO;

if ( PHP_SAPI !== 'cli' ) { exit( 2 ); }
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
require dirname( __DIR__ ) . '/local-search-seo/includes/audit.php';
require dirname( __DIR__ ) . '/local-search-seo/includes/audit-screen.php';

function expect_audit_perf( $ok, $case ) {
	if ( ! $ok ) { throw new \RuntimeException( $case ); }
	++$GLOBALS['checks'];
}
function content_rules() { return array( 'headings' => array( 1 ) ); }
function is_layout_type( $name ) { return 'layout' === $name; }
function wp_parse_args( $data, $defaults ) { return $data + $defaults; }
function get_option( $key, $default = 1 ) { return 'local_search_seo_audit_schema' === $key ? '3' : $default; }
function get_permalink( $id ) {
	$GLOBALS['visits'][] = $id;
	return $GLOBALS['routes'][ $id ] ?? '/post-' . $id;
}
function home_url( $value ) { return '/'; }
function seo_title_url_key( $value ) { return strtolower( trim( $value ) ); }
function _prime_post_caches( $ids, $terms, $meta ) { $GLOBALS['primes'][] = array( $ids, $terms, $meta ); }
function page_row( int $id, string $group = '', string $type = 'post' ): array {
	return array(
		'post_id' => $id, 'content_type' => $type, 'duplicate_key' => $group,
		'title' => 'Title ' . $id, 'checked' => 100, 'missing' => 0, 'conflict' => '',
		'findings' => 0, 'body_group' => '', 'no_incoming' => 0, 'shared_desc' => '',
	);
}

$checks = 0;
$visits = $primes = array();
$routes = array( 1 => '', 2 => '/A', 3 => '/a', 5 => '/A', 6 => '/A', 7 => '/b' );
$rows = array( page_row( 1, 'g' ), page_row( 2, 'g' ), page_row( 3, 'g' ), page_row( 4, 'g', 'layout' ), page_row( 5, 'h' ), page_row( 6, 'h' ) );
$equal = audit_format_results( $rows, true, $rows );
expect_audit_perf( ! $equal[1]['issues'] && ! $equal[6]['issues'], 'empty and equivalent URLs do not prove duplicates' );
expect_audit_perf( ! isset( $equal[4] ) && ! in_array( 4, $visits, true ), 'layout skipped' );
$rows[] = page_row( 7, 'g' );
for ( $i = 8; $i <= 128; ++$i ) { $rows[] = page_row( $i, 'g' ); }
$rows[] = page_row( 0, '', 'home' );
$rows[] = page_row( 129 );
$rows[] = array( 'findings' => 1, 'missing' => 1 ) + page_row( 130 );
$rows[] = array( 'body_group' => 'xx', 'shared_desc' => 'yy', 'no_incoming' => 1 ) + page_row( 131 );

$wpdb = new class {
	public $prefix = 'fixture_', $last_error = '', $snapshot = 10, $calls = 0, $args, $sql;
	function get_row( $sql, $mode ) { return array( 'snapshot' => $this->snapshot ); }
	function prepare( $sql, $args ) {
		expect_audit_perf( substr_count( $sql, '%d' ) === count( $args ), 'bind every selector' );
		$this->args = $args;
		$this->sql = $sql;
		return $sql;
	}
	function get_results( $sql, $mode ) {
		++$this->calls;
		// Return extra clean rows to ensure the formatter also filters non-matching groups.
		return $GLOBALS['rows'];
	}
	function flush() {}
};

$visits = array();
$exact = audit_results( true );
expect_audit_perf( 123 === $exact[2]['title_urls'] && 1 === $exact[5]['title_urls'], 'default keeps exact distinct URL counts' );
$visits = array();
$compact = audit_results( true, false, true );
expect_audit_perf( array( 1, 2, 3, 5, 6, 7 ) === $visits, 'stop per group only after two distinct nonempty URLs' );
expect_audit_perf( 2 === $compact[2]['title_urls'], 'bounded presence count' );
foreach ( $exact as $key => $row ) {
	unset( $row['title_urls'], $compact[ $key ]['title_urls'] );
	expect_audit_perf( $row === $compact[ $key ], 'unchanged list result ' . $key );
}
$overview = audit_results( false, false, true, array( 0, 129, 129 ) );
expect_audit_perf( array( 0, 1, 0, 1, 0, 129 ) === $wpdb->args, 'deduplicate IDs and retain homepage zero' );
expect_audit_perf( false !== strpos( $wpdb->sql, 'a.post_id IN (%d,%d)' ), 'restrict extra rows in SQL' );
expect_audit_perf( isset( $overview[0], $overview[129], $overview[130], $overview[131] ) && ! isset( $overview[5] ), 'selected passing pages plus issues only' );
expect_audit_perf( 'Title 129' === $overview[129]['title'], 'titles retained for rendering' );
expect_audit_perf( ! isset( audit_results()[129] ) && array_slice( $wpdb->args, 2 ) === array( 0, 0, 0 ), 'old default omits passed' );
expect_audit_perf( count( audit_results( false, false, true, range( 1, 512 ) ) ) > 0 && count( $wpdb->args ) === 516, 'bounded list' );
expect_audit_perf( audit_results( false, false, true, range( 1, 513 ) ) === audit_results( true, false, true ), 'fallback never drops public evidence' );
$calls = $wpdb->calls;
$wpdb->snapshot = 0;
expect_audit_perf( array() === audit_results() && $calls === $wpdb->calls, 'no snapshot, no report query' );
audit_prime_visible( array( array( 'id' => null ), array( 'id' => 0 ), array( 'id' => 5, 'type' => 'archive' ) ) );
expect_audit_perf( ! $primes, 'no post cache on archive and home rows' );
audit_prime_visible( array( array( 'id' => 2 ), array( 'id' => 2 ), array( 'id' => 6 ), array( 'id' => null ) ) );
expect_audit_perf( array( array( array( 2, 6 ), false, true ) ) === $primes, 'only visible unique post IDs, no extra term prefetch' );
echo "Audit performance: $checks passed\n";
