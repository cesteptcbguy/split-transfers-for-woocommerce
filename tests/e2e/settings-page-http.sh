#!/usr/bin/env bash
# Saves WooCommerce > Split Transfers through the real form (wp-login.php, options.php) as an
# administrator and as a Shop Manager, on a fresh install, and checks what is stored and shown.
# Regression test for bugs 1 and 2. Needs wp-env running (npm run env:e2e). Restores the settings.
set -uo pipefail # no -e: a failed check is counted, not fatal
cd "$(dirname "$0")/../.."
# shellcheck source=bin/env-common.sh
. bin/env-common.sh

site=http://localhost:8890
page="$site/wp-admin/admin.php?page=coinslice-split-transfers-for-woocommerce"
work=$(mktemp -d)
fails=0

check() { # label condition-exit-code
	if [ "$2" -eq 0 ]; then echo "PASS $1"; else echo "FAIL $1"; fails=$((fails + 1)); fi
}
option_field() { # key -> stored value
	wp_exec "" "wp option pluck stfwc_settings $1 2>/dev/null || true"
}

backup=$(wp_exec "" 'wp option get stfwc_settings --format=json 2>/dev/null || true')
manager_pass=$(openssl rand -hex 16)
export manager_pass
wp_exec "manager_pass" '
	wp user get stfwc_test_manager --field=ID >/dev/null 2>&1 ||
		wp user create stfwc_test_manager stfwc_test_manager@example.com --role=shop_manager --quiet --porcelain >/dev/null
	wp user update stfwc_test_manager --user_pass="$manager_pass" --skip-email --quiet
'
restore() {
	if [ -n "$backup" ]; then
		printf '%s' "$backup" | docker exec -i -w /var/www/html "$(cli_container)" wp option update stfwc_settings --format=json --quiet
	else
		wp_exec "" 'wp option delete stfwc_settings --quiet' || true
	fi
	rm -rf "$work"
}
trap restore EXIT

login() { # user pass jar
	curl -s -o /dev/null -c "$3" "$site/wp-login.php"
	curl -s -o /dev/null -b "$3" -c "$3" --data-urlencode "log=$1" --data-urlencode "pwd=$2" \
		--data-urlencode "testcookie=1" --data-urlencode "wp-submit=Log In" "$site/wp-login.php"
}
save() { # jar out [extra --data-urlencode args...]: loads the page, posts the form, follows the redirect
	local jar=$1 out=$2 nonce
	shift 2
	nonce=$(curl -s -b "$jar" "$page" | sed -n 's/.*name="_wpnonce" value="\([^"]*\)".*/\1/p' | head -n 1)
	curl -s -L -b "$jar" -c "$jar" -o "$out" \
		--data-urlencode "option_page=stfwc_settings_group" --data-urlencode "action=update" \
		--data-urlencode "_wpnonce=$nonce" --data-urlencode "_wp_http_referer=/wp-admin/admin.php?page=coinslice-split-transfers-for-woocommerce" \
		--data-urlencode "stfwc_settings[mode]=test" --data-urlencode "stfwc_settings[log_level]=error" \
		"$@" "$site/wp-admin/options.php"
}

for who in admin stfwc_test_manager; do
	jar="$work/$who.jar"
	if [ "$who" = admin ]; then login admin password "$jar"; else login "$who" "$manager_pass" "$jar"; fi

	# Fresh install: no saved option, both checkboxes left unchecked.
	wp_exec "" 'wp option delete stfwc_settings --quiet 2>/dev/null || true'
	save "$jar" "$work/ok.html" --data-urlencode "stfwc_settings[default_destination]="
	grep -q 'Settings saved.' "$work/ok.html"; check "$who: \"Settings saved.\" shown" $?
	[ "$(option_field balance_fallback)" = no ]; check "$who: fresh save, Balance fallback unchecked -> no" $?
	[ "$(option_field reverse_on_refund)" = no ]; check "$who: fresh save, Reverse on refund unchecked -> no" $?

	# Checked boxes still save as yes.
	save "$jar" "$work/on.html" --data-urlencode "stfwc_settings[balance_fallback]=1" --data-urlencode "stfwc_settings[reverse_on_refund]=1"
	[ "$(option_field balance_fallback)$(option_field reverse_on_refund)" = yesyes ]; check "$who: checked boxes -> yes" $?

	# Validation errors.
	save "$jar" "$work/bad.html" --data-urlencode "stfwc_settings[default_destination]=bogus" \
		--data-urlencode "stfwc_settings[test_secret_key]=pk_test_wrongprefix"
	grep -q 'Default connected account was not saved' "$work/bad.html"; check "$who: bad acct_ ID error shown" $?
	grep -q 'Test secret key was not saved' "$work/bad.html"; check "$who: bad key prefix error shown" $?
	! grep -q 'Settings saved.' "$work/bad.html"; check "$who: no \"Settings saved.\" when a field was rejected" $?
done

if [ "$fails" -gt 0 ]; then echo "$fails FAILED"; exit 1; fi
echo "ALL PASSED"
