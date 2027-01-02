<?php
/**
 * Access check: public routes answer only for published items, or for people who may edit them.
 *
 * Run from the site root:  wp eval-file wp-content/plugins/product-roadmap/bin/check-item-access.php
 * Exits non-zero on any failure. Uses its own users, items and votes and removes
 * them again. Covers comments, new comment, vote, single changelog and, when Pro
 * is active, the timeline, each as visitor, member and editor. Also what an item or a
 * changelog entry with a password still shows: its title, and nothing else that was written.
 *
 * @package product-roadmap
 */

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'Roadmap_API' ) ) {
	fwrite( STDERR, "Run with: wp eval-file <this file>\n" );
	exit( 1 );
}

require_once ABSPATH . 'wp-admin/includes/user.php';

add_filter( 'pre_wp_mail', '__return_true' );
add_filter( 'wp_is_comment_flood', '__return_false', 99 ); // Many comments in one second here.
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

// The owner's switches: Allow comments on one item, comment approval, and User Suggestions.
wp_set_current_user( $users['member'] );
$say = static fn( $text ) => $call( 'POST', '/comment', array( 'item_id' => $posts['published'], 'content' => $text ) );
$fired = 0;
add_action( 'roadmap_comment_submitted', static function () use ( &$fired ) { ++$fired; } );
add_filter( 'pre_option_comment_moderation', static fn() => '1' );
$held = $say( 'Hold me' );
$report( 'approval on: the comment waits', 201 === $held->get_status() && false === $held->get_data()['approved'] && 'unapproved' === wp_get_comment_status( $held->get_data()['comment_id'] ), wp_json_encode( $held->get_data() ) );
$report( 'approval on: nobody is told it was posted', 0 === $fired, $fired );
remove_all_filters( 'pre_option_comment_moderation' );
add_filter( 'pre_option_comment_previously_approved', static fn() => '0' );
$shown = $say( 'Show me' );
$report( 'approval off: shown at once, with the name', 201 === $shown->get_status() && true === $shown->get_data()['approved'] && '' !== get_comment( $shown->get_data()['comment_id'] )->comment_author && 1 === $fired, wp_json_encode( $shown->get_data() ) );
$report( 'the same comment twice is refused', 409 === $say( 'Show me' )->get_status() );
wp_update_post( array( 'ID' => $posts['published'], 'comment_status' => 'closed' ) );
$got = $say( 'Too late' );
$report( 'Allow comments off: refused', 403 === $got->get_status() && 'comment_closed' === $got->get_data()['code'], $got->get_status() );
$report( 'the board knows comments are closed', false === $call( 'GET', '/items/' . $posts['published'] )->get_data()['comments_open'] );
wp_update_post( array( 'ID' => $posts['published'], 'comment_status' => 'open' ) );
foreach ( array( 1, 0 ) as $on ) {
	$switch = static fn( $value ) => array_merge( (array) $value, array( 'enable_suggestions' => $on ) );
	add_filter( 'option_roadmap_global_settings', $switch, 99 );
	foreach ( array( 'member' => $on ? 201 : 403, 'editor' => 201 ) as $who => $want ) {
		wp_set_current_user( $users[ $who ] );
		$got = $call( 'POST', '/items', array( 'title' => "Added by $who", 'content' => 'x' ) );
		$report( "suggestions $on: $who adds an item", $want === $got->get_status(), $got->get_status() );
		if ( 201 === $got->get_status() ) {
			$posts[ "added-$who-$on" ] = $got->get_data()['id'];
		}
	}
	wp_set_current_user( $users['member'] );
	$got = $call( 'PUT', '/items/' . $posts['own'], array( 'title' => "Own item $on" ) )->get_status();
	$report( "suggestions $on: a member edits their own item", 200 === $got, $got );
	remove_filter( 'option_roadmap_global_settings', $switch, 99 );
}

// Password: the title may be read, the text, the comments and the list of changes may not.
$secret = 'zebra-quartz';
$term   = wp_insert_term( 'Access check', 'roadmap_product', array( 'slug' => 'access-check' ) );
foreach ( array( 'locked' => 'roadmap_item', 'log_locked' => 'roadmap_changelog' ) as $key => $type ) {
	$make( $key, $type, 'publish' );
	wp_update_post( array( 'ID' => $posts[ $key ], 'post_content' => $secret, 'post_password' => 'let-me-in' ) );
	wp_set_object_terms( $posts[ $key ], 'access-check', 'roadmap_product' );
}
foreach ( array( '_roadmap_completion_notes', '_roadmap_external_link', '_roadmap_github_issue' ) as $key ) {
	update_post_meta( $posts['locked'], $key, "https://example.com/$secret" );
}
update_post_meta( $posts['log_locked'], '_changelog_release_date', '2031-01-01' );
update_post_meta( $posts['log_locked'], '_changelog_items', array( array( 'type' => 'fix', 'description' => $secret ) ) );
wp_insert_comment( array( 'comment_post_ID' => $posts['locked'], 'comment_content' => $secret, 'comment_approved' => 1, 'user_id' => $users['member'] ) );
$third  = static fn( $item ) => $item + array( 'custom_fields' => array( 'note' => array( 'label' => 'Note', 'type' => 'text', 'value' => 'zebra-quartz' ) ) );
add_filter( 'roadmap_api_format_item', $third, 99 );

$render = static function ( $key ) use ( $posts ) {
	$query = new WP_Query( array( 'p' => $posts[ $key ], 'post_type' => get_post_type( $posts[ $key ] ) ) );
	$old   = array( $GLOBALS['wp_query'], $GLOBALS['post'] ?? null );

	$GLOBALS['wp_query'] = $query;
	ob_start();
	include dirname( __DIR__ ) . '/templates/single-' . $query->query['post_type'] . '.php';
	$html = ob_get_clean();
	list( $GLOBALS['wp_query'], $GLOBALS['post'] ) = $old;
	return $html;
};
$quiet = static fn( $response ) => ! str_contains( (string) wp_json_encode( $response->get_data() ), $secret );
foreach ( $users as $who => $user_id ) {
	wp_set_current_user( $user_id );
	$editor = 'editor' === $who;
	$id     = $posts['locked'];
	$board  = $call( 'GET', '/items', array( 'product' => 'access-check' ) );
	$report( "$who: the board lists the item with a password", 1 === count( $board->get_data()['items'] ) && "Access check locked" === $board->get_data()['items'][0]['title'] );
	$report( "$who: its text is " . ( $editor ? 'there' : 'held back' ), ! $editor === $quiet( $board ), wp_json_encode( $board->get_data() ) );
	$found = $call( 'GET', '/items', array( 'product' => 'access-check', 'search' => $secret ) )->get_data()['total'];
	$report( "$who: search " . ( $editor ? 'finds' : 'does not find' ) . ' its text', (int) $editor === $found, $found );
	$comments = $call( 'GET', "/items/$id/comments" );
	$report( "$who: its comments", ( $editor ? 200 : 403 ) === $comments->get_status() && ! $editor === $quiet( $comments ), $comments->get_status() );
	$report( "$who: a vote on it", ( $editor ? 200 : 403 ) === $call( 'POST', '/vote', array( 'item_id' => $id ) )->get_status() );
	$report( "$who: a new comment on it", ( array( 'visitor' => 401, 'member' => 403, 'editor' => 201 ) )[ $who ] === $call( 'POST', '/comment', array( 'item_id' => $id, 'content' => 'x' ) )->get_status() );

	$log  = $posts['log_locked'];
	$core = new WP_REST_Request( 'GET', '/wp/v2/changelogs/' . $log );
	$logs = array(
		'changelog list'        => $call( 'GET', '/changelog', array( 'product' => 'main' ) + ( class_exists( 'Roadmap_Pro_API' ) ? array( 'product' => 'access-check' ) : array() ) ),
		'changelog entry'       => $call( 'GET', "/changelog/$log" ),
		'WordPress entry route' => rest_do_request( $core ),
	);
	if ( class_exists( 'Roadmap_Pro_API' ) ) {
		$logs['changelog by product'] = $call( 'GET', '/changelog/by-product/access-check' );
		$logs['member activity']      = $call( 'GET', '/users/' . $users['member'] . '/activity' );
	}
	foreach ( $logs as $label => $response ) {
		$report( "$who: $label holds back protected text", $editor || $quiet( $response ), wp_json_encode( $response->get_data() ) );
	}
	$html = do_shortcode( '[roadmap_changelog product="' . ( class_exists( 'Roadmap_Pro_API' ) ? 'access-check' : '' ) . '"]' );
	$report( "$who: changelog shortcode asks for the password", ! str_contains( $html, $secret ) && ( ! class_exists( 'Roadmap_Pro_API' ) || str_contains( $html, 'post-password-form' ) ), $html );
	foreach ( array( 'locked', 'log_locked' ) as $key ) {
		$html = $render( $key );
		$report( "$who: the page of $key asks for the password", ! str_contains( $html, $secret ) && str_contains( $html, 'post-password-form' ), wp_strip_all_tags( $html ) );
	}
}
remove_filter( 'roadmap_api_format_item', $third, 99 );
$data = $call( 'GET', '/items/' . $posts['published'] . '/comments' )->get_data();
$report( 'comment dates use the site format', get_comment_date( get_option( 'date_format' ), $data[0]['id'] ) === $data[0]['formatted_date'] );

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
wp_delete_term( $term['term_id'], 'roadmap_product' );
wp_delete_user( $users['member'] );
wp_delete_user( $users['editor'] );

printf( "\n%s: %d failure(s)\n", $failures ? 'FAILED' : 'OK', $failures );
exit( $failures ? 1 : 0 );
