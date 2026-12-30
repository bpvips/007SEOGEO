<?php
/** Exercise the stored report readers without a WordPress installation or public requests. */
use LocalSearchSEO as SEO;

if ( PHP_SAPI !== 'cli' ) { exit( 2 ); }
define( 'ABSPATH', __DIR__ );
$inc = dirname( __DIR__ ) . '/local-search-seo/includes/';
require $inc . 'coverage.php';
require $inc . 'coverage-screen.php';
require $inc . 'site-links.php';

$checks = 0;
$user = 23;
$external = $installing = false;
$parts = $expired = $filtered = $reads = $primed = array();

function expect_coverage( $ok, $case ) {
	if ( ! $ok ) { throw new RuntimeException( $case ); }
	++$GLOBALS['checks'];
}
function get_current_user_id() { return $GLOBALS['user']; }
function wp_using_ext_object_cache() { return $GLOBALS['external']; }
function wp_installing() { return $GLOBALS['installing']; }
function get_transient( $name ) {
	global $parts, $expired, $filtered, $reads;
	$reads[] = $name;
	if ( isset( $filtered[ $name ] ) ) { return $filtered[ $name ]; }
	return isset( $expired[ $name ] ) ? false : ( $parts[ $name ] ?? false );
}

function fixture_coverage( $cursor, $legacy = false ) {
	global $parts, $expired, $filtered, $reads, $primed;
	$parts = $expired = $filtered = $reads = $primed = array();
	$state = array( 'run' => 'current', 'cursor' => $cursor );
	if ( ! $legacy ) { $state['links_version'] = 1; }
	$size = $legacy ? 32 : 8;
	for ( $i = 0; $i < $cursor; $i += $size ) {
		$key = 'llq_inspection_coverage_23_current_' . intdiv( $i, $size );
		// Include data beyond the current cursor in the final block.
		for ( $id = $i; $id < $i + $size; ++$id ) {
			$parts[ $key ][ $id ] = array( 'label' => "row $id", 'anchors' => array( 'data' => '[]' ) );
		}
	}
	return $state;
}

// Hosts lacking the optional bulk helper must retain normal transient reads.
$state = fixture_coverage( 9 );
expect_coverage( 9 === count( SEO\coverage_report( $state )[0] ) && ! $primed, 'no priming helper' );
if ( ! function_exists( 'wp_prime_option_caches' ) ) {
	function wp_prime_option_caches( $options ) {
		$GLOBALS['primed'][] = $options;
	}
}

foreach ( array( false, true ) as $legacy ) {
	$size = $legacy ? 32 : 8;
	foreach ( array( 0, 1, $size, $size + 1, $size * 16, $size * 16 + 1, $size * 17 + 1, 2000 ) as $cursor ) {
		$state = fixture_coverage( $cursor, $legacy );
		$expected = array();
		foreach ( array_chunk( array_keys( $parts ), 16 ) as $batch ) {
			if ( 1 === count( $batch ) ) { continue; }
			$options = array();
			foreach ( $batch as $name ) {
				$options[] = '_transient_' . $name;
				$options[] = '_transient_timeout_' . $name;
			}
			$expected[] = $options;
		}
		foreach ( array( 'coverage', 'links' ) as $mode ) {
			$reads = $primed = array();
			$rows = 'links' === $mode ? iterator_to_array( SEO\site_link_rows( $state ) ) : SEO\coverage_report( $state )[0];
			$case = "$mode, $size per part, cursor $cursor";
			expect_coverage( $primed === $expected, 'bounded value and timeout keys: ' . $case );
			expect_coverage( $reads === array_keys( $parts ), 'normal transient reads: ' . $case );
			expect_coverage( $cursor === count( $rows ) && ( ! $cursor || $rows[ $cursor - 1 ]['label'] === 'row ' . ( $cursor - 1 ) ), 'cursor: ' . $case );
			expect_coverage( ! $rows || isset( $rows[0]['anchors'] ) === ( 'links' === $mode ), 'anchor ownership: ' . $case );
		}
	}
}

$state = fixture_coverage( 260 );
$iterator = SEO\site_link_rows( $state );
expect_coverage( ! $reads && ! $primed, 'creating the link iterator does not read the report' );
$iterator->current();
expect_coverage( 1 === count( $reads ) && 1 === count( $primed ) && 32 === count( $primed[0] ), 'do not prime later batches early' );
unset( $iterator );

foreach ( array( 'external', 'installing' ) as $mode ) {
	$state = fixture_coverage( 35 );
	$GLOBALS[ $mode ] = true;
	expect_coverage( 35 === count( SEO\coverage_report( $state )[0] ) && 35 === iterator_count( SEO\site_link_rows( $state ) ) && ! $primed, $mode );
	$GLOBALS[ $mode ] = false;
}

$state = fixture_coverage( 35 );
$keys = array_keys( $parts );
$expired[ $keys[0] ] = true;
unset( $parts[ $keys[1] ] );
$parts[ $keys[2] ] = 'invalid';
$filtered[ $keys[3] ] = array( 24 => array( 'label' => 'filtered' ) );
foreach ( array( SEO\coverage_report( $state )[0], iterator_to_array( SEO\site_link_rows( $state ) ) ) as $rows ) {
	expect_coverage( array_keys( $rows ) === array( 24, 32, 33, 34 ), 'expired, missing and malformed blocks omitted' );
	expect_coverage( 'filtered' === $rows[24]['label'], 'transient override respected' );
}
$user = 31;
$primed = array();
expect_coverage( ! SEO\coverage_report( $state )[0] && '_transient_llq_inspection_coverage_31_current_0' === $primed[0][0], 'user scope' );
$user = 23;
$state['run'] = 'next';
$primed = array();
expect_coverage( ! iterator_count( SEO\site_link_rows( $state ) ) && '_transient_llq_inspection_coverage_23_next_0' === $primed[0][0], 'run scope' );
echo "Stored coverage reads: $checks passed\n";
