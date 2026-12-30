<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use Tests\TestCase;
use Kami\Cocktail\Models\Bar;
use Kami\Cocktail\Models\User;
use Kami\Cocktail\Models\Enums\UserRoleEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;

class StockSettingsControllerTest extends TestCase
{
    use RefreshDatabase;

    private Bar $bar;

    public function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        $this->bar = $this->setupBar();
    }

    public function test_stock_tracking_is_off_by_default(): void
    {
        $this->getJson('/api/bars/1')
            ->assertOk()
            ->assertJsonPath('data.settings.stock_tracking_enabled', false);
    }

    public function test_owner_can_turn_stock_tracking_on_and_off(): void
    {
        // Loading the bar first puts it in the cache, which the update has to clear
        $this->getJson('/api/bars/1')->assertJsonPath('data.settings.stock_tracking_enabled', false);

        $this->putJson('/api/bars/1/stock-settings', ['stock_tracking_enabled' => true])->assertNoContent();
        $this->getJson('/api/bars/1')->assertJsonPath('data.settings.stock_tracking_enabled', true);

        $this->putJson('/api/bars/1/stock-settings', ['stock_tracking_enabled' => false])->assertNoContent();
        $this->getJson('/api/bars/1')->assertJsonPath('data.settings.stock_tracking_enabled', false);
    }

    public function test_admin_who_is_not_the_owner_can_update(): void
    {
        $this->actingAsMember(UserRoleEnum::Admin);

        $this->putJson('/api/bars/1/stock-settings', ['stock_tracking_enabled' => true])->assertNoContent();

        $this->assertTrue($this->bar->refresh()->settings['stock_tracking_enabled']);
    }

    #[DataProvider('rolesWithoutAccess')]
    public function test_other_members_cannot_update(UserRoleEnum $role): void
    {
        $this->actingAsMember($role);

        $this->putJson('/api/bars/1/stock-settings', ['stock_tracking_enabled' => true])->assertForbidden();

        $this->assertArrayNotHasKey('stock_tracking_enabled', $this->bar->refresh()->settings ?? []);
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

    public function test_user_outside_the_bar_cannot_update(): void
    {
        $this->actingAs(User::factory()->create());

        $this->putJson('/api/bars/1/stock-settings', ['stock_tracking_enabled' => true])->assertForbidden();
    }

    public function test_token_without_write_ability_cannot_update(): void
    {
        $this->actingAs($this->bar->createdUser, abilities: ['bars.read']);

        $this->putJson('/api/bars/1/stock-settings', ['stock_tracking_enabled' => true])->assertForbidden();
    }

    public function test_update_keeps_invite_code_and_other_settings(): void
    {
        $this->bar->invite_code = '01H8S3VH2HTEB3D893AW8NTBBC';
        $this->bar->settings = ['default_units' => 'cl', 'standard_drink_region' => 'us'];
        $this->bar->save();

        $this->putJson('/api/bars/1/stock-settings', ['stock_tracking_enabled' => true])->assertNoContent();

        $this->bar->refresh();
        $this->assertSame('01H8S3VH2HTEB3D893AW8NTBBC', $this->bar->invite_code);
        $this->assertSame([
            'default_units' => 'cl',
            'standard_drink_region' => 'us',
            'stock_tracking_enabled' => true,
            'keep_full_stock_history' => false,
            'low_stock_threshold_ml' => null,
        ], $this->bar->settings);
    }

    public function test_full_history_is_off_by_default_and_kept_when_left_out(): void
    {
        $this->getJson('/api/bars/1')->assertJsonPath('data.settings.keep_full_stock_history', false);

        $this->putJson('/api/bars/1/stock-settings', ['stock_tracking_enabled' => true, 'keep_full_stock_history' => true])->assertNoContent();
        $this->putJson('/api/bars/1/stock-settings', ['stock_tracking_enabled' => true])->assertNoContent();
        $this->getJson('/api/bars/1')->assertJsonPath('data.settings.keep_full_stock_history', true);

        $this->putJson('/api/bars/1/stock-settings', ['stock_tracking_enabled' => true, 'keep_full_stock_history' => false])->assertNoContent();
        $this->getJson('/api/bars/1')->assertJsonPath('data.settings.keep_full_stock_history', false);
    }

    public function test_low_stock_threshold_is_off_by_default_and_kept_when_left_out(): void
    {
        $this->getJson('/api/bars/1')->assertJsonPath('data.settings.low_stock_threshold_ml', null);

        $this->putJson('/api/bars/1/stock-settings', ['stock_tracking_enabled' => true, 'low_stock_threshold_ml' => 100])->assertNoContent();
        $this->putJson('/api/bars/1/stock-settings', ['stock_tracking_enabled' => true])->assertNoContent();
        $this->getJson('/api/bars/1')->assertJsonPath('data.settings.low_stock_threshold_ml', 100);

        foreach ([null, 0] as $off) {
            $this->putJson('/api/bars/1/stock-settings', ['stock_tracking_enabled' => true, 'low_stock_threshold_ml' => 50.5])->assertNoContent();
            $this->putJson('/api/bars/1/stock-settings', ['stock_tracking_enabled' => true, 'low_stock_threshold_ml' => $off])->assertNoContent();
            $this->getJson('/api/bars/1')->assertJsonPath('data.settings.low_stock_threshold_ml', null);
        }
    }

    public function test_updating_the_bar_keeps_stock_tracking_on(): void
    {
        $this->putJson('/api/bars/1/stock-settings', ['stock_tracking_enabled' => true])->assertNoContent();

        $this->putJson('/api/bars/1', ['name' => 'New name'])->assertNoContent();

        $this->bar->refresh();
        $this->assertSame('New name', $this->bar->name);
        $this->assertTrue($this->bar->settings['stock_tracking_enabled']);
    }

    public function test_invalid_input_is_rejected(): void
    {
        $this->putJson('/api/bars/1/stock-settings', [])->assertUnprocessable();
        $this->putJson('/api/bars/1/stock-settings', ['stock_tracking_enabled' => 'maybe'])->assertUnprocessable();
        $this->putJson('/api/bars/1/stock-settings', ['stock_tracking_enabled' => true, 'low_stock_threshold_ml' => -1])->assertUnprocessable();
    }

    public function test_unknown_bar_is_not_found(): void
    {
        $this->putJson('/api/bars/404/stock-settings', ['stock_tracking_enabled' => true])->assertNotFound();
    }

    private function actingAsMember(UserRoleEnum $role): void
    {
        $user = User::factory()->create();
        $user->joinBarAs($this->bar, $role);

        $this->actingAs($user);
    }
}
