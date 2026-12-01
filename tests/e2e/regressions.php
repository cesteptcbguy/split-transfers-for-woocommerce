<?php
/**
 * Regression tests for bugs found in Stripe test-mode testing. Not shipped (see .distignore).
 *
 * Run in e2e mode (npm run env:e2e), through tests/e2e/run.sh. Expects the STFWC_DEV_STRIPE_MOCK
 * override, so no request reaches Stripe. Restores the plugin settings it changes.
 *
 * Exit code is non-zero when a check fails.
 *
 * @package SplitTransfersForWooCommerce
 */

// phpcs:ignoreFile -- Test script run with wp eval-file, not plugin code.

use STFWC\Settings;
use STFWC\Settings_Page;
use STFWC\Transfer_Processor as TP;
use STFWC\Transfer_Records as TR;

if ( ! has_filter( 'stfwc_stripe_client_config' ) ) {
	fwrite( STDERR, "stripe-mock override is off. Run npm run env:e2e first.\n" );
	exit( 1 );
}

add_filter( 'pre_wp_mail', '__return_false' ); // Status changes would send WooCommerce emails.

$GLOBALS['stfwc_fails'] = 0;
function stfwc_check( $label, $cond, $extra = '' ) {
	if ( ! $cond ) {
		++$GLOBALS['stfwc_fails'];
	}
	echo ( $cond ? 'PASS ' : 'FAIL ' ) . $label . ( '' !== (string) $extra ? "  [$extra]" : '' ) . "\n";
}

$saved_settings = get_option( Settings::OPTION, null );
Settings_Page::register(); // admin_init doesn't run under WP-CLI.

// ---------------------------------------------------------------------------------------------
// Bug 1: the first save on a fresh install turned unchecked checkboxes on.
// update_option() on a missing option calls add_option(), which sanitizes the value a second time.
// ---------------------------------------------------------------------------------------------
echo "# Bug 1: checkbox settings\n";
$form = array( 'mode' => 'test', 'default_destination' => '', 'log_level' => 'error' ); // Unchecked boxes are absent.

delete_option( Settings::OPTION );
stfwc_check( 'never saved: balance fallback defaults to on', Settings::balance_fallback() );
stfwc_check( 'never saved: reverse on refund defaults to off', ! Settings::reverse_on_refund() );

update_option( Settings::OPTION, $form );
$s = get_option( Settings::OPTION );
stfwc_check( 'fresh install, both unchecked: balance_fallback saves as no', 'no' === $s['balance_fallback'], $s['balance_fallback'] );
stfwc_check( 'fresh install, both unchecked: reverse_on_refund saves as no', 'no' === $s['reverse_on_refund'], $s['reverse_on_refund'] );

delete_option( Settings::OPTION );
update_option( Settings::OPTION, $form + array( 'balance_fallback' => '1', 'reverse_on_refund' => '1' ) );
$s = get_option( Settings::OPTION );
stfwc_check( 'fresh install, both checked: both save as yes', 'yes' === $s['balance_fallback'] && 'yes' === $s['reverse_on_refund'] );

update_option( Settings::OPTION, $form );
$s = get_option( Settings::OPTION );
stfwc_check( 'existing option, both unchecked: both save as no', 'no' === $s['balance_fallback'] && 'no' === $s['reverse_on_refund'] );

foreach ( array( array(), array( 'balance_fallback' => '1', 'reverse_on_refund' => '1' ) ) as $boxes ) {
	$once  = Settings_Page::sanitize( $form + $boxes );
	$twice = Settings_Page::sanitize( $once );
	stfwc_check( 'sanitize is idempotent (' . ( $boxes ? 'checked' : 'unchecked' ) . ')', $once === $twice );
}

// ---------------------------------------------------------------------------------------------
// Bug 2: the settings page never printed "Settings saved." or validation errors.
// options.php stores them in the settings_errors transient; only Settings screens print it.
// ---------------------------------------------------------------------------------------------
echo "# Bug 2: notices on the settings page\n";
$manager = get_user_by( 'login', 'stfwc_test_manager' );
$manager_id = $manager ? $manager->ID : wp_insert_user(
	array( 'user_login' => 'stfwc_test_manager', 'user_pass' => wp_generate_password( 24 ), 'role' => 'shop_manager' )
);
foreach ( array( 'administrator' => 1, 'shop manager' => $manager_id ) as $who => $user_id ) {
	wp_set_current_user( $user_id );
	$GLOBALS['wp_settings_errors'] = array();
	set_transient(
		'settings_errors',
		array(
			array( 'setting' => Settings::OPTION, 'code' => 'stfwc_destination', 'message' => 'Default connected account was not saved: TEST-MARKER', 'type' => 'error' ),
		),
		30
	);
	$_GET['settings-updated'] = 'true';
	ob_start();
	Settings_Page::render();
	$html = ob_get_clean();
	unset( $_GET['settings-updated'] );
	stfwc_check( "validation error shown to $who", false !== strpos( $html, 'TEST-MARKER' ) && false !== strpos( $html, 'notice-error' ) );
}
// The success message options.php adds when nothing failed.
$GLOBALS['wp_settings_errors'] = array();
set_transient( 'settings_errors', array( array( 'setting' => 'general', 'code' => 'settings_updated', 'message' => 'Settings saved.', 'type' => 'success' ) ), 30 );
$_GET['settings-updated'] = 'true';
ob_start();
Settings_Page::render();
$html = ob_get_clean();
unset( $_GET['settings-updated'] );
stfwc_check( '"Settings saved." shown after a save', false !== strpos( $html, 'Settings saved.' ) );
wp_set_current_user( 1 );

// ---------------------------------------------------------------------------------------------
// Bug 3: orders that stopped being paid stayed in the balance queue and filled every batch.
// ---------------------------------------------------------------------------------------------
echo "# Bug 3: balance queue\n";
update_option(
	Settings::OPTION,
	array(
		'mode'                => 'test',
		'test_secret_key'     => 'sk_test_123',
		'test_webhook_secret' => 'whsec_e2e',
		'default_destination' => 'acct_default1234',
		'log_level'           => 'debug',
		'balance_fallback'    => '1',
		'reverse_on_refund'   => '',
	)
);

$product = new WC_Product_Simple();
$product->set_name( 'STFWC regression product' );
$product->set_regular_price( '100' );
$product->update_meta_data( '_stfwc_enabled', 'yes' );
$product->update_meta_data( '_stfwc_type', 'percent' );
$product->update_meta_data( '_stfwc_amount', '40' );
$product->save();

// Clear any queue left by other runs so the batch arithmetic below is exact.
foreach ( wc_get_orders( array( 'limit' => -1, 'return' => 'ids', 'status' => 'any', 'meta_key' => TR::META_AWAITING, 'meta_value' => 'yes' ) ) as $old_id ) {
	$old = wc_get_order( $old_id );
	$old->delete_meta_data( TR::META_AWAITING );
	$old->save();
}

/**
 * An order with one line waiting for balance, created at $minutes_ago.
 */
function stfwc_waiting_order( $product, $status, $minutes_ago ) {
	$order = wc_create_order();
	$item  = $order->add_product( $product, 1 );
	$order->set_currency( 'USD' );
	$order->calculate_totals();
	$order->set_date_created( time() - $minutes_ago * MINUTE_IN_SECONDS );
	$order->set_status( $status );
	TR::set(
		$order,
		array(
			$item => array(
				'item_id' => $item, 'name' => 'STFWC regression product', 'status' => TR::STATUS_AWAITING,
				'amount' => 4000, 'currency' => 'usd', 'destination' => 'acct_default1234', 'transfer_id' => '',
				'source' => '', 'attempt' => 1, 'reuse_key' => false, 'error' => '', 'reversed' => 0,
				'livemode' => false, 'updated' => 0,
			),
		)
	);
	$order->save();
	return array( $order->get_id(), $item );
}

$dead_statuses = array( 'cancelled', 'failed', 'refunded' );
$dead          = array();
for ( $n = 0; $n < TP::BALANCE_BATCH + 5; $n++ ) { // More dead orders than one batch.
	$dead[] = stfwc_waiting_order( $product, $dead_statuses[ $n % 3 ], 600 - $n )[0];
}
list( $trashed ) = stfwc_waiting_order( $product, 'processing', 700 );
wc_get_order( $trashed )->delete( false ); // Trash.
list( $live_id, $live_item ) = stfwc_waiting_order( $product, 'processing', 1 ); // Newest, still paid.

TP::run_balance_job(); // stripe-mock reports 0 available, so the paid order is looked at but keeps waiting.

$live = TR::get( wc_get_order( $live_id ) )[ $live_item ];
stfwc_check( 'waiting paid order behind 55 dead orders is reached in the same run', $live['updated'] > 0, 'updated=' . $live['updated'] );
stfwc_check( 'it is still waiting (0 balance) and still queued', TR::STATUS_AWAITING === $live['status'] && 'yes' === wc_get_order( $live_id )->get_meta( TR::META_AWAITING ) );

$still = 0;
foreach ( $dead as $id ) {
	if ( 'yes' === wc_get_order( $id )->get_meta( TR::META_AWAITING ) ) {
		++$still;
	}
}
stfwc_check( 'cancelled / failed / refunded orders removed from the queue', 0 === $still, "$still still queued" );
stfwc_check( 'their lines keep the awaiting status (no data rewritten)', TR::STATUS_AWAITING === current( TR::get( wc_get_order( $dead[0] ) ) )['status'] );

$queued = wc_get_orders( array( 'limit' => -1, 'return' => 'ids', 'meta_key' => TR::META_AWAITING, 'meta_value' => 'yes' ) );
stfwc_check( 'trashed orders are never fetched by the queue query', ! in_array( $trashed, array_map( 'intval', $queued ), true ) );

// A dropped order that is paid again goes back in the queue (status hook -> maybe_queue).
$back = wc_get_order( $dead[0] );
$back->update_status( 'processing' );
stfwc_check( 'a dropped order that is paid again rejoins the queue', 'yes' === wc_get_order( $dead[0] )->get_meta( TR::META_AWAITING ) );

// The batch still stops after BALANCE_BATCH eligible orders. Empty the queue first.
foreach ( array( $dead[0], $live_id ) as $id ) {
	$o = wc_get_order( $id );
	$o->delete_meta_data( TR::META_AWAITING );
	$o->save();
}
$eligible = array();
for ( $n = 0; $n < TP::BALANCE_BATCH + 2; $n++ ) {
	$eligible[] = stfwc_waiting_order( $product, 'processing', 300 - $n );
}
TP::run_balance_job();
$touched = 0;
foreach ( $eligible as $pair ) {
	if ( TR::get( wc_get_order( $pair[0] ) )[ $pair[1] ]['updated'] > 0 ) {
		++$touched;
	}
}
stfwc_check( 'one run still handles at most ' . TP::BALANCE_BATCH . ' eligible orders', TP::BALANCE_BATCH === $touched, "$touched handled" );

// Clean up.
foreach ( array_merge( $dead, array( $trashed, $live_id ), wp_list_pluck( $eligible, 0 ) ) as $id ) {
	$o = wc_get_order( $id );
	if ( $o ) {
		$o->delete( true );
	}
}
$product->delete( true );
if ( null === $saved_settings ) {
	delete_option( Settings::OPTION );
} else {
	update_option( Settings::OPTION, $saved_settings );
}

echo $GLOBALS['stfwc_fails'] ? "{$GLOBALS['stfwc_fails']} FAILED\n" : "ALL PASSED\n";
exit( $GLOBALS['stfwc_fails'] ? 1 : 0 );
