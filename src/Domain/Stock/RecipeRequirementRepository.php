<?php

declare(strict_types=1);

namespace BarAssistant\Domain\Stock;

use BarAssistant\Domain\Cocktail\CocktailId;
use BarAssistant\Domain\Ingredient\IngredientId;

interface RecipeRequirementRepository
{
    /**
     * What the recipes need, without their optional ingredients. Only looks at the given ingredients.
     *
     * @param CocktailId[] $cocktailIds
     * @param IngredientId[] $availableIngredientIds
     * @return array<int, RecipeRequirement[]> By cocktail id
     */
    public function findByCocktailIds(array $cocktailIds, array $availableIngredientIds): array;
}
