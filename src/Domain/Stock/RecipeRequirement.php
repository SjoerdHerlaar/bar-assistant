<?php

declare(strict_types=1);

namespace BarAssistant\Domain\Stock;

/**
 * What one line of a recipe needs, for each ingredient on the shelf that can be used for it:
 * the ingredient itself, a variant or a substitute. A substitute can need another amount.
 */
final readonly class RecipeRequirement
{
    /**
     * @param array<int, ?float> $volumes In ml, by ingredient id. Null when the units say nothing about the volume, like "leaves".
     */
    public function __construct(public array $volumes)
    {
    }
}
