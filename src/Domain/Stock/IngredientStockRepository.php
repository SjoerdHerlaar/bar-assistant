<?php

declare(strict_types=1);

namespace BarAssistant\Domain\Stock;

use BarAssistant\Domain\Bar\BarId;
use BarAssistant\Domain\Ingredient\IngredientId;

interface IngredientStockRepository
{
    /**
     * @return IngredientStock[]
     */
    public function findByBarId(BarId $barId): array;

    public function find(BarId $barId, IngredientId $ingredientId, float $bottleSizeMl): ?IngredientStock;

    public function save(BarId $barId, IngredientStock $stock): void;

    public function delete(BarId $barId, IngredientId $ingredientId, float $bottleSizeMl): void;
}
