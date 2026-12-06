# AddressPerfect for WooCommerce – Docker quickstart

A WordPress + WooCommerce store (Germany, EUR) with the [`addressperfect-woocommerce`](../addressperfect-woocommerce/)
plugin installed, configured and ready to try on the checkout. Needs Docker with Compose.

## Run it

```bash
cd woocommerce/quickstart
cp .env.example .env            # 1. set RAPIDAPI_KEY (and ADDRESSPERFECT_COUNTRIES if not DE,AT,CH)
docker compose up -d            # 2. start MariaDB, WordPress and the one-shot `setup` service
docker compose logs -f setup    # 3. wait for "Setup done." (first run downloads WooCommerce, ~1 min)
```

The key comes from RapidAPI: subscribe to the AddressPerfect API of each country you sell to
(e.g. *AddressPerfect German Streets*); one key works for all of them. The plugin picks the API from the
checkout country.

`setup` installs WordPress and WooCommerce, activates the plugin, sets store country/currency, creates the shop pages
(block checkout), enables Cash on delivery and free shipping, adds two products and writes the plugin settings from
`.env`. It is safe to re-run: after changing `.env`, run `docker compose up -d` again (or `docker compose run --rm setup`).

## URLs

| What     | URL                                                        |
|----------|------------------------------------------------------------|
| Shop     | http://localhost:8081/shop/                                |
| Checkout | http://localhost:8081/checkout/ (add a product to the cart first) |
| Admin    | http://localhost:8081/wp-admin/ (`admin` / `admin` unless changed in `.env`) |
| Settings | http://localhost:8081/wp-admin/admin.php?page=wc-settings&tab=addressperfect |

The plugin folder is mounted read-only, so edits to its files show up on reload.

## Things to try

On the checkout, pick a country from `ADDRESSPERFECT_COUNTRIES` and type in the postcode, city or street field:

- Germany: type `1011` in the postcode, pick `10117`: the city fills with `Berlin`. Then type `Unter den` in the street.
- Germany: type `Berl` in the city, pick `Berlin`, then the postcode field suggests Berlin postcodes.
- Switzerland: with postcode and city empty, type `Bahnhofstr Zürich` in the street field and pick an address to
  fill all three fields.
- Austria: type `1010` in the postcode: the city fills with `Wien`.
- Arrow keys, Enter and Escape work in every suggestion list.
- Place an order with a made-up street (e.g. `Fantasiestraße 99`, `10117 Berlin`): it is blocked. A misspelled real
  street (`Unter den Lindn 1`) goes through, with a notice and an order note showing the corrected address.

## Compare with the classic checkout

WooCommerce creates the checkout page with the Checkout block. To try the classic (shortcode) checkout:
**Pages → Checkout → Edit**, remove the Checkout block, add a *Shortcode* block with `[woocommerce_checkout]`, and save.
Or from the command line:

```bash
docker compose run --rm --entrypoint sh setup -c \
  'wp() { php -d memory_limit=512M /usr/local/bin/wp "$@"; }; \
   wp post update $(wp option get woocommerce_checkout_page_id) \
   --post_content="<!-- wp:shortcode -->[woocommerce_checkout]<!-- /wp:shortcode -->"'
```

Run `docker compose down -v && docker compose up -d` to get the block checkout back.

## Stop / tear down

```bash
docker compose down       # stop, keep the store
docker compose down -v    # stop and delete the database and WordPress volumes
```
