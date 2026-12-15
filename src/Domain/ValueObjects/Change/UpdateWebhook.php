<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects\Change;

/** The endpoint exists but is disabled or is missing events. Its signing secret is unchanged. */
final readonly class UpdateWebhook implements Change
{
    /**
     * @param list<string> $events        the full list to set (existing ∪ required)
     * @param list<string> $missingEvents what's being added, for the summary
     */
    public function __construct(
        public string $endpointId,
        public string $url,
        public array $events,
        public array $missingEvents,
        public bool $enable,
    ) {}

    public function summary(): string
    {
        $parts = [];
        if ($this->enable) {
            $parts[] = 'enable it';
        }
        if ($this->missingEvents !== []) {
            $parts[] = 'add ' . implode(', ', $this->missingEvents);
        }

        return "Webhook {$this->url}: " . implode('; ', $parts);
    }
}
