<?php
defined( 'ABSPATH' ) || exit;

/**
 * Server-side address validation shared by the classic checkout, the block
 * checkout (Store API) and My Account -> Edit address.
 *
 * Outcome per address (see evaluate()):
 * - Flag 1 (identical)                          -> accept, store the API's spelling.
 * - Flag 2 (corrected), rating >= minimum       -> accept, store the corrected address.
 * - Flag 2 (corrected), rating below minimum    -> reject with "Did you mean ...?".
 * - Flag 0 (not found)                          -> reject.
 * - Flag 3 (street not found, postcode+city ok) -> notice, stored as entered.
 * - API/network error, unknown response         -> nothing, stored as entered (fail open).
 */
class AddressPerfect_Validator {

	/** Countries where the house number is usually written before the street (parsing). */
	const LEADING_HNR_COUNTRIES = [ 'FR', 'BE' ];

	/** Countries where a corrected address is written back as "21 Rue de Rivoli". */
	const LEADING_HNR_FORMAT_COUNTRIES = [ 'FR' ];

	/** Pattern for a house number token: "12", "12a", "12 b", "12-14", "1/3", "12bis". */
	const HNR = '\d+(?:\s?[a-zA-Z]|bis|ter|quater)?(?:\s?[\/-]\s?\d+[a-zA-Z]?)?';

	/** Address fields read and written by the validator. */
	const FIELDS = [ 'country', 'address_1', 'address_2', 'postcode', 'city' ];

	/** @var array<string, array> Outcomes of this request, so one address is sent to the API only once. */
	private static array $cache = [];

	/**
	 * Validate one address.
	 *
	 * @param array $address Keys: country, address_1, address_2, postcode, city.
	 * @return array{status: string, flag?: int, rating?: int, rating_str?: int|null, fields?: array, proposal?: string, zip_city?: string}
	 *   status is one of:
	 *   - 'skip'      nothing to do (country not enabled, empty address, API error);
	 *   - 'accept'    Flag 1 or Flag 2 above the minimum rating; `fields` holds the address to store;
	 *   - 'reject'    Flag 2 below the minimum rating; `proposal` holds the API's address;
	 *   - 'not_found' Flag 0;
	 *   - 'notice'    Flag 3; `zip_city` holds the postcode and city.
	 *   API outcomes also carry `rating` (RatingOverall) and `rating_str` (RatingStr).
	 */
	public static function evaluate( array $address ): array {
		$address = self::normalise( $address );
		$key     = md5( wp_json_encode( array_map( 'mb_strtolower', $address ) ) );

		if ( ! isset( self::$cache[ $key ] ) ) {
			self::$cache[ $key ] = self::evaluate_uncached( $address );
		}
		return self::$cache[ $key ];
	}

	private static function evaluate_uncached( array $address ): array {
		$skip    = [ 'status' => 'skip' ];
		$country = strtoupper( $address['country'] );
		if ( ! AddressPerfect_Settings::is_active_for_country( $country ) ) {
			return $skip;
		}

		$zip  = trim( $address['postcode'] );
		$city = trim( $address['city'] );
		[ $street, $hnr, $hnr_in ] = self::split_street( $address['address_1'], $address['address_2'], $country );

		if ( '' === $street && '' === $zip && '' === $city ) {
			return $skip;
		}

		$api    = new AddressPerfect_API( AddressPerfect_Settings::get_api_key(), $country );
		$result = $api->validate_address( $street, $hnr, $zip, $city );

		// Fail open: never block an order because the API is unavailable.
		if ( is_wp_error( $result ) || ! is_array( $result ) || ! isset( $result['Flag'] ) ) {
			return $skip;
		}

		$flag   = (int) $result['Flag'];
		$rating = [
			'rating'     => (int) ( $result['RatingOverall'] ?? 0 ),
			'rating_str' => isset( $result['RatingStr'] ) ? (int) $result['RatingStr'] : null,
		];
		switch ( $flag ) {
			case 0:
				return [ 'status' => 'not_found', 'flag' => 0 ];

			case 1:
			case 2:
				$fields = self::corrected_fields( $address, $result, $hnr, $hnr_in );
				if ( 2 === $flag && $rating['rating'] < AddressPerfect_Settings::get_min_rating() ) {
					return [ 'status' => 'reject', 'flag' => 2, 'proposal' => self::describe( $fields ) ] + $rating;
				}
				return [ 'status' => 'accept', 'flag' => $flag, 'fields' => $fields ] + $rating;

			case 3:
				return [
					'status'   => 'notice',
					'flag'     => 3,
					'zip_city' => trim( ( $result['Zipcode'] ?? $zip ) . ' ' . ( $result['City'] ?? $city ) ),
				] + $rating;
		}

		return $skip;
	}

	/**
	 * The address as the API spells it, in the customer's layout: the house
	 * number stays in address_2 if that is where the customer put it.
	 */
	private static function corrected_fields( array $address, array $result, string $hnr, string $hnr_in ): array {
		$street = trim( (string) ( ( $result['Street_Long'] ?? '' ) ?: ( $result['Street'] ?? '' ) ) );
		$number = trim( (string) ( ( $result['Hnr'] ?? '' ) ?: $hnr ) );
		$fields = $address;

		if ( '' !== $street ) {
			if ( 'address_2' === $hnr_in ) {
				$fields['address_1'] = $street;
				$fields['address_2'] = $number;
			} else {
				$fields['address_1'] = self::join_street( $street, $number, $address['country'] );
			}
		}

		$zip  = trim( (string) ( $result['Zipcode'] ?? '' ) );
		$city = trim( (string) ( $result['City'] ?? '' ) );
		if ( '' !== $zip ) {
			$fields['postcode'] = $zip;
		}
		if ( '' !== $city ) {
			$fields['city'] = $city;
		}

		return $fields;
	}

	/** "Bahnhofstrasse 21", or "21 Rue de Rivoli" in France. */
	public static function join_street( string $street, string $number, string $country ): string {
		if ( '' === $number ) {
			return $street;
		}
		return in_array( strtoupper( $country ), self::LEADING_HNR_FORMAT_COUNTRIES, true )
			? $number . ' ' . $street
			: $street . ' ' . $number;
	}

	/**
	 * One-line address for messages: "Bahnhofstrasse 21, 8001 Zürich".
	 */
	public static function describe( array $address ): string {
		$address = self::normalise( $address );
		$parts   = array_filter(
			[
				trim( $address['address_1'] . ' ' . $address['address_2'] ),
				trim( $address['postcode'] . ' ' . $address['city'] ),
			],
			'strlen'
		);
		return implode( ', ', $parts );
	}

	/**
	 * Whether two addresses are the same, ignoring case and surrounding whitespace.
	 */
	public static function same( ?array $a, ?array $b ): bool {
		if ( ! $a || ! $b ) {
			return false;
		}
		$a = array_map( 'mb_strtolower', self::normalise( $a ) );
		$b = array_map( 'mb_strtolower', self::normalise( $b ) );
		return $a === $b;
	}

	/**
	 * Keep only the validator's fields, as trimmed strings.
	 */
	public static function normalise( array $address ): array {
		$out = [];
		foreach ( self::FIELDS as $field ) {
			$out[ $field ] = trim( (string) ( $address[ $field ] ?? '' ) );
		}
		return $out;
	}

	/**
	 * Split "Hauptstr. 12a" / "12 Rue de la Paix" into street and house number.
	 *
	 * The leading form is tried first for FR/BE, the trailing form first
	 * elsewhere. When address_1 has no number, address_2 is used as the house
	 * number only if it is nothing but a house number (not "Apt 3", "c/o ...").
	 *
	 * @return array{0: string, 1: string, 2: string} [ street, hnr, field the hnr came from ('address_1', 'address_2' or '') ]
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
					? [ trim( $m[2], " ,\t" ), trim( $m[1] ), 'address_1' ]
					: [ trim( $m[1], " ,\t" ), trim( $m[2] ), 'address_1' ];
			}
		}

		if ( '' !== $address_2 && preg_match( '/^' . self::HNR . '$/iu', $address_2 ) ) {
			return [ $address_1, $address_2, 'address_2' ];
		}

		return [ $address_1, '', '' ];
	}
}
