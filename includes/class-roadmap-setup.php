<?php
/**
 * First-time setup: the one service behind the setup wizard, the run-setup ability and the demo.
 *
 * @package Product_Roadmap
 * @since   1.8.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What setup needs, what is done, and doing the rest. Never changes a choice the owner already made.
 */
class Roadmap_Setup {

	/**
	 * The default product term, created when it is missing.
	 *
	 * @return int Term ID, 0 when it could not be created.
	 */
	public static function ensure_default_product() {
		$slug = get_option( 'roadmap_default_product', 'main' );
		$term = get_term_by( 'slug', $slug, 'roadmap_product' );
		$id   = $term ? $term->term_id : 0;

		if ( ! $id ) {
			$created = wp_insert_term( get_option( 'roadmap_product_name' ) ?: __( 'Main Product', 'product-roadmap' ), 'roadmap_product', array( 'slug' => $slug ) );
			$id      = is_wp_error( $created ) ? 0 : $created['term_id'];
		}
		if ( $id ) {
			update_option( 'roadmap_default_product_id', $id );
		}
		return (int) $id;
	}

	/**
	 * Give the default product the name the owner chose. A product the owner renamed by hand keeps its name.
	 *
	 * @param string $previous The product name before this change.
	 */
	public static function name_default_product( $previous = '' ) {
		$name = trim( (string) get_option( 'roadmap_product_name' ) );
		$term = get_term_by( 'slug', get_option( 'roadmap_default_product', 'main' ), 'roadmap_product' );
		if ( '' === $name || ! $term ) {
			return;
		}
		// The names the plugin itself gave: at activation, and from the setting.
		if ( in_array( wp_specialchars_decode( $term->name, ENT_QUOTES ), array( 'Main Product', __( 'Main Product', 'product-roadmap' ), (string) $previous ), true ) ) {
			wp_update_term( $term->term_id, 'roadmap_product', array( 'name' => $name ) );
		}
	}

	/**
	 * The published page that shows the roadmap.
	 *
	 * @return int Page ID, 0 when there is none.
	 */
	public static function find_page() {
		$page_id = (int) get_option( 'roadmap_page_id' );
		if ( $page_id && 'publish' === get_post_status( $page_id ) ) {
			return $page_id;
		}

		// The search also matches [roadmap_changelog], so each hit is checked.
		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				's'              => '[roadmap',
				'posts_per_page' => 20,
			)
		);
		foreach ( $pages as $page ) {
			if ( has_shortcode( $page->post_content, 'roadmap' ) ) {
				return $page->ID;
			}
		}
		return 0;
	}

	/**
	 * The page that shows the roadmap, created when there is none.
	 *
	 * @return int Page ID, 0 on failure.
	 */
	public static function ensure_page() {
		$page_id = self::find_page();

		if ( ! $page_id ) {
			$page_id = wp_insert_post(
				array(
					'post_title'     => sprintf(
						/* translators: %s: Product name */
						__( '%s Roadmap', 'product-roadmap' ),
						get_option( 'roadmap_product_name', 'Product' )
					),
					'post_content'   => '[roadmap product="main"]',
					'post_status'    => 'publish',
					'post_type'      => 'page',
					'post_author'    => get_current_user_id(),
					'comment_status' => 'closed',
				)
			);
		}
		if ( $page_id ) {
			update_option( 'roadmap_page_id', $page_id );
		}
		return (int) $page_id;
	}

	/**
	 * Where setup stands.
	 *
	 * @return array{complete: bool, steps: array<int, array<string, mixed>>}
	 */
	public static function state() {
		$steps = array(
			array(
				'id'       => 'product_name',
				'label'    => __( 'Product Name', 'product-roadmap' ),
				'done'     => '' !== trim( (string) get_option( 'roadmap_product_name' ) ),
				'required' => true,
				'missing'  => __( 'The product has no name yet.', 'product-roadmap' ),
				'where'    => __( 'Roadmap > Settings > General', 'product-roadmap' ),
			),
			array(
				'id'       => 'product',
				'label'    => __( 'Default product', 'product-roadmap' ),
				'done'     => (bool) term_exists( get_option( 'roadmap_default_product', 'main' ), 'roadmap_product' ),
				'required' => true,
				'missing'  => __( 'The product that items belong to does not exist.', 'product-roadmap' ),
				'where'    => __( 'Roadmap > Setup Wizard', 'product-roadmap' ),
			),
			array(
				'id'       => 'statuses',
				'label'    => __( 'Statuses', 'product-roadmap' ),
				'done'     => (int) wp_count_terms( array( 'taxonomy' => 'roadmap_status', 'hide_empty' => false ) ) > 0,
				'required' => true,
				'missing'  => __( 'There are no statuses, so the board has no columns.', 'product-roadmap' ),
				'where'    => __( 'Roadmap > Statuses', 'product-roadmap' ),
			),
			array(
				'id'       => 'page',
				'label'    => __( 'Roadmap page', 'product-roadmap' ),
				'done'     => self::find_page() > 0,
				'required' => true,
				'missing'  => __( 'No published page shows the roadmap.', 'product-roadmap' ),
				'where'    => __( 'Roadmap > Setup Wizard', 'product-roadmap' ),
			),
			array(
				'id'       => 'permalinks',
				'label'    => __( 'Readable links', 'product-roadmap' ),
				'done'     => '' !== (string) get_option( 'permalink_structure' ),
				'required' => false,
				'missing'  => __( 'The site uses plain links. Items work, with less readable addresses.', 'product-roadmap' ),
				'where'    => __( 'Settings > Permalinks', 'product-roadmap' ),
			),
		);

		$complete = true;
		foreach ( $steps as &$step ) {
			$complete        = $complete && ( $step['done'] || ! $step['required'] );
			$step['missing'] = $step['done'] ? null : $step['missing'];
		}

		return array(
			'complete' => $complete,
			'steps'    => $steps,
		);
	}

	/**
	 * Finish setup without the wizard.
	 *
	 * @param array $choices product_name, item_singular, item_plural, enable_voting, allow_guest_voting, enable_comments. All optional.
	 * @param bool  $dry_run Only say what would change.
	 * @return array{changes: string[], kept: string[], complete: bool}
	 */
	public static function run( array $choices, $dry_run = false ) {
		$changes = array();
		$kept    = array();

		$texts = array(
			'product_name'  => array( 'roadmap_product_name', __( 'Product Name', 'product-roadmap' ), get_bloginfo( 'name' ) ?: __( 'My Product', 'product-roadmap' ) ),
			'item_singular' => array( 'roadmap_item_singular_label', __( 'Item Label (Singular)', 'product-roadmap' ), '' ),
			'item_plural'   => array( 'roadmap_item_plural_label', __( 'Item Label (Plural)', 'product-roadmap' ), '' ),
		);
		foreach ( $texts as $choice => list( $option, $label, $fallback ) ) {
			$value = sanitize_text_field( $choices[ $choice ] ?? '' ) ?: $fallback;
			if ( '' !== trim( (string) get_option( $option ) ) ) {
				if ( isset( $choices[ $choice ] ) ) {
					$kept[] = $label;
				}
			} elseif ( '' !== $value ) {
				$changes[] = $label . ': ' . $value;
				$dry_run || update_option( $option, $value );
			}
		}

		// Switches always hold a value, so "the owner chose" means the wizard was finished.
		$switches = array_intersect_key(
			array(
				'enable_voting'      => __( 'Enable Voting', 'product-roadmap' ),
				'allow_guest_voting' => __( 'Guest Voting', 'product-roadmap' ),
				'enable_comments'    => __( 'Enable Comments', 'product-roadmap' ),
			),
			$choices
		);
		if ( get_option( 'roadmap_wizard_completed' ) ) {
			$kept = array_merge( $kept, array_values( $switches ) );
		} elseif ( $switches ) {
			foreach ( $switches as $key => $label ) {
				$changes[] = $label . ': ' . ( $choices[ $key ] ? __( 'on', 'product-roadmap' ) : __( 'off', 'product-roadmap' ) );
			}
			$dry_run || update_option( 'roadmap_global_settings', array_merge( Roadmap_Settings::get(), array_map( 'boolval', array_intersect_key( $choices, $switches ) ) ) );
		}

		foreach ( self::state()['steps'] as $step ) {
			if ( $step['done'] || ! $step['required'] || 'product_name' === $step['id'] ) {
				continue;
			}
			/* translators: %s: what is created, for example "Roadmap page" */
			$changes[] = sprintf( __( 'Create: %s', 'product-roadmap' ), $step['label'] );
			if ( ! $dry_run ) {
				match ( $step['id'] ) {
					'product'  => self::ensure_default_product(),
					'statuses' => Roadmap_CPT::get_instance()->insert_default_terms(),
					default    => self::ensure_page(),
				};
			}
		}

		if ( ! $dry_run ) {
			update_option( 'roadmap_wizard_completed', true );
			update_option( 'roadmap_setup_notice_dismissed', true );
		}

		return array(
			'changes'  => $changes,
			'kept'     => $kept,
			'complete' => self::state()['complete'],
		);
	}
}
