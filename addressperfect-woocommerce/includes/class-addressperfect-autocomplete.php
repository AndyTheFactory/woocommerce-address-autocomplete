<?php
defined( 'ABSPATH' ) || exit;

/**
 * Frontend autocomplete.
 *
 * - Enqueues one script that works on the classic checkout, the block
 *   checkout and My Account -> Edit Address (it binds delegated listeners on
 *   the document, so re-rendered fields need no re-binding).
 * - Registers AJAX handlers that proxy requests to the RapidAPI backend so
 *   the API key never reaches the browser.
 */
class AddressPerfect_Autocomplete {

	/** AJAX action => [ API method, required param, optional params ]. */
	const ACTIONS = [
		'addressperfect_autocomplete' => [ 'autocomplete', 'query', [] ],
		'addressperfect_zip_list'     => [ 'get_zip_list', 'zip', [ 'city' ] ],
		'addressperfect_city_list'    => [ 'get_city_list', 'city', [ 'zip' ] ],
		'addressperfect_street_list'  => [ 'get_street_list', 'street', [ 'zip', 'city' ] ],
	];

	public static function init(): void {
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue_scripts' ] );

		foreach ( array_keys( self::ACTIONS ) as $action ) {
			add_action( 'wp_ajax_' . $action, [ __CLASS__, 'handle_ajax' ] );
			add_action( 'wp_ajax_nopriv_' . $action, [ __CLASS__, 'handle_ajax' ] );
		}
	}

	// -------------------------------------------------------------------------
	// Asset enqueueing
	// -------------------------------------------------------------------------

	public static function enqueue_scripts(): void {
		$on_checkout     = is_checkout() && ! is_wc_endpoint_url( 'order-received' ) && ! is_wc_endpoint_url( 'order-pay' );
		$on_edit_address = is_account_page() && is_wc_endpoint_url( 'edit-address' );
		if ( ! $on_checkout && ! $on_edit_address ) {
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
			[],
			ADDRESSPERFECT_VERSION,
			[ 'in_footer' => true, 'strategy' => 'defer' ]
		);

		wp_localize_script(
			'addressperfect-autocomplete',
			'addressPerfectConfig',
			[
				'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
				'nonce'            => wp_create_nonce( 'addressperfect_nonce' ),
				'enabledCountries' => array_values( $enabled ),
				'minQueryLength'   => 2,
				'i18n'             => [
					'suggestions' => __( 'Address suggestions', 'addressperfect-woocommerce' ),
				],
			]
		);
	}

	// -------------------------------------------------------------------------
	// AJAX proxy
	// -------------------------------------------------------------------------

	/**
	 * Dispatch the incoming AJAX request to the matching API method.
	 */
	public static function handle_ajax(): void {
		$nonce = isset( $_GET['nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'addressperfect_nonce' ) ) {
			wp_send_json_error( [ 'message' => __( 'Security check failed.', 'addressperfect-woocommerce' ) ], 403 );
		}

		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		if ( ! isset( self::ACTIONS[ $action ] ) ) {
			wp_send_json_error( [ 'message' => __( 'Unknown action.', 'addressperfect-woocommerce' ) ], 400 );
		}

		$country = strtoupper( self::param( 'country' ) );
		if ( ! AddressPerfect_Settings::is_active_for_country( $country ) ) {
			wp_send_json_error( [ 'message' => __( 'AddressPerfect is not enabled for this country.', 'addressperfect-woocommerce' ) ], 400 );
		}

		[ $method, $required, $optional ] = self::ACTIONS[ $action ];

		$args = [ self::param( $required ) ];
		foreach ( $optional as $name ) {
			$args[] = self::param( $name );
		}

		$api    = new AddressPerfect_API( AddressPerfect_Settings::get_api_key(), $country );
		$result = $api->$method( ...$args );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => $result->get_error_message() ], 502 );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Read a sanitised, length-capped GET parameter.
	 */
	private static function param( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified in handle_ajax().
		$value = isset( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : '';
		return mb_substr( $value, 0, 100 );
	}
}
