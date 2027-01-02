<?php
/**
 * With a page at /roadmap/, products open at /roadmap/<product>/ as soon as they are added, renamed or deleted.
 * Throwaway site only: wp eval-file bin/check-product-address.php
 *
 * @package Product_Roadmap
 */

// phpcs:disable -- command line tool.
$pages = array( wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Roadmap', 'post_name' => 'roadmap' ) ) );
$found = function ( $path ) {
	global $wp_rewrite;
	$asked = (bool) get_option( 'roadmap_flush_rewrite_rules' );
	if ( $asked ) { // What the next request does.
		delete_option( 'roadmap_flush_rewrite_rules' );
		$wp_rewrite->extra_rules_top = array_filter( $wp_rewrite->extra_rules_top, fn( $rule ) => ! str_starts_with( $rule, '^roadmap/' ), ARRAY_FILTER_USE_KEY );
		( new ReflectionClass( 'Roadmap_CPT' ) )->newInstanceWithoutConstructor()->add_rewrite_rules();
		flush_rewrite_rules( false );
	}
	foreach ( $wp_rewrite->wp_rewrite_rules() as $rule => $query ) {
		if ( preg_match( "#^$rule#", $path ) ) {
			return str_contains( $query, 'roadmap_product=' );
		}
	}
	return false;
};
$found( '' );
$tests = array();
$one   = wp_insert_term( 'Zz Desk app', 'roadmap_product' )['term_id'];
$tests['a new product opens']     = $found( 'roadmap/zz-desk-app' );
wp_update_term( $one, 'roadmap_product', array( 'slug' => 'zz-desk-two' ) );
$tests['a renamed product opens'] = $found( 'roadmap/zz-desk-two' ) && ! $found( 'roadmap/zz-desk-app' );
$two   = wp_insert_term( 'Приложение', 'roadmap_product' )['term_id'];
$slug  = get_term( $two )->slug;
$tests['a non-Latin product opens, in both spellings'] = $found( "roadmap/$slug" ) && $found( 'roadmap/' . strtoupper( $slug ) );
$pages[] = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Own', 'post_name' => 'zz-desk-two', 'post_parent' => $pages[0] ) );
$tests['a page of the owner at that address wins'] = ! $found( 'roadmap/zz-desk-two' );
wp_delete_term( $one, 'roadmap_product' );
$tests['a deleted product asks for new addresses'] = (bool) get_option( 'roadmap_flush_rewrite_rules' );
wp_delete_term( $two, 'roadmap_product' );
array_map( fn( $id ) => wp_delete_post( $id, true ), $pages );
foreach ( $tests as $what => $ok ) {
	echo $ok ? 'ok   ' : 'FAIL ', $what, "\n";
}
exit( in_array( false, $tests, true ) ? 1 : 0 );
