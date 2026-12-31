<?php

declare(strict_types=1);

namespace BarAssistant\Application\Stock;

use BarAssistant\Domain\Bar\BarId;
use BarAssistant\Domain\Cocktail\CocktailId;
use BarAssistant\Domain\Ingredient\IngredientId;
use BarAssistant\Domain\Stock\StockAvailability;
use BarAssistant\Domain\Bar\BarInventoryRepository;
use BarAssistant\Domain\Bar\IngredientInventoryItem;
use BarAssistant\Domain\Stock\StockSettingsRepository;
use BarAssistant\Domain\Stock\IngredientStockRepository;
use BarAssistant\Domain\Stock\RecipeRequirementRepository;
use BarAssistant\Application\Cocktail\ShelfCocktailService;
use BarAssistant\Application\Cocktail\DTO\FindShelfCocktails;
use BarAssistant\Domain\Ingredient\ComplexIngredientResolver;

/**
 * Finds the cocktails that can be made with what is left in the bottles
 */
final readonly class CocktailAvailabilityService
{
    public function __construct(
        private ShelfCocktailService $shelfCocktailService,
        private BarInventoryRepository $barInventoryRepository,
        private ComplexIngredientResolver $complexIngredientResolver,
        private StockSettingsRepository $stockSettingsRepository,
        private IngredientStockRepository $ingredientStockRepository,
        private RecipeRequirementRepository $recipeRequirementRepository,
    ) {
    }

    /**
     * Starts from the cocktails that can be made from the bar inventory, and leaves out the ones
     * with too little stock. Without stock tracking these are the same.
     *
     * @return int[]
     */
    public function findAvailableCocktails(int $barId): array
    {
        $barId = new BarId($barId);
        $shelfIngredientIds = array_map(
            static fn (IngredientInventoryItem $item): IngredientId => $item->ingredientId,
            array_values($this->barInventoryRepository->findByBarId($barId)?->getInStockIngredients() ?? []),
        );
        $cocktailIds = $this->shelfCocktailService->findShelfCocktails(new FindShelfCocktails(
            barId: $barId->value,
            ingredientIds: array_map(static fn (IngredientId $id): int => $id->value, $shelfIngredientIds),
        ));
        if ($cocktailIds === [] || $this->stockSettingsRepository->findByBarId($barId)?->isTrackingEnabled !== true) {
            return $cocktailIds;
        }

        $availability = StockAvailability::fromStock($this->ingredientStockRepository->findByBarId($barId));
        $requirements = $this->recipeRequirementRepository->findByCocktailIds(
            array_map(static fn (int $id): CocktailId => new CocktailId($id), $cocktailIds),
            // Homemade ingredients count when their parts are on the shelf, like they do for the shelf cocktails
            [...$shelfIngredientIds, ...$this->complexIngredientResolver->findMakeableMainIngredientIds($shelfIngredientIds)],
        );

        return array_values(array_filter(
            $cocktailIds,
            static fn (int $id): bool => $availability->isEnoughFor($requirements[$id] ?? []),
        ));
    }
}
