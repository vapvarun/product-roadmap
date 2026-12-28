<?php
/**
 * Every option on the Settings screens, described once, for tools that read and change settings.
 *
 * bin/check-abilities.php compares this list with the fields the screens really show.
 *
 * @package Product_Roadmap
 * @since   1.8.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read and change settings by ID.
 */
class Roadmap_Settings_Registry {

	/**
	 * The settings, by ID.
	 *
	 * option: option name. key: key inside it, when the option is an array. type: boolean, integer or
	 * string. choices: value => label. min, max. format: email, emails, color or lines. yes_no: stored as
	 * 'yes' or 'no'. section, label, description, where: for people.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function fields() {
		$statuses = get_terms(
			array(
				'taxonomy'   => 'roadmap_status',
				'hide_empty' => false,
				'fields'     => 'id=>name',
			)
		);
		$slugs    = get_terms(
			array(
				'taxonomy'   => 'roadmap_status',
				'hide_empty' => false,
				'fields'     => 'id=>slug',
			)
		);
		$statuses = is_array( $statuses ) && is_array( $slugs ) ? array_combine( $slugs, $statuses ) : array();
		$is_pro   = defined( 'ROADMAP_PRO_ACTIVE' ) && ROADMAP_PRO_ACTIVE;

		$general       = array(
			'section' => 'general',
			'where'   => __( 'Roadmap > Settings > General', 'product-roadmap' ),
		);
		$notifications = array(
			'section' => 'notifications',
			'where'   => __( 'Roadmap > Settings > Notifications', 'product-roadmap' ),
		);

		$fields = array(
			'product_name'              => $general + array(
				'option'      => 'roadmap_product_name',
				'type'        => 'string',
				'default'     => '',
				'label'       => __( 'Product Name', 'product-roadmap' ),
				'description' => __( 'The name of your product or project.', 'product-roadmap' ),
			),
			'item_singular_label'       => $general + array(
				'option'      => 'roadmap_item_singular_label',
				'type'        => 'string',
				'default'     => '',
				'label'       => __( 'Item Label (Singular)', 'product-roadmap' ),
				'description' => __( 'e.g., Feature, Task, Story', 'product-roadmap' ),
			),
			'item_plural_label'         => $general + array(
				'option'      => 'roadmap_item_plural_label',
				'type'        => 'string',
				'default'     => '',
				'label'       => __( 'Item Label (Plural)', 'product-roadmap' ),
				'description' => __( 'e.g., Features, Tasks, Stories', 'product-roadmap' ),
			),
			'default_status'            => $general + array(
				'type'        => 'string',
				'choices'     => $statuses,
				'label'       => __( 'Default Status', 'product-roadmap' ),
				'description' => __( 'Default status for new items.', 'product-roadmap' ),
			),
			'items_per_page'            => $general + array(
				'type'        => 'integer',
				'min'         => 5,
				'max'         => 100,
				'label'       => __( 'Items Per Page', 'product-roadmap' ),
				'description' => __( 'Items to show per page.', 'product-roadmap' ),
			),
			'allow_guest_voting'        => $general + array(
				'type'        => 'boolean',
				'label'       => __( 'Guest Voting', 'product-roadmap' ),
				'description' => __( 'On: anyone can vote. Off: only logged-in users.', 'product-roadmap' ),
			),
			'suggestion_requires_login' => $general + array(
				'type'        => 'boolean',
				// Guest suggestions need Pro, so Free offers only "on", as its screen does.
				'choices'     => $is_pro ? null : array( 1 => __( 'Logged in users only', 'product-roadmap' ) ),
				'label'       => __( 'Who Can Suggest Ideas', 'product-roadmap' ),
				'description' => $is_pro ? __( 'On: only logged-in users. Off: anyone, including guests.', 'product-roadmap' ) : __( 'Guest suggestions require Pro addon.', 'product-roadmap' ),
			),
			'enable_voting'             => $general + array(
				'type'        => 'boolean',
				'label'       => __( 'Enable Voting', 'product-roadmap' ),
				'description' => __( 'Allow users to vote on roadmap items.', 'product-roadmap' ),
			),
			'enable_comments'           => $general + array(
				'type'        => 'boolean',
				'label'       => __( 'Enable Comments', 'product-roadmap' ),
				'description' => __( 'Allow users to comment on items.', 'product-roadmap' ),
			),
			'enable_suggestions'        => $general + array(
				'type'        => 'boolean',
				'label'       => __( 'User Suggestions', 'product-roadmap' ),
				'description' => __( 'Let users submit feature ideas.', 'product-roadmap' ),
			),
			'auto_approve_suggestions'  => $general + array(
				'type'        => 'boolean',
				'label'       => __( 'Auto-approve user suggestions', 'product-roadmap' ),
				'description' => __( 'Automatically publish user suggestions without manual review. Use with caution.', 'product-roadmap' ),
			),
			'suggestion_default_status' => $general + array(
				'type'        => 'string',
				'choices'     => $statuses,
				'label'       => __( 'Default Status for Suggestions', 'product-roadmap' ),
				'description' => __( 'Status assigned to user-submitted suggestions (when auto-approve is enabled).', 'product-roadmap' ),
			),
			'enable_notifications'      => $notifications + array(
				'type'        => 'boolean',
				'label'       => __( 'Enable Email Notifications', 'product-roadmap' ),
				'description' => __( 'Receive email alerts for roadmap activity.', 'product-roadmap' ),
			),
			'notification_email'        => $notifications + array(
				'type'        => 'string',
				'format'      => 'emails',
				'label'       => __( 'Notification Email Addresses', 'product-roadmap' ),
				'description' => __( 'Enter one email address per line. All addresses will receive notification emails. Leave empty to use the admin email.', 'product-roadmap' ),
			),
			'notify_on_vote'            => $notifications + array(
				'type'        => 'boolean',
				'label'       => __( 'New Votes', 'product-roadmap' ),
				'description' => __( 'When users vote on roadmap items', 'product-roadmap' ),
			),
			'notify_on_comment'         => $notifications + array(
				'type'        => 'boolean',
				'label'       => __( 'New Comments', 'product-roadmap' ),
				'description' => __( 'When users comment on items', 'product-roadmap' ),
			),
			'notify_on_suggestion'      => $notifications + array(
				'type'        => 'boolean',
				'label'       => __( 'New Suggestions', 'product-roadmap' ),
				'description' => __( 'When users submit feature suggestions', 'product-roadmap' ),
			),
		);

		// The rest live in one option and have their default there.
		foreach ( Roadmap_Settings::defaults() as $key => $value ) {
			$fields[ $key ] += array(
				'option'  => 'roadmap_global_settings',
				'key'     => $key,
				'default' => $value,
			);
		}

		/**
		 * Filter the settings that tools can read and change. Pro adds its own here.
		 *
		 * @since 1.8.3
		 *
		 * @param array $fields ID => field, see Roadmap_Settings_Registry::fields().
		 */
		return apply_filters( 'roadmap_settings_registry', $fields );
	}

	/**
	 * The settings sections.
	 *
	 * @return array<int, array{id: string, label: string}>
	 */
	public static function sections() {
		$sections = array();
		foreach ( self::fields() as $field ) {
			$sections[ $field['section'] ] = array(
				'id'    => $field['section'],
				'label' => $field['where'],
			);
		}
		return array_values( $sections );
	}

	/**
	 * The value in use for one field.
	 *
	 * @param array $field Field.
	 * @return mixed
	 */
	private static function value( array $field ) {
		$value = get_option( $field['option'], isset( $field['key'] ) ? array() : $field['default'] );
		if ( isset( $field['key'] ) ) {
			$value = ( (array) $value )[ $field['key'] ] ?? $field['default'];
		}
		return match ( $field['type'] ) {
			'boolean' => ! in_array( $value, array( 'no', '', '0', 0, false, null ), true ),
			'integer' => (int) $value ?: $field['default'],
			default   => (string) $value,
		};
	}

	/**
	 * Settings with their value, default and choices.
	 *
	 * @param string $search  Words to look for in the ID, label and description.
	 * @param string $section Section ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function read( $search = '', $section = '' ) {
		$out = array();
		foreach ( self::fields() as $id => $field ) {
			$text = $id . ' ' . $field['label'] . ' ' . $field['description'];
			foreach ( preg_split( '/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
				if ( false === mb_stripos( $text, $word ) ) {
					continue 2;
				}
			}
			if ( '' !== $section && $section !== $field['section'] ) {
				continue;
			}

			$row = array(
				'id'          => $id,
				'label'       => $field['label'],
				'description' => $field['description'],
				'section'     => $field['section'],
				'where'       => $field['where'],
				'type'        => $field['type'],
				'value'       => self::value( $field ),
				'default'     => $field['default'],
				'choices'     => array(),
			);
			foreach ( (array) ( $field['choices'] ?? array() ) as $value => $label ) {
				$row['choices'][] = array(
					'value' => 'boolean' === $field['type'] ? (bool) $value : (string) $value,
					'label' => $label,
				);
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Check one new value.
	 *
	 * @param array $field Field.
	 * @param mixed $value New value.
	 * @return mixed|WP_Error Clean value.
	 */
	private static function clean( array $field, $value ) {
		$label  = $field['label'];
		$schema = array_filter(
			array(
				'type'    => $field['type'],
				'minimum' => $field['min'] ?? null,
				'maximum' => $field['max'] ?? null,
			),
			static fn( $v ) => null !== $v
		);
		$valid = rest_validate_value_from_schema( $value, $schema, $label );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		$value = rest_sanitize_value_from_schema( $value, $schema );

		if ( isset( $field['choices'] ) && ! array_key_exists( is_bool( $value ) ? (int) $value : $value, $field['choices'] ) ) {
			/* translators: 1: setting name, 2: list of values */
			return new WP_Error( 'roadmap_setting_choice', sprintf( __( '%1$s must be one of: %2$s.', 'product-roadmap' ), $label, implode( ', ', is_bool( $value ) ? $field['choices'] : array_keys( $field['choices'] ) ) ) );
		}
		if ( ! is_string( $value ) || isset( $field['choices'] ) ) {
			return $value;
		}

		$format = $field['format'] ?? '';
		if ( 'emails' === $format || ( 'email' === $format && '' !== $value ) ) {
			$list = array_filter( array_map( 'trim', 'email' === $format ? array( $value ) : explode( "\n", $value ) ) );
			foreach ( $list as $email ) {
				if ( ! is_email( $email ) ) {
					/* translators: 1: setting name, 2: the text that is not an address */
					return new WP_Error( 'roadmap_setting_email', sprintf( __( '%1$s: "%2$s" is not an email address.', 'product-roadmap' ), $label, $email ) );
				}
			}
			return implode( "\n", $list );
		}
		if ( 'color' === $format && ! sanitize_hex_color( $value ) ) {
			/* translators: %s: setting name */
			return new WP_Error( 'roadmap_setting_color', sprintf( __( '%s must be a colour like #4f46e5.', 'product-roadmap' ), $label ) );
		}
		return 'lines' === $format ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
	}

	/**
	 * Change settings: all of them, or none when one is wrong.
	 *
	 * @param array $values  ID => new value.
	 * @param bool  $dry_run Only check and compare.
	 * @return array<int, array{id: string, old: mixed, new: mixed}>|WP_Error
	 */
	public static function update( array $values, $dry_run = false ) {
		$fields  = self::fields();
		$options = array();
		$changed = array();
		$wrong   = array();

		foreach ( $values as $id => $value ) {
			if ( ! isset( $fields[ $id ] ) ) {
				/* translators: %s: setting ID */
				$wrong[] = sprintf( __( 'There is no setting "%s".', 'product-roadmap' ), $id );
				continue;
			}
			$field = $fields[ $id ];
			$new   = self::clean( $field, $value );
			if ( is_wp_error( $new ) ) {
				$wrong[] = $new->get_error_message();
				continue;
			}

			$old = self::value( $field );
			if ( $old === $new ) {
				continue;
			}
			$changed[] = array(
				'id'  => $id,
				'old' => $old,
				'new' => $new,
			);

			$stored = ! empty( $field['yes_no'] ) ? ( $new ? 'yes' : 'no' ) : $new;
			$option = $field['option'];
			if ( ! isset( $field['key'] ) ) {
				$options[ $option ] = $stored;
				continue;
			}
			// The whole array: a save without a tab writes a default over what is left out.
			$options[ $option ] ??= 'roadmap_global_settings' === $option ? Roadmap_Settings::get() : (array) get_option( $option, array() );

			$options[ $option ][ $field['key'] ] = $stored;
		}

		if ( $wrong ) {
			return new WP_Error( 'roadmap_settings_invalid', implode( ' ', $wrong ) . ' ' . __( 'Nothing was changed.', 'product-roadmap' ), array( 'status' => 400 ) );
		}
		if ( ! $dry_run ) {
			foreach ( $options as $option => $value ) {
				update_option( $option, $value );
			}
			if ( isset( $options['roadmap_global_settings'] ) ) {
				/** This action is documented in includes/class-roadmap-api.php */
				do_action( 'roadmap_settings_updated', $options['roadmap_global_settings'] );
			}
		}
		return $changed;
	}
}
