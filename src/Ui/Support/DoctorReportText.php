<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Ui\Support;

use Chazbit\StripeDoctor\Application\Dto\DoctorReport;
use Chazbit\StripeDoctor\Domain\ValueObjects\CheckStatus;

/** Plain-text rendering of a doctor run — the console output and the alert email body. */
final class DoctorReportText
{
    public static function render(DoctorReport $report): string
    {
        $lines = [
            $report->accountWasRead()
                ? ($report->live ? 'LIVE' : 'TEST') . " Stripe account {$report->accountId}"
                : 'Stripe account: could not be read',
            '',
        ];

        foreach ($report->results as $r) {
            if ($r->status !== CheckStatus::MANUAL) {
                $lines[] = sprintf('%s %-16s %s', $r->status->icon(), $r->area, $r->message);
            }
        }

        $manual = $report->withStatus(CheckStatus::MANUAL);
        if ($manual !== []) {
            $lines[] = '';
            $lines[] = 'Check by hand in the Stripe Dashboard (the API can\'t read these):';
            foreach ($manual as $r) {
                $lines[] = "  ☐ {$r->message}";
            }
        }

        $lines[] = '';
        $lines[] = self::verdict(
            $report->count(CheckStatus::FAIL),
            $report->count(CheckStatus::WARN),
            $report->count(CheckStatus::SKIPPED),
        );

        return implode("\n", $lines) . "\n";
    }

    /** "All green." is only said when nothing failed, nothing warned and nothing was left unchecked. */
    private static function verdict(int $fails, int $warns, int $skipped): string
    {
        $unchecked = $skipped > 0 ? ", {$skipped} not checked" : '';

        if ($fails > 0) {
            return "{$fails} FAILURE(S), {$warns} warning(s){$unchecked}.";
        }
        if ($warns === 0 && $skipped === 0) {
            return 'All green.';
        }

        return 'No failures' . ($warns > 0 ? ", {$warns} warning(s)" : '') . "{$unchecked}.";
    }
}
