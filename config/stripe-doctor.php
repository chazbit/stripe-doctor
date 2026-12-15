<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Stripe Doctor — check a Stripe account, and set it up from code
|--------------------------------------------------------------------------
| Nothing here is required. `php artisan stripe:doctor` runs straight after `composer require`.
|
| Publish with: php artisan vendor:publish --tag=stripe-doctor-config
|
| The desired Stripe setup itself is NOT here by default — an app usually already has its prices
| somewhere, and a second copy is how drift starts. Bind your own
| Chazbit\StripeDoctor\Application\Ports\DesiredStateSource in a service provider and build the state
| from your existing config. Apps without one can fill 'state' below instead (see README).
*/

return [

    // Platform secret key. sk_test_/rk_test_ = test mode, sk_live_/rk_live_ = live.
    // Left empty, the key is taken from Cashier (STRIPE_SECRET), then from config services.stripe.secret.
    'secret' => env('STRIPE_SECRET_KEY'),

    // Pinned API version used for every call this package makes.
    'api_version' => env('STRIPE_API_VERSION', '2025-06-30.basil'),

    // Where `stripe:doctor --mail` sends its report when anything is red.
    'alert_email' => env('STRIPE_DOCTOR_ALERT_EMAIL'),

    // How long a lookup-key → price id answer is cached (seconds). `stripe:provision` clears it.
    'price_cache_seconds' => 600,

    // Only used by the default ConfigDesiredStateSource. Null = nothing defined: the doctor checks
    // what it can and stripe:provision refuses. See README, "Define your plans", for the shape.
    'state' => null,
];
