<?php
/**
 * Plugin Name:       OnlySearch
 * Plugin URI:        https://github.com/odemaria/onlysearch
 * Description:       Instant product search for WooCommerce. Builds a small static index of your catalog and searches it in the visitor's browser: no server request per keystroke.
 * Version:           0.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            OnlySearch contributors
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       onlysearch
 * Domain Path:       /languages
 * WC requires at least: 7.0
 * WC tested up to:   9.4
 */

defined( 'ABSPATH' ) || exit;

define( 'ONLYSEARCH_VERSION', '0.1.0' );
define( 'ONLYSEARCH_FILE', __FILE__ );
define( 'ONLYSEARCH_DIR', plugin_dir_path( __FILE__ ) );
define( 'ONLYSEARCH_URL', plugin_dir_url( __FILE__ ) );

require_once ONLYSEARCH_DIR . 'includes/class-onlysearch-settings.php';
require_once ONLYSEARCH_DIR . 'includes/class-onlysearch-index.php';
require_once ONLYSEARCH_DIR . 'includes/class-onlysearch-frontend.php';
require_once ONLYSEARCH_DIR . 'includes/class-onlysearch-admin.php';

/**
 * Loads translations. Any Spanish locale (es_CL, es_MX, es_AR…) falls back to
 * the bundled es_ES file when there is no file for that exact locale.
 */
function onlysearch_load_textdomain() {
	$locale = determine_locale();
	$dir    = ONLYSEARCH_DIR . 'languages/';
	$file   = $dir . 'onlysearch-' . $locale . '.mo';

	if ( ! file_exists( $file ) && 0 === strpos( $locale, 'es_' ) ) {
		$file = $dir . 'onlysearch-es_ES.mo';
	}
	if ( file_exists( $file ) ) {
		load_textdomain( 'onlysearch', $file );
	}
}
add_action( 'init', 'onlysearch_load_textdomain', 1 );

// Declare compatibility with WooCommerce High-Performance Order Storage.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', ONLYSEARCH_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'OnlySearch needs WooCommerce to be installed and active.', 'onlysearch' ) . '</p></div>';
				}
			);
			return;
		}

		OnlySearch_Index::init();
		OnlySearch_Frontend::init();

		if ( is_admin() ) {
			OnlySearch_Admin::init();
		}
	}
);

register_activation_hook(
	__FILE__,
	function () {
		if ( ! wp_next_scheduled( OnlySearch_Index::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', OnlySearch_Index::CRON_HOOK );
		}
		// Build on the next request, once WooCommerce is fully loaded.
		update_option( OnlySearch_Index::DIRTY_OPTION, 1 );
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( OnlySearch_Index::CRON_HOOK );
	}
);
