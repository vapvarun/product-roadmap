<?php
/**
 * Demo changelog entries. Data only: see includes/Demo/class-roadmap-demo.php.
 *
 * created: 0 is the first day of the demo, 1 is today. items: type => descriptions.
 *
 * @package Product_Roadmap
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	array(
		'title'        => __( 'Time zones fixed', 'product-roadmap' ),
		'content'      => __( 'A small release that puts reminders and due dates back on your own clock.', 'product-roadmap' ),
		'version'      => '4.2.1',
		'release_type' => 'patch',
		'created'      => 0.94,
		'items'        => array(
			array( 'fix', __( 'Reminders and due dates use the time zone from your profile.', 'product-roadmap' ) ),
			array( 'fix', __( 'Exported files show the same dates as the screen.', 'product-roadmap' ) ),
		),
	),
	array(
		'title'        => __( 'Two-step sign in', 'product-roadmap' ),
		'content'      => __( 'Your account can now ask for a code from an authenticator app when you sign in.', 'product-roadmap' ),
		'version'      => '4.2.0',
		'release_type' => 'minor',
		'created'      => 0.86,
		'items'        => array(
			array( 'security', __( 'Sign in with an authenticator app. Turn it on under Profile > Security.', 'product-roadmap' ) ),
			array( 'new-feature', __( 'Owners can require two-step sign in for the whole workspace.', 'product-roadmap' ) ),
			array( 'enhancement', __( 'The sign-in screen says which email address a code was sent for.', 'product-roadmap' ) ),
		),
	),
	array(
		'title'        => __( 'Large projects open in a second', 'product-roadmap' ),
		'content'      => __( 'We rebuilt how lists load, so projects with thousands of entries feel as quick as new ones.', 'product-roadmap' ),
		'version'      => '4.1.0',
		'release_type' => 'minor',
		'created'      => 0.66,
		'items'        => array(
			array( 'enhancement', __( 'Lists load as you scroll instead of all at once.', 'product-roadmap' ) ),
			array( 'enhancement', __( 'Search answers while you type.', 'product-roadmap' ) ),
			array( 'fix', __( 'The page no longer jumps to the top after you edit an entry.', 'product-roadmap' ) ),
		),
	),
	array(
		'title'        => __( 'A new home screen', 'product-roadmap' ),
		'content'      => __( 'Everything that needs your attention is now on one page, sorted by date.', 'product-roadmap' ),
		'version'      => '4.0.0',
		'release_type' => 'major',
		'created'      => 0.2,
		'items'        => array(
			array( 'new-feature', __( 'Home shows your open work, mentions and deadlines together.', 'product-roadmap' ) ),
			array( 'enhancement', __( 'Menus are shorter, and the ones you use most come first.', 'product-roadmap' ) ),
			array( 'deprecated', __( 'The old dashboard stays available for one more month.', 'product-roadmap' ) ),
		),
	),
);
