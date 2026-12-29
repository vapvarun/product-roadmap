<?php
/**
 * Owner choices check: the product name from the setup wizard, and with Pro who may suggest ideas and
 * what an approved guest suggestion becomes.
 *
 * Run from the site root:  wp eval-file wp-content/plugins/product-roadmap/bin/check-owner-choices.php
 * Exits non-zero on any failure. Puts every setting and name back and removes what it made.
 *
 * @package product-roadmap
 */

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'Roadmap_Setup' ) ) {
	fwrite( STDERR, "Run with: wp eval-file <this file>\n" );
	exit( 1 );
}

add_filter( 'pre_wp_mail', '__return_true' );
wp_set_current_user( (int) get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] );

$failures = 0;
$report   = function ( $label, $ok, $detail = '' ) use ( &$failures ) {
	$failures += $ok ? 0 : 1;
	printf( "%s  %s%s\n", $ok ? 'PASS' : 'FAIL', $label, $ok ? '' : "  ($detail)" );
};

// The product name.
$product  = get_term_by( 'slug', get_option( 'roadmap_default_product', 'main' ), 'roadmap_product' );
$old_name = get_option( 'roadmap_product_name' );
$name_now = static fn() => wp_specialchars_decode( get_term( $product->term_id )->name, ENT_QUOTES );
$rename   = static fn( $name ) => wp_update_term( $product->term_id, 'roadmap_product', array( 'name' => $name ) );

delete_option( 'roadmap_product_name' );
$rename( 'Main Product' );
update_option( 'roadmap_product_name', 'Fox & Hound' );
$report( 'the name from setup reaches the product', 'Fox & Hound' === $name_now(), $name_now() );
$shown = wp_list_pluck( rest_do_request( '/roadmap/v1/settings' )->get_data()['products'] ?? array(), 'name' );
$report( 'and the board reads it as typed', in_array( 'Fox & Hound', $shown, true ), implode( ', ', $shown ) );
update_option( 'roadmap_product_name', 'Fox Trot' );
$report( 'a later change reaches it too', 'Fox Trot' === $name_now(), $name_now() );
$rename( 'Renamed by hand' );
update_option( 'roadmap_product_name', 'Something else' );
$report( 'a product renamed by hand keeps its name', 'Renamed by hand' === $name_now(), $name_now() );

false === $old_name ? delete_option( 'roadmap_product_name' ) : update_option( 'roadmap_product_name', $old_name );
$rename( wp_specialchars_decode( $product->name, ENT_QUOTES ) );

if ( class_exists( 'Roadmap_Pro_Guest_Suggestions' ) ) {
	$guests   = Roadmap_Pro_Guest_Suggestions::get_instance();
	$settings = get_option( 'roadmap_global_settings' );
	$allowed  = get_option( 'roadmap_pro_enable_guest_suggestions' );
	$save     = static fn( $changes ) => update_option( 'roadmap_global_settings', array_merge( Roadmap_Settings::get(), $changes ) );

	// One choice, two screens.
	foreach ( array( 'yes' => false, 'no' => true ) as $stored => $login ) {
		update_option( 'roadmap_pro_enable_guest_suggestions', $stored );
		$report( "Advanced '$stored' shows on General", Roadmap_Settings::get( 'suggestion_requires_login' ) === $login );
		$save( array( 'items_per_page' => 41 + (int) $login ) );
		$report( "saving another General setting keeps '$stored'", get_option( 'roadmap_pro_enable_guest_suggestions' ) === $stored );
		$save( array( 'suggestion_requires_login' => ! $login ) );
		$report( "changing it on General changes '$stored'", get_option( 'roadmap_pro_enable_guest_suggestions' ) !== $stored );
	}

	// Approving, both ways.
	$status = get_terms( array( 'taxonomy' => 'roadmap_status', 'hide_empty' => false, 'exclude' => array( (int) ( get_term_by( 'slug', Roadmap_Settings::default_status(), 'roadmap_status' )->term_id ?? 0 ) ) ) );
	$save( array( 'suggestion_default_status' => $status[0]->slug ) );
	$made    = array();
	$suggest = function ( $post_status = 'pending' ) use ( &$made ) {
		$made[] = $id = wp_insert_post( array( 'post_type' => 'guest_suggestion', 'post_status' => $post_status, 'post_title' => 'Check idea', 'meta_input' => array( '_suggestion_status' => 'pending' ) ) );
		return $id;
	};
	add_filter(
		'wp_redirect',
		static function () {
			throw new RuntimeException( 'redirect' );
		},
		0
	);
	$in_admin = function ( $id ) use ( $guests, &$made ) {
		$_GET = $_REQUEST = array( 'post' => $id, '_wpnonce' => wp_create_nonce( 'approve_guest_suggestion_' . $id ) );
		try {
			$guests->handle_approve_guest_suggestion();
		} catch ( RuntimeException $e ) {
			$made[] = $item = (int) get_post_meta( $id, '_converted_post_id', true );
			return $item;
		}
	};
	$by_rest = function ( $id ) use ( $guests, &$made ) {
		$request = new WP_REST_Request();
		$request->set_param( 'id', $id );
		$guests->approve_guest_suggestion( $request );
		$made[] = $item = (int) get_post_meta( $id, '_converted_post_id', true );
		return $item;
	};
	$slug = static fn( $item ) => wp_get_post_terms( $item, 'roadmap_status', array( 'fields' => 'slugs' ) )[0] ?? 'none';

	foreach ( array( 'the admin' => $in_admin, 'the API' => $by_rest ) as $way => $approve ) {
		$item = $approve( $suggest() );
		$report( "approved in $way: Default Status for Suggestions", $slug( $item ) === $status[0]->slug, $slug( $item ) );
		$report( "approved in $way: marked as suggested", 'suggestion' === get_post_meta( $item, '_roadmap_source', true ) );

		$id = $suggest();
		wp_set_object_terms( $id, $status[1]->slug, 'roadmap_status' );
		$item = $approve( $id );
		$report( "approved in $way: a status picked on the suggestion stays", $slug( $item ) === $status[1]->slug, $slug( $item ) );
	}

	$offers = static fn( $id ) => isset( $guests->add_guest_suggestion_actions( array(), get_post( $id ) )['approve_convert'] );
	$id     = $suggest( 'publish' );
	$report( 'a suggestion published by mistake can be approved', $offers( $id ) && 'publish' === get_post_status( $in_admin( $id ) ) );
	wp_untrash_post( $id );
	$report( 'an approved one is not offered twice', ! $offers( $id ) );
	$report( 'nobody can publish a suggestion itself', ! current_user_can( get_post_type_object( 'guest_suggestion' )->cap->publish_posts ) );

	foreach ( array_filter( $made ) as $id ) {
		wp_delete_post( $id, true );
	}
	false === $settings ? delete_option( 'roadmap_global_settings' ) : update_option( 'roadmap_global_settings', $settings );
	false === $allowed ? delete_option( 'roadmap_pro_enable_guest_suggestions' ) : update_option( 'roadmap_pro_enable_guest_suggestions', $allowed );
}

echo $failures ? "\nFAILED: $failures failure(s)\n" : "\nOK\n";
exit( $failures ? 1 : 0 );
