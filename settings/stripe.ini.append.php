[Sevenx_Payment_Stripe_Settings]

# Stripe API keys — both must belong to the SAME Stripe account.
# Use test keys during development, live keys in production.
# Set real values in settings/override/stripe.ini.append.php, never here.
# SecretKey=sk_test_REPLACE_WITH_SECRET_KEY
# PublishableKey=pk_test_REPLACE_WITH_PUBLISHABLE_KEY

# Which keys: live (SecretKey/PublishableKey above, in settings/override) or test. Test keys are never kept in an
# INI file: they come from the secret store (expSecrets; Setup > Secrets) by these names, and a test set refuses a live
# key. The Katalyst billing engine uses the same names for its test mode ([StripeSettings] of katalyst.ini).
Mode=live
TestSecretKeySecret=stripe-test-secret-key
TestPublishableKeySecret=stripe-test-publishable-key

# Show payment help text on the checkout form.
DisplayHelp=false

# Currency every PaymentIntent is created in and checked against (lower case
# ISO 4217). An intent paid in another currency never completes an order.
Currency=usd
# element: the Payment Element on the site's checkout page (as before). hosted: Stripe Checkout, the payment page
# hosted by Stripe; the checkout redirects the buyer there (the Exponential API answers redirectUrl), and the order
# completes on the next checkout run or on the webhook charge/webhook (secret stripe-webhook-secret). See doc/HOSTED.md.
CheckoutMode=element
# Where Stripe sends the buyer back (hosted). {CHECKOUT_SESSION_ID} and {ORDER_ID} are filled in. Empty: this site's
# /shop/checkout and /shop/basket. A headless front end names its own pages here.
HostedSuccessUrl=
HostedCancelUrl=
