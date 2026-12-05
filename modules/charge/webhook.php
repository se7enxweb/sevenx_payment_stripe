<?php
/**
 * Stripe's webhook for Stripe Checkout (stripe.ini CheckoutMode=hosted): POST /charge/webhook.
 *
 * Checks the Stripe-Signature header with the secret stripe-webhook-secret of the secret store (Stripe's whsec_...),
 * and for checkout.session.completed retrieves the session from Stripe and marks the order it names paid, after the
 * same checks as the checkout (Sevenx_Payment_StripeHosted::webhook()). No session, no sign-in: the signature is the
 * permission (site.ini [RoleSettings] PolicyOmitList[]=charge/webhook). Answers 400 for a bad signature, 503 without
 * a secret, 200 otherwise (Stripe retries anything else).
 */

require_once __DIR__ . '/../../classes/sevenx_payment_stripehosted.php';

header( 'Content-Type: text/plain; charset=utf-8' );
if ( strtoupper( (string)( $_SERVER['REQUEST_METHOD'] ?? '' ) ) !== 'POST' )
{
    http_response_code( 405 );
    echo 'POST only';
    eZExecution::cleanExit();
}
list( $status, $text ) = Sevenx_Payment_StripeHosted::webhook( (string)file_get_contents( 'php://input' ), (string)( $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '' ) );
http_response_code( $status );
echo $text;
eZExecution::cleanExit();
