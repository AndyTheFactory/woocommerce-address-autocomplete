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

	public static function init(): void {
		add_filter( 'woocommerce_settings_tabs_array', [ __CLASS__, 'add_settings_tab' ], 50 );
		add_action( 'woocommerce_settings_tabs_addressperfect', [ __CLASS__, 'output_settings' ] );
		add_action( 'woocommerce_update_options_addressperfect', [ __CLASS__, 'save_settings' ] );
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
				'desc'    => __( 'Validate the address on the server when the customer places an order (classic and block checkout). The order is blocked only if the address is not found (Flag 0); a corrected address (Flag 2) or an unknown street (Flag 3) is shown as a notice and saved as an order note. If the API is unreachable the order goes through.', 'addressperfect-woocommerce' ),
				'id'      => self::OPTION_VALIDATE_ON_SAVE,
				'default' => 'yes',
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
	 * Return true if the plugin is fully configured for the given country.
	 */
	public static function is_active_for_country( string $country_code ): bool {
		if ( '' === self::get_api_key() ) {
			return false;
		}
		return in_array( strtoupper( $country_code ), self::get_enabled_countries(), true );
	}
}
