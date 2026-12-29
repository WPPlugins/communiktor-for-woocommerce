<?php
/**
 * Plugin Name:       Communiktor for WooCommerce
 * Plugin URI:        https://docs.communiktor.com/docs/integrations/woocommerce
 * Description:       WhatsApp messages for your store: order updates to your customers, mobile money payment links, a new-order alert for you, abandoned cart reminders, and a WhatsApp number check at checkout.
 * Version:           1.1.3
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Communiktor
 * Author URI:        https://communiktor.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       communiktor-for-woocommerce
 * Domain Path:       /languages
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.0
 * WC tested up to:   11.4
 */

defined( 'ABSPATH' ) || exit;

define( 'COMMUNIKTOR_WC_VERSION', '1.1.3' );
// Changes with the tables of the plugin.
define( 'COMMUNIKTOR_WC_DB_VERSION', '2' );
define( 'COMMUNIKTOR_WC_FILE', __FILE__ );
define( 'COMMUNIKTOR_WC_DIR', plugin_dir_path( __FILE__ ) );
define( 'COMMUNIKTOR_WC_URL', plugin_dir_url( __FILE__ ) );

require_once COMMUNIKTOR_WC_DIR . 'includes/class-communiktor-api.php';
require_once COMMUNIKTOR_WC_DIR . 'includes/class-communiktor-phone.php';
require_once COMMUNIKTOR_WC_DIR . 'includes/class-communiktor-texts.php';
require_once COMMUNIKTOR_WC_DIR . 'includes/class-communiktor-settings.php';
require_once COMMUNIKTOR_WC_DIR . 'includes/class-communiktor-messages.php';
require_once COMMUNIKTOR_WC_DIR . 'includes/class-communiktor-limits.php';
require_once COMMUNIKTOR_WC_DIR . 'includes/class-communiktor-links.php';
require_once COMMUNIKTOR_WC_DIR . 'includes/class-communiktor-orders.php';
require_once COMMUNIKTOR_WC_DIR . 'includes/class-communiktor-carts.php';
require_once COMMUNIKTOR_WC_DIR . 'includes/class-communiktor-otp.php';

// Works with the order tables of WooCommerce (HPOS) and the checkout block.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', COMMUNIKTOR_WC_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', COMMUNIKTOR_WC_FILE, true );
		}
	}
);

register_activation_hook( COMMUNIKTOR_WC_FILE, array( 'Communiktor_Carts', 'install' ) );
register_deactivation_hook(
	COMMUNIKTOR_WC_FILE,
	function () {
		Communiktor_Carts::unschedule();
		Communiktor_Links::stop_listening();
	}
);

// French for every French-speaking country (fr_CM is not a locale of WordPress, fr_BE and fr_CA are).
add_action(
	'init',
	function () {
		load_plugin_textdomain( 'communiktor-for-woocommerce', false, dirname( plugin_basename( COMMUNIKTOR_WC_FILE ) ) . '/languages' ); // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions -- installed from communiktor.com too, without the translations of WordPress.org.
	},
	1
);
add_filter(
	'load_textdomain_mofile',
	function ( $file, $domain ) {
		if ( 'communiktor-for-woocommerce' === $domain && ! is_readable( $file ) && preg_match( '/-fr_[A-Z]{2}\.mo$/', $file ) ) {
			return COMMUNIKTOR_WC_DIR . 'languages/communiktor-for-woocommerce-fr_FR.mo';
		}
		return $file;
	},
	10,
	2
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Communiktor for WooCommerce needs WooCommerce to be installed and active.', 'communiktor-for-woocommerce' ) . '</p></div>';
				}
			);
			return;
		}
		Communiktor_Settings::init();
		Communiktor_Orders::init();
		Communiktor_Links::init();
		Communiktor_Carts::init();
		Communiktor_Otp::init();
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( COMMUNIKTOR_WC_FILE ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=communiktor' ) ) . '">' . esc_html__( 'Settings', 'communiktor-for-woocommerce' ) . '</a>' );
		return $links;
	}
);
