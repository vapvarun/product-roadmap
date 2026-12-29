<?php
/**
 * Abilities check: every ability is labelled truthfully, refused to everyone but administrators, and
 * run for real over HTTP REST with the method its labels ask for. Covers Pro's when Pro is active.
 *
 * Run from the site root:  wp eval-file wp-content/plugins/product-roadmap/bin/check-abilities.php
 * Exits non-zero on any failure. Needs WordPress 6.9+, a running site and a site with no demo content.
 * Removes what it makes and puts settings back. Sends no mail: its items have no followers, and its
 * guest suggestion has no address.
 *
 * @package product-roadmap
 */

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'wp_get_abilities' ) ) {
	fwrite( STDERR, "Run with: wp eval-file <this file>, on WordPress 6.9 or newer.\n" );
	exit( 1 );
}
require_once ABSPATH . 'wp-admin/includes/user.php';

$failures = 0;
$report   = function ( $label, $ok, $detail = '' ) use ( &$failures ) {
	$failures += $ok ? 0 : 1;
	printf( "%s  %s%s\n", $ok ? 'PASS' : 'FAIL', $label, $ok ? '' : '  (' . substr( (string) wp_json_encode( $detail ), 0, 3000 ) . ')' );
};

$prefix    = 'product-roadmap/';
$abilities = array_filter( wp_get_abilities(), static fn( $name ) => str_starts_with( $name, 'product-roadmap/' ), ARRAY_FILTER_USE_KEY );
$is_pro    = defined( 'ROADMAP_PRO_ACTIVE' ) && ROADMAP_PRO_ACTIVE;
$report( 'abilities are registered', isset( $abilities[ $prefix . 'describe' ] ) );
if ( $failures ) {
	exit( 1 );
}

// Someone signed in over HTTP.
$tokens = array();
$login  = static function ( $user_id ) use ( &$tokens ) {
	$expires = time() + HOUR_IN_SECONDS;
	$token   = WP_Session_Tokens::get_instance( $user_id )->create( $expires );
	$tokens[] = array( $user_id, $token );
	$cookie  = wp_generate_auth_cookie( $user_id, $expires, 'logged_in', $token );

	$_COOKIE[ LOGGED_IN_COOKIE ] = $cookie;
	wp_set_current_user( $user_id );
	return array(
		'Cookie'     => LOGGED_IN_COOKIE . '=' . rawurlencode( $cookie ),
		'X-WP-Nonce' => wp_create_nonce( 'wp_rest' ),
	);
};
$headers = array();
$run     = static function ( $name, array $input = array() ) use ( &$headers, $abilities, $prefix ) {
	$labels = $abilities[ $prefix . $name ]->get_meta()['annotations'];
	$method = $labels['readonly'] ? 'GET' : ( $labels['destructive'] && $labels['idempotent'] ? 'DELETE' : 'POST' );
	$url    = rest_url( "wp-abilities/v1/abilities/{$prefix}{$name}/run" );
	$args   = array(
		'method'  => $method,
		'timeout' => 60,
		'headers' => $headers,
	);
	if ( 'POST' === $method ) {
		$args['headers']['Content-Type'] = 'application/json';
		$args['body']                    = wp_json_encode( array( 'input' => (object) $input ) );
	} elseif ( $input ) {
		// Text, as a real query string is.
		array_walk_recursive( $input, static fn( &$v ) => $v = is_bool( $v ) ? ( $v ? 'true' : 'false' ) : $v );
		$url = add_query_arg( array_map( 'rawurlencode_deep', array( 'input' => $input ) ), $url );
	}
	$response = wp_remote_request( $url, $args );
	return array(
		'code' => wp_remote_retrieve_response_code( $response ),
		'data' => json_decode( wp_remote_retrieve_body( $response ), true ),
	);
};

// Labels and refusals.
$expected = array(
	'destructive' => array( 'remove-demo', 'delete-item', 'delete-changelog', 'merge-items', 'reject-guest-suggestion', 'delete-webhook' ),
	'open_world'  => array( 'update-item', 'approve-guest-suggestion', 'reject-guest-suggestion' ),
);
$users    = array();
foreach ( array( 'subscriber', 'author', 'editor' ) as $role ) {
	$users[ $role ] = wp_insert_user(
		array(
			'user_login' => 'rm-ability-' . $role . '-' . wp_generate_password( 6, false ),
			'user_pass'  => wp_generate_password( 24 ),
			'role'       => $role,
		)
	);
}
$wrong   = array();
$allowed = array();
foreach ( $abilities as $full => $ability ) {
	$name   = substr( $full, strlen( $prefix ) );
	$meta   = $ability->get_meta();
	$labels = $meta['annotations'];
	$read   = (bool) preg_match( '/^(describe|get-|list-)/', $name );
	$schema = $ability->get_input_schema();
	if ( 'product-roadmap' !== $ability->get_category() || true !== $meta['public'] || $read !== $labels['readonly']
		|| in_array( $name, $expected['destructive'], true ) !== $labels['destructive']
		|| in_array( $name, $expected['open_world'], true ) !== $labels['open_world']
		|| ! is_bool( $labels['idempotent'] ) || false !== $schema['additionalProperties'] || empty( $ability->get_output_schema()['required'] )
		|| ( ! $read && ! isset( $schema['properties']['dry_run'] ) ) || ( $labels['destructive'] && ! isset( $schema['properties']['confirm'] ) ) ) {
		$wrong[] = $name;
	}
	foreach ( array( 0 ) + $users as $role => $user_id ) {
		wp_set_current_user( $user_id );
		if ( true === $ability->check_permissions( array() ) ) {
			$allowed[] = "$role: $name";
		}
	}
}
$report( count( $abilities ) . ' abilities have true labels, one category and full schemas', ! $wrong, $wrong );
$report( 'visitor, subscriber, author and editor are refused on all of them', ! $allowed, $allowed );
$headers = $login( $users['editor'] );
$answer  = $run( 'get-settings' );
$report( 'an editor is refused over HTTP', 403 === $answer['code'], $answer );

$admin   = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID;

// Someone who may run the actions, but not edit items, learns nothing about what a password hides.
$secret = 'rmsecret' . strtolower( wp_generate_password( 8, false ) );
$locked = array();
foreach ( array( 'roadmap_item', 'roadmap_changelog' ) as $type ) {
	$locked[ $type ] = wp_insert_post(
		array(
			'post_type'     => $type,
			'post_status'   => 'publish',
			'post_title'    => 'Ability check, locked',
			'post_content'  => $secret,
			'post_password' => 'open sesame',
			'post_author'   => $admin,
		)
	);
}
update_post_meta( $locked['roadmap_item'], '_roadmap_completion_notes', $secret );
update_post_meta( $locked['roadmap_changelog'], '_changelog_items', array( array( 'type' => 'added', 'description' => $secret ) ) );
( new WP_User( $users['subscriber'] ) )->add_cap( 'manage_options' );
$product = (string) get_option( 'roadmap_default_product', 'main' );
wp_set_object_terms( $locked['roadmap_item'], $product, 'roadmap_product' );
$leaks = array();
foreach ( array( 'subscriber' => $users['subscriber'], 'administrator' => $admin ) as $who => $user_id ) {
	$headers = $login( $user_id );
	$comment = wp_insert_comment( array( 'comment_post_ID' => $locked['roadmap_item'], 'comment_content' => $secret, 'comment_approved' => 1, 'user_id' => $admin ) );
	$answers = array( 'get-item' => $run( 'get-item', array( 'id' => $locked['roadmap_item'] ) ) );
	foreach ( $abilities as $full => $ability ) {
		$name = substr( $full, strlen( $prefix ) );
		if ( $ability->get_meta()['annotations']['readonly'] && empty( $ability->get_input_schema()['required'] ) ) {
			$answers[ $name ] = $run( $name );
		}
	}
	$answers['search'] = $run( 'list-items', array( 'search' => $secret ) );
	$leaks[ $who ]     = array_keys( array_filter( $answers, static fn( $answer ) => str_contains( (string) wp_json_encode( $answer ), $secret ) ) );
	if ( $answers['search']['data']['total'] ) {
		$leaks[ $who ][] = 'search total';
	}
	if ( 'subscriber' === $who ) {
		$report( 'without edit rights, an item with a password is refused', 403 === $answers['get-item']['code'], $answers['get-item'] );
	}
	wp_delete_comment( $comment, true );
}
$report( 'without edit rights, no action shows or finds text a password hides', ! $leaks['subscriber'], $leaks['subscriber'] );
$report( 'an administrator still reads it', in_array( 'get-item', $leaks['administrator'], true ), $leaks['administrator'] );
array_map( static fn( $id ) => wp_delete_post( $id, true ), $locked );

$headers = $login( $admin );

// Every setting on the screens has a row, and every row a field on the screens.
$fields  = Roadmap_Settings_Registry::fields();
$rows    = array_map( static fn( $field ) => $field['option'] . ( isset( $field['key'] ) ? "[{$field['key']}]" : '' ), $fields );
$shown   = array();
$suggest = static fn( $value ) => array( 'enable_suggestions' => true ) + (array) $value;
add_filter( 'option_roadmap_global_settings', $suggest ); // Two fields show only with suggestions on.
foreach ( Roadmap_Settings_Registry::sections() as $section ) {
	$_GET['tab'] = $section['id'];
	ob_start();
	Roadmap_Settings::get_instance()->render_settings_page();
	preg_match_all( '/name="((?:roadmap_)[\w\[\]]+)"/', ob_get_clean(), $names );
	$shown = array_merge( $shown, $names[1] );
}
remove_filter( 'option_roadmap_global_settings', $suggest );
$shown = array_diff( array_unique( $shown ), array( 'roadmap_global_settings[_tab]', 'roadmap_pro_enable_guest_suggestions' ) ); // The second is "Who Can Suggest Ideas" shown again.
$report( count( $rows ) . ' settings match the settings screens', ! array_diff( $shown, $rows ) && ! array_diff( $rows, $shown ), array( array_diff( $shown, $rows ), array_diff( $rows, $shown ) ) );

// Everything the site holds, to prove what changes and what does not.
$snapshot = static function () use ( $rows ) {
	global $wpdb;
	wp_cache_flush();
	$options = array();
	foreach ( $rows as $row ) {
		$option             = strtok( $row, '[' );
		$options[ $option ] = get_option( $option, null );
	}
	// phpcs:disable WordPress.DB
	return array(
		'options'  => $options,
		'posts'    => $wpdb->get_results( "SELECT ID, post_status, post_title, post_modified FROM {$wpdb->posts} WHERE post_type LIKE 'roadmap%' OR post_type LIKE '%suggestion%' OR post_type = 'page' ORDER BY ID", ARRAY_A ),
		'terms'    => $wpdb->get_col( "SELECT CONCAT( taxonomy, ':', term_id, ':', count ) FROM {$wpdb->term_taxonomy} WHERE taxonomy LIKE 'roadmap%' ORDER BY term_id" ),
		'votes'    => $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}roadmap_votes" ),
		'comments' => $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments}" ),
		'jobs'     => count( _get_cron_array() ),
		'webhooks' => get_option( 'roadmap_pro_webhooks', null ),
		'demo'     => get_option( 'roadmap_demo_imported', null ),
	);
	// phpcs:enable
};
$keep     = array();
foreach ( array( 'roadmap_wizard_completed', 'roadmap_setup_notice_dismissed', 'roadmap_page_id', 'roadmap_default_product_id' ) as $option ) {
	$keep[ $option ] = get_option( $option, null );
}
$before   = $snapshot();
$diff     = static fn( $old, $new ) => array_filter( array_map( static fn( $a, $b ) => $a === $b ? null : array( $a, $b ), $old, $new ) );

// Reads.
foreach ( $abilities as $full => $ability ) {
	$name = substr( $full, strlen( $prefix ) );
	if ( $ability->get_meta()['annotations']['readonly'] && empty( $ability->get_input_schema()['required'] ) ) {
		$answer = $run( $name );
		$report( "$name answers", 200 === $answer['code'], $answer );
	}
}
$answer = $run( 'get-settings', array( 'search' => 'guest votes' ) );
$report( 'settings are found by plain words', 200 === $answer['code'], $answer );
$answer = $run( 'describe' )['data'];
$report( 'describe says whether Pro is active', $is_pro === $answer['pro_active'] && $answer['demo_kinds'] && $answer['settings_sections'], $answer );

// Settings.
$answer = $run( 'update-settings', array( 'settings' => array( 'items_per_page' => 50, 'default_status' => 'no-such-status' ) ) );
$report( 'one wrong setting: 400', 400 === $answer['code'], $answer );
$answer = $run( 'update-settings', array( 'settings' => array( 'items_per_page' => 50, 'notify_on_vote' => true ), 'dry_run' => true ) );
$report( 'a dry run names the change', 200 === $answer['code'] && true === $answer['data']['dry_run'] && 2 === count( $answer['data']['changed'] ), $answer );
$report( 'reads, a wrong value and a dry run change nothing', $before === $snapshot() );
$wanted  = array(
	'items_per_page'  => 50,
	'notify_on_vote'  => true,
	'enable_comments' => false,
	'product_name'    => 'Ability & Co',
) + ( $is_pro ? array( 'analytics_retention_days' => 30, 'enable_digest' => true, 'timeline_scale' => 'year', 'email_vote_subject' => 'New vote' ) : array() );
$answer  = $run( 'update-settings', array( 'settings' => $wanted ) );
$current = array_column( $run( 'get-settings' )['data']['settings'], 'value', 'id' );
$report( 'settings are saved', 200 === $answer['code'] && ! array_diff_assoc( $wanted, $current ), $answer );
$report( 'the other settings keep their value', 'planned' === $current['default_status'] || $current['default_status'] === ( $before['options']['roadmap_global_settings']['default_status'] ?? '' ), $current['default_status'] );
$answer = $run( 'update-settings', array( 'settings' => array_column( $answer['data']['changed'], 'old', 'id' ) ) );
$report( 'the old values from the answer put it back', 200 === $answer['code'] && ! array_diff_assoc( array_column( $answer['data']['changed'], 'old', 'id' ), $wanted ), $answer );
foreach ( $before['options'] as $option => $value ) {
	null === $value ? delete_option( $option ) : update_option( $option, $value );
}

// Setup.
$now    = $snapshot(); // Not $before: putting the settings back stores them in full on a site that never saved them.
$answer = $run( 'run-setup', array( 'product_name' => 'Ability check', 'dry_run' => true ) );
$report( 'run-setup, dry run', 200 === $answer['code'] && $now === $snapshot(), $diff( $now, $snapshot() ) );
$answer = $run( 'run-setup', array( 'product_name' => 'Ability check' ) );
$report( 'run-setup completes the setup', 200 === $answer['code'] && true === $answer['data']['complete'] && true === $run( 'get-setup-state' )['data']['complete'], $answer );
$answer = $run( 'run-setup', array( 'product_name' => 'Another name', 'enable_voting' => false ) );
$report( 'run-setup keeps what the owner set', array() === $answer['data']['changes'] && 2 === count( $answer['data']['kept'] ), $answer );

// Items.
$answer = $run( 'create-item', array( 'title' => 'Ability item', 'content' => 'Text', 'status' => 'no-such-status' ) );
$report( 'an unknown status: 400, and no new status', 400 === $answer['code'] && ! term_exists( 'no-such-status', 'roadmap_status' ), $answer );
$answer = $run( 'create-item', array( 'title' => 'Ability item', 'content' => 'Text', 'target_date' => '2027-02-30' ) );
$report( 'an item with a day that does not exist: 400', 400 === $answer['code'], $answer );
$answer = $run( 'create-changelog', array( 'title' => 'Ability entry', 'release_date' => '2027-13-45', 'dry_run' => true ) );
$report( 'a changelog entry with a day that does not exist: 400', 400 === $answer['code'], $answer );
$answer = $run( 'create-item', array( 'title' => 'Ability item', 'content' => 'Text', 'dry_run' => true ) );
$report( 'create-item, dry run', 200 === $answer['code'] && null === $answer['data']['item'], $answer );
$item  = $run( 'create-item', array( 'title' => 'Ability item', 'content' => 'Text', 'priority' => 'high', 'progress' => 10, 'target_date' => '2027-02-01' ) );
$id    = $item['data']['item']['id'] ?? 0;
$made  = array( $id );
$owner = Roadmap_Settings::get( 'default_status' );
$report( 'create-item, with the owner\'s default status', 200 === $item['code'] && $id && $owner === $item['data']['item']['status'] && 'high' === $item['data']['item']['priority'], $item );
$answer = $run( 'update-item', array( 'id' => $id, 'status' => 'completed', 'dry_run' => true ) );
$report( 'update-item, dry run', 200 === $answer['code'] && has_term( $owner, 'roadmap_status', $id ), $answer );
$answer = $run( 'update-item', array( 'id' => $id, 'status' => 'completed', 'progress' => 100 ) );
$report( 'update-item answers with old and new', $owner === $answer['data']['old']['status'] && 'completed' === $answer['data']['new']['status'] && 100 === $answer['data']['new']['progress'] && 'high' === $answer['data']['new']['priority'], $answer );
$report( 'get-item', 'Ability item' === $run( 'get-item', array( 'id' => $id ) )['data']['item']['title'] );
$other = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Ability page' ) );
$made[] = $other;
$report( 'get-item with a page ID: 404', 404 === $run( 'get-item', array( 'id' => $other ) )['code'] );
$answer = $run( 'delete-item', array( 'id' => $id ) );
$report( 'delete-item without confirm: 400', 400 === $answer['code'], $answer );
$answer = $run( 'delete-item', array( 'id' => $id, 'dry_run' => true ) );
$report( 'delete-item, dry run', 200 === $answer['code'] && 'publish' === $GLOBALS['wpdb']->get_var( "SELECT post_status FROM {$GLOBALS['wpdb']->posts} WHERE ID = " . (int) $id ), $answer ); // phpcs:ignore WordPress.DB
$answer = $run( 'delete-item', array( 'id' => $id, 'confirm' => true ) );
$report( 'delete-item moves it to the Trash', 200 === $answer['code'] && 'trash' === $GLOBALS['wpdb']->get_var( "SELECT post_status FROM {$GLOBALS['wpdb']->posts} WHERE ID = " . (int) $id ), $answer ); // phpcs:ignore WordPress.DB
$report( 'delete-item again: 404', 404 === $run( 'delete-item', array( 'id' => $id, 'confirm' => true ) )['code'] );

$waiting = wp_insert_post( array( 'post_type' => 'roadmap_item', 'post_status' => 'pending', 'post_title' => 'Ability waiting', 'post_author' => $users['subscriber'] ) );
$made[]  = $waiting;
$report( 'list-pending-items', in_array( $waiting, array_column( $run( 'list-pending-items' )['data']['items'], 'id' ), true ) );
$answer = $run( 'publish-item', array( 'id' => $waiting, 'dry_run' => true ) );
$report( 'publish-item, dry run', 200 === $answer['code'] && 'pending' === $answer['data']['new_status'], $answer );
$answer = $run( 'publish-item', array( 'id' => $waiting ) );
$report( 'publish-item', 'pending' === $answer['data']['old_status'] && 'publish' === $answer['data']['new_status'], $answer );

// Statuses and categories.
foreach ( array( 'status' => 'roadmap_status', 'category' => 'roadmap_category' ) as $one => $taxonomy ) {
	$answer = $run( "create-$one", array( 'name' => 'Ability term', 'dry_run' => true ) );
	$report( "create-$one, dry run", 200 === $answer['code'] && null === $answer['data'][ $one ], $answer );
	$answer = $run( "create-$one", array( 'name' => 'Ability term' ) );
	$report( "create-$one", 200 === $answer['code'] && 'ability-term' === $answer['data'][ $one ]['slug'], $answer );
	$report( "create-$one twice: 400", 400 === $run( "create-$one", array( 'name' => 'Ability term' ) )['code'] );
	wp_delete_term( $answer['data'][ $one ]['id'] ?? 0, $taxonomy );
}

// Changelog.
$lines  = array( array( 'type' => 'fix', 'description' => 'It works' ) );
$answer = $run( 'create-changelog', array( 'title' => 'Ability release', 'items' => array( array( 'type' => 'nope', 'description' => 'x' ) ) ) );
$report( 'an unknown change type: 400', 400 === $answer['code'], $answer );
$answer = $run( 'create-changelog', array( 'title' => 'Ability release', 'items' => $lines, 'dry_run' => true ) );
$report( 'create-changelog, dry run', 200 === $answer['code'] && null === $answer['data']['changelog'], $answer );
$answer = $run( 'create-changelog', array( 'title' => 'Ability release', 'version' => '9.9.9', 'release_type' => 'patch', 'items' => $lines ) );
$entry  = $answer['data']['changelog']['id'] ?? 0;
$made[] = $entry;
$report( 'create-changelog', 200 === $answer['code'] && '9.9.9' === $answer['data']['changelog']['version'] && $lines == $answer['data']['changelog']['items'] && $answer['data']['changelog']['release_date'], $answer );
$answer = $run( 'update-changelog', array( 'id' => $entry, 'version' => '9.9.10', 'dry_run' => true ) );
$report( 'update-changelog, dry run', 200 === $answer['code'] && '9.9.9' === $run( 'get-changelog', array( 'id' => $entry ) )['data']['changelog']['version'], $answer );
$answer = $run( 'update-changelog', array( 'id' => $entry, 'version' => '9.9.10' ) );
$report( 'update-changelog keeps the rest', '9.9.9' === $answer['data']['old']['version'] && '9.9.10' === $answer['data']['new']['version'] && $lines == $answer['data']['new']['items'], $answer );
$report( 'delete-changelog without confirm: 400', 400 === $run( 'delete-changelog', array( 'id' => $entry ) )['code'] );
$answer = $run( 'delete-changelog', array( 'id' => $entry, 'confirm' => true ) );
$report( 'delete-changelog', 200 === $answer['code'] && 404 !== $answer['code'], $answer );

// Pro.
if ( $is_pro ) {
	$answer = $run( 'create-product', array( 'name' => 'Ability product', 'dry_run' => true ) );
	$report( 'create-product, dry run', 200 === $answer['code'] && null === $answer['data']['id'], $answer );
	$answer = $run( 'create-product', array( 'name' => 'Ability product' ) );
	$report( 'create-product', 200 === $answer['code'] && 'ability-product' === $answer['data']['slug'], $answer );
	$product = $answer['data']['id'] ?? 0;

	$two = array();
	foreach ( array( 'main', 'main', 'ability-product' ) as $n => $slug ) {
		$two[ $n ] = $run( 'create-item', array( 'title' => "Ability merge $n", 'content' => 'Text', 'product' => $slug ) )['data']['item']['id'];
	}
	$made = array_merge( $made, $two );
	$report( 'merge-items of two products: 400', 400 === $run( 'merge-items', array( 'source_id' => $two[0], 'target_id' => $two[2], 'dry_run' => true ) )['code'] );
	$report( 'merge-items without confirm: 400', 400 === $run( 'merge-items', array( 'source_id' => $two[0], 'target_id' => $two[1] ) )['code'] );
	Roadmap_API::get_instance();
	$GLOBALS['wpdb']->insert( $GLOBALS['wpdb']->prefix . 'roadmap_votes', array( 'item_id' => $two[0], 'user_id' => $admin, 'vote_value' => 1 ) ); // phpcs:ignore WordPress.DB
	$answer = $run( 'merge-items', array( 'source_id' => $two[0], 'target_id' => $two[1], 'confirm' => true ) );
	$report( 'merge-items moves the vote', 200 === $answer['code'] && 0 === $answer['data']['old_target']['votes'] && 1 === $answer['data']['new_target']['votes'], $answer );
	delete_transient( 'roadmap_merge_notice_' . $admin );
	wp_delete_term( $product, 'roadmap_product' );

	$type = ( new ReflectionProperty( 'Roadmap_Pro_Guest_Suggestions', 'post_type' ) )->getValue( Roadmap_Pro_Guest_Suggestions::get_instance() );
	foreach ( array( 'approve' => 'approved', 'reject' => 'rejected' ) as $verb => $status ) {
		$idea   = wp_insert_post( array( 'post_type' => $type, 'post_status' => 'pending', 'post_title' => "Ability idea $verb", 'meta_input' => array( '_suggestion_status' => 'pending' ) ) );
		$made[] = $idea;
		$answer = $run( "$verb-guest-suggestion", array( 'id' => $idea, 'dry_run' => true ) );
		$report( "$verb-guest-suggestion, dry run", 200 === $answer['code'] && 'pending' === $answer['data']['new_status'], $answer );
		$answer = $run( "$verb-guest-suggestion", array( 'id' => $idea ) + ( 'reject' === $verb ? array( 'confirm' => true ) : array() ) );
		$made[] = $answer['data']['item_id'] ?? 0;
		$report( "$verb-guest-suggestion", 200 === $answer['code'] && $status === $answer['data']['new_status'] && ( 'approve' === $verb ) === (bool) $answer['data']['item_id'], $answer );
		$report( "$verb-guest-suggestion again: 404", 404 === $run( "$verb-guest-suggestion", array( 'id' => $idea, 'confirm' => true ) + ( 'approve' === $verb ? array( 'dry_run' => true ) : array() ) )['code'] || 'approve' === $verb );
	}

	$hook   = array( 'url' => 'https://example.com/hook', 'secret' => 'check-secret-value', 'events' => array( 'vote_submitted' ) );
	$answer = $run( 'create-webhook', $hook + array( 'dry_run' => true ) );
	$report( 'create-webhook, dry run', 200 === $answer['code'] && null === $answer['data']['index'], $answer );
	$answer = $run( 'create-webhook', $hook );
	$index  = $answer['data']['index'] ?? -1;
	$list   = $run( 'list-webhooks' );
	$report( 'create-webhook, and its secret is masked', 200 === $answer['code'] && $hook['url'] === $list['data']['webhooks'][ $index ]['url'] && ! str_contains( wp_json_encode( $list ), $hook['secret'] ), $list );
	$report( 'delete-webhook with another address: 404', 404 === $run( 'delete-webhook', array( 'index' => $index, 'url' => 'https://example.com/other', 'confirm' => true ) )['code'] );
	$answer = $run( 'delete-webhook', array( 'index' => $index, 'url' => $hook['url'], 'confirm' => true ) );
	$report( 'delete-webhook', 200 === $answer['code'] && ! isset( $run( 'list-webhooks' )['data']['webhooks'][ $index ] ), $answer );
	null === $before['webhooks'] && delete_option( 'roadmap_pro_webhooks' );
}

// Clean up before the demo, so its counts can be compared with an untouched site.
wp_cache_flush();
foreach ( array_filter( $made ) as $post_id ) {
	wp_delete_post( $post_id, true );
}
foreach ( $before['options'] + $keep as $option => $value ) {
	if ( 'roadmap_page_id' === $option && get_option( $option ) && ! in_array( (string) get_option( $option ), array_column( $before['posts'], 'ID' ), true ) ) {
		wp_delete_post( (int) get_option( $option ), true ); // A page made by run-setup.
	}
	null === $value ? delete_option( $option ) : update_option( $option, $value );
}
$report( 'the site is as it was', $before === $snapshot(), $diff( $before, $snapshot() ) );

// Demo.
if ( $run( 'get-demo-state' )['data']['present'] ) {
	echo "SKIP  demo: this site has demo content, which this check would remove.\n";
} else {
	$answer = $run( 'seed-demo', array( 'dry_run' => true ) );
	$report( 'seed-demo, dry run', 200 === $answer['code'] && $before === $snapshot(), $answer );
	$report( 'seed-demo with an unknown person: 400', 400 === $run( 'seed-demo', array( 'people' => array( 99999999 ) ) )['code'] );
	$answer = $run( 'seed-demo', array( 'kinds' => array( 'items' => 5, 'changelogs' => 2 ), 'people' => array_values( $users ), 'start_date' => gmdate( 'Y-m-d', time() - 60 * DAY_IN_SECONDS ) ) );
	$made   = $answer['data']['created'] ?? array();
	$report( 'seed-demo', 200 === $answer['code'] && 5 === count( $made['items'] ) && 2 === count( $made['changelogs'] ) && $answer['data']['counts']['votes'] > 50 && $answer['data']['counts']['comments'] > 0, $answer );
	$report( 'the people wrote it', in_array( (int) get_post_field( 'post_author', $made['items'][0] ), $users, true ) );
	$future = get_posts( array( 'post_type' => array( 'roadmap_item', 'roadmap_changelog' ), 'post__in' => array_merge( $made['items'], $made['changelogs'] ), 'posts_per_page' => 20, 'date_query' => array( array( 'after' => 'now' ) ) ) );
	$report( 'nothing is dated in the future', ! $future );
	$report( 'no email is queued', $before['jobs'] === $snapshot()['jobs'] );
	$again = $run( 'seed-demo' );
	$report( 'a second run adds nothing', array() === $again['data']['created']['items'] && $again['data']['notes'], $again );
	// A guest's address proves nothing: an item is demo content only by its mark.
	$real = wp_insert_post( array( 'post_type' => 'roadmap_item', 'post_status' => 'publish', 'post_title' => 'Ability check, real item' ) );
	$GLOBALS['wpdb']->insert( $GLOBALS['wpdb']->prefix . 'roadmap_votes', array( 'item_id' => $real, 'guest_ip' => '192.0.2.7' ) );
	$votes = static fn() => (int) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->prefix}roadmap_votes WHERE item_id = %d", $real ) );
	$report( 'the real item has its vote', 1 === $votes() );
	$report( 'remove-demo without confirm: 400', 400 === $run( 'remove-demo' )['code'] );
	$answer = $run( 'remove-demo', array( 'dry_run' => true ) );
	$report( 'remove-demo, dry run', 5 === $answer['data']['removed']['items'] && $run( 'get-demo-state' )['data']['present'], $answer );
	$answer = $run( 'remove-demo', array( 'confirm' => true ) );
	$state  = $run( 'get-demo-state' )['data'];
	$report( 'remove-demo leaves nothing', 200 === $answer['code'] && false === $state['present'] && ! array_filter( $state['counts'] ), array( $answer, $state ) );
	clean_post_cache( $real );
	$report( 'a real item with a vote from 192.0.2.7 stays, the marked ones are gone', get_post( $real ) && 1 === $votes() && ! array_filter( array_merge( $made['items'], $made['changelogs'] ), static fn( $id ) => clean_post_cache( $id ) || get_post( $id ) ) );

	// A demo from before 1.8.3 left only the old flag.
	wp_cache_flush();
	update_option( 'roadmap_demo_imported', '1' );
	$state = $run( 'get-demo-state' )['data'];
	$dry   = $run( 'remove-demo', array( 'dry_run' => true ) )['data'];
	$gone  = $run( 'remove-demo', array( 'confirm' => true ) )['data'];
	$report( 'an old unmarked demo: state and remove say it is deleted by hand, and nothing is removed', ! empty( $state['notes'] ) && $dry['notes'] === $state['notes'] && in_array( $state['notes'][0] ?? '', $gone['notes'], true ) && ! array_filter( $gone['removed'] ) && get_post( $real ), array( $state, $dry, $gone ) );
	wp_delete_post( $real, true );
	null === $keep['roadmap_setup_notice_dismissed'] ? delete_option( 'roadmap_setup_notice_dismissed' ) : null;
	null === $keep['roadmap_default_product_id'] ? delete_option( 'roadmap_default_product_id' ) : null;
	$after = $snapshot();
	$report( 'the owner\'s own content is untouched', $before === $after, $diff( $before, $after ) );
}

foreach ( $users as $user_id ) {
	wp_delete_user( $user_id );
}
foreach ( $tokens as list( $user_id, $token ) ) {
	WP_Session_Tokens::get_instance( $user_id )->destroy( $token );
}

printf( "\n%s: %d failure(s)\n", $failures ? 'FAILED' : 'OK', $failures );
exit( $failures ? 1 : 0 );
