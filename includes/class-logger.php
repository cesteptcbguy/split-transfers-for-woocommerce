<?php
/**
 * Level-gated wrapper around wc_get_logger(). Never pass payloads or secrets to it.
 *
 * @package SplitTransfersForWooCommerce
 */

namespace STFWC;

defined( 'ABSPATH' ) || exit;

/**
 * Logger.
 */
final class Logger {

	const SOURCE = 'coinslice-split-transfers-for-woocommerce';

	/**
	 * Severity rank; higher is more verbose.
	 */
	const LEVELS = array(
		'off'     => 0,
		'error'   => 1,
		'warning' => 2,
		'info'    => 3,
		'debug'   => 4,
	);

	/**
	 * Log an error.
	 *
	 * @param string $message Message.
	 * @param array  $context Extra context (no secrets).
	 */
	public static function error( $message, array $context = array() ) {
		self::log( 'error', $message, $context );
	}

	/**
	 * Log a warning.
	 *
	 * @param string $message Message.
	 * @param array  $context Extra context (no secrets).
	 */
	public static function warning( $message, array $context = array() ) {
		self::log( 'warning', $message, $context );
	}

	/**
	 * Log an informational message.
	 *
	 * @param string $message Message.
	 * @param array  $context Extra context (no secrets).
	 */
	public static function info( $message, array $context = array() ) {
		self::log( 'info', $message, $context );
	}

	/**
	 * Log a debug message.
	 *
	 * @param string $message Message.
	 * @param array  $context Extra context (no secrets).
	 */
	public static function debug( $message, array $context = array() ) {
		self::log( 'debug', $message, $context );
	}

	/**
	 * Write a line if the configured level allows it.
	 *
	 * @param string $level   One of the LEVELS keys except 'off'.
	 * @param string $message Message.
	 * @param array  $context Extra context.
	 */
	private static function log( $level, $message, array $context ) {
		$threshold = Settings::get( 'log_level' );
		$threshold = isset( self::LEVELS[ $threshold ] ) ? self::LEVELS[ $threshold ] : self::LEVELS['error'];
		if ( self::LEVELS[ $level ] > $threshold || ! function_exists( 'wc_get_logger' ) ) {
			return;
		}
		$context['source'] = self::SOURCE;
		wc_get_logger()->log( $level, $message, $context );
	}
}
