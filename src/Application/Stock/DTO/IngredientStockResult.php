<?php

declare(strict_types=1);

namespace BarAssistant\Application\Stock\DTO;

use BarAssistant\Domain\Stock\IngredientStock;

final readonly class IngredientStockResult
{
    public function __construct(
        public int $ingredientId,
        public float $bottleSizeMl,
        public float $openVolumeMl,
        public int $sealedCount,
        public float $totalMl,
    ) {
    }

    public static function fromDomain(IngredientStock $stock): self
    {
        return new self(
            ingredientId: $stock->ingredientId->value,
            bottleSizeMl: $stock->bottleSizeMl,
            openVolumeMl: $stock->openVolumeMl,
            sealedCount: $stock->sealedCount,
            totalMl: $stock->getTotalMl(),
        );
    }
}
