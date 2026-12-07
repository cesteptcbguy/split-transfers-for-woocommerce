<?php
/**
 * WooCommerce > Split Transfers settings screen.
 *
 * @package SplitTransfersForWooCommerce
 */

namespace STFWC;

defined( 'ABSPATH' ) || exit;

/**
 * Settings page.
 */
final class Settings_Page {

	const SLUG  = 'coinslice-split-transfers-for-woocommerce';
	const GROUP = 'stfwc_settings_group';

	/**
	 * Add the submenu (admin_menu).
	 */
	public static function add_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Split Transfers', 'coinslice-split-transfers-for-woocommerce' ),
			__( 'Split Transfers', 'coinslice-split-transfers-for-woocommerce' ),
			'manage_woocommerce',
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Register the option (admin_init).
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'default'           => Settings::defaults(),
			)
		);
	}

	/**
	 * Let shop managers save through options.php (option_page_capability_{group}).
	 *
	 * @return string
	 */
	public static function capability() {
		return 'manage_woocommerce';
	}

	/**
	 * Add a Settings link on the Plugins screen.
	 *
	 * @param array $links Action links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ),
				esc_html__( 'Settings', 'coinslice-split-transfers-for-woocommerce' )
			)
		);
		return $links;
	}

	/**
	 * Sanitize and validate submitted settings.
	 *
	 * Blank secret fields keep the saved value, so secrets never have to be echoed back
	 * into the page. A "remove" checkbox clears one.
	 *
	 * @param mixed $input Raw input.
	 * @return array<string,string>
	 */
	public static function sanitize( $input ) {
		$old   = Settings::stored();
		$input = is_array( $input ) ? wp_unslash( $input ) : array();
		$clean = $old;

		$clean['mode'] = ( isset( $input['mode'] ) && 'live' === $input['mode'] ) ? 'live' : 'test';

		$prefixes = array(
			'test_secret_key'     => array( 'sk_test_', 'rk_test_' ),
			'live_secret_key'     => array( 'sk_live_', 'rk_live_' ),
			'test_webhook_secret' => array( 'whsec_' ),
			'live_webhook_secret' => array( 'whsec_' ),
		);
		foreach ( $prefixes as $key => $allowed ) {
			if ( ! empty( $input[ 'clear_' . $key ] ) ) {
				$clean[ $key ] = '';
				continue;
			}
			$value = isset( $input[ $key ] ) ? trim( sanitize_text_field( $input[ $key ] ) ) : '';
			if ( '' === $value ) {
				continue;
			}
			$ok = false;
			foreach ( $allowed as $prefix ) {
				$ok = $ok || 0 === strpos( $value, $prefix );
			}
			if ( $ok ) {
				$clean[ $key ] = $value;
			} else {
				add_settings_error(
					Settings::OPTION,
					'stfwc_' . $key,
					sprintf(
						/* translators: 1: field name, 2: expected prefixes */
						__( '%1$s was not saved: it should start with %2$s.', 'coinslice-split-transfers-for-woocommerce' ),
						self::field_label( $key ),
						implode( ' / ', $allowed )
					)
				);
			}
		}

		$destination = isset( $input['default_destination'] ) ? trim( sanitize_text_field( $input['default_destination'] ) ) : '';
		if ( '' === $destination || Settings::is_account_id( $destination ) ) {
			$clean['default_destination'] = $destination;
		} else {
			add_settings_error( Settings::OPTION, 'stfwc_destination', __( 'Default connected account was not saved: it should look like acct_1234…', 'coinslice-split-transfers-for-woocommerce' ) );
		}

		$level              = isset( $input['log_level'] ) ? sanitize_key( $input['log_level'] ) : 'error';
		$clean['log_level'] = isset( Logger::LEVELS[ $level ] ) ? $level : 'error';

		$clean['balance_fallback']  = self::checkbox( $input, 'balance_fallback' );
		$clean['reverse_on_refund'] = self::checkbox( $input, 'reverse_on_refund' );

		return $clean;
	}

	/**
	 * Read a checkbox as yes/no. An unchecked box is absent from the form, so it saves as no.
	 *
	 * The first save of a new option runs sanitize twice (update_option() hands the cleaned value
	 * to add_option(), which sanitizes it again), so a stored "no" must also read as off.
	 *
	 * @param array  $input Submitted (or already sanitized) settings.
	 * @param string $key   Setting key.
	 * @return string yes or no.
	 */
	private static function checkbox( array $input, $key ) {
		if ( ! isset( $input[ $key ] ) ) {
			return 'no';
		}
		return in_array( (string) $input[ $key ], array( '1', 'yes' ), true ) ? 'yes' : 'no';
	}

	/**
	 * Translated label for a secret field.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	private static function field_label( $key ) {
		$labels = array(
			'test_secret_key'     => __( 'Test secret key', 'coinslice-split-transfers-for-woocommerce' ),
			'live_secret_key'     => __( 'Live secret key', 'coinslice-split-transfers-for-woocommerce' ),
			'test_webhook_secret' => __( 'Test webhook signing secret', 'coinslice-split-transfers-for-woocommerce' ),
			'live_webhook_secret' => __( 'Live webhook signing secret', 'coinslice-split-transfers-for-woocommerce' ),
		);
		return isset( $labels[ $key ] ) ? $labels[ $key ] : $key;
	}

	/**
	 * Render the page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$settings = Settings::stored();
		$name     = Settings::OPTION;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'CoinSlice Split Transfers for WooCommerce', 'coinslice-split-transfers-for-woocommerce' ); ?></h1>
			<?php
			// Core prints these only on Settings screens (options-head.php), not under the WooCommerce menu.
			settings_errors();
			?>
			<p><?php esc_html_e( 'Sends part of each sale to a Stripe Connect account. Set the split on each product under Product data › Split Transfers.', 'coinslice-split-transfers-for-woocommerce' ); ?></p>

			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>

				<h2><?php esc_html_e( 'Stripe account', 'coinslice-split-transfers-for-woocommerce' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Use the keys of the Stripe Connect platform account that takes your store\'s payments. Any key can instead be defined as a constant in wp-config.php; a constant overrides the value saved here.', 'coinslice-split-transfers-for-woocommerce' ); ?>
				</p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Mode', 'coinslice-split-transfers-for-woocommerce' ); ?></th>
						<td>
							<fieldset>
								<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[mode]" value="test" <?php checked( 'live' !== $settings['mode'] ); ?> /> <?php esc_html_e( 'Test', 'coinslice-split-transfers-for-woocommerce' ); ?></label><br />
								<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[mode]" value="live" <?php checked( 'live', $settings['mode'] ); ?> /> <?php esc_html_e( 'Live', 'coinslice-split-transfers-for-woocommerce' ); ?></label>
							</fieldset>
						</td>
					</tr>
					<?php
					foreach ( array_keys( Settings::CONSTANTS ) as $key ) {
						self::render_secret_row( $key, $settings[ $key ] );
					}
					?>
				</table>

				<h2><?php esc_html_e( 'Webhook', 'coinslice-split-transfers-for-woocommerce' ); ?></h2>
				<p>
					<?php esc_html_e( 'Only needed for the balance fallback. In the Stripe Dashboard, add an endpoint with this URL and the balance.available event, then paste its signing secret above.', 'coinslice-split-transfers-for-woocommerce' ); ?>
				</p>
				<p><code><?php echo esc_html( Webhook_Controller::url() ); ?></code></p>

				<h2><?php esc_html_e( 'Transfers', 'coinslice-split-transfers-for-woocommerce' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="stfwc-default-destination"><?php esc_html_e( 'Default connected account', 'coinslice-split-transfers-for-woocommerce' ); ?></label></th>
						<td>
							<input type="text" class="regular-text code" id="stfwc-default-destination" name="<?php echo esc_attr( $name ); ?>[default_destination]" value="<?php echo esc_attr( $settings['default_destination'] ); ?>" placeholder="acct_…" autocomplete="off" />
							<p class="description"><?php esc_html_e( 'Used when a product doesn\'t name its own connected account.', 'coinslice-split-transfers-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Balance fallback', 'coinslice-split-transfers-for-woocommerce' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[balance_fallback]" value="1" <?php checked( 'yes', $settings['balance_fallback'] ); ?> /> <?php esc_html_e( 'When an order\'s Stripe charge can\'t be found, pay the transfer from the Stripe balance once enough is available', 'coinslice-split-transfers-for-woocommerce' ); ?></label>
							<p class="description"><?php esc_html_e( 'Normally each transfer is tied to the order\'s charge, and Stripe releases it when that payment settles. The fallback needs the webhook above.', 'coinslice-split-transfers-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Refunds', 'coinslice-split-transfers-for-woocommerce' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[reverse_on_refund]" value="1" <?php checked( 'yes', $settings['reverse_on_refund'] ); ?> /> <?php esc_html_e( 'Reverse the matching share of a transfer when an order is refunded', 'coinslice-split-transfers-for-woocommerce' ); ?></label>
							<p class="description"><?php esc_html_e( 'Off: refunds come out of your platform balance and the connected account keeps its transfer.', 'coinslice-split-transfers-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="stfwc-log-level"><?php esc_html_e( 'Log level', 'coinslice-split-transfers-for-woocommerce' ); ?></label></th>
						<td>
							<select id="stfwc-log-level" name="<?php echo esc_attr( $name ); ?>[log_level]">
								<?php
								$levels = array(
									'off'     => __( 'Off', 'coinslice-split-transfers-for-woocommerce' ),
									'error'   => __( 'Errors', 'coinslice-split-transfers-for-woocommerce' ),
									'warning' => __( 'Warnings and errors', 'coinslice-split-transfers-for-woocommerce' ),
									'info'    => __( 'Info (every transfer)', 'coinslice-split-transfers-for-woocommerce' ),
									'debug'   => __( 'Debug', 'coinslice-split-transfers-for-woocommerce' ),
								);
								foreach ( $levels as $value => $label ) {
									printf( '<option value="%s" %s>%s</option>', esc_attr( $value ), selected( $value, $settings['log_level'], false ), esc_html( $label ) );
								}
								?>
							</select>
							<p class="description">
								<?php
								printf(
									/* translators: %s: link to WooCommerce logs */
									esc_html__( 'Logs appear under %s with the source coinslice-split-transfers-for-woocommerce. Payloads and keys are never logged.', 'coinslice-split-transfers-for-woocommerce' ),
									'<a href="' . esc_url( admin_url( 'admin.php?page=wc-status&tab=logs' ) ) . '">' . esc_html__( 'WooCommerce › Status › Logs', 'coinslice-split-transfers-for-woocommerce' ) . '</a>'
								);
								?>
							</p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * One secret key row. The saved secret is never printed.
	 *
	 * @param string $key   Setting key.
	 * @param string $value Saved value.
	 */
	private static function render_secret_row( $key, $value ) {
		$id       = 'stfwc-' . str_replace( '_', '-', $key );
		$constant = Settings::constant_for( $key );
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( self::field_label( $key ) ); ?></label></th>
			<td>
				<?php if ( $constant ) : ?>
					<input type="text" class="regular-text code" id="<?php echo esc_attr( $id ); ?>" value="" disabled="disabled" placeholder="<?php esc_attr_e( 'Set in wp-config.php', 'coinslice-split-transfers-for-woocommerce' ); ?>" />
					<p class="description">
						<?php
						printf(
							/* translators: %s: constant name */
							esc_html__( 'Using the %s constant from wp-config.php. It overrides this field.', 'coinslice-split-transfers-for-woocommerce' ),
							'<code>' . esc_html( $constant ) . '</code>'
						);
						?>
					</p>
				<?php else : ?>
					<input type="password" class="regular-text code" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( Settings::OPTION . '[' . $key . ']' ); ?>" value="" autocomplete="new-password" spellcheck="false"
						placeholder="<?php echo esc_attr( '' !== $value ? sprintf( /* translators: %s: last four characters */ __( 'Saved (ends in %s). Leave blank to keep.', 'coinslice-split-transfers-for-woocommerce' ), substr( $value, -4 ) ) : '' ); ?>" />
					<?php if ( '' !== $value ) : ?>
						<label><input type="checkbox" name="<?php echo esc_attr( Settings::OPTION . '[clear_' . $key . ']' ); ?>" value="1" /> <?php esc_html_e( 'Remove', 'coinslice-split-transfers-for-woocommerce' ); ?></label>
					<?php endif; ?>
					<p class="description">
						<?php
						printf(
							/* translators: %s: constant name */
							esc_html__( 'Or define %s in wp-config.php.', 'coinslice-split-transfers-for-woocommerce' ),
							'<code>' . esc_html( Settings::CONSTANTS[ $key ] ) . '</code>'
						);
						?>
					</p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}
}
