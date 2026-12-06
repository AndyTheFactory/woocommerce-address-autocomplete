<?php
defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;

/**
 * Hooks AddressPerfect_Validator into both checkouts:
 *
 * - Classic (shortcode) checkout: woocommerce_after_checkout_validation.
 * - Block checkout (Store API): woocommerce_store_api_checkout_update_order_from_request,
 *   which runs before payment and may throw a RouteException to reject the
 *   request with a message shown in the checkout block.
 *
 * Errors block the order. Notices (corrected address, street not found) never
 * block: they are shown to the customer where WooCommerce displays notices and
 * are always saved as an order note for the merchant.
 */
class AddressPerfect_Checkout {

	/** @var string[] Notices to attach as order notes once the classic order exists. */
	private static array $pending_notes = [];

	public static function init(): void {
		if ( ! AddressPerfect_Settings::is_validate_on_save() ) {
			return;
		}

		add_action( 'woocommerce_after_checkout_validation', [ __CLASS__, 'validate_classic' ], 10, 2 );
		add_action( 'woocommerce_checkout_order_created', [ __CLASS__, 'add_pending_notes' ] );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', [ __CLASS__, 'validate_store_api' ], 10, 2 );
	}

	// -------------------------------------------------------------------------
	// Classic checkout
	// -------------------------------------------------------------------------

	/**
	 * @param array    $data   Posted checkout data.
	 * @param WP_Error $errors Validation error collector.
	 */
	public static function validate_classic( array $data, WP_Error $errors ): void {
		if ( $errors->has_errors() ) {
			return; // Let the customer fix the basic field errors first.
		}

		foreach ( self::addresses_from_classic( $data ) as $label => $address ) {
			$outcome = AddressPerfect_Validator::check( $label, $address );
			if ( null === $outcome ) {
				continue;
			}
			if ( 'error' === $outcome['type'] ) {
				$errors->add( 'addressperfect_invalid_address', $outcome['message'] );
			} else {
				wc_add_notice( $outcome['message'], 'notice' );
				self::$pending_notes[] = $outcome['message'];
			}
		}
	}

	/**
	 * @param WC_Order $order
	 */
	public static function add_pending_notes( $order ): void {
		foreach ( self::$pending_notes as $note ) {
			$order->add_order_note( 'AddressPerfect: ' . $note );
		}
		self::$pending_notes = [];
	}

	/**
	 * @return array<string, array> Keyed by translated label.
	 */
	private static function addresses_from_classic( array $data ): array {
		$pick = static function ( string $prefix ) use ( $data ): array {
			$out = [];
			foreach ( [ 'country', 'address_1', 'address_2', 'postcode', 'city' ] as $key ) {
				$out[ $key ] = (string) ( $data[ $prefix . '_' . $key ] ?? '' );
			}
			return $out;
		};

		$addresses = [ __( 'billing address', 'addressperfect-woocommerce' ) => $pick( 'billing' ) ];

		$ships_elsewhere = ! empty( $data['ship_to_different_address'] )
			&& WC()->cart
			&& WC()->cart->needs_shipping_address();

		if ( $ships_elsewhere ) {
			$addresses[ __( 'shipping address', 'addressperfect-woocommerce' ) ] = $pick( 'shipping' );
		}

		return $addresses;
	}

	// -------------------------------------------------------------------------
	// Block checkout (Store API)
	// -------------------------------------------------------------------------

	/**
	 * @param WC_Order        $order
	 * @param WP_REST_Request $request
	 * @throws RouteException When an address is not found (Flag 0).
	 */
	public static function validate_store_api( $order, $request ): void {
		$billing  = self::address_from_request( $request['billing_address'] ?? null );
		$shipping = self::address_from_request( $request['shipping_address'] ?? null );

		$addresses = [ __( 'billing address', 'addressperfect-woocommerce' ) => $billing ];
		if ( $shipping && $order->needs_shipping_address() && ! self::same_address( $billing, $shipping ) ) {
			$addresses[ __( 'shipping address', 'addressperfect-woocommerce' ) ] = $shipping;
		}

		foreach ( $addresses as $label => $address ) {
			if ( ! $address ) {
				continue;
			}
			$outcome = AddressPerfect_Validator::check( $label, $address );
			if ( null === $outcome ) {
				continue;
			}
			if ( 'error' === $outcome['type'] ) {
				if ( class_exists( RouteException::class ) ) {
					throw new RouteException( 'addressperfect_invalid_address', $outcome['message'], 400 );
				}
				throw new Exception( $outcome['message'] );
			}
			wc_add_notice( $outcome['message'], 'notice' );
			$order->add_order_note( 'AddressPerfect: ' . $outcome['message'] );
		}
	}

	/**
	 * @param mixed $raw Store API address object.
	 * @return array|null
	 */
	private static function address_from_request( $raw ): ?array {
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$out = [];
		foreach ( [ 'country', 'address_1', 'address_2', 'postcode', 'city' ] as $key ) {
			$out[ $key ] = isset( $raw[ $key ] ) ? wc_clean( (string) $raw[ $key ] ) : '';
		}
		return $out;
	}

	private static function same_address( ?array $a, ?array $b ): bool {
		return $a && $b && array_map( 'strtolower', $a ) === array_map( 'strtolower', $b );
	}
}
