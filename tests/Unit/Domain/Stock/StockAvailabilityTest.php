<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Stock;

use PHPUnit\Framework\TestCase;
use BarAssistant\Domain\Stock\IngredientStock;
use PHPUnit\Framework\Attributes\DataProvider;
use BarAssistant\Domain\Ingredient\IngredientId;
use BarAssistant\Domain\Stock\RecipeRequirement;
use BarAssistant\Domain\Stock\StockAvailability;

final class StockAvailabilityTest extends TestCase
{
    private const int BEEFEATER = 1;
    private const int BOMBAY = 2;
    private const int LIME = 3;

    /**
     * @param array<array{int, float, float, int}> $stock Ingredient, bottle size, open volume and sealed bottles
     * @param array<array<int, ?float>> $recipe What each line needs, by ingredient
     */
    #[DataProvider('recipes')]
    public function test_enough_stock(array $stock, array $recipe, bool $isEnough): void
    {
        $availability = StockAvailability::fromStock(array_map(
            static fn (array $bottles): IngredientStock => IngredientStock::create(new IngredientId($bottles[0]), $bottles[1], $bottles[2], $bottles[3]),
            $stock,
        ));

        $this->assertSame($isEnough, $availability->isEnoughFor(array_map(static fn (array $volumes) => new RecipeRequirement($volumes), $recipe)));
    }

    /**
     * @return iterable<string, array{array<array{int, float, float, int}>, array<array<int, ?float>>, bool}>
     */
    public static function recipes(): iterable
    {
        yield 'exactly enough' => [[[self::BEEFEATER, 700, 30, 0]], [[self::BEEFEATER => 30.0]], true];
        yield 'too little' => [[[self::BEEFEATER, 700, 20, 0]], [[self::BEEFEATER => 30.0]], false];
        yield 'a sealed bottle counts' => [[[self::BEEFEATER, 700, 20, 1]], [[self::BEEFEATER => 30.0]], true];
        yield 'two sizes of the same gin' => [[[self::BEEFEATER, 700, 20, 0], [self::BEEFEATER, 1000, 10, 0]], [[self::BEEFEATER => 30.0]], true];
        yield 'two different gins are not combined' => [[[self::BEEFEATER, 700, 20, 0], [self::BOMBAY, 700, 20, 0]], [[self::BEEFEATER => 30.0, self::BOMBAY => 30.0]], false];
        yield 'one of two gins has enough' => [[[self::BEEFEATER, 700, 20, 0], [self::BOMBAY, 700, 40, 0]], [[self::BEEFEATER => 30.0, self::BOMBAY => 30.0]], true];
        yield 'a substitute with a smaller amount' => [[[self::BEEFEATER, 700, 20, 0], [self::BOMBAY, 700, 20, 0]], [[self::BEEFEATER => 30.0, self::BOMBAY => 15.0]], true];
        yield 'not tracked' => [[[self::BEEFEATER, 700, 60, 0]], [[self::BEEFEATER => 30.0], [self::LIME => 500.0]], true];
        yield 'an empty gin next to one that is not tracked' => [[[self::BEEFEATER, 700, 0, 0]], [[self::BEEFEATER => 30.0, self::BOMBAY => 30.0]], true];
        yield 'no volume in the recipe' => [[[self::LIME, 700, 1, 0]], [[self::LIME => null]], true];
        yield 'no volume in the recipe, but the bottle is empty' => [[[self::LIME, 700, 0, 0]], [[self::LIME => null]], false];
        yield 'two lines together need too much' => [[[self::BEEFEATER, 700, 50, 0]], [[self::BEEFEATER => 30.0], [self::BEEFEATER => 30.0]], false];
        yield 'two lines, each with its own gin' => [
            [[self::BEEFEATER, 700, 30, 0], [self::BOMBAY, 700, 30, 0]],
            // Taking Beefeater for the first line leaves nothing for the second one
            [[self::BEEFEATER => 30.0, self::BOMBAY => 30.0], [self::BEEFEATER => 30.0]],
            true,
        ];
        yield 'three lines, two gins' => [
            [[self::BEEFEATER, 700, 30, 0], [self::BOMBAY, 700, 30, 0]],
            array_fill(0, 3, [self::BEEFEATER => 30.0, self::BOMBAY => 30.0]),
            false,
        ];
        yield 'nothing needed' => [[], [], true];
    }
}
