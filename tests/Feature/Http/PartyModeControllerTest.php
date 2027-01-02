<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use Tests\TestCase;
use Kami\Cocktail\Models\Bar;
use Kami\Cocktail\Models\User;
use Illuminate\Support\Facades\Cache;
use Kami\Cocktail\Models\Enums\UserRoleEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;

class PartyModeControllerTest extends TestCase
{
    use RefreshDatabase;

    private Bar $bar;

    public function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        $this->bar = $this->setupBar();
    }

    public function test_owner_can_set_and_change_the_pin(): void
    {
        // Loading the bar first puts it in the cache, which the update has to clear
        $this->getJson('/api/bars/1')->assertJsonPath('data.settings.party_mode_pin_set', false);

        $this->putJson('/api/bars/1/party-mode/pin', ['pin' => '0123'])->assertNoContent();
        $this->getJson('/api/bars/1')->assertJsonPath('data.settings.party_mode_pin_set', true);
        $this->postJson('/api/bars/1/party-mode/check-pin', ['pin' => '0123'])->assertNoContent();

        $this->putJson('/api/bars/1/party-mode/pin', ['pin' => '98765432'])->assertNoContent();
        $this->postJson('/api/bars/1/party-mode/check-pin', ['pin' => '0123'])->assertUnprocessable();
        $this->postJson('/api/bars/1/party-mode/check-pin', ['pin' => '98765432'])->assertNoContent();
    }

    public function test_the_hash_is_in_no_bar_response(): void
    {
        $this->bar->is_public = true;
        $this->bar->save();
        $this->putJson('/api/bars/1/party-mode/pin', ['pin' => '1234'])->assertNoContent();
        $hash = $this->bar->refresh()->settings['party_mode_pin_hash'];
        $this->assertNotSame('1234', $hash);

        foreach (['/api/bars', '/api/bars/1', '/api/profile', '/api/public/bars/1'] as $url) {
            $response = $this->getJson($url)->assertOk();
            $this->assertStringNotContainsString('party_mode_pin_hash', (string) $response->getContent(), $url);
        }
    }

    public function test_nothing_is_correct_without_a_pin(): void
    {
        $this->postJson('/api/bars/1/party-mode/check-pin', ['pin' => '0000'])
            ->assertUnprocessable();
    }

    public function test_general_member_can_check_but_not_change_the_pin(): void
    {
        $this->putJson('/api/bars/1/party-mode/pin', ['pin' => '1234'])->assertNoContent();
        $this->actingAsMember(UserRoleEnum::General);

        $this->postJson('/api/bars/1/party-mode/check-pin', ['pin' => '1234'])->assertNoContent();
        $this->putJson('/api/bars/1/party-mode/pin', ['pin' => '5678'])->assertForbidden();
        $this->postJson('/api/bars/1/party-mode/check-pin', ['pin' => '1234'])->assertNoContent();
    }

    public function test_guests_and_outsiders_have_no_access(): void
    {
        $this->actingAsMember(UserRoleEnum::Guest);
        $this->putJson('/api/bars/1/party-mode/pin', ['pin' => '1234'])->assertForbidden();
        $this->postJson('/api/bars/1/party-mode/check-pin', ['pin' => '1234'])->assertForbidden();

        $this->actingAs(User::factory()->create());
        $this->putJson('/api/bars/1/party-mode/pin', ['pin' => '1234'])->assertForbidden();
        $this->postJson('/api/bars/1/party-mode/check-pin', ['pin' => '1234'])->assertForbidden();
    }

    public function test_tries_are_limited(): void
    {
        $this->putJson('/api/bars/1/party-mode/pin', ['pin' => '1234'])->assertNoContent();

        for ($try = 0; $try < 5; $try++) {
            $this->postJson('/api/bars/1/party-mode/check-pin', ['pin' => '0000'])->assertUnprocessable();
        }

        $this->postJson('/api/bars/1/party-mode/check-pin', ['pin' => '1234'])->assertTooManyRequests();
    }

    public function test_other_settings_and_the_pin_leave_each_other_alone(): void
    {
        $this->bar->invite_code = '01H8S3VH2HTEB3D893AW8NTBBC';
        $this->bar->settings = ['default_units' => 'cl'];
        $this->bar->save();

        $this->putJson('/api/bars/1/party-mode/pin', ['pin' => '1234'])->assertNoContent();
        $this->assertSame('cl', $this->bar->refresh()->settings['default_units']);
        $this->assertSame('01H8S3VH2HTEB3D893AW8NTBBC', $this->bar->invite_code);

        $this->putJson('/api/bars/1', ['name' => 'New name'])->assertNoContent();
        $this->putJson('/api/bars/1/stock-settings', ['stock_tracking_enabled' => true])->assertNoContent();
        $this->postJson('/api/bars/1/party-mode/check-pin', ['pin' => '1234'])->assertNoContent();
    }

    public function test_only_admins_can_update_the_settings(): void
    {
        $this->getJson('/api/bars/1')
            ->assertJsonPath('data.settings.guests_see_only_available_cocktails', false)
            ->assertJsonPath('data.settings.members_can_add_bottles', false);
        $this->putJson('/api/bars/1/party-mode/pin', ['pin' => '1234'])->assertNoContent();

        $this->putJson('/api/bars/1/party-mode/settings', ['guests_see_only_available_cocktails' => true, 'members_can_add_bottles' => true])->assertNoContent();
        $this->getJson('/api/bars/1')
            ->assertJsonPath('data.settings.guests_see_only_available_cocktails', true)
            ->assertJsonPath('data.settings.members_can_add_bottles', true)
            ->assertJsonPath('data.settings.party_mode_pin_set', true);

        $this->putJson('/api/bars/1/party-mode/settings', [])->assertUnprocessable();

        $this->actingAsMember(UserRoleEnum::General);
        Cache::forget('ba:bar:1');
        $this->getJson('/api/bars/1')->assertOk()->assertJsonPath('data.access.can_add_bottles', true);
        $this->putJson('/api/bars/1/party-mode/settings', ['guests_see_only_available_cocktails' => false, 'members_can_add_bottles' => false])->assertForbidden();
        $this->assertTrue($this->bar->refresh()->settings['guests_see_only_available_cocktails']);
    }

    #[DataProvider('invalidPins')]
    public function test_invalid_pin_is_rejected(mixed $pin): void
    {
        $this->putJson('/api/bars/1/party-mode/pin', ['pin' => $pin])->assertUnprocessable();
        $this->getJson('/api/bars/1')->assertJsonPath('data.settings.party_mode_pin_set', false);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidPins(): array
    {
        return [
            'missing' => [null],
            'too short' => ['123'],
            'too long' => ['123456789'],
            'letters' => ['abcd'],
            'number, which would lose a leading zero' => [1234],
        ];
    }

    private function actingAsMember(UserRoleEnum $role): void
    {
        $user = User::factory()->create();
        $user->joinBarAs($this->bar, $role);

        $this->actingAs($user);
    }
}
