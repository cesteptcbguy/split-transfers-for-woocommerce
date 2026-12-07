<?php
/**
 * "Split Transfers" filter on the Orders list (HPOS and legacy): failed or waiting transfers.
 *
 * @package SplitTransfersForWooCommerce
 */

namespace STFWC;

defined( 'ABSPATH' ) || exit;

/**
 * Orders list filter.
 */
final class Order_List_Filter {

	const PARAM = 'stfwc_transfer_status';

	/**
	 * Filter choices: query value => label.
	 *
	 * @return array<string,string>
	 */
	private static function choices() {
		return array(
			Transfer_Records::STATUS_FAILED   => __( 'Failed transfers', 'coinslice-split-transfers-for-woocommerce' ),
			Transfer_Records::STATUS_AWAITING => __( 'Waiting for available balance', 'coinslice-split-transfers-for-woocommerce' ),
		);
	}

	/**
	 * The selected choice, or ''.
	 *
	 * @return string
	 */
	private static function selected() {
		$value = isset( $_GET[ self::PARAM ] ) ? sanitize_key( wp_unslash( $_GET[ self::PARAM ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
		return isset( self::choices()[ $value ] ) ? $value : '';
	}

	/**
	 * Print the dropdown.
	 */
	private static function render() {
		$selected = self::selected();
		?>
		<label class="screen-reader-text" for="stfwc-transfer-status-filter"><?php esc_html_e( 'Filter by split transfer status', 'coinslice-split-transfers-for-woocommerce' ); ?></label>
		<select name="<?php echo esc_attr( self::PARAM ); ?>" id="stfwc-transfer-status-filter">
			<option value=""><?php esc_html_e( 'Split Transfers: all', 'coinslice-split-transfers-for-woocommerce' ); ?></option>
			<?php foreach ( self::choices() as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $selected, $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Meta query clause for a choice.
	 *
	 * @param string $status Choice.
	 * @return array
	 */
	public static function meta_clause( $status ) {
		if ( Transfer_Records::STATUS_AWAITING === $status ) {
			return array(
				'key'   => Transfer_Records::META_AWAITING,
				'value' => 'yes',
			);
		}
		// Records are a serialized array; match one record's exact status entry.
		return array(
			'key'     => Transfer_Records::META,
			'value'   => serialize( 'status' ) . serialize( Transfer_Records::STATUS_FAILED ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Matches how WordPress stores the array meta.
			'compare' => 'LIKE',
		);
	}

	/**
	 * Dropdown on the HPOS list (woocommerce_order_list_table_restrict_manage_orders).
	 *
	 * @param string $order_type Order type.
	 */
	public static function render_hpos( $order_type = 'shop_order' ) {
		if ( 'shop_order' === $order_type ) {
			self::render();
		}
	}

	/**
	 * Apply the filter on the HPOS list (woocommerce_order_list_table_prepare_items_query_args).
	 *
	 * @param array $args wc_get_orders() arguments.
	 * @return array
	 */
	public static function filter_hpos( $args ) {
		$status = self::selected();
		if ( '' === $status ) {
			return $args;
		}
		$args['meta_query']   = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin list filter, chosen by the user.
		$args['meta_query'][] = self::meta_clause( $status );
		return $args;
	}

	/**
	 * Dropdown on the legacy list (restrict_manage_posts).
	 *
	 * @param string $post_type Post type.
	 */
	public static function render_legacy( $post_type ) {
		if ( 'shop_order' === $post_type ) {
			self::render();
		}
	}

	/**
	 * Apply the filter on the legacy list (request).
	 *
	 * @param array $query_vars Query vars.
	 * @return array
	 */
	public static function filter_legacy( $query_vars ) {
		global $typenow;
		$status = self::selected();
		if ( 'shop_order' !== $typenow || '' === $status ) {
			return $query_vars;
		}
		$query_vars['meta_query']   = isset( $query_vars['meta_query'] ) && is_array( $query_vars['meta_query'] ) ? $query_vars['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin list filter, chosen by the user.
		$query_vars['meta_query'][] = self::meta_clause( $status );
		return $query_vars;
	}
}
