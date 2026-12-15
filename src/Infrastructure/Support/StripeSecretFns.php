<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Infrastructure\Support;

/** Picking the Stripe secret key out of the places a Laravel app may already keep it. Pure. */
final class StripeSecretFns
{
    /**
     * The first candidate that holds a non-blank string, or '' when none does. The provider passes,
     * in order: this package's own setting, Cashier's, then config services.stripe.secret.
     *
     * @param list<mixed> $candidates
     */
    public static function firstFilled(array $candidates): string
    {
        foreach ($candidates as $candidate) {
            if (self::isFilled($candidate)) {
                return trim($candidate);
            }
        }

        return '';
    }

    /** @phpstan-assert-if-true string $value */
    public static function isFilled(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }
}
