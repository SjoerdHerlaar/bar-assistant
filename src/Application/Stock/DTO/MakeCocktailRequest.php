<?php

declare(strict_types=1);

namespace BarAssistant\Application\Stock\DTO;

final readonly class MakeCocktailRequest
{
    /**
     * @param UsedBottle[] $usedBottles
     */
    public function __construct(
        public int $barId,
        public int $cocktailId,
        public array $usedBottles,
        public float $scale = 1.0,
    ) {
    }
}
