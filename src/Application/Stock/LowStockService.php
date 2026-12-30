<?php

declare(strict_types=1);

namespace BarAssistant\Application\Stock;

use BarAssistant\Domain\Bar\BarId;
use BarAssistant\Domain\Bar\BarRepository;
use BarAssistant\Domain\Stock\StockSettings;
use BarAssistant\Domain\Bar\MemberRepository;
use BarAssistant\Domain\Ingredient\Ingredient;
use BarAssistant\Domain\Stock\IngredientStock;
use BarAssistant\Domain\Ingredient\IngredientId;
use BarAssistant\Domain\Ingredient\IngredientRepository;

/**
 * Keeps the shopping list of the bar owner up to date with ingredients that run low
 */
final readonly class LowStockService
{
    public function __construct(
        private BarRepository $barRepository,
        private MemberRepository $memberRepository,
        private IngredientRepository $ingredientRepository,
    ) {
    }

    /**
     * Only looks at ingredients that crossed the threshold, so an ingredient that was
     * taken off the list by hand is not put back by the next cocktail.
     *
     * @param IngredientStock[] $previousStock All stock of the bar before the change
     * @param IngredientStock[] $newStock All stock of the bar after the change
     * @return string[] Names of the ingredients that were put on the shopping list
     */
    public function updateShoppingList(BarId $barId, StockSettings $settings, array $previousStock, array $newStock): array
    {
        if ($settings->lowStockThreshold === null) {
            return [];
        }

        $previouslyLow = $settings->lowStockThreshold->findLowIngredients($previousStock);
        $nowLow = $settings->lowStockThreshold->findLowIngredients($newStock);
        $becameLow = $this->findAlcoholic($barId, array_diff_key($nowLow, $previouslyLow));
        $noLongerLow = $this->findAlcoholic($barId, array_diff_key($previouslyLow, $nowLow));
        if ($becameLow === [] && $noLongerLow === []) {
            return [];
        }

        $ownerId = $this->barRepository->findById($barId)?->getAuthors()->getCreatedBy();
        $owner = $ownerId === null ? null : $this->memberRepository->findUserInBar($ownerId, $barId);
        if ($owner === null) {
            return [];
        }

        $added = [];
        foreach ($becameLow as $ingredient) {
            // Adding it again would overwrite the quantity
            if (!$owner->isIngredientOnShoppingList(self::getId($ingredient))) {
                $owner->addIngredientToShoppingList(self::getId($ingredient), 1);
                $added[] = $ingredient->getName()->toString();
            }
        }

        foreach ($noLongerLow as $ingredient) {
            $owner->removeIngredientFromShoppingList(self::getId($ingredient));
        }

        $this->memberRepository->save($owner);

        return $added;
    }

    /**
     * @param array<int, IngredientId> $ingredientIds
     * @return Ingredient[]
     */
    private function findAlcoholic(BarId $barId, array $ingredientIds): array
    {
        if ($ingredientIds === []) {
            return [];
        }

        return array_filter(
            $this->ingredientRepository->findMany($barId, array_values($ingredientIds)),
            static fn (Ingredient $ingredient): bool => $ingredient->getStrength()->toFloat() > 0,
        );
    }

    private static function getId(Ingredient $ingredient): IngredientId
    {
        return $ingredient->getId() ?? throw new \LogicException('A saved ingredient has an id');
    }
}
