<?php

declare(strict_types=1);

namespace BarAssistant\Domain\Stock;

/**
 * Stock related settings of a bar. Everything is off unless a bar opts in.
 */
final readonly class StockSettings
{
    private const int HISTORY_LIMIT = 50;

    private function __construct(
        public bool $isTrackingEnabled = false,
        public bool $keepsFullHistory = false,
        public ?LowStockThreshold $lowStockThreshold = null,
    ) {
    }

    public static function createDefault(): self
    {
        return new self();
    }

    /**
     * @param ?LowStockThreshold $lowStockThreshold Null when low stock should not go on the shopping list
     */
    public static function create(bool $isTrackingEnabled, bool $keepsFullHistory = false, ?LowStockThreshold $lowStockThreshold = null): self
    {
        return new self(isTrackingEnabled: $isTrackingEnabled, keepsFullHistory: $keepsFullHistory, lowStockThreshold: $lowStockThreshold);
    }

    /**
     * Number of stock changes to keep, or null to keep all of them
     */
    public function getHistoryLimit(): ?int
    {
        return $this->keepsFullHistory ? null : self::HISTORY_LIMIT;
    }

    public function equals(self $other): bool
    {
        return $this->isTrackingEnabled === $other->isTrackingEnabled
            && $this->keepsFullHistory === $other->keepsFullHistory
            && $this->lowStockThreshold?->volumeMl === $other->lowStockThreshold?->volumeMl;
    }
}
