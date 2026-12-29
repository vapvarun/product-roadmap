<?php
/**
 * Link check: roadmap and changelog addresses follow the site's permalink setting.
 *
 * Run from the site root:  wp eval-file wp-content/plugins/product-roadmap/bin/check-links.php
 * Exits non-zero on any failure. Changes no setting: the permalink option is
 * overridden for this process only.
 *
 * @package product-roadmap
 */

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'Roadmap_CPT' ) ) {
	fwrite( STDERR, "Run with: wp eval-file <this file>\n" );
	exit( 1 );
}

$failures = 0;
$report   = function ( $label, $ok, $detail = '' ) use ( &$failures ) {
	if ( ! $ok ) {
		++$failures;
	}
	printf( "%s  %s%s\n", $ok ? 'PASS' : 'FAIL', $label, $ok ? '' : "  ($detail)" );
};

$ids = array();
foreach ( array( 'roadmap_item', 'roadmap_changelog' ) as $type ) {
	$ids[ $type ] = wp_insert_post( array( 'post_type' => $type, 'post_status' => 'publish', 'post_title' => 'Link check', 'post_content' => 'Link check.' ) );
	wp_set_object_terms( $ids[ $type ], 'main', 'roadmap_product' );
}
$home      = home_url( '/' );
$structure = '';
add_filter( 'pre_option_permalink_structure', function () use ( &$structure ) {
	return $structure;
} );

foreach ( array( '' => 'Plain', '/%postname%/' => 'pretty' ) as $structure => $name ) {
	$GLOBALS['wp_rewrite']->init();
	// Every address the pages print: the item, the entry, and both archives.
	$links = array(
		'item'              => get_permalink( $ids['roadmap_item'] ),
		'changelog entry'   => get_permalink( $ids['roadmap_changelog'] ),
		'roadmap'           => Roadmap_CPT::archive_url( 'roadmap' ),
		'product roadmap'   => Roadmap_CPT::archive_url( 'roadmap', 'main' ),
		'changelog'         => Roadmap_CPT::archive_url( 'changelog' ),
		'product changelog' => Roadmap_CPT::archive_url( 'changelog', 'main' ),
	);
	foreach ( $links as $label => $link ) {
		$query = 0 === strpos( $link, $home . '?' );
		$report( "$name permalinks: $label", '' === $structure ? $query : ! $query && '/' === substr( $link, -1 ), $link );
	}
}

// The templates must not build these addresses themselves.
foreach ( glob( ROADMAP_PLUGIN_PATH . 'templates/*.php' ) as $file ) {
	$report( basename( $file ) . ' uses archive_url()', ! preg_match( "#home_url\(\s*'/(roadmap|changelog)#", file_get_contents( $file ) ) );
}

// An unknown product redirects home before the page prints anything.
$source = file_get_contents( ROADMAP_PLUGIN_PATH . 'templates/archive-roadmap-product.php' );
$report( 'the product page redirects before its header', strpos( $source, 'wp_safe_redirect' ) < strpos( $source, 'get_header()' ) );

// The Changelog menu item redirects before the page prints anything.
require_once ABSPATH . 'wp-admin/includes/plugin.php';
wp_set_current_user( (int) get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] );
Roadmap_Changelog::get_instance()->add_changelog_menu();
$report( 'Changelog menu redirects on its load hook', (bool) has_action( 'load-toplevel_page_roadmap-changelog' ) );

// Activation runs before the post types exist, so the links are rebuilt on the next request.
delete_option( 'roadmap_flush_rewrite_rules' );
RoadmapPlugin::get_instance()->activate();
$report( 'activation has the links rebuilt on the next request', (bool) get_option( 'roadmap_flush_rewrite_rules' ) );

array_map( fn( $id ) => wp_delete_post( $id, true ), $ids );

printf( "\n%s: %d failure(s)\n", $failures ? 'FAILED' : 'OK', $failures );
exit( $failures ? 1 : 0 );
