# AddressPerfect for WooCommerce – demo

WooCommerce plugin in [`addressperfect-woocommerce/`](addressperfect-woocommerce/) that adds postcode, city and street
suggestions and server-side address validation to the checkout (block and classic), using the AddressPerfect APIs on
RapidAPI (one API per country; the plugin picks it from the checkout country). Plugin documentation:
[`addressperfect-woocommerce/readme.txt`](addressperfect-woocommerce/readme.txt).

## Run it locally

[`quickstart/`](quickstart/) starts a fully configured store (WordPress, WooCommerce, sample products, plugin settings
from `.env`) on http://localhost:8081 with Docker Compose. See [`quickstart/README.md`](quickstart/README.md).

## Checks

```bash
for f in $(find addressperfect-woocommerce -name '*.php'); do php -l "$f"; done
node --check addressperfect-woocommerce/assets/js/autocomplete.js
```
