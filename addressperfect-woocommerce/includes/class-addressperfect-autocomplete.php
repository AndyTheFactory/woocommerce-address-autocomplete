<?php
defined( 'ABSPATH' ) || exit;

/**
 * AddressPerfect checkout / registration integration.
 *
 * - Enqueues the autocomplete JS + CSS on checkout and the registration page.
 * - Registers AJAX handlers that proxy requests to the RapidAPI backend so
 *   the API key never reaches the browser.
 * - Optionally validates the billing/shipping address server-side before an
 *   order is placed.
 */
class AddressPerfect_Autocomplete {

	public static function init(): void {
		// Frontend assets.
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue_scripts' ] );

		// AJAX proxy endpoints (logged-in and guest users).
		$ajax_actions = [
			'addressperfect_autocomplete',
			'addressperfect_zip_list',
			'addressperfect_city_list',
			'addressperfect_street_list',
		];
		foreach ( $ajax_actions as $action ) {
			add_action( 'wp_ajax_' . $action, [ __CLASS__, 'handle_ajax' ] );
			add_action( 'wp_ajax_nopriv_' . $action, [ __CLASS__, 'handle_ajax' ] );
		}

		// Server-side validation on order placement.
		if ( AddressPerfect_Settings::is_validate_on_save() ) {
			add_action( 'woocommerce_after_checkout_validation', [ __CLASS__, 'validate_checkout_address' ], 10, 2 );
		}
	}

	// -------------------------------------------------------------------------
	// Asset enqueueing
	// -------------------------------------------------------------------------

	public static function enqueue_scripts(): void {
		if ( ! is_checkout() && ! is_account_page() ) {
			return;
		}

		$enabled = AddressPerfect_Settings::get_enabled_countries();
		if ( empty( $enabled ) || '' === AddressPerfect_Settings::get_api_key() ) {
			return;
		}

		wp_enqueue_style(
			'addressperfect-autocomplete',
			ADDRESSPERFECT_PLUGIN_URL . 'assets/css/autocomplete.css',
			[],
			ADDRESSPERFECT_VERSION
		);

		wp_enqueue_script(
			'addressperfect-autocomplete',
			ADDRESSPERFECT_PLUGIN_URL . 'assets/js/autocomplete.js',
			[ 'jquery' ],
			ADDRESSPERFECT_VERSION,
			true
		);

		wp_localize_script(
			'addressperfect-autocomplete',
			'addressPerfectConfig',
			[
				'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
				'nonce'            => wp_create_nonce( 'addressperfect_nonce' ),
				'enabledCountries' => $enabled,
				'minQueryLength'   => 2,
			]
		);
	}

	// -------------------------------------------------------------------------
	// AJAX proxy
	// -------------------------------------------------------------------------

	/**
	 * Dispatch the incoming AJAX request to the correct API method.
	 */
	public static function handle_ajax(): void {
		// Verify nonce.
		$nonce = isset( $_REQUEST['nonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'addressperfect_nonce' ) ) {
			wp_send_json_error( [ 'message' => __( 'Security check failed.', 'addressperfect-woocommerce' ) ], 403 );
		}

		$action       = isset( $_REQUEST['action'] ) ? sanitize_key( $_REQUEST['action'] ) : '';
		$country_code = isset( $_REQUEST['country'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_REQUEST['country'] ) ) ) : '';

		if ( ! AddressPerfect_Settings::is_active_for_country( $country_code ) ) {
			wp_send_json_error( [ 'message' => __( 'AddressPerfect is not enabled for this country.', 'addressperfect-woocommerce' ) ], 400 );
		}

		$api    = new AddressPerfect_API( AddressPerfect_Settings::get_api_key(), $country_code );
		$result = null;

		switch ( $action ) {
			case 'addressperfect_autocomplete':
				$query  = isset( $_REQUEST['query'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['query'] ) ) : '';
				$result = $api->autocomplete( $query );
				break;

			case 'addressperfect_zip_list':
				$zip    = isset( $_REQUEST['zip'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['zip'] ) ) : '';
				$city   = isset( $_REQUEST['city'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['city'] ) ) : null;
				$result = $api->get_zip_list( $zip, $city );
				break;

			case 'addressperfect_city_list':
				$city   = isset( $_REQUEST['city'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['city'] ) ) : '';
				$zip    = isset( $_REQUEST['zip'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['zip'] ) ) : null;
				$result = $api->get_city_list( $city, $zip );
				break;

			case 'addressperfect_street_list':
				$street = isset( $_REQUEST['street'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['street'] ) ) : '';
				$zip    = isset( $_REQUEST['zip'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['zip'] ) ) : null;
				$city   = isset( $_REQUEST['city'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['city'] ) ) : null;
				$result = $api->get_street_list( $street, $zip, $city );
				break;

			default:
				wp_send_json_error( [ 'message' => __( 'Unknown action.', 'addressperfect-woocommerce' ) ], 400 );
		}

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => $result->get_error_message() ], 502 );
		}

		wp_send_json_success( $result );
	}

	// -------------------------------------------------------------------------
	// Server-side checkout validation
	// -------------------------------------------------------------------------

	/**
	 * Called by WooCommerce during checkout form validation.
	 *
	 * Validates the billing address (and shipping address when ship to different
	 * address is selected) against the AddressPerfect API.
	 *
	 * @param array    $data   Posted form data.
	 * @param WP_Error $errors WooCommerce validation error collector.
	 */
	public static function validate_checkout_address( array $data, WP_Error $errors ): void {
		$billing_country = strtoupper( $data['billing_country'] ?? '' );

		if ( AddressPerfect_Settings::is_active_for_country( $billing_country ) ) {
			self::validate_address_fields(
				$billing_country,
				$data['billing_address_1'] ?? '',
				'',
				$data['billing_postcode'] ?? '',
				$data['billing_city'] ?? '',
				$errors,
				__( 'billing', 'addressperfect-woocommerce' )
			);
		}

		// Validate shipping address only when it differs from billing.
		if ( ! empty( $data['ship_to_different_address'] ) ) {
			$shipping_country = strtoupper( $data['shipping_country'] ?? '' );
			if ( AddressPerfect_Settings::is_active_for_country( $shipping_country ) ) {
				self::validate_address_fields(
					$shipping_country,
					$data['shipping_address_1'] ?? '',
					'',
					$data['shipping_postcode'] ?? '',
					$data['shipping_city'] ?? '',
					$errors,
					__( 'shipping', 'addressperfect-woocommerce' )
				);
			}
		}
	}

	/**
	 * Run validateaddress for a single address and add errors to $errors.
	 *
	 * @param string   $country_code
	 * @param string   $street
	 * @param string   $hnr
	 * @param string   $zip
	 * @param string   $city
	 * @param WP_Error $errors
	 * @param string   $label  'billing' or 'shipping' for the error message.
	 */
	private static function validate_address_fields(
		string $country_code,
		string $street,
		string $hnr,
		string $zip,
		string $city,
		WP_Error $errors,
		string $label
	): void {
		// Split house number from street if present (e.g. "Hauptstr. 12").
		if ( '' === $hnr && preg_match( '/^(.*?)\s+(\d+\s*[a-zA-Z]?)$/', trim( $street ), $matches ) ) {
			$street = trim( $matches[1] );
			$hnr    = trim( $matches[2] );
		}

		$api    = new AddressPerfect_API( AddressPerfect_Settings::get_api_key(), $country_code );
		$result = $api->validate_address( $street, $hnr, $zip, $city );

		if ( is_wp_error( $result ) ) {
			// API unreachable — fail open (allow the order through).
			return;
		}

		// The API may return an array with one object or a single object.
		$address = is_array( $result ) && isset( $result[0] ) ? $result[0] : $result;

		$flag = isset( $address['Flag'] ) ? (int) $address['Flag'] : -1;

		if ( 0 === $flag ) {
			$errors->add(
				'addressperfect_invalid_address',
				sprintf(
					/* translators: %s: 'billing' or 'shipping' */
					__( 'The %s address could not be verified. Please check the street, postcode and city and try again.', 'addressperfect-woocommerce' ),
					$label
				)
			);
		}
	}
}
