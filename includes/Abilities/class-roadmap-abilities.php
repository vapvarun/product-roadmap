<?php
/**
 * Abilities: what an administrator's AI tools, MCP clients and the Wbcom Demo Installer can do here.
 *
 * One table of rows in rows(). Each runs the REST route or the service the screens use. Pro adds its
 * rows through the roadmap_abilities filter.
 *
 * @package Product_Roadmap
 * @since   1.8.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the abilities on the WordPress Abilities API (WordPress 6.9 or newer; older versions never
 * fire these hooks).
 */
class Roadmap_Abilities {

	const CATEGORY = 'product-roadmap';

	/** Every ability is for the people who can open the Settings screen. */
	const CAPABILITY = 'manage_options';

	/**
	 * Instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Instance.
	 *
	 * @return self
	 */
	public static function get_instance() {
		return self::$instance ??= new self();
	}

	private function __construct() {
		// WordPress 6.9 and later.
		if ( ! function_exists( 'wp_register_ability' ) || ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	/**
	 * Register the one category. Pro uses it too.
	 *
	 * @return void
	 */
	public function register_category() {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Product Roadmap', 'product-roadmap' ),
				'description' => __( 'Set up and manage the roadmap, its changelog, settings and demo content.', 'product-roadmap' ),
			)
		);
	}

	/**
	 * Register every row.
	 *
	 * @return void
	 */
	public function register_abilities() {
		/**
		 * Filter the abilities of Product Roadmap. Pro adds its own here.
		 *
		 * @since 1.8.3
		 *
		 * @param array $rows Name without the prefix => row, see Roadmap_Abilities::register().
		 */
		foreach ( apply_filters( 'roadmap_abilities', $this->rows() ) as $name => $row ) {
			self::register( self::CATEGORY . '/' . $name, $row );
		}
	}

	/**
	 * Register one ability.
	 *
	 * Keys of $row: label, description, input (properties), required (input names), output (properties),
	 * kind (read, write or destructive), idempotent, open_world, confirm, run (callable: input, dry run).
	 *
	 * @param string $name Full name.
	 * @param array  $row  Row.
	 * @return void
	 */
	private static function register( $name, array $row ) {
		$read       = 'read' === $row['kind'];
		$confirm    = ! empty( $row['confirm'] );
		$properties = $row['input'] ?? array();
		$output     = $row['output'];

		if ( ! $read ) {
			$properties['dry_run'] = array(
				'type'        => 'boolean',
				'description' => __( 'Only check the input and say what would happen. Nothing is changed.', 'product-roadmap' ),
			);
			$output               += array( 'dry_run' => array( 'type' => 'boolean' ) );
		}
		if ( $confirm ) {
			$properties['confirm'] = array(
				'type'        => 'boolean',
				'description' => __( 'Must be true. Ask the owner first.', 'product-roadmap' ),
			);
		}

		$input = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => $properties ? $properties : new \ArrayObject(), // {} in JSON: AI tools refuse an empty list here.
		);
		if ( empty( $row['required'] ) ) {
			// Called with no input at all, core checks this instead of null.
			$input['default'] = array();
		} else {
			$input['required'] = $row['required'];
		}
		$output = self::obj( $output );

		/**
		 * Filter whether AI tools and the REST API can see an ability. Only administrators can run it either way.
		 *
		 * @since 1.8.3
		 *
		 * @param bool   $public Default true.
		 * @param string $name   Ability name.
		 */
		$public = (bool) apply_filters( 'roadmap_ability_public', true, $name );

		$args = array(
			'label'               => $row['label'],
			'description'         => $row['description'],
			'category'            => self::CATEGORY,
			'input_schema'        => $input,
			'output_schema'       => $output,
			'permission_callback' => static fn() => current_user_can( self::CAPABILITY ),
			'execute_callback'    => static function ( $given = array() ) use ( $row, $read, $confirm, $input, $output ) {
				// A GET or DELETE run carries its input as text: "false" is not true.
				$given   = (array) rest_sanitize_value_from_schema( (array) $given, $input );
				$dry_run = ! empty( $given['dry_run'] );
				if ( $confirm && ! $dry_run && empty( $given['confirm'] ) ) {
					return new WP_Error( 'roadmap_confirm_required', __( 'Ask the owner, then send confirm: true.', 'product-roadmap' ), array( 'status' => 400 ) );
				}
				unset( $given['dry_run'], $given['confirm'] );

				$result = $row['run']( $given, $dry_run );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
				// Exactly the documented fields, with their types.
				return rest_sanitize_value_from_schema( $read ? $result : $result + array( 'dry_run' => $dry_run ), $output );
			},
			'meta'                => array(
				'public'       => $public,
				'show_in_rest' => $public,
				'annotations'  => array(
					'readonly'    => $read,
					'destructive' => 'destructive' === $row['kind'],
					'idempotent'  => $read || ! empty( $row['idempotent'] ),
					'open_world'  => ! empty( $row['open_world'] ),
				),
			),
		);
		if ( function_exists( 'is_wp_version_compatible' ) && is_wp_version_compatible( '7.2' ) ) {
			$args['required_capabilities'] = array( self::CAPABILITY );
		}
		wp_register_ability( $name, $args );
	}

	/**
	 * An object schema. Every field is always there.
	 *
	 * @param array<string, array> $properties Properties.
	 * @return array
	 */
	public static function obj( array $properties ) {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => $properties,
			'required'             => array_keys( $properties ),
		);
	}

	/**
	 * A list schema.
	 *
	 * @param array $items Schema of one row.
	 * @return array
	 */
	public static function list_of( array $items ) {
		return array(
			'type'  => 'array',
			'items' => $items,
		);
	}

	/**
	 * Properties of one plain type: 'id title' => id, title.
	 *
	 * @param string       $names Names, separated by spaces.
	 * @param string|array $type  Type.
	 * @return array<string, array>
	 */
	public static function props( $names, $type = 'string' ) {
		return array_fill_keys( explode( ' ', $names ), array( 'type' => $type ) );
	}

	/**
	 * Send input to a REST route as the current user.
	 *
	 * @param string $method  HTTP method.
	 * @param string $path    Route, with the namespace.
	 * @param array  $params  Parameters.
	 * @param bool   $dry_run Stop when the route has checked the input and the permission.
	 * @return array|WP_Error Route data, or an empty array on a dry run.
	 */
	public static function rest( $method, $path, array $params = array(), $dry_run = false ) {
		$request = new WP_REST_Request( $method, '/' . $path );
		'GET' === $method ? $request->set_query_params( $params ) : $request->set_body_params( $params );

		// Core asks this filter after those checks and just before the route runs.
		$stop = static fn( $result, $asked ) => $asked === $request ? new WP_REST_Response( array() ) : $result;
		$dry_run && add_filter( 'rest_dispatch_request', $stop, 10, 2 );
		$response = rest_do_request( $request );
		remove_filter( 'rest_dispatch_request', $stop );

		return $response->is_error() ? $response->as_error() : (array) $response->get_data();
	}

	/**
	 * The product a call is about: the one asked for, or the default one.
	 *
	 * @param array $input Input.
	 * @return string
	 */
	private static function product( array $input ) {
		return $input['product'] ?? (string) get_option( 'roadmap_default_product', 'main' );
	}

	/**
	 * Schema of one item in an answer.
	 *
	 * @return array
	 */
	public static function item_schema() {
		return self::obj(
			self::props( 'id votes comments progress', 'integer' )
			+ self::props( 'title content status status_name product priority author date target_date start_date end_date completion_notes external_link effort_estimate github_issue link' )
			+ array(
				'categories'    => self::list_of( self::obj( self::props( 'id', 'integer' ) + self::props( 'name slug' ) ) ),
				'is_suggestion' => array( 'type' => 'boolean' ),
			)
		);
	}

	/**
	 * One item from the REST route, with its status and product as one value each.
	 *
	 * @param array|WP_Error $item Route data.
	 * @return array|WP_Error|null Null for a dry run.
	 */
	public static function item( $item ) {
		if ( is_wp_error( $item ) || ! $item ) {
			return $item ? $item : null;
		}
		return array(
			'status'      => $item['status'][0]['slug'] ?? '',
			'status_name' => $item['status'][0]['name'] ?? '',
			// Pro answers with the one product, Free with a list of one.
			'product'     => $item['product']['slug'] ?? $item['product'][0]['slug'] ?? '',
			'comments'    => $item['comment_count'],
		) + $item;
	}

	/**
	 * Schema of one changelog entry in an answer.
	 *
	 * @return array
	 */
	private static function changelog_schema() {
		return self::obj(
			self::props( 'id', 'integer' )
			+ self::props( 'title content version release_date release_type date link' )
			+ array( 'items' => self::list_of( self::obj( self::props( 'type description' ) ) ) )
		);
	}

	/**
	 * Create or change a changelog entry through core's REST route.
	 *
	 * @param int   $id      Entry, 0 for a new one.
	 * @param array $input   Input.
	 * @param bool  $dry_run Dry run.
	 * @return array|WP_Error|null The entry, null on a dry run.
	 */
	private static function save_changelog( $id, array $input, $dry_run ) {
		$types = Roadmap_Changelog::get_change_types();
		foreach ( $input['items'] ?? array() as $line ) {
			if ( ! isset( $types[ $line['type'] ] ) ) {
				/* translators: 1: field name, 2: list of values */
				return new WP_Error( 'roadmap_changelog_type', sprintf( __( '%1$s must be one of: %2$s.', 'product-roadmap' ), 'items.type', implode( ', ', array_keys( $types ) ) ), array( 'status' => 400 ) );
			}
		}

		$valid = Roadmap_API::validate_date( $input['release_date'] ?? '', null, 'release_date' );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$params = array_intersect_key( $input, array_flip( array( 'title', 'content' ) ) );
		foreach ( array( 'version', 'release_date', 'release_type', 'items' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$params['meta'][ '_changelog_' . $key ] = $input[ $key ];
			}
		}
		if ( ! $id || isset( $input['product'] ) ) {
			$term = get_term_by( 'slug', self::product( $input ), 'roadmap_product' );
			if ( ! $term ) {
				/* translators: %s: product slug */
				return new WP_Error( 'roadmap_product', sprintf( __( 'There is no product "%s".', 'product-roadmap' ), self::product( $input ) ), array( 'status' => 400 ) );
			}
			$params['roadmap_product'] = array( $term->term_id );
		}

		$saved = self::rest( 'POST', 'wp/v2/changelogs' . ( $id ? "/$id" : '' ), $params + ( $id ? array() : array( 'status' => 'publish' ) ), $dry_run );
		if ( is_wp_error( $saved ) || ! $saved ) {
			return $saved ? $saved : null;
		}
		return self::rest( 'GET', 'roadmap/v1/changelog/' . $saved['id'] );
	}

	/**
	 * The abilities of the free plugin.
	 *
	 * @return array<string, array>
	 */
	private function rows() {
		$text      = static fn( $description ) => array(
			'type'        => 'string',
			'description' => $description,
		);
		$id        = static fn( $description ) => array(
			'id' => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => $description,
			),
		);
		$date      = static fn( $description ) => $text( $description ) + array( 'pattern' => '^(\d{4}-\d{2}-\d{2})?$' );
		$name      = array(
			'type'      => 'string',
			'minLength' => 1,
		);
		$nullable  = static fn( array $schema ) => array( 'type' => array( 'object', 'null' ) ) + $schema;
		$item      = self::item_schema();
		$changelog = self::changelog_schema();
		$counts    = self::obj( self::props( 'items changelogs votes comments', 'integer' ) );
		$page      = array(
			'page'     => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'per_page' => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => 100,
			),
		);

		$item_id     = $id( __( 'Item ID, from list-items.', 'product-roadmap' ) );
		$item_fields = array(
			'title'            => $name,
			'content'          => $name,
			'status'           => $text( __( 'Status slug, from list-statuses.', 'product-roadmap' ) ),
			'categories'       => array(
				'type'        => 'array',
				'description' => __( 'Category IDs, from list-categories.', 'product-roadmap' ),
				'items'       => array( 'type' => 'integer' ),
			),
			'priority'         => array(
				'type' => 'string',
				'enum' => array( 'low', 'medium', 'high', 'critical' ),
			),
			'progress'         => array(
				'type'    => 'integer',
				'minimum' => 0,
				'maximum' => 100,
			),
			'target_date'      => $date( __( 'YYYY-MM-DD, or empty for none.', 'product-roadmap' ) ),
			'start_date'       => $date( __( 'YYYY-MM-DD. Used by the Pro timeline.', 'product-roadmap' ) ),
			'end_date'         => $date( __( 'YYYY-MM-DD. Used by the Pro timeline.', 'product-roadmap' ) ),
			'completion_notes' => $text( __( 'Shown when the item is done.', 'product-roadmap' ) ),
			'external_link'    => $text( __( 'A web address with more information.', 'product-roadmap' ) ) + array( 'format' => 'uri' ),
			'effort_estimate'  => $text( __( 'How much work it is, in your own words. Shown with Pro.', 'product-roadmap' ) ),
			'github_issue'     => $text( __( 'Address of the GitHub issue. Shown with Pro.', 'product-roadmap' ) ),
		);
		$categories  = static function ( array $input ) {
			foreach ( $input['categories'] ?? array() as $term_id ) {
				if ( ! term_exists( $term_id, 'roadmap_category' ) ) {
					/* translators: %d: category ID */
					return new WP_Error( 'roadmap_category', sprintf( __( 'There is no category %d. Use list-categories.', 'product-roadmap' ), $term_id ), array( 'status' => 400 ) );
				}
			}
			return null;
		};

		$changelog_id     = $id( __( 'Entry ID, from list-changelogs.', 'product-roadmap' ) );
		$changelog_fields = array(
			'title'        => $name,
			'content'      => $text( __( 'A short summary of the release.', 'product-roadmap' ) ),
			'version'      => $text( __( 'For example 2.5.0.', 'product-roadmap' ) ),
			'release_date' => $date( __( 'YYYY-MM-DD.', 'product-roadmap' ) ),
			'release_type' => array(
				'type' => 'string',
				'enum' => array( '', 'major', 'minor', 'patch' ),
			),
			'items'        => array(
				'type'        => 'array',
				'description' => __( 'The changes. type is a slug: new-feature, enhancement, fix, security or one the owner added.', 'product-roadmap' ),
				'items'       => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'type', 'description' ),
					'properties'           => array(
						'type'        => $name,
						'description' => $name,
					),
				),
			),
			'product'      => $text( __( 'Product slug. Empty means the default product.', 'product-roadmap' ) ),
		);

		$term_rows = array();
		foreach ( array(
			'status'   => array( 'roadmap_status', 'statuses', __( 'List statuses', 'product-roadmap' ), __( 'The statuses, which are the columns of the board, in workflow order.', 'product-roadmap' ), __( 'Create a status', 'product-roadmap' ), __( 'Add a status. The board shows it as a new column after the active ones.', 'product-roadmap' ) ),
			'category' => array( 'roadmap_category', 'categories', __( 'List categories', 'product-roadmap' ), __( 'The categories items can have.', 'product-roadmap' ), __( 'Create a category', 'product-roadmap' ), __( 'Add a category for items.', 'product-roadmap' ) ),
		) as $one => list( $taxonomy, $many, $list_label, $list_description, $create_label, $create_description ) ) {
			$schema = self::obj( self::props( 'id count', 'integer' ) + self::props( 'name slug description' ) );

			$term_rows[ "list-$many" ]  = array(
				'label'       => $list_label,
				'description' => $list_description,
				'kind'        => 'read',
				'output'      => array( $many => self::list_of( $schema ) ),
				'run'         => static fn() => array(
					$many => array_map(
						static fn( $term ) => array( 'id' => $term->term_id ) + (array) $term,
						get_terms(
							array(
								'taxonomy'   => $taxonomy,
								'hide_empty' => false,
							)
						)
					),
				),
			);
			$term_rows[ "create-$one" ] = array(
				'label'       => $create_label,
				'description' => $create_description,
				'kind'        => 'write',
				'input'       => array(
					'name'        => $name,
					'description' => $text( __( 'Optional.', 'product-roadmap' ) ),
				),
				'required'    => array( 'name' ),
				'output'      => array( $one => $nullable( $schema ) ),
				'run'         => static function ( $input, $dry_run ) use ( $taxonomy, $one ) {
					if ( term_exists( $input['name'], $taxonomy ) ) {
						/* translators: %s: name */
						return new WP_Error( 'roadmap_term_exists', sprintf( __( '"%s" already exists.', 'product-roadmap' ), $input['name'] ), array( 'status' => 400 ) );
					}
					$term = self::rest( 'POST', 'wp/v2/' . $taxonomy, $input, $dry_run );
					return is_wp_error( $term ) ? $term : array( $one => $term ? $term : null );
				},
			);
		}

		return array(
			'describe'            => array(
				'label'       => __( 'Describe Product Roadmap', 'product-roadmap' ),
				'description' => __( 'What the product is for, its version, whether Pro is active, and what can be seeded and configured.', 'product-roadmap' ),
				'kind'        => 'read',
				'output'      => self::props( 'name summary version licence' )
					+ self::props( 'pro_active', 'boolean' )
					+ self::props( 'pro_version', array( 'string', 'null' ) )
					+ array(
						'does'              => self::list_of( array( 'type' => 'string' ) ),
						'needs'             => self::list_of( array( 'type' => 'string' ) ),
						'demo_kinds'        => self::list_of( self::obj( self::props( 'id label' ) + self::props( 'default', 'integer' ) ) ),
						'settings_sections' => self::list_of( self::obj( self::props( 'id label' ) ) ),
					),
				'run'         => static function () {
					$about = array(
						'name'              => __( 'Product Roadmap', 'product-roadmap' ),
						'summary'           => __( 'A public roadmap where visitors vote, comment and suggest ideas, with a changelog of what was released.', 'product-roadmap' ),
						'version'           => ROADMAP_VERSION,
						'pro_active'        => false,
						'pro_version'       => null,
						'licence'           => 'none',
						'does'              => array( 'give-feedback', 'plan-work' ),
						'needs'             => array(),
						'demo_kinds'        => array(
							array(
								'id'      => 'items',
								'label'   => __( 'Roadmap items with votes and comments', 'product-roadmap' ),
								'default' => Roadmap_Demo::KINDS['items'][0],
							),
							array(
								'id'      => 'changelogs',
								'label'   => __( 'Changelog entries', 'product-roadmap' ),
								'default' => Roadmap_Demo::KINDS['changelogs'][0],
							),
						),
						'settings_sections' => Roadmap_Settings_Registry::sections(),
					);

					/**
					 * Filter what product-roadmap/describe answers. Pro adds its version and licence state.
					 *
					 * @since 1.8.3
					 *
					 * @param array $about Answer.
					 */
					return apply_filters( 'roadmap_describe', $about );
				},
			),
			'get-settings'        => array(
				'label'       => __( 'Get settings', 'product-roadmap' ),
				'description' => __( 'The settings with their value, default and choices. Search in plain words, or ask for one section.', 'product-roadmap' ),
				'kind'        => 'read',
				'input'       => array(
					'search'  => $text( __( 'Words to look for, for example "guest votes".', 'product-roadmap' ) ),
					'section' => $text( __( 'Section ID, from describe.', 'product-roadmap' ) ),
				),
				'output'      => array(
					'settings' => self::list_of(
						self::obj(
							self::props( 'id label description section where type' )
							+ self::props( 'value default', array( 'string', 'integer', 'boolean' ) )
							+ array( 'choices' => self::list_of( self::obj( self::props( 'value', array( 'string', 'boolean' ) ) + self::props( 'label' ) ) ) )
						)
					),
				),
				'run'         => static fn( $input ) => array( 'settings' => Roadmap_Settings_Registry::read( $input['search'] ?? '', $input['section'] ?? '' ) ),
			),
			'update-settings'     => array(
				'label'       => __( 'Update settings', 'product-roadmap' ),
				'description' => __( 'Change settings by ID. When one value is wrong, nothing is changed. The answer has the old values, so a change can be put back.', 'product-roadmap' ),
				'kind'        => 'write',
				'idempotent'  => true,
				'input'       => array(
					'settings' => array(
						'type'                 => 'object',
						'description'          => __( 'Setting ID => new value, with the IDs from get-settings.', 'product-roadmap' ),
						'minProperties'        => 1,
						'additionalProperties' => array( 'type' => array( 'string', 'integer', 'boolean' ) ),
					),
				),
				'required'    => array( 'settings' ),
				'output'      => array( 'changed' => self::list_of( self::obj( self::props( 'id' ) + self::props( 'old new', array( 'string', 'integer', 'boolean' ) ) ) ) ),
				'run'         => static function ( $input, $dry_run ) {
					$changed = Roadmap_Settings_Registry::update( $input['settings'], $dry_run );
					return is_wp_error( $changed ) ? $changed : array( 'changed' => $changed );
				},
			),
			'get-setup-state'     => array(
				'label'       => __( 'Get setup state', 'product-roadmap' ),
				'description' => __( 'Whether the roadmap is ready to use, step by step, with what is missing and where to fix it.', 'product-roadmap' ),
				'kind'        => 'read',
				'output'      => self::props( 'complete', 'boolean' ) + array(
					'steps' => self::list_of( self::obj( self::props( 'id label where' ) + self::props( 'done required', 'boolean' ) + self::props( 'missing', array( 'string', 'null' ) ) ) ),
				),
				'run'         => static fn() => Roadmap_Setup::state(),
			),
			'run-setup'           => array(
				'label'       => __( 'Run setup', 'product-roadmap' ),
				'description' => __( 'Do what the setup wizard does: name the product, and create the missing statuses, product and page. What the owner already set is kept.', 'product-roadmap' ),
				'kind'        => 'write',
				'idempotent'  => true,
				'input'       => array(
					'product_name'       => $text( __( 'For example the name of the app. Empty means the site title.', 'product-roadmap' ) ),
					'item_singular'      => $text( __( 'e.g., Feature, Task, Story', 'product-roadmap' ) ),
					'item_plural'        => $text( __( 'e.g., Features, Tasks, Stories', 'product-roadmap' ) ),
				) + self::props( 'enable_voting allow_guest_voting enable_comments', 'boolean' ),
				'output'      => self::props( 'complete', 'boolean' ) + array(
					'changes' => self::list_of( array( 'type' => 'string' ) ),
					'kept'    => self::list_of( array( 'type' => 'string' ) ),
				),
				'run'         => static fn( $input, $dry_run ) => Roadmap_Setup::run( $input, $dry_run ),
			),
			'get-demo-state'      => array(
				'label'       => __( 'Get demo state', 'product-roadmap' ),
				'description' => __( 'Whether demo content is on the site, and how much.', 'product-roadmap' ),
				'kind'        => 'read',
				'output'      => self::props( 'present', 'boolean' ) + self::props( 'build_id next_step', array( 'string', 'null' ) ) + array(
					'counts' => $counts,
					'notes'  => self::list_of( array( 'type' => 'string' ) ),
				),
				'run'         => static fn() => Roadmap_Demo::state(),
			),
			'seed-demo'           => array(
				'label'       => __( 'Add demo content', 'product-roadmap' ),
				'description' => __( 'Add realistic roadmap items with votes and comments, and changelog entries. Sends no email. A second run adds nothing.', 'product-roadmap' ),
				'kind'        => 'write',
				'idempotent'  => true,
				'input'       => array(
					'kinds'      => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array_map(
							static fn( $range ) => array(
								'type'    => 'integer',
								'minimum' => $range[1],
								'maximum' => $range[2],
							),
							Roadmap_Demo::KINDS
						),
					),
					'profile'    => array(
						'type'                 => 'object',
						'description'          => __( 'Passed to the wbcom_demo_content filter, which can rewrite the words.', 'product-roadmap' ),
						'additionalProperties' => false,
						'properties'           => self::props( 'business audience tone language' ),
					),
					'people'     => array(
						'type'        => 'array',
						'description' => __( 'User IDs to use as authors, voters and commenters.', 'product-roadmap' ),
						'maxItems'    => 200,
						'items'       => array( 'type' => 'integer' ),
					),
					'start_date' => $text( __( 'First day of the demo, YYYY-MM-DD. Default 90 days ago.', 'product-roadmap' ) ) + array( 'pattern' => '^\d{4}-\d{2}-\d{2}$' ),
					'step'       => $text( __( 'next_step of the previous answer. This demo needs one step, so it is never set.', 'product-roadmap' ) ),
				),
				'output'      => self::props( 'next_step', array( 'string', 'null' ) ) + array(
					'created' => self::obj( array_fill_keys( array_keys( Roadmap_Demo::KINDS ), self::list_of( array( 'type' => 'integer' ) ) ) ),
					'counts'  => $counts,
					'notes'   => self::list_of( array( 'type' => 'string' ) ),
				),
				'run'         => static fn( $input, $dry_run ) => Roadmap_Demo::seed( $input + array( 'dry_run' => $dry_run ) ),
			),
			'remove-demo'         => array(
				'label'       => __( 'Remove demo content', 'product-roadmap' ),
				'description' => __( 'Delete the demo items and changelog entries for good, with every vote and comment on them. The owner\'s own content stays. A demo from before 1.8.3 has no mark and is deleted by hand.', 'product-roadmap' ),
				'kind'        => 'destructive',
				'idempotent'  => true,
				'confirm'     => true,
				'output'      => array(
					'removed' => $counts,
					'notes'   => self::list_of( array( 'type' => 'string' ) ),
				),
				'run'         => static fn( $input, $dry_run ) => $dry_run ? array(
					'removed' => Roadmap_Demo::state()['counts'],
					'notes'   => Roadmap_Demo::state()['notes'] ?: array( __( 'Would be removed.', 'product-roadmap' ) ),
				) : Roadmap_Demo::remove(),
			),
			'get-site-overview'   => array(
				'label'       => __( 'Get site overview', 'product-roadmap' ),
				'description' => __( 'How many published items, items waiting for review, votes, comments and changelog entries there are.', 'product-roadmap' ),
				'kind'        => 'read',
				'output'      => array(
					'counts' => array(
						'type'                 => 'object',
						'additionalProperties' => array( 'type' => 'integer' ),
					),
				),
				'run'         => static function () {
					$stats = self::rest( 'GET', 'roadmap/v1/stats' );
					if ( is_wp_error( $stats ) ) {
						return $stats;
					}
					$counts = array(
						'items'         => $stats['total_items'],
						'pending_items' => wp_count_posts( 'roadmap_item' )->pending,
						'votes'         => $stats['total_votes'],
						'comments'      => $stats['total_comments'],
						'changelogs'    => wp_count_posts( 'roadmap_changelog' )->publish,
						'products'      => wp_count_terms( array( 'taxonomy' => 'roadmap_product', 'hide_empty' => false ) ),
					);

					/**
					 * Filter the totals in product-roadmap/get-site-overview. Pro adds its own.
					 *
					 * @since 1.8.3
					 *
					 * @param array<string, int> $counts Object => total.
					 */
					return array( 'counts' => apply_filters( 'roadmap_site_overview', $counts ) );
				},
			),
			'list-items'          => array(
				'label'       => __( 'List roadmap items', 'product-roadmap' ),
				'description' => __( 'Published items of one product. Filter by status, category or words, and sort by votes, comments, priority or date.', 'product-roadmap' ),
				'kind'        => 'read',
				'input'       => array(
					'product'  => $text( __( 'Product slug. Empty means the default product.', 'product-roadmap' ) ),
					'status'   => $text( __( 'Status slug.', 'product-roadmap' ) ),
					'category' => $text( __( 'Category slug.', 'product-roadmap' ) ),
					'search'   => $text( __( 'Words in the title or text.', 'product-roadmap' ) ),
					'sort'     => array(
						'type' => 'string',
						'enum' => array( 'votes', 'recent', 'comments', 'priority', 'title' ),
					),
				) + $page,
				'output'      => self::props( 'total pages', 'integer' ) + array( 'items' => self::list_of( $item ) ),
				'run'         => static function ( $input ) {
					$found = self::rest( 'GET', 'roadmap/v1/items', array( 'product' => self::product( $input ) ) + $input + array( 'per_page' => 20 ) );
					return is_wp_error( $found ) ? $found : array( 'items' => array_map( array( self::class, 'item' ), $found['items'] ) ) + $found;
				},
			),
			'get-item'            => array(
				'label'       => __( 'Get a roadmap item', 'product-roadmap' ),
				'description' => __( 'One item with all its details, published or not.', 'product-roadmap' ),
				'kind'        => 'read',
				'input'       => $item_id,
				'required'    => array( 'id' ),
				'output'      => array( 'item' => $item ),
				'run'         => static function ( $input ) {
					$found = self::item( self::rest( 'GET', 'roadmap/v1/items/' . $input['id'] ) );
					return is_wp_error( $found ) ? $found : array( 'item' => $found );
				},
			),
			'create-item'         => array(
				'label'       => __( 'Create a roadmap item', 'product-roadmap' ),
				'description' => __( 'Publish a new item. Without a status it gets the one from the Default Status setting.', 'product-roadmap' ),
				'kind'        => 'write',
				'input'       => $item_fields + array( 'product' => $changelog_fields['product'] ),
				'required'    => array( 'title', 'content' ),
				'output'      => array( 'item' => $nullable( $item ) ),
				'run'         => static function ( $input, $dry_run ) use ( $categories ) {
					$new = $categories( $input ) ?? self::item( self::rest( 'POST', 'roadmap/v1/items', array( 'product' => self::product( $input ) ) + $input, $dry_run ) );
					return is_wp_error( $new ) ? $new : array( 'item' => $new );
				},
			),
			'update-item'         => array(
				'label'       => __( 'Update a roadmap item', 'product-roadmap' ),
				'description' => __( 'Change the fields you send and keep the rest. A new status emails the people who follow the item, when notifications are on. The answer has the old item too.', 'product-roadmap' ),
				'kind'        => 'write',
				'idempotent'  => true,
				'open_world'  => true,
				'input'       => $item_id + $item_fields,
				'required'    => array( 'id' ),
				'output'      => array(
					'old' => $item,
					'new' => $nullable( $item ),
				),
				'run'         => static function ( $input, $dry_run ) use ( $categories ) {
					$path = 'roadmap/v1/items/' . $input['id'];
					$old  = $categories( $input ) ?? self::item( self::rest( 'GET', $path ) );
					$new  = is_wp_error( $old ) ? $old : self::item( self::rest( 'PUT', $path, array_diff_key( $input, array( 'id' => 1 ) ), $dry_run ) );
					return is_wp_error( $new ) ? $new : array(
						'old' => $old,
						'new' => $new,
					);
				},
			),
			'delete-item'         => array(
				'label'       => __( 'Delete a roadmap item', 'product-roadmap' ),
				'description' => __( 'Move an item to the Trash. Its votes and comments stay with it until the Trash is emptied.', 'product-roadmap' ),
				'kind'        => 'destructive',
				'confirm'     => true,
				'input'       => $item_id,
				'required'    => array( 'id' ),
				'output'      => array( 'item' => $item ),
				'run'         => static function ( $input, $dry_run ) {
					$path = 'roadmap/v1/items/' . $input['id'];
					$old  = 'trash' === get_post_status( $input['id'] ) ? new WP_Error( 'invalid_item', __( 'This item is already in the Trash.', 'product-roadmap' ), array( 'status' => 404 ) ) : self::item( self::rest( 'GET', $path ) );
					$done = is_wp_error( $old ) ? $old : self::rest( 'DELETE', $path, array(), $dry_run );
					return is_wp_error( $done ) ? $done : array( 'item' => $old );
				},
			),
			'list-pending-items'  => array(
				'label'       => __( 'List items waiting for review', 'product-roadmap' ),
				'description' => __( 'Suggestions from members that are not published yet, newest first.', 'product-roadmap' ),
				'kind'        => 'read',
				'input'       => $page,
				'output'      => self::props( 'total', 'integer' ) + array( 'items' => self::list_of( self::obj( self::props( 'id author_id', 'integer' ) + self::props( 'title content date' ) ) ) ),
				'run'         => static function ( $input ) {
					$found = self::rest( 'GET', 'wp/v2/roadmap-items', $input + array( 'status' => 'pending', 'context' => 'edit', 'per_page' => 20 ) );
					return is_wp_error( $found ) ? $found : array(
						'total' => wp_count_posts( 'roadmap_item' )->pending,
						'items' => array_map(
							static fn( $post ) => array(
								'title'     => $post['title']['raw'],
								'content'   => $post['content']['raw'],
								'author_id' => $post['author'],
							) + $post,
							$found
						),
					);
				},
			),
			'publish-item'        => array(
				'label'       => __( 'Publish an item waiting for review', 'product-roadmap' ),
				'description' => __( 'Approve a suggestion, so visitors see it on the roadmap.', 'product-roadmap' ),
				'kind'        => 'write',
				'idempotent'  => true,
				'input'       => $id( __( 'Item ID, from list-pending-items.', 'product-roadmap' ) ),
				'required'    => array( 'id' ),
				'output'      => self::props( 'old_status new_status' ) + array( 'item' => $item ),
				'run'         => static function ( $input, $dry_run ) {
					$old = (string) get_post_status( $input['id'] );
					if ( 'roadmap_item' !== get_post_type( $input['id'] ) || ! in_array( $old, array( 'pending', 'publish' ), true ) ) {
						return new WP_Error( 'invalid_item', __( 'No item with this ID is waiting for review.', 'product-roadmap' ), array( 'status' => 404 ) );
					}
					$done = self::rest( 'POST', 'wp/v2/roadmap-items/' . $input['id'], array( 'status' => 'publish' ), $dry_run );
					return is_wp_error( $done ) ? $done : array(
						'old_status' => $old,
						'new_status' => (string) get_post_status( $input['id'] ),
						'item'       => self::item( self::rest( 'GET', 'roadmap/v1/items/' . $input['id'] ) ),
					);
				},
			),
		) + $term_rows + array(
			'list-changelogs'     => array(
				'label'       => __( 'List changelog entries', 'product-roadmap' ),
				'description' => __( 'Published releases, newest first.', 'product-roadmap' ),
				'kind'        => 'read',
				'input'       => array(
					'product' => $changelog_fields['product'],
					'limit'   => $page['per_page'],
				),
				'output'      => self::props( 'total', 'integer' ) + array( 'changelogs' => self::list_of( $changelog ) ),
				'run'         => static fn( $input ) => self::rest( 'GET', 'roadmap/v1/changelog', $input ),
			),
			'get-changelog'       => array(
				'label'       => __( 'Get a changelog entry', 'product-roadmap' ),
				'description' => __( 'One release with its list of changes.', 'product-roadmap' ),
				'kind'        => 'read',
				'input'       => $changelog_id,
				'required'    => array( 'id' ),
				'output'      => array( 'changelog' => $changelog ),
				'run'         => static function ( $input ) {
					$found = self::rest( 'GET', 'roadmap/v1/changelog/' . $input['id'] );
					return is_wp_error( $found ) ? $found : array( 'changelog' => $found );
				},
			),
			'create-changelog'    => array(
				'label'       => __( 'Create a changelog entry', 'product-roadmap' ),
				'description' => __( 'Publish a release. Without a release date it gets today.', 'product-roadmap' ),
				'kind'        => 'write',
				'input'       => $changelog_fields,
				'required'    => array( 'title', 'items' ),
				'output'      => array( 'changelog' => $nullable( $changelog ) ),
				'run'         => static function ( $input, $dry_run ) {
					$new = self::save_changelog( 0, $input + array( 'release_date' => wp_date( 'Y-m-d' ) ), $dry_run );
					return is_wp_error( $new ) ? $new : array( 'changelog' => $new );
				},
			),
			'update-changelog'    => array(
				'label'       => __( 'Update a changelog entry', 'product-roadmap' ),
				'description' => __( 'Change the fields you send and keep the rest; items replaces the whole list. The answer has the old entry too.', 'product-roadmap' ),
				'kind'        => 'write',
				'idempotent'  => true,
				'input'       => $changelog_id + $changelog_fields,
				'required'    => array( 'id' ),
				'output'      => array(
					'old' => $changelog,
					'new' => $nullable( $changelog ),
				),
				'run'         => static function ( $input, $dry_run ) {
					$old = self::rest( 'GET', 'roadmap/v1/changelog/' . $input['id'] );
					$new = is_wp_error( $old ) ? $old : self::save_changelog( $input['id'], $input, $dry_run );
					return is_wp_error( $new ) ? $new : array(
						'old' => $old,
						'new' => $new,
					);
				},
			),
			'delete-changelog'    => array(
				'label'       => __( 'Delete a changelog entry', 'product-roadmap' ),
				'description' => __( 'Move a release to the Trash.', 'product-roadmap' ),
				'kind'        => 'destructive',
				'confirm'     => true,
				'input'       => $changelog_id,
				'required'    => array( 'id' ),
				'output'      => array( 'changelog' => $changelog ),
				'run'         => static function ( $input, $dry_run ) {
					$old  = self::rest( 'GET', 'roadmap/v1/changelog/' . $input['id'] );
					$done = is_wp_error( $old ) ? $old : self::rest( 'DELETE', 'wp/v2/changelogs/' . $input['id'], array(), $dry_run );
					return is_wp_error( $done ) ? $done : array( 'changelog' => $old );
				},
			),
		);
	}
}
