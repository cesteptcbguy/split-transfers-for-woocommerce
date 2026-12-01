<?php
/**
 * Plugin Name: Split Transfers dev: stripe-mock override
 * Description: Development only, never shipped. Points the plugin's Stripe client at stripe-mock, but only when STFWC_DEV_STRIPE_MOCK is true in wp-config.php (set by `npm run env:e2e`, removed by `npm run env:stripe-test`).
 *
 * @package SplitTransfersForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'STFWC_DEV_STRIPE_MOCK' ) && STFWC_DEV_STRIPE_MOCK ) {
	add_filter(
		'stfwc_stripe_client_config',
		static function ( $config ) {
			$config['api_base']            = defined( 'STFWC_DEV_STRIPE_MOCK_URL' ) ? STFWC_DEV_STRIPE_MOCK_URL : 'http://host.docker.internal:12111';
			$config['max_network_retries'] = 0;
			return $config;
		}
	);
}
