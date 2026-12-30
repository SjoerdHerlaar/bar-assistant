<?php

declare(strict_types=1);

namespace BarAssistant\Application\PartyMode;

use BarAssistant\Domain\Bar\BarId;
use BarAssistant\Domain\PartyMode\PartyModePin;
use BarAssistant\Domain\PartyMode\PartyModePinRepository;

final readonly class PartyModePinService
{
    public function __construct(
        private PartyModePinRepository $partyModePinRepository,
    ) {
    }

    public function changePin(int $barId, #[\SensitiveParameter] string $pin): void
    {
        $this->partyModePinRepository->save(new BarId($barId), PartyModePin::fromPlain($pin));
    }

    /**
     * Without a PIN nothing is correct
     */
    public function isCorrectPin(int $barId, #[\SensitiveParameter] string $pin): bool
    {
        return $this->partyModePinRepository->findByBarId(new BarId($barId))?->matches($pin) ?? false;
    }
}
