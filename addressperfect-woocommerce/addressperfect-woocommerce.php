<?php
/**
 * Plugin Name:       AddressPerfect for WooCommerce
 * Plugin URI:        https://rapidapi.com
 * Description:       Address autocomplete and validation for WooCommerce checkout and registration using the AddressPerfect RapidAPI services.
 * Version:           1.0.0
 * Author:            AddressPerfect
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       addressperfect-woocommerce
 * Requires Plugins:  woocommerce
 * Requires at least: 6.0
 * Requires PHP:      7.4
 */

defined( 'ABSPATH' ) || exit;

define( 'ADDRESSPERFECT_VERSION', '1.0.0' );
define( 'ADDRESSPERFECT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ADDRESSPERFECT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Check WooCommerce is active before bootstrapping.
 */
function addressperfect_check_woocommerce() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-error"><p>' .
				esc_html__( 'AddressPerfect for WooCommerce requires WooCommerce to be installed and active.', 'addressperfect-woocommerce' ) .
				'</p></div>';
		} );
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
	require_once ADDRESSPERFECT_PLUGIN_DIR . 'includes/class-addressperfect-autocomplete.php';

	AddressPerfect_Settings::init();
	AddressPerfect_Autocomplete::init();
}
