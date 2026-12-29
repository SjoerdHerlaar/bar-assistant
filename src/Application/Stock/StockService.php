<?php

declare(strict_types=1);

namespace BarAssistant\Application\Stock;

use BarAssistant\Domain\Bar\BarId;
use BarAssistant\Domain\Stock\Barcode;
use BarAssistant\Domain\Stock\StockSettingsRepository;
use BarAssistant\Domain\Stock\BarcodeProductRepository;
use BarAssistant\Domain\Stock\IngredientStockRepository;
use BarAssistant\Application\Stock\DTO\BarcodeProductResult;
use BarAssistant\Application\Stock\DTO\IngredientStockResult;
use BarAssistant\Application\Exception\EntityNotFoundException;

final readonly class StockService
{
    public function __construct(
        private StockSettingsRepository $stockSettingsRepository,
        private IngredientStockRepository $ingredientStockRepository,
        private BarcodeProductRepository $barcodeProductRepository,
    ) {
    }

    /**
     * @return IngredientStockResult[]
     */
    public function getBarStock(int $barId): array
    {
        $barId = new BarId($barId);
        $this->assertTracksStock($barId);

        return array_map(IngredientStockResult::fromDomain(...), $this->ingredientStockRepository->findByBarId($barId));
    }

    public function findBarcodeProduct(int $barId, string $barcode): BarcodeProductResult
    {
        $barId = new BarId($barId);
        $this->assertTracksStock($barId);

        $product = $this->barcodeProductRepository->findByBarcode($barId, Barcode::fromString($barcode));
        if ($product === null) {
            throw new EntityNotFoundException('Barcode not found');
        }

        return BarcodeProductResult::fromDomain($product);
    }

    private function assertTracksStock(BarId $barId): void
    {
        $settings = $this->stockSettingsRepository->findByBarId($barId);
        if ($settings === null || !$settings->isTrackingEnabled) {
            throw new EntityNotFoundException('This bar does not track stock');
        }
    }
}
