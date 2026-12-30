<?php

declare(strict_types=1);

namespace BarAssistant\Application\Stock\DTO;

/**
 * The bottle that was used for one ingredient of a recipe
 */
final readonly class UsedBottle
{
    /**
     * @param int $recipeIngredientId The ingredient as written in the recipe
     * @param int $ingredientId The ingredient that was used for it: the same one, a variant or a substitute
     */
    public function __construct(
        public int $recipeIngredientId,
        public int $ingredientId,
        public float $bottleSizeMl,
    ) {
    }
}
