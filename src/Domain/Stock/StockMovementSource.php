<?php

declare(strict_types=1);

namespace BarAssistant\Domain\Stock;

enum StockMovementSource: string
{
    case AddBottle = 'add_bottle';
    case Cocktail = 'cocktail';
}
