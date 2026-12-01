=== Split Transfers for WooCommerce ===
Contributors: cestep
Tags: stripe connect, split payments, marketplace, transfers, woocommerce
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send part of each WooCommerce sale to a Stripe Connect account. Set a percentage or a fixed amount per product or variation.

== Description ==

Split Transfers for WooCommerce sends a share of a sale to another Stripe account after the customer pays. Use it to pay a co-author, a supplier, a partner venue or a marketplace seller their cut automatically, without changing how your store takes payments.

It uses Stripe Connect's "separate charges and transfers": your store charges the customer as usual, then this plugin creates a Stripe Transfer from your platform account to the connected account.

= How it works =

* Turn on a split for any product, and set a percentage of the line total or a fixed amount per unit. Variations can follow the parent product, set their own split, or opt out.
* Each product can name its own connected account (acct_…), or use the default account from the settings.
* When an order is paid, a background job creates one transfer per split line, in the order's currency.
* Each transfer is tied to the order's Stripe charge (source_transaction), so Stripe holds it until that payment's funds settle. Nothing is paid out before you have the money.
* If the charge can't be found (for example, the order was paid another way), the line can wait, and is paid from your Stripe balance when a balance.available webhook shows enough funds. You can turn this fallback off.
* Optionally, refunds reverse the matching share of a transfer: per refunded line, or in proportion for amount-only refunds. This is off by default.

= Built to be safe with money =

* Every transfer uses a Stripe idempotency key per order line, and a per-order lock stops overlapping jobs or webhooks from paying twice.
* If a request times out, the retry reuses the same key, so Stripe returns the original transfer instead of creating a second one.
* Webhook signatures are checked before the payload is used. Payloads and keys are never written to logs.
* The bundled Stripe library is namespaced, so it can't clash with your Stripe payment gateway plugin.

= Works with your Stripe gateway =

This plugin doesn't take payments. It works alongside any Stripe payment gateway plugin (such as WooCommerce Stripe Payment Gateway or Payment Plugins for Stripe WooCommerce), as long as that gateway takes payments on the same Stripe account you enter here. It finds the charge from the order's transaction ID, or from the PaymentIntent ID the gateway saves on the order.

= On the order screen =

A "Split Transfers" box shows each line's status, amount, destination account, Stripe transfer ID and any reversals, including reversals still waiting to run after a refund. Failed transfers have a Retry button, and the result of a retry is shown at the top of the order. Every transfer, failure and reversal is also added as an order note. Times in the box use your site's timezone.

On the Orders list, the "Split Transfers" filter shows orders with a failed transfer or a transfer waiting for available balance.

== Installation ==

1. Install and activate the plugin. WooCommerce must be active.
2. **Set up Stripe Connect.** In the Stripe Dashboard, turn on Connect for the account your store's Stripe gateway uses. That account is the "platform". Then add or onboard each account you want to pay (Connect › Accounts) and copy its ID, which starts with acct_.
3. **Enter your keys.** Go to WooCommerce › Split Transfers. Choose Test or Live mode and enter the secret key (sk_… or a restricted rk_… key with write access to Transfers, and read access to Balance, Charges and PaymentIntents) for that mode. You can define keys in wp-config.php instead; constants override the settings page:

    define( 'STFWC_LIVE_SECRET_KEY', 'sk_live_…' );
    define( 'STFWC_LIVE_WEBHOOK_SECRET', 'whsec_…' );
    define( 'STFWC_TEST_SECRET_KEY', 'sk_test_…' );
    define( 'STFWC_TEST_WEBHOOK_SECRET', 'whsec_…' );

4. **Set a default connected account** (optional) on the same page.
5. **Add the webhook** (needed only for the balance fallback). In Stripe, go to Developers › Webhooks › Add endpoint. Use the URL shown on the settings page, which is `https://your-site.example/wp-json/split-transfers/v1/webhook`, and select the event **balance.available**. Paste the endpoint's signing secret (whsec_…) into the settings. Create separate endpoints for test and live mode.
6. **Configure products.** Edit a product, open Product data › Split Transfers, tick "Split this product" and set the type, amount and (optionally) the connected account. For variable products, each variation has a "Split Transfers" option.
7. Place a test order in Test mode and check the order's Split Transfers box.

== Frequently Asked Questions ==

= Which amount is the percentage taken from? =

The line total after coupons and discounts, excluding tax and shipping, less anything already refunded on that line. A fixed amount is per unit sold and is never more than the line total.

= When does the connected account get the money? =

The transfer is created as soon as the order is paid. Because it's tied to the charge, Stripe makes the funds available to the connected account when the original payment becomes available in your balance.

= What currency is used? =

The order's currency. Your Stripe account must be able to settle in that currency. Zero-decimal (e.g. JPY) and three-decimal currencies are handled.

= Who pays Stripe fees? =

Your platform account. Stripe's processing fee comes out of the charge in your balance; the transfer sends the full split amount.

= Does it work with orders that weren't paid by Stripe? =

Only through the balance fallback, which pays from your Stripe balance. Turn the fallback off if you don't want that, or use the `stfwc_should_process_order` filter to skip some orders.

= What happens on a refund? =

By default, nothing: the refund comes out of your balance and the connected account keeps its transfer. Turn on "Reverse the matching share of a transfer when an order is refunded" to create a proportional transfer reversal for each refund, and the full remaining amount on a full refund.

= A transfer failed. What now? =

The order note gives Stripe's reason, for example an invalid connected account or a currency your account can't settle. Fix it, then click Retry transfer in the order's Split Transfers box. Retries pick up the current product and settings.

= Can my Stripe gateway plugin's Stripe library conflict with this one? =

No. The bundled stripe-php library lives in its own namespace (STFWC\Vendor\Stripe).

= Is any data sent anywhere else? =

Only to Stripe's API (api.stripe.com), using your own keys, to create transfers and reversals and to read your balance, charges and PaymentIntents. Stripe's terms and privacy policy apply: https://stripe.com/legal and https://stripe.com/privacy.

= Developer hooks =

* `stfwc_order_charge_id` filter: return a charge ID for an order when your gateway stores it somewhere unusual.
* `stfwc_split_amount` filter: change a line's split amount (major units) before it's sent.
* `stfwc_should_process_order` filter: decide whether an order gets transfers.

== External services ==

This plugin connects to the Stripe API (https://api.stripe.com) to create Transfers and Transfer Reversals, retrieve your account balance, and look up the Charge or PaymentIntent for an order. It sends the transfer amount, currency, destination account ID, the order's charge ID, and the order ID, line item ID and site URL as transfer metadata. Requests are made only when an order with a split product is paid, when a refund is reversed, when an admin retries a transfer, or after a signed balance.available webhook. Stripe also sends webhook events to your site at the endpoint you configure. Stripe Services Agreement: https://stripe.com/legal/ssa. Privacy policy: https://stripe.com/privacy.

== Changelog ==

= 1.0.0 =
* First public release, generalized from a single-site plugin.
* Per-product and per-variation splits: percentage or fixed amount, with a per-product or default connected account.
* Transfers tied to the order's charge with source_transaction; balance.available fallback when no charge is found.
* Order currency support, including zero-decimal and three-decimal currencies.
* Idempotency keys per order line, a per-order lock and verified webhook signatures.
* Optional proportional transfer reversals on refunds.
* Split Transfers box on the order screen with retry, plus order notes.
* Orders list filter for failed and waiting transfers.
* Settings page with test/live keys and wp-config.php overrides; level-based logging.
* Compatible with WooCommerce High-Performance Order Storage (HPOS).

== Upgrade Notice ==

= 1.0.0 =
First public release.
