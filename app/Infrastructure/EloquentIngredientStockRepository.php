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
            ->map(self::map(...))
            ->all();
    }

    public function find(BarId $barId, IngredientId $ingredientId, float $bottleSizeMl): ?IngredientStock
    {
        $model = self::findModel($barId, $ingredientId, $bottleSizeMl);

        return $model === null ? null : self::map($model);
    }

    public function save(BarId $barId, IngredientStock $stock): void
    {
        $model = self::findModel($barId, $stock->ingredientId, $stock->bottleSizeMl) ?? new BarIngredientStock();
        $model->bar_id = $barId->value;
        $model->ingredient_id = $stock->ingredientId->value;
        $model->bottle_size_ml = $stock->bottleSizeMl;
        $model->open_volume_ml = $stock->openVolumeMl;
        $model->sealed_count = $stock->sealedCount;
        $model->save();
    }

    public function delete(BarId $barId, IngredientId $ingredientId, float $bottleSizeMl): void
    {
        self::findModel($barId, $ingredientId, $bottleSizeMl)?->delete();
    }

    private static function findModel(BarId $barId, IngredientId $ingredientId, float $bottleSizeMl): ?BarIngredientStock
    {
        return BarIngredientStock::where('bar_id', $barId->value)
            ->where('ingredient_id', $ingredientId->value)
            ->where('bottle_size_ml', $bottleSizeMl)
            ->first();
    }

    private static function map(BarIngredientStock $model): IngredientStock
    {
        return IngredientStock::create(
            ingredientId: new IngredientId($model->ingredient_id),
            bottleSizeMl: (float) $model->bottle_size_ml,
            openVolumeMl: (float) $model->open_volume_ml,
            sealedCount: $model->sealed_count,
        );
    }
}
