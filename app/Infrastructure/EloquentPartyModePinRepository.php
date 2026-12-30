<?php

declare(strict_types=1);

namespace Kami\Cocktail\Infrastructure;

use RuntimeException;
use BarAssistant\Domain\Bar\BarId;
use Kami\Cocktail\Models\Bar as ModelBar;
use BarAssistant\Domain\PartyMode\PartyModePin;
use BarAssistant\Domain\PartyMode\PartyModePinRepository;

/**
 * Stores the hash next to the other bar settings, see EloquentStockSettingsRepository.
 * BarResource has to leave the hash out of its response.
 */
final class EloquentPartyModePinRepository implements PartyModePinRepository
{
    public const string PIN_HASH_KEY = 'party_mode_pin_hash';

    public function findByBarId(BarId $barId): ?PartyModePin
    {
        $hash = ModelBar::find($barId->value)?->settings[self::PIN_HASH_KEY] ?? null;

        return is_string($hash) ? PartyModePin::fromHash($hash) : null;
    }

    public function save(BarId $barId, PartyModePin $pin): void
    {
        $model = ModelBar::find($barId->value);
        if ($model === null) {
            throw new RuntimeException('Cannot save party mode PIN for non-existent bar.');
        }

        $model->settings = [
            ...($model->settings ?? []),
            self::PIN_HASH_KEY => $pin->hash,
        ];
        $model->save();
    }
}
