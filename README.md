# AddressPerfect for WooCommerce – demo

WooCommerce plugin in [`addressperfect-woocommerce/`](addressperfect-woocommerce/) that adds postcode, city and street
suggestions and server-side address validation to the checkout (block and classic), using the AddressPerfect APIs on
RapidAPI (one API per country; the plugin picks it from the checkout country). Plugin documentation:
[`addressperfect-woocommerce/readme.txt`](addressperfect-woocommerce/readme.txt).

## Before you start: subscribe for free to an AddressPerfect API

To use this plugin you need a subscription to at least one of the
[AddressPerfect APIs on RapidAPI](https://rapidapi.com/search/Commerce?term=addressperfect&sortBy=ByRelevance).
Each country is a separate API with its own host; subscribe to every country you want to support at checkout. One
RapidAPI key works for all of your subscriptions.

| Country | Code | RapidAPI API | Host |
|---|---|---|---|
| Austria | `AT` | [AddressPerfect Austrian Streets](https://rapidapi.com/AndyTheFactory/api/addressperfect-austrian-streets) | `addressperfect-austrian-streets.p.rapidapi.com` |
| Belgium | `BE` | [AddressPerfect Belgium Streets](https://rapidapi.com/AndyTheFactory/api/addressperfect-belgium-streets) | `addressperfect-belgium-streets.p.rapidapi.com` |
| Switzerland | `CH` | [AddressPerfect Swiss Streets](https://rapidapi.com/AndyTheFactory/api/addressperfect-swiss-streets) | `addressperfect-swiss-streets.p.rapidapi.com` |
| Czech Republic | `CZ` | [AddressPerfect Czech Streets](https://rapidapi.com/AndyTheFactory/api/addressperfect-czech-streets) | `addressperfect-czech-streets.p.rapidapi.com` |
| Germany | `DE` | [AddressPerfect German Streets](https://rapidapi.com/AndyTheFactory/api/addressperfect-german-streets) | `addressperfect-german-streets.p.rapidapi.com` |
| France | `FR` | [AddressPerfect France Streets](https://rapidapi.com/AndyTheFactory/api/addressperfect-france-streets) | `addressperfect-france-streets.p.rapidapi.com` |
| Netherlands | `NL` | [AddressPerfect Dutch Streets](https://rapidapi.com/AndyTheFactory/api/addressperfect-dutch-streets) | `addressperfect-dutch-streets.p.rapidapi.com` |
| Slovakia | `SK` | [AddressPerfect Slovak Streets](https://rapidapi.com/AndyTheFactory/api/addressperfect-slovak-streets) | `addressperfect-slovak-streets.p.rapidapi.com` |

Each of them offers city, zip code and street autocomplete and the validation and correction of existing addresses.
A ninth listing, [AddressPerfect International Zipcodes](https://rapidapi.com/AndyTheFactory/api/addressperfect-international-zipcodes),
covers postal codes and cities (no streets) for all countries; it has different endpoints and is not used by this
plugin.

### How to subscribe

1. Create a free account, or log in, at [rapidapi.com](https://rapidapi.com).
2. Open the API of your country (links above) and go to its **Pricing** tab.
3. Pick a plan (there is a free one) and click **Subscribe**. Every AddressPerfect API has a free plan, enough for testing and development;
   you can upgrade later.
4. Copy your key: it is the `X-RapidAPI-Key` value in the code snippets on the API's **Playground** page (also under
   **Apps → your app → Authorization** in the RapidAPI dashboard).
5. Repeat steps 2–3 for any other country you need; the key stays the same.

## Try it locally

[`quickstart/`](quickstart/) starts a fully configured store (WordPress, WooCommerce, sample products, plugin settings
from `.env`) on http://localhost:8081 with Docker Compose. See [`quickstart/README.md`](quickstart/README.md).

The plugin is an example, but a complete one: you can install it in a real store as it is, or change it as needed.

## Install in your own WooCommerce store

Requirements: WordPress 6.5+, PHP 7.4+, WooCommerce active. The plugin needs no build step.

1. Get the plugin into WordPress, one of:
   - **Upload in the admin:** zip the plugin folder (the zip must contain `addressperfect-woocommerce/` at the top
     level), then **Plugins → Add New Plugin → Upload Plugin**, choose the zip and click **Install Now**:

     ```bash
     zip -r addressperfect-woocommerce.zip addressperfect-woocommerce
     ```

   - **Copy the folder** to `wp-content/plugins/addressperfect-woocommerce/` on the server (SFTP, rsync, or a
     `COPY`/volume in your Docker image).
2. Activate it under **Plugins** (or `wp plugin activate addressperfect-woocommerce` with WP-CLI).
3. Open **WooCommerce → Settings → AddressPerfect**, enter your RapidAPI key, tick the **Enabled Countries** you have
   a subscription for, choose whether to validate the address when the order is placed, and save.
4. Place a test order with an address from one of the enabled countries.

To adapt it, change the plugin files directly: checkout JavaScript in `assets/js/`, PHP (settings, API client, checkout
integration, order validation) in `includes/`. Adding a country is described in
[`readme.txt`](addressperfect-woocommerce/readme.txt) ("Adding a New Country").

## Translations

The plugin ships translations for German (`de_DE`, `de_DE_formal`, `de_AT`, `de_CH`), French (`fr_FR`, `fr_BE`), Italian (`it_IT`), Dutch (`nl_NL`, `nl_BE`), Czech (`cs_CZ`) and Slovak (`sk_SK`); English is the source language. They cover the admin settings, the checkout messages and order notes, and the suggestion list label.

WordPress picks the file for the site language (Settings → General → Site Language; in the admin, the user's profile language). Only the exact locale file is loaded, so every regional variant has its own file in `addressperfect-woocommerce/languages/`. In the quickstart, set `WP_LOCALE` in `.env` to try a language.

To add a language, copy `languages/addressperfect-woocommerce.pot` to `languages/addressperfect-woocommerce-<locale>.po` (e.g. `-es_ES.po`), translate it (Poedit, Loco Translate) and compile the `.mo` next to it.

## Checks

```bash
for f in $(find addressperfect-woocommerce -name '*.php'); do php -l "$f"; done
node --check addressperfect-woocommerce/assets/js/autocomplete.js
```
