<?php

declare(strict_types=1);

namespace BarAssistant\Domain\Stock;

use DateTimeImmutable;
use BarAssistant\Domain\Exception\DomainException;

/**
 * A bottle that was scanned and weighed by the scale unit
 */
final readonly class ScaleReading
{
    private function __construct(
        public Barcode $barcode,
        public float $weightG,
        public DateTimeImmutable $receivedAt,
    ) {
    }

    public static function create(Barcode $barcode, float $weightG, DateTimeImmutable $receivedAt): self
    {
        if ($weightG <= 0) {
            throw new DomainException('Weight must be more than 0');
        }

        return new self($barcode, $weightG, $receivedAt);
    }
}
