<?php
/**
 * Order check: statuses come out in workflow order, custom ones between active and finished.
 *
 * Run from the site root:  wp eval-file wp-content/plugins/product-roadmap/bin/check-status-order.php
 * Exits non-zero on any failure. Adds one test status and removes it again.
 *
 * @package product-roadmap
 */

if ( ! defined( 'ABSPATH' ) || ! taxonomy_exists( 'roadmap_status' ) ) {
	fwrite( STDERR, "Run with: wp eval-file <this file>\n" );
	exit( 1 );
}

$failures = 0;
$report   = static function ( $label, $actual, $expected ) use ( &$failures ) {
	$ok        = $actual === $expected;
	$failures += $ok ? 0 : 1;
	printf( "%s  %s: %s\n", $ok ? 'PASS' : 'FAIL', $label, implode( ', ', $actual ) );
};

$custom  = wp_insert_term( 'Alpha order check', 'roadmap_status', array( 'slug' => 'alpha-order-check' ) );
$known   = array( 'under-review', 'planned', 'in-progress', 'alpha-order-check', 'on-hold', 'completed' );
$only    = static fn( $slugs ) => array_values( array_intersect( $slugs, $known ) );
$request = new WP_REST_Request( 'GET', '/roadmap/v1/settings' );

try {
	$report( 'get_terms()', $only( wp_list_pluck( get_terms( array( 'taxonomy' => 'roadmap_status', 'hide_empty' => false ) ), 'slug' ) ), $known );
	$report( 'REST settings, which the board reads', $only( wp_list_pluck( rest_do_request( $request )->get_data()['statuses'], 'slug' ) ), $known );
	$by_name = get_terms( array( 'taxonomy' => 'roadmap_status', 'hide_empty' => false, 'orderby' => 'name', 'fields' => 'names' ) );
	$sorted  = $by_name;
	sort( $sorted, SORT_FLAG_CASE | SORT_STRING );
	$report( 'an explicit order still wins', $by_name, $sorted );
} finally {
	wp_delete_term( $custom['term_id'], 'roadmap_status' );
}

printf( "\n%s: %d failure(s)\n", $failures ? 'FAILED' : 'OK', $failures );
exit( $failures ? 1 : 0 );
