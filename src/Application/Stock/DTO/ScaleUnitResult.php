<?php

declare(strict_types=1);

namespace BarAssistant\Application\Stock\DTO;

use DateTimeImmutable;
use BarAssistant\Domain\Stock\ScaleUnit;

final readonly class ScaleUnitResult
{
    private function __construct(
        public bool $isOnline,
        public ?DateTimeImmutable $lastSeenAt = null,
        public ?string $lastBarcode = null,
        public ?float $lastWeightG = null,
        public ?DateTimeImmutable $lastReadingAt = null,
    ) {
    }

    public static function neverSeen(): self
    {
        return new self(isOnline: false);
    }

    public static function fromDomain(ScaleUnit $scaleUnit, DateTimeImmutable $now): self
    {
        return new self(
            isOnline: $scaleUnit->isOnline($now),
            lastSeenAt: $scaleUnit->lastSeenAt,
            lastBarcode: $scaleUnit->lastReading?->barcode->toString(),
            lastWeightG: $scaleUnit->lastReading?->weightG,
            lastReadingAt: $scaleUnit->lastReading?->receivedAt,
        );
    }
}
