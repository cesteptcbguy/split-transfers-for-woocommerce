<?php
/**
 * Per-order mutex so overlapping jobs and webhooks can't transfer twice.
 *
 * Uses an INSERT IGNORE on the options table (the pattern core uses in
 * WP_Upgrader::create_lock), which is atomic in MySQL. The object cache is
 * bypassed on purpose: a cached read can't be trusted for a lock.
 *
 * @package SplitTransfersForWooCommerce
 */

namespace STFWC;

defined( 'ABSPATH' ) || exit;

/**
 * Order lock.
 */
final class Order_Lock {

	const PREFIX = 'stfwc_lock_';

	/**
	 * Seconds after which an abandoned lock may be taken over.
	 */
	const TIMEOUT = 300;

	/**
	 * Try to take the lock.
	 *
	 * @param int $order_id Order ID.
	 * @return string Token to pass to release(), or '' if another process holds it.
	 */
	public static function acquire( $order_id ) {
		global $wpdb;

		$name  = self::PREFIX . absint( $order_id );
		$token = ( time() + self::TIMEOUT ) . '|' . wp_generate_password( 20, false );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic lock; must not go through the object cache.
		$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, $token ) );
		if ( $inserted ) {
			return $token;
		}

		// Take over a lock whose holder died, atomically: only one process can match the old value.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lock state must be read from the database.
		$current = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
		$expires = (int) strtok( $current, '|' );
		if ( '' !== $current && $expires < time() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare-and-swap on the lock row.
			$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $token, $name, $current ) );
			if ( $updated ) {
				Logger::warning( sprintf( 'Order %d: took over an expired lock.', $order_id ) );
				return $token;
			}
		}

		return '';
	}

	/**
	 * Release a lock this process holds.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $token    Token from acquire().
	 */
	public static function release( $order_id, $token ) {
		global $wpdb;
		if ( '' === $token ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only delete our own lock row.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::PREFIX . absint( $order_id ), $token ) );
	}
}
