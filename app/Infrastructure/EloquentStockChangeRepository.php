<?php

declare(strict_types=1);

namespace Kami\Cocktail\Infrastructure;

use BarAssistant\Domain\Bar\BarId;
use BarAssistant\Domain\Stock\StockChange;
use BarAssistant\Domain\Cocktail\CocktailId;
use BarAssistant\Domain\Stock\StockChangeId;
use BarAssistant\Domain\Stock\StockMovement;
use BarAssistant\Domain\Stock\IngredientStock;
use BarAssistant\Domain\Ingredient\IngredientId;
use BarAssistant\Domain\Stock\StockMovementSource;
use BarAssistant\Domain\Stock\StockChangeRepository;
use Kami\Cocktail\Models\StockMovement as ModelStockMovement;

final class EloquentStockChangeRepository implements StockChangeRepository
{
    public function findLast(BarId $barId): ?StockChange
    {
        $last = ModelStockMovement::where('bar_id', $barId->value)->orderByDesc('id')->first();
        if ($last === null) {
            return null;
        }

        return StockChange::create(
            id: StockChangeId::createFrom($last->change_id),
            source: StockMovementSource::from($last->source),
            movements: ModelStockMovement::where('bar_id', $barId->value)
                ->where('change_id', $last->change_id)
                ->orderBy('id')
                ->get()
                ->map(self::mapMovement(...))
                ->all(),
            cocktailId: $last->cocktail_id === null ? null : new CocktailId($last->cocktail_id),
        );
    }

    public function add(BarId $barId, StockChange $change): void
    {
        foreach ($change->movements as $movement) {
            $model = new ModelStockMovement();
            $model->change_id = $change->id->value;
            $model->bar_id = $barId->value;
            $model->ingredient_id = $movement->ingredientId->value;
            $model->bottle_size_ml = $movement->bottleSizeMl;
            $model->change_ml = $movement->changeMl;
            $model->previous_open_volume_ml = $movement->previousStock?->openVolumeMl;
            $model->previous_sealed_count = $movement->previousStock?->sealedCount;
            $model->added_to_shelf = $movement->isAddedToShelf;
            $model->source = $change->source->value;
            $model->cocktail_id = $change->cocktailId?->value;
            $model->save();
        }
    }

    public function delete(BarId $barId, StockChangeId $id): void
    {
        ModelStockMovement::where('bar_id', $barId->value)->where('change_id', $id->value)->delete();
    }

    public function keepLatest(BarId $barId, int $count): void
    {
        $latest = ModelStockMovement::where('bar_id', $barId->value)
            ->groupBy('change_id')
            ->orderByRaw('MAX(id) DESC')
            ->limit($count)
            ->pluck('change_id');

        ModelStockMovement::where('bar_id', $barId->value)->whereNotIn('change_id', $latest)->delete();
    }

    private static function mapMovement(ModelStockMovement $model): StockMovement
    {
        $ingredientId = new IngredientId($model->ingredient_id);
        $bottleSizeMl = (float) $model->bottle_size_ml;

        return StockMovement::create(
            ingredientId: $ingredientId,
            bottleSizeMl: $bottleSizeMl,
            changeMl: (float) $model->change_ml,
            previousStock: $model->previous_open_volume_ml === null ? null : IngredientStock::create(
                ingredientId: $ingredientId,
                bottleSizeMl: $bottleSizeMl,
                openVolumeMl: (float) $model->previous_open_volume_ml,
                sealedCount: (int) $model->previous_sealed_count,
            ),
            isAddedToShelf: (bool) $model->added_to_shelf,
        );
    }
}
