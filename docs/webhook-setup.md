# Setting up the Stripe webhook

CoinSlice Split Transfers for WooCommerce uses one Stripe webhook event, `balance.available`, and only for the **balance fallback**. The fallback pays split lines on orders that have no Stripe charge, such as orders paid another way, from your Stripe balance once enough funds are available. Orders paid through your Stripe gateway don't need the webhook, because their transfers are tied to the charge.

## 1. Copy the endpoint URL

Go to **WooCommerce › Split Transfers**. The Webhook section shows the exact URL for your site. With pretty permalinks it is:

```
https://your-store.test/wp-json/coinslice-split-transfers/v1/webhook
```

with your own domain. Without pretty permalinks, WordPress uses `?rest_route=/coinslice-split-transfers/v1/webhook` instead, so copy the URL from the settings page rather than typing it.

## 2. Add the endpoint in Stripe

1. In the Stripe Dashboard, open **Developers › Webhooks** and add an endpoint. Stripe may call it a "destination".
2. Choose events from **your account**, not from connected accounts. The fallback watches your platform's own balance.
3. Select **one event: `balance.available`**. It's the only event the plugin acts on. Anything else is accepted and ignored.
4. Choose a webhook endpoint as the destination type, paste the URL from step 1, and save.

## 3. Copy the signing secret

Open the endpoint you just created and reveal its **signing secret**. It starts with `whsec_`. Save it in one of two places:

- In **WooCommerce › Split Transfers**, in the field for the matching mode: **Test webhook signing secret** or **Live webhook signing secret**.
- Or in `wp-config.php`, where it overrides the settings page:

  ```php
  define( 'STFWC_TEST_WEBHOOK_SECRET', 'whsec_…' );
  define( 'STFWC_LIVE_WEBHOOK_SECRET', 'whsec_…' );
  ```

## 4. Test and live are separate

Test mode and live mode have **separate endpoints with separate signing secrets**.

- Create the test endpoint while the Dashboard is in test mode (or in a sandbox), and save its secret as the **test** secret.
- Create the live endpoint in live mode, and save its secret as the **live** secret.

The plugin uses the secret for the mode selected in its settings. An event from the other mode is acknowledged (HTTP 200) and ignored.

## Local development

Stripe can't reach `localhost`, so use the Stripe CLI to forward events:

```
stripe listen --events balance.available --forward-to http://localhost:8890/wp-json/coinslice-split-transfers/v1/webhook
```

The CLI prints its own signing secret (`whsec_…`). Use that as the test webhook secret while forwarding. In this repo, `npm run stripe:listen` does this and prints the secret. See [stripe-test-mode.md](stripe-test-mode.md).

## Checking it works

In Stripe, the endpoint's event list shows the response code for each delivery:

| Response | Meaning |
|---|---|
| 200 `{"received":true}` | Signature valid. For `balance.available`, the balance job is queued. |
| 400 `not_configured` | No webhook secret is saved for the plugin's current mode. |
| 400 `missing_signature` | The request had no `Stripe-Signature` header (not sent by Stripe). |
| 400 `invalid_signature` | The secret doesn't match this endpoint. Recopy it, and check the mode. |

The plugin checks the signature before reading anything in the event, and never logs payloads or secrets. With the log level set to Info or Debug, webhook handling appears under **WooCommerce › Status › Logs** with the source `coinslice-split-transfers-for-woocommerce`.
