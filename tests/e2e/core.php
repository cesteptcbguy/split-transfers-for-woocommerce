<?php
/**
 * Core end-to-end suite: transfers, lock, PaymentIntent lookup, balance fallback, failure and retry
 * (including unknown outcomes), refunds and reversals, money, the admin screens and logging.
 *
 * Run in e2e mode (npm run env:e2e) through tests/e2e/run.sh; talks only to stripe-mock. Works with
 * WooCommerce taxes on or off. Deletes the orders and products it creates and restores the settings
 * it changes.
 *
 * @package SplitTransfersForWooCommerce
 */

// phpcs:ignoreFile -- Test script run with wp eval-file, not plugin code.

use STFWC\Money;
use STFWC\Order_Lock;
use STFWC\Refund_Handler as RH;
use STFWC\Settings;
use STFWC\Stripe_Gateway;
use STFWC\Transfer_Processor as TP;
use STFWC\Transfer_Records as TR;

if ( ! has_filter( 'stfwc_stripe_client_config' ) ) {
	fwrite( STDERR, "stripe-mock override is off. Run npm run env:e2e first.\n" );
	exit( 1 );
}
add_filter( 'pre_wp_mail', '__return_false' );
wp_set_current_user( 1 );
require_once WC_ABSPATH . 'includes/admin/wc-meta-box-functions.php';
require_once WC_ABSPATH . 'includes/admin/class-wc-admin-meta-boxes.php';

$GLOBALS['stfwc_fails'] = 0;
function stfwc_check( $label, $cond, $extra = '' ) {
	if ( ! $cond ) {
		++$GLOBALS['stfwc_fails'];
	}
	echo ( $cond ? 'PASS ' : 'FAIL ' ) . $label . ( '' !== (string) $extra ? "  [$extra]" : '' ) . "\n";
}
function stfwc_recs( $id ) {
	return TR::get( wc_get_order( $id ) );
}
function stfwc_note_count( $id ) {
	return count( wc_get_order_notes( array( 'order_id' => $id ) ) );
}
function stfwc_pending( $hook, $args ) {
	return count( as_get_scheduled_actions( array( 'hook' => $hook, 'args' => $args, 'status' => 'pending' ), 'ids' ) );
}

// Any PHP notice or warning raised from plugin code is a failure.
set_error_handler(
	function ( $no, $str, $file, $line ) {
		if ( false !== strpos( $file, 'coinslice-split-transfers-for-woocommerce/includes' ) ) {
			stfwc_check( "no PHP notices from plugin code", false, "$str in " . basename( $file ) . ":$line" );
		}
		return false;
	}
);

// Lets one section point the client at an unreachable host. Runs after the stripe-mock override.
$GLOBALS['stfwc_api_base'] = null;
add_filter(
	'stfwc_stripe_client_config',
	function ( $c ) {
		if ( $GLOBALS['stfwc_api_base'] ) {
			$c['api_base'] = $GLOBALS['stfwc_api_base'];
		}
		return $c;
	},
	20
);

// --- Saved state, restored at the end ---
$saved_settings = get_option( Settings::OPTION, null );
$saved_tz       = get_option( 'timezone_string' );
$GLOBALS['stfwc_orders'] = array();
$products       = array();

update_option( 'timezone_string', 'America/Chicago' );
update_option(
	Settings::OPTION,
	array(
		'mode'                => 'test',
		'test_secret_key'     => 'sk_test_123',
		'test_webhook_secret' => 'whsec_e2e',
		'default_destination' => 'acct_default1234',
		'log_level'           => 'debug',
		'balance_fallback'    => 'yes',
		'reverse_on_refund'   => 'yes',
	)
);
Stripe_Gateway::reset();

// --- Products ---
$p = new WC_Product_Simple();
$p->set_name( 'STFWC core: split book' );
$p->set_regular_price( '100' );
$p->update_meta_data( '_stfwc_enabled', 'yes' );
$p->update_meta_data( '_stfwc_type', 'percent' );
$p->update_meta_data( '_stfwc_amount', '40' );
$p->save();
$plain = new WC_Product_Simple();
$plain->set_name( 'STFWC core: plain' );
$plain->set_regular_price( '20' );
$plain->save();

$vp   = new WC_Product_Variable();
$vp->set_name( 'STFWC core: shirt' );
$attr = new WC_Product_Attribute();
$attr->set_name( 'Size' );
$attr->set_options( array( 'S', 'M', 'L' ) );
$attr->set_visible( true );
$attr->set_variation( true );
$vp->set_attributes( array( $attr ) );
$vp->update_meta_data( '_stfwc_enabled', 'yes' );
$vp->update_meta_data( '_stfwc_type', 'percent' );
$vp->update_meta_data( '_stfwc_amount', '10' );
$vp->save();
$vars = array();
foreach ( array( 'S' => 'parent', 'M' => 'custom', 'L' => 'none' ) as $size => $mode ) {
	$v = new WC_Product_Variation();
	$v->set_parent_id( $vp->get_id() );
	$v->set_attributes( array( 'size' => $size ) );
	$v->set_regular_price( '50' );
	$v->update_meta_data( '_stfwc_variation_mode', $mode );
	if ( 'custom' === $mode ) {
		$v->update_meta_data( '_stfwc_type', 'fixed' );
		$v->update_meta_data( '_stfwc_amount', '5' );
		$v->update_meta_data( '_stfwc_destination', 'acct_custom12345' );
	}
	$v->save();
	$vars[ $mode ] = $v;
	$products[]    = $v->get_id();
}
array_push( $products, $vp->get_id(), $p->get_id(), $plain->get_id() );

function stfwc_new_order( $product, $qty = 1 ) {
	$o = wc_create_order();
	$i = $o->add_product( $product, $qty );
	$o->set_currency( 'USD' );
	$o->calculate_totals();
	$o->save();
	$GLOBALS['stfwc_orders'][] = $o->get_id();
	return array( $o, $i );
}

echo "# Transfers tied to the charge\n";
$o      = wc_create_order();
$i_book = $o->add_product( $p, 2 );
$o->add_product( $plain, 1 );
$i_s = $o->add_product( $vars['parent'], 1 );
$i_m = $o->add_product( $vars['custom'], 3 );
$o->add_product( $vars['none'], 1 );
$o->set_currency( 'USD' );
$o->calculate_totals();
$o->set_payment_method( 'stripe' );
$o->save();
$o->payment_complete( 'ch_3MockCharge' );
$oid      = $o->get_id();
$GLOBALS['stfwc_orders'][] = $oid;

stfwc_check( 'payment_complete queues exactly one job', 1 === stfwc_pending( TP::ACTION_ORDER, array( 'order_id' => $oid ) ) );
TP::run_order_job( $oid );
$r = stfwc_recs( $oid );
stfwc_check( 'three split lines recorded (no plain, no "none" variation)', 3 === count( $r ), implode( ',', array_keys( $r ) ) );
stfwc_check( 'book: 40% of 200.00 = 8000', 8000 === $r[ $i_book ]['amount'] && 'paid' === $r[ $i_book ]['status'], $r[ $i_book ]['amount'] . ' ' . $r[ $i_book ]['status'] . ' ' . $r[ $i_book ]['error'] );
stfwc_check( 'book: default destination + source_transaction', 'acct_default1234' === $r[ $i_book ]['destination'] && 'ch_3MockCharge' === $r[ $i_book ]['source'] );
stfwc_check( 'book: transfer id stored', 0 === strpos( $r[ $i_book ]['transfer_id'], 'tr_' ), $r[ $i_book ]['transfer_id'] );
stfwc_check( 'variation S inherits parent 10% of 50 = 500', 500 === $r[ $i_s ]['amount'] && 'paid' === $r[ $i_s ]['status'] );
stfwc_check( 'variation M custom fixed 5 x 3 = 1500 to own account', 1500 === $r[ $i_m ]['amount'] && 'acct_custom12345' === $r[ $i_m ]['destination'] );
stfwc_check( 'currency is order currency', 'usd' === $r[ $i_book ]['currency'] );

$notes = stfwc_note_count( $oid );
TP::run_order_job( $oid );
stfwc_check( 'rerun creates nothing new', $notes === stfwc_note_count( $oid ) && stfwc_recs( $oid ) == $r );
TP::maybe_queue( $oid );
stfwc_check( 'maybe_queue skips fully recorded order', 1 === stfwc_pending( TP::ACTION_ORDER, array( 'order_id' => $oid ) ) );

$last_note = wc_get_order_notes( array( 'order_id' => $oid, 'limit' => 1 ) );
stfwc_check( 'order note has no date (the note list already timestamps it)', ! preg_match( '/C[SD]T|\b(am|pm)\b|\d:\d\d/i', $last_note[0]->content ), $last_note[0]->content );
$first = current( stfwc_recs( $oid ) );
ob_start();
STFWC\Order_Meta_Box::render( wc_get_order( $oid ) );
$box = ob_get_clean();
stfwc_check( 'box Updated column uses site timezone', (bool) preg_match( '/C[SD]T/', TR::format_time( $first['updated'] ) ) && false !== strpos( $box, esc_html( TR::format_time( $first['updated'] ) ) ), TR::format_time( $first['updated'] ) );

echo "# Order lock\n";
$t = Order_Lock::acquire( $oid );
stfwc_check( 'lock acquired', '' !== $t );
stfwc_check( 'second acquire refused', '' === Order_Lock::acquire( $oid ) );
stfwc_check( 'processing while locked returns locked', 'locked' === TP::process_order( $oid ) );
Order_Lock::release( $oid, $t );
$t2 = Order_Lock::acquire( $oid );
stfwc_check( 'lock re-acquirable after release', '' !== $t2 );
Order_Lock::release( $oid, $t2 );
global $wpdb;
$wpdb->insert( $wpdb->options, array( 'option_name' => 'stfwc_lock_999999', 'option_value' => ( time() - 10 ) . '|stale', 'autoload' => 'no' ) );
$t3 = Order_Lock::acquire( 999999 );
stfwc_check( 'expired lock can be taken over', '' !== $t3 );
Order_Lock::release( 999999, $t3 );

echo "# PaymentIntent lookup\n";
list( $o_pi ) = stfwc_new_order( $p );
$o_pi->payment_complete( 'pi_3MockIntent' );
$charge = Stripe_Gateway::find_charge_id( wc_get_order( $o_pi->get_id() ) );
stfwc_check( 'pi_ transaction id resolves to latest_charge (or empty if mock has none)', '' === $charge || Stripe_Gateway::is_charge_id( $charge ), var_export( $charge, true ) );

echo "# Balance fallback (no charge)\n";
list( $o2, $i2 ) = stfwc_new_order( $p );
$o2->set_payment_method( 'cod' );
$o2->save();
$o2->payment_complete();
TP::run_order_job( $o2->get_id() );
$r2 = stfwc_recs( $o2->get_id() );
stfwc_check( 'no charge -> awaiting_balance', 'awaiting_balance' === $r2[ $i2 ]['status'], $r2[ $i2 ]['status'] );
stfwc_check( 'awaiting flag set', 'yes' === wc_get_order( $o2->get_id() )->get_meta( TR::META_AWAITING ) );
TP::run_balance_job(); // stripe-mock reports 0 USD available.
stfwc_check( 'balance job with 0 available keeps waiting', 'awaiting_balance' === stfwc_recs( $o2->get_id() )[ $i2 ]['status'] );
$avail = array( 'usd' => 1000 );
TP::process_order( $o2->get_id(), 0, $avail );
stfwc_check( 'insufficient balance keeps waiting', 'awaiting_balance' === stfwc_recs( $o2->get_id() )[ $i2 ]['status'] );
$avail = array( 'usd' => 10000 );
TP::process_order( $o2->get_id(), 0, $avail );
$r2 = stfwc_recs( $o2->get_id() );
stfwc_check( 'enough balance -> paid without source_transaction', 'paid' === $r2[ $i2 ]['status'] && '' === $r2[ $i2 ]['source'] );
stfwc_check( 'available balance decremented', 6000 === $avail['usd'], $avail['usd'] );
stfwc_check( 'awaiting flag cleared', '' === wc_get_order( $o2->get_id() )->get_meta( TR::META_AWAITING ) );

echo "# Failure and retry\n";
$s                        = get_option( Settings::OPTION );
$s['default_destination'] = '';
update_option( Settings::OPTION, $s );
list( $o3, $i3 ) = stfwc_new_order( $p );
$o3->payment_complete( 'ch_3Other' );
TP::run_order_job( $o3->get_id() );
$r3 = stfwc_recs( $o3->get_id() );
stfwc_check( 'missing destination -> failed', 'failed' === $r3[ $i3 ]['status'], $r3[ $i3 ]['error'] );
TP::run_order_job( $o3->get_id() );
stfwc_check( 'failed lines are not auto-retried', 1 === stfwc_recs( $o3->get_id() )[ $i3 ]['attempt'] );
$s['default_destination'] = 'acct_default1234';
update_option( Settings::OPTION, $s );
TP::retry_item( $o3->get_id(), $i3 );
$r3 = stfwc_recs( $o3->get_id() );
stfwc_check( 'retry after a definite failure -> paid with a new attempt number', 'paid' === $r3[ $i3 ]['status'] && 2 === $r3[ $i3 ]['attempt'], $r3[ $i3 ]['status'] . ' attempt ' . $r3[ $i3 ]['attempt'] );

// Unknown outcome (connection error): the retry must reuse the same idempotency key.
$GLOBALS['stfwc_api_base'] = 'http://host.docker.internal:1';
Stripe_Gateway::reset();
list( $o4, $i4 ) = stfwc_new_order( $p );
$o4->payment_complete( 'ch_3Timeout' );
TP::run_order_job( $o4->get_id() );
$r4 = stfwc_recs( $o4->get_id() )[ $i4 ];
stfwc_check( 'connection error -> failed with reuse_key', 'failed' === $r4['status'] && $r4['reuse_key'], $r4['error'] );
$GLOBALS['stfwc_api_base'] = null;
Stripe_Gateway::reset();
TP::retry_item( $o4->get_id(), $i4 );
$r4 = stfwc_recs( $o4->get_id() )[ $i4 ];
stfwc_check( 'retry after an unknown outcome reuses attempt 1 key', 'paid' === $r4['status'] && 1 === $r4['attempt'], $r4['status'] . ' attempt ' . $r4['attempt'] );

echo "# Refunds and reversals\n";
$refund = wc_create_refund( array( 'order_id' => $oid, 'amount' => 100, 'line_items' => array( $i_book => array( 'qty' => 1, 'refund_total' => 100 ) ) ) );
stfwc_check( 'refund queues a reversal job', 1 === stfwc_pending( RH::ACTION, array( 'order_id' => $oid, 'refund_id' => $refund->get_id() ) ) );
RH::run_job( $oid, $refund->get_id() );
$r = stfwc_recs( $oid );
stfwc_check( 'line refund reverses half of book transfer (4000)', 4000 === $r[ $i_book ]['reversed'], $r[ $i_book ]['reversed'] );
stfwc_check( 'other lines untouched by line refund', 0 === $r[ $i_s ]['reversed'] && 0 === $r[ $i_m ]['reversed'] );
RH::run_job( $oid, $refund->get_id() );
stfwc_check( 'same refund not reversed twice', 4000 === stfwc_recs( $oid )[ $i_book ]['reversed'] );

$refund_full = wc_create_refund( array( 'order_id' => $oid, 'amount' => wc_get_order( $oid )->get_remaining_refund_amount() ) );
RH::run_job( $oid, $refund_full->get_id() );
$r = stfwc_recs( $oid );
stfwc_check( 'full refund reverses everything left', 8000 === $r[ $i_book ]['reversed'] && 500 === $r[ $i_s ]['reversed'] && 1500 === $r[ $i_m ]['reversed'], "{$r[$i_book]['reversed']} {$r[$i_s]['reversed']} {$r[$i_m]['reversed']}" );

// Amount-only partial refund: the refund's share of the order total (which includes tax, if any).
$o3_total = (float) wc_get_order( $o3->get_id() )->get_total();
$expected = (int) round( 4000 * 25 / $o3_total );
$rf3      = wc_create_refund( array( 'order_id' => $o3->get_id(), 'amount' => 25 ) );
RH::run_job( $o3->get_id(), $rf3->get_id() );
$got = stfwc_recs( $o3->get_id() )[ $i3 ]['reversed'];
stfwc_check( "amount-only refund of 25 on a {$o3_total} order reverses pro rata ({$expected})", $expected === $got, $got );

$s['reverse_on_refund'] = 'no';
update_option( Settings::OPTION, $s );
$rf2 = wc_create_refund( array( 'order_id' => $o2->get_id(), 'amount' => 10 ) );
stfwc_check( 'reversals off -> no job for a new refund', 0 === stfwc_pending( RH::ACTION, array( 'order_id' => $o2->get_id(), 'refund_id' => $rf2->get_id() ) ) );

echo "# Money and settings\n";
stfwc_check( 'JPY zero-decimal', 1234 === Money::to_minor( 1234, 'JPY' ) );
stfwc_check( 'KWD three-decimal rounds to multiple of 10', 1230 === Money::to_minor( 1.2345, 'KWD' ) );
stfwc_check( 'USD', 1999 === Money::to_minor( 19.99, 'USD' ) );
stfwc_check( 'constant_for empty when the constant is undefined', '' === Settings::constant_for( 'test_secret_key' ) );

echo "# Admin screens\n";
ob_start();
STFWC\Settings_Page::render();
$html = ob_get_clean();
stfwc_check( 'settings page renders', false !== strpos( $html, 'coinslice-split-transfers/v1/webhook' ) );
stfwc_check( 'saved secret never printed', false === strpos( $html, 'sk_test_123' ) && false === strpos( $html, 'whsec_e2e' ) );
stfwc_check( 'shows masked hint', false !== strpos( $html, 'ends in _123' ) );

$old = get_option( Settings::OPTION );
$out = STFWC\Settings_Page::sanitize( array( 'mode' => 'test', 'test_secret_key' => '', 'live_secret_key' => 'pk_live_wrong', 'default_destination' => 'bogus', 'log_level' => 'nope' ) );
stfwc_check( 'blank secret keeps saved value', 'sk_test_123' === $out['test_secret_key'] );
stfwc_check( 'wrong key prefix rejected', '' === $out['live_secret_key'] );
stfwc_check( 'bad account id rejected (keeps old)', $old['default_destination'] === $out['default_destination'] );
stfwc_check( 'bad log level -> error', 'error' === $out['log_level'] );
$out = STFWC\Settings_Page::sanitize( array( 'clear_test_secret_key' => '1' ) );
stfwc_check( 'remove checkbox clears secret', '' === $out['test_secret_key'] );
stfwc_check( 'errors registered for bad input', count( get_settings_errors( Settings::OPTION ) ) >= 2 );

$GLOBALS['product_object'] = wc_get_product( $p->get_id() );
ob_start();
STFWC\Product_Fields::render_panel();
$html = ob_get_clean();
stfwc_check( 'product panel renders with saved values', false !== strpos( $html, 'stfwc_product_data' ) && false !== strpos( $html, 'value="40"' ) );
ob_start();
STFWC\Product_Fields::render_variation( 0, array(), get_post( $vars['custom']->get_id() ) );
$html = ob_get_clean();
stfwc_check( 'variation fields render', false !== strpos( $html, 'stfwc_variation_mode[0]' ) );

ob_start();
STFWC\Order_Meta_Box::render( wc_get_order( $oid ) );
$html = ob_get_clean();
stfwc_check( 'order box renders transfers and reversals', false !== strpos( $html, 'tr_' ) && false !== strpos( $html, 'reversed' ) );

list( $o5 ) = stfwc_new_order( $p );
$o5->update_meta_data( TR::META, array( 99 => array( 'item_id' => 99, 'name' => 'X', 'status' => 'failed', 'amount' => 100, 'currency' => 'usd', 'destination' => 'acct_x', 'transfer_id' => '', 'error' => 'boom <script>', 'reversed' => 0, 'livemode' => false, 'updated' => time(), 'attempt' => 1 ) ) );
$o5->save();
ob_start();
STFWC\Order_Meta_Box::render( wc_get_order( $o5->get_id() ) );
$html = ob_get_clean();
stfwc_check( 'failed row has a nonced retry link', (bool) preg_match( '/admin-post\.php\?action=stfwc_retry_transfer[^"]*_wpnonce=/', $html ) );
stfwc_check( 'error text escaped', false === strpos( $html, '<script>' ) );

echo "# Logging\n";
$s['log_level'] = 'off';
update_option( Settings::OPTION, $s );
$size = function () {
	clearstatcache();
	$total = 0;
	foreach ( glob( WC_LOG_DIR . 'split-transfers*' ) as $f ) {
		$total += filesize( $f );
	}
	return $total;
};
$before = $size();
STFWC\Logger::error( 'should not appear' );
stfwc_check( 'log level off writes nothing', $before === $size() );

// --- Clean up ---
restore_error_handler();
foreach ( as_get_scheduled_actions( array( 'group' => TP::GROUP, 'status' => 'pending', 'per_page' => -1 ), 'ids' ) as $action_id ) {
	$args = ActionScheduler::store()->fetch_action( $action_id )->get_args();
	if ( isset( $args['order_id'] ) && in_array( (int) $args['order_id'], $GLOBALS['stfwc_orders'], true ) ) {
		ActionScheduler::store()->cancel_action( $action_id );
	}
}
foreach ( $GLOBALS['stfwc_orders'] as $id ) {
	$order = wc_get_order( $id );
	if ( $order ) {
		foreach ( $order->get_refunds() as $refund_obj ) {
			$refund_obj->delete( true );
		}
		$order->delete( true );
	}
}
foreach ( $products as $id ) {
	$product = wc_get_product( $id );
	if ( $product ) {
		$product->delete( true );
	}
}
if ( null === $saved_settings ) {
	delete_option( Settings::OPTION );
} else {
	update_option( Settings::OPTION, $saved_settings );
}
update_option( 'timezone_string', $saved_tz );

echo $GLOBALS['stfwc_fails'] ? "{$GLOBALS['stfwc_fails']} FAILED\n" : "ALL PASSED\n";
exit( $GLOBALS['stfwc_fails'] ? 1 : 0 );
