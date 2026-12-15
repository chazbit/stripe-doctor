<?php

declare(strict_types=1);

/*
| StripeSecretFns — which Stripe secret key the package uses when an app keeps it in more than one place. Pure.
|
| Run (from the package root):
|   ./vendor/bin/pest tests/Unit/StripeSecretFnsTest.php
|
| One test at a time:
|   ./vendor/bin/pest tests/Unit/StripeSecretFnsTest.php --filter="takes the first key that is set"
|   ./vendor/bin/pest tests/Unit/StripeSecretFnsTest.php --filter="skips blanks and values that are not strings"
|   ./vendor/bin/pest tests/Unit/StripeSecretFnsTest.php --filter="returns an empty string when no key is set anywhere"
*/

use Chazbit\StripeDoctor\Infrastructure\Support\StripeSecretFns;

it('takes the first key that is set', function () {
    expect(StripeSecretFns::firstFilled(['sk_test_own', 'sk_test_cashier', 'sk_test_services']))->toBe('sk_test_own')
        ->and(StripeSecretFns::firstFilled([null, 'sk_test_cashier', 'sk_test_services']))->toBe('sk_test_cashier')
        ->and(StripeSecretFns::firstFilled([null, null, 'sk_test_services']))->toBe('sk_test_services');
});

it('skips blanks and values that are not strings', function () {
    expect(StripeSecretFns::firstFilled(['', '   ', false, ['sk_test_array'], " sk_test_padded \n"]))->toBe('sk_test_padded');
});

it('returns an empty string when no key is set anywhere', function () {
    expect(StripeSecretFns::firstFilled([null, '', null]))->toBe('')
        ->and(StripeSecretFns::firstFilled([]))->toBe('');
});
