<?php

declare(strict_types=1);

namespace BarAssistant\Domain\PartyMode;

use BarAssistant\Domain\Bar\BarId;

interface PartyModePinRepository
{
    /**
     * Returns null when the bar has no PIN
     */
    public function findByBarId(BarId $barId): ?PartyModePin;

    public function save(BarId $barId, PartyModePin $pin): void;
}
