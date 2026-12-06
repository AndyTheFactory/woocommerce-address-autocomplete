/**
 * AddressPerfect WooCommerce – frontend autocomplete
 *
 * Works with the WooCommerce default checkout form selectors.
 * All API calls are proxied through wp-admin/admin-ajax.php so the RapidAPI
 * key is never exposed to the browser.
 */
/* global addressPerfectConfig, jQuery */
( function ( $ ) {
	'use strict';

	/** Minimum number of characters before a request fires */
	const MIN_LENGTH = addressPerfectConfig.minQueryLength || 2;

	/** Debounce delay in milliseconds */
	const DEBOUNCE_MS = 300;

	/** Currently-selected country for the billing/shipping form */
	let billingCountry  = '';
	let shippingCountry = '';

	// -------------------------------------------------------------------------
	// Utility helpers
	// -------------------------------------------------------------------------

	/**
	 * Simple debounce factory.
	 * @param {Function} fn
	 * @param {number}   delay
	 * @returns {Function}
	 */
	function debounce( fn, delay ) {
		let timer;
		return function ( ...args ) {
			clearTimeout( timer );
			timer = setTimeout( () => fn.apply( this, args ), delay );
		};
	}

	/**
	 * Return true when the given country code is in the enabled list.
	 * @param {string} code
	 * @returns {boolean}
	 */
	function isEnabled( code ) {
		return (
			code &&
			Array.isArray( addressPerfectConfig.enabledCountries ) &&
			addressPerfectConfig.enabledCountries.indexOf( code.toUpperCase() ) !== -1
		);
	}

	/**
	 * POST to the AJAX proxy and return a Promise resolving to the data array.
	 * @param {string} action
	 * @param {Object} params
	 * @returns {Promise<Array>}
	 */
	function apiRequest( action, params ) {
		return $.ajax( {
			url:    addressPerfectConfig.ajaxUrl,
			method: 'GET',
			data:   Object.assign( {}, params, {
				action: action,
				nonce:  addressPerfectConfig.nonce,
			} ),
		} ).then( function ( response ) {
			if ( response && response.success ) {
				return response.data;
			}
			return [];
		} ).catch( function () {
			return [];
		} );
	}

	// -------------------------------------------------------------------------
	// Dropdown widget
	// -------------------------------------------------------------------------

	/**
	 * Show a dropdown list below the given input.
	 * @param {jQuery} $input
	 * @param {string[]} items
	 * @param {Function} onSelect  Called with the selected string value.
	 */
	function showDropdown( $input, items, onSelect ) {
		removeDropdown( $input );

		if ( ! items || ! items.length ) {
			return;
		}

		const $list = $( '<ul class="addressperfect-dropdown"></ul>' );

		items.forEach( function ( item ) {
			const label = typeof item === 'object' ? formatAddressItem( item ) : String( item );
			$( '<li>' )
				.text( label )
				.data( 'value', item )
				.on( 'mousedown', function ( e ) {
					e.preventDefault(); // keep focus on input
					onSelect( item );
					removeDropdown( $input );
				} )
				.appendTo( $list );
		} );

		$input
			.attr( 'autocomplete', 'off' )
			.after( $list );
	}

	function removeDropdown( $input ) {
		$input.next( '.addressperfect-dropdown' ).remove();
	}

	/**
	 * Format a full AddressResponse object into a human-readable string.
	 * @param {Object} item
	 * @returns {string}
	 */
	function formatAddressItem( item ) {
		const parts = [];
		if ( item.Street )  parts.push( item.Street );
		if ( item.Hnr )     parts.push( item.Hnr );
		if ( item.Zipcode ) parts.push( item.Zipcode );
		if ( item.City )    parts.push( item.City );
		return parts.join( ', ' );
	}

	// -------------------------------------------------------------------------
	// Per-field autocomplete bindings
	// -------------------------------------------------------------------------

	/**
	 * Attach ZIP autocomplete to a postcode field.
	 * @param {jQuery} $zip
	 * @param {Function} getCountry
	 * @param {Function} getCity
	 * @param {Function} setCity
	 */
	function bindZipField( $zip, getCountry, getCity, setCity ) {
		$zip.on(
			'input',
			debounce( function () {
				const country = getCountry();
				if ( ! isEnabled( country ) ) return;
				const val = $zip.val().trim();
				if ( val.length < MIN_LENGTH ) { removeDropdown( $zip ); return; }

				apiRequest( 'addressperfect_zip_list', {
					country: country,
					zip:     val,
					city:    getCity(),
				} ).then( function ( items ) {
					showDropdown( $zip, items, function ( selected ) {
						$zip.val( selected ).trigger( 'change' );
					} );
				} );
			}, DEBOUNCE_MS )
		).on( 'blur', function () { setTimeout( () => removeDropdown( $zip ), 200 ); } );
	}

	/**
	 * Attach city autocomplete.
	 * @param {jQuery} $city
	 * @param {Function} getCountry
	 * @param {Function} getZip
	 */
	function bindCityField( $city, getCountry, getZip ) {
		$city.on(
			'input',
			debounce( function () {
				const country = getCountry();
				if ( ! isEnabled( country ) ) return;
				const val = $city.val().trim();
				if ( val.length < MIN_LENGTH ) { removeDropdown( $city ); return; }

				apiRequest( 'addressperfect_city_list', {
					country: country,
					city:    val,
					zip:     getZip(),
				} ).then( function ( items ) {
					showDropdown( $city, items, function ( selected ) {
						$city.val( selected ).trigger( 'change' );
					} );
				} );
			}, DEBOUNCE_MS )
		).on( 'blur', function () { setTimeout( () => removeDropdown( $city ), 200 ); } );
	}

	/**
	 * Attach street autocomplete.
	 * @param {jQuery} $street
	 * @param {Function} getCountry
	 * @param {Function} getZip
	 * @param {Function} getCity
	 */
	function bindStreetField( $street, getCountry, getZip, getCity ) {
		$street.on(
			'input',
			debounce( function () {
				const country = getCountry();
				if ( ! isEnabled( country ) ) return;
				const val = $street.val().trim();
				if ( val.length < MIN_LENGTH ) { removeDropdown( $street ); return; }

				apiRequest( 'addressperfect_street_list', {
					country: country,
					street:  val,
					zip:     getZip(),
					city:    getCity(),
				} ).then( function ( items ) {
					showDropdown( $street, items, function ( selected ) {
						$street.val( selected ).trigger( 'change' );
					} );
				} );
			}, DEBOUNCE_MS )
		).on( 'blur', function () { setTimeout( () => removeDropdown( $street ), 200 ); } );
	}

	// -------------------------------------------------------------------------
	// Checkout page wiring
	// -------------------------------------------------------------------------

	function bindCheckout() {
		// ------ BILLING ------
		const $billingCountrySelect = $( '#billing_country' );
		const $billingZip    = $( '#billing_postcode' );
		const $billingCity   = $( '#billing_city' );
		const $billingStreet = $( '#billing_address_1' );

		billingCountry = $billingCountrySelect.val() || '';

		$billingCountrySelect.on( 'change', function () {
			billingCountry = $( this ).val() || '';
		} );

		if ( $billingZip.length ) {
			bindZipField(
				$billingZip,
				() => billingCountry,
				() => $billingCity.val(),
				( v ) => $billingCity.val( v )
			);
		}
		if ( $billingCity.length ) {
			bindCityField( $billingCity, () => billingCountry, () => $billingZip.val() );
		}
		if ( $billingStreet.length ) {
			bindStreetField(
				$billingStreet,
				() => billingCountry,
				() => $billingZip.val(),
				() => $billingCity.val()
			);
		}

		// ------ SHIPPING ------
		const $shippingCountrySelect = $( '#shipping_country' );
		const $shippingZip    = $( '#shipping_postcode' );
		const $shippingCity   = $( '#shipping_city' );
		const $shippingStreet = $( '#shipping_address_1' );

		shippingCountry = $shippingCountrySelect.val() || '';

		$shippingCountrySelect.on( 'change', function () {
			shippingCountry = $( this ).val() || '';
		} );

		if ( $shippingZip.length ) {
			bindZipField(
				$shippingZip,
				() => shippingCountry,
				() => $shippingCity.val(),
				( v ) => $shippingCity.val( v )
			);
		}
		if ( $shippingCity.length ) {
			bindCityField( $shippingCity, () => shippingCountry, () => $shippingZip.val() );
		}
		if ( $shippingStreet.length ) {
			bindStreetField(
				$shippingStreet,
				() => shippingCountry,
				() => $shippingZip.val(),
				() => $shippingCity.val()
			);
		}
	}

	// -------------------------------------------------------------------------
	// Registration / My Account page wiring
	// -------------------------------------------------------------------------

	function bindRegistration() {
		// WooCommerce My Account registration does not have address fields by
		// default; address fields appear in the "Edit Address" sub-page.
		// We reuse the same selectors WooCommerce generates for that form.
		const $countrySelect = $( '#billing_country, #shipping_country' ).first();
		const $zip    = $( '#billing_postcode, #shipping_postcode' ).first();
		const $city   = $( '#billing_city, #shipping_city' ).first();
		const $street = $( '#billing_address_1, #shipping_address_1' ).first();

		let country = $countrySelect.val() || '';

		$countrySelect.on( 'change', function () {
			country = $( this ).val() || '';
		} );

		if ( $zip.length ) {
			bindZipField( $zip, () => country, () => $city.val(), ( v ) => $city.val( v ) );
		}
		if ( $city.length ) {
			bindCityField( $city, () => country, () => $zip.val() );
		}
		if ( $street.length ) {
			bindStreetField( $street, () => country, () => $zip.val(), () => $city.val() );
		}
	}

	// -------------------------------------------------------------------------
	// Boot
	// -------------------------------------------------------------------------

	$( function () {
		if ( $( 'form.woocommerce-checkout' ).length ) {
			bindCheckout();

			// Re-bind after WooCommerce refreshes the checkout (e.g. after applying
			// a coupon or changing shipping method).
			$( document.body ).on( 'updated_checkout', bindCheckout );
		}

		if ( $( '.woocommerce-address-fields' ).length || $( '.woocommerce-edit-account' ).length ) {
			bindRegistration();
		}
	} );

} )( jQuery );
