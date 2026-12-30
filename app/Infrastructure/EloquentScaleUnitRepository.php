<?php

declare(strict_types=1);

namespace Kami\Cocktail\Infrastructure;

use BarAssistant\Domain\Bar\BarId;
use BarAssistant\Domain\Stock\Barcode;
use BarAssistant\Domain\Stock\ScaleUnit;
use BarAssistant\Domain\Stock\ScaleReading;
use BarAssistant\Domain\Stock\ScaleUnitRepository;
use Kami\Cocktail\Models\ScaleUnit as ModelScaleUnit;

final class EloquentScaleUnitRepository implements ScaleUnitRepository
{
    public function findByBarId(BarId $barId): ?ScaleUnit
    {
        $model = ModelScaleUnit::where('bar_id', $barId->value)->first();
        if ($model === null) {
            return null;
        }

        return ScaleUnit::create(
            lastSeenAt: $model->last_seen_at,
            lastReading: $model->last_reading_at === null ? null : ScaleReading::create(
                barcode: Barcode::fromString($model->last_barcode),
                weightG: (float) $model->last_weight_g,
                receivedAt: $model->last_reading_at,
            ),
        );
    }

    public function save(BarId $barId, ScaleUnit $scaleUnit): void
    {
        $model = ModelScaleUnit::where('bar_id', $barId->value)->first() ?? new ModelScaleUnit();
        $model->bar_id = $barId->value;
        $model->last_seen_at = $scaleUnit->lastSeenAt;
        $model->last_barcode = $scaleUnit->lastReading?->barcode->toString();
        $model->last_weight_g = $scaleUnit->lastReading?->weightG;
        $model->last_reading_at = $scaleUnit->lastReading?->receivedAt;
        $model->save();
    }
}
