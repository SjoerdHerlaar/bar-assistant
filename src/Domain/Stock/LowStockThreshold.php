<?php

declare(strict_types=1);

namespace BarAssistant\Domain\Stock;

use InvalidArgumentException;
use BarAssistant\Domain\Ingredient\IngredientId;

/**
 * The stock below which an ingredient is running low
 */
final readonly class LowStockThreshold
{
    private function __construct(public float $volumeMl)
    {
    }

    public static function fromMl(float $volumeMl): self
    {
        if ($volumeMl <= 0) {
            throw new InvalidArgumentException('Low-stock threshold must be greater than 0');
        }

        return new self($volumeMl);
    }

    /**
     * All bottle sizes of an ingredient count together, including sealed bottles
     *
     * @param IngredientStock[] $stock
     * @return array<int, IngredientId> By ingredient id
     */
    public function findLowIngredients(array $stock): array
    {
        $totals = [];
        $ingredientIds = [];
        foreach ($stock as $bottleSizeStock) {
            $id = $bottleSizeStock->ingredientId->value;
            $ingredientIds[$id] = $bottleSizeStock->ingredientId;
            $totals[$id] = ($totals[$id] ?? 0) + $bottleSizeStock->getTotalMl();
        }

        return array_filter($ingredientIds, fn (int $id): bool => $totals[$id] < $this->volumeMl, ARRAY_FILTER_USE_KEY);
    }
}
