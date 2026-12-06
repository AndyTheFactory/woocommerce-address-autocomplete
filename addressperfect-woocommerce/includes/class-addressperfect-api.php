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
	 * @param string $query At least 4 characters.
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

		$url = add_query_arg(
			array_map( 'rawurlencode', $params ),
			'https://' . $host . $path
		);

		$response = wp_remote_get(
			$url,
			[
				'timeout' => 10,
				'headers' => [
					'x-rapidapi-key'  => $this->api_key,
					'x-rapidapi-host' => $host,
					'Content-Type'    => 'application/json',
				],
			]
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );

		$decoded = json_decode( $body, true );

		if ( json_last_error() !== JSON_ERROR_NONE ) {
			return new WP_Error( 'addressperfect_json_error', __( 'AddressPerfect: invalid JSON response.', 'addressperfect-woocommerce' ) );
		}

		if ( $code >= 400 ) {
			$message = isset( $decoded['message'] ) ? $decoded['message'] : wp_remote_retrieve_response_message( $response );
			return new WP_Error( 'addressperfect_api_error', $message, [ 'status' => $code ] );
		}

		return $decoded;
	}
}
