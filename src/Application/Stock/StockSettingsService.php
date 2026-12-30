<?php

declare(strict_types=1);

namespace BarAssistant\Application\Stock;

use BarAssistant\Domain\Bar\BarId;
use BarAssistant\Domain\Stock\StockSettings;
use BarAssistant\Domain\Stock\StockSettingsRepository;
use BarAssistant\Application\Exception\EntityNotFoundException;
use BarAssistant\Application\Stock\DTO\UpdateStockSettingsRequest;

final readonly class StockSettingsService
{
    public function __construct(
        private StockSettingsRepository $stockSettingsRepository,
    ) {
    }

    public function updateSettings(UpdateStockSettingsRequest $request): void
    {
        $barId = new BarId($request->barId);
        $currentSettings = $this->stockSettingsRepository->findByBarId($barId);
        if ($currentSettings === null) {
            throw new EntityNotFoundException('Bar not found');
        }

        $newSettings = StockSettings::create(
            isTrackingEnabled: $request->isTrackingEnabled,
            keepsFullHistory: $request->keepsFullHistory ?? $currentSettings->keepsFullHistory,
        );
        if ($newSettings->equals($currentSettings)) {
            return;
        }

        $this->stockSettingsRepository->save($barId, $newSettings);
    }
}
