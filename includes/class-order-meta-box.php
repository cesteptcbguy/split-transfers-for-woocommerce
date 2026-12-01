<?php
/**
 * "Split Transfers" box on the order screen (HPOS and legacy), with per-line retry.
 *
 * @package SplitTransfersForWooCommerce
 */

namespace STFWC;

defined( 'ABSPATH' ) || exit;

/**
 * Order meta box.
 */
final class Order_Meta_Box {

	const RETRY_ACTION = 'stfwc_retry_transfer';

	/**
	 * Retry result shown on this request, so the box can repeat it next to the table.
	 *
	 * @var array|null
	 */
	private static $notice = null;

	/**
	 * Register the box (add_meta_boxes).
	 */
	public static function register() {
		add_meta_box(
			'stfwc-transfers',
			__( 'Split Transfers', 'split-transfers-for-woocommerce' ),
			array( self::class, 'render' ),
			wc_get_page_screen_id( 'shop-order' ),
			'normal',
			'default'
		);
	}

	/**
	 * Render the box.
	 *
	 * @param \WP_Post|\WC_Order $post_or_order Post (legacy screen) or order (HPOS screen).
	 */
	public static function render( $post_or_order ) {
		$order = $post_or_order instanceof \WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		if ( self::$notice && (int) self::$notice[2] === (int) $order->get_id() ) {
			printf( '<div class="notice notice-%1$s inline"><p>%2$s</p></div>', esc_attr( self::$notice[0] ), esc_html( self::$notice[1] ) );
		}

		$records = Transfer_Records::get( $order );
		if ( ! $records ) {
			echo '<p>' . esc_html( self::empty_state( $order ) ) . '</p>';
			return;
		}
		$pending = Refund_Handler::pending_reversals( $order );
		?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Item', 'split-transfers-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Amount', 'split-transfers-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Destination', 'split-transfers-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Status', 'split-transfers-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Transfer ID', 'split-transfers-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Updated', 'split-transfers-for-woocommerce' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $records as $item_id => $record ) : ?>
				<tr>
					<td><?php echo esc_html( $record['name'] ); ?></td>
					<td>
						<?php echo esc_html( Money::format( $record['amount'], $record['currency'] ) ); ?>
						<?php if ( (int) $record['reversed'] > 0 ) : ?>
							<br /><small>
							<?php
							/* translators: %s: amount */
							echo esc_html( sprintf( __( '%s reversed', 'split-transfers-for-woocommerce' ), Money::format( $record['reversed'], $record['currency'] ) ) );
							?>
							</small>
						<?php endif; ?>
						<?php if ( ! empty( $pending[ $item_id ] ) ) : ?>
							<br /><small class="stfwc-reversal-pending">
							<?php
							/* translators: %s: amount */
							echo esc_html( sprintf( __( 'Reversal pending: %s', 'split-transfers-for-woocommerce' ), Money::format( $pending[ $item_id ], $record['currency'] ) ) );
							?>
							</small>
						<?php endif; ?>
					</td>
					<td><code><?php echo esc_html( $record['destination'] ? $record['destination'] : '—' ); ?></code></td>
					<td>
						<strong><?php echo esc_html( Transfer_Records::label( $record['status'] ) ); ?></strong>
						<?php if ( ! empty( $record['error'] ) ) : ?>
							<br /><small><?php echo esc_html( $record['error'] ); ?></small>
						<?php endif; ?>
						<?php if ( Transfer_Records::STATUS_AWAITING === $record['status'] ) : ?>
							<br /><small><?php esc_html_e( 'Paid automatically when Stripe reports enough available balance.', 'split-transfers-for-woocommerce' ); ?></small>
						<?php elseif ( Transfer_Records::STATUS_FAILED === $record['status'] && current_user_can( 'edit_shop_orders' ) ) : ?>
							<br /><a class="button button-small" href="<?php echo esc_url( self::retry_url( $order->get_id(), (int) $item_id ) ); ?>"><?php esc_html_e( 'Retry transfer', 'split-transfers-for-woocommerce' ); ?></a>
						<?php endif; ?>
					</td>
					<td>
						<?php if ( $record['transfer_id'] ) : ?>
							<a href="<?php echo esc_url( self::dashboard_url( $record['transfer_id'], ! empty( $record['livemode'] ) ) ); ?>" target="_blank" rel="noopener noreferrer"><code><?php echo esc_html( $record['transfer_id'] ); ?></code></a>
						<?php else : ?>
							—
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( Transfer_Records::format_time( $record['updated'] ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * What to say when an order has no transfer records yet.
	 *
	 * @param \WC_Order $order Order.
	 * @return string
	 */
	private static function empty_state( \WC_Order $order ) {
		if ( ! Split_Rules::order_has_splits( $order ) ) {
			return __( 'No products in this order have a split.', 'split-transfers-for-woocommerce' );
		}
		if ( ! Transfer_Processor::should_process( $order ) ) {
			return __( 'This order has split products. Transfers are created once the order is paid.', 'split-transfers-for-woocommerce' );
		}
		if ( as_has_scheduled_action( Transfer_Processor::ACTION_ORDER, array( 'order_id' => (int) $order->get_id() ), Transfer_Processor::GROUP ) ) {
			return __( 'Transfers are queued and will be created in the background shortly. Reload this page to see them.', 'split-transfers-for-woocommerce' );
		}
		return __( 'This order is paid, but no transfers have been created and none are queued. Check WooCommerce › Status › Scheduled Actions for the split-transfers-for-woocommerce group.', 'split-transfers-for-woocommerce' );
	}

	/**
	 * Stripe Dashboard search link for an object ID.
	 *
	 * @param string $id       Stripe object ID.
	 * @param bool   $livemode Whether the object is live.
	 * @return string
	 */
	private static function dashboard_url( $id, $livemode ) {
		return 'https://dashboard.stripe.com/' . ( $livemode ? '' : 'test/' ) . 'search?query=' . rawurlencode( $id );
	}

	/**
	 * Nonced retry link.
	 *
	 * @param int $order_id Order ID.
	 * @param int $item_id  Line item ID.
	 * @return string
	 */
	private static function retry_url( $order_id, $item_id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'   => self::RETRY_ACTION,
					'order_id' => $order_id,
					'item_id'  => $item_id,
				),
				admin_url( 'admin-post.php' )
			),
			self::RETRY_ACTION . '_' . $order_id . '_' . $item_id
		);
	}

	/**
	 * Handle a retry click (admin_post_stfwc_retry_transfer).
	 */
	public static function handle_retry() {
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce checked below, with these IDs in its action.
		$item_id  = isset( $_GET['item_id'] ) ? absint( $_GET['item_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Same as above.

		check_admin_referer( self::RETRY_ACTION . '_' . $order_id . '_' . $item_id );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You are not allowed to retry transfers.', 'split-transfers-for-woocommerce' ), 403 );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			wp_die( esc_html__( 'Order not found.', 'split-transfers-for-woocommerce' ), 404 );
		}

		$records = Transfer_Records::get( $order );
		$before  = isset( $records[ $item_id ] ) ? $records[ $item_id ] : null;

		// Only failed lines can be retried. A second click (or a stale page) on a line that has
		// since been paid or is waiting does nothing, so it can never start a second transfer.
		if ( ! $before || Transfer_Records::STATUS_FAILED !== $before['status'] ) {
			$notice = array(
				'info',
				$before
					/* translators: %s: transfer status, e.g. Transferred */
					? sprintf( __( 'Nothing to retry: this split transfer\'s status is now "%s".', 'split-transfers-for-woocommerce' ), Transfer_Records::label( $before['status'] ) )
					: __( 'Nothing to retry: this line has no split transfer.', 'split-transfers-for-woocommerce' ),
			);
		} else {
			$notice = self::retry_notice( Transfer_Processor::retry_item( $order_id, $item_id ), $order_id, $item_id );
		}
		$notice[] = $order_id;
		set_transient( self::notice_key( $order_id ), $notice, 5 * MINUTE_IN_SECONDS );

		wp_safe_redirect( $order->get_edit_order_url() );
		exit;
	}

	/**
	 * Notice for a retry that ran.
	 *
	 * @param string $result   retry_item() result: done, locked or skipped.
	 * @param int    $order_id Order ID.
	 * @param int    $item_id  Line item ID.
	 * @return array{0:string,1:string} Type and message.
	 */
	private static function retry_notice( $result, $order_id, $item_id ) {
		if ( 'locked' === $result ) {
			return array( 'warning', __( 'This order is being processed right now, so the retry didn\'t run. Reload in a minute and try again if the line still shows Failed.', 'split-transfers-for-woocommerce' ) );
		}
		$records = Transfer_Records::get( wc_get_order( $order_id ) );
		$record  = isset( $records[ $item_id ] ) ? $records[ $item_id ] : null;
		if ( ! $record ) {
			return array( 'error', __( 'The retry didn\'t run: this line no longer has a split transfer.', 'split-transfers-for-woocommerce' ) );
		}
		$amount = Money::format( $record['amount'], $record['currency'] );

		if ( Transfer_Records::STATUS_PAID === $record['status'] ) {
			return array(
				'success',
				/* translators: 1: amount, 2: connected account ID, 3: Stripe transfer ID */
				sprintf( __( 'Split transfer of %1$s sent to %2$s. Transfer ID: %3$s', 'split-transfers-for-woocommerce' ), $amount, $record['destination'], $record['transfer_id'] ),
			);
		}
		if ( Transfer_Records::STATUS_AWAITING === $record['status'] ) {
			return array(
				'info',
				/* translators: %s: amount */
				sprintf( __( 'Split transfer of %s queued: no Stripe charge was found on this order, so it will be paid from the Stripe balance once enough is available.', 'split-transfers-for-woocommerce' ), $amount ),
			);
		}
		if ( Transfer_Records::STATUS_SKIPPED === $record['status'] ) {
			return array(
				'info',
				/* translators: %s: reason */
				sprintf( __( 'Split transfer skipped: %s', 'split-transfers-for-woocommerce' ), Transfer_Records::as_sentence( $record['error'] ) ),
			);
		}
		return array(
			'error',
			/* translators: 1: amount, 2: error message */
			sprintf( __( 'Split transfer of %1$s failed: %2$s', 'split-transfers-for-woocommerce' ), $amount, Transfer_Records::as_sentence( $record['error'] ) ),
		);
	}

	/**
	 * Transient key for a user's retry result on one order.
	 *
	 * @param int $order_id Order ID.
	 * @return string
	 */
	private static function notice_key( $order_id ) {
		return 'stfwc_notice_' . get_current_user_id() . '_' . (int) $order_id;
	}

	/**
	 * Show the retry result once, on that order's screen only (admin_notices).
	 */
	public static function show_notice() {
		// Read-only: which order screen this is. Legacy uses post=ID, HPOS uses id=ID.
		$order_id = 0;
		if ( isset( $_GET['post'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection.
			$order_id = absint( $_GET['post'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Same as above.
		} elseif ( isset( $_GET['page'], $_GET['id'] ) && 'wc-orders' === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Same as above.
			$order_id = absint( $_GET['id'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Same as above.
		}
		if ( ! $order_id ) {
			return;
		}
		$key    = self::notice_key( $order_id );
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) || 3 !== count( $notice ) ) {
			return;
		}
		delete_transient( $key );
		self::$notice = $notice;
		wp_admin_notice(
			esc_html( $notice[1] ),
			array(
				'type'        => $notice[0],
				'dismissible' => true,
			)
		);
	}
}
