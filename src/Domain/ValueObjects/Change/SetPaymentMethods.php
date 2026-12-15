<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects\Change;

/** Turn payment methods on/off in one of your payment method configurations. */
final readonly class SetPaymentMethods implements Change
{
    /** @param array<string,bool> $set method → on? */
    public function __construct(
        public string $configurationId,
        public string $configurationName,
        public array $set,
    ) {}

    public function summary(): string
    {
        $on  = array_keys(array_filter($this->set));
        $off = array_keys(array_filter($this->set, fn (bool $v) => ! $v));
        $parts = [];
        if ($on !== []) {
            $parts[] = 'turn ON ' . implode(', ', $on);
        }
        if ($off !== []) {
            $parts[] = 'turn OFF ' . implode(', ', $off);
        }

        return "Payment methods \"{$this->configurationName}\": " . implode('; ', $parts);
    }
}
