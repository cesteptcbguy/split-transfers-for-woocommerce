#!/usr/bin/env bash
# npm run env:stripe-test
# Starts wp-env wired to your real Stripe TEST-mode account (no stripe-mock):
#   - plugin constants STFWC_TEST_SECRET_KEY / STFWC_TEST_WEBHOOK_SECRET in wp-config.php
#   - plugin settings: test mode, default connected account, log level debug
#   - WooCommerce Stripe Payment Gateway installed and set to test mode with the same account
# Secrets are read from .env.stripe-test (gitignored) and written only to wp-env's wp-config.php
# under ~/.wp-env, never to this repository, a host command line, or the terminal.
set -euo pipefail
trap 'echo "error: $(basename "$0") stopped at line $LINENO (exit $?)." >&2' ERR
cd "$(dirname "$0")/.."
# shellcheck source=bin/env-common.sh
. bin/env-common.sh

env_file="${STFWC_ENV_FILE:-.env.stripe-test}"
if [ ! -f "$env_file" ]; then
	echo "Missing $env_file. Run: cp .env.stripe-test.example .env.stripe-test  and fill in your test keys." >&2
	exit 1
fi

STFWC_SK=$(read_env_var "$env_file" STFWC_STRIPE_SECRET_KEY)
STFWC_WH=$(read_env_var "$env_file" STFWC_WEBHOOK_SECRET)
STFWC_ACCT=$(read_env_var "$env_file" STFWC_DEFAULT_ACCOUNT)
WC_PK=$(read_env_var "$env_file" WC_STRIPE_TEST_PUBLISHABLE_KEY)
WC_SK=$(read_env_var "$env_file" WC_STRIPE_TEST_SECRET_KEY)
export STFWC_SK STFWC_WH STFWC_ACCT WC_PK WC_SK

fail() { echo "error: $*" >&2; exit 1; }
case "$STFWC_SK$WC_SK$WC_PK$STFWC_ACCT" in *replace_me*) fail "$env_file still has placeholder values." ;; esac
case "$STFWC_SK" in sk_test_*|rk_test_*) ;; *) fail "STFWC_STRIPE_SECRET_KEY must be a test key (sk_test_… or rk_test_…)." ;; esac
case "$WC_SK" in sk_test_*|rk_test_*) ;; *) fail "WC_STRIPE_TEST_SECRET_KEY must be a test key (sk_test_… or rk_test_…)." ;; esac
case "$WC_PK" in pk_test_*) ;; *) fail "WC_STRIPE_TEST_PUBLISHABLE_KEY must start with pk_test_." ;; esac
[[ "$STFWC_ACCT" =~ ^acct_[A-Za-z0-9]{6,}$ ]] || fail "STFWC_DEFAULT_ACCOUNT must look like acct_…"
if [ -n "$STFWC_WH" ]; then
	case "$STFWC_WH" in whsec_*) ;; *) fail "STFWC_WEBHOOK_SECRET must start with whsec_ (or be blank)." ;; esac
fi

# Ask Stripe which account each key belongs to. The key goes to curl on stdin, not the command line.
stripe_get() { # key path -> response body; non-zero exit on HTTP errors
	printf 'user = "%s:"\n' "$1" | curl -sS --fail --config - "https://api.stripe.com/v1/$2"
}
json_id() { python3 -I -c 'import sys,json; print(json.load(sys.stdin).get("id",""))'; }

if [ "${STFWC_SKIP_STRIPE_VERIFY:-}" = "1" ]; then
	echo "Skipping Stripe account checks (STFWC_SKIP_STRIPE_VERIFY=1)."
else
	echo "Checking keys with Stripe…"
	platform=$(stripe_get "$STFWC_SK" account | json_id) || fail "Stripe rejected STFWC_STRIPE_SECRET_KEY."
	gateway=$(stripe_get "$WC_SK" account | json_id) || fail "Stripe rejected WC_STRIPE_TEST_SECRET_KEY."
	[ "$platform" = "$gateway" ] || fail "The plugin key ($platform) and gateway key ($gateway) are different Stripe accounts. Transfers need the charge and the transfer on the same account."
	stripe_get "$STFWC_SK" "accounts/$STFWC_ACCT" >/dev/null ||
		fail "$STFWC_ACCT is not a connected account of $platform in test mode (or Connect isn't enabled)."
	echo "  Platform account $platform; $STFWC_ACCT is connected to it."
fi

echo "Starting wp-env…"
npx wp-env start >/dev/null

echo "Turning stripe-mock off and setting plugin constants…"
wp_exec "STFWC_SK STFWC_WH" '
	set -e
	wp plugin activate coinslice-split-transfers-for-woocommerce --quiet
	wp config delete STFWC_DEV_STRIPE_MOCK --quiet 2>/dev/null || true
	wp config delete STFWC_DEV_STRIPE_MOCK_URL --quiet 2>/dev/null || true
	wp config set STFWC_TEST_SECRET_KEY "$STFWC_SK" --type=constant --quiet
	if [ -n "$STFWC_WH" ]; then
		wp config set STFWC_TEST_WEBHOOK_SECRET "$STFWC_WH" --type=constant --quiet
	else
		wp config delete STFWC_TEST_WEBHOOK_SECRET --quiet 2>/dev/null || true
	fi
'
if [ -z "$STFWC_WH" ]; then
	echo "  STFWC_WEBHOOK_SECRET is blank: run 'npm run stripe:listen', paste the whsec_ into $env_file, and rerun this."
fi

echo "Plugin settings: test mode, default account, log level debug…"
wp_exec "STFWC_ACCT" '
	wp eval '"'"'
	$s = get_option( "stfwc_settings", array() );
	update_option( "stfwc_settings", array_merge( is_array( $s ) ? $s : array(), array(
		"mode"                => "test",
		"default_destination" => getenv( "STFWC_ACCT" ),
		"log_level"           => "debug",
		"test_secret_key"     => "",
		"test_webhook_secret" => "",
	) ) );
	'"'"'
'

echo "WooCommerce Stripe Payment Gateway: install and set test mode…"
wp_exec "WC_PK WC_SK" '
	set -e
	wp plugin is-installed woocommerce-gateway-stripe || wp plugin install woocommerce-gateway-stripe --quiet
	wp plugin activate woocommerce-gateway-stripe --quiet
	wp eval '"'"'
	$s = WC_Stripe_Helper::get_stripe_settings();
	$s["enabled"]              = "yes";
	$s["testmode"]             = "yes";
	$s["test_publishable_key"] = getenv( "WC_PK" );
	$s["test_secret_key"]      = getenv( "WC_SK" );
	WC_Stripe_Helper::update_main_stripe_settings( $s );
	'"'"'
'

echo
echo "Check:"
wp_exec "" '
	wp eval '"'"'
	$last4 = function ( $v ) { return $v ? "…" . substr( $v, -4 ) : "(not set)"; };
	$from  = function ( $key ) { $c = STFWC\Settings::constant_for( $key ); return $c ? $c : "settings page"; };
	printf( "  %-26s %s\n", "stripe-mock override:", has_filter( "stfwc_stripe_client_config" ) ? "ACTIVE (unexpected!)" : "off" );
	printf( "  %-26s %s\n", "plugin mode:", STFWC\Settings::is_live() ? "LIVE (unexpected!)" : "test" );
	printf( "  %-26s %s from %s\n", "plugin secret key:", $last4( STFWC\Settings::secret_key() ), $from( "test_secret_key" ) );
	printf( "  %-26s %s from %s\n", "plugin webhook secret:", $last4( STFWC\Settings::webhook_secret() ), $from( "test_webhook_secret" ) );
	printf( "  %-26s %s\n", "default account:", STFWC\Settings::default_destination() );
	printf( "  %-26s %s\n", "log level:", STFWC\Settings::get( "log_level" ) );
	printf( "  %-26s %s\n", "gateway test mode:", WC_Stripe_Mode::is_test() ? "yes" : "NO" );
	printf( "  %-26s %s\n", "gateway connected (test):", WC_Stripe_Helper::is_connected( "test" ) ? "yes" : "NO" );
	printf( "  %-26s %s\n", "webhook URL:", STFWC\Webhook_Controller::url() );
	'"'"'
'
echo
echo "Ready: http://localhost:8890/wp-admin (admin / password). Run 'npm run stripe:listen' in another terminal."
