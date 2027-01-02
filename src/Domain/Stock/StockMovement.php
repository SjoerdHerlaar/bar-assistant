<?php

declare(strict_types=1);

namespace BarAssistant\Domain\Stock;

use BarAssistant\Domain\Ingredient\IngredientId;

/**
 * One recorded change to the stock of an ingredient in one bottle size
 */
final readonly class StockMovement
{
    private function __construct(
        public IngredientId $ingredientId,
        public float $bottleSizeMl,
        public float $changeMl,
        public ?IngredientStock $previousStock,
        public bool $isAddedToShelf,
    ) {
    }

    /**
     * @param ?IngredientStock $previousStock Null when there was no stock of this bottle size
     * @param bool $isAddedToShelf The ingredient was not on the bar shelf before
     */
    public static function create(IngredientId $ingredientId, float $bottleSizeMl, float $changeMl, ?IngredientStock $previousStock, bool $isAddedToShelf = false): self
    {
        return new self($ingredientId, $bottleSizeMl, $changeMl, $previousStock, $isAddedToShelf);
    }

    public static function between(?IngredientStock $previousStock, IngredientStock $newStock, bool $isAddedToShelf = false): self
    {
        return new self(
            ingredientId: $newStock->ingredientId,
            bottleSizeMl: $newStock->bottleSizeMl,
            changeMl: round($newStock->getTotalMl() - ($previousStock?->getTotalMl() ?? 0), 2),
            previousStock: $previousStock,
            isAddedToShelf: $isAddedToShelf,
        );
    }
}
