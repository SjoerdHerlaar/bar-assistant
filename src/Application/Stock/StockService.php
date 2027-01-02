<?php

declare(strict_types=1);

namespace BarAssistant\Application\Stock;

use BarAssistant\Domain\Bar\BarId;
use BarAssistant\Domain\Stock\Barcode;
use BarAssistant\Domain\Stock\StockChange;
use BarAssistant\Domain\Stock\RecipeVolume;
use BarAssistant\Domain\Cocktail\CocktailId;
use BarAssistant\Domain\Stock\StockChangeId;
use BarAssistant\Domain\Stock\StockMovement;
use BarAssistant\Domain\Stock\StockSettings;
use BarAssistant\Domain\Stock\BarcodeProduct;
use BarAssistant\Domain\Stock\IngredientStock;
use BarAssistant\Domain\Common\AmountWithUnits;
use BarAssistant\Domain\Ingredient\IngredientId;
use BarAssistant\Application\Bar\InventoryService;
use BarAssistant\Domain\Stock\StockMovementSource;
use BarAssistant\Domain\Cocktail\CocktailIngredient;
use BarAssistant\Domain\Cocktail\CocktailRepository;
use BarAssistant\Domain\Stock\StockChangeRepository;
use BarAssistant\Domain\Stock\StockSettingsRepository;
use BarAssistant\Application\Common\TransactionManager;
use BarAssistant\Domain\Stock\BarcodeProductRepository;
use BarAssistant\Domain\Stock\IngredientStockRepository;
use BarAssistant\Application\Stock\DTO\AddBottlesRequest;
use BarAssistant\Application\Stock\DTO\StockChangeResult;
use BarAssistant\Application\Stock\DTO\MakeCocktailRequest;
use BarAssistant\Application\Stock\DTO\BarcodeProductResult;
use BarAssistant\Application\Stock\DTO\IngredientStockResult;
use BarAssistant\Application\Exception\EntityNotFoundException;
use BarAssistant\Application\Bar\DTO\BarInventoryStockChangeRequest;
use BarAssistant\Application\Stock\Exception\NotEnoughStockException;

final readonly class StockService
{
    public function __construct(
        private StockSettingsRepository $stockSettingsRepository,
        private IngredientStockRepository $ingredientStockRepository,
        private BarcodeProductRepository $barcodeProductRepository,
        private StockChangeRepository $stockChangeRepository,
        private InventoryService $inventoryService,
        private CocktailRepository $cocktailRepository,
        private TransactionManager $transactionManager,
        private LowStockService $lowStockService,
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
    public function addBottles(AddBottlesRequest $request): ?StockChangeResult
    {
        $barId = new BarId($request->barId);
        $ingredientId = new IngredientId($request->ingredientId);
        $settings = $this->assertTracksStock($barId);

        return $this->transactionManager->transaction(function () use ($request, $barId, $ingredientId, $settings): ?StockChangeResult {
            $isAddedToShelf = !$this->inventoryService->isInStock($barId->value, $ingredientId->value);
            $this->inventoryService->putMultipleIngredientsInStock(new BarInventoryStockChangeRequest($barId->value, [$ingredientId->value]));

            $previousBarStock = $this->ingredientStockRepository->findByBarId($barId);
            $previousStock = $this->ingredientStockRepository->find($barId, $ingredientId, $request->bottleSizeMl);
            $stock = self::withAddedBottles($previousStock ?? IngredientStock::create($ingredientId, bottleSizeMl: $request->bottleSizeMl, openVolumeMl: 0), $request);
            $this->ingredientStockRepository->save($barId, $stock);

            if ($request->barcode !== null) {
                $this->barcodeProductRepository->save($barId, BarcodeProduct::create(
                    barcode: Barcode::fromString($request->barcode),
                    ingredientId: $ingredientId,
                    bottleSizeMl: $request->bottleSizeMl,
                ));
            }

            if ($previousStock?->equals($stock)) {
                return null;
            }

            return $this->addToHistory($barId, $settings, StockMovementSource::AddBottle, [StockMovement::between($previousStock, $stock, $isAddedToShelf)], $previousBarStock);
        });
    }

    /**
     * Take the ingredients of a cocktail from the stock. Only the given ingredients are used,
     * so ingredients of the recipe without stock can be left out.
     */
    public function makeCocktail(MakeCocktailRequest $request): ?StockChangeResult
    {
        $barId = new BarId($request->barId);
        $settings = $this->assertTracksStock($barId);

        $cocktail = $this->cocktailRepository->findById(new CocktailId($request->cocktailId));
        if ($cocktail === null || !$cocktail->getBarId()->equals($barId)) {
            throw new EntityNotFoundException('Cocktail not found');
        }

        $recipe = [];
        foreach ($cocktail->getIngredients() as $recipeIngredient) {
            $recipe[$recipeIngredient->ingredientId->value] = $recipeIngredient;
        }

        return $this->transactionManager->transaction(function () use ($request, $barId, $recipe, $settings): ?StockChangeResult {
            $previousBarStock = $this->ingredientStockRepository->findByBarId($barId);
            $movements = [];
            foreach ($request->usedBottles as $usedBottle) {
                $recipeIngredient = $recipe[$usedBottle->recipeIngredientId] ?? throw new EntityNotFoundException('Ingredient is not in the recipe');
                $ingredientId = new IngredientId($usedBottle->ingredientId);
                $stock = $this->ingredientStockRepository->find($barId, $ingredientId, $usedBottle->bottleSizeMl)
                    ?? throw new EntityNotFoundException('Bottle is not in stock');

                $volumeMl = RecipeVolume::inMl(self::getAmount($recipeIngredient, $ingredientId));
                $movements = [...$movements, ...$this->useVolume($barId, $stock, ($volumeMl ?? 0) * $request->scale, $request->requiresEnoughStock)];
            }

            return $movements === []
                ? null
                : $this->addToHistory($barId, $settings, StockMovementSource::Cocktail, $movements, $previousBarStock, new CocktailId($request->cocktailId));
        });
    }

    public function findLastChange(int $barId): ?StockChangeResult
    {
        $barId = new BarId($barId);
        $this->assertTracksStock($barId);
        $change = $this->stockChangeRepository->findLast($barId);

        return $change === null ? null : StockChangeResult::fromDomain($change);
    }

    /**
     * Put the stock back to what it was before the last change. The change is removed from
     * the history, so the one before it can be undone next. Returns false when the given
     * change is not the last one, because others may have built on it.
     */
    public function undoChange(int $barId, string $changeId): bool
    {
        $barId = new BarId($barId);
        $settings = $this->assertTracksStock($barId);

        return $this->transactionManager->transaction(function () use ($barId, $changeId, $settings): bool {
            $change = $this->stockChangeRepository->findLast($barId);
            if ($change === null || !$change->id->equals(StockChangeId::createFrom($changeId))) {
                return false;
            }

            $previousBarStock = $this->ingredientStockRepository->findByBarId($barId);
            // Backwards, because one bottle can be used for several ingredients of a recipe
            foreach (array_reverse($change->movements) as $movement) {
                if ($movement->previousStock === null) {
                    $this->ingredientStockRepository->delete($barId, $movement->ingredientId, $movement->bottleSizeMl);
                } else {
                    $this->ingredientStockRepository->save($barId, $movement->previousStock);
                }
            }

            $this->stockChangeRepository->delete($barId, $change->id);
            $this->updateShoppingList($barId, $settings, $previousBarStock);

            // Without stock it would count as something there is always enough of
            foreach ($change->movements as $movement) {
                if ($movement->isAddedToShelf) {
                    $this->inventoryService->removeMultipleIngredientsFromStock(new BarInventoryStockChangeRequest($barId->value, [$movement->ingredientId->value]));
                }
            }

            return true;
        });
    }

    private static function withAddedBottles(IngredientStock $stock, AddBottlesRequest $request): IngredientStock
    {
        if ($request->openVolumeMl === null || !$request->keepsOpenBottle) {
            return $stock->addBottles($request->count, $request->openVolumeMl);
        }

        if ($request->count > 1) {
            $stock = $stock->addBottles($request->count - 1);
        }

        return $stock->addOpenBottle($request->openVolumeMl);
    }

    /**
     * Use the given bottle first, and take what it is short from other sizes of the same ingredient
     *
     * @return StockMovement[]
     */
    private function useVolume(BarId $barId, IngredientStock $chosenStock, float $volumeMl, bool $requiresEnoughStock): array
    {
        $otherSizes = array_filter(
            $this->ingredientStockRepository->findByBarId($barId),
            static fn (IngredientStock $stock): bool => $stock->ingredientId->equals($chosenStock->ingredientId) && $stock->bottleSizeMl !== $chosenStock->bottleSizeMl,
        );

        $movements = [];
        foreach ([$chosenStock, ...$otherSizes] as $stock) {
            $newStock = $stock->useVolume($volumeMl);
            if (!$newStock->equals($stock)) {
                $this->ingredientStockRepository->save($barId, $newStock);
                $movements[] = StockMovement::between($stock, $newStock);
            }

            $volumeMl = round($volumeMl - $stock->getTotalMl(), 2);
            if ($volumeMl <= 0) {
                break;
            }
        }

        // The transaction puts back what other ingredients already used
        if ($requiresEnoughStock && $volumeMl > 0) {
            throw new NotEnoughStockException('There is not enough stock');
        }

        return $movements;
    }

    /**
     * @param StockMovement[] $movements
     * @param IngredientStock[] $previousBarStock All stock of the bar before the change
     */
    private function addToHistory(BarId $barId, StockSettings $settings, StockMovementSource $source, array $movements, array $previousBarStock, ?CocktailId $cocktailId = null): StockChangeResult
    {
        $change = StockChange::create(StockChangeId::create(), $source, $movements, $cocktailId);
        $this->stockChangeRepository->add($barId, $change);

        $limit = $settings->getHistoryLimit();
        if ($limit !== null) {
            $this->stockChangeRepository->keepLatest($barId, $limit);
        }

        return StockChangeResult::fromDomain($change, $this->updateShoppingList($barId, $settings, $previousBarStock));
    }

    /**
     * @param IngredientStock[] $previousBarStock
     * @return string[]
     */
    private function updateShoppingList(BarId $barId, StockSettings $settings, array $previousBarStock): array
    {
        return $this->lowStockService->updateShoppingList($barId, $settings, $previousBarStock, $this->ingredientStockRepository->findByBarId($barId));
    }

    /**
     * A substitute can have its own amount in the recipe
     */
    private static function getAmount(CocktailIngredient $recipeIngredient, IngredientId $usedIngredientId): AmountWithUnits
    {
        foreach ($recipeIngredient->substitutes as $substitute) {
            if ($substitute->ingredientId->equals($usedIngredientId)) {
                return $substitute->amountWithUnits ?? $recipeIngredient->amountWithUnits;
            }
        }

        return $recipeIngredient->amountWithUnits;
    }

    private function assertTracksStock(BarId $barId): StockSettings
    {
        $settings = $this->stockSettingsRepository->findByBarId($barId);
        if ($settings === null || !$settings->isTrackingEnabled) {
            throw new EntityNotFoundException('This bar does not track stock');
        }

        return $settings;
    }
}
