<?php

use PHPUnit\Framework\TestCase;

/**
 * Stripe Checkout (classes/sevenx_payment_stripehosted.php) without a Stripe account: the session of an order, the
 * checks of a paid session against the order (a recorded session in tests/fixtures), the webhook's signature check,
 * and, with STRIPE_MOCK_URL, a session created and retrieved through stripe-mock. Never a live key.
 */
class HostedCheckoutTest extends TestCase
{
    private static function fixture()
    {
        return json_decode( file_get_contents( dirname( __DIR__ ) . '/fixtures/checkout-session-paid.json' ), true );
    }

    public function testTheSessionOfAnOrder(): void
    {
        $p = Sevenx_Payment_StripeHosted::sessionParams( 4711, 2599, 'USD', 'https://shop.example/paid?s={CHECKOUT_SESSION_ID}', 'https://shop.example/basket', 'Order 4711' );
        $this->assertSame( 'payment', $p['mode'] );
        $this->assertSame( array( array( 'quantity' => 1, 'price_data' => array( 'currency' => 'usd', 'unit_amount' => 2599, 'product_data' => array( 'name' => 'Order 4711' ) ) ) ),
                           $p['line_items'] );
        $this->assertSame( '4711', $p['client_reference_id'] );
        $this->assertSame( array( 'order_id' => '4711' ), $p['metadata'] );
        $this->assertSame( array( 'metadata' => array( 'order_id' => '4711' ) ), $p['payment_intent_data'] );
        $this->assertStringContainsString( '{CHECKOUT_SESSION_ID}', $p['success_url'] );
    }

    public function testAPaidSessionPaysExactlyItsOrder(): void
    {
        $session = self::fixture();
        $this->assertSame( '', Sevenx_Payment_StripeHosted::sessionMismatch( $session, 4711, 2599, 'usd' ) );
        $this->assertSame( 'order_mismatch', Sevenx_Payment_StripeHosted::sessionMismatch( $session, 4712, 2599, 'usd' ) );
        $this->assertSame( 'amount_mismatch', Sevenx_Payment_StripeHosted::sessionMismatch( $session, 4711, 2600, 'usd' ) );
        $this->assertSame( 'currency_mismatch', Sevenx_Payment_StripeHosted::sessionMismatch( $session, 4711, 2599, 'eur' ) );
        $open = array( 'status' => 'open', 'payment_status' => 'unpaid' ) + $session;
        $this->assertSame( 'status_not_succeeded', Sevenx_Payment_StripeHosted::sessionMismatch( $open, 4711, 2599, 'usd' ) );
        $forged = $session;
        $forged['client_reference_id'] = '1';
        $this->assertSame( 'order_mismatch', Sevenx_Payment_StripeHosted::sessionMismatch( $forged, 4711, 2599, 'usd' ) );
        $short = $session;
        $short['payment_intent']['amount_received'] = 100;
        $this->assertSame( 'amount_received_mismatch', Sevenx_Payment_StripeHosted::sessionMismatch( $short, 4711, 2599, 'usd' ) );
        $unexpanded = $session;
        $unexpanded['payment_intent'] = 'pi_test_fixture';
        $this->assertSame( 'status_not_succeeded', Sevenx_Payment_StripeHosted::sessionMismatch( $unexpanded, 4711, 2599, 'usd' ) );
    }

    public function testTheWebhookChecksStripesSignature(): void
    {
        if ( !class_exists( '\Stripe\Webhook' ) )
            $this->markTestSkipped( 'the Stripe SDK is not installed (STRIPE_PHP_AUTOLOAD)' );
        $secret = 'whsec_test_' . bin2hex( random_bytes( 8 ) );
        $payload = json_encode( array( 'id' => 'evt_1', 'object' => 'event', 'type' => 'payment_intent.created', 'data' => array( 'object' => array( 'id' => 'pi_1' ) ) ) );
        $t = time();
        $good = 't=' . $t . ',v1=' . hash_hmac( 'sha256', $t . '.' . $payload, $secret );
        $this->assertSame( array( 200, 'ignored' ), Sevenx_Payment_StripeHosted::webhook( $payload, $good, $secret ), 'a signed event of another type' );
        $this->assertSame( array( 400, 'invalid signature' ), Sevenx_Payment_StripeHosted::webhook( $payload, 't=' . $t . ',v1=' . str_repeat( '0', 64 ), $secret ) );
        $this->assertSame( array( 400, 'invalid signature' ), Sevenx_Payment_StripeHosted::webhook( $payload . ' ', $good, $secret ), 'a changed body' );
        $old = $t - 3600;
        $this->assertSame( array( 400, 'invalid signature' ), Sevenx_Payment_StripeHosted::webhook( $payload, 't=' . $old . ',v1=' . hash_hmac( 'sha256', $old . '.' . $payload, $secret ), $secret ),
                           'outside the tolerance (replay)' );
        $this->assertSame( array( 503, 'no webhook secret' ), Sevenx_Payment_StripeHosted::webhook( $payload, $good, '' ) );
    }

    public function testASessionThroughStripeMock(): void
    {
        $url = getenv( 'STRIPE_MOCK_URL' );
        if ( !$url || !class_exists( '\Stripe\StripeClient' ) )
            $this->markTestSkipped( 'set STRIPE_MOCK_URL (docker run -p 12111:12111 stripe/stripe-mock) and the Stripe SDK' );
        $stripe = new \Stripe\StripeClient( array( 'api_key' => 'sk_test_mock', 'api_base' => rtrim( $url, '/' ) ) );
        $session = $stripe->checkout->sessions->create( Sevenx_Payment_StripeHosted::sessionParams( 4711, 2599, 'usd', 'https://shop.example/paid?s={CHECKOUT_SESSION_ID}',
                                                                                                     'https://shop.example/basket', 'Order 4711' ) );
        $this->assertStringStartsWith( 'cs_', (string)$session->id );
        $this->assertSame( 'checkout.session', (string)$session->object );
        $again = $stripe->checkout->sessions->retrieve( (string)$session->id, array( 'expand' => array( 'payment_intent' ) ) );
        $this->assertSame( 'checkout.session', (string)$again->object );
    }
}
