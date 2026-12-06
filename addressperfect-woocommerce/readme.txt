=== AddressPerfect for WooCommerce ===
Contributors:       addressperfect
Tags:               woocommerce, address autocomplete, postal code, address validation, checkout
Requires at least:  6.0
Tested up to:       6.5
Requires PHP:       7.4
Stable tag:         1.0.0
License:            GPL-2.0-or-later
License URI:        https://www.gnu.org/licenses/gpl-2.0.html

Address autocomplete and validation for WooCommerce checkout and registration using the AddressPerfect RapidAPI services.

== Description ==

AddressPerfect for WooCommerce integrates the [AddressPerfect RapidAPI](https://rapidapi.com) address services into your WooCommerce store.

**Features**

* Live autocomplete for postcode, city and street fields on the checkout page and the My Account → Edit Address page.
* Autocomplete results are fetched server-side through a secured AJAX proxy — your RapidAPI key is never exposed to the browser.
* Optional server-side address validation before an order is placed. Orders with addresses that cannot be verified are blocked with a friendly error message.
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

* Designed for easy extension: adding a new country requires only a single line in the `COUNTRY_HOSTS` constant inside `includes/class-addressperfect-api.php`.

**Requirements**

* WordPress 6.0+
* WooCommerce (any recent version)
* A [RapidAPI](https://rapidapi.com) account with an active subscription to the AddressPerfect services for the countries you want to use.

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
* **Enabled Countries** – Multi-select list of the countries you want to activate. Only countries that are enabled here will show autocomplete suggestions on the checkout page.
* **Validate Address on Order** – When checked, the billing and shipping address are validated against the API before the order is accepted. If the address returns Flag = 0 (not found), the customer sees an error message and must correct the address before proceeding.

== Adding a New Country ==

1. Subscribe to the new country's AddressPerfect API on RapidAPI.
2. Open `includes/class-addressperfect-api.php`.
3. Add the country code and RapidAPI host to the `COUNTRY_HOSTS` constant:

```php
'PT' => 'addressperfect-portuguese-streets.p.rapidapi.com',
```

That's all — the settings page and the frontend will automatically pick up the new entry.

== Frequently Asked Questions ==

= Where do I get a RapidAPI key? =

Sign up at https://rapidapi.com, search for "AddressPerfect", and subscribe to the plan that covers the countries you need.

= Will autocomplete slow down my checkout page? =

All API requests are debounced (300 ms) and only fire once the user has typed at least 2 characters, so the impact on perceived performance is minimal.

= What happens if the API is unreachable? =

Autocomplete gracefully degrades — if the request fails, no dropdown is shown and the customer can still type the address manually. Server-side validation also fails open: if the API cannot be reached, the order is allowed through.

= Can I use this on the registration page? =

Yes. The plugin also activates on the WooCommerce My Account → Edit Address page.

== Changelog ==

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
