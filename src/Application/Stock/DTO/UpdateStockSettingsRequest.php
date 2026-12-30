<?php

declare(strict_types=1);

namespace BarAssistant\Application\Stock\DTO;

final readonly class UpdateStockSettingsRequest
{
    public function __construct(
        public int $barId,
        public bool $isTrackingEnabled,
    ) {
    }
}
