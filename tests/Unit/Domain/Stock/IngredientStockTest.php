<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Stock;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use BarAssistant\Domain\Stock\IngredientStock;
use PHPUnit\Framework\Attributes\DataProvider;
use BarAssistant\Domain\Ingredient\IngredientId;

final class IngredientStockTest extends TestCase
{
    public function test_total_is_open_volume_plus_sealed_bottles(): void
    {
        $this->assertSame(1650.0, self::stock(open: 250, sealed: 2)->getTotalMl());
    }

    #[DataProvider('usedVolumes')]
    public function test_use_volume(IngredientStock $stock, float $used, float $expectedOpen, int $expectedSealed): void
    {
        $result = $stock->useVolume($used);

        $this->assertSame($expectedOpen, $result->openVolumeMl);
        $this->assertSame($expectedSealed, $result->sealedCount);
    }

    /**
     * @return array<string, array{IngredientStock, float, float, int}>
     */
    public static function usedVolumes(): array
    {
        return [
            'enough in the open bottle' => [self::stock(open: 250, sealed: 1), 60, 190.0, 1],
            'exactly empties the open bottle' => [self::stock(open: 60, sealed: 1), 60, 0.0, 1],
            'opens the next bottle' => [self::stock(open: 20, sealed: 2), 60, 660.0, 1],
            'opens several bottles' => [self::stock(open: 0, sealed: 3), 1500, 600.0, 0],
            'more than there is' => [self::stock(open: 20, sealed: 0), 60, 0.0, 0],
            'more than all bottles together' => [self::stock(open: 20, sealed: 1), 1000, 0.0, 0],
            'nothing' => [self::stock(open: 250, sealed: 1), 0, 250.0, 1],
        ];
    }

    public function test_float_errors_do_not_open_a_new_bottle(): void
    {
        $stock = self::stock(open: 0.3, sealed: 1)->useVolume(0.1)->useVolume(0.1)->useVolume(0.1);

        $this->assertSame(0.0, $stock->openVolumeMl);
        $this->assertSame(1, $stock->sealedCount);
    }

    public function test_use_volume_does_not_change_the_original(): void
    {
        $stock = self::stock(open: 250, sealed: 1);
        $stock->useVolume(60);

        $this->assertTrue($stock->equals(self::stock(open: 250, sealed: 1)));
    }

    public function test_used_volume_cannot_be_negative(): void
    {
        $this->expectException(InvalidArgumentException::class);

        self::stock(open: 250, sealed: 1)->useVolume(-1);
    }

    #[DataProvider('addedBottles')]
    public function test_add_bottles(IngredientStock $stock, int $count, ?float $openVolume, float $expectedOpen, int $expectedSealed): void
    {
        $result = $stock->addBottles($count, $openVolume);

        $this->assertSame($expectedOpen, $result->openVolumeMl);
        $this->assertSame($expectedSealed, $result->sealedCount);
    }

    /**
     * @return array<string, array{IngredientStock, int, float|null, float, int}>
     */
    public static function addedBottles(): array
    {
        return [
            'first bottle becomes the open one' => [self::stock(open: 0, sealed: 0), 1, null, 700.0, 0],
            'first three bottles' => [self::stock(open: 0, sealed: 0), 3, null, 700.0, 2],
            'stays sealed next to an open bottle' => [self::stock(open: 250, sealed: 1), 2, null, 250.0, 3],
            'one opened bottle' => [self::stock(open: 0, sealed: 0), 1, 300, 300.0, 0],
            'one opened and two sealed bottles' => [self::stock(open: 0, sealed: 0), 3, 300, 300.0, 2],
            'corrects the level of the open bottle' => [self::stock(open: 250, sealed: 1), 1, 180, 180.0, 1],
            'corrects the level to empty' => [self::stock(open: 250, sealed: 1), 1, 0, 0.0, 1],
        ];
    }

    public function test_at_least_one_bottle_is_added(): void
    {
        $this->expectException(InvalidArgumentException::class);

        self::stock(open: 250, sealed: 1)->addBottles(0);
    }

    #[DataProvider('openBottles')]
    public function test_add_open_bottle(IngredientStock $stock, float $volume, float $expectedOpen, int $expectedSealed): void
    {
        $result = $stock->addOpenBottle($volume);

        $this->assertSame($expectedOpen, $result->openVolumeMl);
        $this->assertSame($expectedSealed, $result->sealedCount);
        $this->assertSame($stock->getTotalMl() + $volume, $result->getTotalMl());
    }

    /**
     * @return array<string, array{IngredientStock, float, float, int}>
     */
    public static function openBottles(): array
    {
        return [
            'first bottle' => [self::stock(open: 0, sealed: 0), 350, 350.0, 0],
            'two halves are one full bottle' => [self::stock(open: 350, sealed: 0), 350, 700.0, 0],
            'more than one full bottle' => [self::stock(open: 500, sealed: 1), 350, 150.0, 2],
        ];
    }

    public function test_an_open_bottle_cannot_have_more_than_its_size(): void
    {
        $this->expectException(InvalidArgumentException::class);

        self::stock(open: 0, sealed: 0)->addOpenBottle(701);
    }

    #[DataProvider('invalidValues')]
    public function test_invalid_values_are_rejected(float $bottleSize, float $open, int $sealed): void
    {
        $this->expectException(InvalidArgumentException::class);

        IngredientStock::create(new IngredientId(1), $bottleSize, $open, $sealed);
    }

    /**
     * @return array<string, array{float, float, int}>
     */
    public static function invalidValues(): array
    {
        return [
            'no bottle size' => [0, 100, 0],
            'negative open volume' => [700, -1, 0],
            'negative sealed count' => [700, 100, -1],
        ];
    }

    private static function stock(float $open, int $sealed): IngredientStock
    {
        return IngredientStock::create(new IngredientId(1), bottleSizeMl: 700, openVolumeMl: $open, sealedCount: $sealed);
    }
}
