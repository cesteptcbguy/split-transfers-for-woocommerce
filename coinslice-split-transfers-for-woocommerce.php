<?php
/**
 * Plugin Name:          CoinSlice Split Transfers for WooCommerce
 * Plugin URI:           https://wordpress.org/plugins/coinslice-split-transfers-for-woocommerce/
 * Description:          Sends part of each WooCommerce sale to a Stripe Connect account with Stripe Transfers. Set a percentage or fixed amount per product or variation.
 * Version:              1.0.0
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.2
 * WC tested up to:      11.3
 * Author:               Christopher Estep
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          coinslice-split-transfers-for-woocommerce
 * Domain Path:          /languages
 *
 * @package SplitTransfersForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'STFWC_VERSION', '1.0.0' );
define( 'STFWC_FILE', __FILE__ );
define( 'STFWC_DIR', plugin_dir_path( __FILE__ ) );

require_once STFWC_DIR . 'vendor-prefixed/autoload.php';

require_once STFWC_DIR . 'includes/class-settings.php';
require_once STFWC_DIR . 'includes/class-logger.php';
require_once STFWC_DIR . 'includes/class-money.php';
require_once STFWC_DIR . 'includes/class-stripe-gateway.php';
require_once STFWC_DIR . 'includes/class-split-rules.php';
require_once STFWC_DIR . 'includes/class-order-lock.php';
require_once STFWC_DIR . 'includes/class-transfer-records.php';
require_once STFWC_DIR . 'includes/class-transfer-processor.php';
require_once STFWC_DIR . 'includes/class-refund-handler.php';
require_once STFWC_DIR . 'includes/class-webhook-controller.php';
require_once STFWC_DIR . 'includes/class-settings-page.php';
require_once STFWC_DIR . 'includes/class-product-fields.php';
require_once STFWC_DIR . 'includes/class-order-meta-box.php';
require_once STFWC_DIR . 'includes/class-order-list-filter.php';
require_once STFWC_DIR . 'includes/class-plugin.php';

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', STFWC_FILE, true );
		}
	}
);

add_action( 'plugins_loaded', array( \STFWC\Plugin::class, 'boot' ) );
