#!/usr/bin/env bash
# npm run stripe:listen
# Forwards balance.available events from your Stripe test account to the local webhook endpoint,
# after printing the signing secret to paste into .env.stripe-test as STFWC_WEBHOOK_SECRET.
set -euo pipefail
trap 'echo "error: $(basename "$0") stopped at line $LINENO (exit $?)." >&2' ERR
cd "$(dirname "$0")/.."
# shellcheck source=bin/env-common.sh
. bin/env-common.sh

url="http://localhost:8890/wp-json/coinslice-split-transfers/v1/webhook"
env_file="${STFWC_ENV_FILE:-.env.stripe-test}"

if ! command -v stripe >/dev/null 2>&1; then
	echo "The Stripe CLI isn't installed. Install it with:  brew install stripe/stripe-cli/stripe" >&2
	exit 1
fi

# Pin the CLI to the same account as the plugin. STRIPE_API_KEY keeps the key off the command line.
if [ -f "$env_file" ]; then
	key=$(read_env_var "$env_file" STFWC_STRIPE_SECRET_KEY)
	case "$key" in
		sk_test_*) export STRIPE_API_KEY="$key" ;;
		*) echo "Using your 'stripe login' account (STFWC_STRIPE_SECRET_KEY isn't an sk_test_ key)." ;;
	esac
	current=$(read_env_var "$env_file" STFWC_WEBHOOK_SECRET)
else
	current=""
	echo "No $env_file found; using your 'stripe login' account."
fi

secret=$(stripe listen --print-secret)
echo
echo "Webhook signing secret: $secret"
if [ "$secret" = "$current" ]; then
	echo "It already matches STFWC_WEBHOOK_SECRET in $env_file."
else
	echo "Paste into $env_file:  STFWC_WEBHOOK_SECRET=$secret"
	echo "then run 'npm run env:stripe-test' again so the plugin uses it."
fi
echo

exec stripe listen --events balance.available --forward-to "$url"
