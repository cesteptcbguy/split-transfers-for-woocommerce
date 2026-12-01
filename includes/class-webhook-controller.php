<?php
/**
 * REST endpoint for Stripe webhooks. Only balance.available is acted on.
 *
 * @package SplitTransfersForWooCommerce
 */

namespace STFWC;

use STFWC\Vendor\Stripe\Webhook;

defined( 'ABSPATH' ) || exit;

/**
 * Webhook controller.
 */
final class Webhook_Controller {

	const REST_NAMESPACE = 'split-transfers/v1';
	const ROUTE          = '/webhook';

	/**
	 * Public URL to paste into the Stripe Dashboard.
	 *
	 * @return string
	 */
	public static function url() {
		return rest_url( self::REST_NAMESPACE . self::ROUTE );
	}

	/**
	 * Register the route (rest_api_init).
	 */
	public static function register() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'handle' ),
				// Stripe can't authenticate as a WordPress user; the request is authenticated by its signature in handle().
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Verify the signature first; only then look at the event.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function handle( \WP_REST_Request $request ) {
		$secret = Settings::webhook_secret();
		if ( '' === $secret ) {
			Logger::warning( 'Webhook received but no webhook signing secret is set for the current mode.' );
			return new \WP_REST_Response( array( 'error' => 'not_configured' ), 400 );
		}

		$signature = (string) $request->get_header( 'stripe_signature' );
		if ( '' === $signature ) {
			Logger::warning( 'Webhook rejected: missing Stripe-Signature header.' );
			return new \WP_REST_Response( array( 'error' => 'missing_signature' ), 400 );
		}

		try {
			$event = Webhook::constructEvent( $request->get_body(), $signature, $secret );
		} catch ( \Exception $e ) {
			// Covers bad signatures, stale timestamps and malformed JSON. The payload is never logged.
			Logger::warning( 'Webhook rejected: signature verification failed.' );
			return new \WP_REST_Response( array( 'error' => 'invalid_signature' ), 400 );
		}

		if ( Settings::is_live() !== (bool) $event->livemode ) {
			Logger::debug( sprintf( 'Webhook %s ignored: its mode does not match the plugin mode.', $event->id ) );
			return new \WP_REST_Response( array( 'received' => true ), 200 );
		}

		if ( 'balance.available' === $event->type ) {
			as_enqueue_async_action( Transfer_Processor::ACTION_BALANCE, array(), Transfer_Processor::GROUP, true );
			Logger::debug( sprintf( 'Webhook %s: queued balance check.', $event->id ) );
		} else {
			Logger::debug( sprintf( 'Webhook %s ignored: event type %s is not used.', $event->id, $event->type ) );
		}

		return new \WP_REST_Response( array( 'received' => true ), 200 );
	}
}
