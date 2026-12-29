<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use Tests\TestCase;
use Kami\Cocktail\Models\Bar;
use Kami\Cocktail\Models\User;
use Kami\Cocktail\Models\Ingredient;
use Kami\Cocktail\Models\BarcodeProduct;
use Kami\Cocktail\Models\Enums\UserRoleEnum;
use Illuminate\Foundation\Testing\RefreshDatabase;

class BarcodeProductControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string EAN = '4006381333931';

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

    public function test_finds_ingredient_and_bottle_size(): void
    {
        $gin = $this->addProduct($this->bar, self::EAN);

        $this->getJson("/api/bars/{$this->bar->id}/barcodes/" . self::EAN)
            ->assertOk()
            ->assertJsonPath('data.barcode', self::EAN)
            ->assertJsonPath('data.bottle_size_ml', 700)
            ->assertJsonPath('data.ingredient.id', $gin->id)
            ->assertJsonPath('data.ingredient.name', $gin->name);
    }

    public function test_finds_upc_code_without_leading_zero(): void
    {
        $this->addProduct($this->bar, '0036000291452');

        $this->getJson("/api/bars/{$this->bar->id}/barcodes/036000291452")->assertOk();
    }

    public function test_unknown_barcode_is_not_found(): void
    {
        $otherBar = Bar::factory()->create();
        $this->addProduct($otherBar, self::EAN);

        $this->getJson("/api/bars/{$this->bar->id}/barcodes/" . self::EAN)->assertNotFound();
    }

    public function test_invalid_barcode_is_rejected(): void
    {
        $this->getJson("/api/bars/{$this->bar->id}/barcodes/4006381333932")->assertUnprocessable();
    }

    public function test_not_found_when_stock_tracking_is_off(): void
    {
        $this->addProduct($this->bar, self::EAN);
        $this->bar->settings = [];
        $this->bar->save();

        $this->getJson("/api/bars/{$this->bar->id}/barcodes/" . self::EAN)->assertNotFound();
    }

    public function test_every_member_can_look_up_a_barcode(): void
    {
        $this->addProduct($this->bar, self::EAN);
        $guest = User::factory()->create();
        $guest->joinBarAs($this->bar, UserRoleEnum::Guest);
        $this->actingAs($guest);

        $this->getJson("/api/bars/{$this->bar->id}/barcodes/" . self::EAN)->assertOk();
    }

    public function test_user_outside_the_bar_cannot_look_up_a_barcode(): void
    {
        $this->actingAs(User::factory()->create());

        $this->getJson("/api/bars/{$this->bar->id}/barcodes/" . self::EAN)->assertForbidden();
    }

    public function test_deleting_an_ingredient_deletes_its_barcodes(): void
    {
        $gin = $this->addProduct($this->bar, self::EAN);

        $gin->delete();

        $this->assertDatabaseCount('barcode_products', 0);
    }

    private function addProduct(Bar $bar, string $barcode): Ingredient
    {
        $ingredient = Ingredient::factory()->for($bar)->create();

        $product = new BarcodeProduct();
        $product->bar_id = $bar->id;
        $product->ingredient_id = $ingredient->id;
        $product->barcode = $barcode;
        $product->bottle_size_ml = 700;
        $product->save();

        return $ingredient;
    }
}
