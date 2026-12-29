<?php

declare(strict_types=1);

namespace Kami\Cocktail\Infrastructure;

use BarAssistant\Domain\Bar\BarId;
use Kami\Cocktail\Models\BarIngredientStock;
use BarAssistant\Domain\Stock\IngredientStock;
use BarAssistant\Domain\Ingredient\IngredientId;
use BarAssistant\Domain\Stock\IngredientStockRepository;

final class EloquentIngredientStockRepository implements IngredientStockRepository
{
    public function findByBarId(BarId $barId): array
    {
        return BarIngredientStock::where('bar_id', $barId->value)
            ->orderBy('ingredient_id')
            ->orderBy('bottle_size_ml')
            ->get()
            ->map(static fn (BarIngredientStock $model): IngredientStock => IngredientStock::create(
                ingredientId: new IngredientId($model->ingredient_id),
                bottleSizeMl: (float) $model->bottle_size_ml,
                openVolumeMl: (float) $model->open_volume_ml,
                sealedCount: $model->sealed_count,
            ))
            ->all();
    }
}
