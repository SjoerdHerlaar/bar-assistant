<?php

declare(strict_types=1);

namespace Kami\Cocktail\Infrastructure;

use RuntimeException;
use BarAssistant\Domain\Bar\BarId;
use Kami\Cocktail\Models\Bar as ModelBar;
use BarAssistant\Domain\Stock\StockSettings;
use BarAssistant\Domain\Stock\LowStockThreshold;
use BarAssistant\Domain\Stock\StockSettingsRepository;

/**
 * Stores stock settings next to the other bar settings. Does not go through
 * BarRepository, because saving a bar there also generates a new invite code.
 */
final class EloquentStockSettingsRepository implements StockSettingsRepository
{
    private const string TRACKING_ENABLED_KEY = 'stock_tracking_enabled';
    private const string KEEP_FULL_HISTORY_KEY = 'keep_full_stock_history';
    private const string LOW_STOCK_THRESHOLD_KEY = 'low_stock_threshold_ml';

    public function findByBarId(BarId $barId): ?StockSettings
    {
        $model = ModelBar::find($barId->value);
        if ($model === null) {
            return null;
        }

        $settings = $model->settings ?? [];
        $lowStockThresholdMl = $settings[self::LOW_STOCK_THRESHOLD_KEY] ?? null;

        return StockSettings::create(
            isTrackingEnabled: (bool) ($settings[self::TRACKING_ENABLED_KEY] ?? false),
            keepsFullHistory: (bool) ($settings[self::KEEP_FULL_HISTORY_KEY] ?? false),
            lowStockThreshold: is_numeric($lowStockThresholdMl) ? LowStockThreshold::fromMl((float) $lowStockThresholdMl) : null,
        );
    }

    public function save(BarId $barId, StockSettings $settings): void
    {
        $model = ModelBar::find($barId->value);
        if ($model === null) {
            throw new RuntimeException('Cannot save stock settings for non-existent bar.');
        }

        $model->settings = [
            ...($model->settings ?? []),
            self::TRACKING_ENABLED_KEY => $settings->isTrackingEnabled,
            self::KEEP_FULL_HISTORY_KEY => $settings->keepsFullHistory,
            self::LOW_STOCK_THRESHOLD_KEY => $settings->lowStockThreshold?->volumeMl,
        ];
        $model->save();
    }
}
