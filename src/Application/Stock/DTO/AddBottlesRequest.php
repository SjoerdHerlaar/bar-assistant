<?php

declare(strict_types=1);

namespace BarAssistant\Application\Stock\DTO;

final readonly class AddBottlesRequest
{
    /**
     * @param ?float $openVolumeMl What is left in the open bottle, null when all bottles are full
     * @param bool $keepsOpenBottle Add the open volume to the open bottle in the stock, instead of replacing it
     */
    public function __construct(
        public int $barId,
        public int $ingredientId,
        public float $bottleSizeMl,
        public int $count,
        public ?float $openVolumeMl = null,
        public ?string $barcode = null,
        public bool $keepsOpenBottle = false,
    ) {
    }
}
