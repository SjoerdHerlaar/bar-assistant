<?php

declare(strict_types=1);

namespace BarAssistant\Domain\Stock;

use DateTimeImmutable;

/**
 * The scale unit of a bar, known from what it last sent
 */
final readonly class ScaleUnit
{
    /** The unit sends a heartbeat every 30 seconds, so it may miss two */
    private const int ONLINE_SECONDS = 90;

    private function __construct(
        public DateTimeImmutable $lastSeenAt,
        public ?ScaleReading $lastReading,
    ) {
    }

    public static function create(DateTimeImmutable $lastSeenAt, ?ScaleReading $lastReading = null): self
    {
        return new self($lastSeenAt, $lastReading);
    }

    public function isOnline(DateTimeImmutable $now): bool
    {
        return $now->getTimestamp() - $this->lastSeenAt->getTimestamp() <= self::ONLINE_SECONDS;
    }
}
