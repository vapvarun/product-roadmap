<?php
/**
 * Item check: every REST route that writes an item refuses a title with nothing in it, and items
 * carry dates in the site's format and counts as numbers.
 *
 * Run from the site root:  wp eval-file wp-content/plugins/product-roadmap/bin/check-item-titles.php
 * Exits non-zero on any failure. Removes what it makes. Sends no mail.
 *
 * @package product-roadmap
 */

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'Roadmap_API' ) ) {
	fwrite( STDERR, "Run with: wp eval-file <this file>\n" );
	exit( 1 );
}

add_filter( 'pre_wp_mail', '__return_true' );
add_filter( 'pre_option_date_format', static fn() => 'd.m.Y' );
add_filter( 'option_roadmap_global_settings', static fn( $value ) => array_merge( (array) $value, array( 'enable_suggestions' => 1 ) ) );
wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID );

$failures = 0;
$report   = function ( $label, $ok, $detail = '' ) use ( &$failures ) {
	$failures += $ok ? 0 : 1;
	printf( "%s  %s%s\n", $ok ? 'PASS' : 'FAIL', $label, $ok ? '' : '  (' . wp_json_encode( $detail ) . ')' );
};
$call     = static function ( $method, $route, $params ) {
	$request = new WP_REST_Request( $method, '/roadmap/v1' . $route );
	array_map( array( $request, 'set_param' ), array_keys( $params ), $params );
	return rest_do_request( $request );
};
$count    = static fn() => (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->posts} WHERE post_type = 'roadmap_item'" ); // phpcs:ignore WordPress.DB

$new = $call( 'POST', '/items', array( 'title' => 'Title check', 'content' => 'Text', 'target_date' => '2031-02-01' ) );
$id  = $new->get_data()['id'];
$old = $count();
$report( 'an item with a title is saved', 201 === $new->get_status() );
$report( 'dates come in the site format', '01.02.2031' === ( $new->get_data()['target_date_label'] ?? '' ), $new->get_data() );
wp_insert_comment( array( 'comment_post_ID' => $id, 'comment_content' => 'One', 'comment_approved' => 1 ) );

foreach ( array( 'empty' => '', 'spaces' => '   ', 'a tag' => '<b></b>', 'a hard space' => "\u{00A0}\u{200B}" ) as $label => $title ) {
	foreach ( array( array( 'POST', '/items' ), array( 'PUT', "/items/$id" ), array( 'POST', '/suggest' ) ) as list( $method, $route ) ) {
		$got = $call( $method, $route, array( 'title' => $title, 'content' => 'Text', 'description' => 'Some words here' ) );
		$report( "$method " . strtok( substr( $route, 1 ), '/' ) . ", $label as title: 400", 400 === $got->get_status(), $got->get_data() );
	}
}
$report( 'nothing was saved', $old === $count() && 'Title check' === get_post( $id )->post_title );
$report( 'an update without a title keeps it', 200 === $call( 'PUT', "/items/$id", array( 'progress' => 10 ) )->get_status() && 'Title check' === get_post( $id )->post_title );
$edited = $call( 'PUT', "/items/$id", array( 'title' => 'Title 0', 'content' => 'New' ) )->get_data();
$report( 'an update saves title and text', 'Title 0' === $edited['title'] && 'New' === $edited['content'], $edited );
$typed  = $call( 'PUT', "/items/$id", array( 'content' => 'A &amp; B &lt;b onclick=x&gt;' ) )->get_data()['content'];
$report( 'typed markup stays text in the item window', 'A & B &lt;b onclick=x&gt;' === $typed, $typed );
$text   = "Boats where length < 5 m, it's \"useful\" & quick";
$edited = $call( 'PUT', "/items/$id", array( 'content' => $text ) )->get_data();
$report( 'the edit box shows the text as typed', $text === ( $edited['content_text'] ?? '' ), $edited['content_text'] ?? '' );
$again  = $call( 'PUT', "/items/$id", array( 'content' => $edited['content_text'] ?? '' ) )->get_data();
$report( 'saving the edit box unchanged keeps the text', $edited['content'] === $again['content'], $again['content'] );
$codes  = $call( 'PUT', "/items/$id", array( 'content' => 'Use &lt;b&gt; here' ) )->get_data()['content_text'] ?? '';
$report( 'typed codes for a tag are not lost by saving', 'Use &lt;b&gt; here' === $codes, $codes );
$report( 'the comment count is a number', 1 === $edited['comment_count'], $edited['comment_count'] );

foreach ( get_posts( array( 'post_type' => 'roadmap_item', 'post_status' => 'any', 'numberposts' => 50, 'fields' => 'ids', 'post__not_in' => array( $id ), 'date_query' => array( array( 'after' => '1 minute ago' ) ) ) ) as $extra ) {
	if ( ! preg_match( '/[^\p{Z}\p{C}]/u', get_post( $extra )->post_title ) ) {
		wp_delete_post( $extra, true );
	}
}
wp_delete_post( $id, true );

// A new item starts at its product's own Default Status (Pro), else the one from Settings.
$term = wp_insert_term( 'Status check', 'roadmap_product' );
update_term_meta( $term['term_id'], 'roadmap_product_settings', array( 'default_status' => 'on-hold' ) );
$pro  = defined( 'ROADMAP_PRO_ACTIVE' ) && ROADMAP_PRO_ACTIVE;
$made = $call( 'POST', '/items', array( 'title' => 'Status check', 'content' => '', 'product' => 'status-check' ) )->get_data();
$got  = wp_get_post_terms( $made['id'], 'roadmap_status', array( 'fields' => 'slugs' ) );
$want = $pro ? 'on-hold' : Roadmap_Settings::get( 'default_status' );
$report( "a new item of that product is $want", array( $want ) === $got, $got );
wp_delete_post( $made['id'], true );
wp_delete_term( $term['term_id'], 'roadmap_product' );

printf( "\n%s: %d failure(s)\n", $failures ? 'FAILED' : 'OK', $failures );
exit( $failures ? 1 : 0 );
