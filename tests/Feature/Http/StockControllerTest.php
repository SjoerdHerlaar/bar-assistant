<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use Tests\TestCase;
use Kami\Cocktail\Models\Bar;
use Kami\Cocktail\Models\User;
use Kami\Cocktail\Models\Ingredient;
use Illuminate\Database\QueryException;
use Kami\Cocktail\Models\BarIngredient;
use Kami\Cocktail\Models\BarIngredientStock;
use Kami\Cocktail\Models\Enums\UserRoleEnum;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\UniqueConstraintViolationException;

class StockControllerTest extends TestCase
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
    }

    public function test_lists_stock_of_only_this_bar(): void
    {
        $gin = $this->addToInventory($this->bar);
        $this->addToInventory($this->bar);
        $this->addStock($this->bar, $gin);

        $otherBar = Bar::factory()->create();
        $this->addStock($otherBar, $this->addToInventory($otherBar));

        $this->getJson("/api/bars/{$this->bar->id}/stock")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0', [
                'ingredient_id' => $gin->id,
                'bottle_size_ml' => 700,
                'open_volume_ml' => 250.5,
                'sealed_count' => 2,
                'total_ml' => 1650.5,
            ]);
    }

    public function test_each_bottle_size_has_its_own_stock(): void
    {
        $gin = $this->addToInventory($this->bar);
        $this->addStock($this->bar, $gin, bottleSizeMl: 1000);
        $this->addStock($this->bar, $gin, bottleSizeMl: 700);

        $this->getJson("/api/bars/{$this->bar->id}/stock")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.bottle_size_ml', 700)
            ->assertJsonPath('data.0.total_ml', 1650.5)
            ->assertJsonPath('data.1.bottle_size_ml', 1000)
            ->assertJsonPath('data.1.total_ml', 2250.5);
    }

    public function test_a_bottle_size_can_only_be_stored_once(): void
    {
        $gin = $this->addToInventory($this->bar);
        $this->addStock($this->bar, $gin);

        $this->expectException(UniqueConstraintViolationException::class);

        $this->addStock($this->bar, $gin);
    }

    public function test_guest_can_see_stock(): void
    {
        $guest = User::factory()->create();
        $guest->joinBarAs($this->bar, UserRoleEnum::Guest);
        $this->actingAs($guest);

        $this->getJson("/api/bars/{$this->bar->id}/stock")->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_user_outside_the_bar_cannot_see_stock(): void
    {
        $this->actingAs(User::factory()->create());

        $this->getJson("/api/bars/{$this->bar->id}/stock")->assertForbidden();
    }

    public function test_token_without_read_ability_cannot_see_stock(): void
    {
        $this->actingAs($this->bar->createdUser, abilities: ['cocktails.read']);

        $this->getJson("/api/bars/{$this->bar->id}/stock")->assertForbidden();
    }

    public function test_not_found_when_stock_tracking_is_off(): void
    {
        $this->bar->settings = [];
        $this->bar->save();

        $this->getJson("/api/bars/{$this->bar->id}/stock")->assertNotFound();
        $this->getJson('/api/bars/404/stock')->assertNotFound();
    }

    public function test_removing_an_ingredient_from_the_inventory_deletes_only_its_stock(): void
    {
        $gin = $this->addToInventory($this->bar);
        $rum = $this->addToInventory($this->bar);
        $this->addStock($this->bar, $gin, bottleSizeMl: 700);
        $this->addStock($this->bar, $gin, bottleSizeMl: 1000);
        $this->addStock($this->bar, $rum);

        $this->postJson("/api/bars/{$this->bar->id}/inventory/ingredients/batch-delete", ['ingredients' => [$gin->id]])->assertNoContent();

        $this->assertSame([$rum->id], BarIngredientStock::pluck('ingredient_id')->all());
    }

    public function test_adding_another_ingredient_to_the_inventory_keeps_stock(): void
    {
        $gin = $this->addToInventory($this->bar);
        $this->addStock($this->bar, $gin);
        $rum = Ingredient::factory()->for($this->bar)->create();

        $this->postJson("/api/bars/{$this->bar->id}/inventory/ingredients/batch-store", ['ingredients' => [$rum->id]])->assertNoContent();

        $this->assertDatabaseCount('bar_ingredient_stock', 1);
    }

    public function test_stock_needs_an_ingredient_on_the_inventory(): void
    {
        $this->expectException(QueryException::class);

        $this->addStock($this->bar, Ingredient::factory()->for($this->bar)->create());
    }

    private function addToInventory(Bar $bar): Ingredient
    {
        $ingredient = Ingredient::factory()->for($bar)->create();
        BarIngredient::factory()->for($bar)->for($ingredient)->create();

        return $ingredient;
    }

    private function addStock(Bar $bar, Ingredient $ingredient, float $bottleSizeMl = 700): void
    {
        $stock = new BarIngredientStock();
        $stock->bar_id = $bar->id;
        $stock->ingredient_id = $ingredient->id;
        $stock->bottle_size_ml = $bottleSizeMl;
        $stock->open_volume_ml = 250.5;
        $stock->sealed_count = 2;
        $stock->save();
    }
}
