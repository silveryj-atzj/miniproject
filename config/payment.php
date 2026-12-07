<?php
/**
 * PistonPro Payment Gateway Configuration
 *
 * mode:
 *   - 'sandbox' : Built-in local real-world payment API simulation (TNG 5-min Dynamic QR,
 *                 Credit/Debit Card Luhn + 3DS OTP, Malaysian FPX Bank Auth, Workshop Cash).
 *                 Works immediately without external merchant accounts.
 *   - 'stripe'  : Routes Credit/Debit Card & FPX intents through Stripe PaymentIntents REST API
 *                 using your Stripe Test/Live secret key (requires PHP cURL extension).
 */
return [
    'mode'                => 'sandbox', // 'sandbox' | 'stripe'
    'currency'            => 'MYR',
    'merchant_name'       => 'PistonPro Automotive Sdn Bhd',
    'merchant_id'         => 'PP-MY-884012',
    'qr_expiry_seconds'   => 300,       // 5 minutes for TNG eWallet QR & FPX sessions
    'otp_expiry_seconds'  => 180,       // 3 minutes for Card 3-D Secure OTP
    'sandbox_show_codes'  => true,      // Shows sandbox 3DS OTP / FPX TAC hint when SMTP is off

    // Optional real Stripe Test Mode credentials (https://dashboard.stripe.com/test/apikeys)
    'stripe' => [
        'secret_key'      => '',        // e.g. sk_test_...
        'publishable_key' => '',        // e.g. pk_test_...
        'webhook_secret'  => '',        // e.g. whsec_...
    ],
];
