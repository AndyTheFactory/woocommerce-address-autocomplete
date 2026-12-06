<?php
defined( 'ABSPATH' ) || exit;

/**
 * Server-side address validation shared by the classic checkout and the
 * block checkout (Store API).
 *
 * Outcome per address:
 * - Flag 0 (not found)            -> error, the order is blocked.
 * - Flag 2 (found with corrections) -> notice with the corrected address.
 * - Flag 3 (street not found)     -> notice.
 * - Flag 1, API/network error, unknown response -> nothing (fail open).
 */
class AddressPerfect_Validator {

	/** Countries where the house number is usually written before the street. */
	const LEADING_HNR_COUNTRIES = [ 'FR', 'BE' ];

	/** Pattern for a house number token: "12", "12a", "12 b", "12-14", "1/3", "12bis". */
	const HNR = '\d+(?:\s?[a-zA-Z]|bis|ter|quater)?(?:\s?[\/-]\s?\d+[a-zA-Z]?)?';

	/**
	 * Validate one address.
	 *
	 * @param string $label    Translated label, e.g. "billing address".
	 * @param array  $address  Keys: country, address_1, address_2, postcode, city.
	 * @return array{type: string, message: string}|null Null when there is nothing to report.
	 */
	public static function check( string $label, array $address ): ?array {
		$country = strtoupper( (string) ( $address['country'] ?? '' ) );
		if ( ! AddressPerfect_Settings::is_active_for_country( $country ) ) {
			return null;
		}

		$zip  = trim( (string) ( $address['postcode'] ?? '' ) );
		$city = trim( (string) ( $address['city'] ?? '' ) );
		[ $street, $hnr ] = self::split_street(
			(string) ( $address['address_1'] ?? '' ),
			(string) ( $address['address_2'] ?? '' ),
			$country
		);

		if ( '' === $street && '' === $zip && '' === $city ) {
			return null;
		}

		$api    = new AddressPerfect_API( AddressPerfect_Settings::get_api_key(), $country );
		$result = $api->validate_address( $street, $hnr, $zip, $city );

		// Fail open: never block an order because the API is unavailable.
		if ( is_wp_error( $result ) || ! is_array( $result ) || ! isset( $result['Flag'] ) ) {
			return null;
		}

		switch ( (int) $result['Flag'] ) {
			case 0:
				return [
					'type'    => 'error',
					'message' => sprintf(
						/* translators: %s: "billing address" or "shipping address" */
						__( 'Your %s could not be verified. Please check the street, house number, postcode and city.', 'addressperfect-woocommerce' ),
						$label
					),
				];

			case 2:
				return [
					'type'    => 'notice',
					'message' => sprintf(
						/* translators: 1: "billing address" or "shipping address", 2: corrected address */
						__( 'We found a corrected version of your %1$s: %2$s. Please check that it is right.', 'addressperfect-woocommerce' ),
						$label,
						self::format( $result, $country, $hnr )
					),
				];

			case 3:
				return [
					'type'    => 'notice',
					'message' => sprintf(
						/* translators: 1: "billing address" or "shipping address", 2: postcode and city */
						__( 'The street in your %1$s was not found in %2$s. Please check that it is right.', 'addressperfect-woocommerce' ),
						$label,
						trim( ( $result['Zipcode'] ?? $zip ) . ' ' . ( $result['City'] ?? $city ) )
					),
				];
		}

		return null;
	}

	/**
	 * Split "Hauptstr. 12a" / "12 Rue de la Paix" into street and house number.
	 *
	 * The leading form is tried first for FR/BE, the trailing form first
	 * elsewhere. When address_1 has no number, address_2 is used as the house
	 * number only if it is nothing but a house number (not "Apt 3", "c/o ...").
	 *
	 * @return array{0: string, 1: string} [ street, hnr ]
	 */
	public static function split_street( string $address_1, string $address_2, string $country ): array {
		$address_1 = trim( preg_replace( '/\s+/u', ' ', $address_1 ) );
		$address_2 = trim( $address_2 );

		$trailing = '/^(.*\D)\s*,?\s+(' . self::HNR . ')$/u';
		$leading  = '/^(' . self::HNR . ')\s*,?\s+(\D.*)$/iu';

		$patterns = in_array( $country, self::LEADING_HNR_COUNTRIES, true )
			? [ 'leading' => $leading, 'trailing' => $trailing ]
			: [ 'trailing' => $trailing, 'leading' => $leading ];

		foreach ( $patterns as $kind => $pattern ) {
			if ( preg_match( $pattern, $address_1, $m ) ) {
				return 'leading' === $kind
					? [ trim( $m[2], " ,\t" ), trim( $m[1] ) ]
					: [ trim( $m[1], " ,\t" ), trim( $m[2] ) ];
			}
		}

		if ( '' !== $address_2 && preg_match( '/^' . self::HNR . '$/iu', $address_2 ) ) {
			return [ $address_1, $address_2 ];
		}

		return [ $address_1, '' ];
	}

	/**
	 * Format an AddressResponse for display in the customer's convention.
	 */
	private static function format( array $result, string $country, string $hnr ): string {
		$street = (string) ( $result['Street_Long'] ?? $result['Street'] ?? '' );
		$number = (string) ( $result['Hnr'] ?? $hnr );

		if ( '' !== $number ) {
			$street = in_array( $country, self::LEADING_HNR_COUNTRIES, true )
				? $number . ' ' . $street
				: $street . ' ' . $number;
		}

		return trim( $street . ', ' . trim( ( $result['Zipcode'] ?? '' ) . ' ' . ( $result['City'] ?? '' ) ), ', ' );
	}
}
