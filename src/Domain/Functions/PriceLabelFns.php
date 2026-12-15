<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\Functions;

/** One way to say a price everywhere ("$10.00/month", "$299.00 once", "€8.00 every 3 months"). */
final class PriceLabelFns
{
    private const SYMBOLS = ['usd' => '$', 'cad' => 'CA$', 'aud' => 'A$', 'eur' => '€', 'gbp' => '£'];

    public static function format(?int $cents, string $currency, ?string $interval, int $intervalCount = 1): string
    {
        $currency = strtolower($currency);
        if ($cents === null) {
            $money = 'tiered/metered';
        } else {
            $number = number_format($cents / 100, 2);
            $money  = isset(self::SYMBOLS[$currency]) ? self::SYMBOLS[$currency] . $number : $number . ' ' . strtoupper($currency);
        }

        return match (true) {
            $interval === null    => "{$money} once",
            $intervalCount === 1  => "{$money}/{$interval}",
            default               => "{$money} every {$intervalCount} {$interval}s",
        };
    }
}
