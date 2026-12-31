<?php

declare(strict_types=1);

namespace BarAssistant\Domain\Stock;

use InvalidArgumentException;
use BarAssistant\Domain\Ingredient\IngredientId;

/**
 * How much of an ingredient the bar has in one bottle size: one open bottle and a
 * number of sealed spares. Other sizes of the same ingredient have their own stock.
 */
final readonly class IngredientStock
{
    private function __construct(
        public IngredientId $ingredientId,
        public float $bottleSizeMl,
        public float $openVolumeMl,
        public int $sealedCount,
    ) {
    }

    public static function create(IngredientId $ingredientId, float $bottleSizeMl, float $openVolumeMl, int $sealedCount = 0): self
    {
        if ($bottleSizeMl <= 0) {
            throw new InvalidArgumentException('Bottle size must be greater than 0');
        }

        if ($openVolumeMl < 0) {
            throw new InvalidArgumentException('Open volume cannot be negative');
        }

        if ($sealedCount < 0) {
            throw new InvalidArgumentException('Sealed count cannot be negative');
        }

        return new self($ingredientId, $bottleSizeMl, $openVolumeMl, $sealedCount);
    }

    public function getTotalMl(): float
    {
        return $this->openVolumeMl + $this->sealedCount * $this->bottleSizeMl;
    }

    /**
     * Take volume from the open bottle, opening sealed bottles when it runs out.
     * Using more than there is leaves the stock empty.
     */
    public function useVolume(float $volumeMl): self
    {
        if ($volumeMl < 0) {
            throw new InvalidArgumentException('Used volume cannot be negative');
        }

        // Rounding stops tiny float errors from opening a new bottle
        $openVolumeMl = round($this->openVolumeMl - $volumeMl, 2);
        $sealedCount = $this->sealedCount;

        while ($openVolumeMl < 0 && $sealedCount > 0) {
            $openVolumeMl += $this->bottleSizeMl;
            $sealedCount--;
        }

        return self::create(
            ingredientId: $this->ingredientId,
            bottleSizeMl: $this->bottleSizeMl,
            openVolumeMl: max(0.0, $openVolumeMl),
            sealedCount: $sealedCount,
        );
    }

    /**
     * Add bottles of this size. They are all full, unless an open volume is given:
     * then one of them is the open bottle, and that is what is left in it.
     */
    public function addBottles(int $count, ?float $openVolumeMl = null): self
    {
        if ($count < 1) {
            throw new InvalidArgumentException('Number of bottles must be at least 1');
        }

        $sealedCount = $this->sealedCount + $count;
        if ($openVolumeMl === null && $this->openVolumeMl > 0) {
            $openVolumeMl = $this->openVolumeMl;
        } else {
            $openVolumeMl ??= $this->bottleSizeMl;
            $sealedCount--;
        }

        return self::create(
            ingredientId: $this->ingredientId,
            bottleSizeMl: $this->bottleSizeMl,
            openVolumeMl: $openVolumeMl,
            sealedCount: $sealedCount,
        );
    }

    /**
     * Add what is left in an open bottle to the open bottle that is already there. There is only
     * one open bottle in the stock, so together they can become a full one and a new open one.
     */
    public function addOpenBottle(float $volumeMl): self
    {
        if ($volumeMl < 0 || $volumeMl > $this->bottleSizeMl) {
            throw new InvalidArgumentException('Open volume must fit in the bottle');
        }

        $openVolumeMl = round($this->openVolumeMl + $volumeMl, 2);
        $hasFullBottle = $openVolumeMl > $this->bottleSizeMl;

        return self::create(
            ingredientId: $this->ingredientId,
            bottleSizeMl: $this->bottleSizeMl,
            openVolumeMl: $hasFullBottle ? round($openVolumeMl - $this->bottleSizeMl, 2) : $openVolumeMl,
            sealedCount: $this->sealedCount + ($hasFullBottle ? 1 : 0),
        );
    }

    public function equals(self $other): bool
    {
        return $this->ingredientId->equals($other->ingredientId)
            && $this->bottleSizeMl === $other->bottleSizeMl
            && $this->openVolumeMl === $other->openVolumeMl
            && $this->sealedCount === $other->sealedCount;
    }
}
