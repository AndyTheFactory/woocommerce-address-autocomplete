<?php
/**
 * Plugin Name: AddressPerfect mock API (tests only)
 * Description: Answers AddressPerfect RapidAPI requests locally with a canned response. Mounted only by test/docker-compose.test.yml.
 *
 * /validateaddress returns the response for "Bahnhofstr(asse) <hnr>, 8001 Zurich" (CH):
 * - street containing "Fantasie" -> Flag 0 (not found);
 * - "Bahnhofstrasse" + "Zürich"  -> Flag 1 (identical);
 * - anything else                -> Flag 2, corrected to "Bahnhofstrasse", "8001", "Zürich".
 * RatingOverall comes from the option addressperfect_mock_rating (default 96).
 * Every call is counted in the option addressperfect_mock_calls and logged to debug.log.
 */

defined( 'ABSPATH' ) || exit;

add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) || ! preg_match( '/^addressperfect-[a-z]+-streets\.p\.rapidapi\.com$/', $parts['host'] ) ) {
			return $pre;
		}
		if ( '/validateaddress' !== ( $parts['path'] ?? '' ) ) {
			return new WP_Error( 'addressperfect_mock', 'Mock: only /validateaddress is answered.' );
		}

		parse_str( $parts['query'] ?? '', $q );
		update_option( 'addressperfect_mock_calls', (int) get_option( 'addressperfect_mock_calls', 0 ) + 1, false );
		error_log( 'AddressPerfect mock: validateaddress ' . wp_json_encode( $q, JSON_UNESCAPED_UNICODE ) );

		$street = (string) ( $q['street'] ?? '' );
		$city   = (string) ( $q['city'] ?? '' );
		$flag   = false !== stripos( $street, 'Fantasie' ) ? 0
			: ( ( 'Bahnhofstrasse' === $street && 'Zürich' === $city ) ? 1 : 2 );

		$body = 0 === $flag
			? [ 'Flag' => 0, 'FlagText' => 'not found', 'RatingOverall' => 0 ]
			: [
				'Street'        => 'Bahnhofstrasse',
				'Street_Long'   => 'Bahnhofstrasse',
				'Hnr'           => (string) ( $q['hnr'] ?? '' ),
				'Zipcode'       => '8001',
				'City'          => 'Zürich',
				'Country'       => 'CH',
				'HnrValid'      => true,
				'Flag'          => $flag,
				'FlagText'      => 1 === $flag ? 'identical' : 'corrected',
				'RatingOverall' => 1 === $flag ? 100 : (int) get_option( 'addressperfect_mock_rating', 96 ),
				'RatingStr'     => 1 === $flag ? 100 : 90,
				'RatingZIP'     => 100,
				'RatingCity'    => 1 === $flag ? 100 : 95,
			];

		return [
			'headers'  => [ 'content-type' => 'application/json' ],
			'body'     => wp_json_encode( $body ),
			'response' => [ 'code' => 200, 'message' => 'OK' ],
			'cookies'  => [],
			'filename' => null,
		];
	},
	10,
	3
);
