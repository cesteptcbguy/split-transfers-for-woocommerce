<?php
/**
 * Per-line transfer state, stored on the order (HPOS-safe via WC_Order meta API).
 *
 * @package SplitTransfersForWooCommerce
 */

namespace STFWC;

defined( 'ABSPATH' ) || exit;

/**
 * Transfer records.
 */
final class Transfer_Records {

	const META          = '_stfwc_transfers';
	const META_AWAITING = '_stfwc_awaiting_balance';

	const STATUS_AWAITING = 'awaiting_balance';
	const STATUS_PAID     = 'paid';
	const STATUS_FAILED   = 'failed';
	const STATUS_SKIPPED  = 'skipped';

	/**
	 * All records for an order, keyed by line item ID.
	 *
	 * @param \WC_Order $order Order.
	 * @return array<int,array>
	 */
	public static function get( \WC_Order $order ) {
		$records = $order->get_meta( self::META );
		return is_array( $records ) ? $records : array();
	}

	/**
	 * Store records and keep the awaiting-balance flag in sync. Does not save the order.
	 *
	 * @param \WC_Order $order   Order.
	 * @param array     $records Records keyed by item ID.
	 */
	public static function set( \WC_Order $order, array $records ) {
		$order->update_meta_data( self::META, $records );

		if ( self::has_awaiting( $records ) ) {
			$order->update_meta_data( self::META_AWAITING, 'yes' );
		} else {
			$order->delete_meta_data( self::META_AWAITING );
		}
	}

	/**
	 * Whether any record is waiting for available balance.
	 *
	 * @param array $records Records keyed by item ID.
	 * @return bool
	 */
	public static function has_awaiting( array $records ) {
		foreach ( $records as $record ) {
			if ( self::STATUS_AWAITING === $record['status'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Human label for a status.
	 *
	 * @param string $status Status key.
	 * @return string
	 */
	public static function label( $status ) {
		$labels = array(
			self::STATUS_AWAITING => __( 'Waiting for available balance', 'coinslice-split-transfers-for-woocommerce' ),
			self::STATUS_PAID     => __( 'Transferred', 'coinslice-split-transfers-for-woocommerce' ),
			self::STATUS_FAILED   => __( 'Failed', 'coinslice-split-transfers-for-woocommerce' ),
			self::STATUS_SKIPPED  => __( 'Skipped', 'coinslice-split-transfers-for-woocommerce' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * End a message with exactly one sentence mark, so notes can follow it with another sentence.
	 *
	 * @param string $message Message, with or without a closing period.
	 * @return string
	 */
	public static function as_sentence( $message ) {
		$message = trim( (string) $message );
		if ( '' === $message || preg_match( '/[.!?…]$/u', $message ) ) {
			return $message;
		}
		return $message . '.';
	}

	/**
	 * Timestamp in the site's timezone for notes and the meta box.
	 *
	 * @param int|null $timestamp Unix timestamp; now when null.
	 * @return string
	 */
	public static function format_time( $timestamp = null ) {
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) . ' T';
		return (string) wp_date( $format, null === $timestamp ? time() : (int) $timestamp, wp_timezone() );
	}
}
