<?php
/**
 * Optional proportional transfer reversals when an order is refunded.
 *
 * @package SplitTransfersForWooCommerce
 */

namespace STFWC;

defined( 'ABSPATH' ) || exit;

/**
 * Refund handler.
 */
final class Refund_Handler {

	const ACTION = 'stfwc_process_refund';

	/**
	 * Queue reversal work for a new refund (woocommerce_order_refunded).
	 *
	 * @param int $order_id  Order ID.
	 * @param int $refund_id Refund ID.
	 */
	public static function on_refund( $order_id, $refund_id ) {
		if ( ! Settings::reverse_on_refund() ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order || ! self::has_paid_transfers( $order ) ) {
			return;
		}
		self::enqueue( $order_id, $refund_id );
	}

	/**
	 * Add a background job.
	 *
	 * @param int $order_id  Order ID.
	 * @param int $refund_id Refund ID.
	 * @param int $delay     Seconds to wait.
	 */
	private static function enqueue( $order_id, $refund_id, $delay = 0 ) {
		$args = array(
			'order_id'  => (int) $order_id,
			'refund_id' => (int) $refund_id,
		);
		if ( $delay > 0 ) {
			as_schedule_single_action( time() + $delay, self::ACTION, $args, Transfer_Processor::GROUP );
		} else {
			as_enqueue_async_action( self::ACTION, $args, Transfer_Processor::GROUP, true );
		}
	}

	/**
	 * Whether the order has any transfer that could be reversed.
	 *
	 * @param \WC_Order $order Order.
	 * @return bool
	 */
	private static function has_paid_transfers( \WC_Order $order ) {
		foreach ( Transfer_Records::get( $order ) as $record ) {
			if ( Transfer_Records::STATUS_PAID === $record['status'] && (int) $record['reversed'] < (int) $record['amount'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Action Scheduler callback: reverse the refunded share of each transfer.
	 *
	 * @param int $order_id  Order ID.
	 * @param int $refund_id Refund ID.
	 */
	public static function run_job( $order_id, $refund_id ) {
		$order_id  = (int) $order_id;
		$refund_id = (int) $refund_id;

		$token = Order_Lock::acquire( $order_id );
		if ( '' === $token ) {
			self::enqueue( $order_id, $refund_id, MINUTE_IN_SECONDS );
			return;
		}

		try {
			$order  = wc_get_order( $order_id );
			$refund = wc_get_order( $refund_id );
			if ( ! $order instanceof \WC_Order || ! $refund instanceof \WC_Order_Refund ) {
				return;
			}

			$records = Transfer_Records::get( $order );
			$amounts = self::reversal_amounts( $order, $refund, $records );

			foreach ( $amounts as $item_id => $amount ) {
				$records[ $item_id ] = self::reverse( $order, $refund_id, $records[ $item_id ], $amount );
				Transfer_Records::set( $order, $records );
				$order->save();
			}
		} finally {
			Order_Lock::release( $order_id, $token );
		}
	}

	/**
	 * Reversals that are queued but haven't run yet, for display. Uses the same amounts the job will.
	 *
	 * @param \WC_Order $order Order.
	 * @return array<int,int> Item ID => minor units waiting to be reversed.
	 */
	public static function pending_reversals( \WC_Order $order ) {
		$pending = array();
		if ( ! Settings::reverse_on_refund() ) {
			return $pending;
		}
		$records = Transfer_Records::get( $order );
		foreach ( $order->get_refunds() as $refund ) {
			$args = array(
				'order_id'  => (int) $order->get_id(),
				'refund_id' => (int) $refund->get_id(),
			);
			if ( ! as_has_scheduled_action( self::ACTION, $args, Transfer_Processor::GROUP ) ) {
				continue;
			}
			foreach ( self::reversal_amounts( $order, $refund, $records ) as $item_id => $amount ) {
				$left                = (int) $records[ $item_id ]['amount'] - (int) $records[ $item_id ]['reversed'];
				$pending[ $item_id ] = min( $left, ( isset( $pending[ $item_id ] ) ? $pending[ $item_id ] : 0 ) + $amount );
			}
		}
		return $pending;
	}

	/**
	 * Work out how much of each transfer to reverse for this refund.
	 *
	 * Full refund: everything not yet reversed. Refund with line items: each line's
	 * refunded share of its total. Amount-only refund: the refund's share of the order total.
	 *
	 * @param \WC_Order        $order   Order.
	 * @param \WC_Order_Refund $refund  Refund.
	 * @param array            $records Transfer records.
	 * @return array<int,int> Item ID => minor units to reverse.
	 */
	private static function reversal_amounts( \WC_Order $order, \WC_Order_Refund $refund, array $records ) {
		$fully_refunded = $order->get_remaining_refund_amount() <= 0;

		$refunded_lines = array();
		foreach ( $refund->get_items() as $refund_item ) {
			$original_id = (int) $refund_item->get_meta( '_refunded_item_id' );
			if ( $original_id && abs( (float) $refund_item->get_total() ) > 0 ) {
				$refunded_lines[ $original_id ] = ( isset( $refunded_lines[ $original_id ] ) ? $refunded_lines[ $original_id ] : 0 ) + abs( (float) $refund_item->get_total() );
			}
		}

		$order_total = (float) $order->get_total();
		$refund_id   = $refund->get_id();
		$amounts     = array();

		foreach ( $records as $item_id => $record ) {
			if ( Transfer_Records::STATUS_PAID !== $record['status'] || isset( $record['refunds'][ $refund_id ] ) ) {
				continue;
			}
			$remaining = (int) $record['amount'] - (int) $record['reversed'];
			if ( $remaining <= 0 ) {
				continue;
			}

			if ( $fully_refunded ) {
				$amount = $remaining;
			} elseif ( $refunded_lines ) {
				$item       = $order->get_item( $item_id );
				$line_total = $item ? (float) $item->get_total() : 0;
				if ( ! isset( $refunded_lines[ $item_id ] ) || $line_total <= 0 ) {
					continue;
				}
				$amount = (int) round( (int) $record['amount'] * min( 1, $refunded_lines[ $item_id ] / $line_total ) );
			} else {
				if ( $order_total <= 0 ) {
					continue;
				}
				$amount = (int) round( (int) $record['amount'] * min( 1, (float) $refund->get_amount() / $order_total ) );
			}

			$amount = Money::normalize( min( $amount, $remaining ), $record['currency'] );
			if ( $amount > 0 ) {
				$amounts[ $item_id ] = $amount;
			}
		}

		return $amounts;
	}

	/**
	 * Create one reversal.
	 *
	 * @param \WC_Order $order     Order.
	 * @param int       $refund_id Refund ID.
	 * @param array     $record    Transfer record.
	 * @param int       $amount    Minor units to reverse.
	 * @return array Updated record.
	 */
	private static function reverse( \WC_Order $order, $refund_id, array $record, $amount ) {
		$formatted = Money::format( $amount, $record['currency'] );
		try {
			$reversal = Stripe_Gateway::client()->transfers->createReversal(
				$record['transfer_id'],
				array(
					'amount'   => $amount,
					'metadata' => array(
						'order_id'  => $order->get_id(),
						'refund_id' => $refund_id,
					),
				),
				array( 'idempotency_key' => sprintf( 'stfwc-rev-%d-%d', $refund_id, $record['item_id'] ) )
			);
		} catch ( \Exception $e ) {
			$message = Stripe_Gateway::error_message( $e );
			$order->add_order_note(
				sprintf(
					/* translators: 1: amount, 2: Stripe transfer ID, 3: error message, ending with a period */
					__( 'Reversal of %1$s from split transfer %2$s failed: %3$s Reverse it in the Stripe Dashboard if needed.', 'coinslice-split-transfers-for-woocommerce' ),
					$formatted,
					$record['transfer_id'],
					Transfer_Records::as_sentence( $message )
				)
			);
			Logger::error( sprintf( 'Order %d refund %d: reversal of %s failed: %s', $order->get_id(), $refund_id, $record['transfer_id'], $message ) );
			return $record;
		}

		$record['reversed']                    = (int) $record['reversed'] + $amount;
		$record['refunds'][ (int) $refund_id ] = $reversal->id;

		$order->add_order_note(
			sprintf(
				/* translators: 1: amount, 2: Stripe transfer ID, 3: Stripe reversal ID */
				__( 'Reversed %1$s of split transfer %2$s after a refund. Reversal ID: %3$s', 'coinslice-split-transfers-for-woocommerce' ),
				$formatted,
				$record['transfer_id'],
				$reversal->id
			)
		);
		Logger::info( sprintf( 'Order %d refund %d: reversal %s created.', $order->get_id(), $refund_id, $reversal->id ) );

		return $record;
	}
}
