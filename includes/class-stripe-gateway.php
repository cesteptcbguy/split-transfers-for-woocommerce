<?php
/**
 * Thin layer over the bundled (prefixed) Stripe library.
 *
 * @package SplitTransfersForWooCommerce
 */

namespace STFWC;

use STFWC\Vendor\Stripe\StripeClient;
use STFWC\Vendor\Stripe\Exception\ApiConnectionException;
use STFWC\Vendor\Stripe\Exception\ApiErrorException;

defined( 'ABSPATH' ) || exit;

/**
 * Stripe access.
 */
final class Stripe_Gateway {

	/**
	 * Order meta keys that common Stripe gateway plugins use for a charge or PaymentIntent ID.
	 */
	const ID_META_KEYS = array( '_stripe_charge_id', '_stripe_intent_id', '_payment_intent_id', '_stripe_payment_intent' );

	/**
	 * Cached client.
	 *
	 * @var StripeClient|null
	 */
	private static $client = null;

	/**
	 * Client for the active mode.
	 *
	 * @return StripeClient
	 * @throws \RuntimeException When no secret key is configured.
	 */
	public static function client() {
		if ( null === self::$client ) {
			$key = Settings::secret_key();
			if ( '' === $key ) {
				throw new \RuntimeException( esc_html__( 'No Stripe secret key is set for the current mode.', 'coinslice-split-transfers-for-woocommerce' ) );
			}
			$config = array(
				'api_key'             => $key,
				'max_network_retries' => 2,
				'app_info'            => array(
					'name'    => 'CoinSlice Split Transfers for WooCommerce',
					'version' => STFWC_VERSION,
					'url'     => 'https://wordpress.org/plugins/coinslice-split-transfers-for-woocommerce/',
				),
			);

			/**
			 * Filter the Stripe client configuration, e.g. to set api_base for a mock server in tests.
			 *
			 * @param array $config StripeClient config.
			 */
			self::$client = new StripeClient( (array) apply_filters( 'stfwc_stripe_client_config', $config ) );
		}
		return self::$client;
	}

	/**
	 * Forget the cached client (after settings change).
	 */
	public static function reset() {
		self::$client = null;
	}

	/**
	 * Find the Stripe charge behind an order, so a transfer can use it as source_transaction.
	 *
	 * Looks at the order's transaction ID and known gateway meta. A PaymentIntent ID is
	 * resolved to its latest charge with one API call.
	 *
	 * @param \WC_Order $order Order.
	 * @return string Charge ID (ch_ or py_), or '' when none could be found.
	 */
	public static function find_charge_id( \WC_Order $order ) {
		/**
		 * Short-circuit charge lookup, e.g. for a gateway that stores it elsewhere.
		 *
		 * @param string    $charge_id Charge ID, or '' to continue with the built-in lookup.
		 * @param \WC_Order $order     Order.
		 */
		$charge_id = (string) apply_filters( 'stfwc_order_charge_id', '', $order );
		if ( self::is_charge_id( $charge_id ) ) {
			return $charge_id;
		}

		$candidates = array( (string) $order->get_transaction_id() );
		foreach ( self::ID_META_KEYS as $meta_key ) {
			$candidates[] = (string) $order->get_meta( $meta_key );
		}
		$candidates = array_values( array_unique( array_filter( $candidates ) ) );

		foreach ( $candidates as $id ) {
			if ( self::is_charge_id( $id ) ) {
				return $id;
			}
		}

		foreach ( $candidates as $id ) {
			if ( 0 !== strpos( $id, 'pi_' ) ) {
				continue;
			}
			try {
				$intent = self::client()->paymentIntents->retrieve( $id );
				$latest = $intent->latest_charge;
				$latest = is_object( $latest ) ? $latest->id : (string) $latest;
				if ( self::is_charge_id( $latest ) ) {
					return $latest;
				}
			} catch ( \Exception $e ) {
				Logger::warning(
					sprintf( 'Order %d: could not look up PaymentIntent: %s', $order->get_id(), $e->getMessage() )
				);
			}
		}

		return '';
	}

	/**
	 * Whether a string is a charge or payment ID usable as source_transaction.
	 *
	 * @param string $id ID.
	 * @return bool
	 */
	public static function is_charge_id( $id ) {
		return (bool) preg_match( '/^(ch|py)_[A-Za-z0-9]+$/', (string) $id );
	}

	/**
	 * Whether a failed request might still have succeeded at Stripe (timeout, 5xx,
	 * concurrent idempotent request). Those must be retried with the SAME idempotency
	 * key so Stripe returns the original result instead of creating a second transfer.
	 *
	 * @param \Throwable $e Exception from the Stripe library.
	 * @return bool
	 */
	public static function outcome_unknown( $e ) {
		if ( $e instanceof ApiConnectionException ) {
			return true;
		}
		if ( $e instanceof ApiErrorException ) {
			$status = (int) $e->getHttpStatus();
			return 0 === $status || 409 === $status || 429 === $status || $status >= 500;
		}
		return false;
	}

	/**
	 * Safe, short error text for notes and logs.
	 *
	 * @param \Throwable $e Exception.
	 * @return string
	 */
	public static function error_message( $e ) {
		if ( $e instanceof ApiConnectionException ) {
			return __( 'Could not reach Stripe (network error). A retry reuses the same request key, so it cannot create a duplicate transfer.', 'coinslice-split-transfers-for-woocommerce' );
		}
		$message = $e->getMessage();
		if ( $e instanceof ApiErrorException && $e->getStripeCode() ) {
			$message = $e->getStripeCode() . ': ' . $message;
		}
		return wp_strip_all_tags( substr( $message, 0, 300 ) );
	}
}
