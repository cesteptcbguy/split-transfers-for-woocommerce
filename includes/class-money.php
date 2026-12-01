<?php
/**
 * Converts between store amounts and Stripe's smallest-currency-unit integers.
 *
 * @package SplitTransfersForWooCommerce
 */

namespace STFWC;

defined( 'ABSPATH' ) || exit;

/**
 * Money helpers.
 */
final class Money {

	/**
	 * Currencies Stripe treats as having no minor unit.
	 *
	 * @see https://docs.stripe.com/currencies#zero-decimal
	 */
	const ZERO_DECIMAL = array( 'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' );

	/**
	 * Currencies with three decimals; Stripe requires the last digit to be 0.
	 *
	 * @see https://docs.stripe.com/currencies#three-decimal
	 */
	const THREE_DECIMAL = array( 'BHD', 'JOD', 'KWD', 'OMR', 'TND' );

	/**
	 * Decimal places Stripe uses for a currency.
	 *
	 * @param string $currency ISO code.
	 * @return int
	 */
	public static function decimals( $currency ) {
		$currency = strtoupper( $currency );
		if ( in_array( $currency, self::ZERO_DECIMAL, true ) ) {
			return 0;
		}
		return in_array( $currency, self::THREE_DECIMAL, true ) ? 3 : 2;
	}

	/**
	 * Store amount to Stripe integer amount, rounded down to what Stripe accepts.
	 *
	 * @param float  $amount   Amount in major units.
	 * @param string $currency ISO code.
	 * @return int
	 */
	public static function to_minor( $amount, $currency ) {
		return self::normalize( (int) round( (float) $amount * pow( 10, self::decimals( $currency ) ) ), $currency );
	}

	/**
	 * Make a minor-unit amount valid for Stripe: non-negative, and a multiple of 10
	 * for three-decimal currencies.
	 *
	 * @param int    $minor    Amount in minor units.
	 * @param string $currency ISO code.
	 * @return int
	 */
	public static function normalize( $minor, $currency ) {
		$minor = (int) $minor;
		if ( in_array( strtoupper( $currency ), self::THREE_DECIMAL, true ) ) {
			$minor = (int) ( floor( $minor / 10 ) * 10 );
		}
		return max( 0, $minor );
	}

	/**
	 * Stripe integer amount to major units.
	 *
	 * @param int    $minor    Amount in minor units.
	 * @param string $currency ISO code.
	 * @return float
	 */
	public static function to_major( $minor, $currency ) {
		return (int) $minor / pow( 10, self::decimals( $currency ) );
	}

	/**
	 * Plain-text formatted amount for notes and admin tables, e.g. "$12.50".
	 *
	 * @param int    $minor    Amount in minor units.
	 * @param string $currency ISO code.
	 * @return string
	 */
	public static function format( $minor, $currency ) {
		return html_entity_decode(
			wp_strip_all_tags(
				wc_price(
					self::to_major( $minor, $currency ),
					array(
						'currency' => strtoupper( $currency ),
						'decimals' => self::decimals( $currency ),
					)
				)
			),
			ENT_QUOTES,
			'UTF-8'
		);
	}
}
