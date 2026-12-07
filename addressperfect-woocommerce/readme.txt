=== AddressPerfect for WooCommerce ===
Contributors:       addressperfect
Tags:               woocommerce, address autocomplete, postal code, address validation, checkout
Requires at least:  6.5
Tested up to:       7.1
Requires PHP:       7.4
Requires Plugins:   woocommerce
WC requires at least: 8.3
WC tested up to:    11.3
Stable tag:         1.0.0
License:            MIT
License URI:        https://opensource.org/licenses/MIT

Address autocomplete and validation for the WooCommerce checkout (classic and block) using the AddressPerfect RapidAPI services.

== Description ==

AddressPerfect for WooCommerce integrates the [AddressPerfect RapidAPI](https://rapidapi.com) address services into your WooCommerce store.

**Features**

* Works with both the **block checkout** (the default since WooCommerce 8.3) and the classic `[woocommerce_checkout]` shortcode checkout.
* Live suggestions for the postcode, city and street fields on the checkout and on My Account → Addresses → Edit.
  * Picking a postcode fills the city when the postcode belongs to exactly one city.
  * Typing a street before postcode and city searches full addresses and fills street, postcode and city in one go. Once postcode or city is known, street suggestions are limited to that place. A house number you already typed is kept.
  * Keyboard support (Up/Down, Enter, Escape) and ARIA combobox/listbox markup.
* All API calls go through a nonce-protected AJAX proxy on your server: your RapidAPI key never reaches the browser.
* Optional server-side validation when the order is placed (classic and block checkout) and when an address is saved in My Account:
  * address confirmed (Flag 1): stored in the API's spelling;
  * typo corrected (Flag 2) with an overall rating at or above the *Auto-correct minimum rating*: the corrected street, house number, postcode and city replace the address as entered, in the order and in the customer's saved address. An order note records "Address corrected (rating …): old → new" and the customer sees the corrected address on the order confirmation page;
  * typo corrected (Flag 2) but rated below the minimum: the order is blocked with "Address not found as entered. Did you mean …?";
  * address not found (Flag 0): the order is blocked with an error message;
  * street not found but postcode and city valid (Flag 3): notice and order note, the order is not blocked;
  * if the API cannot be reached, the address is stored as entered (fail open).
* A corrected street line is written as street then number ("Bahnhofstrasse 21"), number first in France ("21 Rue de Rivoli"). A house number the customer put in Address line 2 stays there.
* House numbers are read from the end of the street line ("Hauptstr. 12a") or from the start ("12 rue de la Paix", tried first for France and Belgium). If the street line has no number and Address line 2 holds only a house number, that is used.
* Compatible with High-Performance Order Storage (HPOS).
* Supports 8 European countries out of the box:

| Country     | Code |
|-------------|------|
| Germany     | DE   |
| Austria     | AT   |
| Switzerland | CH   |
| Belgium     | BE   |
| Netherlands | NL   |
| France      | FR   |
| Czech Republic | CZ |
| Slovakia    | SK   |

**Requirements**

* WordPress 6.5+
* WooCommerce 8.3+
* A [RapidAPI](https://rapidapi.com) account with an active subscription to the AddressPerfect API for each country you enable (each country is a separate RapidAPI API).

== Installation ==

1. Upload the `addressperfect-woocommerce` folder to `/wp-content/plugins/`.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Go to **WooCommerce → Settings → AddressPerfect**.
4. Enter your **RapidAPI Key**.
5. Select the **Enabled Countries** for which you have an active API subscription.
6. Save changes.

== Configuration ==

Navigate to **WooCommerce → Settings → AddressPerfect**:

* **RapidAPI Key** – Your personal API key from rapidapi.com.
* **Enabled Countries** – The countries for which suggestions and validation are active. Other countries are left alone.
* **Validate Address on Order** – Validate the billing address (and the shipping address when it differs) on the server when the order is placed or an address is saved in My Account, as described above.
* **Auto-correct minimum rating** – 0-100, default 80. Corrections rated lower are not applied; the customer is asked to check the address instead. The rating of each correction is in its order note, to help tune this value.

== Block checkout notes ==

* Suggestions attach to the block checkout's address fields without changing the checkout page; no block needs to be added in the editor.
* Validation runs in the Store API (`woocommerce_store_api_checkout_update_order_from_request`) before payment. Corrections are set on the order there, and WooCommerce copies the order address to the customer account. A rejected address returns an error that the checkout block shows above the Place Order button.
* Corrections are shown on the order confirmation page (`woocommerce_before_thankyou`, classic and block). Flag 3 notices are always added as order notes; whether the customer also sees them depends on the theme displaying WooCommerce notices.

== Adding a New Country ==

1. Subscribe to the new country's AddressPerfect API on RapidAPI.
2. Open `includes/class-addressperfect-api.php`.
3. Add the country code and RapidAPI host to the `COUNTRY_HOSTS` constant:

```php
'PT' => 'addressperfect-portuguese-streets.p.rapidapi.com',
```

The settings page and the frontend pick up the new entry automatically.

== Translations ==

The plugin is translated into German (de_DE, de_DE_formal, de_AT, de_CH), French (fr_FR, fr_BE), Italian (it_IT), Dutch (nl_NL, nl_BE), Czech (cs_CZ) and Slovak (sk_SK). English is the source language.

WordPress loads the translation that matches the site language (Settings -> General -> Site Language) or, in the admin, the user's profile language. Only the exact locale file is used, so each regional variant has its own file in `languages/`. Texts shown at checkout (suggestion list label, messages) follow the site language.

To add a language, copy `languages/addressperfect-woocommerce.pot` to `languages/addressperfect-woocommerce-<locale>.po` (for example `-es_ES.po`), translate it with Poedit or Loco Translate, and save the compiled `.mo` next to it. Contributions are welcome.

== Frequently Asked Questions ==

= Where do I get a RapidAPI key? =

Sign up at https://rapidapi.com, search for "AddressPerfect", and subscribe to the API for each country you need.

= Is my RapidAPI key exposed to customers? =

No. The key is stored in the WordPress options table and only used by your server. The browser talks to `admin-ajax.php`, which forwards the request to RapidAPI with the key added server-side. The settings field is a password field.

= Will autocomplete slow down my checkout page? =

Requests are debounced (300 ms), only fire after 2 characters (3 for the full-address search), and an outdated request is cancelled when the customer keeps typing.

= What happens if the API is unreachable? =

No suggestions are shown and the customer types the address manually. Server-side validation fails open: the order is allowed through with the address as entered.

= Does it work on the registration form? =

No. WooCommerce's registration form has no address fields. Suggestions are available on the checkout and on My Account → Addresses → Edit.

= What is removed when I delete the plugin? =

Deleting the plugin from the Plugins screen removes its four options (API key, enabled countries, validation setting, minimum rating).

== Changelog ==

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
