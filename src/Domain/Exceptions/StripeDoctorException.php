<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\Exceptions;

use RuntimeException;
use Throwable;

/** Something Stripe Doctor can't do or couldn't read, with a message a person can act on. */
final class StripeDoctorException extends RuntimeException
{
    public static function couldNotRead(Throwable $e): self
    {
        return new self('Couldn\'t read Stripe: ' . $e->getMessage(), 0, $e);
    }

    public static function wrongLiveAccount(string $actual, string $expected): self
    {
        return new self("Refusing: this live key belongs to {$actual}, but the app expects {$expected}.");
    }

    public static function noPriceForLookupKey(string $lookupKey): self
    {
        return new self("No active Stripe price has lookup key {$lookupKey}. Run: php artisan stripe:provision");
    }

    public static function noSecretKey(): self
    {
        return new self('No Stripe secret key found. Set STRIPE_SECRET_KEY (Cashier\'s STRIPE_SECRET and config services.stripe.secret are also read).');
    }

    public static function nothingDefined(): self
    {
        return new self(
            'Nothing to provision: no plans are defined. Fill \'state\' in config/stripe-doctor.php, or bind your own '
            . 'DesiredStateSource (README, "Define your plans"). stripe:doctor works without this.'
        );
    }
}
