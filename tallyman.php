<?php
/**
 * Plugin Name: Tallyman: Stock Manager & Bulk Inventory Editor for WooCommerce
 * Description: Fast WooCommerce stock manager and bulk inventory editor with HPOS support, local sales forecasting, and a full stock audit log.
 * Version:     1.1.0
 * Author:      Mohsen S
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.4
 * Requires PHP: 8.0
 * WC requires at least: 8.5
 * Requires Plugins: woocommerce
 * Text Domain: tallyman
 */

namespace Tallyman;

defined( 'ABSPATH' ) || exit;

define( 'TALLYMAN_VERSION', '1.1.0' );
define( 'TALLYMAN_FILE', __FILE__ );
define( 'TALLYMAN_DIR', plugin_dir_path( __FILE__ ) );
define( 'TALLYMAN_URL', plugin_dir_url( __FILE__ ) );

/*
 * Autoloader registers at top level before any hook callback — activation
 * fires before plugins_loaded, so classes must be resolvable immediately.
 */
require_once TALLYMAN_DIR . 'includes/class-autoloader.php';
\Tallyman\Core\Autoloader::register();

/*
 * Boot the plugin. Core modules hook in on plugins_loaded at priority 20 so
 * WooCommerce is loaded first. Pro modules only load in the Pro build.
 */
final class Plugin {

	public static function init(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function (): void {
					if ( ! current_user_can( 'activate_plugins' ) ) {
						return;
					}
					echo '<div class="notice notice-error"><p>' .
						esc_html__( 'Tallyman requires WooCommerce to be installed and active.', 'tallyman' ) .
						'</p></div>';
				}
			);
			return;
		}

		\Tallyman\Core\Install::init();
		\Tallyman\Core\Ledger::init();
		\Tallyman\Core\Stock::init();
		\Tallyman\Core\Forecast::init();
		\Tallyman\Core\Planner::init();
		\Tallyman\Core\REST::init();
		\Tallyman\Core\Admin::init();
	}
}

add_action( 'plugins_loaded', array( Plugin::class, 'init' ), 20 );

/* WooCommerce HPOS compatibility declaration. */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( ! class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			return;
		}
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
);

/*
 * Activation / deactivation. These callbacks run before plugins_loaded, so
 * we use fully-qualified class names resolved through the autoloader map.
 */
register_activation_hook(
	__FILE__,
	static function () {
		\Tallyman\Core\Install::create_tables();
		\Tallyman\Core\Planner::schedule_first_run();
		update_option( 'tallyman_version', TALLYMAN_VERSION, false );
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		\Tallyman\Core\Planner::unschedule();
	}
);