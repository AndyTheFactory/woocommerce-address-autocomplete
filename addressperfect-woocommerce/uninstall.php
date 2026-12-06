<?php
/**
 * Remove the plugin's options when it is deleted from the Plugins screen.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'addressperfect_api_key' );
delete_option( 'addressperfect_enabled_countries' );
delete_option( 'addressperfect_validate_on_save' );
delete_option( 'addressperfect_min_rating' );
