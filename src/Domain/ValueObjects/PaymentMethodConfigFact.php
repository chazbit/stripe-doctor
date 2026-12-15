<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects;

/**
 * One payment method configuration (Settings → Payments → Payment methods).
 *
 * Two views of each method, on purpose:
 *   - preferenceOn: what you asked for (display_preference.preference) — what provision controls
 *   - effectiveOn:  what customers actually see (display_preference.value) — what the doctor checks
 * They differ when Stripe hasn't made a method available to you yet; comparing preferences keeps
 * provision from "turning on" an unavailable method on every run.
 *
 * `managedByPlatform` = a Connect platform controls it (it has an application/parent) — e.g. the
 * one Plaid creates. Those are read-only to you and are skipped.
 */
final readonly class PaymentMethodConfigFact
{
    /**
     * @param array<string,bool> $preferenceOn method → preference is 'on'
     * @param array<string,bool> $effectiveOn  method → actually offered
     * @param list<string>       $locked       methods whose preference you can't override
     */
    public function __construct(
        public string $id,
        public string $name,
        public bool $isDefault,
        public bool $managedByPlatform,
        public array $preferenceOn,
        public array $effectiveOn,
        public array $locked = [],
    ) {}
}
