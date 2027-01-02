<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use Tests\TestCase;
use RuntimeException;
use Kami\Cocktail\Models\Bar;
use Kami\Cocktail\Models\User;
use Kami\Cocktail\Models\Cocktail;
use Illuminate\Testing\TestResponse;
use Kami\Cocktail\Models\Ingredient;
use Illuminate\Database\QueryException;
use Kami\Cocktail\Models\BarIngredient;
use Kami\Cocktail\Models\BarMembership;
use Kami\Cocktail\Models\StockMovement;
use Kami\Cocktail\Models\UserShoppingList;
use Kami\Cocktail\Models\BarIngredientStock;
use Kami\Cocktail\Models\CocktailIngredient;
use Kami\Cocktail\Models\Enums\UserRoleEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kami\Cocktail\Models\CocktailIngredientSubstitute;
use BarAssistant\Domain\Stock\BarcodeProductRepository;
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

    public function test_add_bottles_puts_the_ingredient_on_the_inventory_and_saves_the_barcode(): void
    {
        $gin = Ingredient::factory()->for($this->bar)->create();

        $this->postJson("/api/bars/{$this->bar->id}/stock/bottles", [
            'ingredient_id' => $gin->id,
            'bottle_size_ml' => 700,
            'count' => 3,
            'open_volume_ml' => 300.5,
            'barcode' => '4 006381 333931',
        ])->assertOk();

        $this->assertDatabaseHas('bar_ingredients', ['bar_id' => $this->bar->id, 'ingredient_id' => $gin->id]);
        $this->assertDatabaseHas('bar_ingredient_stock', [
            'bar_id' => $this->bar->id,
            'ingredient_id' => $gin->id,
            'bottle_size_ml' => 700,
            'open_volume_ml' => 300.5,
            'sealed_count' => 2,
        ]);
        $this->getJson("/api/bars/{$this->bar->id}/barcodes/4006381333931")
            ->assertOk()
            ->assertJsonPath('data.ingredient.id', $gin->id);
    }

    public function test_add_bottles_adds_to_the_same_size_only(): void
    {
        $gin = $this->addToInventory($this->bar);
        $this->addStock($this->bar, $gin);
        $body = ['ingredient_id' => $gin->id, 'count' => 1];

        $this->postJson("/api/bars/{$this->bar->id}/stock/bottles", [...$body, 'bottle_size_ml' => 700])->assertOk();
        $this->postJson("/api/bars/{$this->bar->id}/stock/bottles", [...$body, 'bottle_size_ml' => 1000])->assertOk();

        $this->getJson("/api/bars/{$this->bar->id}/stock")
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.open_volume_ml', 250.5)
            ->assertJsonPath('data.0.sealed_count', 3)
            ->assertJsonPath('data.1.open_volume_ml', 1000)
            ->assertJsonPath('data.1.sealed_count', 0);
        $this->assertDatabaseCount('bar_ingredients', 1);
        $this->assertDatabaseCount('barcode_products', 0);
    }

    public function test_add_bottles_links_a_known_barcode_to_the_new_ingredient(): void
    {
        $body = ['bottle_size_ml' => 700, 'count' => 1, 'barcode' => '4006381333931'];
        $gin = $this->addToInventory($this->bar);
        $rum = $this->addToInventory($this->bar);

        $this->postJson("/api/bars/{$this->bar->id}/stock/bottles", [...$body, 'ingredient_id' => $gin->id])->assertOk();
        $this->postJson("/api/bars/{$this->bar->id}/stock/bottles", [...$body, 'ingredient_id' => $rum->id])->assertOk();

        $this->assertDatabaseCount('barcode_products', 1);
        $this->assertDatabaseHas('barcode_products', ['ingredient_id' => $rum->id]);
    }

    public function test_add_bottles_saves_nothing_when_a_part_fails(): void
    {
        $gin = Ingredient::factory()->for($this->bar)->create();
        $this->mock(BarcodeProductRepository::class)->shouldReceive('save')->once()->andThrow(new RuntimeException('Failed'));

        $this->postJson("/api/bars/{$this->bar->id}/stock/bottles", [
            'ingredient_id' => $gin->id,
            'bottle_size_ml' => 700,
            'count' => 1,
            'barcode' => '4006381333931',
        ])->assertServerError();

        $this->assertDatabaseCount('bar_ingredients', 0);
        $this->assertDatabaseCount('bar_ingredient_stock', 0);
    }

    /**
     * @param array<string, mixed> $change
     */
    #[DataProvider('invalidBottles')]
    public function test_add_bottles_rejects_invalid_input(array $change, string $field): void
    {
        $gin = Ingredient::factory()->for($this->bar)->create();
        $body = ['ingredient_id' => $gin->id, 'bottle_size_ml' => 700, 'count' => 1];

        $this->postJson("/api/bars/{$this->bar->id}/stock/bottles", [...$body, ...$change])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('bar_ingredient_stock', 0);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidBottles(): array
    {
        return [
            'no ingredient' => [['ingredient_id' => null], 'ingredient_id'],
            'unknown ingredient' => [['ingredient_id' => 9999], 'ingredient_id'],
            'no size' => [['bottle_size_ml' => 0], 'bottle_size_ml'],
            'no bottles' => [['count' => 0], 'count'],
            'more left than fits' => [['open_volume_ml' => 701], 'open_volume_ml'],
            'negative volume left' => [['open_volume_ml' => -1], 'open_volume_ml'],
            'mistyped barcode' => [['barcode' => '4006381333932'], 'barcode'],
        ];
    }

    public function test_add_bottles_rejects_an_ingredient_of_another_bar(): void
    {
        $ingredient = Ingredient::factory()->for(Bar::factory())->create();

        $this->postJson("/api/bars/{$this->bar->id}/stock/bottles", ['ingredient_id' => $ingredient->id, 'bottle_size_ml' => 700, 'count' => 1])
            ->assertUnprocessable();
    }

    #[DataProvider('rolesWithoutAccess')]
    public function test_only_admins_can_add_bottles(UserRoleEnum $role): void
    {
        $gin = Ingredient::factory()->for($this->bar)->create();
        $user = User::factory()->create();
        $user->joinBarAs($this->bar, $role);
        $this->actingAs($user);

        $this->postJson("/api/bars/{$this->bar->id}/stock/bottles", ['ingredient_id' => $gin->id, 'bottle_size_ml' => 700, 'count' => 1])
            ->assertForbidden();
    }

    public function test_general_members_can_add_and_undo_bottles_when_the_bar_allows_it(): void
    {
        $gin = $this->addToInventory($this->bar);
        $this->bar->settings = ['stock_tracking_enabled' => true, 'members_can_add_bottles' => true];
        $this->bar->save();
        [$general, $guest] = User::factory()->count(2)->create()->all();
        $general->joinBarAs($this->bar, UserRoleEnum::General);
        $guest->joinBarAs($this->bar, UserRoleEnum::Guest);
        $bottle = ['ingredient_id' => $gin->id, 'bottle_size_ml' => 700, 'count' => 1];

        $this->actingAs($general);
        $changeId = $this->postJson("/api/bars/{$this->bar->id}/stock/bottles", $bottle)->assertOk()->json('data.id');
        $this->actingAs($guest);
        $this->undo($changeId)->assertForbidden();
        $this->postJson("/api/bars/{$this->bar->id}/stock/bottles", $bottle)->assertForbidden();
        $this->actingAs($general);
        $this->undo($changeId)->assertNoContent();

        $this->assertDatabaseCount('bar_ingredient_stock', 0);
    }

    public function test_an_open_bottle_can_be_added_to_the_open_one(): void
    {
        $gin = $this->addToInventory($this->bar);
        $this->addStock($this->bar, $gin);
        $bottle = ['ingredient_id' => $gin->id, 'bottle_size_ml' => 700, 'open_volume_ml' => 350];

        $this->postJson("/api/bars/{$this->bar->id}/stock/bottles", [...$bottle, 'count' => 1, 'keep_open_bottle' => true])->assertOk();
        $this->assertStock($gin, 600.5, 2);

        $this->postJson("/api/bars/{$this->bar->id}/stock/bottles", [...$bottle, 'count' => 2, 'keep_open_bottle' => true])->assertOk();
        $this->assertStock($gin, 250.5, 4);

        $this->postJson("/api/bars/{$this->bar->id}/stock/bottles", [...$bottle, 'count' => 1])->assertOk();
        $this->assertStock($gin, 350, 4);
    }

    /**
     * @return array<string, array{UserRoleEnum}>
     */
    public static function rolesWithoutAccess(): array
    {
        return [
            'general' => [UserRoleEnum::General],
            'guest' => [UserRoleEnum::Guest],
        ];
    }

    public function test_add_bottles_is_not_found_when_stock_tracking_is_off(): void
    {
        $gin = Ingredient::factory()->for($this->bar)->create();
        $this->bar->settings = [];
        $this->bar->save();

        $this->postJson("/api/bars/{$this->bar->id}/stock/bottles", ['ingredient_id' => $gin->id, 'bottle_size_ml' => 700, 'count' => 1])
            ->assertNotFound();

        $this->assertDatabaseCount('bar_ingredients', 0);
    }

    public function test_make_cocktail_takes_the_recipe_from_the_stock(): void
    {
        [$gin, $soda, $mint, $rum] = [$this->addToInventory($this->bar), $this->addToInventory($this->bar), $this->addToInventory($this->bar), $this->addToInventory($this->bar)];
        array_map(fn (Ingredient $ingredient) => $this->addStock($this->bar, $ingredient), [$gin, $soda, $mint, $rum]);
        $cocktail = Cocktail::factory()->for($this->bar)->create();
        $this->addToRecipe($cocktail, $gin, 2, 'cl', amountMax: 4);
        $this->addToRecipe($cocktail, $soda, 1, 'to top');
        $this->addToRecipe($cocktail, $mint, 8, 'leaves');
        $this->addToRecipe($cocktail, $rum, 30, 'ml');

        // Rum is left out
        $this->makeCocktail($cocktail, [[$gin, $gin], [$soda, $soda], [$mint, $mint]], scale: 2)->assertOk();

        $this->assertStock($gin, 210.5, 2);
        $this->assertStock($soda, 130.5, 2);
        $this->assertStock($mint, 250.5, 2);
        $this->assertStock($rum, 250.5, 2);
    }

    public function test_make_cocktail_opens_the_next_bottle(): void
    {
        $gin = $this->addToInventory($this->bar);
        $this->addStock($this->bar, $gin);
        $cocktail = Cocktail::factory()->for($this->bar)->create();
        $this->addToRecipe($cocktail, $gin, 260, 'ml');

        $this->makeCocktail($cocktail, [[$gin, $gin]])->assertOk();

        $this->assertStock($gin, 690.5, 1);
    }

    public function test_make_cocktail_uses_a_variant_or_substitute_of_the_given_size(): void
    {
        [$londonDry, $lime] = [$this->addToInventory($this->bar), $this->addToInventory($this->bar)];
        [$gin, $lemon] = Ingredient::factory()->for($this->bar)->count(2)->create()->all();
        $this->addStock($this->bar, $londonDry, bottleSizeMl: 700);
        $this->addStock($this->bar, $londonDry, bottleSizeMl: 1000);
        $this->addStock($this->bar, $lime);
        $cocktail = Cocktail::factory()->for($this->bar)->create();
        $this->addToRecipe($cocktail, $gin, 60, 'ml');
        CocktailIngredientSubstitute::factory()->create([
            'cocktail_ingredient_id' => $this->addToRecipe($cocktail, $lemon, 30, 'ml')->id,
            'ingredient_id' => $lime->id,
            'amount' => 20,
            'units' => 'ml',
        ]);

        $this->makeCocktail($cocktail, [[$gin, $londonDry, 1000], [$lemon, $lime]])->assertOk();

        $this->assertStock($londonDry, 250.5, 2, bottleSizeMl: 700);
        $this->assertStock($londonDry, 190.5, 2, bottleSizeMl: 1000);
        $this->assertStock($lime, 230.5, 2);
    }

    public function test_make_cocktail_takes_the_rest_from_another_size_and_undo_puts_it_back(): void
    {
        [$gin, $otherGin] = [$this->addToInventory($this->bar), $this->addToInventory($this->bar)];
        $this->addStock($this->bar, $gin, bottleSizeMl: 700);
        $this->addStock($this->bar, $gin, bottleSizeMl: 1000);
        $this->addStock($this->bar, $otherGin);
        BarIngredientStock::where('ingredient_id', $gin->id)->update(['open_volume_ml' => 20, 'sealed_count' => 0]);
        $cocktail = Cocktail::factory()->for($this->bar)->create();
        $this->addToRecipe($cocktail, $gin, 30, 'ml');

        $changeId = $this->makeCocktail($cocktail, [[$gin, $gin, 1000]])->assertOk()->json('data.id');

        $this->assertStock($gin, 0, 0, bottleSizeMl: 1000);
        $this->assertStock($gin, 10, 0, bottleSizeMl: 700);
        $this->assertStock($otherGin, 250.5, 2);

        $this->undo($changeId)->assertNoContent();

        $this->assertStock($gin, 20, 0, bottleSizeMl: 1000);
        $this->assertStock($gin, 20, 0, bottleSizeMl: 700);
    }

    public function test_make_cocktail_can_require_enough_stock(): void
    {
        [$rum, $gin] = [$this->addToInventory($this->bar), $this->addToInventory($this->bar)];
        $this->addStock($this->bar, $rum);
        $this->addStock($this->bar, $gin, bottleSizeMl: 700);
        $this->addStock($this->bar, $gin, bottleSizeMl: 1000);
        BarIngredientStock::where('ingredient_id', $gin->id)->update(['open_volume_ml' => 30, 'sealed_count' => 0]);
        $cocktail = Cocktail::factory()->for($this->bar)->create();
        $this->addToRecipe($cocktail, $rum, 30, 'ml');
        $this->addToRecipe($cocktail, $gin, 30, 'ml');
        $used = [[$rum, $rum], [$gin, $gin]];

        // Three drinks need 90 ml, and there is 60 ml in two bottles
        $this->makeCocktail($cocktail, $used, scale: 3, requireEnoughStock: true)->assertConflict();
        $this->assertStock($rum, 250.5, 2);
        $this->assertStock($gin, 30, 0);
        $this->assertStock($gin, 30, 0, bottleSizeMl: 1000);
        $this->assertDatabaseCount('stock_movements', 0);

        $this->makeCocktail($cocktail, $used, scale: 2, requireEnoughStock: true)->assertOk();
        $this->assertStock($rum, 190.5, 2);
        $this->assertStock($gin, 0, 0);
        $this->assertStock($gin, 0, 0, bottleSizeMl: 1000);

        $this->makeCocktail($cocktail, $used)->assertOk();
        $this->assertStock($gin, 0, 0);
    }

    public function test_make_cocktail_changes_nothing_when_a_bottle_is_not_in_stock(): void
    {
        [$gin, $lime] = [$this->addToInventory($this->bar), $this->addToInventory($this->bar)];
        $this->addStock($this->bar, $gin);
        $cocktail = Cocktail::factory()->for($this->bar)->create();
        $this->addToRecipe($cocktail, $gin, 60, 'ml');
        $this->addToRecipe($cocktail, $lime, 30, 'ml');

        $this->makeCocktail($cocktail, [[$gin, $gin], [$lime, $lime]])->assertNotFound();

        $this->assertStock($gin, 250.5, 2);
    }

    public function test_make_cocktail_needs_a_recipe_of_this_bar_with_the_ingredient(): void
    {
        $gin = $this->addToInventory($this->bar);
        $this->addStock($this->bar, $gin);
        $otherBarCocktail = Cocktail::factory()->for(Bar::factory())->create();
        $this->addToRecipe($otherBarCocktail, $gin, 60, 'ml');

        $this->makeCocktail($otherBarCocktail, [[$gin, $gin]])->assertNotFound();
        $this->makeCocktail(Cocktail::factory()->for($this->bar)->create(), [[$gin, $gin]])->assertNotFound();

        $this->assertStock($gin, 250.5, 2);
    }

    public function test_make_cocktail_rejects_invalid_input(): void
    {
        $gin = $this->addToInventory($this->bar);
        $this->addStock($this->bar, $gin);
        $cocktail = Cocktail::factory()->for($this->bar)->create();
        $this->addToRecipe($cocktail, $gin, 60, 'ml');

        $this->makeCocktail($cocktail, [])->assertJsonValidationErrors('ingredients');
        $this->makeCocktail($cocktail, [[$gin, $gin]], scale: 0)->assertJsonValidationErrors('scale');
        $this->makeCocktail($cocktail, [[$gin, $gin], [$gin, $gin]])->assertJsonValidationErrors('ingredients.0.recipe_ingredient_id');

        $this->assertStock($gin, 250.5, 2);
    }

    public function test_members_can_make_a_cocktail_but_guests_cannot(): void
    {
        $gin = $this->addToInventory($this->bar);
        $this->addStock($this->bar, $gin);
        $cocktail = Cocktail::factory()->for($this->bar)->create();
        $this->addToRecipe($cocktail, $gin, 60, 'ml');
        [$general, $guest, $outsider] = User::factory()->count(3)->create()->all();
        $general->joinBarAs($this->bar, UserRoleEnum::General);
        $guest->joinBarAs($this->bar, UserRoleEnum::Guest);

        $this->actingAs($guest);
        $this->makeCocktail($cocktail, [[$gin, $gin]])->assertForbidden();
        $this->actingAs($outsider);
        $this->makeCocktail($cocktail, [[$gin, $gin]])->assertForbidden();
        $this->actingAs($general);
        $this->makeCocktail($cocktail, [[$gin, $gin]])->assertOk();

        $this->assertStock($gin, 190.5, 2);
    }

    public function test_make_cocktail_is_not_found_when_stock_tracking_is_off(): void
    {
        $gin = $this->addToInventory($this->bar);
        $this->addStock($this->bar, $gin);
        $cocktail = Cocktail::factory()->for($this->bar)->create();
        $this->addToRecipe($cocktail, $gin, 60, 'ml');
        $this->bar->settings = [];
        $this->bar->save();

        $this->makeCocktail($cocktail, [[$gin, $gin]])->assertNotFound();

        $this->assertStock($gin, 250.5, 2);
    }

    public function test_undo_puts_back_a_cocktail(): void
    {
        [$gin, $lime] = [$this->addToInventory($this->bar), $this->addToInventory($this->bar)];
        $this->addStock($this->bar, $gin);
        $this->addStock($this->bar, $lime);
        $cocktail = Cocktail::factory()->for($this->bar)->create();
        [$tonic, $bitter] = Ingredient::factory()->for($this->bar)->count(2)->create()->all();
        $this->addToRecipe($cocktail, $gin, 260, 'ml');
        $this->addToRecipe($cocktail, $tonic, 30, 'ml');
        $this->addToRecipe($cocktail, $bitter, 6, 'leaves');

        // Gin is used twice from the same bottle, the second time after opening the next one
        $changeId = $this->makeCocktail($cocktail, [[$gin, $gin], [$tonic, $gin], [$bitter, $lime]])->assertOk()->json('data.id');
        $this->assertStock($gin, 660.5, 1);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertDatabaseHas('stock_movements', ['change_id' => $changeId, 'change_ml' => -260, 'source' => 'cocktail', 'cocktail_id' => $cocktail->id]);

        $this->undo($changeId)->assertNoContent();

        $this->assertStock($gin, 250.5, 2);
        $this->assertStock($lime, 250.5, 2);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_undo_puts_back_added_bottles(): void
    {
        $gin = $this->addToInventory($this->bar);
        $this->addStock($this->bar, $gin);
        $body = ['ingredient_id' => $gin->id, 'count' => 1, 'open_volume_ml' => 100];
        $first = $this->postJson("/api/bars/{$this->bar->id}/stock/bottles", [...$body, 'bottle_size_ml' => 700])->json('data.id');
        $second = $this->postJson("/api/bars/{$this->bar->id}/stock/bottles", [...$body, 'bottle_size_ml' => 1000])->json('data.id');

        $this->undo($first)->assertConflict();
        $this->undo($second)->assertNoContent();
        $this->assertDatabaseMissing('bar_ingredient_stock', ['bottle_size_ml' => 1000]);
        $this->undo($second)->assertConflict();
        $this->undo($first)->assertNoContent();
        $this->assertStock($gin, 250.5, 2);
        $this->undo($first)->assertConflict();
    }

    public function test_undo_takes_an_ingredient_off_the_shelf_only_when_adding_the_bottle_put_it_there(): void
    {
        $new = Ingredient::factory()->for($this->bar)->create();
        $onShelf = $this->addToInventory($this->bar);
        $body = ['bottle_size_ml' => 700, 'count' => 1];
        $first = $this->postJson("/api/bars/{$this->bar->id}/stock/bottles", [...$body, 'ingredient_id' => $new->id])->json('data.id');
        $second = $this->postJson("/api/bars/{$this->bar->id}/stock/bottles", [...$body, 'ingredient_id' => $new->id])->json('data.id');
        $third = $this->postJson("/api/bars/{$this->bar->id}/stock/bottles", [...$body, 'ingredient_id' => $onShelf->id])->json('data.id');

        $this->undo($third)->assertNoContent();
        $this->assertDatabaseHas('bar_ingredients', ['bar_id' => $this->bar->id, 'ingredient_id' => $onShelf->id]);
        $this->undo($second)->assertNoContent();
        $this->assertDatabaseHas('bar_ingredients', ['bar_id' => $this->bar->id, 'ingredient_id' => $new->id]);
        $this->undo($first)->assertNoContent();
        $this->assertDatabaseMissing('bar_ingredients', ['bar_id' => $this->bar->id, 'ingredient_id' => $new->id]);
    }

    public function test_nothing_is_recorded_when_the_stock_stays_the_same(): void
    {
        $gin = $this->addToInventory($this->bar);
        $this->addStock($this->bar, $gin);
        $cocktail = Cocktail::factory()->for($this->bar)->create();
        $this->addToRecipe($cocktail, $gin, 6, 'leaves');

        $this->makeCocktail($cocktail, [[$gin, $gin]])->assertOk()->assertJsonPath('data.id', null);

        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_history_keeps_the_last_50_changes_of_each_bar(): void
    {
        $otherBar = Bar::factory()->create();
        $this->addMovements($otherBar, $this->addToInventory($otherBar), 60);
        $gin = $this->addToInventory($this->bar);
        $this->addStock($this->bar, $gin);
        // Two movements per change, a change is never cut in half
        $this->addMovements($this->bar, $gin, 60);
        $this->addMovements($this->bar, $gin, 60);
        $cocktail = Cocktail::factory()->for($this->bar)->create();
        $this->addToRecipe($cocktail, $gin, 10, 'ml');

        $changeId = $this->makeCocktail($cocktail, [[$gin, $gin]])->json('data.id');

        $changeIds = StockMovement::where('bar_id', $this->bar->id)->orderBy('id')->pluck('change_id');
        $this->assertCount(50, $changeIds->unique());
        $this->assertCount(99, $changeIds);
        $this->assertSame($changeId, $changeIds->last());
        $this->assertSame(60, StockMovement::where('bar_id', $otherBar->id)->count());
    }

    public function test_history_keeps_everything_when_the_bar_wants_that(): void
    {
        $this->bar->settings = ['stock_tracking_enabled' => true, 'keep_full_stock_history' => true];
        $this->bar->save();
        $gin = $this->addToInventory($this->bar);
        $this->addStock($this->bar, $gin);
        $this->addMovements($this->bar, $gin, 60);
        $cocktail = Cocktail::factory()->for($this->bar)->create();
        $this->addToRecipe($cocktail, $gin, 10, 'ml');

        $this->makeCocktail($cocktail, [[$gin, $gin]])->assertOk();

        $this->assertDatabaseCount('stock_movements', 61);
    }

    public function test_removing_an_ingredient_from_the_inventory_deletes_its_history(): void
    {
        [$gin, $lime] = [$this->addToInventory($this->bar), $this->addToInventory($this->bar)];
        $this->addStock($this->bar, $gin);
        $this->addStock($this->bar, $lime);
        $cocktail = Cocktail::factory()->for($this->bar)->create();
        $this->addToRecipe($cocktail, $gin, 60, 'ml');
        $this->addToRecipe($cocktail, $lime, 30, 'ml');
        $changeId = $this->makeCocktail($cocktail, [[$gin, $gin], [$lime, $lime]])->json('data.id');

        $this->postJson("/api/bars/{$this->bar->id}/inventory/ingredients/batch-delete", ['ingredients' => [$gin->id]])->assertNoContent();
        $this->assertDatabaseCount('stock_movements', 1);
        $this->undo($changeId)->assertNoContent();

        $this->assertStock($lime, 250.5, 2);
        $this->assertDatabaseMissing('bar_ingredient_stock', ['ingredient_id' => $gin->id]);
    }

    public function test_undo_needs_the_same_access_as_the_change(): void
    {
        $gin = $this->addToInventory($this->bar);
        $this->addStock($this->bar, $gin);
        $cocktail = Cocktail::factory()->for($this->bar)->create();
        $this->addToRecipe($cocktail, $gin, 60, 'ml');
        [$general, $guest, $outsider] = User::factory()->count(3)->create()->all();
        $general->joinBarAs($this->bar, UserRoleEnum::General);
        $guest->joinBarAs($this->bar, UserRoleEnum::Guest);
        $bottles = $this->postJson("/api/bars/{$this->bar->id}/stock/bottles", ['ingredient_id' => $gin->id, 'bottle_size_ml' => 700, 'count' => 1])->json('data.id');

        $this->actingAs($general);
        $this->undo($bottles)->assertForbidden();
        $made = $this->makeCocktail($cocktail, [[$gin, $gin]])->json('data.id');
        $this->actingAs($guest);
        $this->undo($made)->assertForbidden();
        $this->actingAs($outsider);
        $this->undo($made)->assertForbidden();
        $this->actingAs($general);
        $this->undo($made)->assertNoContent();

        $this->assertStock($gin, 250.5, 3);
    }

    public function test_undo_is_not_found_when_stock_tracking_is_off(): void
    {
        $this->bar->settings = [];
        $this->bar->save();

        $this->undo('01KDQ5V3B6Q8J4T2M9XW7ZC1RA')->assertNotFound();
    }

    public function test_low_stock_goes_on_the_shopping_list_of_the_owner_once(): void
    {
        $this->setLowStockThreshold(100);
        $gin = $this->addAlcohol(150);
        $cocktail = Cocktail::factory()->for($this->bar)->create();
        $this->addToRecipe($cocktail, $gin, 50, 'ml');
        $general = User::factory()->create();
        $general->joinBarAs($this->bar, UserRoleEnum::General);
        $this->actingAs($general);

        // Exactly on the threshold is not low yet
        $this->makeCocktail($cocktail, [[$gin, $gin]])->assertOk()->assertJsonPath('data.added_to_shopping_list', []);
        $this->makeCocktail($cocktail, [[$gin, $gin]], scale: 0.2)->assertOk()->assertJsonPath('data.added_to_shopping_list', [$gin->name]);

        $this->assertSame([[$this->bar->created_user_id, $gin->id, 1]], $this->getShoppingLists());

        // Taken off by hand: it was already low, so it is not put back
        UserShoppingList::query()->delete();
        $this->makeCocktail($cocktail, [[$gin, $gin]])->assertOk()->assertJsonPath('data.added_to_shopping_list', []);
        $this->assertSame([], $this->getShoppingLists());
    }

    public function test_low_stock_keeps_the_quantity_that_is_already_on_the_shopping_list(): void
    {
        $this->setLowStockThreshold(100);
        $gin = $this->addAlcohol(120);
        $this->putOnShoppingList($gin, quantity: 3);
        $cocktail = Cocktail::factory()->for($this->bar)->create();
        $this->addToRecipe($cocktail, $gin, 50, 'ml');

        $this->makeCocktail($cocktail, [[$gin, $gin]])->assertOk()->assertJsonPath('data.added_to_shopping_list', []);

        $this->assertSame([[$this->bar->created_user_id, $gin->id, 3]], $this->getShoppingLists());
    }

    public function test_low_stock_skips_other_bottles_ingredients_without_alcohol_and_bars_without_a_threshold(): void
    {
        $gin = $this->addAlcohol(120);
        $rum = $this->addAlcohol(120, sealedCount: 1);
        $vodka = $this->addAlcohol(120);
        $this->addStock($this->bar, $vodka, bottleSizeMl: 1000);
        $lime = $this->addAlcohol(120, strength: 0);
        $cocktail = Cocktail::factory()->for($this->bar)->create();
        foreach ([$gin, $rum, $vodka, $lime] as $ingredient) {
            $this->addToRecipe($cocktail, $ingredient, 50, 'ml');
        }

        $this->makeCocktail($cocktail, [[$gin, $gin]])->assertOk()->assertJsonPath('data.added_to_shopping_list', []);
        $this->setLowStockThreshold(100);
        $this->makeCocktail($cocktail, [[$rum, $rum], [$vodka, $vodka], [$lime, $lime]])->assertOk()->assertJsonPath('data.added_to_shopping_list', []);

        $this->assertSame([], $this->getShoppingLists());
    }

    public function test_adding_a_bottle_takes_the_ingredient_off_the_shopping_list(): void
    {
        $this->setLowStockThreshold(100);
        $gin = $this->addAlcohol(50);
        $rum = $this->addAlcohol(50);
        $lime = $this->addAlcohol(50, strength: 0);
        array_map($this->putOnShoppingList(...), [$gin, $rum, $lime]);

        foreach ([$gin, $lime] as $ingredient) {
            $this->postJson("/api/bars/{$this->bar->id}/stock/bottles", ['ingredient_id' => $ingredient->id, 'bottle_size_ml' => 1000, 'count' => 1])->assertOk();
        }
        // Still below the threshold
        $this->postJson("/api/bars/{$this->bar->id}/stock/bottles", ['ingredient_id' => $rum->id, 'bottle_size_ml' => 700, 'count' => 1, 'open_volume_ml' => 99])->assertOk();

        $this->assertSame([$rum->id, $lime->id], array_column($this->getShoppingLists(), 1));
    }

    public function test_undo_takes_the_ingredient_off_the_shopping_list_again(): void
    {
        $this->setLowStockThreshold(100);
        $gin = $this->addAlcohol(120);
        $cocktail = Cocktail::factory()->for($this->bar)->create();
        $this->addToRecipe($cocktail, $gin, 50, 'ml');
        $changeId = $this->makeCocktail($cocktail, [[$gin, $gin]])->json('data.id');
        $this->assertCount(1, $this->getShoppingLists());

        $this->undo($changeId)->assertNoContent();

        $this->assertSame([], $this->getShoppingLists());
    }

    public function test_low_stock_is_skipped_when_the_owner_left_the_bar(): void
    {
        $this->setLowStockThreshold(100);
        $gin = $this->addAlcohol(120);
        $cocktail = Cocktail::factory()->for($this->bar)->create();
        $this->addToRecipe($cocktail, $gin, 50, 'ml');
        $admin = User::factory()->create();
        $admin->joinBarAs($this->bar, UserRoleEnum::Admin);
        $this->bar->memberships()->where('user_id', $this->bar->created_user_id)->delete();
        $this->actingAs($admin);

        $this->makeCocktail($cocktail, [[$gin, $gin]])->assertOk()->assertJsonPath('data.added_to_shopping_list', []);

        $this->assertSame([], $this->getShoppingLists());
    }

    private function setLowStockThreshold(float $volumeMl): void
    {
        $this->bar->settings = ['stock_tracking_enabled' => true, 'low_stock_threshold_ml' => $volumeMl];
        $this->bar->save();
    }

    private function addAlcohol(float $openVolumeMl, int $sealedCount = 0, float $strength = 40): Ingredient
    {
        $ingredient = $this->addToInventory($this->bar);
        $ingredient->strength = $strength;
        $ingredient->save();
        $this->addStock($this->bar, $ingredient);
        BarIngredientStock::where('ingredient_id', $ingredient->id)->update(['open_volume_ml' => $openVolumeMl, 'sealed_count' => $sealedCount]);

        return $ingredient;
    }

    private function putOnShoppingList(Ingredient $ingredient, int $quantity = 1): void
    {
        $item = new UserShoppingList();
        $item->ingredient_id = $ingredient->id;
        $item->quantity = $quantity;
        $this->bar->memberships()->where('user_id', $this->bar->created_user_id)->firstOrFail()->shoppingListIngredients()->save($item);
    }

    /**
     * @return array<array{int, int, int}> User, ingredient and quantity of everything on a shopping list
     */
    private function getShoppingLists(): array
    {
        return $this->bar->memberships()->with('shoppingListIngredients')->get()->flatMap(
            static fn (BarMembership $membership) => $membership->shoppingListIngredients->sortBy('ingredient_id')->map(
                static fn (UserShoppingList $item) => [$membership->user_id, $item->ingredient_id, $item->quantity]
            )
        )->values()->all();
    }

    private function undo(string $changeId): TestResponse
    {
        return $this->postJson("/api/bars/{$this->bar->id}/stock/changes/{$changeId}/undo");
    }

    /**
     * Adds one movement to each of the changes "change-1" to "change-{$count}"
     */
    private function addMovements(Bar $bar, Ingredient $ingredient, int $count): void
    {
        foreach (range(1, $count) as $i) {
            $movement = new StockMovement();
            $movement->change_id = "change-{$i}";
            $movement->bar_id = $bar->id;
            $movement->ingredient_id = $ingredient->id;
            $movement->bottle_size_ml = 700;
            $movement->change_ml = -10;
            $movement->source = 'cocktail';
            $movement->save();
        }
    }

    /**
     * @param array<array{0: Ingredient, 1: Ingredient, 2?: int}> $used Ingredient in the recipe, the one used for it and its bottle size
     */
    private function makeCocktail(Cocktail $cocktail, array $used, float $scale = 1, bool $requireEnoughStock = false): TestResponse
    {
        return $this->postJson("/api/bars/{$this->bar->id}/stock/cocktails", [
            'cocktail_id' => $cocktail->id,
            'scale' => $scale,
            'require_enough_stock' => $requireEnoughStock,
            'ingredients' => array_map(static fn (array $bottle) => [
                'recipe_ingredient_id' => $bottle[0]->id,
                'ingredient_id' => $bottle[1]->id,
                'bottle_size_ml' => $bottle[2] ?? 700,
            ], $used),
        ]);
    }

    private function addToRecipe(Cocktail $cocktail, Ingredient $ingredient, float $amount, string $units, ?float $amountMax = null): CocktailIngredient
    {
        return CocktailIngredient::factory()->for($cocktail)->for($ingredient)->create(['amount' => $amount, 'amount_max' => $amountMax, 'units' => $units]);
    }

    private function assertStock(Ingredient $ingredient, float $openVolumeMl, int $sealedCount, float $bottleSizeMl = 700): void
    {
        $this->assertDatabaseHas('bar_ingredient_stock', [
            'ingredient_id' => $ingredient->id,
            'bottle_size_ml' => $bottleSizeMl,
            'open_volume_ml' => $openVolumeMl,
            'sealed_count' => $sealedCount,
        ]);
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
