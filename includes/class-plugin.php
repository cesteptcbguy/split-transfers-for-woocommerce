<?php
/**
 * Hook wiring. Nothing is logged or sent to Stripe on load.
 *
 * @package SplitTransfersForWooCommerce
 */

namespace STFWC;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin bootstrap.
 */
final class Plugin {

	/**
	 * Register hooks (plugins_loaded).
	 */
	public static function boot() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		// Queue transfers once an order is paid. Status hooks cover gateways that skip payment_complete.
		add_action( 'woocommerce_payment_complete', array( Transfer_Processor::class, 'maybe_queue' ) );
		add_action( 'woocommerce_order_status_processing', array( Transfer_Processor::class, 'maybe_queue' ) );
		add_action( 'woocommerce_order_status_completed', array( Transfer_Processor::class, 'maybe_queue' ) );
		add_action( 'woocommerce_order_refunded', array( Refund_Handler::class, 'on_refund' ), 10, 2 );

		// Background jobs (Action Scheduler, bundled with WooCommerce).
		add_action( Transfer_Processor::ACTION_ORDER, array( Transfer_Processor::class, 'run_order_job' ) );
		add_action( Transfer_Processor::ACTION_BALANCE, array( Transfer_Processor::class, 'run_balance_job' ) );
		add_action( Refund_Handler::ACTION, array( Refund_Handler::class, 'run_job' ), 10, 2 );

		add_action( 'rest_api_init', array( Webhook_Controller::class, 'register' ) );

		if ( is_admin() ) {
			add_action( 'admin_menu', array( Settings_Page::class, 'add_menu' ) );
			add_action( 'admin_init', array( Settings_Page::class, 'register' ) );
			add_filter( 'option_page_capability_' . Settings_Page::GROUP, array( Settings_Page::class, 'capability' ) );
			add_filter( 'plugin_action_links_' . plugin_basename( STFWC_FILE ), array( Settings_Page::class, 'action_links' ) );

			add_filter( 'woocommerce_product_data_tabs', array( Product_Fields::class, 'add_tab' ) );
			add_action( 'woocommerce_product_data_panels', array( Product_Fields::class, 'render_panel' ) );
			add_action( 'woocommerce_admin_process_product_object', array( Product_Fields::class, 'save_product' ) );
			add_action( 'woocommerce_product_after_variable_attributes', array( Product_Fields::class, 'render_variation' ), 10, 3 );
			add_action( 'woocommerce_admin_process_variation_object', array( Product_Fields::class, 'save_variation' ), 10, 2 );

			add_action( 'add_meta_boxes', array( Order_Meta_Box::class, 'register' ) );
			add_action( 'admin_post_' . Order_Meta_Box::RETRY_ACTION, array( Order_Meta_Box::class, 'handle_retry' ) );
			add_action( 'admin_notices', array( Order_Meta_Box::class, 'show_notice' ) );

			add_action( 'woocommerce_order_list_table_restrict_manage_orders', array( Order_List_Filter::class, 'render_hpos' ) );
			add_filter( 'woocommerce_order_list_table_prepare_items_query_args', array( Order_List_Filter::class, 'filter_hpos' ) );
			add_action( 'restrict_manage_posts', array( Order_List_Filter::class, 'render_legacy' ) );
			add_filter( 'request', array( Order_List_Filter::class, 'filter_legacy' ) );
		}
	}
}
