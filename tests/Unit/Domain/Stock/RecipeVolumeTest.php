<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Stock;

use PHPUnit\Framework\TestCase;
use BarAssistant\Domain\Common\Unit;
use BarAssistant\Domain\Stock\RecipeVolume;
use PHPUnit\Framework\Attributes\DataProvider;
use BarAssistant\Domain\Common\AmountWithUnits;

final class RecipeVolumeTest extends TestCase
{
    #[DataProvider('amounts')]
    public function test_in_ml(float $amount, string $units, ?float $amountMax, ?float $expected): void
    {
        $this->assertSame($expected, RecipeVolume::inMl(AmountWithUnits::from($amount, Unit::from($units), $amountMax)));
    }

    /**
     * @return array<string, array{float, string, ?float, ?float}>
     */
    public static function amounts(): array
    {
        return [
            'ml' => [45, 'ml', null, 45.0],
            'cl' => [4.5, 'cl', null, 45.0],
            'oz' => [1.5, 'oz', null, 45.0],
            'dashes' => [2, 'dashes', null, 0.625],
            'barspoon' => [1, 'barspoon', null, 5.0],
            'lower amount of a range' => [20, 'ml', 30, 20.0],
            'top up' => [1, 'to top', null, 60.0],
            'no volume' => [8, 'leaves', null, null],
            'negative amount' => [-10, 'ml', null, 0.0],
        ];
    }
}
