=== CoinSlice Split Transfers for WooCommerce ===
Contributors: cestep
Donate link: https://buymeacoffee.com/cesteptcbguy
Tags: stripe connect, split payments, marketplace, transfers, woocommerce
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send part of each WooCommerce sale to a Stripe Connect account. Set a percentage or a fixed amount per product or variation.

== Description ==

CoinSlice Split Transfers for WooCommerce pays someone else their share of a sale, automatically, after your customer pays. Use it to pay a co-author, a supplier, a partner venue, an instructor or a marketplace seller their cut, without changing how your store takes payments.

Your store charges the customer as usual. When the order is paid, this plugin creates a Stripe Transfer from your Stripe account to the other person's Stripe account. Stripe calls this "separate charges and transfers".

= What you need =

* **A Stripe Connect platform account.** Your store's Stripe account must have Connect turned on, and each person you pay needs a connected account (an ID starting with acct_).
* **The WooCommerce Stripe Payment Gateway**, taking payments on that same Stripe account. Other Stripe gateways work too if they save the Stripe charge or PaymentIntent ID on the order.
* WooCommerce 8.2 or later.

This plugin doesn't take payments itself.

= Who it's for =

Stores that sell on behalf of others, or share revenue: publishers paying authors, shops selling consignment or dropship goods, event sites paying venues or hosts, course sites paying instructors, and small marketplaces.

= Key features =

* **Per product and per variation.** Split a percentage of the line total or a fixed amount per unit. Variations can follow the parent product, set their own split, or opt out.
* **Per-product destination.** Each product can name its own connected account, or use the default account from the settings.
* **Tied to the payment.** Each transfer uses the order's Stripe charge as its source, so Stripe holds the money until your payment's funds are available. Nothing is paid out before you have the money.
* **Order currency.** Transfers use the order's currency, including zero-decimal (such as JPY) and three-decimal currencies.
* **Balance fallback.** If an order has no Stripe charge, its split can wait and be paid from your Stripe balance once a balance.available webhook shows enough funds. You can turn this off.
* **Optional reversals on refund.** Reverse the matching share of a transfer when you refund an order. Off by default.
* **Safe with money.** One Stripe idempotency key per order line, a per-order lock, and verified webhook signatures, so a transfer is never sent twice. Payloads and keys are never written to logs.
* **On the order screen.** A Split Transfers box shows each line's amount, destination, status, transfer ID, reversals and any reversal still pending. Failed transfers have a Retry button, and every transfer, failure and reversal is added as an order note.
* **On the Orders list.** A Split Transfers filter shows orders with failed transfers or transfers waiting for balance.
* **Fits your setup.** Keys can live in wp-config.php. Supports High-Performance Order Storage (HPOS). The bundled Stripe library is namespaced, so it can't clash with your gateway's copy.

== Installation ==

1. **Install and activate** the plugin from Plugins › Add New. WooCommerce must be active.
2. **Set up Stripe Connect.** In the Stripe Dashboard, turn on Connect for the account your store's Stripe gateway uses. This account is your "platform". Add or onboard each person you want to pay under Connect › Accounts, and copy their account ID (acct_…).
3. **Open the settings** at WooCommerce › Split Transfers. Choose Test or Live mode.
4. **Enter your secret key** for that mode: a standard secret key (sk_…) or a restricted key (rk_…) with write access to Transfers and read access to Balance, Charges and PaymentIntents. Saved keys are never shown again; the page shows only their last four characters.
5. **Or put your keys in wp-config.php.** A constant overrides the settings page, and the page tells you when one is in use:

    define( 'STFWC_LIVE_SECRET_KEY', 'sk_live_…' );
    define( 'STFWC_LIVE_WEBHOOK_SECRET', 'whsec_…' );
    define( 'STFWC_TEST_SECRET_KEY', 'sk_test_…' );
    define( 'STFWC_TEST_WEBHOOK_SECRET', 'whsec_…' );

6. **Set a default connected account** (optional). It's used for any split product that doesn't name its own account.
7. **Add the Stripe webhook** if you want the balance fallback. See "Setting up the Stripe webhook" below.
8. **Set up products.** Edit a product and open Product data › Split Transfers. Tick "Split this product", choose Percentage or Fixed amount, enter the amount and, optionally, a connected account. For a variable product, each variation has a Split Transfers option: same as the parent, a custom split, or no split.
9. **Test it.** In Test mode, place an order for a split product and check the order's Split Transfers box.

== Setting up the Stripe webhook ==

The webhook is only needed for the balance fallback, which pays orders that have no Stripe charge. Orders paid through your Stripe gateway don't need it.

1. **Copy the endpoint URL** from WooCommerce › Split Transfers. With pretty permalinks it is `https://your-store.test/wp-json/coinslice-split-transfers/v1/webhook` (with your own domain).
2. **Add an endpoint in Stripe.** In the Stripe Dashboard, go to Developers › Webhooks and add an endpoint (Stripe calls it a destination). Choose events from **your account**, not connected accounts.
3. **Select one event: balance.available.** It's the only event the plugin uses. Other events are accepted and ignored.
4. **Paste the URL** and save.
5. **Copy the signing secret.** Open the new endpoint and reveal its signing secret (whsec_…). Paste it into the matching webhook secret field in the settings, or define it in wp-config.php.
6. **Repeat for the other mode.** Test mode and live mode have separate endpoints and separate signing secrets. Create the test endpoint while the Dashboard is in test mode (or a sandbox) and the live one in live mode, then save each secret in its own field: Test webhook signing secret or Live webhook signing secret.

The plugin checks every webhook's signature before using it, and ignores events from the other mode.

== Frequently Asked Questions ==

= Which charge types does it support? =

"Separate charges and transfers": the customer is charged on your platform account and the plugin then transfers the split. The plugin finds the charge from the order's transaction ID or the ID your gateway saves on the order. Charge IDs (ch_…) and payment IDs (py_…) are used directly, and PaymentIntent IDs (pi_…) are looked up to find their charge. Direct charges and destination charges, where the money already lands with the connected account, aren't supported.

= What happens when no charge ID is found? =

With the balance fallback on (the default), the split line waits with the status "Waiting for available balance". When Stripe sends a balance.available webhook, waiting lines are paid from your Stripe balance, oldest first, as far as your available balance in that currency allows. Orders that are cancelled, failed or refunded leave the queue. With the fallback off, the line is marked Failed instead.

= What happens on a refund? =

By default, nothing: the refund comes out of your balance and the connected account keeps its transfer. Turn on "Reverse the matching share of a transfer when an order is refunded" to create a transfer reversal for each refund: the refunded share of each refunded line, a proportional share for an amount-only refund, and everything left on a full refund. The order shows "Reversal pending" until the reversal runs in the background.

= Can a reversal drive a connected account's balance negative? =

Yes. If the connected account has already been paid out, Stripe still creates the reversal and doesn't return an error; the connected account's balance goes negative. Depending on the account type and your Connect settings, Stripe recovers it from that account's future funds or holds your platform responsible. Check the connected account's balance before refunding if that matters to you.

= Can I transfer to a connected account in another country? =

Often, yes. In testing, a USD transfer to a connected account in the UK was accepted. But cross-border transfers depend on the countries, currencies and account types involved, so check Stripe's cross-border payout rules for your platform and your connected accounts' countries before going live.

= Which amount is the percentage taken from? =

The line total after coupons and discounts, excluding tax and shipping, less anything already refunded on that line. A fixed amount is per unit sold and is never more than the line total.

= When does the connected account get the money? =

The transfer is created as soon as the order is paid. Because it's tied to the charge, the funds become available to the connected account when your payment becomes available in your Stripe balance.

= Who pays the Stripe fees? =

Your platform account. Stripe's processing fee comes out of the charge in your balance; the transfer sends the full split amount.

= How does Retry work? =

A failed line has a Retry transfer button in the order's Split Transfers box. A retry uses the current product and plugin settings, so fix the cause first (the order note gives Stripe's reason). A notice on the order shows whether the transfer was sent, is waiting for balance, or failed again and why. Only failed lines can be retried, so a second click can't send a second transfer. After a timeout, a retry reuses the same idempotency key, so Stripe returns the original transfer if the first attempt went through. Waiting lines have no Retry button; they're paid automatically.

= What does uninstalling remove? =

Deleting the plugin removes its settings, any order locks, retry notices and pending background jobs. It keeps the transfer records on orders and the split settings on products, because they're part of your store's financial history. Transfers already made in Stripe are not affected.

= Is any data sent anywhere else? =

Only to Stripe's API, using your own keys. See External services below.

= Developer hooks =

* `stfwc_order_charge_id` filter: return a charge ID for an order when your gateway stores it somewhere unusual.
* `stfwc_split_amount` filter: change a line's split amount (major units) before it's sent.
* `stfwc_should_process_order` filter: decide whether an order gets transfers.

== Screenshots ==

1. Settings page: mode, secret keys (or wp-config.php constants), webhook URL, default connected account, balance fallback, refund reversals and log level.
2. Product split fields under Product data › Split Transfers: percentage or fixed amount, and an optional connected account.
3. Variation split fields: follow the parent product, set a custom split, or turn the split off for one variation.
4. The Split Transfers box on an order: each line's amount, destination, status, transfer ID and reversals, with Retry on failed lines.
5. The Split Transfers filter on the Orders list, showing orders with failed transfers.

== External services ==

This plugin connects to the Stripe API (https://api.stripe.com) to create Transfers and Transfer Reversals, retrieve your account balance, and look up the Charge or PaymentIntent for an order. It sends the transfer amount, currency, destination account ID, the order's charge ID, and the order ID, line item ID and site URL as transfer metadata. Requests are made only when an order with a split product is paid, when a refund is reversed, when an admin retries a transfer, or after a signed balance.available webhook. Stripe also sends webhook events to your site at the endpoint you configure. Stripe Services Agreement: https://stripe.com/legal/ssa. Privacy policy: https://stripe.com/privacy.

== Changelog ==

= 1.0.1 =
* Much smaller download: the parts of the bundled Stripe library that the plugin does not use are no longer included. Transfers, refunds and webhooks work as before.
* Tested with WordPress 7.2.

= 1.0.0 =
* First public release.
* Per-product and per-variation splits: percentage or fixed amount, with a per-product or default connected account.
* Transfers tied to the order's charge; balance.available fallback when no charge is found.
* Order currency support, including zero-decimal and three-decimal currencies.
* Idempotency keys per order line, a per-order lock and verified webhook signatures.
* Optional proportional transfer reversals on refunds, shown as pending until they run.
* Split Transfers box on the order screen with retry and result notices, plus order notes.
* Orders list filter for failed and waiting transfers (HPOS and legacy storage).
* Settings page with test and live keys, wp-config.php overrides and level-based logging.
* Compatible with WooCommerce High-Performance Order Storage (HPOS).

== Upgrade Notice ==

= 1.0.1 =
Smaller download and tested with WordPress 7.2. No changes to settings or how transfers work.

= 1.0.0 =
First public release. Requires a Stripe Connect platform account and a Stripe payment gateway on the same account.
