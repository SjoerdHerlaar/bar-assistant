<?php

declare(strict_types=1);

namespace BarAssistant\Application\Stock;

use BarAssistant\Domain\Bar\BarId;
use BarAssistant\Domain\Stock\Barcode;
use BarAssistant\Domain\Stock\BarcodeProduct;
use BarAssistant\Domain\Stock\IngredientStock;
use BarAssistant\Domain\Ingredient\IngredientId;
use BarAssistant\Application\Bar\InventoryService;
use BarAssistant\Domain\Stock\StockSettingsRepository;
use BarAssistant\Application\Common\TransactionManager;
use BarAssistant\Domain\Stock\BarcodeProductRepository;
use BarAssistant\Domain\Stock\IngredientStockRepository;
use BarAssistant\Application\Stock\DTO\AddBottlesRequest;
use BarAssistant\Application\Stock\DTO\BarcodeProductResult;
use BarAssistant\Application\Stock\DTO\IngredientStockResult;
use BarAssistant\Application\Exception\EntityNotFoundException;
use BarAssistant\Application\Bar\DTO\BarInventoryStockChangeRequest;

final readonly class StockService
{
    public function __construct(
        private StockSettingsRepository $stockSettingsRepository,
        private IngredientStockRepository $ingredientStockRepository,
        private BarcodeProductRepository $barcodeProductRepository,
        private InventoryService $inventoryService,
        private TransactionManager $transactionManager,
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

    /**
     * Also puts the ingredient on the bar inventory, and remembers the barcode if there is one
     */
    public function addBottles(AddBottlesRequest $request): void
    {
        $barId = new BarId($request->barId);
        $ingredientId = new IngredientId($request->ingredientId);
        $this->assertTracksStock($barId);

        $this->transactionManager->transaction(function () use ($request, $barId, $ingredientId): void {
            $this->inventoryService->putMultipleIngredientsInStock(new BarInventoryStockChangeRequest($barId->value, [$ingredientId->value]));

            $stock = $this->ingredientStockRepository->find($barId, $ingredientId, $request->bottleSizeMl)
                ?? IngredientStock::create($ingredientId, bottleSizeMl: $request->bottleSizeMl, openVolumeMl: 0);
            $this->ingredientStockRepository->save($barId, $stock->addBottles($request->count, $request->openVolumeMl));

            if ($request->barcode !== null) {
                $this->barcodeProductRepository->save($barId, BarcodeProduct::create(
                    barcode: Barcode::fromString($request->barcode),
                    ingredientId: $ingredientId,
                    bottleSizeMl: $request->bottleSizeMl,
                ));
            }
        });
    }

    private function assertTracksStock(BarId $barId): void
    {
        $settings = $this->stockSettingsRepository->findByBarId($barId);
        if ($settings === null || !$settings->isTrackingEnabled) {
            throw new EntityNotFoundException('This bar does not track stock');
        }
    }
}
