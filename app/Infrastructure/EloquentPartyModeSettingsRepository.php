<?php

declare(strict_types=1);

namespace Kami\Cocktail\Infrastructure;

use RuntimeException;
use BarAssistant\Domain\Bar\BarId;
use Kami\Cocktail\Models\Bar as ModelBar;
use BarAssistant\Domain\PartyMode\PartyModeSettings;
use BarAssistant\Domain\PartyMode\PartyModeSettingsRepository;

/**
 * Stores the settings next to the other bar settings, see EloquentStockSettingsRepository
 */
final class EloquentPartyModeSettingsRepository implements PartyModeSettingsRepository
{
    private const string GUESTS_SEE_ONLY_AVAILABLE_KEY = 'guests_see_only_available_cocktails';
    public const string MEMBERS_CAN_ADD_BOTTLES_KEY = 'members_can_add_bottles';

    public function findByBarId(BarId $barId): PartyModeSettings
    {
        $settings = ModelBar::find($barId->value)->settings ?? [];

        return PartyModeSettings::create(
            guestsSeeOnlyAvailableCocktails: (bool) ($settings[self::GUESTS_SEE_ONLY_AVAILABLE_KEY] ?? false),
            membersCanAddBottles: (bool) ($settings[self::MEMBERS_CAN_ADD_BOTTLES_KEY] ?? false),
        );
    }

    public function save(BarId $barId, PartyModeSettings $settings): void
    {
        $model = ModelBar::find($barId->value);
        if ($model === null) {
            throw new RuntimeException('Cannot save party mode settings for non-existent bar.');
        }

        $model->settings = [
            ...($model->settings ?? []),
            self::GUESTS_SEE_ONLY_AVAILABLE_KEY => $settings->guestsSeeOnlyAvailableCocktails,
            self::MEMBERS_CAN_ADD_BOTTLES_KEY => $settings->membersCanAddBottles,
        ];
        $model->save();
    }
}
