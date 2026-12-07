#!/bin/sh
# Runs inside the wordpress:cli container (see docker-compose.yml). Idempotent.
set -eu
cd /var/www/html

# WooCommerce needs more than the default 128M under WP-CLI.
wp() { php -d memory_limit=512M /usr/local/bin/wp "$@"; }

echo "Waiting for WordPress files and the database..."
i=0
until [ -f wp-config.php ] && wp db check >/dev/null 2>&1; do
  i=$((i + 1)); [ "$i" -gt 60 ] && { echo "Timed out waiting for WordPress/DB" >&2; exit 1; }
  sleep 2
done

if ! wp core is-installed 2>/dev/null; then
  wp core install --url="$SITE_URL" --title="AddressPerfect Demo Store" \
    --admin_user="$WP_ADMIN_USER" --admin_password="$WP_ADMIN_PASSWORD" \
    --admin_email="$WP_ADMIN_EMAIL" --skip-email
fi

wp rewrite structure '/%postname%/'

wp plugin is-installed woocommerce || wp plugin install woocommerce
wp plugin activate woocommerce addressperfect-woocommerce

WC="--user=$WP_ADMIN_USER"

# Site language (WP_LOCALE, default en_US): installs the WordPress and WooCommerce language packs.
# The plugin's own translations ship in its languages/ folder.
WP_LOCALE="${WP_LOCALE:-en_US}"
if [ "$WP_LOCALE" != "en_US" ]; then
  wp language core install "$WP_LOCALE" || echo "WARNING: no WordPress language pack for $WP_LOCALE" >&2
  wp language plugin install woocommerce "$WP_LOCALE" || echo "WARNING: no WooCommerce language pack for $WP_LOCALE" >&2
fi
wp site switch-language "$WP_LOCALE"

# Store basics: Germany / EUR, live (not "coming soon"), skip the onboarding wizard.
wp option update woocommerce_default_country 'DE:DE-BE'
wp option update woocommerce_store_address 'Unter den Linden 1'
wp option update woocommerce_store_city 'Berlin'
wp option update woocommerce_store_postcode '10117'
wp option update woocommerce_currency EUR
wp option update woocommerce_price_thousand_sep '.'
wp option update woocommerce_price_decimal_sep ','
wp option update woocommerce_coming_soon no
wp option update woocommerce_onboarding_profile '{"skipped":true}' --format=json

# Shop/cart/checkout/my-account pages (block-based checkout by default). No-op if they exist.
wp wc tool run install_pages $WC >/dev/null

# Cash on delivery so an order can be placed without a payment provider.
wp wc payment_gateway update cod --enabled=true $WC >/dev/null

# Free shipping everywhere, so the checkout always has a shipping method.
if [ -z "$(wp wc shipping_zone_method list 0 $WC --field=id 2>/dev/null)" ]; then
  wp wc shipping_zone_method create 0 --method_id=free_shipping --enabled=true $WC >/dev/null
fi

# Sample products (looked up by SKU, created once).
create_product() { # sku name price
  if [ -z "$(wp wc product list --sku="$1" $WC --field=id)" ]; then
    wp wc product create --sku="$1" --name="$2" --regular_price="$3" --type=simple \
      --status=publish $WC --porcelain
  fi
}
create_product AP-MUG 'AddressPerfect Mug' 12.90
create_product AP-TEE 'AddressPerfect T-Shirt' 24.90

# Plugin settings: API key and enabled countries.
wp option update addressperfect_api_key "$RAPIDAPI_KEY"
wp option update addressperfect_enabled_countries \
  "$(echo "$ADDRESSPERFECT_COUNTRIES" | tr -d ' ' | sed 's/,/","/g; s/^/["/; s/$/"]/')" --format=json
wp option update addressperfect_validate_on_save yes
# Flag 2 corrections rated at least this (0-100) are stored automatically; lower ones ask "Did you mean ...?".
wp option update addressperfect_min_rating "${ADDRESSPERFECT_MIN_RATING:-80}"

[ -n "$RAPIDAPI_KEY" ] || echo "WARNING: RAPIDAPI_KEY is empty – autocomplete stays off until you set it (quickstart/.env) and re-run setup."

echo
echo "Setup done."
echo "  Shop:     $SITE_URL/shop/"
echo "  Checkout: $SITE_URL/checkout/"
echo "  Admin:    $SITE_URL/wp-admin/  ($WP_ADMIN_USER / $WP_ADMIN_PASSWORD)"
