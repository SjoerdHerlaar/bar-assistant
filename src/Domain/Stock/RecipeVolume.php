<?php

declare(strict_types=1);

namespace BarAssistant\Domain\Stock;

use BarAssistant\Domain\Common\Unit;
use BarAssistant\Domain\Common\AmountWithUnits;

final class RecipeVolume
{
    /**
     * Volume to take from the stock for a recipe amount. A range counts as its lower amount.
     * Returns null when the units say nothing about the volume, like "leaves".
     */
    public static function inMl(AmountWithUnits $amount): ?float
    {
        if ($amount->units->isTopup()) {
            return Unit::TOPUP_VOLUME_ML;
        }

        if ($amount->units->getAsEnum() === null) {
            return null;
        }

        return max(0.0, $amount->convertTo(Unit::from('ml'))->amountMin);
    }
}
