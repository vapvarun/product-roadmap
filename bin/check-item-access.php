<?php
/**
 * Access check: public routes answer only for published items, or for people who may edit them.
 *
 * Run from the site root:  wp eval-file wp-content/plugins/product-roadmap/bin/check-item-access.php
 * Exits non-zero on any failure. Uses its own users, items and votes and removes
 * them again. Covers comments, new comment, vote, single changelog and, when Pro
 * is active, the timeline, each as visitor, member and editor.
 *
 * @package product-roadmap
 */

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'Roadmap_API' ) ) {
	fwrite( STDERR, "Run with: wp eval-file <this file>\n" );
	exit( 1 );
}

require_once ABSPATH . 'wp-admin/includes/user.php';

add_filter( 'pre_wp_mail', '__return_true' );
add_filter(
	'option_roadmap_global_settings',
	static fn( $value ) => array_merge( (array) $value, array( 'enable_voting' => 1, 'allow_guest_voting' => 1, 'enable_comments' => 1 ) )
);
$_SERVER['REMOTE_ADDR'] = '203.0.113.' . wp_rand( 1, 250 );

$failures = 0;
$report   = function ( $label, $ok, $detail = '' ) use ( &$failures ) {
	if ( ! $ok ) {
		++$failures;
	}
	printf( "%s  %s%s\n", $ok ? 'PASS' : 'FAIL', $label, $ok ? '' : "  ($detail)" );
};

$call = function ( $method, $route, $params = array() ) {
	$request = new WP_REST_Request( $method, '/roadmap/v1' . $route );
	foreach ( $params as $key => $value ) {
		$request->set_param( $key, $value );
	}
	return rest_do_request( $request );
};

$users = array( 'visitor' => 0 );
foreach ( array( 'member' => 'subscriber', 'editor' => 'editor' ) as $who => $role ) {
	$users[ $who ] = wp_insert_user(
		array(
			'user_login' => 'rm-check-' . $who . '-' . wp_generate_password( 6, false ),
			'user_pass'  => wp_generate_password( 24 ),
			'role'       => $role,
		)
	);
}

$posts = array();
$make  = function ( $key, $type, $status, $author = 0 ) use ( &$posts ) {
	$posts[ $key ] = wp_insert_post(
		array(
			'post_type'    => $type,
			'post_status'  => $status,
			'post_title'   => "Access check $key",
			'post_content' => 'Access check.',
			'post_author'  => $author,
		)
	);
};
$make( 'published', 'roadmap_item', 'publish' );
$make( 'pending', 'roadmap_item', 'pending' );
$make( 'draft', 'roadmap_item', 'draft' );
$make( 'own', 'roadmap_item', 'pending', $users['member'] );
$make( 'post', 'post', 'publish' );
$make( 'log', 'roadmap_changelog', 'publish' );
$make( 'log_draft', 'roadmap_changelog', 'draft' );
foreach ( array( 'published', 'pending' ) as $key ) {
	update_post_meta( $posts[ $key ], '_roadmap_target_date', '2031-01-0' . ( 'pending' === $key ? 2 : 1 ) );
	foreach ( array( 'first', 'second', 'third' ) as $text ) {
		wp_insert_comment( array( 'comment_post_ID' => $posts[ $key ], 'comment_content' => $text, 'comment_approved' => 1 ) );
	}
}

foreach ( $users as $who => $user_id ) {
	wp_set_current_user( $user_id );
	$editor = 'editor' === $who;

	// key => may this reader see it?
	$items = array(
		'published' => true,
		'pending'   => $editor,
		'draft'     => $editor,
		'own'       => $editor || 'member' === $who,
		'post'      => false,
	);
	foreach ( $items as $key => $allowed ) {
		$id  = $posts[ $key ];
		$got = $call( 'GET', "/items/$id/comments" )->get_status();
		$report( "$who comments $key", ( $allowed ? 200 : 404 ) === $got, "got $got" );

		$got = $call( 'POST', '/vote', array( 'item_id' => $id ) )->get_status();
		$report( "$who vote $key", ( $allowed ? 200 : 404 ) === $got, "got $got" );

		$got  = $call( 'POST', '/comment', array( 'item_id' => $id, 'content' => "$who on $key" ) )->get_status();
		$want = 'visitor' === $who ? 401 : ( $allowed ? 201 : 404 );
		$report( "$who new comment $key", $want === $got, "got $got" );
	}

	$got = $call( 'GET', '/changelog/' . $posts['log'] )->get_status();
	$report( "$who changelog published", 200 === $got, "got $got" );
	$got = $call( 'GET', '/changelog/' . $posts['log_draft'] )->get_status();
	$report( "$who changelog draft", ( $editor ? 200 : 404 ) === $got, "got $got" );

	if ( class_exists( 'Roadmap_Pro_API' ) ) {
		$range    = array( 'start_date' => '2031-01-01', 'end_date' => '2031-01-02' );
		$response = $call( 'GET', '/timeline', $range );
		$ids      = wp_list_pluck( $response->get_data(), 'id' );
		$report( "$who timeline has the published item", in_array( $posts['published'], $ids, true ) );
		$report( "$who timeline item waiting for review", in_array( $posts['pending'], $ids, true ) === $editor, 'ids ' . implode( ',', $ids ) );
		$response = $call( 'GET', '/timeline', $range + array( 'per_page' => 1 ) );
		$report( "$who timeline page size", 1 === count( $response->get_data() ) && (string) ( $editor ? 2 : 1 ) === ( $response->get_headers()['X-WP-Total'] ?? '' ) );
	}
}

$report( 'a vote never touches another post type', ! metadata_exists( 'post', $posts['post'], '_roadmap_votes' ) );

// Lists: a page limit, a plain list as before, and totals in the headers.
wp_set_current_user( 0 );
$route = '/items/' . $posts['published'] . '/comments';
$total = count( $call( 'GET', $route )->get_data() );
$page  = $call( 'GET', $route, array( 'per_page' => 2, 'page' => 2 ) );
$report( 'comments page 2 of 2 per page', wp_is_numeric_array( $page->get_data() ) && min( 2, $total - 2 ) === count( $page->get_data() ), 'got ' . count( $page->get_data() ) );
$report( 'comments total in the header', (string) $total === ( $page->get_headers()['X-WP-Total'] ?? '' ) );
$report( 'comments page size is capped', 400 === $call( 'GET', $route, array( 'per_page' => 100000 ) )->get_status() );

global $wpdb;
foreach ( $posts as $id ) {
	$wpdb->delete( $wpdb->prefix . 'roadmap_votes', array( 'item_id' => $id ) );
	wp_delete_post( $id, true );
}
wp_delete_user( $users['member'] );
wp_delete_user( $users['editor'] );

printf( "\n%s: %d failure(s)\n", $failures ? 'FAILED' : 'OK', $failures );
exit( $failures ? 1 : 0 );
