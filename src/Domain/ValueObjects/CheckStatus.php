<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects;

enum CheckStatus: string
{
    case PASS    = 'pass';
    case WARN    = 'warn';     // works, but you should look
    case FAIL    = 'fail';     // money or access is at risk — exit code 1
    case MANUAL  = 'manual';   // the Stripe API can't read it; a human must glance
    case SKIPPED = 'skipped';  // not checked here, and the message says why

    public function icon(): string
    {
        return match ($this) {
            self::PASS    => '✓',
            self::WARN    => '!',
            self::FAIL    => '✗',
            self::MANUAL  => '☐',
            self::SKIPPED => '–',
        };
    }
}
