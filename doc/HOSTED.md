# Stripe Checkout (hosted payment page)

With `CheckoutMode=hosted` the shop sends the buyer to Stripe's own payment page (Stripe Checkout) instead of
embedding the Payment Element. Headless front ends need this: the Exponential API's `commerce.checkout.confirm`
answers `status: payment` and `redirectUrl` (the session's address), and the front end sends the buyer there.

## Settings

`settings/override/stripe.ini.append.php`:

```ini
[Sevenx_Payment_Stripe_Settings]
CheckoutMode=hosted
# where Stripe sends the buyer back; {CHECKOUT_SESSION_ID} and {ORDER_ID} are filled in.
# Empty: this site's /shop/checkout and /shop/basket.
HostedSuccessUrl=https://www.example.com/checkout/done?order={ORDER_ID}
HostedCancelUrl=https://www.example.com/basket
```

Keys: the same as the Payment Element (`Mode=live` from stripe.ini, `Mode=test` from the secret store; a test key set
refuses a live key). The webhook secret is the secret `stripe-webhook-secret` of the secret store (Setup > Secrets),
Stripe's `whsec_...`, never an INI file.

## Flow

1. The checkout reaches the gateway (`shop/checkout`, or `commerce.checkout.confirm`). It creates a Checkout Session for
   the order's own total, computed on the server (one line "Order <id>", `client_reference_id` and `metadata.order_id`
   the order), keeps its id for the order (`ezsite_data` `stripe_checkout_<order id>`) and redirects the buyer to it.
2. The buyer pays on Stripe and comes back to `HostedSuccessUrl`.
3. The order completes either way:
   - the checkout runs again (the front end calls `commerce.checkout.confirm`, or the buyer's browser loads
     `/shop/checkout`): the kept session is retrieved from Stripe; a paid one completes the order, an open one sends
     the buyer to it again, an expired one is replaced by a new one;
   - Stripe calls the webhook `POST /charge/webhook` (`checkout.session.completed`): the signature is checked
     (`Stripe-Signature`, tolerance of the SDK), the session is retrieved from Stripe, and the order is marked paid.
     Add the endpoint in the Stripe dashboard with that event. No sign-in: `PolicyOmitList[]=charge/webhook`.

Before an order is marked paid, the session must be `complete` and `paid`, name the order in `metadata.order_id` and
`client_reference_id`, have the order's amount, and its PaymentIntent must pass the same checks as the Payment
Element's (`Sevenx_Payment_StripeOrderCheck::mismatchReason()`: succeeded, order, currency, amount, amount received).
Amounts are never taken from the browser or the session: only compared. A refusal is logged in `stripe-payment.log`.

## Tests

`phpunit` in the extension directory (`tests/unit/HostedCheckoutTest.php`): the session parameters, the checks of a
recorded paid session (`tests/fixtures/checkout-session-paid.json`), the webhook's signature check (good, forged,
changed body, replay outside the tolerance, no secret), and with `STRIPE_MOCK_URL` a session created and retrieved
through stripe-mock:

```bash
docker run --rm -p 127.0.0.1:12111:12111 stripe/stripe-mock:v0.194.0
STRIPE_MOCK_URL=http://127.0.0.1:12111 STRIPE_PHP_AUTOLOAD=/path/to/site/vendor/autoload.php phpunit
```

## Pending: the live test with Stripe test keys

Not done yet; it waits for the owner's test keys. With `Mode=test`, the test keys and a webhook secret in the secret
store, `CheckoutMode=hosted` on a sandbox:

1. Basket, `commerce.checkout.start`, `commerce.checkout.confirm`: `status: payment`, `redirectUrl` on checkout.stripe.com.
2. Pay with the test card 4242 4242 4242 4242; Stripe sends the buyer to `HostedSuccessUrl`.
3. `commerce.checkout.confirm` again: `status: placed`; the order is Paid (status 1000).
4. Webhook: `stripe listen --forward-to <site>/charge/webhook`, a second order paid: the webhook answers `paid`, the
   checkout completes it.
5. Refusals: a session of another order, a changed amount: not paid, logged.
