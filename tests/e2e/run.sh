#!/usr/bin/env bash
# npm run test:e2e — end-to-end and regression tests against wp-env in e2e mode (stripe-mock). Run npm run env:e2e first.
set -euo pipefail
cd "$(dirname "$0")/../.."
# shellcheck source=bin/env-common.sh
. bin/env-common.sh

status=0
echo "== tests/e2e/core.php"
wp_exec "" 'wp eval-file wp-content/plugins/coinslice-split-transfers-for-woocommerce/tests/e2e/core.php' || status=1
echo
echo "== tests/e2e/regressions.php"
wp_exec "" 'wp eval-file wp-content/plugins/coinslice-split-transfers-for-woocommerce/tests/e2e/regressions.php' || status=1
echo
echo "== tests/e2e/admin-ux.php"
wp_exec "" 'wp eval-file wp-content/plugins/coinslice-split-transfers-for-woocommerce/tests/e2e/admin-ux.php' || status=1
echo
echo "== tests/e2e/settings-page-http.sh"
bash tests/e2e/settings-page-http.sh || status=1
echo
echo "== tests/e2e/admin-ux-http.sh (HPOS, then legacy storage)"
bash tests/e2e/admin-ux-http.sh || status=1
exit "$status"
