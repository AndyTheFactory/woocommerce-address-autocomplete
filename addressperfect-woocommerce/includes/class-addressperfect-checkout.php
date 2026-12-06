<?php
defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;

/**
 * Hooks AddressPerfect_Validator into:
 *
 * - Classic (shortcode) checkout: validated in woocommerce_after_checkout_validation;
 *   corrections are written to the customer (woocommerce_checkout_update_customer)
 *   and the order (woocommerce_checkout_create_order).
 * - Block checkout (Store API): woocommerce_store_api_checkout_update_order_from_request,
 *   which runs before payment. Corrections are set on the order, which WooCommerce
 *   then copies to the customer account; errors throw a RouteException that the
 *   checkout block shows above the Place Order button.
 * - My Account -> Edit address: woocommerce_after_save_address_validation.
 *
 * Billing is always checked; shipping only when it differs from billing (a
 * shipping address equal to billing gets billing's correction).
 */
class AddressPerfect_Checkout {

	/** Order meta holding the customer-facing correction messages, shown on the thank-you page. */
	const META_CORRECTIONS = '_addressperfect_corrections';

	/** Address fields written back on correction. */
	const WRITE_FIELDS = [ 'address_1', 'address_2', 'postcode', 'city' ];

	/** @var array|null Result of resolve() for the classic checkout of this request. */
	private static ?array $classic = null;

	public static function init(): void {
		add_action( 'woocommerce_before_thankyou', [ __CLASS__, 'show_corrections' ] );

		if ( ! AddressPerfect_Settings::is_validate_on_save() ) {
			return;
		}

		add_action( 'woocommerce_after_checkout_validation', [ __CLASS__, 'validate_classic' ], 10, 2 );
		add_action( 'woocommerce_checkout_update_customer', [ __CLASS__, 'update_classic_customer' ] );
		add_action( 'woocommerce_checkout_create_order', [ __CLASS__, 'update_classic_order' ] );
		add_action( 'woocommerce_checkout_order_created', [ __CLASS__, 'add_classic_notes' ] );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', [ __CLASS__, 'validate_store_api' ], 10, 2 );
		add_action( 'woocommerce_after_save_address_validation', [ __CLASS__, 'validate_account_address' ], 10, 4 );
	}

	// -------------------------------------------------------------------------
	// Shared
	// -------------------------------------------------------------------------

	/**
	 * Validate billing and, when it differs, shipping.
	 *
	 * @param array      $billing         Billing address (validator fields).
	 * @param array|null $shipping        Shipping address as it will be stored, or null.
	 * @param bool       $ship_separately Whether the shipping address is used (needs shipping, ship to a different address).
	 * @return array{errors: string[], notices: string[], notes: string[], corrections: string[], updates: array<string, array>}
	 *   errors: block the order; notices: shown to the customer now; notes: order notes;
	 *   corrections: shown to the customer after the order; updates: corrected fields per address type.
	 */
	private static function resolve( array $billing, ?array $shipping, bool $ship_separately ): array {
		$addresses = [ 'billing' => $billing ];
		if ( $shipping && $ship_separately && ! AddressPerfect_Validator::same( $billing, $shipping ) ) {
			$addresses['shipping'] = $shipping;
		}

		$out = self::check( $addresses );

		// A shipping address equal to billing gets billing's correction.
		if ( $shipping && ! isset( $addresses['shipping'] ) && isset( $out['updates']['billing'] )
			&& AddressPerfect_Validator::same( $billing, $shipping ) ) {
			$out['updates']['shipping'] = $out['updates']['billing'];
		}

		return $out;
	}

	/**
	 * Validate each address and collect what to do with the outcomes.
	 *
	 * @param array<string, array> $addresses Addresses keyed by type ('billing' or 'shipping').
	 * @return array See resolve().
	 */
	private static function check( array $addresses ): array {
		$out = [ 'errors' => [], 'notices' => [], 'notes' => [], 'corrections' => [], 'updates' => [] ];

		foreach ( $addresses as $type => $address ) {
			$label   = self::label( $type );
			$outcome = AddressPerfect_Validator::evaluate( $address );

			switch ( $outcome['status'] ) {
				case 'not_found':
					$out['errors'][] = sprintf(
						/* translators: %s: "billing address" or "shipping address" */
						__( 'Your %s could not be verified. Please check the street, house number, postcode and city.', 'addressperfect-woocommerce' ),
						$label
					);
					break;

				case 'reject':
					$out['errors'][] = sprintf(
						/* translators: %s: address proposed by the API */
						__( 'Address not found as entered. Did you mean %s?', 'addressperfect-woocommerce' ),
						$outcome['proposal']
					);
					break;

				case 'notice':
					$message          = sprintf(
						/* translators: 1: "billing address" or "shipping address", 2: postcode and city */
						__( 'The street in your %1$s was not found in %2$s. Please check that it is right.', 'addressperfect-woocommerce' ),
						$label,
						$outcome['zip_city']
					);
					$out['notices'][] = $message;
					$out['notes'][]   = $message . ' ' . self::rating_text( $outcome );
					break;

				case 'accept':
					$old = AddressPerfect_Validator::normalise( $address );
					if ( $outcome['fields'] === $old ) {
						break;
					}
					$out['updates'][ $type ] = $outcome['fields'];
					if ( 2 === $outcome['flag'] ) {
						$out['notes'][]       = sprintf(
							/* translators: 1: "billing address" or "shipping address", 2: rating details, 3: address as entered, 4: corrected address */
							__( 'Address corrected (%1$s, %2$s): %3$s → %4$s', 'addressperfect-woocommerce' ),
							$label,
							self::rating_text( $outcome, false ),
							AddressPerfect_Validator::describe( $old ),
							AddressPerfect_Validator::describe( $outcome['fields'] )
						);
						$out['corrections'][] = sprintf(
							/* translators: 1: "billing address" or "shipping address", 2: corrected address */
							__( 'We corrected your %1$s to: %2$s', 'addressperfect-woocommerce' ),
							$label,
							AddressPerfect_Validator::describe( $outcome['fields'] )
						);
					}
					break;
			}
		}

		return $out;
	}

	/**
	 * Set corrected fields on a WC_Order or WC_Customer.
	 *
	 * @param WC_Order|WC_Customer $object
	 * @param array<string, array> $updates Fields per address type.
	 */
	private static function apply( $object, array $updates ): void {
		foreach ( $updates as $type => $fields ) {
			foreach ( self::WRITE_FIELDS as $field ) {
				$setter = "set_{$type}_{$field}";
				if ( is_callable( [ $object, $setter ] ) ) {
					$object->$setter( $fields[ $field ] );
				}
			}
		}
	}

	/**
	 * Read one address from a WC_Order or WC_Customer.
	 *
	 * @param WC_Order|WC_Customer $object
	 */
	private static function address_from_object( $object, string $type ): array {
		$out = [];
		foreach ( AddressPerfect_Validator::FIELDS as $field ) {
			$getter        = "get_{$type}_{$field}";
			$out[ $field ] = is_callable( [ $object, $getter ] ) ? (string) $object->$getter( 'edit' ) : '';
		}
		return $out;
	}

	/**
	 * Keep the session customer (pre-fills the checkout form) in line with the order.
	 */
	private static function update_session_customer( array $updates ): void {
		if ( $updates && function_exists( 'WC' ) && WC()->customer instanceof WC_Customer ) {
			self::apply( WC()->customer, $updates );
			WC()->customer->save();
		}
	}

	private static function rating_text( array $outcome, bool $parentheses = true ): string {
		if ( ! isset( $outcome['rating'] ) ) {
			return '';
		}
		$text = null === $outcome['rating_str']
			/* translators: %d: overall rating 0-100 */
			? sprintf( __( 'rating %d', 'addressperfect-woocommerce' ), $outcome['rating'] )
			/* translators: 1: overall rating 0-100, 2: street rating 0-100 */
			: sprintf( __( 'rating %1$d, street %2$d', 'addressperfect-woocommerce' ), $outcome['rating'], $outcome['rating_str'] );
		return $parentheses ? '(' . $text . ')' : $text;
	}

	private static function label( string $type ): string {
		return 'shipping' === $type
			? __( 'shipping address', 'addressperfect-woocommerce' )
			: __( 'billing address', 'addressperfect-woocommerce' );
	}

	/**
	 * Show the corrections on the order-received page (classic and block).
	 *
	 * @param int $order_id
	 */
	public static function show_corrections( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		foreach ( (array) $order->get_meta( self::META_CORRECTIONS ) as $message ) {
			echo '<div class="woocommerce-info addressperfect-correction">' . esc_html( $message ) . '</div>';
		}
	}

	// -------------------------------------------------------------------------
	// Classic checkout
	// -------------------------------------------------------------------------

	/**
	 * @param array    $data   Posted checkout data.
	 * @param WP_Error $errors Validation error collector.
	 */
	public static function validate_classic( array $data, WP_Error $errors ): void {
		self::$classic = null;
		if ( $errors->has_errors() ) {
			return; // Let the customer fix the basic field errors first.
		}

		$pick = static function ( string $prefix ) use ( $data ): array {
			$out = [];
			foreach ( AddressPerfect_Validator::FIELDS as $key ) {
				$out[ $key ] = (string) ( $data[ $prefix . '_' . $key ] ?? '' );
			}
			return $out;
		};

		$ships_elsewhere = ! empty( $data['ship_to_different_address'] )
			&& WC()->cart
			&& WC()->cart->needs_shipping_address();

		$result = self::resolve( $pick( 'billing' ), $pick( 'shipping' ), $ships_elsewhere );

		foreach ( $result['errors'] as $message ) {
			$errors->add( 'addressperfect_invalid_address', $message );
		}
		if ( $result['errors'] ) {
			return;
		}
		foreach ( $result['notices'] as $message ) {
			wc_add_notice( $message, 'notice' );
		}

		self::$classic = $result;
		self::update_session_customer( $result['updates'] );
	}

	/**
	 * Logged-in customers: WooCommerce saves the posted address to the account right after this.
	 *
	 * @param WC_Customer $customer
	 */
	public static function update_classic_customer( $customer ): void {
		if ( self::$classic ) {
			self::apply( $customer, self::$classic['updates'] );
		}
	}

	/**
	 * @param WC_Order $order Not saved yet.
	 */
	public static function update_classic_order( $order ): void {
		if ( ! self::$classic ) {
			return;
		}
		self::apply( $order, self::$classic['updates'] );
		if ( self::$classic['corrections'] ) {
			$order->update_meta_data( self::META_CORRECTIONS, self::$classic['corrections'] );
		}
	}

	/**
	 * @param WC_Order $order Saved order.
	 */
	public static function add_classic_notes( $order ): void {
		if ( ! self::$classic ) {
			return;
		}
		foreach ( self::$classic['notes'] as $note ) {
			$order->add_order_note( 'AddressPerfect: ' . $note );
		}
		self::$classic = null;
	}

	// -------------------------------------------------------------------------
	// Block checkout (Store API)
	// -------------------------------------------------------------------------

	/**
	 * The order already holds the addresses from the request. Changes made here
	 * are saved with the order and copied to the customer account by WooCommerce
	 * (OrderController::sync_customer_data_with_order) right after this hook.
	 *
	 * @param WC_Order        $order
	 * @param WP_REST_Request $request
	 * @throws RouteException When an address is rejected.
	 */
	public static function validate_store_api( $order, $request ): void {
		$result = self::resolve(
			self::address_from_object( $order, 'billing' ),
			self::address_from_object( $order, 'shipping' ),
			$order->needs_shipping_address()
		);

		if ( $result['errors'] ) {
			$message = implode( ' ', $result['errors'] );
			if ( class_exists( RouteException::class ) ) {
				throw new RouteException( 'addressperfect_invalid_address', esc_html( $message ), 400 );
			}
			throw new Exception( esc_html( $message ) );
		}

		self::apply( $order, $result['updates'] );
		self::update_session_customer( $result['updates'] );

		if ( $result['corrections'] ) {
			$order->update_meta_data( self::META_CORRECTIONS, $result['corrections'] );
		}
		foreach ( $result['notices'] as $message ) {
			wc_add_notice( $message, 'notice' );
		}
		foreach ( $result['notes'] as $note ) {
			$order->add_order_note( 'AddressPerfect: ' . $note );
		}
	}

	// -------------------------------------------------------------------------
	// My Account -> Edit address
	// -------------------------------------------------------------------------

	/**
	 * Runs before the customer is saved; an error notice cancels the save.
	 *
	 * @param int         $user_id
	 * @param string      $type     'billing' or 'shipping'.
	 * @param array       $address  Address fields.
	 * @param WC_Customer $customer Customer with the posted values, not saved yet.
	 */
	public static function validate_account_address( $user_id, $type, $address, $customer ): void {
		if ( ! in_array( $type, [ 'billing', 'shipping' ], true ) || wc_notice_count( 'error' ) > 0 ) {
			return;
		}

		$outcome = self::check( [ $type => self::address_from_object( $customer, $type ) ] );

		foreach ( $outcome['errors'] as $message ) {
			wc_add_notice( $message, 'error' );
		}
		if ( $outcome['errors'] ) {
			return;
		}
		foreach ( $outcome['notices'] as $message ) {
			wc_add_notice( $message, 'notice' );
		}

		self::apply( $customer, $outcome['updates'] );
		foreach ( $outcome['corrections'] as $message ) {
			wc_add_notice( $message, 'notice' );
		}
	}
}
