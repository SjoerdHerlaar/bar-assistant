<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use Tests\TestCase;
use Kami\Cocktail\Models\Bar;
use Kami\Cocktail\Models\User;
use Kami\Cocktail\Models\Enums\UserRoleEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;

class ScaleUnitControllerTest extends TestCase
{
    use RefreshDatabase;

    private const array READING = ['barcode' => '4006381333931', 'weight_g' => 1165.5];

    private Bar $bar;

    public function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        $this->bar = $this->setupBar();
        $this->bar->settings = ['stock_tracking_enabled' => true];
        $this->bar->save();
        $this->freezeSecond();
    }

    public function test_a_bar_without_a_unit(): void
    {
        $this->getJson($this->url())->assertOk()->assertExactJson([
            'data' => ['is_online' => false, 'last_seen_at' => null, 'last_reading' => null],
        ]);
    }

    public function test_unit_is_online_until_it_misses_heartbeats(): void
    {
        $this->postJson($this->url('/heartbeat'))->assertNoContent();
        $seenAt = now()->toAtomString();

        $this->travel(90)->seconds();
        $this->getJson($this->url())->assertJsonPath('data.is_online', true)->assertJsonPath('data.last_seen_at', $seenAt);
        $this->travel(1)->seconds();
        $this->getJson($this->url())->assertJsonPath('data.is_online', false)->assertJsonPath('data.last_seen_at', $seenAt);

        $this->postJson($this->url('/heartbeat'))->assertNoContent();
        $this->getJson($this->url())->assertJsonPath('data.is_online', true);
        $this->assertDatabaseCount('scale_units', 1);
    }

    public function test_last_reading_is_kept_after_a_heartbeat(): void
    {
        $this->postJson($this->url('/readings'), ['barcode' => '012345678905', 'weight_g' => 900])->assertNoContent();
        $this->travel(5)->seconds();
        $this->postJson($this->url('/readings'), self::READING)->assertNoContent();
        $receivedAt = now()->toAtomString();
        $this->travel(30)->seconds();
        $this->postJson($this->url('/heartbeat'))->assertNoContent();

        $this->getJson($this->url())->assertExactJson(['data' => [
            'is_online' => true,
            'last_seen_at' => now()->toAtomString(),
            'last_reading' => [...self::READING, 'received_at' => $receivedAt],
        ]]);
    }

    public function test_reading_does_not_change_the_stock(): void
    {
        $this->postJson($this->url('/readings'), self::READING)->assertNoContent();

        $this->assertDatabaseCount('bar_ingredient_stock', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    /**
     * @param array<string, mixed> $reading
     */
    #[DataProvider('invalidReadings')]
    public function test_invalid_reading_is_rejected(array $reading): void
    {
        $this->postJson($this->url('/readings'), $reading)->assertUnprocessable();

        $this->assertDatabaseCount('scale_units', 0);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidReadings(): array
    {
        return [
            'no barcode' => [['weight_g' => 500]],
            'QR code' => [['barcode' => 'https://example.com', 'weight_g' => 500]],
            'no weight' => [['barcode' => '4006381333931']],
            'empty scale' => [['barcode' => '4006381333931', 'weight_g' => 0]],
        ];
    }

    public function test_token_of_the_unit_can_only_send(): void
    {
        $token = $this->postJson('/api/tokens', ['name' => 'Scale unit', 'abilities' => ['stock.write']])->assertOk()->json('data.token');
        $this->app['auth']->forgetGuards();
        $this->withToken($token);

        $this->postJson($this->url('/heartbeat'))->assertNoContent();
        $this->postJson($this->url('/readings'), self::READING)->assertNoContent();
        $this->getJson($this->url())->assertForbidden();
        $this->getJson("/api/bars/{$this->bar->id}/stock")->assertForbidden();
        $this->postJson("/api/bars/{$this->bar->id}/stock/bottles")->assertForbidden();
        $this->getJson('/api/tokens')->assertForbidden();
    }

    public function test_other_tokens_cannot_send(): void
    {
        $this->actingAs($this->bar->createdUser, abilities: ['bars.read', 'bars.write']);

        $this->postJson($this->url('/heartbeat'))->assertForbidden();
        $this->postJson($this->url('/readings'), self::READING)->assertForbidden();
        $this->getJson($this->url())->assertOk();
    }

    #[DataProvider('rolesWithoutAccess')]
    public function test_other_members_have_no_access(?UserRoleEnum $role): void
    {
        $user = User::factory()->create();
        if ($role !== null) {
            $user->joinBarAs($this->bar, $role);
        }
        $this->actingAs($user);

        $this->getJson($this->url())->assertForbidden();
        $this->postJson($this->url('/heartbeat'))->assertForbidden();
        $this->postJson($this->url('/readings'), self::READING)->assertForbidden();
    }

    /**
     * @return array<string, array{?UserRoleEnum}>
     */
    public static function rolesWithoutAccess(): array
    {
        return [
            'general' => [UserRoleEnum::General],
            'guest' => [UserRoleEnum::Guest],
            'not a member' => [null],
        ];
    }

    public function test_not_found_when_stock_tracking_is_off(): void
    {
        $this->bar->settings = [];
        $this->bar->save();

        $this->getJson($this->url())->assertNotFound();
        $this->postJson($this->url('/heartbeat'))->assertNotFound();
        $this->postJson($this->url('/readings'), self::READING)->assertNotFound();
    }

    private function url(string $path = ''): string
    {
        return "/api/bars/{$this->bar->id}/scale-unit{$path}";
    }
}
