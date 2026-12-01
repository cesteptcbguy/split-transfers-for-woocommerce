# Stripe test-mode run checklist

Run this against a real Stripe test-mode account with Connect, in wp-env at http://localhost:8890. Tick each box as you go. Each scenario lists the steps, what should happen, and where to check.

Built from the plan in the project chat and checked against the code in `includes/`. Where the code and the plan disagree, the code wins and the difference is listed at the end under "Code vs plan".

## Where to look

- **Order meta box:** the "Split transfers" box on the order edit screen. One row per split line: amount, reversed amount, destination, status, transfer ID (links to the Stripe test dashboard), updated time. "Retry transfer" shows only on Failed or Waiting rows.
- **Order notes:** every transfer, wait, failure and reversal adds a note.
- **Plugin log:** WooCommerce > Status > Logs, source `split-transfers-for-woocommerce`. Set log level to Debug for this run.
- **Scheduled actions:** WooCommerce > Status > Scheduled Actions, search `stfwc`. Hooks: `stfwc_process_order`, `stfwc_process_balance_queue`, `stfwc_process_refund`. Group: `split-transfers-for-woocommerce`.
- **Stripe dashboard (test mode):** Balances > Transfers, the connected account's page, Developers > Logs (shows each request and its idempotency key), Developers > Events.
- **Order meta (raw):** `_stfwc_transfers` holds the per-line records. `_stfwc_awaiting_balance` is `yes` while any line waits.

Handy commands:

```
# Run pending plugin jobs now (wp-env loopback requests can be unreliable)
npx wp-env run cli wp action-scheduler run --group=split-transfers-for-woocommerce

# Dump an order's transfer records
npx wp-env run cli wp eval 'print_r( wc_get_order( 123 )->get_meta( "_stfwc_transfers" ) );'
```

## 1. Stripe dashboard setup

- [ ] Switch the dashboard to test mode.
- [ ] Enable Connect on the platform account. Platform profile: platform or marketplace. Note the platform country and settlement currency (assumed US / USD below).
- [ ] Create connected account A: same country as the platform, USD. Express or Custom. Finish test onboarding so the `transfers` capability is Active. Copy its `acct_` ID.
- [ ] Create connected account B: a different country and currency (for example GB / GBP). Finish onboarding. Copy its `acct_` ID.
- [ ] Copy the platform test secret key (`sk_test_...`).
- [ ] Copy the platform test publishable key (`pk_test_...`) for the WooCommerce Stripe gateway.
- [ ] Webhook: only `balance.available` is needed by this plugin. See section 2. The other events in the plan are ignored by the code.

## 2. Tunnel and webhook

Stripe can't reach localhost. Use the Stripe CLI.

- [ ] `stripe login` (test mode).
- [ ] `stripe listen --events balance.available --forward-to localhost:8890/wp-json/split-transfers/v1/webhook`
- [ ] Copy the `whsec_...` it prints. This is the test webhook signing secret. It is different from any dashboard endpoint secret.
- [ ] Keep the listener running for the whole run.

If you also want the WooCommerce Stripe gateway to get its own webhooks (needed only for refunds started in the Stripe dashboard, see scenario 10), run a second listener forwarding to the gateway's endpoint (`localhost:8890/?wc-api=wc_stripe`) and give the gateway that second `whsec_`.

## 3. WordPress setup

- [ ] wp-env running at http://localhost:8890.
- [ ] Install and activate WooCommerce Stripe Payment Gateway. Test mode on, same platform test keys.
- [ ] Store currency USD. Add a tax rate (for example 8%) so tax shows on orders.
- [ ] Keys: either enter them on WooCommerce > Split Transfers, or set wp-config constants. The real constant names are `STFWC_TEST_SECRET_KEY` and `STFWC_TEST_WEBHOOK_SECRET`. There is no constant for the default account or mode. A gitignored `.wp-env.override.json` with a `config` block is a safe place for the constants.
- [ ] Settings page (WooCommerce > Split Transfers):
  - [ ] Mode: Test.
  - [ ] Default connected account: account A.
  - [ ] Balance fallback: on (default).
  - [ ] Reverse transfers on refund: on. It is off by default, so turn it on for the refund scenarios.
  - [ ] Log level: Debug.
- [ ] Confirm the settings page shows "Using the STFWC_... constant" if you used constants.
- [ ] Confirm the stripe-mock override is not active. Nothing in this repo adds the `stfwc_stripe_client_config` filter, so check for a mu-plugin or override in wp-env that sets `api_base`. If one exists, disable it. Requests must show up in Stripe Developers > Logs.

### Test products

- [ ] **P1 Percent:** simple product, $100, Split this product on, Percentage, 40, connected account blank (uses default A).
- [ ] **P2 Fixed:** simple product, $40, Fixed amount per unit, 50 (higher than the price, to test the cap).
- [ ] **P3 Fixed small:** simple product, $20, Fixed amount per unit, 5.
- [ ] **P4 Variable:** parent split on, Percentage, 25, account A. Three variations at $30 each:
  - V1: Same as parent product.
  - V2: Custom split for this variation, Percentage, 50, account A.
  - V3: No split for this variation.
- [ ] **P5 Account B:** simple product, $50, Percentage, 30, connected account = account B.
- [ ] **P6 Second account:** simple product, $60, Percentage, 20, connected account = a second same-currency account (create account A2 if you want two-destination coverage without currency issues).

## 4. Scenarios

### S1. Percentage split with coupon and tax

- [ ] Steps: buy P1 x1 with card `4242 4242 4242 4242`. Apply a 10% coupon. Tax applies.
- [ ] Expected: line total after discount, before tax = $90.00. Transfer = $36.00 (3600). `source_transaction` = the order's `ch_` or `py_`. `transfer_group` = `order_<id>`. Metadata has `order_id`, `order_item_id`, `site`.
- [ ] Verify:
  - [ ] Meta box: Transferred, $36.00, account A, transfer ID shown.
  - [ ] Order note: "Split transfer of $36.00 to acct_... created".
  - [ ] Stripe: transfer exists, source transaction set, amount 3600 USD.
  - [ ] Developers > Logs: idempotency key `stfwc-<order>-<item>-1`.
  - [ ] Log: `Order N item M: transfer tr_... created.`

### S2. Fixed amount per unit, capped

- [ ] Steps: one order with P2 x3 and P3 x3.
- [ ] Expected:
  - [ ] P2: $50 x 3 = $150, capped at line total $120.00.
  - [ ] P3: $5 x 3 = $15.00.
- [ ] Verify: meta box shows two Transferred rows with those amounts. Two transfers in Stripe, each with its own idempotency key.

### S3. Variations: inherit, custom, opt out

- [ ] Steps: one order with V1, V2 and V3 of P4.
- [ ] Expected:
  - [ ] V1: 25% of $30 = $7.50.
  - [ ] V2: 50% of $30 = $15.00.
  - [ ] V3: no row in the meta box and no transfer.
- [ ] Verify: meta box rows, Stripe transfers.

### S4. Two destinations in one order

- [ ] Steps: one order with P1 and P6.
- [ ] Expected: P1 to account A ($40.00), P6 to account A2 ($12.00). Both use the same `source_transaction`. Only one PaymentIntent lookup happens per order run, if the gateway stored a `pi_` ID.
- [ ] Verify: meta box, Stripe (both transfers share `transfer_group` `order_<id>`).

### S5. source_transaction before funds settle

- [ ] Steps: order A with `4242 4242 4242 4242` (funds pending). Order B with `4000 0000 0000 0077` (funds available immediately).
- [ ] Expected: both transfers are created right away. For order A, Stripe holds the transfer's funds in the connected account as pending until the charge settles.
- [ ] Verify: Stripe transfer page for each. Connected account A balance shows the order A amount as pending.

### S6. No charge ID: balance.available queue

The plugin only waits for balance when it can't find a charge on the order. A non-Stripe gateway is the easiest way to get that.

- [ ] Steps:
  - [ ] Enable Cash on delivery or Check payments.
  - [ ] Place an order for P1 with that gateway. Mark it Processing (that counts as paid).
  - [ ] Run pending jobs.
- [ ] Expected: line status "Waiting for available balance". Order note says it will be paid from the Stripe balance. `_stfwc_awaiting_balance` = `yes`.
- [ ] Steps, part 2:
  - [ ] Make sure platform available USD balance is at least $40. A charge with `4000 0000 0000 0077` adds available funds.
  - [ ] Trigger the webhook: `stripe trigger balance.available` (or wait for the real event from the 0077 charge).
  - [ ] Run pending jobs.
- [ ] Expected: listener shows 200. A `stfwc_process_balance_queue` action ran. Line becomes Transferred with no `source_transaction`. `_stfwc_awaiting_balance` is gone.
- [ ] Verify: meta box, Stripe transfer (no source transaction), log lines `queued balance check` and `transfer tr_... created`.
- [ ] Also check: with balance below the amount, the line stays Waiting and the log says `not enough available USD balance yet`.
- [ ] Also check: turn balance fallback off, repeat. Expected: Failed with "No Stripe charge was found for this order, and the balance fallback is turned off."

### S7. Cross-currency account

- [ ] Steps: buy P5 (destination account B, GBP) in the USD store.
- [ ] Expected: the plugin sends a USD transfer tied to the USD charge. Record what Stripe does. Likely a 4xx (cross-border transfer not allowed for this platform, or a currency error). It may also succeed and convert.
- [ ] If it fails:
  - [ ] Meta box: Failed, with the Stripe error code and message.
  - [ ] Order note: "failed (...). You can retry it from the Split transfers box."
  - [ ] Log: `transfer failed: ...` at error level.
  - [ ] No more attempts happen by themselves. Check Scheduled Actions: no new `stfwc_process_order` for this order.
- [ ] Note the exact Stripe error text for the readme FAQ.

### S8. Partial refund, then full refund

- [ ] Steps: new P1 order, $100, 40% = $40.00 transfer. Then:
  - [ ] Refund $25 as an amount-only refund in WooCommerce, "Refund via Stripe".
  - [ ] Refund the rest.
- [ ] Expected:
  - [ ] First refund: reversal = 40.00 x 25 / order total (tax included in the order total). With 8% tax, order total is $108, so about $9.26.
  - [ ] Second refund: reversal = whatever is left, so total reversed = $40.00 exactly.
  - [ ] Reversal idempotency keys: `stfwc-rev-<refund_id>-<item_id>`.
- [ ] Verify: meta box amount shows "$X reversed". Order notes "Reversed $X of split transfer tr_... Reversal ID: trr_...". Stripe transfer page lists both reversals.
- [ ] Also try a line-item refund (enter the refund in the line's refund field). Expected: reversal = transfer x refunded line amount / line total.
- [ ] Double reversal check: re-run the `stfwc_process_refund` action for the same refund (Scheduled Actions > Run). Expected: no new reversal.

### S9. Refund after the connected account paid out

- [ ] Steps: drain account A's balance (manual payout from the connected account, or wait for its payout), then refund an order whose transfer went to A.
- [ ] Expected: record what Stripe does. Either the reversal fails or the account goes negative.
- [ ] If it fails: order note "Reversal of $X from split transfer tr_... failed (...). Reverse it in the Stripe Dashboard if needed." Log at error level. The meta box does not show the failure (no reversed amount added).
- [ ] Note: there is no Retry for a failed reversal. See "Code vs plan".

### S10. Refund started in the Stripe dashboard

- [ ] Steps: refund an order from the Stripe dashboard instead of WooCommerce.
- [ ] Expected: the plugin does nothing until the WooCommerce Stripe gateway turns it into a WooCommerce refund. That needs the gateway's own webhook (section 2).
- [ ] Verify: a WooCommerce refund appears on the order, then a reversal note follows.

### S11. Bad connected account, then Retry

- [ ] Steps:
  - [ ] Set P1's connected account to a well-formed but fake ID, for example `acct_1FakeAccount000`.
  - [ ] Buy P1.
- [ ] Expected: Stripe 4xx (no such destination). Meta box: Failed, error shown, "Retry transfer" button. Idempotency key ends in `-1`.
- [ ] Steps, part 2: fix P1's connected account (or blank it to use the default). Click "Retry transfer".
- [ ] Expected: redirect back to the order with a green "Split transfer created." notice. New idempotency key ends in `-2`. Amount and destination come from the current product settings.
- [ ] Also: click Retry while the bad account is still set. Expected: red notice "The split transfer failed again. See the order notes for the reason." Key goes to `-3`.
- [ ] Also: reject account A2 in the dashboard and buy P6. Expected: Failed with Stripe's error. Retry after re-onboarding.

### S12. Retry on a Waiting line

- [ ] Steps: from S6, with a line still Waiting, click "Retry transfer".
- [ ] Expected: if balance is enough, "Split transfer created." If not, blue notice "Still waiting: no Stripe charge was found and the available balance is not enough yet."

### S13. Retry while the order is locked

- [ ] Steps: insert a lock row by hand, then click Retry.
  - `npx wp-env run cli wp option add stfwc_lock_<order_id> "$(( $(date +%s) + 300 ))|manual"`
- [ ] Expected: yellow notice "This order is being processed right now. Try again in a minute."
- [ ] Steps, part 2: set the lock's expiry in the past (`wp option update stfwc_lock_<id> "1|manual"`) and Retry.
- [ ] Expected: works. Log warning `Order N: took over an expired lock.`
- [ ] Clean up any leftover `stfwc_lock_` rows.

### S14. Duplicate triggers do not create a second transfer

The webhook only queues a balance check. Protection against duplicates comes from the per-line records, the order lock and the idempotency keys, not from event IDs.

- [ ] Steps:
  - [ ] Resend a `balance.available` event (`stripe events resend evt_...`, or trigger again).
  - [ ] Move a paid order from Processing to Completed (fires the queue hook again).
  - [ ] Run the `stfwc_process_order` action twice for the same order.
- [ ] Expected: no new transfers. Paid lines are skipped. Stripe Developers > Logs shows no new transfer requests.

### S15. Unknown outcome reuses the idempotency key

- [ ] Network failure:
  - [ ] Add a temporary mu-plugin that filters `stfwc_stripe_client_config` and sets `api_base` to an unreachable host.
  - [ ] Buy P1.
  - [ ] Expected: Failed with "Could not reach Stripe (network error). A retry reuses the same request key..." Record has `reuse_key` = true, attempt stays 1.
  - [ ] Remove the mu-plugin. Click Retry.
  - [ ] Expected: transfer created with key ending `-1` (not `-2`).
- [ ] Idempotent replay (proves no duplicate when the first request did succeed):
  - [ ] Take a Transferred line. With WP-CLI, set its record `status` to `failed` and `reuse_key` to true. Keep `attempt` the same.
  - [ ] Click Retry within 24 hours of the original transfer.
  - [ ] Expected: Stripe returns the same `tr_` ID. No second transfer in the dashboard. Developers > Logs shows the request as an idempotent replay.

### S16. Webhook security and mode

- [ ] `curl -X POST localhost:8890/wp-json/split-transfers/v1/webhook` with no header. Expected: 400 `missing_signature`.
- [ ] Same with a junk `Stripe-Signature` header. Expected: 400 `invalid_signature`. Log: `signature verification failed`. Payload not logged.
- [ ] Clear the test webhook secret and send an event. Expected: 400 `not_configured`.
- [ ] Switch the plugin to Live mode (no live keys) and trigger a test event. Expected: 200, ignored, debug log says the mode does not match.
- [ ] Switch back to Test.

### S17. Zero amount

- [ ] Steps: a 100% coupon on P1.
- [ ] Expected: row status Skipped, "Split amount is zero." No Stripe request.

## 5. Wrap up

- [ ] Save the Stripe error messages from S7 and S9 for the readme FAQ.
- [ ] Clear test keys from settings or constants if this database will be reused for screenshots.
- [ ] Set log level back to Errors.
- [ ] Stop the Stripe CLI listener.

## Code vs plan

Differences between the plan in chat and what the code does:

1. **Webhook events.** The plan subscribes to `balance.available`, `charge.refunded`, `charge.succeeded` and `transfer.reversed`. The code acts only on `balance.available` and ignores the rest at debug level. Subscribe to `balance.available` only.
2. **Refund reversals come from WooCommerce refunds, not Stripe webhooks.** They run on `woocommerce_order_refunded`. A refund made in the Stripe dashboard only reverses a transfer if the Stripe gateway syncs it back as a WooCommerce refund.
3. **Reverse on refund is off by default.** It must be turned on before the refund scenarios.
4. **Failed transfers never retry by themselves.** The plan says to confirm a 4xx is "not retried forever". Nothing is retried automatically, for 4xx or for timeouts. The Stripe library retries network errors up to 2 times inside one request (`max_network_retries`). After that, the line stays Failed until someone clicks Retry. Only a locked order is rescheduled (after 60 seconds). The "same key on unknown outcome" rule applies to the manual Retry.
5. **409 and 429 count as unknown outcome,** along with timeouts and 5xx. They keep the same key on Retry.
6. **No Retry for failed reversals.** A failed reversal only adds an order note telling the admin to reverse it in Stripe. A later full refund would pick up the missed amount, but a partial one would not.
7. **wp-config constant names in the Claude Code prompt are wrong.** The prompt uses `STFWC_STRIPE_SECRET_KEY`, `STFWC_WEBHOOK_SECRET` and `STFWC_DEFAULT_ACCOUNT`. The code reads `STFWC_TEST_SECRET_KEY`, `STFWC_LIVE_SECRET_KEY`, `STFWC_TEST_WEBHOOK_SECRET` and `STFWC_LIVE_WEBHOOK_SECRET`. There is no constant for the default account or mode; those are settings only.
8. **The stripe-mock wiring is not in this repo.** Nothing here adds the `stfwc_stripe_client_config` filter, and there is no tests folder. The prompt's "disable the stripe-mock override" step needs to find where that lives.
9. **Duplicate webhook delivery** is not deduplicated by event ID. It is safe because the webhook only queues a balance check and paid lines are skipped. S14 tests that.
10. **This docs/ folder will ship in the release zip.** `.distignore` does not exclude `docs/`. Add `/docs` to `.distignore` before the next build, or move this file.
