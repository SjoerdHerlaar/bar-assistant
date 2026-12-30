<?php

declare(strict_types=1);

namespace BarAssistant\Domain\Stock;

use InvalidArgumentException;
use BarAssistant\Domain\Ingredient\IngredientId;

/**
 * Tells which ingredient and bottle size a barcode belongs to
 */
final readonly class BarcodeProduct
{
    private function __construct(
        public Barcode $barcode,
        public IngredientId $ingredientId,
        public float $bottleSizeMl,
    ) {
    }

    public static function create(Barcode $barcode, IngredientId $ingredientId, float $bottleSizeMl): self
    {
        if ($bottleSizeMl <= 0) {
            throw new InvalidArgumentException('Bottle size must be greater than 0');
        }

        return new self($barcode, $ingredientId, $bottleSizeMl);
    }
}
