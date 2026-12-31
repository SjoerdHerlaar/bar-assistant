<?php

declare(strict_types=1);

namespace Kami\Cocktail\Infrastructure;

use BarAssistant\Domain\Common\Unit;
use Kami\Cocktail\Models\Ingredient;
use BarAssistant\Domain\Stock\RecipeVolume;
use BarAssistant\Domain\Cocktail\CocktailId;
use Kami\Cocktail\Models\CocktailIngredient;
use BarAssistant\Domain\Common\AmountWithUnits;
use BarAssistant\Domain\Ingredient\IngredientId;
use BarAssistant\Domain\Stock\RecipeRequirement;
use BarAssistant\Domain\Ingredient\MaterializedPath;
use BarAssistant\Domain\Stock\RecipeRequirementRepository;

final class EloquentRecipeRequirementRepository implements RecipeRequirementRepository
{
    public function findByCocktailIds(array $cocktailIds, array $availableIngredientIds): array
    {
        $availableIds = array_map(static fn (IngredientId $id): int => $id->value, $availableIngredientIds);
        $isAvailable = array_fill_keys($availableIds, true);
        $variants = self::findVariants($availableIds);

        $lines = CocktailIngredient::query()
            ->with('substitutes')
            ->whereIn('cocktail_id', array_map(static fn (CocktailId $id): int => $id->value, $cocktailIds))
            ->where('optional', false)
            ->get();

        $requirements = [];
        foreach ($lines as $line) {
            $volumeMl = self::getVolume($line->amount, $line->units);
            $ids = [$line->ingredient_id, ...($line->is_specified ? [] : $variants[$line->ingredient_id] ?? [])];
            $volumes = array_fill_keys($ids, $volumeMl);
            foreach ($line->substitutes as $substitute) {
                // Only the first one counts, "I made this" does the same
                if (!array_key_exists($substitute->ingredient_id, $volumes)) {
                    $volumes[$substitute->ingredient_id] = $substitute->amount !== null && $substitute->units !== null
                        ? self::getVolume($substitute->amount, $substitute->units)
                        : $volumeMl;
                }
            }

            $requirements[$line->cocktail_id][] = new RecipeRequirement(array_intersect_key($volumes, $isAvailable));
        }

        return $requirements;
    }

    /**
     * @param int[] $ingredientIds
     * @return array<int, int[]> The given ingredients below an ingredient, by the id of that ingredient
     */
    private static function findVariants(array $ingredientIds): array
    {
        $variants = [];
        foreach (Ingredient::query()->select(['id', 'parent_ingredient_id', 'materialized_path'])->findMany($ingredientIds) as $ingredient) {
            $ancestorIds = array_map(
                static fn (IngredientId $id): int => $id->value,
                MaterializedPath::fromString($ingredient->materialized_path)->getAncestorIds(),
            );
            foreach (array_unique(array_filter([$ingredient->parent_ingredient_id, ...$ancestorIds])) as $ancestorId) {
                $variants[$ancestorId][] = $ingredient->id;
            }
        }

        return $variants;
    }

    private static function getVolume(float|int|string $amount, string $units): ?float
    {
        return RecipeVolume::inMl(AmountWithUnits::from((float) $amount, Unit::from($units)));
    }
}
