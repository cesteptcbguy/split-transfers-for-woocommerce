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

	const REST_NAMESPACE = 'coinslice-split-transfers/v1';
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
	 *
	 * Stripe calls this endpoint from its own servers, so it can't send a WordPress nonce or log
	 * in as a user. Instead permission_callback verifies the Stripe-Signature header (an HMAC of
	 * the raw body made with the webhook signing secret) and refuses the request if it fails.
	 * Nothing in the event is read before that check passes.
	 */
	public static function register() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'handle' ),
				'permission_callback' => array( self::class, 'verify_signature' ),
			)
		);
	}

	/**
	 * Permission check: the request must carry a valid Stripe signature (no nonce is possible).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public static function verify_signature( \WP_REST_Request $request ) {
		$event = self::verified_event( $request );
		return $event instanceof \WP_Error ? $event : true;
	}

	/**
	 * Verify the Stripe signature and return the event, or a WP_Error with a 400 status.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \STFWC\Vendor\Stripe\Event|\WP_Error
	 */
	private static function verified_event( \WP_REST_Request $request ) {
		$secret = Settings::webhook_secret();
		if ( '' === $secret ) {
			Logger::warning( 'Webhook received but no webhook signing secret is set for the current mode.' );
			return new \WP_Error( 'not_configured', 'Webhook signing secret is not set.', array( 'status' => 400 ) );
		}

		$signature = (string) $request->get_header( 'stripe_signature' );
		if ( '' === $signature ) {
			Logger::warning( 'Webhook rejected: missing Stripe-Signature header.' );
			return new \WP_Error( 'missing_signature', 'Missing Stripe-Signature header.', array( 'status' => 400 ) );
		}

		try {
			return Webhook::constructEvent( $request->get_body(), $signature, $secret );
		} catch ( \Exception $e ) {
			// Covers bad signatures, stale timestamps and malformed JSON. The payload is never logged.
			Logger::warning( 'Webhook rejected: signature verification failed.' );
			return new \WP_Error( 'invalid_signature', 'Invalid Stripe signature.', array( 'status' => 400 ) );
		}
	}

	/**
	 * Act on a verified event. verify_signature() has already passed as permission_callback;
	 * the signature is checked again here (a cheap HMAC) so the event is never trusted unverified.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function handle( \WP_REST_Request $request ) {
		$event = self::verified_event( $request );
		if ( $event instanceof \WP_Error ) {
			return $event;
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
