<?php
/**
 * Bootstrap of the unit tests: the Stripe SDK when it can be found, and the extension's plain classes. No kernel.
 *
 * Copyright (C) 2001 - 2026 7x. GNU General Public License v2.0 (or any later version).
 */

foreach ( array( getenv( 'STRIPE_PHP_AUTOLOAD' ) ?: '', dirname( __DIR__, 3 ) . '/vendor/autoload.php', dirname( __DIR__ ) . '/vendor/autoload.php' ) as $autoload )
{
    if ( $autoload !== '' && is_file( $autoload ) && !class_exists( '\Stripe\StripeClient' ) )
        require_once $autoload;
}
require_once dirname( __DIR__ ) . '/classes/sevenx_payment_stripeordercheck.php';
require_once dirname( __DIR__ ) . '/classes/sevenx_payment_stripehosted.php';
