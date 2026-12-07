#!/usr/bin/env bash
# Retry button, retry notices and the orders list filter, through real admin requests, with HPOS on
# and with legacy order storage. Needs wp-env in e2e mode (npm run env:e2e). Leaves HPOS on and
# restores the plugin settings.
set -uo pipefail # no -e: a failed check is counted, not fatal
cd "$(dirname "$0")/../.."
# shellcheck source=bin/env-common.sh
. bin/env-common.sh

site=http://localhost:8890
work=$(mktemp -d)
jar="$work/admin.jar"
fails=0

check() { # label condition-exit-code
	if [ "$2" -eq 0 ]; then echo "PASS $1"; else echo "FAIL $1"; fails=$((fails + 1)); fi
}
php() { # code -> output of wp eval
	STFWC_PHP=$1
	export STFWC_PHP
	wp_exec "STFWC_PHP" 'wp eval "add_filter( \"pre_wp_mail\", \"__return_false\" ); $STFWC_PHP" 2>/dev/null'
}
decode() { sed -e 's/&#038;/\&/g' -e 's/&amp;/\&/g'; }
retry_url() { # edit-page-url -> first retry link on it
	curl -s -b "$jar" "$1" | grep -o 'href="[^"]*stfwc_retry_transfer[^"]*"' | head -n 1 | sed -e 's/^href="//' -e 's/"$//' | decode
}
transfer_notes() { # order -> number of "created" notes
	php "echo count( array_filter( wp_list_pluck( wc_get_order_notes( array( 'order_id' => $1 ) ), 'content' ), function ( \$n ) { return false !== strpos( \$n, 'created. Transfer ID' ); } ) );"
}

backup=$(wp_exec "" 'wp option get stfwc_settings --format=json 2>/dev/null || true')
restore() {
	wp_exec "" 'wp wc hpos sync --quiet >/dev/null 2>&1; wp wc hpos enable --quiet >/dev/null 2>&1' || true
	if [ -n "$backup" ]; then
		printf '%s' "$backup" | docker exec -i -w /var/www/html "$(cli_container)" wp option update stfwc_settings --format=json --quiet
	fi
	rm -rf "$work"
}
trap restore EXIT

php "update_option( 'stfwc_settings', array_merge( (array) get_option( 'stfwc_settings', array() ), array( 'default_destination' => '', 'balance_fallback' => 'yes' ) ) );"
curl -s -o /dev/null -c "$jar" "$site/wp-login.php"
curl -s -o /dev/null -b "$jar" -c "$jar" --data "log=admin&pwd=password&testcookie=1&wp-submit=Log+In" "$site/wp-login.php"

for mode in hpos legacy; do
	echo "# Order storage: $mode"
	if [ "$mode" = legacy ]; then
		wp_exec "" 'wp wc hpos sync --quiet >/dev/null 2>&1; wp wc hpos disable --quiet' >/dev/null 2>&1
		list="$site/wp-admin/edit.php?post_type=shop_order"
		row=post
	else
		list="$site/wp-admin/admin.php?page=wc-orders"
		row=order
	fi

	# A product whose account ID is invalid, so its transfers fail; three paid orders.
	read -r product failed racy paid < <(php '
		$p = new WC_Product_Simple(); $p->set_name( "STFWC HTTP product" ); $p->set_regular_price( "10" );
		$p->update_meta_data( "_stfwc_enabled", "yes" ); $p->update_meta_data( "_stfwc_type", "percent" ); $p->update_meta_data( "_stfwc_amount", "50" );
		$p->update_meta_data( "_stfwc_destination", "acct_bad" ); $p->save();
		$ids = array( $p->get_id() );
		foreach ( array( "ch_3HttpA", "ch_3HttpB" ) as $ch ) {
			$o = wc_create_order(); $o->add_product( $p, 1 ); $o->calculate_totals(); $o->save(); $o->payment_complete( $ch );
			STFWC\Transfer_Processor::run_order_job( $o->get_id() ); $ids[] = $o->get_id();
		}
		$plain = new WC_Product_Simple(); $plain->set_name( "STFWC plain" ); $plain->set_regular_price( "5" ); $plain->save();
		$o = wc_create_order(); $o->add_product( $plain, 1 ); $o->calculate_totals(); $o->save(); $o->payment_complete( "ch_3HttpC" ); $ids[] = $o->get_id();
		$plain->delete( true );
		echo implode( " ", $ids );')
	edit=$(php "echo wc_get_order( $failed )->get_edit_order_url();" | decode)

	# Retry while the account ID is still invalid: error notice with the reason.
	url=$(retry_url "$edit")
	[ -n "$url" ]; check "$mode: failed row has a Retry link" $?
	curl -s -L -b "$jar" "$url" > "$work/r1.html"
	grep -q 'notice-error.*failed: No valid connected account ID' "$work/r1.html"; check "$mode: failed retry shows an error notice with the reason" $?
	grep -q 'notice notice-error inline' "$work/r1.html"; check "$mode: the result is repeated inside the Split Transfers box" $?

	# Fix the account, retry, but open another admin page before the order: the notice waits for its order.
	php "\$p = wc_get_product( $product ); \$p->update_meta_data( '_stfwc_destination', 'acct_fixed12345' ); \$p->save();" >/dev/null
	url=$(retry_url "$edit")
	curl -s -o /dev/null -b "$jar" "$url"
	curl -s -b "$jar" "$site/wp-admin/index.php" > "$work/dash.html"
	! grep -q 'sent to acct_fixed12345' "$work/dash.html"; check "$mode: retry notice not shown on an unrelated admin page" $?
	curl -s -b "$jar" "$edit" > "$work/r2.html"
	grep -q 'notice-success.*Split transfer of .* sent to acct_fixed12345. Transfer ID: tr_' "$work/r2.html"; check "$mode: successful retry shows a success notice with the transfer ID" $?
	! grep -q 'stfwc_retry_transfer' "$work/r2.html"; check "$mode: Retry link gone once the transfer is paid" $?

	# Second click on the same (stale) link: nothing is sent again.
	curl -s -L -b "$jar" "$url" > "$work/r3.html"
	grep -q 'Nothing to retry: this split transfer&#039;s status is now &quot;Transferred&quot;' "$work/r3.html"; check "$mode: second click says nothing to retry" $?
	[ "$(transfer_notes "$failed")" = 1 ]; check "$mode: exactly one transfer after two clicks" $?

	# Two clicks at the same moment.
	url=$(retry_url "$(php "echo wc_get_order( $racy )->get_edit_order_url();" | decode)")
	curl -s -o /dev/null -b "$jar" "$url" &
	curl -s -o /dev/null -b "$jar" "$url" &
	wait
	[ "$(transfer_notes "$racy")" = 1 ]; check "$mode: exactly one transfer after two simultaneous clicks" $?

	# Orders list filter. Put the racy order back to failed so the list has one failed order.
	php "\$o = wc_get_order( $racy ); \$r = STFWC\Transfer_Records::get( \$o ); foreach ( \$r as &\$x ) { \$x['status'] = 'failed'; } STFWC\Transfer_Records::set( \$o, \$r ); \$o->save();" >/dev/null
	curl -s -b "$jar" "$list" > "$work/list.html"
	grep -q 'id="stfwc-transfer-status-filter"' "$work/list.html"; check "$mode: orders list has the Split Transfers filter" $?
	curl -s -b "$jar" "$list&stfwc_transfer_status=failed" > "$work/failed.html"
	grep -q "id=\"$row-$racy\"" "$work/failed.html"; check "$mode: failed filter lists the failed order" $?
	! grep -qE "id=\"$row-($failed|$paid)\"" "$work/failed.html"; check "$mode: failed filter hides paid and non-split orders" $?
	grep -q "id=\"$row-$paid\"" "$work/list.html"; check "$mode: unfiltered list still shows every order" $?

	php "foreach ( array( $failed, $racy, $paid ) as \$id ) { as_unschedule_all_actions( '', array( 'order_id' => \$id ), 'coinslice-split-transfers-for-woocommerce' ); wc_get_order( \$id )->delete( true ); } wc_get_product( $product )->delete( true );" >/dev/null
done

if [ "$fails" -gt 0 ]; then echo "$fails FAILED"; exit 1; fi
echo "ALL PASSED"
