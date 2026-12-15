<?php

declare(strict_types=1);

/*
| ConfigDesiredStateSource — the desired state read from config('stripe-doctor.state'). No Laravel needed:
| it is handed the array.
|
| Run (from the package root):
|   ./vendor/bin/pest tests/Unit/ConfigDesiredStateSourceTest.php
|
| One test at a time:
|   ./vendor/bin/pest tests/Unit/ConfigDesiredStateSourceTest.php --filter="says nothing is defined when the state is null"
|   ./vendor/bin/pest tests/Unit/ConfigDesiredStateSourceTest.php --filter="builds the desired state from the config array"
*/

use Chazbit\StripeDoctor\Infrastructure\Support\ConfigDesiredStateSource;

it('says nothing is defined when the state is null', function () {
    expect((new ConfigDesiredStateSource(null))->desiredState())->toBeNull();
});

it('builds the desired state from the config array', function () {
    $state = (new ConfigDesiredStateSource([
        'expected_live_account' => 'acct_LIVE',
        'products' => [
            'monthly'  => ['name' => 'Acme Monthly', 'lookup_key' => 'acme_monthly', 'amount_cents' => 1000, 'interval' => 'month'],
            'lifetime' => ['name' => 'Acme Lifetime', 'amount_cents' => 29900],
        ],
        'portal' => [
            'privacy_policy_url'   => 'https://acme.test/privacy',
            'terms_of_service_url' => 'https://acme.test/terms',
            'return_url'           => 'https://acme.test',
            'switchable'           => ['acme_monthly'],
        ],
        'payment_methods' => ['card', 'link'],
        'webhooks' => [
            ['url' => 'https://acme.test/stripe/webhook', 'events' => ['invoice.paid'], 'secret_env' => 'STRIPE_WEBHOOK_SECRET'],
        ],
        'manual_checks' => ['Retries: cancel the subscription when all retries fail'],
    ]))->desiredState();

    expect($state->expectedLiveAccount)->toBe('acct_LIVE')
        ->and(count($state->products))->toBe(2)
        ->and($state->products[0]->lookupKey)->toBe('acme_monthly')
        ->and($state->products[0]->currency)->toBe('usd')
        ->and($state->products[1]->lookupKey)->toBe('lifetime')   // falls back to the array key
        ->and($state->products[1]->isRecurring())->toBeFalse()
        ->and($state->portal->switchableLookupKeys)->toBe(['acme_monthly'])
        ->and($state->paymentMethods->on)->toBe(['card', 'link'])
        ->and($state->webhooks[0]->secretEnv)->toBe('STRIPE_WEBHOOK_SECRET')
        ->and($state->webhooks[0]->connect)->toBeFalse()
        ->and($state->manualChecks)->toBe(['Retries: cancel the subscription when all retries fail']);
});
