# Running against a real Stripe test account

The local wp-env site can run in two modes:

| Mode | Command | Stripe API | Keys come from |
| --- | --- | --- | --- |
| **Stripe test** | `npm run env:stripe-test` | api.stripe.com, your test account | `.env.stripe-test` (gitignored) → wp-config constants |
| **e2e (mock)** | `npm run env:e2e` | stripe-mock in OrbStack | fixed fake values |

Only one mode is active at a time. Each command removes the other mode's settings. The stripe-mock override (`dev/mu-plugins/stfwc-dev-stripe-mock.php`) does nothing unless `STFWC_DEV_STRIPE_MOCK` is set in wp-config.php. `env:e2e` sets that constant and `env:stripe-test` deletes it. The plugin code is the same in both modes.

## One-time setup

1. **OrbStack** running (`orb start`) and Node installed (`npm install` in the repo).
2. **Stripe CLI** for webhooks: `brew install stripe/stripe-cli/stripe`.
3. **A Stripe account in test mode with Connect enabled.** This is the "platform" account.
   - Dashboard → Connect → get started, if Connect isn't on yet.
   - Create a test connected account (Connect → Accounts → Create; Express or Custom is fine) and copy its `acct_…` ID.
4. **Keys.** Dashboard → Developers → API keys, in **test mode**:
   - Secret key `sk_test_…` for the plugin. A restricted `rk_test_…` key also works for the plugin. It needs write on Transfers, and read on Balance, Charges, PaymentIntents and Connected accounts. The startup check calls `GET /v1/account`, so a restricted key must also allow that, or set `STFWC_SKIP_STRIPE_VERIFY=1`.
   - The publishable key `pk_test_…` and a secret key for the gateway. They must belong to the **same account** as the plugin key. Usually it's the same `sk_test_` twice.
5. Create the env file:

   ```sh
   cp .env.stripe-test.example .env.stripe-test
   # edit .env.stripe-test; leave STFWC_WEBHOOK_SECRET blank for now
   ```

   `.env.stripe-test` is in `.gitignore` and `.distignore`. The scripts parse it and never `source` it. Live keys (`sk_live_`, `pk_live_`) are refused.

## Start it

```sh
npm run env:stripe-test
```

This:

1. Checks the key formats, then asks Stripe which account each secret key belongs to. It stops if the plugin and gateway keys are different accounts, or if `STFWC_DEFAULT_ACCOUNT` isn't a connected account of that platform. Keys are passed to curl on stdin, not as arguments.
2. Runs `wp-env start`. The site is at http://localhost:8890 (`admin` / `password`).
3. Deletes `STFWC_DEV_STRIPE_MOCK`, and sets `STFWC_TEST_SECRET_KEY` and `STFWC_TEST_WEBHOOK_SECRET` with `wp config set`. They're written to wp-env's own `wp-config.php` under `~/.wp-env/…`, not to this repo.
4. Sets the plugin to test mode, sets the default connected account, and sets the log level to **debug**. It clears any key saved on the settings page, so the constants are the only source.
5. Installs and activates **WooCommerce Stripe Payment Gateway**, enables it, and sets test mode with your test keys.
6. Prints a check: mock override off, where each key comes from (last 4 characters only), and whether the gateway is connected.

Rerun it any time you change `.env.stripe-test`.

## Webhooks (balance fallback)

In a second terminal:

```sh
npm run stripe:listen
```

It prints a `whsec_…` signing secret, then forwards `balance.available` events to
`http://localhost:8890/wp-json/coinslice-split-transfers/v1/webhook`. The first time:

1. Copy the printed line into `.env.stripe-test` as `STFWC_WEBHOOK_SECRET=whsec_…`.
2. Run `npm run env:stripe-test` again in the first terminal.

The secret stays the same for your account and machine, so you only do this once. The CLI uses `STFWC_STRIPE_SECRET_KEY` from the env file, passed as `STRIPE_API_KEY`, so it listens to the same account. A restricted key may not be allowed to open a listen session. If so, run `stripe login` and blank out that line for the CLI.

## Try it

1. **Products → Add new**, price 100, Product data › **Split Transfers**: tick it, Percentage, 40. Leave the account blank to use the default.
2. Check out on the storefront with the Stripe card form:
   - `4242 4242 4242 4242`, any future date and CVC: normal test charge.
   - `4000 0000 0000 0077`: the charge goes straight to your available balance, which is handy for the fallback path.
3. On the order screen, the **Split Transfers** box should show *Transferred* with a `tr_…` ID that links to the Stripe Dashboard. Order notes record the transfer.
   - Action Scheduler runs the job on the next request. If it hasn't run, open **Tools → Scheduled Actions** and run `stfwc_process_order`, or run `npx wp-env run cli wp action-scheduler run`.
4. **Refunds:** turn on "Reverse the matching share…" under WooCommerce › Split Transfers, then refund the order. A reversal appears in the box and the notes.
5. **Fallback:** with `stripe:listen` running, run `stripe trigger balance.available`. The terminal should show `200` from the webhook. Any order lines waiting for balance are paid if the balance covers them.

Logs: **WooCommerce › Status › Logs**, source `coinslice-split-transfers-for-woocommerce`. Or run:

```sh
npx wp-env run cli bash -c 'tail -n 50 wp-content/uploads/wc-logs/coinslice-split-transfers-for-woocommerce-*.log'
```

## Back to mock mode

```sh
npm run env:e2e                 # starts stripe-mock, removes the real-key constants, turns the override on
docker stop stfwc-stripe-mock   # when done
```

## Troubleshooting

- **"different Stripe accounts":** the gateway takes payments on one account and the plugin tries to transfer from another. Use keys from the same account.
- **Transfer fails with `insufficient_funds` / currency errors:** with `source_transaction`, the order currency must match the currency your test account settles in.
- **Webhook returns 400 `invalid_signature`:** `STFWC_WEBHOOK_SECRET` doesn't match what `stripe listen` printed. Paste it again and rerun `env:stripe-test`.
- **Nothing in the logs:** the log level is set to debug by `env:stripe-test`. Check WooCommerce › Split Transfers if you changed it.
