<?php

declare(strict_types=1);

namespace BarAssistant\Application\Stock;

use BarAssistant\Domain\Bar\BarId;
use BarAssistant\Domain\Stock\StockSettingsRepository;
use BarAssistant\Domain\Stock\IngredientStockRepository;
use BarAssistant\Application\Stock\DTO\IngredientStockResult;
use BarAssistant\Application\Exception\EntityNotFoundException;

final readonly class StockService
{
    public function __construct(
        private StockSettingsRepository $stockSettingsRepository,
        private IngredientStockRepository $ingredientStockRepository,
    ) {
    }

    /**
     * @return IngredientStockResult[]
     */
    public function getBarStock(int $barId): array
    {
        $barId = new BarId($barId);
        $settings = $this->stockSettingsRepository->findByBarId($barId);
        if ($settings === null || !$settings->isTrackingEnabled) {
            throw new EntityNotFoundException('This bar does not track stock');
        }

        return array_map(IngredientStockResult::fromDomain(...), $this->ingredientStockRepository->findByBarId($barId));
    }
}
