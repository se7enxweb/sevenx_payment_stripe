<?php
//
// Sevenx_Payment_StripeGateway — eZ Publish payment gateway for Stripe.
//
// Payment flow:
//   1. loadForm()              — renders the Stripe Payment Element checkout template.
//   2. ezjsc-stripe::confirm   — JS POSTs the order ID; creates a Stripe PaymentIntent
//                                and returns the clientSecret.
//   3. stripe.confirmPayment() — Stripe processes the payment and redirects to
//                                /shop/checkout?payment_intent=pi_...
//   4. ezjsc-stripe::verify   — JS POSTs the paymentIntentId; retrieves the PI
//                                server-side, calls modifyStatus(1000).
//   5. JS window.location.replace('/shop/checkout') — clean URL, no GET params.
//   6. loadForm() Case 1        — order status is already 1000; returns STATUS_ACCEPTED.
//                                The kernel activates the order and redirects to orderview.
//
// The base class is this extension's own copy of eZCurlGateway (classes/ezcurlgateway.php). Other
// copies exist (extension/ezcurlgateway, the retired ezauthorize), and the autoload array maps the
// class to whichever it found first; the extension/ezcurlgateway copy does not parse on PHP 8. So the
// copy that works is loaded here, unless a copy is already loaded.
//

if ( !class_exists( 'eZCurlGateway', false ) )
{
    require_once __DIR__ . '/ezcurlgateway.php';
}

class Sevenx_Payment_StripeGateway extends eZCurlGateway
{
    const GATEWAY_TYPE = "Sevenx_Payment_Stripe";

    function __construct()
    {
    }

    function doCURL( &$process )
    {
        return false;
    }

    function execute( $process, $event )
    {
        // $http = eZHTTPTool::instance();
        // $processParameters = $process->attribute( 'parameter_list' );
        // $processID =  $process->attribute( 'id' );
        return $this->loadForm( $process, false );
    }

    function loadForm( &$process, $errors = 0 )
    {
        $processParams = $process->attribute( 'parameter_list' );
        $ini           = eZINI::instance( 'stripe.ini' );
        $order         = eZOrder::fetch( $processParams['order_id'] );

        // Case 1: Already Paid — advance workflow immediately.
        if ( $order && (int)$order->attribute( 'status_id' ) === 1000 )
        {
            return eZWorkflowEventType::STATUS_ACCEPTED;
        }

        // Case 0: Nothing to pay (a free product, a 100% coupon). Stripe takes no payment of 0 (ezjsc-stripe::confirm
        // refuses it, so such an order could never be completed): it is accepted without contacting Stripe. The total
        // is the shop's own, computed from the product prices on the server, never a value sent by the browser.
        if ( $order && round( (float)$order->attribute( 'total_inc_vat' ), 2 ) <= 0 )
        {
            eZDebug::writeNotice( 'Order ' . (int)$order->attribute( 'id' ) . ' has nothing to pay: accepted without a payment', __METHOD__ );
            return eZWorkflowEventType::STATUS_ACCEPTED;
        }

        // Case 3: Stripe Checkout (stripe.ini CheckoutMode=hosted): the buyer pays on Stripe's page. A paid session
        // completes the order now; otherwise the buyer is sent to the open or a new session (the operation's
        // redirect_url, which the Exponential API answers as redirectUrl). See classes/sevenx_payment_stripehosted.php.
        require_once __DIR__ . '/sevenx_payment_stripehosted.php';
        if ( $order && Sevenx_Payment_StripeHosted::enabled() )
        {
            $step = Sevenx_Payment_StripeHosted::step( $order );
            if ( $step === 'paid' )
                return eZWorkflowEventType::STATUS_ACCEPTED;
            $process->RedirectUrl = $step[1];
            return eZWorkflowType::STATUS_REDIRECT_REPEAT;
        }

        // Case 2: Fresh checkout — render the Stripe Payment Element form.
        // ezjsc-stripe::verify (called by JS after Stripe redirect) already set
        // status_id to 1000 before the clean reload reaches here, so Case 1
        // above handles the return path — nothing to do in this case.

        $tplVars['s_display_help']  = $ini->variable( 'Sevenx_Payment_Stripe_Settings', 'DisplayHelp' );
        $tplVars['errors']          = $errors;
        $tplVars['order_id']        = $processParams['order_id'];
        require_once __DIR__ . '/sevenx_payment_stripekeys.php';
        $tplVars['publishable_key'] = Sevenx_Payment_StripeKeys::publishableKey();

        $process->Template = array(
            'templateName' => 'design:workflow/eventtype/result/stripe_form.tpl',
            'templateVars' => $tplVars,
            'path'         => array( array( 'url' => false, 'text' => 'Payment Information' ) ),
        );

        return eZWorkflowEventType::STATUS_FETCH_TEMPLATE_REPEAT;
    }
}

eZPaymentGatewayType::registerGateway( Sevenx_Payment_StripeGateway::GATEWAY_TYPE, "Sevenx_Payment_Stripegateway", "7x : Payment Gateway : Stripe" );

?>