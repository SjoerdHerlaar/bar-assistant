<?php

declare(strict_types=1);

namespace BarAssistant\Domain\Stock;

use BarAssistant\Domain\Bar\BarId;

interface IngredientStockRepository
{
    /**
     * @return IngredientStock[]
     */
    public function findByBarId(BarId $barId): array;
}
