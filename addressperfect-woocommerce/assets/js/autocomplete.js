/**
 * AddressPerfect WooCommerce – frontend autocomplete.
 *
 * One script for the classic checkout (#billing_postcode), the block checkout
 * (#billing-postcode, rendered by React) and My Account -> Edit Address.
 *
 * - Listeners are delegated on `document` and bound once, so fields that
 *   WooCommerce or React re-render keep working without re-binding.
 * - Values are written through the native value setter plus input/change
 *   events, which both React (block checkout) and jQuery (classic checkout)
 *   observe.
 * - All API calls go through admin-ajax.php; the RapidAPI key stays on the
 *   server.
 */
/* global addressPerfectConfig */
( function () {
	'use strict';

	const config = window.addressPerfectConfig || {};
	const MIN_LENGTH = config.minQueryLength || 2;
	const AUTOCOMPLETE_MIN_LENGTH = 3;
	const DEBOUNCE_MS = 300;
	const LEADING_HNR_COUNTRIES = [ 'FR', 'BE' ];
	const HNR = '\\d+(?:\\s?[a-zA-Z]|bis|ter|quater)?(?:\\s?[\\/-]\\s?\\d+[a-zA-Z]?)?';

	/** Matches billing_postcode, shipping-address_1, ... → [ , type, sep, field ] */
	const FIELD_ID = /^(billing|shipping)([_-])(postcode|city|address_1)$/;

	// -------------------------------------------------------------------------
	// Field helpers
	// -------------------------------------------------------------------------

	function fieldInfo( el ) {
		if ( ! el || el.tagName !== 'INPUT' || ! el.id ) {
			return null;
		}
		const m = FIELD_ID.exec( el.id );
		return m ? { type: m[ 1 ], sep: m[ 2 ], field: m[ 3 ] } : null;
	}

	function sibling( info, name ) {
		return document.getElementById( info.type + info.sep + name );
	}

	function siblingValue( info, name ) {
		const el = sibling( info, name );
		return el ? el.value.trim() : '';
	}

	/** Country of the address group: block store first, then the DOM field. */
	function countryFor( info ) {
		try {
			const store = window.wp && window.wp.data && window.wp.data.select( 'wc/store/cart' );
			if ( store && info.sep === '-' ) {
				const data = store.getCustomerData();
				const address = data && data[ info.type + 'Address' ];
				if ( address && address.country ) {
					return address.country.toUpperCase();
				}
			}
		} catch ( e ) {
			// Store not registered on this page: fall through to the DOM.
		}
		const el = sibling( info, 'country' );
		const value = el ? String( el.value || '' ).trim().toUpperCase() : '';
		return /^[A-Z]{2}$/.test( value ) ? value : '';
	}

	function isEnabled( country ) {
		return !! country && ( config.enabledCountries || [] ).indexOf( country ) !== -1;
	}

	/** Write a value so that React and jQuery listeners both see the change. */
	function setValue( el, value ) {
		if ( ! el || el.value === value ) {
			return;
		}
		const setter = Object.getOwnPropertyDescriptor( window.HTMLInputElement.prototype, 'value' ).set;
		setter.call( el, value );
		el.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		el.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	}

	/** Split "Hauptstr. 12" / "12 rue de la Paix" into street + house number. */
	function splitStreet( value, country ) {
		const v = value.trim().replace( /\s+/g, ' ' );
		const trailing = new RegExp( '^(.*\\D)\\s*,?\\s+(' + HNR + ')$' );
		const leading = new RegExp( '^(' + HNR + ')\\s*,?\\s+(\\D.*)$', 'i' );
		const leadingFirst = LEADING_HNR_COUNTRIES.indexOf( country ) !== -1;
		const order = leadingFirst ? [ 'leading', 'trailing' ] : [ 'trailing', 'leading' ];

		for ( const kind of order ) {
			const m = ( kind === 'leading' ? leading : trailing ).exec( v );
			if ( m ) {
				return kind === 'leading'
					? { street: m[ 2 ], hnr: m[ 1 ], leading: true }
					: { street: m[ 1 ], hnr: m[ 2 ], leading: false };
			}
		}
		return { street: v, hnr: '', leading: leadingFirst };
	}

	function joinStreet( street, hnr, leading ) {
		if ( ! hnr ) {
			return street;
		}
		return leading ? hnr + ' ' + street : street + ' ' + hnr;
	}

	// -------------------------------------------------------------------------
	// AJAX
	// -------------------------------------------------------------------------

	const controllers = new WeakMap();

	/**
	 * GET the AJAX proxy. Aborts the previous request for the same input so a
	 * slow, stale response never overwrites a newer one.
	 */
	function apiRequest( input, action, params ) {
		const previous = controllers.get( input );
		if ( previous ) {
			previous.abort();
		}
		const controller = new AbortController();
		controllers.set( input, controller );

		const query = new URLSearchParams( { action: action, nonce: config.nonce } );
		Object.keys( params ).forEach( function ( key ) {
			if ( params[ key ] ) {
				query.set( key, params[ key ] );
			}
		} );

		return fetch( config.ajaxUrl + '?' + query.toString(), {
			credentials: 'same-origin',
			signal: controller.signal,
		} )
			.then( function ( response ) {
				return response.ok ? response.json() : null;
			} )
			.then( function ( body ) {
				return body && body.success && Array.isArray( body.data ) ? body.data : [];
			} )
			.catch( function ( err ) {
				return err && err.name === 'AbortError' ? null : [];
			} );
	}

	// -------------------------------------------------------------------------
	// Dropdown (one open at a time, attached to <body> so React never sees it)
	// -------------------------------------------------------------------------

	const LIST_ID = 'addressperfect-listbox';
	let open = null; // { input, list, items, onSelect, active }

	function closeDropdown() {
		if ( ! open ) {
			return;
		}
		open.list.remove();
		open.input.setAttribute( 'aria-expanded', 'false' );
		open.input.removeAttribute( 'aria-activedescendant' );
		open.input.removeAttribute( 'aria-controls' );
		open = null;
	}

	function position( input, list ) {
		const rect = input.getBoundingClientRect();
		list.style.top = rect.bottom + window.scrollY + 'px';
		list.style.left = rect.left + window.scrollX + 'px';
		list.style.width = rect.width + 'px';
	}

	/**
	 * @param {HTMLInputElement} input
	 * @param {Array<{label: string, value: *}>} items
	 * @param {Function} onSelect called with the chosen item's value
	 */
	function showDropdown( input, items, onSelect ) {
		closeDropdown();
		if ( ! items.length || document.activeElement !== input ) {
			return;
		}

		const list = document.createElement( 'ul' );
		list.id = LIST_ID;
		list.className = 'addressperfect-dropdown';
		list.setAttribute( 'role', 'listbox' );
		list.setAttribute( 'aria-label', ( config.i18n && config.i18n.suggestions ) || 'Suggestions' );

		items.forEach( function ( item, index ) {
			const li = document.createElement( 'li' );
			li.id = LIST_ID + '-' + index;
			li.setAttribute( 'role', 'option' );
			li.setAttribute( 'aria-selected', 'false' );
			li.textContent = item.label;
			li.addEventListener( 'mousedown', function ( e ) {
				e.preventDefault(); // keep focus on the input
				choose( index );
			} );
			list.appendChild( li );
		} );

		// Keep focus in the input when the scrollbar is dragged.
		list.addEventListener( 'mousedown', function ( e ) {
			e.preventDefault();
		} );

		document.body.appendChild( list );
		position( input, list );

		input.setAttribute( 'aria-expanded', 'true' );
		input.setAttribute( 'aria-controls', LIST_ID );
		open = { input: input, list: list, items: items, onSelect: onSelect, active: -1 };
	}

	function setActive( index ) {
		const options = open.list.children;
		if ( open.active >= 0 && options[ open.active ] ) {
			options[ open.active ].setAttribute( 'aria-selected', 'false' );
			options[ open.active ].classList.remove( 'is-active' );
		}
		open.active = index;
		if ( index < 0 ) {
			open.input.removeAttribute( 'aria-activedescendant' );
			return;
		}
		const li = options[ index ];
		li.setAttribute( 'aria-selected', 'true' );
		li.classList.add( 'is-active' );
		li.scrollIntoView( { block: 'nearest' } );
		open.input.setAttribute( 'aria-activedescendant', li.id );
	}

	function choose( index ) {
		const current = open;
		closeDropdown();
		current.onSelect( current.items[ index ].value );
	}

	// -------------------------------------------------------------------------
	// Per-field behaviour
	// -------------------------------------------------------------------------

	function onPostcode( input, info, country, value ) {
		apiRequest( input, 'addressperfect_zip_list', {
			country: country,
			zip: value,
			city: siblingValue( info, 'city' ),
		} ).then( function ( zips ) {
			if ( zips === null ) {
				return;
			}
			showDropdown( input, zips.map( toItem ), function ( zip ) {
				setValue( input, zip );
				fillCityForZip( info, country, zip );
			} );
		} );
	}

	/** Picking a ZIP fills the city when the ZIP belongs to exactly one city. */
	function fillCityForZip( info, country, zip ) {
		const city = sibling( info, 'city' );
		if ( ! city ) {
			return;
		}
		apiRequest( city, 'addressperfect_city_list', { country: country, zip: zip } ).then( function ( cities ) {
			if ( cities && cities.length === 1 ) {
				setValue( city, cities[ 0 ] );
			}
		} );
	}

	function onCity( input, info, country, value ) {
		apiRequest( input, 'addressperfect_city_list', {
			country: country,
			city: value,
			zip: siblingValue( info, 'postcode' ),
		} ).then( function ( cities ) {
			if ( cities === null ) {
				return;
			}
			showDropdown( input, cities.map( toItem ), function ( city ) {
				setValue( input, city );
			} );
		} );
	}

	/**
	 * Street field: with postcode or city known, suggest street names in that
	 * place; otherwise run the full-address autocomplete and fill
	 * street, postcode and city from the chosen address.
	 */
	function onStreet( input, info, country, value ) {
		const parts = splitStreet( value, country );
		const zip = siblingValue( info, 'postcode' );
		const city = siblingValue( info, 'city' );

		if ( parts.street.length < MIN_LENGTH ) {
			closeDropdown();
			return;
		}

		if ( zip || city ) {
			apiRequest( input, 'addressperfect_street_list', {
				country: country,
				street: parts.street,
				zip: zip,
				city: city,
			} ).then( function ( streets ) {
				if ( streets === null ) {
					return;
				}
				showDropdown( input, streets.map( toItem ), function ( street ) {
					setValue( input, joinStreet( street, parts.hnr, parts.leading ) );
				} );
			} );
			return;
		}

		if ( parts.street.length < AUTOCOMPLETE_MIN_LENGTH ) {
			closeDropdown();
			return;
		}

		apiRequest( input, 'addressperfect_autocomplete', { country: country, query: parts.street } ).then( function ( addresses ) {
			if ( addresses === null ) {
				return;
			}
			const items = addresses
				.filter( function ( a ) {
					return a && ( a.Street || a.Street_Long );
				} )
				.map( function ( a ) {
					const street = a.Street_Long || a.Street;
					return {
						label: street + ', ' + [ a.Zipcode, a.City ].filter( Boolean ).join( ' ' ),
						value: { street: street, zip: a.Zipcode || '', city: a.City || '' },
					};
				} );
			showDropdown( input, items, function ( a ) {
				setValue( input, joinStreet( a.street, parts.hnr, parts.leading ) );
				setValue( sibling( info, 'postcode' ), a.zip );
				setValue( sibling( info, 'city' ), a.city );
				input.focus();
			} );
		} );
	}

	function toItem( value ) {
		return { label: String( value ), value: String( value ) };
	}

	const HANDLERS = { postcode: onPostcode, city: onCity, address_1: onStreet };

	// -------------------------------------------------------------------------
	// Delegated listeners (bound once)
	// -------------------------------------------------------------------------

	const timers = new WeakMap();

	document.addEventListener( 'focusin', function ( e ) {
		const info = fieldInfo( e.target );
		if ( ! info ) {
			return;
		}
		e.target.setAttribute( 'role', 'combobox' );
		e.target.setAttribute( 'aria-autocomplete', 'list' );
		e.target.setAttribute( 'aria-expanded', 'false' );
	} );

	document.addEventListener( 'input', function ( e ) {
		const input = e.target;
		const info = fieldInfo( input );
		// Ignore the synthetic events setValue() dispatches.
		if ( ! info || ! e.isTrusted ) {
			return;
		}

		clearTimeout( timers.get( input ) );
		timers.set(
			input,
			setTimeout( function () {
				const country = countryFor( info );
				const value = input.value.trim();
				if ( ! isEnabled( country ) || value.length < MIN_LENGTH ) {
					closeDropdown();
					return;
				}
				HANDLERS[ info.field ]( input, info, country, value );
			}, DEBOUNCE_MS )
		);
	} );

	document.addEventListener( 'keydown', function ( e ) {
		if ( ! open || e.target !== open.input ) {
			return;
		}
		const count = open.items.length;
		switch ( e.key ) {
			case 'ArrowDown':
				e.preventDefault();
				setActive( ( open.active + 1 ) % count );
				break;
			case 'ArrowUp':
				e.preventDefault();
				setActive( open.active <= 0 ? count - 1 : open.active - 1 );
				break;
			case 'Enter':
				if ( open.active >= 0 ) {
					e.preventDefault(); // pick the suggestion, don't submit the form
					choose( open.active );
				}
				break;
			case 'Escape':
				e.preventDefault();
				closeDropdown();
				break;
			case 'Tab':
				closeDropdown();
				break;
		}
	} );

	document.addEventListener( 'focusout', function ( e ) {
		if ( open && e.target === open.input ) {
			closeDropdown();
		}
	} );

	window.addEventListener( 'resize', function () {
		if ( open ) {
			position( open.input, open.list );
		}
	} );
} )();
