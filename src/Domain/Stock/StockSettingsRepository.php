<?php

declare(strict_types=1);

namespace BarAssistant\Domain\Stock;

use BarAssistant\Domain\Bar\BarId;

interface StockSettingsRepository
{
    /**
     * Returns null when the bar does not exist
     */
    public function findByBarId(BarId $barId): ?StockSettings;

    public function save(BarId $barId, StockSettings $settings): void;
}
