<?php

declare(strict_types=1);

namespace BarAssistant\Domain\PartyMode;

use BarAssistant\Domain\Bar\BarId;

interface PartyModeSettingsRepository
{
    public function findByBarId(BarId $barId): PartyModeSettings;

    public function save(BarId $barId, PartyModeSettings $settings): void;
}
