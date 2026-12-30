<?php

declare(strict_types=1);

namespace BarAssistant\Domain\Stock;

use InvalidArgumentException;
use BarAssistant\Domain\Cocktail\CocktailId;

/**
 * Stock movements that were made together and are undone together,
 * like all ingredients of one cocktail
 */
final readonly class StockChange
{
    /**
     * @param StockMovement[] $movements In the order they were made
     */
    private function __construct(
        public StockChangeId $id,
        public StockMovementSource $source,
        public array $movements,
        public ?CocktailId $cocktailId,
    ) {
    }

    /**
     * @param StockMovement[] $movements In the order they were made
     */
    public static function create(StockChangeId $id, StockMovementSource $source, array $movements, ?CocktailId $cocktailId = null): self
    {
        if ($movements === []) {
            throw new InvalidArgumentException('A stock change needs at least one movement');
        }

        return new self($id, $source, $movements, $cocktailId);
    }
}
