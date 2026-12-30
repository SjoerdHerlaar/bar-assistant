<?php

declare(strict_types=1);

namespace BarAssistant\Application\Stock\DTO;

final readonly class UpdateStockSettingsRequest
{
    /**
     * @param ?bool $keepsFullHistory Null leaves it as it is
     * @param ?float $lowStockThresholdMl Null leaves it as it is, 0 turns it off
     */
    public function __construct(
        public int $barId,
        public bool $isTrackingEnabled,
        public ?bool $keepsFullHistory = null,
        public ?float $lowStockThresholdMl = null,
    ) {
    }
}
