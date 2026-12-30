<?php

declare(strict_types=1);

namespace BarAssistant\Application\PartyMode;

use BarAssistant\Domain\Bar\BarId;
use BarAssistant\Domain\PartyMode\PartyModeSettings;
use BarAssistant\Domain\PartyMode\PartyModeSettingsRepository;
use BarAssistant\Application\Stock\CocktailAvailabilityService;

final readonly class PartyModeSettingsService
{
    public function __construct(
        private PartyModeSettingsRepository $partyModeSettingsRepository,
        private CocktailAvailabilityService $cocktailAvailabilityService,
    ) {
    }

    public function updateSettings(int $barId, bool $guestsSeeOnlyAvailableCocktails, bool $membersCanAddBottles): void
    {
        $this->partyModeSettingsRepository->save(
            new BarId($barId),
            PartyModeSettings::create(guestsSeeOnlyAvailableCocktails: $guestsSeeOnlyAvailableCocktails, membersCanAddBottles: $membersCanAddBottles),
        );
    }

    /**
     * The only cocktails that guests can see, or null when they can see all of them
     *
     * @return ?int[]
     */
    public function findCocktailsForGuests(int $barId): ?array
    {
        return $this->partyModeSettingsRepository->findByBarId(new BarId($barId))->guestsSeeOnlyAvailableCocktails
            ? $this->cocktailAvailabilityService->findAvailableCocktails($barId)
            : null;
    }
}
