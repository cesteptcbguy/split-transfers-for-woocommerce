<?php
/**
 * Reads plugin settings. Secrets defined as constants in wp-config.php win over saved values.
 *
 * @package SplitTransfersForWooCommerce
 */

namespace STFWC;

defined( 'ABSPATH' ) || exit;

/**
 * Settings access.
 */
final class Settings {

	const OPTION = 'stfwc_settings';

	/**
	 * Secret setting key => wp-config constant name, per mode.
	 */
	const CONSTANTS = array(
		'test_secret_key'     => 'STFWC_TEST_SECRET_KEY',
		'live_secret_key'     => 'STFWC_LIVE_SECRET_KEY',
		'test_webhook_secret' => 'STFWC_TEST_WEBHOOK_SECRET',
		'live_webhook_secret' => 'STFWC_LIVE_WEBHOOK_SECRET',
	);

	/**
	 * Defaults for every stored setting.
	 *
	 * @return array<string,string>
	 */
	public static function defaults() {
		return array(
			'mode'                => 'test',
			'test_secret_key'     => '',
			'live_secret_key'     => '',
			'test_webhook_secret' => '',
			'live_webhook_secret' => '',
			'default_destination' => '',
			'log_level'           => 'error',
			'balance_fallback'    => 'yes',
			'reverse_on_refund'   => 'no',
		);
	}

	/**
	 * All saved settings merged over defaults (constants not applied).
	 *
	 * @return array<string,string>
	 */
	public static function stored() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * One setting, with wp-config constants applied to secrets.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	public static function get( $key ) {
		$constant = self::constant_for( $key );
		if ( $constant ) {
			return (string) constant( $constant );
		}
		$all = self::stored();
		return isset( $all[ $key ] ) ? (string) $all[ $key ] : '';
	}

	/**
	 * The wp-config constant that overrides a setting, if it is defined and non-empty.
	 *
	 * @param string $key Setting key.
	 * @return string Constant name, or '' when not overridden.
	 */
	public static function constant_for( $key ) {
		if ( ! isset( self::CONSTANTS[ $key ] ) ) {
			return '';
		}
		$name = self::CONSTANTS[ $key ];
		return ( defined( $name ) && '' !== (string) constant( $name ) ) ? $name : '';
	}

	/**
	 * Whether live mode is selected.
	 *
	 * @return bool
	 */
	public static function is_live() {
		return 'live' === self::get( 'mode' );
	}

	/**
	 * Secret API key for the active mode.
	 *
	 * @return string
	 */
	public static function secret_key() {
		return self::get( self::is_live() ? 'live_secret_key' : 'test_secret_key' );
	}

	/**
	 * Webhook signing secret for the active mode.
	 *
	 * @return string
	 */
	public static function webhook_secret() {
		return self::get( self::is_live() ? 'live_webhook_secret' : 'test_webhook_secret' );
	}

	/**
	 * Fallback connected account ID.
	 *
	 * @return string
	 */
	public static function default_destination() {
		return self::get( 'default_destination' );
	}

	/**
	 * Whether a value looks like a Stripe connected account ID.
	 *
	 * @param string $value Value to test.
	 * @return bool
	 */
	public static function is_account_id( $value ) {
		return (bool) preg_match( '/^acct_[A-Za-z0-9]{6,}$/', (string) $value );
	}

	/**
	 * Whether refunds should create transfer reversals.
	 *
	 * @return bool
	 */
	public static function reverse_on_refund() {
		return 'yes' === self::get( 'reverse_on_refund' );
	}

	/**
	 * Whether orders without a Stripe charge wait for balance.available.
	 *
	 * @return bool
	 */
	public static function balance_fallback() {
		return 'yes' === self::get( 'balance_fallback' );
	}
}
