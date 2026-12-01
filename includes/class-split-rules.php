<?php
/**
 * Resolves the split rule for an order line from product and variation meta.
 *
 * @package SplitTransfersForWooCommerce
 */

namespace STFWC;

defined( 'ABSPATH' ) || exit;

/**
 * Split rules.
 */
final class Split_Rules {

	const META_ENABLED        = '_stfwc_enabled';
	const META_TYPE           = '_stfwc_type';
	const META_AMOUNT         = '_stfwc_amount';
	const META_DESTINATION    = '_stfwc_destination';
	const META_VARIATION_MODE = '_stfwc_variation_mode';

	/**
	 * The rule that applies to a product or variation.
	 *
	 * A variation set to "parent" uses the parent product's rule; "custom" uses its own
	 * fields; "none" never splits.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return array{type:string,amount:float,destination:string}|null Null when no split applies.
	 */
	public static function for_product( $product ) {
		if ( ! $product instanceof \WC_Product ) {
			return null;
		}

		$source = $product;
		if ( $product->is_type( 'variation' ) ) {
			$mode = (string) $product->get_meta( self::META_VARIATION_MODE );
			if ( 'none' === $mode ) {
				return null;
			}
			if ( 'custom' !== $mode ) {
				$source = wc_get_product( $product->get_parent_id() );
				if ( ! $source || 'yes' !== $source->get_meta( self::META_ENABLED ) ) {
					return null;
				}
			}
		} elseif ( 'yes' !== $product->get_meta( self::META_ENABLED ) ) {
			return null;
		}

		$type   = 'fixed' === $source->get_meta( self::META_TYPE ) ? 'fixed' : 'percent';
		$amount = (float) wc_format_decimal( $source->get_meta( self::META_AMOUNT ) );
		if ( $amount <= 0 || ( 'percent' === $type && $amount > 100 ) ) {
			return null;
		}

		$destination = (string) $source->get_meta( self::META_DESTINATION );
		if ( ! Settings::is_account_id( $destination ) ) {
			$destination = Settings::default_destination();
		}

		return array(
			'type'        => $type,
			'amount'      => $amount,
			'destination' => $destination,
		);
	}

	/**
	 * The rule for an order line.
	 *
	 * @param \WC_Order_Item_Product $item Line item.
	 * @return array{type:string,amount:float,destination:string}|null
	 */
	public static function for_item( $item ) {
		if ( ! $item instanceof \WC_Order_Item_Product ) {
			return null;
		}
		$product = wc_get_product( $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id() );
		return $product ? self::for_product( $product ) : null;
	}

	/**
	 * Transfer amount for a line, in Stripe minor units of the order currency.
	 *
	 * Percentages apply to the line total after discounts, excluding tax, less any
	 * amount already refunded for that line. Fixed amounts are per unit and never
	 * exceed that line total.
	 *
	 * @param \WC_Order              $order Order.
	 * @param \WC_Order_Item_Product $item  Line item.
	 * @param array                  $rule  Rule from for_item().
	 * @return int
	 */
	public static function amount_for_item( \WC_Order $order, $item, array $rule ) {
		$line_total = max( 0, (float) $item->get_total() - (float) $order->get_total_refunded_for_item( $item->get_id() ) );

		if ( 'fixed' === $rule['type'] ) {
			$amount = min( $line_total, $rule['amount'] * max( 0, (int) $item->get_quantity() ) );
		} else {
			$amount = $line_total * $rule['amount'] / 100;
		}

		/**
		 * Filter the split amount (major units, order currency) before conversion.
		 *
		 * @param float                  $amount Amount to transfer.
		 * @param \WC_Order_Item_Product $item   Line item.
		 * @param array                  $rule   Resolved rule.
		 * @param \WC_Order              $order  Order.
		 */
		$amount = (float) apply_filters( 'stfwc_split_amount', $amount, $item, $rule, $order );

		return Money::to_minor( min( $amount, $line_total ), $order->get_currency() );
	}

	/**
	 * Whether any line in the order has a split rule.
	 *
	 * @param \WC_Order $order Order.
	 * @return bool
	 */
	public static function order_has_splits( \WC_Order $order ) {
		foreach ( $order->get_items() as $item ) {
			if ( self::for_item( $item ) ) {
				return true;
			}
		}
		return false;
	}
}
