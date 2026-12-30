<?php

declare(strict_types=1);

namespace Kami\Cocktail\Infrastructure;

use BarAssistant\Domain\Bar\BarId;
use BarAssistant\Domain\Stock\Barcode;
use BarAssistant\Domain\Stock\BarcodeProduct;
use BarAssistant\Domain\Ingredient\IngredientId;
use BarAssistant\Domain\Stock\BarcodeProductRepository;
use Kami\Cocktail\Models\BarcodeProduct as ModelBarcodeProduct;

final class EloquentBarcodeProductRepository implements BarcodeProductRepository
{
    public function findByBarcode(BarId $barId, Barcode $barcode): ?BarcodeProduct
    {
        $model = self::findModel($barId, $barcode);
        if ($model === null) {
            return null;
        }

        return BarcodeProduct::create(
            barcode: $barcode,
            ingredientId: new IngredientId($model->ingredient_id),
            bottleSizeMl: (float) $model->bottle_size_ml,
        );
    }

    public function save(BarId $barId, BarcodeProduct $product): void
    {
        $model = self::findModel($barId, $product->barcode) ?? new ModelBarcodeProduct();
        $model->bar_id = $barId->value;
        $model->ingredient_id = $product->ingredientId->value;
        $model->barcode = $product->barcode->toString();
        $model->bottle_size_ml = $product->bottleSizeMl;
        $model->save();
    }

    private static function findModel(BarId $barId, Barcode $barcode): ?ModelBarcodeProduct
    {
        return ModelBarcodeProduct::where('bar_id', $barId->value)
            ->where('barcode', $barcode->toString())
            ->first();
    }
}
