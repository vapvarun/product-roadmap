<?php
/**
 * Board rules check: shortcode dates and products, Most Voted order, deleted statuses, demo lock and mail text.
 *
 * Run from the site root:  wp eval-file wp-content/plugins/product-roadmap/bin/check-board-rules.php
 * Exits non-zero on any failure. Removes what it adds. Needs a site without demo content.
 *
 * @package product-roadmap
 */

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'Roadmap_Shortcode' ) ) {
	fwrite( STDERR, "Run with: wp eval-file <this file>\n" );
	exit( 1 );
}

$failures = 0;
$report   = static function ( $label, $ok, $detail = '' ) use ( &$failures ) {
	$failures += $ok ? 0 : 1;
	printf( "%s  %s%s\n", $ok ? 'PASS' : 'FAIL', $label, $ok || '' === $detail ? '' : "  ($detail)" );
};
$config   = static fn( $html ) => preg_match( "/data-config='([^']*)'/", $html, $m ) ? (array) json_decode( html_entity_decode( $m[1] ), true ) : array();
wp_set_current_user( (int) get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] );

// Dates.
$board = $config( do_shortcode( '[roadmap date_from="2027-02-30" date_to="2027-02-28"]' ) );
$report( 'a date that does not exist is dropped, a real one stays', array( '', '2027-02-28' ) === array( $board['date_from'], $board['date_to'] ), wp_json_encode( array( $board['date_from'], $board['date_to'] ) ) );

// Products.
if ( defined( 'ROADMAP_PRO_ACTIVE' ) && ROADMAP_PRO_ACTIVE ) {
	$default = $config( do_shortcode( '[roadmap]' ) )['product'];
	$term    = wp_insert_term( 'Rules check', 'roadmap_product', array( 'slug' => 'rules-check' ) )['term_id'];
	$html    = do_shortcode( '[roadmap product="no-such-product"]' );
	$report( 'an unknown product shows the default one and tells the editor', $default === $config( $html )['product'] && str_contains( $html, 'no-such-product' ), $config( $html )['product'] );
	$report( 'a pasted curly quote finds its product', 'rules-check' === $config( do_shortcode( '[roadmap product=”rules-check”]' ) )['product'] );
	wp_delete_term( $term, 'roadmap_product' );
}

// Most Voted: an item without a votes row, but with a date, comes after the voted ones.
$made = array();
foreach ( array( 'five' => 5, 'forty' => 40, 'none' => null ) as $name => $votes ) {
	$made[ $name ] = wp_insert_post( array( 'post_type' => 'roadmap_item', 'post_status' => 'publish', 'post_title' => "Rules check $name", 'post_excerpt' => '' ) );
	wp_set_object_terms( $made[ $name ], 'main', 'roadmap_product' );
	null === $votes ? update_post_meta( $made[ $name ], '_roadmap_target_date', '2026-10-15' ) : update_post_meta( $made[ $name ], '_roadmap_votes', $votes );
}
$request = new WP_REST_Request( 'GET', '/roadmap/v1/items' );
$request->set_query_params( array( 'product' => 'main', 'sort' => 'votes', 'per_page' => 50, 'search' => 'Rules check' ) );
$ids = wp_list_pluck( rest_do_request( $request )->get_data()['items'], 'id' );
$report( 'Most Voted is by votes, an item without votes last', array( $made['forty'], $made['five'], $made['none'] ) === $ids, wp_json_encode( $ids ) );
array_map( static fn( $id ) => wp_delete_post( $id, true ), $made );

// Deleted statuses stay deleted.
$before = get_terms( array( 'taxonomy' => 'roadmap_status', 'hide_empty' => false ) );
$gone   = array_filter( $before, static fn( $term ) => in_array( $term->slug, array( 'under-review', 'on-hold' ), true ) && ! $term->count );
$saved  = get_option( 'roadmap_global_settings' );
if ( 2 === count( $gone ) ) {
	foreach ( $gone as $term ) {
		wp_delete_term( $term->term_id, 'roadmap_status' );
	}
	$back = static fn() => array_values( array_filter( array( 'under-review', 'on-hold' ), static fn( $slug ) => (bool) term_exists( $slug, 'roadmap_status' ) ) );
	update_option( 'roadmap_terms_version', '1.8.2' );
	( new ReflectionMethod( 'Roadmap_CPT', 'maybe_insert_default_terms' ) )->invoke( Roadmap_CPT::get_instance() );
	$report( 'an update leaves deleted statuses deleted', array() === $back(), implode( ', ', $back() ) );
	update_option( 'roadmap_global_settings', array( 'suggestion_default_status' => 'under-review', 'default_status' => 'under-review', 'enable_suggestions' => true ) + (array) $saved );
	$request = new WP_REST_Request( 'POST', '/roadmap/v1/suggest' );
	$request->set_body_params( array( 'title' => 'Rules check idea', 'description' => 'Text' ) );
	rest_do_request( $request );
	$idea   = get_posts( array( 'post_type' => 'roadmap_item', 'title' => 'Rules check idea', 'post_status' => 'any', 'numberposts' => 1 ) );
	$status = $idea ? wp_get_post_terms( $idea[0]->ID, 'roadmap_status', array( 'fields' => 'slugs' ) ) : array();
	$report( 'a suggestion gets a status that exists', array() === $back() && 1 === count( $status ), wp_json_encode( array( $back(), $status ) ) );
	$idea && wp_delete_post( $idea[0]->ID, true );
	update_option( 'roadmap_global_settings', $saved );
	foreach ( $gone as $term ) {
		wp_insert_term( $term->name, 'roadmap_status', array( 'slug' => $term->slug ) );
	}
	delete_option( 'roadmap_terms_version' );
	wp_delete_term( get_term_by( 'slug', 'on-hold', 'roadmap_status' )->term_id, 'roadmap_status' );
	( new ReflectionMethod( 'Roadmap_CPT', 'maybe_insert_default_terms' ) )->invoke( Roadmap_CPT::get_instance() );
	$report( 'a new site gets all statuses', array( 'under-review', 'on-hold' ) === $back(), implode( ', ', $back() ) );
} else {
	echo "SKIP  deleted statuses: Under Review or On Hold is in use here\n";
}

// Demo: a second request while one is adding.
if ( Roadmap_Demo::state()['present'] ) {
	echo "SKIP  demo lock: demo content is on this site\n";
} else {
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	WP_Upgrader::create_lock( 'roadmap_demo', MINUTE_IN_SECONDS );
	$answer = Roadmap_Demo::seed();
	$report( 'a second demo import at the same moment is refused', is_wp_error( $answer ) && 0 === Roadmap_Demo::state()['counts']['items'] );
	WP_Upgrader::release_lock( 'roadmap_demo' );
	Roadmap_Demo::remove();
	$answer = Roadmap_Demo::seed();
	$again  = Roadmap_Demo::seed();
	$report( 'the next one adds it, once', 12 === count( $answer['created']['items'] ?? array() ) && array() === ( $again['created']['items'] ?? null ), wp_json_encode( $answer ) );
	Roadmap_Demo::remove();
}

// Mail text.
$mail = ( new ReflectionMethod( 'Roadmap_Notifications', 'mail_text' ) )->invoke( null, 'R&amp;D &lt;a href="https://x.test"&gt;x&lt;/a&gt; 3 &lt; 5 I <3 it' );
$report( 'a typed tag never becomes one in a mail', 'R&D < a href="https://x.test">x< /a> 3 < 5 I <3 it' === $mail, $mail );

printf( "\n%s: %d failure(s)\n", $failures ? 'FAILED' : 'OK', $failures );
exit( $failures ? 1 : 0 );
