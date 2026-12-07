<?php
/**
 * Creates Stripe Transfers for order lines that have a split rule.
 *
 * Primary path: a transfer tied to the order's charge with source_transaction, so
 * Stripe holds it until the charge's funds settle. Fallback (no charge found): the
 * line waits until a balance.available webhook shows enough funds in that currency.
 *
 * @package SplitTransfersForWooCommerce
 */

namespace STFWC;

defined( 'ABSPATH' ) || exit;

/**
 * Transfer processor.
 */
final class Transfer_Processor {

	const ACTION_ORDER   = 'stfwc_process_order';
	const ACTION_BALANCE = 'stfwc_process_balance_queue';
	const GROUP          = 'coinslice-split-transfers-for-woocommerce';

	/**
	 * Orders handled per balance.available run.
	 */
	const BALANCE_BATCH = 50;

	/**
	 * Queue an order for processing if it is paid and has split lines.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function maybe_queue( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order || ! self::should_process( $order ) ) {
			return;
		}
		$records = Transfer_Records::get( $order );

		// Lines left waiting when the order was dropped from the balance queue (for example, it was
		// cancelled) go back in the queue if the order is paid again.
		if ( 'yes' !== $order->get_meta( Transfer_Records::META_AWAITING ) && Transfer_Records::has_awaiting( $records ) ) {
			Transfer_Records::set( $order, $records );
			$order->save();
		}

		if ( ! Split_Rules::order_has_splits( $order ) ) {
			return;
		}
		foreach ( $order->get_items() as $item_id => $item ) {
			if ( ! isset( $records[ $item_id ] ) && Split_Rules::for_item( $item ) ) {
				self::enqueue_order( $order->get_id() );
				return;
			}
		}
	}

	/**
	 * Add a background job for an order.
	 *
	 * @param int $order_id Order ID.
	 * @param int $delay    Seconds to wait; 0 runs as soon as possible.
	 */
	public static function enqueue_order( $order_id, $delay = 0 ) {
		$args = array( 'order_id' => (int) $order_id );
		if ( $delay > 0 ) {
			as_schedule_single_action( time() + $delay, self::ACTION_ORDER, $args, self::GROUP );
		} else {
			as_enqueue_async_action( self::ACTION_ORDER, $args, self::GROUP, true );
		}
	}

	/**
	 * Action Scheduler callback for one order.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function run_order_job( $order_id ) {
		if ( 'locked' === self::process_order( (int) $order_id ) ) {
			self::enqueue_order( (int) $order_id, MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Action Scheduler callback after balance.available: pay waiting lines that now fit.
	 */
	public static function run_balance_job() {
		$available = null;
		$offset    = 0;
		$processed = 0;

		// Up to BALANCE_BATCH eligible orders per run, oldest first. Orders that are no longer
		// eligible (cancelled, failed, refunded…) leave the queue in process_order() and don't use up
		// the batch. Each page starts after the orders that are still queued, so the loop always moves
		// forward and ends.
		while ( $processed < self::BALANCE_BATCH ) {
			$order_ids = wc_get_orders(
				array(
					'limit'      => self::BALANCE_BATCH,
					'offset'     => $offset,
					'return'     => 'ids',
					'orderby'    => 'date',
					'order'      => 'ASC',
					'meta_key'   => Transfer_Records::META_AWAITING, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Small flagged set; removed once paid.
					'meta_value' => 'yes', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- See above.
				)
			);
			if ( empty( $order_ids ) ) {
				return;
			}

			if ( null === $available ) {
				$available = self::available_balance();
				if ( null === $available ) {
					return;
				}
			}

			foreach ( $order_ids as $order_id ) {
				if ( 'skipped' !== self::process_order( (int) $order_id, 0, $available ) ) {
					++$processed;
				}
				$order = wc_get_order( $order_id );
				if ( $order && 'yes' === $order->get_meta( Transfer_Records::META_AWAITING ) ) {
					++$offset; // Still queued, so later pages must skip it.
				}
				if ( $processed >= self::BALANCE_BATCH ) {
					return;
				}
			}
		}
	}

	/**
	 * Retry one line from the admin screen. Runs immediately.
	 *
	 * @param int $order_id Order ID.
	 * @param int $item_id  Line item ID.
	 * @return string Result: done, locked or skipped.
	 */
	public static function retry_item( $order_id, $item_id ) {
		$order     = wc_get_order( $order_id );
		$records   = $order ? Transfer_Records::get( $order ) : array();
		$available = null;
		if ( isset( $records[ $item_id ] ) && Transfer_Records::STATUS_AWAITING === $records[ $item_id ]['status'] ) {
			$available = self::available_balance();
		}
		return self::process_order( (int) $order_id, (int) $item_id, $available );
	}

	/**
	 * Available Stripe balance by lowercase currency, or null on error.
	 *
	 * @return array<string,int>|null
	 */
	private static function available_balance() {
		try {
			$balance = Stripe_Gateway::client()->balance->retrieve();
		} catch ( \Exception $e ) {
			Logger::error( 'Could not read Stripe balance: ' . Stripe_Gateway::error_message( $e ) );
			return null;
		}
		$available = array();
		foreach ( $balance->available as $entry ) {
			$available[ strtolower( $entry->currency ) ] = (int) $entry->amount;
		}
		return $available;
	}

	/**
	 * Whether an order should get transfers at all.
	 *
	 * @param \WC_Order $order Order.
	 * @return bool
	 */
	public static function should_process( \WC_Order $order ) {
		/**
		 * Filter whether an order is eligible for split transfers.
		 *
		 * @param bool      $eligible True for paid orders.
		 * @param \WC_Order $order    Order.
		 */
		return (bool) apply_filters( 'stfwc_should_process_order', $order->is_paid(), $order );
	}

	/**
	 * Create transfers for an order's lines, under the order lock.
	 *
	 * @param int        $order_id   Order ID.
	 * @param int        $retry_item Line item ID to retry if it failed; 0 for none.
	 * @param array|null $available  Balance by currency when paying waiting lines; updated as funds are used.
	 * @return string done, locked or skipped.
	 */
	public static function process_order( $order_id, $retry_item = 0, &$available = null ) {
		$token = Order_Lock::acquire( $order_id );
		if ( '' === $token ) {
			Logger::debug( sprintf( 'Order %d is locked by another process.', $order_id ) );
			return 'locked';
		}

		try {
			$order = wc_get_order( $order_id );
			if ( ! $order instanceof \WC_Order ) {
				return 'skipped';
			}
			if ( ! self::should_process( $order ) ) {
				self::leave_balance_queue( $order );
				return 'skipped';
			}

			$records   = Transfer_Records::get( $order );
			$charge_id = null;

			foreach ( $order->get_items() as $item_id => $item ) {
				$record = isset( $records[ $item_id ] ) ? $records[ $item_id ] : null;
				$status = $record ? $record['status'] : '';

				if ( Transfer_Records::STATUS_PAID === $status || Transfer_Records::STATUS_SKIPPED === $status ) {
					continue;
				}
				if ( Transfer_Records::STATUS_FAILED === $status && (int) $item_id !== (int) $retry_item ) {
					continue;
				}
				if ( Transfer_Records::STATUS_AWAITING === $status && null === $available && (int) $item_id !== (int) $retry_item ) {
					continue;
				}

				$record = self::prepare_record( $order, $item, $record );
				if ( ! $record ) {
					continue;
				}

				if ( Transfer_Records::STATUS_SKIPPED !== $record['status'] ) {
					$record = self::attempt( $order, $item, $record, $charge_id, $available );
				}

				$records[ $item_id ] = $record;
				Transfer_Records::set( $order, $records );
				$order->save(); // Save per line so a crash can't lose a created transfer's record.
			}

			return 'done';
		} finally {
			Order_Lock::release( $order_id, $token );
		}
	}

	/**
	 * Take an order that is no longer eligible out of the balance queue. Its records keep their
	 * status, so maybe_queue() can put it back if the order is paid again.
	 *
	 * @param \WC_Order $order Order.
	 */
	private static function leave_balance_queue( \WC_Order $order ) {
		if ( 'yes' !== $order->get_meta( Transfer_Records::META_AWAITING ) ) {
			return;
		}
		$order->delete_meta_data( Transfer_Records::META_AWAITING );
		$order->save();
		Logger::info( sprintf( 'Order %d is no longer eligible (status: %s); removed from the balance queue.', $order->get_id(), $order->get_status() ) );
	}

	/**
	 * Build or refresh the record for a line that hasn't been paid yet.
	 *
	 * @param \WC_Order              $order  Order.
	 * @param \WC_Order_Item_Product $item   Line.
	 * @param array|null             $record Existing record.
	 * @return array|null Null when the line has no split rule and no record.
	 */
	private static function prepare_record( \WC_Order $order, $item, $record ) {
		$rule = Split_Rules::for_item( $item );
		if ( ! $rule && ! $record ) {
			return null;
		}

		if ( ! $record ) {
			$record = array(
				'item_id'     => $item->get_id(),
				'name'        => $item->get_name(),
				'status'      => '',
				'amount'      => 0,
				'currency'    => strtolower( $order->get_currency() ),
				'destination' => '',
				'transfer_id' => '',
				'source'      => '',
				'attempt'     => 1,
				'reuse_key'   => false,
				'error'       => '',
				'reversed'    => 0,
				'livemode'    => Settings::is_live(),
				'updated'     => time(),
			);
		}

		// Settings or product rules may have been fixed since a failure; use current values.
		if ( $rule ) {
			$record['amount']      = Split_Rules::amount_for_item( $order, $item, $rule );
			$record['destination'] = $rule['destination'];
		}

		if ( $record['amount'] <= 0 ) {
			$record['status'] = Transfer_Records::STATUS_SKIPPED;
			$record['error']  = __( 'Split amount is zero.', 'coinslice-split-transfers-for-woocommerce' );
		}

		return $record;
	}

	/**
	 * Try one transfer.
	 *
	 * @param \WC_Order              $order     Order.
	 * @param \WC_Order_Item_Product $item      Line.
	 * @param array                  $record    Record.
	 * @param string|null            $charge_id Charge ID cache for this order (null = not looked up yet).
	 * @param array|null             $available Balance by currency in fallback mode.
	 * @return array Updated record.
	 */
	private static function attempt( \WC_Order $order, $item, array $record, &$charge_id, &$available ) {
		$order_id = $order->get_id();
		$previous = $record['status'];

		// A definite failure stored its result under the old key at Stripe, so a retry needs a new key.
		// An unknown outcome (timeout, 5xx) reuses the key, so Stripe returns the original transfer if it exists.
		if ( Transfer_Records::STATUS_FAILED === $previous && empty( $record['reuse_key'] ) ) {
			++$record['attempt'];
		}
		$record['updated'] = time();

		if ( ! Settings::is_account_id( $record['destination'] ) ) {
			return self::fail( $order, $record, __( 'No valid connected account ID. Set one on the product or in the plugin settings.', 'coinslice-split-transfers-for-woocommerce' ), false );
		}

		try {
			if ( null === $charge_id ) {
				$charge_id = Stripe_Gateway::find_charge_id( $order );
			}

			$params = array(
				'amount'         => (int) $record['amount'],
				'currency'       => $record['currency'],
				'destination'    => $record['destination'],
				'transfer_group' => 'order_' . $order_id,
				'description'    => sprintf( 'Order %s: %s', $order->get_order_number(), $record['name'] ),
				'metadata'       => array(
					'order_id'      => $order_id,
					'order_item_id' => $record['item_id'],
					'site'          => home_url(),
				),
			);

			if ( '' !== $charge_id ) {
				$params['source_transaction'] = $charge_id;
			} elseif ( null === $available ) {
				if ( ! Settings::balance_fallback() ) {
					return self::fail( $order, $record, __( 'No Stripe charge was found for this order, and the balance fallback is turned off.', 'coinslice-split-transfers-for-woocommerce' ), false );
				}
				if ( Transfer_Records::STATUS_AWAITING !== $previous ) {
					$order->add_order_note(
						sprintf(
							/* translators: 1: amount, 2: product name */
							__( 'Split transfer of %1$s for "%2$s" is waiting: no Stripe charge was found on this order, so it will be paid from the Stripe balance once enough is available.', 'coinslice-split-transfers-for-woocommerce' ),
							Money::format( $record['amount'], $record['currency'] ),
							$record['name']
						)
					);
					Logger::info( sprintf( 'Order %d item %d: no charge found; waiting for balance.available.', $order_id, $record['item_id'] ) );
				}
				$record['status'] = Transfer_Records::STATUS_AWAITING;
				$record['error']  = '';
				return $record;
			} else {
				$have = isset( $available[ $record['currency'] ] ) ? $available[ $record['currency'] ] : 0;
				if ( $have < $record['amount'] ) {
					Logger::debug( sprintf( 'Order %d item %d: not enough available %s balance yet.', $order_id, $record['item_id'], strtoupper( $record['currency'] ) ) );
					$record['status'] = Transfer_Records::STATUS_AWAITING;
					return $record;
				}
			}

			$key      = sprintf( 'stfwc-%d-%d-%d', $order_id, $record['item_id'], $record['attempt'] );
			$transfer = Stripe_Gateway::client()->transfers->create( $params, array( 'idempotency_key' => $key ) );
		} catch ( \Exception $e ) {
			return self::fail( $order, $record, Stripe_Gateway::error_message( $e ), Stripe_Gateway::outcome_unknown( $e ) );
		}

		if ( '' === $charge_id && is_array( $available ) ) {
			$available[ $record['currency'] ] -= (int) $record['amount'];
		}

		$record['status']      = Transfer_Records::STATUS_PAID;
		$record['transfer_id'] = $transfer->id;
		$record['source']      = $charge_id;
		$record['livemode']    = (bool) $transfer->livemode;
		$record['error']       = '';
		$record['reuse_key']   = false;

		$order->add_order_note(
			sprintf(
				/* translators: 1: amount, 2: connected account ID, 3: product name, 4: Stripe transfer ID */
				__( 'Split transfer of %1$s to %2$s for "%3$s" created. Transfer ID: %4$s', 'coinslice-split-transfers-for-woocommerce' ),
				Money::format( $record['amount'], $record['currency'] ),
				$record['destination'],
				$record['name'],
				$transfer->id
			)
		);
		Logger::info( sprintf( 'Order %d item %d: transfer %s created.', $order_id, $record['item_id'], $transfer->id ) );

		return $record;
	}

	/**
	 * Mark a record failed and note it on the order.
	 *
	 * @param \WC_Order $order     Order.
	 * @param array     $record    Record.
	 * @param string    $message   Error text.
	 * @param bool      $reuse_key Whether the next try must reuse this attempt's idempotency key.
	 * @return array
	 */
	private static function fail( \WC_Order $order, array $record, $message, $reuse_key ) {
		$record['status']    = Transfer_Records::STATUS_FAILED;
		$record['error']     = $message;
		$record['reuse_key'] = (bool) $reuse_key;

		$order->add_order_note(
			sprintf(
				/* translators: 1: amount, 2: product name, 3: error message, ending with a period */
				__( 'Split transfer of %1$s for "%2$s" failed: %3$s You can retry it from the Split Transfers box.', 'coinslice-split-transfers-for-woocommerce' ),
				Money::format( $record['amount'], $record['currency'] ),
				$record['name'],
				Transfer_Records::as_sentence( $message )
			)
		);
		Logger::error( sprintf( 'Order %d item %d: transfer failed: %s', $order->get_id(), $record['item_id'], $message ) );

		return $record;
	}
}
