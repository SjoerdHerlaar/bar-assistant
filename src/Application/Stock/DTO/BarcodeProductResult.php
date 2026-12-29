<?php

declare(strict_types=1);

namespace BarAssistant\Application\Stock\DTO;

use BarAssistant\Domain\Stock\BarcodeProduct;

final readonly class BarcodeProductResult
{
    public function __construct(
        public string $barcode,
        public int $ingredientId,
        public float $bottleSizeMl,
    ) {
    }

    public static function fromDomain(BarcodeProduct $product): self
    {
        return new self(
            barcode: $product->barcode->toString(),
            ingredientId: $product->ingredientId->value,
            bottleSizeMl: $product->bottleSizeMl,
        );
    }
}
