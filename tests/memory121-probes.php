<?php
/** Test the actual memory planner without WordPress, network requests or database writes. */
if ( 'cli' !== PHP_SAPI ) { exit( 2 ); }
define( 'ABSPATH', __DIR__ );
define( 'MB_IN_BYTES', 1048576 );
use LocalSearchSEO as L;

class WP_Error {
	private $code;
	private $message;
	public function __construct( $code, $message ) {
		$this->code = $code;
		$this->message = $message;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}
require dirname( __DIR__ ) . '/local-search-seo/includes/audit.php';

$count = 0;
function verify_scan_memory( $condition, $label ) {
	if ( ! $condition ) { throw new RuntimeException( $label ); }
	++$GLOBALS['count'];
}

$mib = MB_IN_BYTES;
$ids = range( 1, 352 );
$sizes = array_fill_keys( range( 61, 165 ), (object) array( 'bytes' => 161024 ) );
$heavy = range( 61, 85 );
$small = L\audit_batch_prefix( $heavy, $sizes, 4 * $mib, 64 * $mib );
$large = L\audit_batch_prefix( $heavy, $sizes, 68 * $mib, 128 * $mib );
verify_scan_memory( is_array( $small ) && count( $small ) > 0 && count( $small ) <= 4, '64 MiB server with 60 MiB already allocated makes bounded progress' );
verify_scan_memory( $large === $heavy && count( $large ) > count( $small ), '128 MiB leaves room for the previous batch size' );
verify_scan_memory( array() === L\audit_batch_prefix( array(), array(), 0 ), 'no work' );
verify_scan_memory( $large === L\audit_batch_prefix( $heavy, $sizes, PHP_INT_MAX ), 'unlimited request preserves the scan cap' );
foreach ( array( 0, $mib, 2 * $mib ) as $free ) {
	$err = L\audit_batch_prefix( array( 67 ), $sizes, $free, 64 * $mib );
	verify_scan_memory( $err instanceof WP_Error && 'audit_memory' === $err->get_error_code(), 'protect commit and response memory' );
	verify_scan_memory( false !== strpos( $err->get_error_message(), '#67' ) && false !== strpos( $err->get_error_message(), '64.0 MiB' ), 'show blocker and PHP budget' );
}
foreach ( array( 4, 5, 8, 14, 68 ) as $free ) {
	$seen = array();
	while ( count( $seen ) < count( $ids ) ) {
		$candidates = array_slice( $ids, count( $seen ), 25 );
		$batch = L\audit_batch_prefix( $candidates, $sizes, $free * $mib );
		if ( ! is_array( $batch ) || ! $batch || $batch !== array_slice( $candidates, 0, count( $batch ) ) ) {
			throw new RuntimeException( 'planner must advance along a prefix' );
		}
		$seen = array_merge( $seen, $batch );
	}
	verify_scan_memory( $ids === $seen, 'all 352 pages in order including metadata-heavy pages' );
}
$sizes[62] = (object) array( 'bytes' => 1536 * 1024 );
verify_scan_memory( array( 61 ) === L\audit_batch_prefix( $heavy, $sizes, 4 * $mib ), 'commit smaller items first' );
verify_scan_memory( L\audit_batch_prefix( array_slice( $heavy, 1 ), $sizes, 4 * $mib ) instanceof WP_Error, 'never jump over a blocked item' );
verify_scan_memory( array( 62 ) === L\audit_batch_prefix( array( 62 ), $sizes, 16 * $mib ), 'same item is still eligible on retry' );
echo "Scan memory: $count passed\n";
