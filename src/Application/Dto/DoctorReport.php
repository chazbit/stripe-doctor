<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Application\Dto;

use Chazbit\StripeDoctor\Domain\Functions\DoctorCheckFns;
use Chazbit\StripeDoctor\Domain\ValueObjects\CheckResult;
use Chazbit\StripeDoctor\Domain\ValueObjects\CheckStatus;

/** One `stripe:doctor` run: which account, which mode, and every check's result. */
final readonly class DoctorReport
{
    /** The account id of a report made when Stripe couldn't be read at all. */
    public const UNKNOWN_ACCOUNT = 'unknown';

    /** @param list<CheckResult> $results */
    public function __construct(
        public string $accountId,
        public bool $live,
        public array $results,
    ) {}

    public function accountWasRead(): bool
    {
        return $this->accountId !== self::UNKNOWN_ACCOUNT;
    }

    public function hasFailures(): bool
    {
        return DoctorCheckFns::hasFailures($this->results);
    }

    public function count(CheckStatus $status): int
    {
        return count(array_filter($this->results, fn (CheckResult $r) => $r->status === $status));
    }

    /** @return list<CheckResult> */
    public function withStatus(CheckStatus $status): array
    {
        return array_values(array_filter($this->results, fn (CheckResult $r) => $r->status === $status));
    }
}
