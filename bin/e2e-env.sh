#!/usr/bin/env bash
# npm run env:e2e
# Starts stripe-mock (OrbStack/Docker) and wp-env in e2e mode: removes the real Stripe test
# constants, and sets STFWC_DEV_STRIPE_MOCK so dev/mu-plugins/stfwc-dev-stripe-mock.php points
# the plugin's Stripe client at stripe-mock. The override is inactive in every other mode.
set -euo pipefail
trap 'echo "error: $(basename "$0") stopped at line $LINENO (exit $?)." >&2' ERR
cd "$(dirname "$0")/.."
# shellcheck source=bin/env-common.sh
. bin/env-common.sh

if ! docker ps --format '{{.Names}}' | grep -qx stfwc-stripe-mock; then
	docker rm -f stfwc-stripe-mock >/dev/null 2>&1 || true # a stopped leftover would block the name
	echo "Starting stripe-mock…"
	docker run -d --rm --name stfwc-stripe-mock -p 12111:12111 stripe/stripe-mock:latest >/dev/null
fi
# The port can accept connections before stripe-mock is listening (empty replies), so poll explicitly.
ready=""
for _ in $(seq 1 30); do
	if curl -s -o /dev/null --max-time 2 -u sk_test_123: http://localhost:12111/v1/balance; then
		ready=1
		break
	fi
	sleep 1
done
[ -n "$ready" ] || { echo "error: stripe-mock didn't answer on localhost:12111 within 30s." >&2; exit 1; }

echo "Starting wp-env…"
npx wp-env start >/dev/null

wp_exec "" '
	set -e
	wp plugin activate coinslice-split-transfers-for-woocommerce --quiet
	wp config delete STFWC_TEST_SECRET_KEY --quiet 2>/dev/null || true
	wp config delete STFWC_TEST_WEBHOOK_SECRET --quiet 2>/dev/null || true
	wp config set STFWC_DEV_STRIPE_MOCK true --raw --type=constant --quiet
	wp eval '"'"'
	$s = get_option( "stfwc_settings", array() );
	update_option( "stfwc_settings", array_merge( is_array( $s ) ? $s : array(), array(
		"mode"                => "test",
		"test_secret_key"     => "sk_test_123",
		"test_webhook_secret" => "whsec_e2e",
		"default_destination" => "acct_default1234",
		"log_level"           => "debug",
	) ) );
	printf( "stripe-mock override: %s\n", has_filter( "stfwc_stripe_client_config" ) ? "active" : "OFF (unexpected!)" );
	'"'"'
'
echo "e2e mode ready. Stop the mock with: docker stop stfwc-stripe-mock"
