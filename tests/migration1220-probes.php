<?php
/** Offline migration tests. Use both foreign metadata and the values as stored by WordPress. */
namespace LocalSearchSEO;

if ( 'cli' !== PHP_SAPI ) { exit; }
define( 'ABSPATH', __DIR__ );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'ARRAY_A', 'ARRAY_A' );

class MigrationError {
	public $code;
	function __construct( $code, $message ) { $this->code = $code; }
}
class_alias( MigrationError::class, 'WP_Error' );
require dirname( __DIR__ ) . '/local-search-seo/includes/seo-migration.php';

function expect_migration( $ok, string $why ) {
	if ( ! $ok ) { throw new \RuntimeException( $why ); }
	++$GLOBALS['passed'];
}
function seo_suite_names() { return array( 'yoast' => 'Yoast SEO', 'rank' => 'Rank Math', 'seopress' => 'SEOPress', 'tsf' => 'The SEO Framework', 'aioseo' => 'All in One SEO', 'slim' => 'Slim SEO' ); }
function seo_conflict_sources() { return $GLOBALS['active']; }
function current_user_can( $cap ) { return 'manage_options' === $cap && $GLOBALS['admin']; }
function bulk_content_eligible( $id ) { return 1 <= $id && 20 >= $id; }
function get_post_meta( $id, $key, $single ) { return $GLOBALS['old'][ $id ][ $key ] ?? array(); }
function meta_value( $id, $field ) { return $GLOBALS['here'][ $id ][ $field ] ?? ''; }
function text_override( $id, $field ) { return $GLOBALS['override'][ $id ][ $field ] ?? ''; }
function get_the_title( $id ) { return 'Sample ' . $id; }
function get_permalink( $id ) { return 'https://example.invalid/' . $id . '/'; }
function inspection_scope( $v ) { return 0 === strpos( $v, 'https://example.invalid/' ); }
function seo_plain_text( $v ) { return trim( strip_tags( $v ) ); }
function maybe_serialize( $value ) { return is_array( $value ) ? serialize( $value ) : $value; }
function wp_json_encode( $v, $flags ) { return json_encode( $v, $flags ); }
function wp_generate_uuid4() { return 'preview-id'; }
function bulk_effective( $id, $field, $value ) { return '' !== $value ? $value : 'default'; }
function editor_output_route( $id, $field ) { return implode( ' + ', seo_conflict_sources() ); }
function bulk_preview_key( $token ) { return 'current-user-' . $token; }
function set_transient( $key, $value, $time ) {
	expect_migration( 'current-user-preview-id' === $key && 1800 === $time, 'per-user 30 minute preview' );
	$GLOBALS['preview'] = $value;
	return true;
}

$wpdb = new class {
	public $postmeta = 'meta', $last_error = '', $for_update = false;
	function prepare( $sql, $args ) {
		if ( substr_count( $sql, '%s' ) + 1 !== count( $args ) ) { throw new \Exception( 'source key mismatch' ); }
		$this->for_update = false !== strpos( $sql, 'FOR UPDATE' );
		return $args;
	}
	function get_results( $keys, $mode ) {
		$id = array_shift( $keys );
		$rows = array();
		foreach ( $keys as $key ) {
			foreach ( get_post_meta( $id, $key, false ) as $value ) {
				$rows[] = array( 'meta_key' => $key, 'meta_value' => (string) maybe_serialize( $value ) );
			}
		}
		return $rows;
	}
};
$passed = 0;
$admin = true;
$active = $old = $here = $override = $preview = array();
$plan = array( 'ids' => array( '1' ), 'fields' => array_keys( migration_labels() ), 'vendor' => 'yoast' );
$cases = array(
	'yoast' => array( '_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_yoast_wpseo_canonical', '_yoast_wpseo_meta-robots-noindex', '1' ),
	'rank' => array( 'rank_math_title', 'rank_math_description', 'rank_math_canonical_url', 'rank_math_robots', array( 'noindex' ) ),
	'seopress' => array( '_seopress_titles_title', '_seopress_titles_desc', '_seopress_robots_canonical', '_seopress_robots_index', 'yes' ),
	'tsf' => array( '_genesis_title', '_genesis_description', '_genesis_canonical_uri', '_genesis_noindex', '1' ),
);
foreach ( $cases as $vendor => $set ) {
	list( $title, $description, $canonical, $index, $value ) = $set;
	$old[1] = array( $title => array( 'Drawing guide' ), $description => array( 'How to draw' ), $canonical => array( get_permalink( 3 ) ), $index => array( $value ) );
	$original = $old;
	$active = array();
	$plan['vendor'] = $vendor;
	expect_migration( 'preview-id' === migration_preview( $plan ), 'inactive source remains readable' );
	expect_migration( array_column( $preview, 'after' ) === array( 'Drawing guide', 'How to draw', get_permalink( 3 ), '1' ), 'literal values ' . $vendor );
	expect_migration( $old === $original && ! $here && '' === $preview[0]['route'], 'no planned changes written' );
	foreach ( $preview as $row ) {
		expect_migration( $row['source_url'] === get_permalink( 1 ) && migration_source_current( 1, $row, false ) && $wpdb->for_update, 'lock originals on apply' );
		expect_migration( migration_source_current( 1, $row, true ) && ! $wpdb->for_update, 'sqlite transaction' );
	}
	$active = array( $vendor => seo_suite_names()[ $vendor ] );
	expect_migration( ! migration_source_current( 1, $preview[0], true ), 'active set change invalidates pending preview' );
	expect_migration( 'preview-id' === migration_preview( $plan ) && $preview[0]['route'] === $active[ $vendor ], 'preview during temporary coexistence' );
	$old[1][ $title ] = array( 'New title' );
	expect_migration( ! migration_source_current( 1, $preview[0], true ) && migration_source_current( 1, $preview[1], true ), 'source changed, other field eligible' );
	$old[1][ $title ] = array( 'Drawing guide', 'Drawing guide' );
	expect_migration( ! migration_source_current( 1, $preview[0], true ) && migration_values( 1, $vendor )['title']['skip'], 'multiple source values' );
	$old[1][ $title ] = array( '%%title%%' );
	$old[1][ $description ] = array( '<b>description</b>' );
	$old[1][ $canonical ] = array( 'https://other.invalid/item/' );
	$old[1][ $index ] = array( 'index' );
	expect_migration( migration_preview( $plan ) instanceof MigrationError, 'templates, markup, offsite URLs and positive index skipped' );
	$old = $original;
	$here[1]['title'] = 'New site title';
	$override[1]['description'] = 'Homepage fields';
	expect_migration( 'preview-id' === migration_preview( $plan ) && array_column( $preview, 'field' ) === array( 'canonical','noindex' ), 'preserve custom/home fields' );
	$here = $override = array();
	foreach ( migration_robot_keys( $vendor ) as $flag ) {
		$old[1][ $flag ] = array( '1' );
		expect_migration( ! migration_source_current( 1, $preview[1], true ), 'reject changed robots flags' );
		expect_migration( '' !== migration_values( 1, $vendor )['noindex']['skip'], 'no partial migration of robots directives' );
		unset( $old[1][ $flag ] );
	}
}
expect_migration( ! migration_noindex( 1, 'tsf', '-1' ) && ! migration_noindex( 1, 'yoast', '2' ), 'force-index must not become noindex' );
expect_migration( ! migration_noindex( 1, 'rank', array( 'noindex', 'nofollow' ) ) && ! migration_noindex( 1, 'seopress', 'index' ), 'reject unsupported directives' );
$admin = false;
expect_migration( migration_preview( $plan ) instanceof MigrationError, 'administrator required' );
$admin = true;
foreach ( array( array(), range( 1, 21 ), array( array( 1 ) ), array( 1, '1' ), array( -1 ), array( 21 ), array( '1x' ), array( true ), array( 0 ) ) as $ids ) {
	expect_migration( migration_preview( array( 'ids' => $ids ) + $plan ) instanceof MigrationError, 'bad ID / count / eligibility' );
}
foreach ( array( 'other', 'aioseo', 'slim', '', 'custom', array() ) as $vendor ) {
	expect_migration( migration_preview( array( 'vendor' => $vendor ) + $plan ) instanceof MigrationError, 'no arbitrary meta keys' );
}
foreach ( array( array(), 'noindex', array( 'robots' ), array( 'description', array() ) ) as $fields ) {
	expect_migration( migration_preview( array( 'fields' => $fields ) + $plan ) instanceof MigrationError, 'invalid fields' );
}
foreach ( range( 1, 20 ) as $id ) { $old[ $id ] = $old[1]; }
expect_migration( 'preview-id' === migration_preview( array( 'ids' => range( 1, 20 ) ) + $plan ) && 80 === count( $preview ), '20 rows x 4 independently checked fields' );
$wpdb->last_error = 'read failed';
$aborted = false;
try { migration_source_current( 1, $preview[0], false ); } catch ( \RuntimeException $e ) { $aborted = true; }
expect_migration( $aborted, 'source read error aborts whole batch' );
echo "Migration inventory and transaction guard: $passed passed\n";
