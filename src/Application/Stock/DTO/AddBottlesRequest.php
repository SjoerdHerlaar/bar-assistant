<?php

declare(strict_types=1);

namespace BarAssistant\Application\Stock\DTO;

final readonly class AddBottlesRequest
{
    public function __construct(
        public int $barId,
        public int $ingredientId,
        public float $bottleSizeMl,
        public int $count,
        public ?float $openVolumeMl = null,
        public ?string $barcode = null,
    ) {
    }
}
