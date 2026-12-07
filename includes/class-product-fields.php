<?php
/**
 * Split settings in the product data panel and on each variation.
 *
 * WooCommerce verifies its own nonce and capability before firing the save hooks used here
 * (woocommerce_meta_nonce for products, save-variations for variations). Both are checked
 * again in this class before anything is saved.
 *
 * @package SplitTransfersForWooCommerce
 */

namespace STFWC;

defined( 'ABSPATH' ) || exit;

/**
 * Product fields.
 */
final class Product_Fields {

	/**
	 * Add the tab (woocommerce_product_data_tabs).
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function add_tab( $tabs ) {
		$tabs['stfwc'] = array(
			'label'    => __( 'Split Transfers', 'coinslice-split-transfers-for-woocommerce' ),
			'target'   => 'stfwc_product_data',
			'class'    => array(),
			'priority' => 75,
		);
		return $tabs;
	}

	/**
	 * Options for the split type select.
	 *
	 * @return array<string,string>
	 */
	private static function type_options() {
		return array(
			'percent' => __( 'Percentage of line total', 'coinslice-split-transfers-for-woocommerce' ),
			/* translators: %s: currency symbol */
			'fixed'   => sprintf( __( 'Fixed amount per unit (%s)', 'coinslice-split-transfers-for-woocommerce' ), html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) ),
		);
	}

	/**
	 * Destination field description, naming the fallback.
	 *
	 * @return string
	 */
	private static function destination_help() {
		$default = Settings::default_destination();
		if ( $default ) {
			/* translators: %s: connected account ID */
			return sprintf( __( 'Stripe connected account ID. Leave blank to use the default (%s).', 'coinslice-split-transfers-for-woocommerce' ), $default );
		}
		return __( 'Stripe connected account ID. Leave blank to use the default from the plugin settings (none set yet).', 'coinslice-split-transfers-for-woocommerce' );
	}

	/**
	 * Render the panel (woocommerce_product_data_panels).
	 */
	public static function render_panel() {
		global $product_object;
		$product = $product_object instanceof \WC_Product ? $product_object : null;
		?>
		<div id="stfwc_product_data" class="panel woocommerce_options_panel hidden">
			<div class="options_group">
				<?php
				woocommerce_wp_checkbox(
					array(
						'id'          => 'stfwc_enabled',
						'label'       => __( 'Split this product', 'coinslice-split-transfers-for-woocommerce' ),
						'description' => __( 'Send part of each sale to a connected Stripe account.', 'coinslice-split-transfers-for-woocommerce' ),
						'value'       => $product ? $product->get_meta( Split_Rules::META_ENABLED ) : 'no',
					)
				);
				woocommerce_wp_select(
					array(
						'id'      => 'stfwc_type',
						'label'   => __( 'Split type', 'coinslice-split-transfers-for-woocommerce' ),
						'options' => self::type_options(),
						'value'   => $product ? $product->get_meta( Split_Rules::META_TYPE ) : 'percent',
					)
				);
				woocommerce_wp_text_input(
					array(
						'id'          => 'stfwc_amount',
						'label'       => __( 'Split amount', 'coinslice-split-transfers-for-woocommerce' ),
						'data_type'   => 'decimal',
						'desc_tip'    => true,
						'description' => __( 'For a percentage, 0 to 100 of the line total after discounts, before tax. For a fixed amount, the amount per unit sold, capped at the line total.', 'coinslice-split-transfers-for-woocommerce' ),
						'value'       => $product ? $product->get_meta( Split_Rules::META_AMOUNT ) : '',
					)
				);
				woocommerce_wp_text_input(
					array(
						'id'          => 'stfwc_destination',
						'label'       => __( 'Connected account', 'coinslice-split-transfers-for-woocommerce' ),
						'placeholder' => 'acct_…',
						'desc_tip'    => true,
						'description' => self::destination_help(),
						'value'       => $product ? $product->get_meta( Split_Rules::META_DESTINATION ) : '',
					)
				);
				?>
				<p class="form-field show_if_variable"><span class="description"><?php esc_html_e( 'Variations use these settings unless a variation sets its own.', 'coinslice-split-transfers-for-woocommerce' ); ?></span></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Save product fields (woocommerce_admin_process_product_object).
	 *
	 * @param \WC_Product $product Product.
	 */
	public static function save_product( $product ) {
		if ( ! self::can_save( $product, 'woocommerce_meta_nonce', 'woocommerce_save_data' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in can_save() above.
		$product->update_meta_data( Split_Rules::META_ENABLED, isset( $_POST['stfwc_enabled'] ) ? 'yes' : 'no' );
		self::save_common(
			$product,
			isset( $_POST['stfwc_type'] ) ? sanitize_key( wp_unslash( $_POST['stfwc_type'] ) ) : '',
			isset( $_POST['stfwc_amount'] ) ? sanitize_text_field( wp_unslash( $_POST['stfwc_amount'] ) ) : '',
			isset( $_POST['stfwc_destination'] ) ? sanitize_text_field( wp_unslash( $_POST['stfwc_destination'] ) ) : ''
		);
		// phpcs:enable
	}

	/**
	 * Render fields for one variation (woocommerce_product_after_variable_attributes).
	 *
	 * @param int      $loop      Variation index.
	 * @param array    $data      Variation data (unused).
	 * @param \WP_Post $variation Variation post.
	 */
	public static function render_variation( $loop, $data, $variation ) {
		unset( $data );
		$product = wc_get_product( $variation->ID );
		if ( ! $product ) {
			return;
		}
		$mode = $product->get_meta( Split_Rules::META_VARIATION_MODE );
		?>
		<div class="stfwc-variation">
			<?php
			woocommerce_wp_select(
				array(
					'id'            => "stfwc_variation_mode_{$loop}",
					'name'          => "stfwc_variation_mode[{$loop}]",
					'label'         => __( 'Split Transfers', 'coinslice-split-transfers-for-woocommerce' ),
					'wrapper_class' => 'form-row form-row-full',
					'options'       => array(
						'parent' => __( 'Same as parent product', 'coinslice-split-transfers-for-woocommerce' ),
						'custom' => __( 'Custom split for this variation', 'coinslice-split-transfers-for-woocommerce' ),
						'none'   => __( 'No split for this variation', 'coinslice-split-transfers-for-woocommerce' ),
					),
					'value'         => $mode ? $mode : 'parent',
				)
			);
			woocommerce_wp_select(
				array(
					'id'            => "stfwc_type_{$loop}",
					'name'          => "stfwc_type[{$loop}]",
					'label'         => __( 'Split type (custom only)', 'coinslice-split-transfers-for-woocommerce' ),
					'wrapper_class' => 'form-row form-row-first',
					'options'       => self::type_options(),
					'value'         => $product->get_meta( Split_Rules::META_TYPE ),
				)
			);
			woocommerce_wp_text_input(
				array(
					'id'            => "stfwc_amount_{$loop}",
					'name'          => "stfwc_amount[{$loop}]",
					'label'         => __( 'Split amount (custom only)', 'coinslice-split-transfers-for-woocommerce' ),
					'wrapper_class' => 'form-row form-row-last',
					'data_type'     => 'decimal',
					'value'         => $product->get_meta( Split_Rules::META_AMOUNT ),
				)
			);
			woocommerce_wp_text_input(
				array(
					'id'            => "stfwc_destination_{$loop}",
					'name'          => "stfwc_destination[{$loop}]",
					'label'         => __( 'Connected account (custom only)', 'coinslice-split-transfers-for-woocommerce' ),
					'wrapper_class' => 'form-row form-row-full',
					'placeholder'   => 'acct_…',
					'desc_tip'      => true,
					'description'   => self::destination_help(),
					'value'         => $product->get_meta( Split_Rules::META_DESTINATION ),
				)
			);
			?>
		</div>
		<?php
	}

	/**
	 * Save one variation (woocommerce_admin_process_variation_object).
	 *
	 * @param \WC_Product_Variation $variation Variation.
	 * @param int                   $i         Index in the submitted arrays.
	 */
	public static function save_variation( $variation, $i ) {
		if ( ! self::can_save( $variation, 'security', 'save-variations' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in can_save() above.
		$mode = isset( $_POST['stfwc_variation_mode'][ $i ] ) ? sanitize_key( wp_unslash( $_POST['stfwc_variation_mode'][ $i ] ) ) : 'parent';
		$variation->update_meta_data( Split_Rules::META_VARIATION_MODE, in_array( $mode, array( 'parent', 'custom', 'none' ), true ) ? $mode : 'parent' );
		self::save_common(
			$variation,
			isset( $_POST['stfwc_type'][ $i ] ) ? sanitize_key( wp_unslash( $_POST['stfwc_type'][ $i ] ) ) : '',
			isset( $_POST['stfwc_amount'][ $i ] ) ? sanitize_text_field( wp_unslash( $_POST['stfwc_amount'][ $i ] ) ) : '',
			isset( $_POST['stfwc_destination'][ $i ] ) ? sanitize_text_field( wp_unslash( $_POST['stfwc_destination'][ $i ] ) ) : ''
		);
		// phpcs:enable
	}

	/**
	 * Whether this request may save split fields: a valid WooCommerce nonce and edit_product on
	 * the product (for a variation, its parent).
	 *
	 * @param \WC_Product $product Product or variation.
	 * @param string      $field   POST field holding the nonce.
	 * @param string      $action  Nonce action.
	 * @return bool
	 */
	private static function can_save( $product, $field, $action ) {
		$nonce = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, $action ) ) {
			return false;
		}
		$id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		return current_user_can( 'edit_product', $id );
	}

	/**
	 * Validate and store type, amount and destination.
	 *
	 * @param \WC_Product $product     Product or variation.
	 * @param string      $type        Submitted type.
	 * @param string      $amount      Submitted amount.
	 * @param string      $destination Submitted account ID.
	 */
	private static function save_common( $product, $type, $amount, $destination ) {
		$type = 'fixed' === $type ? 'fixed' : 'percent';
		$product->update_meta_data( Split_Rules::META_TYPE, $type );

		$amount = '' === $amount ? '' : wc_format_decimal( $amount );
		if ( '' !== $amount ) {
			$amount = max( 0, (float) $amount );
			if ( 'percent' === $type ) {
				$amount = min( 100, $amount );
			}
			$amount = wc_format_decimal( $amount );
		}
		$product->update_meta_data( Split_Rules::META_AMOUNT, $amount );

		$destination = trim( $destination );
		if ( '' !== $destination && ! Settings::is_account_id( $destination ) ) {
			$destination = '';
			if ( class_exists( \WC_Admin_Meta_Boxes::class ) ) {
				\WC_Admin_Meta_Boxes::add_error( __( 'Split Transfers: the connected account ID must start with acct_. The default account will be used instead.', 'coinslice-split-transfers-for-woocommerce' ) );
			}
		}
		$product->update_meta_data( Split_Rules::META_DESTINATION, $destination );
	}
}
