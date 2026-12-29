<?php

declare(strict_types=1);

namespace BarAssistant\Domain\Stock;

/**
 * Stock related settings of a bar. Everything is off unless a bar opts in.
 */
final readonly class StockSettings
{
    private function __construct(
        public bool $isTrackingEnabled = false,
    ) {
    }

    public static function createDefault(): self
    {
        return new self();
    }

    public static function create(bool $isTrackingEnabled): self
    {
        return new self(isTrackingEnabled: $isTrackingEnabled);
    }

    public function equals(self $other): bool
    {
        return $this->isTrackingEnabled === $other->isTrackingEnabled;
    }
}
