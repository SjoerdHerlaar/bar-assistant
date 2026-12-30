<?php

declare(strict_types=1);

namespace BarAssistant\Domain\Stock;

use BarAssistant\Domain\Bar\BarId;

interface ScaleUnitRepository
{
    /**
     * Returns null when the bar never heard from a scale unit
     */
    public function findByBarId(BarId $barId): ?ScaleUnit;

    public function save(BarId $barId, ScaleUnit $scaleUnit): void;
}
