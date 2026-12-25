<?php
// CLI-only tests of the portable CSV codec; the WP suite tests the real upload and database.
namespace LocalSearchSEO;
if ( PHP_SAPI !== 'cli' ) { exit( 2 ); }
define( 'ABSPATH', __DIR__ );
function transfer_fields() { return array( 'title' => '标题', 'description' => '描述' ); }
function get_permalink( $id ) { return 'https://example.org/' . $id; }
function bulk_eligible( $id ) { return $id > 0; }
function transfer_error( $msg ) { return $msg; }
require dirname( __DIR__ ) . '/local-search-seo/includes/seo-csv.php';
set_error_handler( static function ( $level, $msg ) { throw new \ErrorException( $msg, 0, $level ); } );
$start = "id,url,title,description\r\n";
$line = "1,https://example.org/1,\"春天,旅行\",\"第一行\n第二行\"";
$data = array();
$original = setlocale( LC_CTYPE, 0 );
foreach ( array( '', "\n", "\r\n", "\r\n\r\n" ) as $i => $ending ) {
	$rows = csv_read_pages( "\xEF\xBB\xBF" . $start . $line . $ending );
	$data[ 'eof' . $i ] = is_array( $rows ) && count( $rows ) === 1 && '春天,旅行' === $rows[0]['values']['title'] && "第一行\n第二行" === $rows[0]['values']['description'];
}
$set = $start;
foreach ( range( 1, 500 ) as $id ) { $set .= "$id,https://example.org/$id,title,desc\n"; }
$data['up_to_500'] = count( csv_read_pages( $set ) ) === 500;
$data['too_many'] = is_string( csv_read_pages( $set . "501,https://example.org/501,title,desc\n" ) );
$data['duplicate_column'] = is_string( csv_read_pages( "id,url,title,title\n" . $line ) );
$data['bad_encoding'] = is_string( csv_read_pages( $start . "\xff\xff" ) );
$data['bad_formula'] = is_string( csv_read_pages( $start . "1,https://example.org/1,=2+2,desc" ) );
$data['allowed_quote'] = "'=2+2" === csv_safe_cell( '=2+2' );
$data['mismatched_url'] = is_string( csv_read_pages( $start . "1,https://example.org/2,title,desc" ) );
$data['mismatched_fields'] = is_string( csv_read_pages( $start . "1,https://example.org/1,title" ) );
$data['locale_restored'] = $original === setlocale( LC_CTYPE, 0 );
echo json_encode( $data, JSON_PRETTY_PRINT ), "\n";
exit( in_array( false, $data, true ) ? 1 : 0 );
