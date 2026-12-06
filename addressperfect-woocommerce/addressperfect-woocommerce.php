<?php
/**
 * Plugin Name:       AddressPerfect for WooCommerce
 * Plugin URI:        https://rapidapi.com
 * Description:       Address autocomplete and validation for the WooCommerce checkout (classic and block) using the AddressPerfect RapidAPI services.
 * Version:           1.0.0
 * Author:            AddressPerfect
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       addressperfect-woocommerce
 * Domain Path:       /languages
 * Requires Plugins:  woocommerce
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * WC requires at least: 8.3
 * WC tested up to:   11.3
 */

defined( 'ABSPATH' ) || exit;

define( 'ADDRESSPERFECT_VERSION', '1.0.0' );
define( 'ADDRESSPERFECT_PLUGIN_FILE', __FILE__ );
define( 'ADDRESSPERFECT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ADDRESSPERFECT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Declare compatibility with HPOS and the Cart/Checkout blocks.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', ADDRESSPERFECT_PLUGIN_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', ADDRESSPERFECT_PLUGIN_FILE, true );
		}
	}
);

/**
 * Load translations from languages/.
 */
add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'addressperfect-woocommerce', false, dirname( plugin_basename( ADDRESSPERFECT_PLUGIN_FILE ) ) . '/languages' );
	}
);

/**
 * Check WooCommerce is active before bootstrapping.
 */
function addressperfect_check_woocommerce() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action(
			'admin_notices',
			static function () {
				echo '<div class="notice notice-error"><p>' .
					esc_html__( 'AddressPerfect for WooCommerce requires WooCommerce to be installed and active.', 'addressperfect-woocommerce' ) .
					'</p></div>';
			}
		);
		return;
	}
	addressperfect_init();
}
add_action( 'plugins_loaded', 'addressperfect_check_woocommerce' );

/**
 * Bootstrap all plugin classes.
 */
function addressperfect_init() {
	require_once ADDRESSPERFECT_PLUGIN_DIR . 'includes/class-addressperfect-api.php';
	require_once ADDRESSPERFECT_PLUGIN_DIR . 'includes/class-addressperfect-settings.php';
	require_once ADDRESSPERFECT_PLUGIN_DIR . 'includes/class-addressperfect-validator.php';
	require_once ADDRESSPERFECT_PLUGIN_DIR . 'includes/class-addressperfect-checkout.php';
	require_once ADDRESSPERFECT_PLUGIN_DIR . 'includes/class-addressperfect-autocomplete.php';

	AddressPerfect_Settings::init();
	AddressPerfect_Checkout::init();
	AddressPerfect_Autocomplete::init();
}
