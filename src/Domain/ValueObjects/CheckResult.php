<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects;

/** One line of the doctor's report. */
final readonly class CheckResult
{
    public function __construct(
        public CheckStatus $status,
        public string $area,
        public string $message,
    ) {}

    public static function pass(string $area, string $message): self    { return new self(CheckStatus::PASS, $area, $message); }
    public static function warn(string $area, string $message): self    { return new self(CheckStatus::WARN, $area, $message); }
    public static function fail(string $area, string $message): self    { return new self(CheckStatus::FAIL, $area, $message); }
    public static function manual(string $area, string $message): self  { return new self(CheckStatus::MANUAL, $area, $message); }
    public static function skipped(string $area, string $message): self { return new self(CheckStatus::SKIPPED, $area, $message); }
}
