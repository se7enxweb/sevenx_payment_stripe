<?php
//
// Sevenx_Payment_StripeHosted — Stripe Checkout (the payment page hosted by Stripe), for headless front ends and for
// shops that would rather not embed the Payment Element.
//
// stripe.ini [Sevenx_Payment_Stripe_Settings] CheckoutMode=hosted (default element: the embedded form as before).
//
// Flow:
//   1. The shop's checkout reaches the gateway (shop/checkout, or commerce.checkout.confirm of the Exponential API).
//      The gateway creates a Checkout Session for the order's own total (computed on the server), keeps its id for the
//      order (ezsite_data stripe_checkout_<order id>), and redirects the buyer to the session's url (the operation's
//      redirect_url: the API answers it as redirectUrl).
//   2. The buyer pays on Stripe; Stripe sends them to HostedSuccessUrl ({CHECKOUT_SESSION_ID} is replaced by Stripe).
//   3. The order completes in either of two ways, both checked against the order (status, order id, currency, amount
//      of the session's PaymentIntent, as Sevenx_Payment_StripeOrderCheck checks the embedded form):
//        - the checkout runs again (the front end calls commerce.checkout.confirm, or the buyer reloads shop/checkout):
//          the gateway retrieves the kept session from Stripe, and a paid one completes the order; an open one sends
//          the buyer to it again; an expired one makes a new one;
//        - Stripe calls the webhook (charge/webhook, event checkout.session.completed, signed with the secret
//          stripe-webhook-secret of the secret store): the order is marked paid, the next checkout run completes it.
//
// Nothing of a card touches Exponential. The amounts are never taken from the browser or the session: only compared.
//
// Copyright (C) 2001 - 2026 7x. GNU General Public License v2.0 (or any later version).
//
class Sevenx_Payment_StripeHosted
{
    const SECTION = 'Sevenx_Payment_Stripe_Settings';

    /** The ezsite_data name prefix that keeps an order's Checkout Session id */
    const SITE_DATA_PREFIX = 'stripe_checkout_';

    /** The secret of the secret store that signs the webhook (Stripe's whsec_...) */
    const WEBHOOK_SECRET = 'stripe-webhook-secret';

    /** @var \Stripe\StripeClient|null tests: the client (stripe-mock) instead of one with the shop's key */
    public static $client = null;

    /** @return bool stripe.ini CheckoutMode=hosted */
    public static function enabled()
    {
        $ini = eZINI::instance( 'stripe.ini' );
        return $ini->hasVariable( self::SECTION, 'CheckoutMode' ) && strtolower( trim( (string)$ini->variable( self::SECTION, 'CheckoutMode' ) ) ) === 'hosted';
    }

    /**
     * The parameters of the Checkout Session of an order (pure).
     *
     * @param int $orderId
     * @param int $cents the order's total in the smallest unit, computed on the server
     * @param string $currency lower case ISO 4217
     * @param string $successUrl with {CHECKOUT_SESSION_ID} where Stripe puts the session id
     * @param string $cancelUrl
     * @param string $label the line the buyer sees
     * @return array
     */
    public static function sessionParams( $orderId, $cents, $currency, $successUrl, $cancelUrl, $label )
    {
        $orderId = (int)$orderId;
        return array(
            'mode' => 'payment',
            'line_items' => array( array( 'quantity' => 1, 'price_data' => array( 'currency' => strtolower( (string)$currency ), 'unit_amount' => (int)$cents,
                                                                                  'product_data' => array( 'name' => (string)$label ) ) ) ),
            'client_reference_id' => (string)$orderId,
            'metadata' => array( 'order_id' => (string)$orderId ),
            'payment_intent_data' => array( 'metadata' => array( 'order_id' => (string)$orderId ) ),
            'success_url' => (string)$successUrl,
            'cancel_url' => (string)$cancelUrl,
        );
    }

    /**
     * Why a Checkout Session does not pay an order ('' when it does; pure): the session must be complete and paid and
     * name the order; its PaymentIntent is then checked as the embedded form's is.
     *
     * @param array|object $session with payment_intent expanded
     * @param int $orderId
     * @param int $cents
     * @param string $currency
     * @return string
     */
    public static function sessionMismatch( $session, $orderId, $cents, $currency )
    {
        $field = function ( $o, $k ) { return is_array( $o ) ? ( $o[$k] ?? null ) : ( is_object( $o ) && isset( $o->$k ) ? $o->$k : null ); };
        if ( (string)$field( $session, 'status' ) !== 'complete' || (string)$field( $session, 'payment_status' ) !== 'paid' )
            return 'status_not_succeeded';
        $metadata = $field( $session, 'metadata' );
        $named = is_array( $metadata ) || $metadata instanceof ArrayAccess ? ( isset( $metadata['order_id'] ) ? (int)$metadata['order_id'] : 0 )
               : ( is_object( $metadata ) && isset( $metadata->order_id ) ? (int)$metadata->order_id : 0 );
        if ( $named !== (int)$orderId || (int)$field( $session, 'client_reference_id' ) !== (int)$orderId )
            return 'order_mismatch';
        if ( (int)$field( $session, 'amount_total' ) !== (int)$cents )
            return 'amount_mismatch';
        $intent = $field( $session, 'payment_intent' );
        if ( !is_array( $intent ) && !is_object( $intent ) )
            return 'status_not_succeeded';
        return Sevenx_Payment_StripeOrderCheck::mismatchReason( $intent, $orderId, $cents, $currency );
    }

    /**
     * A URL of stripe.ini with the order id put in ({ORDER_ID}), else the default path of this site (pure apart from INI).
     */
    protected static function url( $setting, $default, $orderId )
    {
        $ini = eZINI::instance( 'stripe.ini' );
        $url = $ini->hasVariable( self::SECTION, $setting ) ? trim( (string)$ini->variable( self::SECTION, $setting ) ) : '';
        if ( $url === '' )
        {
            $url = $default;
            eZURI::transformURI( $url, false, 'full' );
        }
        return str_replace( '{ORDER_ID}', (string)(int)$orderId, $url );
    }

    /** @return \Stripe\StripeClient */
    protected static function client()
    {
        if ( self::$client !== null )
            return self::$client;
        require_once __DIR__ . '/sevenx_payment_stripeordercheck.php';
        Sevenx_Payment_StripeOrderCheck::loadSdk();
        require_once __DIR__ . '/sevenx_payment_stripekeys.php';
        return new \Stripe\StripeClient( Sevenx_Payment_StripeKeys::secretKey() );
    }

    /** @return string the Checkout Session id kept for an order ('' when none) */
    public static function keptSession( $orderId )
    {
        $row = eZSiteData::fetchByName( self::SITE_DATA_PREFIX . (int)$orderId );
        return $row ? (string)$row->attribute( 'value' ) : '';
    }

    protected static function keepSession( $orderId, $sessionId )
    {
        $row = eZSiteData::fetchByName( self::SITE_DATA_PREFIX . (int)$orderId );
        if ( $row )
            $row->setAttribute( 'value', (string)$sessionId );
        else
            $row = eZSiteData::create( self::SITE_DATA_PREFIX . (int)$orderId, (string)$sessionId );
        $row->store();
    }

    /**
     * The step of the gateway for an unpaid order: 'paid' (the kept session paid it: the order is marked paid now),
     * or array( 'redirect', url ) (an open session, or a new one).
     *
     * @param eZOrder $order
     * @return string|array
     */
    public static function step( $order )
    {
        require_once __DIR__ . '/sevenx_payment_stripeordercheck.php';
        $orderId = (int)$order->attribute( 'id' );
        $cents = Sevenx_Payment_StripeOrderCheck::orderAmountCents( $order );
        $currency = Sevenx_Payment_StripeOrderCheck::orderCurrency( $order );
        $stripe = self::client();
        $kept = self::keptSession( $orderId );
        if ( $kept !== '' )
        {
            $session = $stripe->checkout->sessions->retrieve( $kept, array( 'expand' => array( 'payment_intent' ) ) );
            if ( (string)$session->status === 'complete' )
            {
                self::markPaid( $order, $session, $cents, $currency );
                return 'paid';
            }
            if ( (string)$session->status === 'open' && (int)$session->amount_total === $cents && !empty( $session->url ) )
                return array( 'redirect', (string)$session->url );
        }
        if ( $cents <= 0 )
            throw new \RuntimeException( Sevenx_Payment_StripeOrderCheck::buyerMessage( 'order_amount_invalid' ) );
        $session = $stripe->checkout->sessions->create( self::sessionParams( $orderId, $cents, $currency,
            self::url( 'HostedSuccessUrl', '/shop/checkout', $orderId ),
            self::url( 'HostedCancelUrl', '/shop/basket', $orderId ), 'Order ' . $orderId ) );
        self::keepSession( $orderId, (string)$session->id );
        return array( 'redirect', (string)$session->url );
    }

    /**
     * Marks an order paid by a Checkout Session after checking it; throws with the buyer's message otherwise.
     */
    public static function markPaid( $order, $session, $cents, $currency )
    {
        $orderId = (int)$order->attribute( 'id' );
        $reason = self::sessionMismatch( $session, $orderId, $cents, $currency );
        if ( $reason !== '' )
        {
            if ( class_exists( 'eZLog' ) )
                eZLog::write( 'refused reason=' . $reason . ' order=' . $orderId . ' session=' . ( is_object( $session ) ? (string)$session->id : '' ), Sevenx_Payment_StripeOrderCheck::LOG_FILE );
            throw new \RuntimeException( Sevenx_Payment_StripeOrderCheck::buyerMessage( $reason ) );
        }
        if ( (int)$order->attribute( 'status_id' ) !== Sevenx_Payment_StripeOrderCheck::PAID_STATUS_ID )
        {
            $order->modifyStatus( Sevenx_Payment_StripeOrderCheck::PAID_STATUS_ID );
            if ( class_exists( 'eZLog' ) )
                eZLog::write( 'paid order=' . $orderId . ' session=' . (string)$session->id . ' cents=' . $cents . ' currency=' . $currency, Sevenx_Payment_StripeOrderCheck::LOG_FILE );
        }
    }

    /**
     * The webhook (charge/webhook): checks Stripe's signature, and for checkout.session.completed marks the order the
     * session names paid, after retrieving the session from Stripe (the payload is only the trigger).
     *
     * @param string $payload the raw body
     * @param string $signature the Stripe-Signature header
     * @param string|null $secret null: the secret store's stripe-webhook-secret
     * @return array( HTTP status, answer text )
     */
    public static function webhook( $payload, $signature, $secret = null )
    {
        require_once __DIR__ . '/sevenx_payment_stripeordercheck.php';
        Sevenx_Payment_StripeOrderCheck::loadSdk();
        if ( $secret === null )
            $secret = class_exists( 'expSecrets' ) ? (string)expSecrets::get( self::WEBHOOK_SECRET ) : '';
        if ( $secret === '' )
            return array( 503, 'no webhook secret' );
        try
        {
            $event = \Stripe\Webhook::constructEvent( (string)$payload, (string)$signature, $secret );
        }
        catch ( \Throwable $e )
        {
            return array( 400, 'invalid signature' );
        }
        if ( $event->type !== 'checkout.session.completed' )
            return array( 200, 'ignored' );
        $orderId = isset( $event->data->object->metadata->order_id ) ? (int)$event->data->object->metadata->order_id : 0;
        $order = $orderId > 0 ? eZOrder::fetch( $orderId ) : null;
        if ( !$order )
            return array( 200, 'no such order' );
        $session = self::client()->checkout->sessions->retrieve( (string)$event->data->object->id, array( 'expand' => array( 'payment_intent' ) ) );
        try
        {
            self::markPaid( $order, $session, Sevenx_Payment_StripeOrderCheck::orderAmountCents( $order ), Sevenx_Payment_StripeOrderCheck::orderCurrency( $order ) );
        }
        catch ( \RuntimeException $e )
        {
            return array( 200, 'refused' );
        }
        return array( 200, 'paid' );
    }
}

?>
