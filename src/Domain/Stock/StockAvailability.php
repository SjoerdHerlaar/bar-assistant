<?php

declare(strict_types=1);

namespace BarAssistant\Domain\Stock;

/**
 * Tells if there is enough stock for a recipe. All bottles of an ingredient count together,
 * but different ingredients are never combined for one line of the recipe.
 */
final readonly class StockAvailability
{
    /**
     * @param array<int, float> $totals In ml, by ingredient id
     */
    private function __construct(private array $totals)
    {
    }

    /**
     * @param IngredientStock[] $stock
     */
    public static function fromStock(array $stock): self
    {
        $totals = [];
        foreach ($stock as $bottleSizeStock) {
            $id = $bottleSizeStock->ingredientId->value;
            $totals[$id] = ($totals[$id] ?? 0.0) + $bottleSizeStock->getTotalMl();
        }

        return new self($totals);
    }

    /**
     * @param RecipeRequirement[] $requirements
     */
    public function isEnoughFor(array $requirements): bool
    {
        $volumesPerLine = [];
        foreach ($requirements as $requirement) {
            // Without tracked stock, being on the shelf is enough
            if (array_diff_key($requirement->volumes, $this->totals) !== []) {
                continue;
            }

            $volumes = array_filter(
                array_map(static fn (?float $volumeMl): float => $volumeMl ?? 0.0, $requirement->volumes),
                fn (float $volumeMl, int $id): bool => $this->totals[$id] > 0 && $volumeMl <= $this->totals[$id],
                ARRAY_FILTER_USE_BOTH,
            );
            if ($volumes === []) {
                return false;
            }

            $volumesPerLine[] = $volumes;
        }

        return self::canDivide($this->totals, self::withoutIndependentLines($volumesPerLine));
    }

    /**
     * A line that can use an ingredient that no other line can use, never gets in the way
     *
     * @param list<non-empty-array<int, float>> $volumesPerLine
     * @return list<non-empty-array<int, float>>
     */
    private static function withoutIndependentLines(array $volumesPerLine): array
    {
        $linesPerIngredient = array_count_values(array_merge(...array_map(array_keys(...), $volumesPerLine)));

        return array_values(array_filter(
            $volumesPerLine,
            static fn (array $volumes): bool => !in_array(1, array_intersect_key($linesPerIngredient, $volumes), true),
        ));
    }

    /**
     * Try every way to divide the stock over lines that use the same ingredients
     *
     * @param array<int, float> $totals
     * @param list<non-empty-array<int, float>> $volumesPerLine
     */
    private static function canDivide(array $totals, array $volumesPerLine): bool
    {
        $volumes = array_shift($volumesPerLine);
        if ($volumes === null) {
            return true;
        }

        foreach ($volumes as $id => $volumeMl) {
            // Rounded like IngredientStock does when the volume is used
            $leftMl = round($totals[$id] - $volumeMl, 2);
            if ($leftMl >= 0 && self::canDivide([$id => $leftMl] + $totals, $volumesPerLine)) {
                return true;
            }
        }

        return false;
    }
}
