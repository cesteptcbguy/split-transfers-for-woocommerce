#!/usr/bin/env bash
# Copy the release files (everything not in .distignore) to build/coinslice-split-transfers-for-woocommerce/,
# then zip them as build/coinslice-split-transfers-for-woocommerce.zip (the folder inside the zip is the slug).
# Run `composer install` first so vendor-prefixed/ (the namespaced Stripe library) is current.
set -euo pipefail
cd "$(dirname "$0")/.."
slug=coinslice-split-transfers-for-woocommerce
version=$(sed -n 's/^ \* Version: *//p' "$slug.php")
test -f vendor-prefixed/autoload.php || { echo "vendor-prefixed/ is missing: run composer install" >&2; exit 1; }
rm -rf build
mkdir -p "build/$slug"
rsync -a --exclude-from=.distignore ./ "build/$slug/"
# Refuse to package anything that looks like a Stripe key (vendored docs once shipped an example key).
if leaks=$(grep -rlE '(sk|rk)_(test|live)_[A-Za-z0-9]{10,}|whsec_[A-Za-z0-9]{10,}' "build/$slug"); then
	echo "error: key-shaped strings found in the release, not building:" >&2
	echo "$leaks" >&2
	exit 1
fi
(cd build && zip -rqX "$slug.zip" "$slug" -x '*.DS_Store')
echo "Built build/$slug and build/$slug.zip (version $version)"
