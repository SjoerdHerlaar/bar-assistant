<?php

declare(strict_types=1);

namespace BarAssistant\Application\Stock\DTO;

final readonly class MakeCocktailRequest
{
    /**
     * @param UsedBottle[] $usedBottles
     * @param bool $requiresEnoughStock Change nothing when there is too little, instead of leaving the stock empty
     */
    public function __construct(
        public int $barId,
        public int $cocktailId,
        public array $usedBottles,
        public float $scale = 1.0,
        public bool $requiresEnoughStock = false,
    ) {
    }
}
