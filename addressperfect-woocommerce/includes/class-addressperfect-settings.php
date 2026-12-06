<?php
defined( 'ABSPATH' ) || exit;

/**
 * AddressPerfect settings page.
 *
 * Registers a WooCommerce settings tab where administrators can configure
 * the RapidAPI key and enable/disable individual countries.
 */
class AddressPerfect_Settings {

	const OPTION_API_KEY          = 'addressperfect_api_key';
	const OPTION_ENABLED_COUNTRIES = 'addressperfect_enabled_countries';
	const OPTION_VALIDATE_ON_SAVE  = 'addressperfect_validate_on_save';
	const OPTION_MIN_RATING        = 'addressperfect_min_rating';

	/** Default for OPTION_MIN_RATING. */
	const DEFAULT_MIN_RATING = 80;

	public static function init(): void {
		add_filter( 'woocommerce_settings_tabs_array', [ __CLASS__, 'add_settings_tab' ], 50 );
		add_action( 'woocommerce_settings_tabs_addressperfect', [ __CLASS__, 'output_settings' ] );
		add_action( 'woocommerce_update_options_addressperfect', [ __CLASS__, 'save_settings' ] );
		add_filter( 'woocommerce_admin_settings_sanitize_option_' . self::OPTION_MIN_RATING, [ __CLASS__, 'sanitize_rating' ] );
	}

	/**
	 * Register the "AddressPerfect" tab in WooCommerce → Settings.
	 */
	public static function add_settings_tab( array $tabs ): array {
		$tabs['addressperfect'] = __( 'AddressPerfect', 'addressperfect-woocommerce' );
		return $tabs;
	}

	/**
	 * Render settings fields via WooCommerce's built-in helper.
	 */
	public static function output_settings(): void {
		woocommerce_admin_fields( self::get_settings() );
	}

	/**
	 * Save settings via WooCommerce's built-in helper.
	 */
	public static function save_settings(): void {
		woocommerce_update_options( self::get_settings() );
	}

	/**
	 * Return the WooCommerce settings array.
	 *
	 * @return array
	 */
	public static function get_settings(): array {
		$country_options = [];
		foreach ( AddressPerfect_API::COUNTRY_HOSTS as $code => $host ) {
			// Use WooCommerce's country names where available.
			$wc_countries     = WC()->countries ? WC()->countries->get_countries() : [];
			$country_options[ $code ] = isset( $wc_countries[ $code ] )
				? $wc_countries[ $code ] . ' (' . $code . ')'
				: $code;
		}

		return [
			[
				'title' => __( 'AddressPerfect Settings', 'addressperfect-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'Configure the AddressPerfect address autocomplete and validation service.', 'addressperfect-woocommerce' ),
				'id'    => 'addressperfect_section_title',
			],
			[
				'title'    => __( 'RapidAPI Key', 'addressperfect-woocommerce' ),
				'type'     => 'password',
				'desc'     => __( 'Your RapidAPI key for the AddressPerfect services. Find it at rapidapi.com.', 'addressperfect-woocommerce' ),
				'id'       => self::OPTION_API_KEY,
				'default'  => '',
				'css'      => 'min-width:350px;',
				'autoComplete' => 'new-password',
			],
			[
				'title'    => __( 'Enabled Countries', 'addressperfect-woocommerce' ),
				'type'     => 'multiselect',
				'class'    => 'wc-enhanced-select',
				'desc'     => __( 'Select the countries for which autocomplete and validation should be activated. You must have an active RapidAPI subscription for each selected country.', 'addressperfect-woocommerce' ),
				'id'       => self::OPTION_ENABLED_COUNTRIES,
				'options'  => $country_options,
				'default'  => [],
				'css'      => 'min-width:350px;',
			],
			[
				'title'   => __( 'Validate Address on Order', 'addressperfect-woocommerce' ),
				'type'    => 'checkbox',
				'desc'    => __( 'Validate the address on the server when the customer places an order (classic and block checkout) or saves it in My Account. A corrected address (Flag 2) rated at least the minimum below replaces the address as entered, in the order and in the customer\'s saved address, with an order note. The order is blocked if the address is not found (Flag 0) or the correction is rated below the minimum ("Did you mean ...?"). An unknown street with a valid postcode and city (Flag 3) gives a notice and an order note. If the API is unreachable the address is stored as entered.', 'addressperfect-woocommerce' ),
				'id'      => self::OPTION_VALIDATE_ON_SAVE,
				'default' => 'yes',
			],
			[
				'title'             => __( 'Auto-correct minimum rating', 'addressperfect-woocommerce' ),
				'type'              => 'number',
				'desc'              => __( '0-100. A corrected address (Flag 2) with an overall rating at or above this value is stored automatically; below it the customer is asked to check the address. Each correction\'s rating is saved in the order note.', 'addressperfect-woocommerce' ),
				'id'                => self::OPTION_MIN_RATING,
				'default'           => (string) self::DEFAULT_MIN_RATING,
				'custom_attributes' => [ 'min' => 0, 'max' => 100, 'step' => 1 ],
				'css'               => 'width:80px;',
			],
			[
				'type' => 'sectionend',
				'id'   => 'addressperfect_section_end',
			],
		];
	}

	// -------------------------------------------------------------------------
	// Static accessors used by other classes
	// -------------------------------------------------------------------------

	/**
	 * Return the stored RapidAPI key (empty string if not set).
	 */
	public static function get_api_key(): string {
		return (string) get_option( self::OPTION_API_KEY, '' );
	}

	/**
	 * Return an array of enabled country codes.
	 *
	 * @return string[]
	 */
	public static function get_enabled_countries(): array {
		$value = get_option( self::OPTION_ENABLED_COUNTRIES, [] );
		return is_array( $value ) ? $value : [];
	}

	/**
	 * Whether server-side validation on order placement is active.
	 */
	public static function is_validate_on_save(): bool {
		return 'yes' === get_option( self::OPTION_VALIDATE_ON_SAVE, 'yes' );
	}

	/**
	 * Minimum RatingOverall (0-100) for applying a Flag 2 correction automatically.
	 */
	public static function get_min_rating(): int {
		return self::sanitize_rating( get_option( self::OPTION_MIN_RATING, self::DEFAULT_MIN_RATING ) );
	}

	/**
	 * Clamp a rating to 0-100; anything that is not a number becomes the default.
	 *
	 * @param mixed $value
	 */
	public static function sanitize_rating( $value ): int {
		if ( ! is_numeric( $value ) ) {
			return self::DEFAULT_MIN_RATING;
		}
		return max( 0, min( 100, (int) $value ) );
	}

	/**
	 * Return true if the plugin is fully configured for the given country.
	 */
	public static function is_active_for_country( string $country_code ): bool {
		if ( '' === self::get_api_key() ) {
			return false;
		}
		return in_array( strtoupper( $country_code ), self::get_enabled_countries(), true );
	}
}
