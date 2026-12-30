<?php
/**
 * Demo content: is it here, add it, remove it. The setup wizard, the button in Settings, WP-CLI and
 * the demo abilities all call this. The content itself is in content/demo/.
 *
 * @package Product_Roadmap
 * @since   1.8.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Demo content. Every post and term it makes carries the MARKER meta, and only those are removed.
 */
class Roadmap_Demo {

	/** Meta key on each demo post and term; the value is the build ID. */
	const MARKER = '_roadmap_demo';

	/** The build ID. Before 1.8.3 this option only said that the demo was imported. */
	const OPTION = 'roadmap_demo_imported';

	/** What can be asked for: kind => array( default, minimum, maximum ). Votes and comments come with the items. */
	const KINDS = array(
		'items'      => array( 12, 1, 12 ),
		'changelogs' => array( 4, 0, 4 ),
	);

	/** Demo votes without a member use this documentation-only address range, never a real visitor's. */
	const VOTER_NET = '192.0.2.';

	/**
	 * The demo posts of one type.
	 *
	 * @param string $post_type roadmap_item or roadmap_changelog.
	 * @return int[]
	 */
	private static function ids( $post_type ) {
		global $wpdb;

		// The mark is the only proof: a vote's address is whatever the visitor sent.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a list of at most 16 rows, for an administrator.
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_type = %s", self::MARKER, $post_type ) ) );
	}

	/**
	 * What demo content is on the site.
	 *
	 * @return array{present: bool, build_id: string|null, counts: array<string, int>, next_step: null, notes: string[]}
	 */
	public static function state() {
		global $wpdb;

		$items  = self::ids( 'roadmap_item' );
		$list   = $items ? implode( ',', $items ) : '0';
		$build  = (string) get_option( self::OPTION );
		$counts = array(
			'items'      => count( $items ),
			'changelogs' => count( self::ids( 'roadmap_changelog' ) ),
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers from ids().
			'votes'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}roadmap_votes WHERE item_id IN ({$list})" ),
			'comments'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_post_ID IN ({$list})" ),
			// phpcs:enable
		);

		$found  = $counts['items'] + $counts['changelogs'] > 0;
		$manual = '1' === $build && ! $found; // A demo from before 1.8.3 left no trace but this flag.

		return array(
			'present'   => $found || $manual,
			'build_id'  => in_array( $build, array( '', '1' ), true ) ? null : $build,
			'counts'    => $counts,
			'next_step' => null,
			'notes'     => $manual ? array( __( 'An older version added demo items without marking them, so they cannot be told from yours and are not removed for you. If they are still here, delete them by hand under Roadmap > All Items.', 'product-roadmap' ) ) : array(),
		);
	}

	/**
	 * Add the demo content. It is small enough for one step.
	 *
	 * @param array $input kinds, profile, people, start_date, dry_run. All optional.
	 * @return array|WP_Error created, counts, next_step, notes, dry_run.
	 */
	public static function seed( array $input = array() ) {
		$dry_run = ! empty( $input['dry_run'] );
		$people  = array_values( array_unique( array_map( 'intval', (array) ( $input['people'] ?? array() ) ) ) );
		$start   = isset( $input['start_date'] ) ? (int) strtotime( $input['start_date'] . ' UTC' ) : time() - 90 * DAY_IN_SECONDS;

		if ( $start <= 0 || $start > time() - DAY_IN_SECONDS ) {
			return new WP_Error( 'roadmap_demo_date', __( 'start_date must be a day in the past, as YYYY-MM-DD.', 'product-roadmap' ), array( 'status' => 400 ) );
		}
		foreach ( $people as $user_id ) {
			if ( ! get_userdata( $user_id ) ) {
				/* translators: %d: user ID */
				return new WP_Error( 'roadmap_demo_people', sprintf( __( 'There is no user with ID %d.', 'product-roadmap' ), $user_id ), array( 'status' => 400 ) );
			}
		}

		$content = array();
		foreach ( self::KINDS as $kind => $range ) {
			$count            = min( $range[2], max( $range[1], (int) ( $input['kinds'][ $kind ] ?? $range[0] ) ) );
			$content[ $kind ] = array_slice( require ROADMAP_PLUGIN_PATH . "content/demo/{$kind}.php", 0, $count );
		}

		$answer = static fn( array $created, $note ) => array(
			'dry_run'   => $dry_run,
			'created'   => $created,
			'counts'    => self::state()['counts'],
			'next_step' => null,
			'notes'     => $note ? array( $note ) : array(),
		);

		if ( ! $dry_run ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
			if ( ! WP_Upgrader::create_lock( 'roadmap_demo', 5 * MINUTE_IN_SECONDS ) ) {
				return new WP_Error( 'roadmap_demo_busy', __( 'The demo is being added right now. Try again in a moment.', 'product-roadmap' ), array( 'status' => 409 ) );
			}
		}

		$state = self::state();
		if ( $state['present'] ) {
			$dry_run || WP_Upgrader::release_lock( 'roadmap_demo' );
			return $answer( array( 'items' => array(), 'changelogs' => array() ), $state['notes'][0] ?? __( 'Already seeded: demo content is on this site. Nothing was added.', 'product-roadmap' ) );
		}
		if ( $dry_run ) {
			/* translators: 1: number of roadmap items, 2: number of changelog entries */
			return $answer( array( 'items' => array(), 'changelogs' => array() ), sprintf( __( 'Would add %1$d roadmap items with votes and comments, and %2$d changelog entries.', 'product-roadmap' ), count( $content['items'] ), count( $content['changelogs'] ) ) );
		}

		$build = strtolower( wp_generate_password( 8, false ) );
		update_option( self::OPTION, $build, false );
		update_option( 'roadmap_setup_notice_dismissed', true );

		$content = self::reword( $content, (array) ( $input['profile'] ?? array() ) );
		$created = self::quietly( static fn() => self::create( $content, $build, $start, $people ) );
		WP_Upgrader::release_lock( 'roadmap_demo' );

		return $answer( $created, '' );
	}

	/**
	 * Remove the demo content with the votes and comments on it. For a demo from before 1.8.3 this only
	 * forgets the old flag, so that a new demo can be added.
	 *
	 * @return array{removed: array<string, int>, notes: string[]}
	 */
	public static function remove() {
		global $wpdb;

		$before = self::state();
		self::quietly(
			static function () {
				foreach ( array( 'roadmap_item', 'roadmap_changelog' ) as $post_type ) {
					foreach ( self::ids( $post_type ) as $post_id ) {
						wp_delete_post( $post_id, true );
					}
				}
			}
		);

		// Categories and statuses the demo had to make, unless the owner uses them now.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->termmeta} WHERE meta_key = %s", self::MARKER ) ) as $term_id ) {
			$term = get_term( (int) $term_id );
			if ( $term instanceof WP_Term && ! get_objects_in_term( $term->term_id, $term->taxonomy ) && ! get_term_children( $term->term_id, $term->taxonomy ) ) {
				wp_delete_term( $term->term_id, $term->taxonomy );
			}
		}
		delete_option( self::OPTION );

		$after = self::state()['counts'];
		$out   = array();
		foreach ( $before['counts'] as $kind => $count ) {
			$out[ $kind ] = $count - $after[ $kind ];
		}

		return array(
			'removed' => $out,
			'notes'   => $before['notes'] ? array_merge( array( __( 'Nothing was removed.', 'product-roadmap' ) ), $before['notes'] ) : array(),
		);
	}

	/**
	 * WP-CLI: wp product-roadmap demo <state|seed|remove>
	 *
	 * @param string[] $args Command arguments.
	 * @return void
	 */
	public static function cli( $args ) {
		$result = match ( $args[0] ?? '' ) {
			'seed'   => self::seed(),
			'remove' => self::remove(),
			default  => self::state(),
		};
		is_wp_error( $result ) ? WP_CLI::error( $result ) : WP_CLI::line( (string) wp_json_encode( $result, JSON_PRETTY_PRINT ) );
	}

	/**
	 * Let an installer or the site rewrite the demo's words for one business.
	 *
	 * @param array                 $content Kind => rows.
	 * @param array<string, string> $profile business, audience, tone, language.
	 * @return array
	 */
	private static function reword( array $content, array $profile ) {
		$text = array(
			'items'             => array_column( $content['items'], 'title' ),
			'item_texts'        => array_column( $content['items'], 'content' ),
			'changelogs'        => array_column( $content['changelogs'], 'title' ),
			'changelog_texts'   => array_column( $content['changelogs'], 'content' ),
		);

		/**
		 * Filter the demo's words. Shared by every Wbcom product; the second argument says whose they are.
		 *
		 * @since 1.8.3
		 *
		 * @param array  $text    items, item_texts, changelogs, changelog_texts => lists in the same order.
		 * @param string $product 'product-roadmap'.
		 * @param array  $profile business, audience, tone and language, as given.
		 */
		$new = (array) apply_filters( 'wbcom_demo_content', $text, 'product-roadmap', $profile ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- one hook for every Wbcom product.

		foreach ( array(
			'items'           => array( 'items', 'title' ),
			'item_texts'      => array( 'items', 'content' ),
			'changelogs'      => array( 'changelogs', 'title' ),
			'changelog_texts' => array( 'changelogs', 'content' ),
		) as $list => list( $kind, $field ) ) {
			foreach ( $content[ $kind ] as $i => $row ) {
				if ( is_string( $new[ $list ][ $i ] ?? null ) && '' !== trim( $new[ $list ][ $i ] ) ) {
					$content[ $kind ][ $i ][ $field ] = $new[ $list ][ $i ];
				}
			}
		}
		return $content;
	}

	/**
	 * Write the demo.
	 *
	 * @param array  $content Kind => rows.
	 * @param string $build   Build ID.
	 * @param int    $start   Timestamp of the first day.
	 * @param int[]  $people  Members to use as authors, voters and commenters.
	 * @return array<string, int[]> Post IDs by kind.
	 */
	private static function create( array $content, $build, $start, array $people ) {
		$product = Roadmap_Setup::ensure_default_product();
		$authors = $people ? $people : array( get_current_user_id() ?: (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 0 ) );
		$span    = time() - HOUR_IN_SECONDS - $start;
		$created = array(
			'items'      => array(),
			'changelogs' => array(),
		);
		$post    = static function ( array $row, $type, array $meta ) use ( $authors, $build, $start, $span, $product, &$created ) {
			$kind = 'roadmap_item' === $type ? 'items' : 'changelogs';
			$gmt  = gmdate( 'Y-m-d H:i:s', (int) ( $start + $span * $row['created'] ) );
			$id   = wp_insert_post(
				wp_slash(
					array(
						'post_type'     => $type,
						'post_status'   => 'publish',
						'post_title'    => $row['title'],
						'post_content'  => $row['content'],
						'post_author'   => $authors[ count( $created[ $kind ] ) % count( $authors ) ],
						'post_date'     => get_date_from_gmt( $gmt ),
						'post_date_gmt' => $gmt,
						'meta_input'    => $meta + array( self::MARKER => $build ),
					)
				)
			);
			if ( $id ) {
				$created[ $kind ][] = $id;
				wp_set_object_terms( $id, $product, 'roadmap_product' );
			}
			return $id;
		};

		$status_names   = array(
			'planned'      => __( 'Planned', 'product-roadmap' ),
			'in-progress'  => __( 'In Progress', 'product-roadmap' ),
			'completed'    => __( 'Completed', 'product-roadmap' ),
			'on-hold'      => __( 'On Hold', 'product-roadmap' ),
			'under-review' => __( 'Under Review', 'product-roadmap' ),
		);
		$category_names = array(
			'features'     => __( 'Features', 'product-roadmap' ),
			'improvements' => __( 'Improvements', 'product-roadmap' ),
			'integrations' => __( 'Integrations', 'product-roadmap' ),
			'security'     => __( 'Security', 'product-roadmap' ),
			'bug-fixes'    => __( 'Bug Fixes', 'product-roadmap' ),
		);

		foreach ( $content['items'] as $n => $row ) {
			$id = $post(
				$row,
				'roadmap_item',
				array_filter(
					array(
						'_roadmap_priority'         => $row['priority'],
						'_roadmap_progress'         => $row['progress'],
						'_roadmap_target_date'      => isset( $row['target'] ) ? gmdate( 'Y-m-d', time() + $row['target'] * DAY_IN_SECONDS ) : null,
						'_roadmap_completion_notes' => $row['notes'] ?? null,
						'_roadmap_source'           => empty( $row['suggested'] ) ? null : 'suggestion',
					),
					static fn( $value ) => null !== $value
				)
			);
			if ( ! $id ) {
				continue;
			}
			wp_set_object_terms( $id, self::term( $row['status'], $status_names[ $row['status'] ], 'roadmap_status', $build ), 'roadmap_status' );
			wp_set_object_terms( $id, self::term( $row['category'], $category_names[ $row['category'] ], 'roadmap_category', $build ), 'roadmap_category' );

			$since = (int) get_post_time( 'U', true, $id );
			self::vote( $id, $row['votes'], $since, $people );
			foreach ( $row['comments'] as $i => $text ) {
				self::comment( $id, $text, (int) ( $since + ( time() - $since ) * ( $i + 1 ) / ( count( $row['comments'] ) + 1 ) ), $n + $i, $people );
			}
		}

		foreach ( $content['changelogs'] as $row ) {
			$post(
				$row,
				'roadmap_changelog',
				array(
					'_changelog_version'      => $row['version'],
					'_changelog_release_date' => gmdate( 'Y-m-d', (int) ( $start + $span * $row['created'] ) ),
					'_changelog_release_type' => $row['release_type'],
					'_changelog_items'        => array_map( static fn( $line ) => array_combine( array( 'type', 'description' ), $line ), $row['items'] ),
				)
			);
		}

		return $created;
	}

	/**
	 * A term by slug, made (and marked) when the site does not have it.
	 *
	 * @param string $slug     Slug.
	 * @param string $name     Name for a new term.
	 * @param string $taxonomy Taxonomy.
	 * @param string $build    Build ID.
	 * @return int
	 */
	private static function term( $slug, $name, $taxonomy, $build ) {
		$term = get_term_by( 'slug', $slug, $taxonomy ) ?: get_term_by( 'name', $name, $taxonomy );
		if ( $term ) {
			return $term->term_id;
		}
		$new = wp_insert_term( $name, $taxonomy, array( 'slug' => $slug ) );
		if ( is_wp_error( $new ) ) {
			return 0;
		}
		update_term_meta( $new['term_id'], self::MARKER, $build );
		return $new['term_id'];
	}

	/**
	 * Give a demo item real vote rows, so its count survives every recount.
	 *
	 * @param int   $item_id Item.
	 * @param int   $count   How many, at most 254.
	 * @param int   $since   Timestamp of the item.
	 * @param int[] $people  Members who vote first.
	 * @return void
	 */
	private static function vote( $item_id, $count, $since, array $people ) {
		global $wpdb;

		$rows   = array();
		$values = array();
		for ( $i = 1; $i <= $count; $i++ ) {
			$user_id = $people[ $i - 1 ] ?? 0;
			$rows[]  = $user_id ? '(%d, %d, NULL, 1, %s)' : '(%d, NULL, %s, 1, %s)';
			array_push( $values, $item_id, $user_id ? $user_id : self::VOTER_NET . $i, gmdate( 'Y-m-d H:i:s', (int) ( $since + ( time() - $since ) * $i / ( $count + 1 ) ) ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- custom table; placeholders built above.
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}roadmap_votes (item_id, user_id, guest_ip, vote_value, created_at) VALUES " . implode( ', ', $rows ), $values ) );

		Roadmap_API::get_instance()->update_vote_count( $item_id );
	}

	/**
	 * A comment, by a member or by a made-up guest.
	 *
	 * @param int    $item_id Item.
	 * @param string $text    Comment.
	 * @param int    $time    Timestamp.
	 * @param int    $n       Picks who writes it.
	 * @param int[]  $people  Members.
	 * @return void
	 */
	private static function comment( $item_id, $text, $time, $n, array $people ) {
		$guests = array( 'Maya Fernandez', 'Daniel Okafor', 'Sofie Lindgren', 'Arjun Mehta', 'Claire Dubois', 'Tom Whitaker' );
		$user   = $people ? get_userdata( $people[ ( $n + 1 ) % count( $people ) ] ) : null;
		$name   = $user ? $user->display_name : $guests[ $n % count( $guests ) ];
		$gmt    = gmdate( 'Y-m-d H:i:s', $time );

		wp_insert_comment(
			wp_slash(
				array(
					'comment_post_ID'      => $item_id,
					'comment_content'      => $text,
					'user_id'              => $user ? $user->ID : 0,
					'comment_author'       => $name,
					'comment_author_email' => $user ? $user->user_email : sanitize_title( $name ) . '@example.com',
					'comment_date'         => get_date_from_gmt( $gmt ),
					'comment_date_gmt'     => $gmt,
					'comment_approved'     => 1,
				)
			)
		);
	}

	/**
	 * Run something that sends no mail and calls no webhook.
	 *
	 * @param callable $run What to run.
	 * @return mixed
	 */
	private static function quietly( callable $run ) {
		$notify = array( Roadmap_Notifications::get_instance(), 'handle_roadmap_status_change' );
		add_filter( 'pre_wp_mail', '__return_false', 99 );
		remove_action( 'set_object_terms', $notify, 10 );
		try {
			return $run();
		} finally {
			remove_filter( 'pre_wp_mail', '__return_false', 99 );
			add_action( 'set_object_terms', $notify, 10, 6 );
		}
	}
}
