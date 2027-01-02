<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Roadmap_API {

	private static $instance = null;
	private $namespace       = 'roadmap/v1';

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes() {
		// Get roadmap items
		register_rest_route(
			$this->namespace,
			'/items',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_items' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'product'  => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
						'description'       => __( 'Product slug to filter roadmap items', 'product-roadmap' ),
					),
					'status'   => array(
						'sanitize_callback' => 'sanitize_text_field',
					),
					'category' => array(
						'sanitize_callback' => 'sanitize_text_field',
					),
					'page'     => array(
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
					'per_page' => array(
						'default'           => 100,
						'sanitize_callback' => 'absint',
						// Capped: this route is public, and each item costs
						// work. Without a ceiling an anonymous caller chose the
						// page size, which on a large board is a cheap way to
						// make the site do thousands of queries per request.
						'validate_callback' => array( __CLASS__, 'validate_per_page' ),
					),
					'search'   => array(
						'sanitize_callback' => 'sanitize_text_field',
						'description'       => __( 'Free-text search across title and content.', 'product-roadmap' ),
					),
					'sort'     => array(
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
						'description'       => __( 'One of: votes, recent, comments, priority, title.', 'product-roadmap' ),
					),
					'status_counts' => array(
						'default'           => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
						'description'       => __( 'Add the number of matching items per status, over all pages.', 'product-roadmap' ),
					),
				),
			)
		);

		// Vote on item
		register_rest_route(
			$this->namespace,
			'/vote',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'submit_vote' ),
				'permission_callback' => array( $this, 'can_vote' ),
				'args'                => array(
					'item_id'    => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'vote_value' => array(
						'default'           => 1,
						'sanitize_callback' => function ( $value ) {
							return intval( $value );
						},
						'validate_callback' => function ( $value ) {
							$int_val = intval( $value );
							return in_array( $int_val, array( -1, 0, 1 ), true );
						},
					),
				),
			)
		);

		// Submit comment
		register_rest_route(
			$this->namespace,
			'/comment',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'submit_comment' ),
				'permission_callback' => array( $this, 'can_comment' ),
				'args'                => array(
					'item_id' => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'content' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_textarea_field',
					),
				),
			)
		);

		// Suggest new item
		register_rest_route(
			$this->namespace,
			'/suggest',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'submit_suggestion' ),
				'permission_callback' => array( $this, 'can_suggest' ),
				'args'                => array(
					'title'       => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'description' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					// Members suggest into what the owner has; they never add a category or product.
					'category'    => array(
						'validate_callback' => self::validate_term( 'roadmap_category' ),
						'sanitize_callback' => 'sanitize_text_field',
					),
					'product'     => array(
						'validate_callback' => self::validate_term( 'roadmap_product' ),
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		// Get statistics
		register_rest_route(
			$this->namespace,
			'/stats',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_stats' ),
				'permission_callback' => '__return_true',
			)
		);

		$date = array(
			'validate_callback' => array( __CLASS__, 'validate_date' ),
			'sanitize_callback' => 'sanitize_text_field',
		);

		// Frontend management endpoints
		register_rest_route(
			$this->namespace,
			'/items/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'can_edit_this_item' ),
					'args'                => array(
						'title'       => array(
							'sanitize_callback' => 'sanitize_text_field',
						),
						'content'     => array(
							'sanitize_callback' => array( __CLASS__, 'sanitize_item_content' ),
						),
						'status'      => array(
							'validate_callback' => self::validate_term( 'roadmap_status' ),
							'sanitize_callback' => 'sanitize_text_field',
						),
						'category'    => array(
							'sanitize_callback' => 'sanitize_text_field',
						),
						'priority'    => array(
							'sanitize_callback' => 'sanitize_text_field',
						),
						'target_date' => $date,
						'start_date'  => $date,
						'end_date'    => $date,
					),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'can_delete_this_item' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/items',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'create_item' ),
				'permission_callback' => array( $this, 'can_create_item' ),
				'args'                => array(
					'title'       => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'content'     => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					// No default here: create_item() uses the owner's Default Status.
					'status'      => array(
						'validate_callback' => self::validate_term( 'roadmap_status' ),
						'sanitize_callback' => 'sanitize_text_field',
					),
					'category'    => array(
						'sanitize_callback' => 'sanitize_text_field',
					),
					'priority'    => array(
						'default'           => 'medium',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'target_date' => $date,
					'start_date'  => $date,
					'end_date'    => $date,
					// One product slug. Declared so an array of products is
					// rejected instead of reaching wp_set_object_terms() unsanitized.
					'product'     => array(
						'type'              => 'string',
						'validate_callback' => self::validate_term( 'roadmap_product' ),
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		// Settings endpoints
		register_rest_route(
			$this->namespace,
			'/settings',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'can_manage_settings' ),
				),
			)
		);

		// Changelog endpoints
		register_rest_route(
			$this->namespace,
			'/changelog',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_changelogs' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'product' => array(
						'sanitize_callback' => 'sanitize_text_field',
					),
					'limit'   => array(
						'default'           => 10,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/changelog/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_changelog' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$this->namespace,
			'/changelog-types',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_changelog_types' ),
				'permission_callback' => '__return_true',
			)
		);

		// Comment listing endpoint (the POST /comment route is registered above).
		register_rest_route(
			$this->namespace,
			'/items/(?P<id>\d+)/comments',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_item_comments' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'page'     => array(
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
					'per_page' => array(
						'default'           => 100,
						'sanitize_callback' => 'absint',
						'validate_callback' => array( __CLASS__, 'validate_per_page' ),
					),
				),
			)
		);

		// Allow pro addon to register additional routes
		do_action( 'roadmap_register_api_routes', $this->namespace );
	}

	/**
	 * Check that a request names a term that exists. wp_set_object_terms() makes missing terms, so a
	 * typing mistake in a status became a new column on the board.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return callable
	 */
	private static function validate_term( $taxonomy ) {
		return static function ( $value, $request, $param ) use ( $taxonomy ) {
			// "main" is the board every site has: made when it is missing.
			if ( is_string( $value ) && ( '' === $value || ( 'main' === $value && 'roadmap_product' === $taxonomy ) || term_exists( $value, $taxonomy ) ) ) {
				return true;
			}
			return new WP_Error(
				'rest_invalid_param',
				sprintf(
					/* translators: 1: field name, 2: list of values */
					__( '%1$s must be one of: %2$s.', 'product-roadmap' ),
					$param,
					implode( ', ', get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false, 'fields' => 'slugs' ) ) )
				)
			);
		};
	}

	/**
	 * A stored or imported date as YYYY-MM-DD. Reads 12/31/2026 and 31/12/2026 too; a date that can be
	 * read two ways (03/04/2026) or not at all gives an empty string. Pro's CSV import calls it.
	 *
	 * @since 1.8.3
	 * @param mixed $value Date.
	 * @return string
	 */
	public static function read_date( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})(?!\d)/', $value, $m ) ) {
			list( , $year, $month, $day ) = $m;
		} elseif ( preg_match( '#^(\d{1,2})([/.-])(\d{1,2})\2(\d{4})$#', $value, $m ) ) {
			list( , $month, , $day, $year ) = $m;
			if ( $month <= 12 && $day <= 12 && (int) $month !== (int) $day ) {
				return '';
			}
			if ( $month > 12 ) {
				list( $month, $day ) = array( $day, $month );
			}
		} else {
			return '';
		}
		return checkdate( (int) $month, (int) $day, (int) $year ) ? sprintf( '%04d-%02d-%02d', $year, $month, $day ) : '';
	}

	/**
	 * A day that exists, as YYYY-MM-DD. Empty clears the date.
	 *
	 * @param mixed                $value   Date.
	 * @param WP_REST_Request|null $request Request, not used.
	 * @param string               $param   Field name.
	 * @return true|WP_Error
	 */
	public static function validate_date( $value, $request, $param ) {
		if ( '' === $value || ( is_string( $value ) && preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) ) {
			return true;
		}
		/* translators: %s: field name */
		return new WP_Error( 'rest_invalid_param', sprintf( __( '%s is not a valid date. Use YYYY-MM-DD.', 'product-roadmap' ), $param ), array( 'status' => 400 ) );
	}

	/**
	 * One roadmap item.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( $request ) {
		if ( ! Roadmap_Permissions::can_read_item( $request['id'] ) ) {
			return $this->invalid_item_error( $request['id'] );
		}
		return new WP_REST_Response( $this->format_item( get_post( $request['id'] ) ), 200 );
	}

	public function get_items( $request ) {
		$params = $request->get_params();

		$args = array(
			'post_type'      => 'roadmap_item',
			'posts_per_page' => $params['per_page'],
			'paged'          => $params['page'],
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- API endpoint requires filtering
			'meta_query'     => array(),
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- API endpoint requires filtering
			'tax_query'      => array(
				'relation' => 'AND',
			),
		);

		// Only show published posts on frontend (pending is for backend only)
		$args['post_status'] = 'publish';

		// Filter by product (mandatory)
		$product_filter = $params['product'];

		if ( ! $product_filter ) {
			return new WP_Error( 'missing_product', __( 'Product parameter is required', 'product-roadmap' ), array( 'status' => 400 ) );
		}

		// Accept either a slug or a term id and normalise to a slug here, before
		// the free/Pro branch below - Pro's filter expects a slug, so resolving
		// it in only one branch would fix the board for free sites and leave it
		// empty for Pro ones. A numeric id used to match nothing and return an
		// empty board with HTTP 200, indistinguishable from "no items".
		if ( is_numeric( $product_filter ) ) {
			$product_term = get_term( (int) $product_filter, 'roadmap_product' );

			if ( $product_term && ! is_wp_error( $product_term ) ) {
				$product_filter    = $product_term->slug;
				$params['product'] = $product_term->slug;
			}
		}

		if ( defined( 'ROADMAP_PRO_ACTIVE' ) && ROADMAP_PRO_ACTIVE ) {
			// Let pro addon handle product filtering
			$args = apply_filters( 'roadmap_api_filter_by_product', $args, $product_filter );
		} else {
			// Accept either a slug or a term id. The route documented a slug,
			// but the admin screens and Pro's own analytics links pass numeric
			// ids - and a numeric id matched nothing, returning an empty board
			// with HTTP 200 and no way to tell "no items" from "wrong id".
			$args['tax_query'][] = array(
				'taxonomy' => 'roadmap_product',
				'field'    => 'slug',
				'terms'    => $product_filter,
			);
		}

		// Filter by status
		if ( ! empty( $params['status'] ) ) {
			$args['tax_query'][] = array(
				'taxonomy' => 'roadmap_status',
				'field'    => 'slug',
				'terms'    => $params['status'],
			);
		}

		// Filter by category
		if ( ! empty( $params['category'] ) ) {
			$args['tax_query'][] = array(
				'taxonomy' => 'roadmap_category',
				'field'    => 'slug',
				'terms'    => $params['category'],
			);
		}

		// Free-text search. Applied server-side so it searches the whole board,
		// not just the page the client happens to have loaded.
		if ( ! empty( $params['search'] ) ) {
			$args['s'] = $params['search'];
			// As WordPress's own search: no match on text the reader cannot open.
			if ( ! Roadmap_Permissions::can_edit_items() ) {
				$args['has_password'] = false;
			}
		}

		$args = $this->apply_sort_args( $args, $params['sort'] ?? '' );

		// Priority is a word, not a number, so it needs an explicit ranking in
		// SQL. Added and removed around this one query so nothing else on the
		// request is affected.
		$order_by_priority = ! empty( $args['roadmap_order_priority'] );
		$order_by_votes    = ! empty( $args['roadmap_order_votes'] );
		unset( $args['roadmap_order_priority'], $args['roadmap_order_votes'] );

		if ( $order_by_priority ) {
			add_filter( 'posts_orderby', array( $this, 'order_by_priority_rank' ), 10, 2 );
		}
		if ( $order_by_votes ) {
			add_filter( 'posts_orderby', array( $this, 'order_by_votes' ) );
		}

		/**
		 * Allow the pro addon to add advanced query filters (priority, progress,
		 * assignee, date range, dependencies) to the roadmap items query.
		 *
		 * @param array $args   The WP_Query args.
		 * @param array $params The REST request params.
		 */
		$args = apply_filters( 'roadmap_api_query_args', $args, $params );

		// Run the query
		$query = new WP_Query( $args );

		if ( $order_by_priority ) {
			remove_filter( 'posts_orderby', array( $this, 'order_by_priority_rank' ), 10 );
		}
		if ( $order_by_votes ) {
			remove_filter( 'posts_orderby', array( $this, 'order_by_votes' ) );
		}

		$items = array();

		// Prime caches to avoid N+1 queries
		if ( ! empty( $query->posts ) ) {
			$post_ids = wp_list_pluck( $query->posts, 'ID' );

			// Prime post meta cache for all posts at once
			update_postmeta_cache( $post_ids );

			// Prime term cache for all posts at once
			update_object_term_cache( $post_ids, 'roadmap_item' );

			// Batch fetch all vote statuses in single query
			$user_votes = $this->get_user_votes_batch( $post_ids );

			foreach ( $query->posts as $post ) {
				$items[] = $this->format_item( $post, $user_votes );
			}
		}

		$data = array(
			'items'        => $items,
			'total'        => $query->found_posts,
			'pages'        => $query->max_num_pages,
			'current_page' => $params['page'],
		);
		if ( ! empty( $params['status_counts'] ) ) {
			$data['status_counts'] = $this->count_by_status( $args );
		}

		return new WP_REST_Response( $data, 200 );
	}

	/**
	 * How many items of a board query each status has, over all pages.
	 *
	 * @param array $args WP_Query arguments of the board.
	 * @return array<string, int> Status slug => items.
	 */
	private function count_by_status( $args ) {
		$counts = array();
		foreach ( wp_list_pluck( $this->get_all_statuses(), 'slug' ) as $slug ) {
			$query           = new WP_Query(
				array(
					'posts_per_page' => 1,
					'paged'          => 1,
					'fields'         => 'ids',
					'tax_query'      => array_merge( $args['tax_query'], array( array( 'taxonomy' => 'roadmap_status', 'field' => 'slug', 'terms' => $slug ) ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- one count per status, only when asked for.
				) + $args
			);
			$counts[ $slug ] = (int) $query->found_posts;
		}
		return $counts;
	}

	/**
	 * Format a roadmap item for API response.
	 *
	 * @param WP_Post    $post       The post object.
	 * @param array|null $user_votes Optional pre-fetched user votes for batch optimization.
	 * @return array Formatted item data.
	 */
	private function format_item( $post, $user_votes = null ) {
		// Use batch vote data if available, otherwise read this one item. The
		// response keeps false (not 0) for "no vote".
		$vote       = null !== $user_votes ? ( $user_votes[ $post->ID ] ?? 0 ) : $this->get_user_vote( $post->ID );
		$user_voted = $vote ? $vote : false;

		$item = array(
			'id'              => $post->ID,
			'title'           => html_entity_decode( $post->post_title, ENT_QUOTES, 'UTF-8' ),
			'content'         => self::html_content( $post->post_content ),
			'excerpt'         => html_entity_decode( wp_trim_words( $post->post_content, 20 ), ENT_QUOTES, 'UTF-8' ),
			'author'          => get_the_author_meta( 'display_name', (int) $post->post_author ),
			'date'            => $post->post_date,
			'modified'        => $post->post_modified,
			'votes'           => (int) get_post_meta( $post->ID, '_roadmap_votes', true ),
			'comment_count'   => (int) $post->comment_count,
			'comments_open'   => comments_open( $post ),
			'priority'        => get_post_meta( $post->ID, '_roadmap_priority', true ),
			'progress'        => (int) get_post_meta( $post->ID, '_roadmap_progress', true ),
			'completion_notes' => get_post_meta( $post->ID, '_roadmap_completion_notes', true ),
			'target_date'     => self::read_date( get_post_meta( $post->ID, '_roadmap_target_date', true ) ),
			'external_link'   => get_post_meta( $post->ID, '_roadmap_external_link', true ),
			'start_date'      => self::read_date( get_post_meta( $post->ID, '_roadmap_start_date', true ) ),
			'end_date'        => self::read_date( get_post_meta( $post->ID, '_roadmap_end_date', true ) ),
			'effort_estimate' => get_post_meta( $post->ID, '_roadmap_effort_estimate', true ),
			'github_issue'    => get_post_meta( $post->ID, '_roadmap_github_issue', true ),
			'status'          => $this->get_item_terms( $post->ID, 'roadmap_status' ),
			'categories'      => $this->get_item_terms( $post->ID, 'roadmap_category' ),
			'user_voted'      => $user_voted,
			'product'         => $this->get_item_terms( $post->ID, 'roadmap_product' ),
			'link'            => get_permalink( $post->ID ),
			'date_label'      => self::date_label( $post->post_date ),
			'target_date_label' => self::date_label( self::read_date( get_post_meta( $post->ID, '_roadmap_target_date', true ) ) ),
			'start_date_label' => self::date_label( self::read_date( get_post_meta( $post->ID, '_roadmap_start_date', true ) ) ),
			'end_date_label'  => self::date_label( self::read_date( get_post_meta( $post->ID, '_roadmap_end_date', true ) ) ),
			'is_suggestion'   => ( 'suggestion' === get_post_meta( $post->ID, '_roadmap_source', true ) ),
		);

		if ( Roadmap_Permissions::can_edit_item( $post->ID ) ) {
			$item['content_text'] = self::text_content( $post->post_content );
		}

		$item = apply_filters( 'roadmap_api_format_item', $item, $post );

		// After the filter, so fields added by other code are covered too.
		$item['protected'] = Roadmap_Permissions::needs_password( $post );
		if ( $item['protected'] ) {
			$item['content'] = self::password_notice();
			$item['excerpt'] = $item['content'];
			unset( $item['content_text'] );
			foreach ( array( 'completion_notes', 'external_link', 'github_issue' ) as $key ) {
				$item[ $key ] = '';
			}
			foreach ( array_keys( $item['custom_fields'] ?? array() ) as $key ) {
				$item['custom_fields'][ $key ]['value'] = '';
			}
		}

		return $item;
	}

	/**
	 * Stored content for the item window, which prints it as HTML. Only "&amp;" is
	 * decoded: decoding "&lt;" or a quote would turn text somebody typed into markup.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	private static function html_content( $content ) {
		return str_replace( '&amp;', '&', $content );
	}

	/**
	 * Stored content for the edit box: the text as it was typed. Text that saving
	 * would shorten (typed codes such as "&lt;b&gt;" become a tag) stays as stored.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	private static function text_content( $content ) {
		$text = trim( html_entity_decode( $content, ENT_QUOTES, 'UTF-8' ) );
		return html_entity_decode( sanitize_textarea_field( $text ), ENT_QUOTES, 'UTF-8' ) === $text ? $text : self::html_content( $content );
	}

	/**
	 * What readers get in place of protected text.
	 *
	 * @return string
	 */
	private static function password_notice() {
		return __( 'This content is protected by a password. Open its page to enter the password.', 'product-roadmap' );
	}

	/**
	 * A saved date in the site's own date format.
	 *
	 * @param string $date Date, with or without a time.
	 * @return string
	 */
	private static function date_label( $date ) {
		$time = $date ? strtotime( $date ) : false;
		return $time ? date_i18n( get_option( 'date_format' ), $time ) : '';
	}

	private function get_item_terms( $post_id, $taxonomy ) {
		// get_the_terms(), not wp_get_post_terms(). The latter builds a fresh
		// WP_Term_Query and does not consult the object term cache that
		// get_items() primes with update_object_term_cache(), so the priming
		// bought nothing and each item cost three extra term queries - 300 on a
		// default 100-item page.
		$terms = get_the_terms( $post_id, $taxonomy );

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return array();
		}

		$formatted = array();

		foreach ( $terms as $term ) {
			$formatted[] = array(
				'id'   => $term->term_id,
				'name' => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
				'slug' => $term->slug,
			);
		}

		return $formatted;
	}

	/**
	 * The current visitor's vote on one item: 1, -1, or 0 for none.
	 *
	 * Logged-in users are matched by user ID, guests by IP (the way
	 * submit_vote() stores them). The one read shared by the REST item
	 * response and the single item template.
	 *
	 * @param int $item_id Roadmap item ID.
	 * @return int
	 */
	public function get_user_vote( $item_id ) {
		$item_id = (int) $item_id;
		$votes   = $this->get_user_votes_batch( array( $item_id ) );

		return $votes[ $item_id ] ?? 0;
	}

	/**
	 * Batch fetch user votes for multiple items in a single query.
	 *
	 * @param array $post_ids Array of post IDs to check votes for.
	 * @return array Associative array of post_id => vote_value.
	 */
	private function get_user_votes_batch( $post_ids ) {
		if ( empty( $post_ids ) ) {
			return array();
		}

		global $wpdb;
		$table   = $wpdb->prefix . 'roadmap_votes';
		$user_id = get_current_user_id();

		// Build placeholders for IN clause
		$placeholders = implode( ',', array_fill( 0, count( $post_ids ), '%d' ) );

		if ( $user_id ) {
			// Logged in user - query by user_id
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders are safe integers
			$query = $wpdb->prepare(
				"SELECT item_id, vote_value FROM {$table} WHERE user_id = %d AND item_id IN ({$placeholders})",
				array_merge( array( $user_id ), $post_ids )
			);
		} else {
			// Guest user - query by IP
			$guest_ip = $this->get_user_ip();
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders are safe integers
			$query = $wpdb->prepare(
				"SELECT item_id, vote_value FROM {$table} WHERE guest_ip = %s AND item_id IN ({$placeholders})",
				array_merge( array( $guest_ip ), $post_ids )
			);
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Query is prepared above, custom table for batch performance
		$results = $wpdb->get_results( $query );

		$votes = array();
		if ( $results ) {
			foreach ( $results as $row ) {
				$votes[ (int) $row->item_id ] = (int) $row->vote_value;
			}
		}

		return $votes;
	}

	/**
	 * Transient-based rate limiter. Keys by user ID when logged in, otherwise by
	 * IP. Returns WP_Error (429) once the window limit is reached.
	 *
	 * @param string $action Action slug (vote, suggestion).
	 * @param int    $max    Max attempts allowed within the window.
	 * @param int    $window Window length in seconds.
	 * @return true|WP_Error
	 */
	private function rate_limit_check( $action, $max, $window ) {
		$user_id = get_current_user_id();
		if ( $user_id ) {
			$id = 'u' . $user_id;
		} else {
			$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
			$id = 'ip' . md5( $ip );
		}

		$key      = 'roadmap_rl_' . $action . '_' . $id;
		$attempts = (int) get_transient( $key );

		if ( $attempts >= $max ) {
			return new WP_Error(
				'rate_limited',
				__( 'You are doing that too often. Please slow down and try again shortly.', 'product-roadmap' ),
				array( 'status' => 429 )
			);
		}

		set_transient( $key, $attempts + 1, $window );
		return true;
	}

	public function submit_vote( $request ) {
		$item_id    = $request->get_param( 'item_id' );
		$vote_value = $request->get_param( 'vote_value' );
		$user_id    = get_current_user_id();

		// Throttle vote flooding (per user, or per IP for guests). Generous so
		// normal browsing is never blocked, but stops rapid-fire abuse.
		$limit = $this->rate_limit_check( 'vote', 30, MINUTE_IN_SECONDS );
		if ( is_wp_error( $limit ) ) {
			return $limit;
		}

		if ( ! Roadmap_Permissions::can_read_item( $item_id ) ) {
			return $this->invalid_item_error( $item_id );
		}

		global $wpdb;
		$table = $wpdb->prefix . 'roadmap_votes';

		$existing_vote = null;
		$insert_data   = array(
			'item_id'    => $item_id,
			'vote_value' => $vote_value,
		);
		$where_clause  = array();

		if ( $user_id ) {
			// Logged in user
			$existing_vote = $wpdb->get_row(
				$wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT * FROM {$table} WHERE user_id = %d AND item_id = %d",
					$user_id,
					$item_id
				)
			); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table, caching not needed for vote submission

			$insert_data['user_id'] = $user_id;
			$where_clause           = array(
				'user_id' => $user_id,
				'item_id' => $item_id,
			);
		} else {
			// Guest user
			$guest_ip      = $this->get_user_ip();
			$existing_vote = $wpdb->get_row(
				$wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT * FROM {$table} WHERE guest_ip = %s AND item_id = %d",
					$guest_ip,
					$item_id
				)
			); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table, caching not needed for vote submission

			$insert_data['guest_ip']   = $guest_ip;
			$insert_data['user_agent'] = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
			$where_clause              = array(
				'guest_ip' => $guest_ip,
				'item_id'  => $item_id,
			);
		}

		if ( $existing_vote ) {
			// Update existing vote
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table update
			$written = $wpdb->update(
				$table,
				array( 'vote_value' => $vote_value ),
				$where_clause
			);
		} else {
			// Insert new vote
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table insert
			$written = $wpdb->insert( $table, $insert_data );
		}

		// Never report a vote as stored without checking the write. This
		// returned success while silently dropping every guest vote on installs
		// whose votes table was missing the guest_ip column, and the visitor was
		// told their vote counted.
		if ( false === $written ) {
			return new WP_Error(
				'vote_failed',
				__( 'Your vote could not be saved. Please try again.', 'product-roadmap' ),
				array( 'status' => 500 )
			);
		}

		// Update vote count
		$this->update_vote_count( $item_id );

		do_action( 'roadmap_vote_submitted', $item_id, $user_id, $vote_value );

		return new WP_REST_Response(
			array(
				'success'    => true,
				'vote_count' => (int) get_post_meta( $item_id, '_roadmap_votes', true ),
			),
			200
		);
	}

	/**
	 * SQL condition for a live vote. A removed vote keeps its row with
	 * vote_value 0, so every count of votes or voters must use this, the same
	 * rule the board count uses. Pro's analytics, digest and profiles call it.
	 *
	 * @param string $alias Table alias including the dot, e.g. 'v.'.
	 * @return string
	 */
	public static function active_vote_sql( $alias = '' ) {
		return $alias . 'vote_value > 0';
	}

	/**
	 * True when the hidden "website" honeypot field was filled (a bot). One
	 * check for both public write routes: this one and Pro's guest route.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function honeypot_tripped( $request ) {
		return ! empty( $request->get_param( 'website' ) );
	}

	/**
	 * Recount an item's votes into _roadmap_votes (the one place that does).
	 *
	 * Public so Pro (item merge) stores the same number the board shows.
	 *
	 * @param int $item_id Roadmap item ID.
	 * @return void
	 */
	public function update_vote_count( $item_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'roadmap_votes';

		// COUNT, not SUM. The stored value is displayed as "Votes" on the board
		// and in the admin, and SUM(vote_value) is a net score that downvotes
		// silently reduce - so a board could show fewer votes than it had
		// voters, and Pro's analytics (which counts rows) never reconciled with
		// it. One meaning of "Votes" everywhere: how many people voted.
		// A removed vote keeps its row with vote_value 0 and stops counting here.
		$vote_count = $wpdb->get_var(
			// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- the fragment is a constant from Roadmap_API::active_vote_sql() or absint'd ids, never user input.
			$wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT COUNT(*) FROM {$table} WHERE item_id = %d AND " . self::active_vote_sql(),
				$item_id
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table, vote count is cached in post meta
			// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared

		update_post_meta( $item_id, '_roadmap_votes', (int) $vote_count );
	}

	public function submit_suggestion( $request ) {
		// Honeypot: a hidden field real users never fill. Bots that fill every
		// input trip it; return a fake success so they don't retry.
		if ( self::honeypot_tripped( $request ) ) {
			return rest_ensure_response( array( 'success' => true, 'id' => 0 ) );
		}

		$error = $this->empty_title_error( $request );
		if ( $error ) {
			return $error;
		}

		// Throttle suggestion spam (per user, or per IP for guests).
		$limit = $this->rate_limit_check( 'suggestion', 5, HOUR_IN_SECONDS );
		if ( is_wp_error( $limit ) ) {
			return $limit;
		}

		$title       = $request->get_param( 'title' );
		$description = $request->get_param( 'description' );
		$category    = $request->get_param( 'category' );
		$user_id     = get_current_user_id();

		// Check if auto-approve is enabled (default is false - submissions go to pending)
		$global_settings = Roadmap_Settings::get();
		$auto_approve    = ! empty( $global_settings['auto_approve_suggestions'] );
		// IMPORTANT: Default behavior is to set posts to 'pending' for admin review
		$post_status = $auto_approve ? 'publish' : 'pending';

		$post_data = array(
			'post_title'   => $title,
			'post_content' => $description,
			'post_type'    => 'roadmap_item',
			'post_status'  => $post_status,
			'post_author'  => $user_id,
		);

		$post_id = wp_insert_post( wp_slash( $post_data ), true );

		if ( $post_id && ! is_wp_error( $post_id ) ) {
			// Flag this item as user-suggested so it can be told apart from
			// admin-created items even after it is approved and published.
			update_post_meta( $post_id, '_roadmap_source', 'suggestion' );

			// Set status based on settings - use configured default status for all suggestions
			$default_status = $global_settings['suggestion_default_status'];
			if ( ! term_exists( $default_status, 'roadmap_status' ) ) { // Deleted by the owner: setting it would create it again.
				$default_status = Roadmap_Settings::default_status( $request->get_param( 'product' ) );
			}
			wp_set_object_terms( $post_id, $default_status, 'roadmap_status' );

			// Set category if provided
			if ( $category ) {
				wp_set_object_terms( $post_id, $category, 'roadmap_category' );
			}

			// Assign the product taxonomy: use the product the suggestion was made
			// on (passed from the shortcode's current product), falling back to the
			// configured default product. (Matches create_item; the taxonomy is the
			// single source of truth for product association.)
			$product = $request->get_param( 'product' );
			if ( empty( $product ) ) {
				// roadmap_default_product is never written - the owner's actual
				// default lives in roadmap_default_product_id (a term ID, set by
				// the setup wizard / demo import). Resolve it to a slug; fall
				// back to 'main' only when no default has ever been configured.
				$product           = 'main';
				$default_product_id = (int) get_option( 'roadmap_default_product_id' );
				if ( $default_product_id ) {
					$default_term = get_term( $default_product_id, 'roadmap_product' );
					if ( $default_term && ! is_wp_error( $default_term ) ) {
						$product = $default_term->slug;
					}
				}
			}
			wp_set_object_terms( $post_id, sanitize_text_field( $product ), 'roadmap_product' );

			// Set priority if provided
			$priority = $request->get_param( 'priority' );
			if ( $priority ) {
				update_post_meta( $post_id, '_roadmap_priority', sanitize_text_field( $priority ) );
			}

			// Set external link if provided
			$external_link = $request->get_param( 'external_link' );
			if ( $external_link ) {
				update_post_meta( $post_id, '_roadmap_external_link', esc_url_raw( $external_link ) );
			}

			do_action( 'roadmap_suggestion_submitted', $post_id, $user_id );

			return new WP_REST_Response(
				array(
					'success' => true,
					'message' => __( 'Thank you for your suggestion!', 'product-roadmap' ),
					'id'      => $post_id,
				),
				200
			);
		}

		return new WP_Error( 'suggestion_failed', __( 'Failed to submit suggestion', 'product-roadmap' ), array( 'status' => 500 ) );
	}

	public function get_stats( $request ) {
		$stats = array(
			'total_items'     => wp_count_posts( 'roadmap_item' )->publish,
			'total_votes'     => $this->get_total_votes(),
			'total_comments'  => $this->get_total_comments(),
			'items_by_status' => $this->get_items_by_status(),
		);

		return new WP_REST_Response( $stats, 200 );
	}

	private function get_total_votes() {
		global $wpdb;
		$table = $wpdb->prefix . 'roadmap_votes';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Statistics endpoint, caching not needed
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Statistics endpoint; the table name and the vote rule are constants
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE " . self::active_vote_sql() );
	}

	private function get_total_comments() {
		global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Statistics endpoint, caching not needed
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM $wpdb->comments WHERE comment_approved = '1' AND comment_post_ID IN (
                SELECT ID FROM $wpdb->posts WHERE post_type = %s AND post_status = 'publish'
            )",
				'roadmap_item'
			)
		);
	}

	private function get_items_by_status() {
		$statuses = get_terms(
			array(
				'taxonomy'   => 'roadmap_status',
				'hide_empty' => false,
			)
		);

		$counts = array();

		foreach ( $statuses as $status ) {
			$counts[ $status->slug ] = array(
				'name'  => html_entity_decode( $status->name, ENT_QUOTES, 'UTF-8' ),
				'count' => $status->count,
			);
		}

		return $counts;
	}

	/**
	 * Published item counts per product, and per status within each product.
	 *
	 * Two grouped queries for the whole archive, replacing what used to be an
	 * unbounded WP_Query per product plus a term query per item - roughly
	 * 20,000 queries on a ten-product, 2000-item site, on a public page.
	 *
	 * @return array{totals: array<int,int>, statuses: array<int, array<string,int>>}
	 */
	/**
	 * Keep the public page size within a sane ceiling.
	 *
	 * Filterable so a site that genuinely wants larger pages can raise it
	 * deliberately rather than by accident.
	 *
	 * @param mixed $value Submitted per_page.
	 * @return bool
	 */
	public static function validate_per_page( $value ) {
		$max = (int) apply_filters( 'roadmap_max_per_page', 200 );

		return is_numeric( $value ) && (int) $value > 0 && (int) $value <= $max;
	}

	public static function get_product_item_counts() {
		global $wpdb;

		$cache_key = 'roadmap_product_item_counts';
		$cached    = wp_cache_get( $cache_key, 'roadmap' );

		if ( false !== $cached ) {
			return $cached;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- grouped aggregate, cached below
		$rows = $wpdb->get_results(
			"SELECT pt.term_id AS product_id, st.slug AS status_slug, COUNT(DISTINCT p.ID) AS total
			   FROM {$wpdb->posts} p
			   INNER JOIN {$wpdb->term_relationships} ptr ON ptr.object_id = p.ID
			   INNER JOIN {$wpdb->term_taxonomy} ptt ON ptt.term_taxonomy_id = ptr.term_taxonomy_id AND ptt.taxonomy = 'roadmap_product'
			   INNER JOIN {$wpdb->terms} pt ON pt.term_id = ptt.term_id
			   LEFT JOIN {$wpdb->term_relationships} str ON str.object_id = p.ID
			   LEFT JOIN {$wpdb->term_taxonomy} stt ON stt.term_taxonomy_id = str.term_taxonomy_id AND stt.taxonomy = 'roadmap_status'
			   LEFT JOIN {$wpdb->terms} st ON st.term_id = stt.term_id
			  WHERE p.post_type = 'roadmap_item' AND p.post_status = 'publish'
			  GROUP BY pt.term_id, st.slug"
		);

		$totals   = array();
		$statuses = array();

		foreach ( $rows as $row ) {
			$product_id = (int) $row->product_id;
			$count      = (int) $row->total;

			if ( ! isset( $statuses[ $product_id ] ) ) {
				$statuses[ $product_id ] = array();
			}

			if ( ! empty( $row->status_slug ) ) {
				$statuses[ $product_id ][ $row->status_slug ] = $count;
			}
		}

		// A post with two status terms would be counted once per status, so the
		// product total is taken from its own aggregate rather than summed.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- grouped aggregate, cached below
		$total_rows = $wpdb->get_results(
			"SELECT pt.term_id AS product_id, COUNT(DISTINCT p.ID) AS total
			   FROM {$wpdb->posts} p
			   INNER JOIN {$wpdb->term_relationships} ptr ON ptr.object_id = p.ID
			   INNER JOIN {$wpdb->term_taxonomy} ptt ON ptt.term_taxonomy_id = ptr.term_taxonomy_id AND ptt.taxonomy = 'roadmap_product'
			   INNER JOIN {$wpdb->terms} pt ON pt.term_id = ptt.term_id
			  WHERE p.post_type = 'roadmap_item' AND p.post_status = 'publish'
			  GROUP BY pt.term_id"
		);

		foreach ( $total_rows as $row ) {
			$totals[ (int) $row->product_id ] = (int) $row->total;
		}

		$counts = array(
			'totals'   => $totals,
			'statuses' => $statuses,
		);

		wp_cache_set( $cache_key, $counts, 'roadmap', 5 * MINUTE_IN_SECONDS );

		return $counts;
	}

	/**
	 * Order results by priority rank rather than alphabetically.
	 *
	 * Only attached around the single query that asked for it.
	 *
	 * @param string   $orderby Current ORDER BY clause.
	 * @param WP_Query $query   Query being run.
	 * @return string
	 */
	public function order_by_priority_rank( $orderby, $query ) {
		global $wpdb;

		return $wpdb->prepare(
			"FIELD( {$wpdb->postmeta}.meta_value, %s, %s, %s, %s ) DESC, {$wpdb->posts}.post_date DESC",
			'critical',
			'high',
			'medium',
			'low'
		);
	}

	/**
	 * Translate the client's sort choice into WP_Query ordering.
	 *
	 * Sorting has to happen in the query, not in the browser: sorting the
	 * loaded page only ever produced the top of page one, which on a large
	 * board is not the top of the board.
	 *
	 * @param array  $args WP_Query args being built.
	 * @param string $sort Requested sort key.
	 * @return array
	 */
	private function apply_sort_args( $args, $sort ) {
		switch ( $sort ) {
			case 'votes':
				// Ordered by a posts_orderby filter (see below): a meta query either drops the items nobody
				// has voted on yet (no _roadmap_votes row) or sorts them by another field's value.
				$args['roadmap_order_votes'] = true;
				break;

			case 'comments':
				$args['orderby'] = 'comment_count';
				$args['order']   = 'DESC';
				break;

			case 'title':
				$args['orderby'] = 'title';
				$args['order']   = 'ASC';
				break;

			case 'priority':
				// Priority is stored as a word in _roadmap_priority, so ordering
				// by meta_value alphabetically would give critical, high, low,
				// medium - wrong. Order by an explicit ranking instead, applied
				// through a one-shot posts_orderby filter (see below).
				$args['meta_key']              = '_roadmap_priority'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- required for priority ordering
				$args['roadmap_order_priority'] = true;
				break;

			case 'recent':
			default:
				$args['orderby'] = 'date';
				$args['order']   = 'DESC';
				break;
		}

		return $args;
	}

	/**
	 * Most voted first, an item without votes as zero, newest first among equals.
	 *
	 * @return string ORDER BY clause.
	 */
	public function order_by_votes() {
		global $wpdb;
		return "( SELECT COALESCE( MAX( CAST( pm.meta_value AS SIGNED ) ), 0 ) FROM {$wpdb->postmeta} pm WHERE pm.post_id = {$wpdb->posts}.ID AND pm.meta_key = '_roadmap_votes' ) DESC, {$wpdb->posts}.post_date DESC";
	}

	/**
	 * Refuse a title with nothing to read in it.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_Error|null
	 */
	private function empty_title_error( $request ) {
		$title = $request->get_param( 'title' );
		if ( null === $title || preg_match( '/[^\p{Z}\p{C}]/u', $title ) ) {
			return null;
		}
		return new WP_Error( 'empty_title', __( 'Please enter a title.', 'product-roadmap' ), array( 'status' => 400 ) );
	}

	public function create_item( $request ) {
		$error = $this->empty_title_error( $request );
		if ( $error ) {
			return $error;
		}

		// Never hardcode 'publish': a Contributor holds edit_posts but not
		// publish_posts, and publishing on their behalf is an escalation.
		$post_data = array(
			'post_title'   => $request->get_param( 'title' ),
			'post_content' => $request->get_param( 'content' ),
			'post_type'    => 'roadmap_item',
			'post_status'  => current_user_can( 'publish_posts' ) ? 'publish' : 'pending',
		);

		$post_id = wp_insert_post( wp_slash( $post_data ), true );

		if ( $post_id && ! is_wp_error( $post_id ) ) {
			// Set taxonomies
			$status = $request->get_param( 'status' ) ?: Roadmap_Settings::default_status( $request->get_param( 'product' ) );
			wp_set_object_terms( $post_id, $status, 'roadmap_status' );

			if ( $request->get_param( 'categories' ) ) {
				// Categories come as array of IDs from frontend
				$categories = $request->get_param( 'categories' );
				if ( is_array( $categories ) ) {
					$categories = array_map( 'intval', $categories );
					wp_set_object_terms( $post_id, $categories, 'roadmap_category' );
				}
			}

			// Set all meta fields
			$meta_fields = array(
				'_roadmap_priority'         => $request->get_param( 'priority' ),
				'_roadmap_progress'         => $request->get_param( 'progress' ),
				'_roadmap_completion_notes' => $request->get_param( 'completion_notes' ),
				'_roadmap_target_date'      => $request->get_param( 'target_date' ),
				'_roadmap_external_link'    => $request->get_param( 'external_link' ),
				'_roadmap_start_date'       => $request->get_param( 'start_date' ),
				'_roadmap_end_date'         => $request->get_param( 'end_date' ),
				'_roadmap_effort_estimate'  => $request->get_param( 'effort_estimate' ),
				'_roadmap_github_issue'     => $request->get_param( 'github_issue' ),
			);

			foreach ( $meta_fields as $key => $value ) {
				if ( $value !== null ) {
					update_post_meta( $post_id, $key, wp_slash( sanitize_textarea_field( $value ) ) );
				}
			}

			// Set product taxonomy
			$product = $request->get_param( 'product' );
			if ( $product ) {
				wp_set_object_terms( $post_id, $product, 'roadmap_product' );
			}

			return new WP_REST_Response( $this->format_item( get_post( $post_id ) ), 201 );
		}

		return new WP_Error( 'create_failed', __( 'Failed to create item', 'product-roadmap' ), array( 'status' => 500 ) );
	}

	/**
	 * Description from a board or an app: plain text. An item that already has
	 * formatting from the WordPress editor keeps it, cleaned as a post is.
	 *
	 * @param mixed           $value   Description.
	 * @param WP_REST_Request $request Request.
	 * @return string
	 */
	public static function sanitize_item_content( $value, $request ) {
		// sanitize_textarea_field() never leaves a "<", so one in the stored text is markup.
		$formatted = str_contains( (string) get_post_field( 'post_content', (int) $request['id'], 'raw' ), '<' );
		return $formatted && is_string( $value ) ? wp_kses_post( $value ) : sanitize_textarea_field( $value );
	}

	public function update_item( $request ) {
		$post_id = $request->get_param( 'id' );
		$error   = $this->empty_title_error( $request );
		if ( $error ) {
			return $error;
		}

		$post_data = array(
			'ID' => $post_id,
		);

		if ( null !== $request->get_param( 'title' ) ) {
			$post_data['post_title'] = wp_slash( $request->get_param( 'title' ) );
		}

		if ( null !== $request->get_param( 'content' ) ) {
			$post_data['post_content'] = wp_slash( $request->get_param( 'content' ) ); // Block settings hold backslashes.
		}

		$updated = wp_update_post( $post_data, true );

		if ( $updated && ! is_wp_error( $updated ) ) {
			// Update taxonomies
			if ( $request->get_param( 'status' ) ) {
				wp_set_object_terms( $post_id, $request->get_param( 'status' ), 'roadmap_status' );
			}
			if ( $request->get_param( 'categories' ) ) {
				// Categories come as array of IDs from frontend
				$categories = $request->get_param( 'categories' );
				if ( is_array( $categories ) ) {
					$categories = array_map( 'intval', $categories );
					wp_set_object_terms( $post_id, $categories, 'roadmap_category' );
				}
			}

			// Update all meta fields
			$meta_fields = array(
				'_roadmap_priority'         => $request->get_param( 'priority' ),
				'_roadmap_progress'         => $request->get_param( 'progress' ),
				'_roadmap_completion_notes' => $request->get_param( 'completion_notes' ),
				'_roadmap_target_date'      => $request->get_param( 'target_date' ),
				'_roadmap_external_link'    => $request->get_param( 'external_link' ),
				'_roadmap_start_date'       => $request->get_param( 'start_date' ),
				'_roadmap_end_date'         => $request->get_param( 'end_date' ),
				'_roadmap_effort_estimate'  => $request->get_param( 'effort_estimate' ),
				'_roadmap_github_issue'     => $request->get_param( 'github_issue' ),
			);

			foreach ( $meta_fields as $key => $value ) {
				if ( $value !== null ) {
					update_post_meta( $post_id, $key, wp_slash( sanitize_textarea_field( $value ) ) );
				}
			}

			return new WP_REST_Response( $this->format_item( get_post( $post_id ) ), 200 );
		}

		return new WP_Error( 'update_failed', __( 'Failed to update item', 'product-roadmap' ), array( 'status' => 500 ) );
	}

	public function delete_item( $request ) {
		$post_id = $request->get_param( 'id' );

		// Trash, never delete: a board delete must be recoverable (Items >
		// Trash, votes and comments intact), the same as deleting in the admin.
		if ( wp_trash_post( $post_id ) ) {
			return new WP_REST_Response( array( 'success' => true ), 200 );
		}

		return new WP_Error( 'delete_failed', __( 'Failed to delete item', 'product-roadmap' ), array( 'status' => 500 ) );
	}

	public function get_settings( $request ) {
		$global_settings = Roadmap_Settings::get();
		$settings        = array(
			'enable_voting'      => (bool) $global_settings['enable_voting'],
			'allow_guest_voting' => (bool) $global_settings['allow_guest_voting'],
			'enable_comments'    => (bool) $global_settings['enable_comments'],
			'enable_suggestions' => (bool) $global_settings['enable_suggestions'],
			'items_per_page'     => (int) $global_settings['items_per_page'],
			'current_user'       => $this->get_current_user_data(),
			'statuses'           => $this->get_all_statuses(),
			'categories'         => $this->get_all_categories(),
			'products'           => $this->get_all_products(),
			'is_pro'             => ( defined( 'ROADMAP_PRO_ACTIVE' ) && ROADMAP_PRO_ACTIVE ),
		);

		return new WP_REST_Response( $settings, 200 );
	}

	private function get_current_user_data() {
		if ( ! is_user_logged_in() ) {
			return null;
		}

		$user = wp_get_current_user();

		return array(
			'id'           => $user->ID,
			'name'         => $user->display_name,
			'email'        => $user->user_email,
			'capabilities' => array(
				'vote'            => $this->can_vote(),
				'comment'         => $this->can_comment(),
				'suggest'         => $this->can_suggest(),
				'edit_items'      => Roadmap_Permissions::can_edit_items(),
				'manage_settings' => $this->can_manage_settings(),
			),
		);
	}

	private function get_all_statuses() {
		$statuses = get_terms(
			array(
				'taxonomy'   => 'roadmap_status',
				'hide_empty' => false,
			)
		);

		$formatted = array();
		foreach ( $statuses as $status ) {
			$formatted[] = array(
				'id'   => $status->term_id,
				'name' => html_entity_decode( $status->name, ENT_QUOTES, 'UTF-8' ),
				'slug' => $status->slug,
			);
		}

		return $formatted;
	}

	private function get_all_categories() {
		$categories = get_terms(
			array(
				'taxonomy'   => 'roadmap_category',
				'hide_empty' => false,
			)
		);

		$formatted = array();
		foreach ( $categories as $category ) {
			$formatted[] = array(
				'id'   => $category->term_id,
				'name' => html_entity_decode( $category->name, ENT_QUOTES, 'UTF-8' ),
				'slug' => $category->slug,
			);
		}

		return $formatted;
	}

	private function get_all_products() {
		$products = get_terms(
			array(
				'taxonomy'   => 'roadmap_product',
				'hide_empty' => false,
			)
		);

		$formatted = array();
		foreach ( $products as $product ) {
			$formatted[] = array(
				'id'   => $product->term_id,
				'name' => html_entity_decode( $product->name, ENT_QUOTES, 'UTF-8' ),
				'slug' => $product->slug,
			);
		}

		return $formatted;
	}

	public function update_settings( $request ) {
		$settings        = $request->get_json_params();
		$global_settings = get_option( 'roadmap_global_settings', array() );

		if ( isset( $settings['enable_voting'] ) ) {
			$global_settings['enable_voting'] = (bool) $settings['enable_voting'];
		}

		if ( isset( $settings['allow_guest_voting'] ) ) {
			$global_settings['allow_guest_voting'] = (bool) $settings['allow_guest_voting'];
		}

		if ( isset( $settings['enable_comments'] ) ) {
			$global_settings['enable_comments'] = (bool) $settings['enable_comments'];
		}

		if ( isset( $settings['enable_suggestions'] ) ) {
			$global_settings['enable_suggestions'] = (bool) $settings['enable_suggestions'];
		}

		if ( isset( $settings['items_per_page'] ) ) {
			$global_settings['items_per_page'] = absint( $settings['items_per_page'] );
		}

		update_option( 'roadmap_global_settings', $global_settings );

		do_action( 'roadmap_settings_updated', $settings );

		return new WP_REST_Response( array( 'success' => true ), 200 );
	}

	/**
	 * The one answer for an item that does not exist or this reader may not see.
	 *
	 * @param int $item_id Item ID.
	 * @return WP_Error
	 */
	private function invalid_item_error( $item_id ) {
		$post = get_post( $item_id );
		if ( $post && 'roadmap_item' === $post->post_type && 'publish' === $post->post_status ) {
			return new WP_Error( 'password_required', self::password_notice(), array( 'status' => 403 ) );
		}
		return new WP_Error( 'invalid_item', __( 'Invalid roadmap item', 'product-roadmap' ), array( 'status' => 404 ) );
	}

	// Comment methods
	public function submit_comment( $request ) {
		$item_id = $request->get_param( 'item_id' );
		$content = $request->get_param( 'content' );

		if ( ! Roadmap_Permissions::can_read_item( $item_id ) ) {
			return $this->invalid_item_error( $item_id );
		}

		if ( '' === trim( $content ) ) {
			return new WP_Error( 'empty_comment', __( 'Please enter a comment.', 'product-roadmap' ), array( 'status' => 400 ) );
		}

		if ( ! comments_open( $item_id ) ) {
			return new WP_Error( 'comment_closed', __( 'Comments are closed for this item.', 'product-roadmap' ), array( 'status' => 403 ) );
		}

		// WordPress decides, as on the item page: approval, repeated comments and flooding.
		$user       = wp_get_current_user();
		$comment_id = wp_new_comment(
			wp_slash(
				array(
					'comment_post_ID'      => $item_id,
					'comment_content'      => $content,
					'comment_type'         => 'comment',
					'comment_parent'       => 0,
					'comment_author'       => $user->display_name,
					'comment_author_email' => $user->user_email,
					'comment_author_url'   => $user->user_url,
					'user_id'              => $user->ID,
				)
			),
			true
		);

		if ( is_wp_error( $comment_id ) ) {
			$comment_id->add_data( array( 'status' => (int) $comment_id->get_error_data() ?: 400 ) );
			return $comment_id;
		}

		if ( ! $comment_id ) {
			return new WP_Error( 'comment_failed', __( 'Failed to add comment', 'product-roadmap' ), array( 'status' => 500 ) );
		}

		$approved = 'approved' === wp_get_comment_status( $comment_id );

		if ( $approved ) {
			/**
			 * Fires after a comment that is shown at once is submitted on a roadmap item. A comment
			 * that waits for approval does not fire it: WordPress tells the moderator.
			 *
			 * @param int $comment_id The new comment ID.
			 * @param int $item_id    The roadmap item post ID.
			 * @param int $user_id    The commenting user's ID.
			 */
			do_action( 'roadmap_comment_submitted', $comment_id, $item_id, get_current_user_id() );
		}

		return new WP_REST_Response(
			array(
				'success'    => true,
				'comment_id' => $comment_id,
				'approved'   => $approved,
				'message'    => $approved
					? __( 'Comment added successfully', 'product-roadmap' )
					: __( 'Thank you. Your comment is waiting for approval.', 'product-roadmap' ),
			),
			201
		);
	}

	public function get_item_comments( $request ) {
		$item_id = $request->get_param( 'id' );

		if ( ! Roadmap_Permissions::can_read_item( $item_id ) ) {
			return $this->invalid_item_error( $item_id );
		}

		$per_page = (int) $request->get_param( 'per_page' );
		$query    = new WP_Comment_Query(
			array(
				'post_id'       => $item_id,
				'status'        => 'approve',
				'orderby'       => 'comment_date',
				'order'         => 'DESC',
				'number'        => $per_page,
				'paged'         => max( 1, (int) $request->get_param( 'page' ) ),
				'no_found_rows' => false,
			)
		);
		$comments = $query->comments;

		$formatted_comments = array();
		foreach ( $comments as $comment ) {
			$formatted_comments[] = array(
				'id'             => $comment->comment_ID,
				'content'        => $comment->comment_content,
				'author'         => $comment->comment_author,
				'author_name'    => get_comment_author( $comment ),
				'author_avatar'  => get_avatar_url( $comment->user_id ?: $comment->comment_author_email ),
				'date'           => $comment->comment_date,
				'formatted_date' => get_comment_date( '', $comment ),
			);
		}

		// The body stays a plain list, so totals go in WordPress's own headers.
		$response = new WP_REST_Response( $formatted_comments, 200 );
		$response->header( 'X-WP-Total', (string) $query->found_comments );
		$response->header( 'X-WP-TotalPages', (string) $query->max_num_pages );

		return $response;
	}

	// Changelog API methods
	public function get_changelogs( $request ) {
		$product = $request->get_param( 'product' );
		$limit   = $request->get_param( 'limit' ) ?: 10;

		$args = array(
			'post_type'      => 'roadmap_changelog',
			'posts_per_page' => $limit,
			'post_status'    => 'publish',
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		// Handle product filtering
		if ( ! empty( $product ) ) {
			$is_pro = defined( 'ROADMAP_PRO_ACTIVE' ) && ROADMAP_PRO_ACTIVE;

			// Free version: only allow 'main' product
			if ( ! $is_pro && $product !== 'main' ) {
				return new WP_Error(
					'pro_required',
					__( 'Multiple products require the Pro version. Use product=main for free version.', 'product-roadmap' ),
					array( 'status' => 403 )
				);
			}

            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- API endpoint requires product filtering
			$args['tax_query'] = array(
				array(
					'taxonomy' => 'roadmap_product',
					'field'    => 'slug',
					'terms'    => $product,
				),
			);
		}

		/**
		 * Filter changelog API query args
		 *
		 * Allows Pro addon to modify query args (e.g., multi-product support)
		 *
		 * @since 1.4.0
		 * @param array $args WP_Query arguments
		 * @param WP_REST_Request $request REST request object
		 */
		$args = apply_filters( 'roadmap_api_changelog_args', $args, $request );

		$query      = new WP_Query( $args );
		$changelogs = array();

		foreach ( $query->posts as $post ) {
			$changelogs[] = $this->format_changelog( $post );
		}

		return new WP_REST_Response(
			array(
				'changelogs' => $changelogs,
				'total'      => $query->found_posts,
			),
			200
		);
	}

	public function get_changelog( $request ) {
		$id   = $request->get_param( 'id' );
		$post = get_post( $id );

		if ( ! Roadmap_Permissions::can_read_item( $id, 'roadmap_changelog' ) ) {
			return new WP_Error( 'not_found', __( 'Changelog not found', 'product-roadmap' ), array( 'status' => 404 ) );
		}

		return new WP_REST_Response( $this->format_changelog( $post ), 200 );
	}

	public function get_changelog_types( $request ) {
		$types = get_terms(
			array(
				'taxonomy'   => 'changelog_type',
				'hide_empty' => false,
			)
		);

		if ( is_wp_error( $types ) ) {
			return new WP_REST_Response( array(), 200 );
		}

		// Colours come from the same helper the changelog templates use, so REST,
		// the board app and the PHP pages show the owner's saved type colours.
		$styles    = Roadmap_Changelog::get_change_types();
		$formatted = array();
		foreach ( $types as $type ) {
			$formatted[] = array(
				'id'         => $type->term_id,
				'name'       => html_entity_decode( $type->name, ENT_QUOTES, 'UTF-8' ),
				'slug'       => $type->slug,
				'color'      => $styles[ $type->slug ]['color'],
				'background' => $styles[ $type->slug ]['background'],
			);
		}

		return new WP_REST_Response( $formatted, 200 );
	}

	private function format_changelog( $post ) {
		$version      = get_post_meta( $post->ID, '_changelog_version', true );
		$release_date = get_post_meta( $post->ID, '_changelog_release_date', true );
		$items        = get_post_meta( $post->ID, '_changelog_items', true );

		// Get product terms
		$products     = wp_get_post_terms( $post->ID, 'roadmap_product' );
		$product_data = array();
		foreach ( $products as $product ) {
			$product_data[] = array(
				'id'   => $product->term_id,
				'name' => html_entity_decode( $product->name, ENT_QUOTES, 'UTF-8' ),
				'slug' => $product->slug,
			);
		}

		// Format items with type details
		$formatted_items = array();
		if ( is_array( $items ) ) {
			$types = Roadmap_Changelog::get_change_types();
			foreach ( $items as $item ) {
				$type = $types[ $item['type'] ] ?? null;

				// type_color is the owner's text colour, type_background the chip fill.
				$formatted_items[] = array(
					'description'     => html_entity_decode( $item['description'], ENT_QUOTES, 'UTF-8' ),
					'type'            => $item['type'],
					'type_name'       => $type ? $type['name'] : ucfirst( $item['type'] ),
					'type_color'      => $type ? $type['color'] : '',
					'type_background' => $type ? $type['background'] : '',
				);
			}
		}

		$protected = Roadmap_Permissions::needs_password( $post );

		return array(
			'id'             => $post->ID,
			'title'          => html_entity_decode( $post->post_title, ENT_QUOTES, 'UTF-8' ),
			'protected'      => $protected,
			'content'        => $protected ? self::password_notice() : self::html_content( $post->post_content ),
			'version'        => $version,
			'release_date'   => $release_date,
			'release_type'   => (string) get_post_meta( $post->ID, '_changelog_release_type', true ),
			'formatted_date' => $release_date ? date_i18n( get_option( 'date_format' ), strtotime( $release_date ) ) : '',
			'items'          => $protected ? array() : $formatted_items,
			'products'       => $product_data,
			'date'           => $post->post_date,
			'link'           => get_permalink( $post->ID ),
		);
	}

	// Permission callbacks
	public function can_vote() {
		$global_settings      = Roadmap_Settings::get();
		$voting_enabled       = (bool) $global_settings['enable_voting'];
		$guest_voting_allowed = (bool) $global_settings['allow_guest_voting'];

		return $voting_enabled && ( $guest_voting_allowed || is_user_logged_in() );
	}

	public function can_comment() {
		$global_settings  = Roadmap_Settings::get();
		$comments_enabled = (bool) $global_settings['enable_comments'];

		return is_user_logged_in() && $comments_enabled;
	}

	public function can_suggest() {
		return Roadmap_Permissions::can_suggest();
	}

	/**
	 * Permission callback for PUT /items/<id>.
	 *
	 * Checks the capability against *this* post, not the blanket `edit_posts`.
	 * See Roadmap_Permissions::can_edit_item() for why that matters.
	 *
	 * @param WP_REST_Request $request Request being authorised.
	 * @return bool
	 */
	public function can_edit_this_item( $request ) {
		return Roadmap_Permissions::can_edit_item( (int) $request->get_param( 'id' ) );
	}

	/**
	 * Permission callback for DELETE /items/<id>.
	 *
	 * @param WP_REST_Request $request Request being authorised.
	 * @return bool
	 */
	public function can_delete_this_item( $request ) {
		return Roadmap_Permissions::can_delete_item( (int) $request->get_param( 'id' ) );
	}

	/**
	 * Permission callback for POST /items.
	 *
	 * There is no object yet, so this is the one place a capability check is
	 * legitimately post-type-wide rather than per-object. A member adds items under
	 * the same rule as POST /suggest: only while the owner takes suggestions.
	 *
	 * @return bool
	 */
	public function can_create_item() {
		return Roadmap_Permissions::can_edit_items()
			|| ( current_user_can( 'roadmap_edit_own_items' ) && $this->can_suggest() );
	}

	public function can_manage_settings() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Get user IP address for guest voting.
	 *
	 * Security: Only use REMOTE_ADDR which cannot be spoofed by the client.
	 * HTTP_CLIENT_IP and HTTP_X_FORWARDED_FOR headers can be manipulated
	 * by malicious users to bypass one-vote-per-IP restrictions.
	 *
	 * Note: If your site is behind a trusted reverse proxy (like Cloudflare),
	 * you may need to configure WordPress to trust those headers via a filter.
	 *
	 * @return string The validated IP address or empty string.
	 */
	public function get_user_ip() {
		$ip = '';

		// Only use REMOTE_ADDR for security - it cannot be spoofed by the client
		// Proxy headers (HTTP_CLIENT_IP, HTTP_X_FORWARDED_FOR) can be easily faked
		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}

		// Validate IP format to prevent injection
		if ( ! empty( $ip ) && filter_var( $ip, FILTER_VALIDATE_IP ) === false ) {
			$ip = '';
		}

		// Allow filtering for sites behind trusted proxies
		return apply_filters( 'roadmap_guest_user_ip', $ip );
	}
}
