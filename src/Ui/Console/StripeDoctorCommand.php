<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Ui\Console;

use Chazbit\StripeDoctor\Application\Dto\DoctorReport;
use Chazbit\StripeDoctor\Application\Services\DoctorService;
use Chazbit\StripeDoctor\Domain\ValueObjects\CheckStatus;
use Chazbit\StripeDoctor\Ui\Mail\DoctorReportMail;
use Chazbit\StripeDoctor\Ui\Support\DoctorReportText;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * php artisan stripe:doctor                 — check this environment's Stripe wiring
 * php artisan stripe:doctor --mail          — and email the report if anything FAILS
 * php artisan stripe:doctor --mail --to=x@y — to a specific address
 *
 * Read-only (DoctorService), and works before anything is defined. Exit code 1 on any FAIL.
 * Schedule it nightly with --mail so a dashboard setting changed weeks from now reaches you
 * before a customer does.
 */
final class StripeDoctorCommand extends Command
{
    protected $signature = 'stripe:doctor
        {--mail : Email the report when anything fails}
        {--to= : Address for --mail (default: config stripe-doctor.alert_email)}';

    protected $description = 'Check that Stripe is wired the way the app needs (read-only).';

    public function handle(DoctorService $doctor): int
    {
        $report = $doctor->run();
        $text   = DoctorReportText::render($report);

        foreach (explode("\n", rtrim($text)) as $line) {
            $style = match (true) {
                str_starts_with($line, CheckStatus::FAIL->icon()) => 'error',
                str_starts_with($line, CheckStatus::WARN->icon()) => 'comment',
                str_starts_with($line, CheckStatus::PASS->icon()) => 'info',
                default                                         => null,
            };
            $style === null ? $this->line($line) : $this->line("<{$style}>{$line}</{$style}>");
        }

        if ($this->option('mail') && $report->hasFailures()) {
            $this->mail($report, $text);
        }

        return $report->hasFailures() ? self::FAILURE : self::SUCCESS;
    }

    private function mail(DoctorReport $report, string $text): void
    {
        $to = (string) ($this->option('to') ?: config('stripe-doctor.alert_email', ''));
        if ($to === '') {
            $this->warn('--mail given but no address (--to or STRIPE_DOCTOR_ALERT_EMAIL).');

            return;
        }

        try {
            Mail::to($to)->send(new DoctorReportMail($report->accountId, $report->live, $text, $report->count(CheckStatus::FAIL)));
            $this->line("Report emailed to {$to}.");
        } catch (Throwable $e) {
            report($e);
            $this->warn('Email failed: ' . $e->getMessage());
        }
    }
}
