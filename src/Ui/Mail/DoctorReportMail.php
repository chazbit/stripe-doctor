<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Ui\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The `stripe:doctor --mail` report. Only sent when something is red. */
final class DoctorReportMail extends Mailable
{
    public function __construct(
        public readonly string $accountId,
        public readonly bool $live,
        public readonly string $report,
        public readonly int $failures,
    ) {}

    public function envelope(): Envelope
    {
        $mode = $this->live ? 'LIVE' : 'TEST';

        return new Envelope(subject: "Stripe doctor: {$this->failures} problem(s) on {$mode} {$this->accountId}");
    }

    public function content(): Content
    {
        return new Content(htmlString: '<pre style="font: 13px/1.5 ui-monospace, Menlo, monospace">' . e($this->report) . '</pre>');
    }
}
