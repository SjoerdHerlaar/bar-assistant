<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use Tests\TestCase;
use Kami\Cocktail\Models\Bar;
use Kami\Cocktail\Models\Cocktail;
use Kami\Cocktail\Models\Ingredient;
use Kami\Cocktail\Models\BarIngredient;
use Kami\Cocktail\Models\ComplexIngredient;
use Kami\Cocktail\Models\BarIngredientStock;
use Kami\Cocktail\Models\CocktailIngredient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kami\Cocktail\Models\CocktailIngredientSubstitute;

/**
 * The rules for the amounts are in StockAvailabilityTest
 */
class CocktailAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private Bar $bar;

    public function setUp(): void
    {
        parent::setUp();

        $membership = $this->setupBarMembership();
        $this->actingAs($membership->user);
        $this->bar = $membership->bar;
        $this->bar->settings = ['stock_tracking_enabled' => true];
        $this->bar->save();
        $this->withHeader('Bar-Assistant-Bar-Id', (string) $this->bar->id);
    }

    public function test_only_cocktails_with_enough_of_every_ingredient(): void
    {
        $gin = $this->createIngredient(stockMl: 40);
        $lime = $this->createIngredient(isOnShelf: true);
        $missing = $this->createIngredient();
        $this->createCocktail('Enough', [[$gin, 4, 'cl'], [$lime, 1, 'whole']]);
        $this->createCocktail('Too much', [[$gin, 45, 'ml'], [$lime, 1, 'whole']]);
        $this->createCocktail('Not on the shelf', [[$gin, 30, 'ml'], [$missing, 1, 'whole']]);

        $this->assertAvailable(['Enough']);
        $this->assertSame(['Enough', 'Too much'], $this->list('bar_shelf'));
    }

    public function test_a_variant_only_counts_when_the_recipe_allows_it(): void
    {
        $gin = $this->createIngredient();
        $londonDry = $this->createIngredient(parent: $gin);
        $this->createIngredient(stockMl: 40, parent: $londonDry);
        $this->createCocktail('Any gin', [[$gin, 30, 'ml']]);
        $this->createCocktail('Any gin, too much', [[$gin, 50, 'ml']]);
        $this->createCocktail('Exactly this gin', [[$gin, 30, 'ml']])->ingredients()->update(['is_specified' => true]);

        $this->assertAvailable(['Any gin']);
    }

    public function test_a_substitute_has_its_own_amount(): void
    {
        $lemon = $this->createIngredient(stockMl: 10);
        $lime = $this->createIngredient(stockMl: 20);
        foreach (['Less lime' => 20, 'More lime' => 25, 'Same amount' => null] as $name => $amount) {
            CocktailIngredientSubstitute::factory()->create([
                'cocktail_ingredient_id' => $this->createCocktail($name, [[$lemon, 30, 'ml']])->ingredients->first()->id,
                'ingredient_id' => $lime->id,
                'amount' => $amount,
                'units' => $amount === null ? null : 'ml',
            ]);
        }

        $this->assertAvailable(['Less lime']);
    }

    public function test_optional_ingredients_are_ignored(): void
    {
        $gin = $this->createIngredient(stockMl: 40);
        $empty = $this->createIngredient(stockMl: 0);
        $this->createCocktail('Optional', [[$gin, 30, 'ml'], [$empty, 30, 'ml']])->ingredients()->where('ingredient_id', $empty->id)->update(['optional' => true]);
        $this->createCocktail('Needed', [[$gin, 30, 'ml'], [$empty, 30, 'ml']]);

        $this->assertAvailable(['Optional']);
    }

    public function test_a_homemade_ingredient_counts_when_its_parts_are_on_the_shelf(): void
    {
        $syrup = $this->createIngredient();
        $sugar = $this->createIngredient(isOnShelf: true);
        ComplexIngredient::factory()->create(['main_ingredient_id' => $syrup->id, 'ingredient_id' => $sugar->id]);
        $this->createCocktail('With syrup', [[$syrup, 30, 'ml']]);

        $this->assertAvailable(['With syrup']);
    }

    public function test_is_the_same_as_the_shelf_when_stock_tracking_is_off(): void
    {
        $this->createCocktail('Empty bottle', [[$this->createIngredient(stockMl: 0), 30, 'ml']]);
        $this->assertAvailable([]);

        $this->bar->settings = ['stock_tracking_enabled' => false];
        $this->bar->save();

        $this->assertAvailable(['Empty bottle']);
    }

    public function test_an_empty_shelf_has_no_cocktails(): void
    {
        $this->createCocktail('Gin', [[$this->createIngredient(), 30, 'ml']]);

        $this->assertAvailable([]);
    }

    public function test_a_cocktail_shows_the_volume_that_making_it_takes(): void
    {
        $cocktail = $this->createCocktail('Mix', [
            [$gin = $this->createIngredient(), 3, 'cl'],
            [$this->createIngredient(), 1, 'topup'],
            [$this->createIngredient(), 5, 'leaves'],
        ]);
        $line = $cocktail->ingredients()->where('ingredient_id', $gin->id)->firstOrFail();
        foreach ([[20, 'ml'], [null, null]] as [$amount, $units]) {
            $substitute = new CocktailIngredientSubstitute();
            $substitute->cocktail_ingredient_id = $line->id;
            $substitute->ingredient_id = $this->createIngredient()->id;
            $substitute->amount = $amount;
            $substitute->units = $units;
            $substitute->save();
        }

        $ingredients = collect($this->getJson("/api/cocktails/{$cocktail->id}")->assertOk()->json('data.ingredients'));

        $this->assertEquals(['cl' => 30, 'topup' => 60, 'leaves' => null], $ingredients->pluck('volume_ml', 'units')->all());
        $this->assertEquals([20, null], array_column($ingredients->firstWhere('units', 'cl')['substitutes'], 'volume_ml'));
    }

    public function test_guests_only_see_available_cocktails_when_the_bar_wants_that(): void
    {
        $gin = $this->createIngredient(stockMl: 40);
        $this->createCocktail('Gin sour', [[$gin, 30, 'ml']]);
        $this->createCocktail('Large gin sour', [[$gin, 60, 'ml']]);
        $this->bar->is_public = true;
        $this->bar->save();

        $this->assertForGuests(['Gin sour', 'Large gin sour'], onlyAvailable: false);

        $this->putJson("/api/bars/{$this->bar->id}/party-mode/settings", ['guests_see_only_available_cocktails' => true, 'members_can_add_bottles' => false])->assertNoContent();
        $this->assertForGuests(['Gin sour'], onlyAvailable: true);

        // The list is cached, but a change in the stock is visible right away
        BarIngredientStock::where('ingredient_id', $gin->id)->update(['open_volume_ml' => 0]);
        $this->assertForGuests([], onlyAvailable: true);
        BarIngredientStock::where('ingredient_id', $gin->id)->update(['open_volume_ml' => 700]);
        $this->assertForGuests(['Gin sour', 'Large gin sour'], onlyAvailable: true);
    }

    /**
     * @param string[] $names
     */
    private function assertForGuests(array $names, bool $onlyAvailable): void
    {
        $response = $this->getJson("/api/public/bars/{$this->bar->id}/cocktails?sort=name")
            ->assertOk()
            ->assertJsonPath('meta.only_available_cocktails', $onlyAvailable)
            ->assertJsonPath('meta.total', count($names));

        $this->assertSame($names, $response->json('data.*.name'));
    }

    /**
     * @param string[] $names
     */
    private function assertAvailable(array $names): void
    {
        $this->assertSame($names, $this->list('enough_stock'));
    }

    /**
     * @return string[]
     */
    private function list(string $filter): array
    {
        return $this->getJson("/api/cocktails?filter[{$filter}]=true&sort=name")->assertOk()->json('data.*.name');
    }

    /**
     * @param ?float $stockMl Null when the ingredient has no tracked stock
     */
    private function createIngredient(?float $stockMl = null, bool $isOnShelf = false, ?Ingredient $parent = null): Ingredient
    {
        $ingredient = Ingredient::factory()->for($this->bar)->create([
            'parent_ingredient_id' => $parent?->id,
            'materialized_path' => $parent === null ? null : $parent->materialized_path . $parent->id . '/',
        ]);
        if ($isOnShelf || $stockMl !== null) {
            BarIngredient::factory()->for($this->bar)->for($ingredient)->create();
        }

        if ($stockMl !== null) {
            $stock = new BarIngredientStock();
            $stock->bar_id = $this->bar->id;
            $stock->ingredient_id = $ingredient->id;
            $stock->bottle_size_ml = 700;
            $stock->open_volume_ml = $stockMl;
            $stock->sealed_count = 0;
            $stock->save();
        }

        return $ingredient;
    }

    /**
     * @param array<array{Ingredient, float, string}> $recipe
     */
    private function createCocktail(string $name, array $recipe): Cocktail
    {
        $cocktail = Cocktail::factory()->for($this->bar)->create(['name' => $name]);
        foreach ($recipe as [$ingredient, $amount, $units]) {
            CocktailIngredient::factory()->for($cocktail)->for($ingredient)->create(['amount' => $amount, 'units' => $units, 'optional' => false, 'is_specified' => false]);
        }

        return $cocktail;
    }
}
