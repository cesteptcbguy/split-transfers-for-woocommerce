<?php
/**
 * "Split transfers" box on the order screen (HPOS and legacy), with per-line retry.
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
	 * Register the box (add_meta_boxes).
	 */
	public static function register() {
		add_meta_box(
			'stfwc-transfers',
			__( 'Split transfers', 'split-transfers-for-woocommerce' ),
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

		$records = Transfer_Records::get( $order );
		if ( ! $records ) {
			echo '<p>';
			if ( Split_Rules::order_has_splits( $order ) ) {
				esc_html_e( 'This order has split products. Transfers are created after payment completes.', 'split-transfers-for-woocommerce' );
			} else {
				esc_html_e( 'No products in this order have a split transfer.', 'split-transfers-for-woocommerce' );
			}
			echo '</p>';
			return;
		}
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
					</td>
					<td><code><?php echo esc_html( $record['destination'] ? $record['destination'] : '—' ); ?></code></td>
					<td>
						<strong><?php echo esc_html( Transfer_Records::label( $record['status'] ) ); ?></strong>
						<?php if ( ! empty( $record['error'] ) ) : ?>
							<br /><small><?php echo esc_html( $record['error'] ); ?></small>
						<?php endif; ?>
						<?php if ( in_array( $record['status'], array( Transfer_Records::STATUS_FAILED, Transfer_Records::STATUS_AWAITING ), true ) && current_user_can( 'edit_shop_orders' ) ) : ?>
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

		$result  = Transfer_Processor::retry_item( $order_id, $item_id );
		$records = Transfer_Records::get( wc_get_order( $order_id ) );
		$status  = isset( $records[ $item_id ] ) ? $records[ $item_id ]['status'] : '';

		if ( 'locked' === $result ) {
			$notice = array( 'warning', __( 'This order is being processed right now. Try again in a minute.', 'split-transfers-for-woocommerce' ) );
		} elseif ( Transfer_Records::STATUS_PAID === $status ) {
			$notice = array( 'success', __( 'Split transfer created.', 'split-transfers-for-woocommerce' ) );
		} elseif ( Transfer_Records::STATUS_AWAITING === $status ) {
			$notice = array( 'info', __( 'Still waiting: no Stripe charge was found and the available balance is not enough yet.', 'split-transfers-for-woocommerce' ) );
		} else {
			$notice = array( 'error', __( 'The split transfer failed again. See the order notes for the reason.', 'split-transfers-for-woocommerce' ) );
		}
		set_transient( 'stfwc_notice_' . get_current_user_id(), $notice, MINUTE_IN_SECONDS );

		wp_safe_redirect( $order->get_edit_order_url() );
		exit;
	}

	/**
	 * Show the retry result once (admin_notices).
	 */
	public static function show_notice() {
		$key    = 'stfwc_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) || 2 !== count( $notice ) ) {
			return;
		}
		delete_transient( $key );
		wp_admin_notice(
			esc_html( $notice[1] ),
			array(
				'type'        => $notice[0],
				'dismissible' => true,
			)
		);
	}
}
