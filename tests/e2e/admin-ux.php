<?php
/**
 * Admin UX tests: order notes, the Split Transfers box states, and the orders list filter query.
 * Run in e2e mode through tests/e2e/run.sh. Restores the plugin settings it changes.
 *
 * @package SplitTransfersForWooCommerce
 */

// phpcs:ignoreFile -- Test script run with wp eval-file, not plugin code.

use STFWC\Order_List_Filter;
use STFWC\Order_Meta_Box;
use STFWC\Refund_Handler;
use STFWC\Settings;
use STFWC\Transfer_Processor as TP;
use STFWC\Transfer_Records as TR;

if ( ! has_filter( 'stfwc_stripe_client_config' ) ) {
	fwrite( STDERR, "stripe-mock override is off. Run npm run env:e2e first.\n" );
	exit( 1 );
}
add_filter( 'pre_wp_mail', '__return_false' );
wp_set_current_user( 1 );

$GLOBALS['stfwc_fails'] = 0;
function stfwc_check( $label, $cond, $extra = '' ) {
	if ( ! $cond ) {
		++$GLOBALS['stfwc_fails'];
	}
	echo ( $cond ? 'PASS ' : 'FAIL ' ) . $label . ( '' !== (string) $extra ? "  [$extra]" : '' ) . "\n";
}
function stfwc_box( $order_id ) {
	ob_start();
	Order_Meta_Box::render( wc_get_order( $order_id ) );
	return ob_get_clean();
}
function stfwc_notes( $order_id ) {
	return wp_list_pluck( wc_get_order_notes( array( 'order_id' => $order_id ) ), 'content' );
}
function stfwc_note_matching( $order_id, $pattern ) {
	foreach ( stfwc_notes( $order_id ) as $note ) {
		if ( preg_match( $pattern, $note ) ) {
			return $note;
		}
	}
	return '';
}

$saved_settings = get_option( Settings::OPTION, null );
update_option(
	Settings::OPTION,
	array(
		'mode'                => 'test',
		'test_secret_key'     => 'sk_test_123',
		'test_webhook_secret' => 'whsec_e2e',
		'default_destination' => '',
		'log_level'           => 'debug',
		'balance_fallback'    => 'yes', // Stored values; update_option() here skips the settings page's sanitize.
		'reverse_on_refund'   => 'yes',
	)
);

$product = new WC_Product_Simple();
$product->set_name( 'STFWC UX product' );
$product->set_regular_price( '100' );
$product->update_meta_data( '_stfwc_enabled', 'yes' );
$product->update_meta_data( '_stfwc_type', 'percent' );
$product->update_meta_data( '_stfwc_amount', '40' );
$product->update_meta_data( '_stfwc_destination', 'acct_uxtest12345' );
$product->save();
$cleanup = array();

function stfwc_order( $product, $paid_with = null ) {
	$order = wc_create_order();
	$item  = $order->add_product( $product, 1 );
	$order->set_currency( 'USD' );
	$order->calculate_totals();
	$order->save();
	if ( null !== $paid_with ) {
		$order->payment_complete( $paid_with );
	}
	return array( $order->get_id(), $item );
}

echo "# 5: box before any transfer records\n";
list( $unpaid ) = stfwc_order( $product );
$cleanup[]      = $unpaid;
stfwc_check( 'unpaid order: "created once the order is paid"', false !== strpos( stfwc_box( $unpaid ), 'once the order is paid' ) );

list( $queued ) = stfwc_order( $product, 'ch_3UxQueued' ); // payment_complete queues the job.
$cleanup[]      = $queued;
$html           = stfwc_box( $queued );
stfwc_check( 'paid order with queued job: says queued, not "after payment completes"', false !== strpos( $html, 'queued and will be created' ) && false === strpos( $html, 'after payment completes' ) );
as_unschedule_all_actions( TP::ACTION_ORDER, array( 'order_id' => $queued ), TP::GROUP );
stfwc_check( 'paid order, nothing queued: says none are queued', false !== strpos( stfwc_box( $queued ), 'none are queued' ) );

echo "# 8: transfer note has no date\n";
list( $paid, $paid_item ) = stfwc_order( $product, 'ch_3UxPaid' );
$cleanup[]                = $paid;
TP::run_order_job( $paid );
$note = stfwc_note_matching( $paid, '/^Split transfer of .* created/' );
stfwc_check( 'transfer note: "created. Transfer ID: tr_…"', (bool) preg_match( '/" created\. Transfer ID: tr_/', $note ), $note );
stfwc_check( 'transfer note has no date or time', ! preg_match( '/\d{4}|\d:\d\d|\b(am|pm)\b/i', preg_replace( '/(tr|acct)_\w+/', '', $note ) ), $note );

echo "# 1: reversal pending\n";
$refund = wc_create_refund( array( 'order_id' => $paid, 'amount' => 50, 'line_items' => array( $paid_item => array( 'qty' => 1, 'refund_total' => 50 ) ) ) );
stfwc_check( 'refund queued a reversal job', as_has_scheduled_action( Refund_Handler::ACTION, array( 'order_id' => $paid, 'refund_id' => $refund->get_id() ), TP::GROUP ) );
$html = stfwc_box( $paid );
stfwc_check( 'box shows "Reversal pending: $20.00" before the job runs', false !== strpos( wp_strip_all_tags( html_entity_decode( $html ) ), 'Reversal pending: $20.00' ), wp_strip_all_tags( html_entity_decode( $html ) ) );
Refund_Handler::run_job( $paid, $refund->get_id() );
as_unschedule_all_actions( Refund_Handler::ACTION, array( 'order_id' => $paid, 'refund_id' => $refund->get_id() ), TP::GROUP ); // The job ran by hand.
$html = wp_strip_all_tags( html_entity_decode( stfwc_box( $paid ) ) );
stfwc_check( 'after the job: "reversed" shown, no "Reversal pending"', false !== strpos( $html, '$20.00 reversed' ) && false === strpos( $html, 'Reversal pending' ) );
$note = stfwc_note_matching( $paid, '/^Reversed /' );
stfwc_check( 'reversal note: "after a refund. Reversal ID: trr_…", no date', (bool) preg_match( '/after a refund\. Reversal ID: trr_\w+$/', $note ), $note );

echo "# 4: failure note punctuation\n";
$product->update_meta_data( '_stfwc_destination', '' ); // No product account and no default: fails.
$product->save();
list( $failed, $failed_item ) = stfwc_order( $product, 'ch_3UxFailed' );
$cleanup[]                    = $failed;
TP::run_order_job( $failed );
$note = stfwc_note_matching( $failed, '/failed/' );
stfwc_check( 'failure note has one period before "You can retry"', (bool) preg_match( '/[^.)]\. You can retry it from the Split Transfers box\.$/u', $note ) && false === strpos( $note, '.)' ) && false === strpos( $note, '..' ), $note );
stfwc_check( 'as_sentence adds a period only when missing', 'No funds.' === TR::as_sentence( 'No funds' ) && 'No funds.' === TR::as_sentence( 'No funds.' ) && 'Why?' === TR::as_sentence( 'Why?' ) );

echo "# 3: Retry button only on failed rows\n";
stfwc_check( 'failed row has Retry', false !== strpos( stfwc_box( $failed ), 'stfwc_retry_transfer' ) );
$o       = wc_get_order( $failed );
$records = TR::get( $o );
$records[ $failed_item ]['status'] = TR::STATUS_AWAITING;
$records[ $failed_item ]['error']  = '';
TR::set( $o, $records );
$o->save();
$html = stfwc_box( $failed );
stfwc_check( 'waiting row has no Retry, says it is paid automatically', false === strpos( $html, 'stfwc_retry_transfer' ) && false !== strpos( $html, 'Paid automatically' ) );

echo "# 6: orders list filter query\n";
$records[ $failed_item ]['status'] = TR::STATUS_FAILED;
TR::set( $o, $records );
$o->save();
$ids = array_map( 'intval', wc_get_orders( array( 'limit' => -1, 'return' => 'ids', 'meta_query' => array( Order_List_Filter::meta_clause( TR::STATUS_FAILED ) ) ) ) );
stfwc_check( 'failed filter finds the failed order', in_array( $failed, $ids, true ) );
stfwc_check( 'failed filter leaves out paid and unprocessed orders', ! in_array( $paid, $ids, true ) && ! in_array( $unpaid, $ids, true ) );

echo "# 7: casing\n";
$box_title = '';
foreach ( array( 'Split transfers', 'Split transfer\'' ) as $old ) {
	foreach ( glob( WP_PLUGIN_DIR . '/coinslice-split-transfers-for-woocommerce/includes/*.php' ) as $file ) {
		if ( false !== strpos( file_get_contents( $file ), "__( '" . $old ) ) {
			$box_title .= basename( $file ) . ' ';
		}
	}
}
stfwc_check( 'no "Split transfers" / "Split transfer" labels left', '' === $box_title, $box_title );

// Clean up.
foreach ( $cleanup as $id ) {
	as_unschedule_all_actions( '', array( 'order_id' => $id ), TP::GROUP );
	wc_get_order( $id )->delete( true );
}
$product->delete( true );
if ( null === $saved_settings ) {
	delete_option( Settings::OPTION );
} else {
	update_option( Settings::OPTION, $saved_settings );
}

echo $GLOBALS['stfwc_fails'] ? "{$GLOBALS['stfwc_fails']} FAILED\n" : "ALL PASSED\n";
exit( $GLOBALS['stfwc_fails'] ? 1 : 0 );
