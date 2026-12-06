<?php
defined( 'ABSPATH' ) || exit;

/**
 * AddressPerfect API client.
 *
 * Handles all HTTP communication with the AddressPerfect RapidAPI services.
 * Each country maps to a distinct RapidAPI host; all endpoints are identical.
 */
class AddressPerfect_API {

	/**
	 * Map of ISO 3166-1 alpha-2 country codes to RapidAPI host names.
	 */
	const COUNTRY_HOSTS = [
		'DE' => 'addressperfect-german-streets.p.rapidapi.com',
		'SK' => 'addressperfect-slovak-streets.p.rapidapi.com',
		'NL' => 'addressperfect-dutch-streets.p.rapidapi.com',
		'FR' => 'addressperfect-france-streets.p.rapidapi.com',
		'CZ' => 'addressperfect-czech-streets.p.rapidapi.com',
		'CH' => 'addressperfect-swiss-streets.p.rapidapi.com',
		'BE' => 'addressperfect-belgium-streets.p.rapidapi.com',
		'AT' => 'addressperfect-austrian-streets.p.rapidapi.com',
	];

	/** @var string */
	private string $api_key;

	/** @var string */
	private string $country_code;

	/**
	 * @param string $api_key      RapidAPI key.
	 * @param string $country_code ISO country code (e.g. 'DE').
	 */
	public function __construct( string $api_key, string $country_code ) {
		$this->api_key      = $api_key;
		$this->country_code = strtoupper( $country_code );
	}

	// -------------------------------------------------------------------------
	// Public API methods
	// -------------------------------------------------------------------------

	/**
	 * Full-text address autocomplete.
	 *
	 * @param string $query At least 2 characters.
	 * @return array|WP_Error
	 */
	public function autocomplete( string $query ) {
		return $this->get( '/autocomplete', [ 'query' => $query ] );
	}

	/**
	 * Get a list of ZIP codes matching a prefix.
	 *
	 * @param string      $zip  ZIP prefix (≥ 2 chars, or ≥ 1 if city provided).
	 * @param string|null $city Optional full city name.
	 * @return array|WP_Error
	 */
	public function get_zip_list( string $zip, ?string $city = null ) {
		$params = [ 'zip' => $zip ];
		if ( null !== $city && '' !== $city ) {
			$params['city'] = $city;
		}
		return $this->get( '/getziplist', $params );
	}

	/**
	 * Get a list of cities matching a prefix.
	 *
	 * @param string      $city City prefix (≥ 2 chars, or any length if zip provided).
	 * @param string|null $zip  Optional complete ZIP code.
	 * @return array|WP_Error
	 */
	public function get_city_list( string $city, ?string $zip = null ) {
		$params = [ 'city' => $city ];
		if ( null !== $zip && '' !== $zip ) {
			$params['zip'] = $zip;
		}
		return $this->get( '/getcitylist', $params );
	}

	/**
	 * Get a list of street names matching a prefix.
	 *
	 * @param string      $street Street prefix (≥ 2 chars).
	 * @param string|null $zip    Optional ZIP code.
	 * @param string|null $city   Optional city name.
	 * @return array|WP_Error
	 */
	public function get_street_list( string $street, ?string $zip = null, ?string $city = null ) {
		$params = [ 'street' => $street ];
		if ( null !== $zip && '' !== $zip ) {
			$params['zip'] = $zip;
		}
		if ( null !== $city && '' !== $city ) {
			$params['city'] = $city;
		}
		return $this->get( '/getstreetlist', $params );
	}

	/**
	 * Validate and correct a full address.
	 *
	 * @param string|null $street Street name.
	 * @param string|null $hnr    House number.
	 * @param string|null $zip    ZIP code.
	 * @param string|null $city   City name.
	 * @return array|WP_Error
	 */
	public function validate_address(
		?string $street = null,
		?string $hnr    = null,
		?string $zip    = null,
		?string $city   = null
	) {
		$params = array_filter(
			[
				'street' => $street,
				'hnr'    => $hnr,
				'zip'    => $zip,
				'city'   => $city,
			],
			static fn( $v ) => null !== $v && '' !== $v
		);
		return $this->get( '/validateaddress', $params );
	}

	// -------------------------------------------------------------------------
	// Internal helpers
	// -------------------------------------------------------------------------

	/**
	 * Return the RapidAPI host for the current country, or WP_Error if unknown.
	 *
	 * @return string|WP_Error
	 */
	private function get_host() {
		if ( ! isset( self::COUNTRY_HOSTS[ $this->country_code ] ) ) {
			return new WP_Error(
				'addressperfect_unsupported_country',
				sprintf(
					/* translators: %s: country code */
					__( 'AddressPerfect: unsupported country code "%s".', 'addressperfect-woocommerce' ),
					$this->country_code
				)
			);
		}
		return self::COUNTRY_HOSTS[ $this->country_code ];
	}

	/**
	 * Perform a GET request to the given path with query parameters.
	 *
	 * @param string $path   API path, e.g. '/autocomplete'.
	 * @param array  $params Query parameters.
	 * @return array|WP_Error Decoded JSON response or WP_Error on failure.
	 */
	private function get( string $path, array $params = [] ) {
		$host = $this->get_host();
		if ( is_wp_error( $host ) ) {
			return $host;
		}

		// Encode exactly once (RFC 3986): add_query_arg() on pre-encoded values
		// would double-encode non-ASCII input such as "Straße".
		$url = 'https://' . $host . $path;
		if ( $params ) {
			$url .= '?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
		}

		$response = wp_remote_get(
			$url,
			[
				'timeout' => 10,
				'headers' => [
					'x-rapidapi-key'  => $this->api_key,
					'x-rapidapi-host' => $host,
					'Accept'          => 'application/json',
				],
			]
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code    = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$is_json = JSON_ERROR_NONE === json_last_error();

		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error(
				'addressperfect_api_error',
				self::error_message( $code, $is_json ? $decoded : null, (string) wp_remote_retrieve_response_message( $response ) ),
				[ 'status' => $code ]
			);
		}

		if ( ! $is_json || ! is_array( $decoded ) ) {
			return new WP_Error( 'addressperfect_invalid_response', __( 'AddressPerfect: invalid response from the API.', 'addressperfect-woocommerce' ), [ 'status' => $code ] );
		}

		return $decoded;
	}

	/**
	 * Normalise the API's error shapes into one message:
	 * {"detail": "..."}, {"detail": [{"msg": "..."}]} (422),
	 * {"code", "message", "description"} (503), or a non-JSON body.
	 *
	 * @param int        $code    HTTP status.
	 * @param mixed      $body    Decoded JSON body, or null when not JSON.
	 * @param string     $reason  HTTP reason phrase.
	 * @return string
	 */
	private static function error_message( int $code, $body, string $reason ): string {
		$message = '';

		if ( is_array( $body ) ) {
			if ( isset( $body['detail'] ) && is_string( $body['detail'] ) ) {
				$message = $body['detail'];
			} elseif ( isset( $body['detail'] ) && is_array( $body['detail'] ) ) {
				$parts = [];
				foreach ( $body['detail'] as $item ) {
					if ( is_array( $item ) && isset( $item['msg'] ) && is_string( $item['msg'] ) ) {
						$parts[] = $item['msg'];
					} elseif ( is_string( $item ) ) {
						$parts[] = $item;
					}
				}
				$message = implode( '; ', $parts );
			} elseif ( isset( $body['message'] ) && is_string( $body['message'] ) ) {
				$message = $body['message'];
				if ( ! empty( $body['description'] ) && is_string( $body['description'] ) ) {
					$message .= ': ' . $body['description'];
				}
			}
		}

		if ( '' === $message ) {
			$message = '' !== $reason ? $reason : __( 'Unknown error', 'addressperfect-woocommerce' );
		}

		/* translators: 1: HTTP status code, 2: error message */
		return sprintf( __( 'AddressPerfect API error (HTTP %1$d): %2$s', 'addressperfect-woocommerce' ), $code, $message );
	}
}
