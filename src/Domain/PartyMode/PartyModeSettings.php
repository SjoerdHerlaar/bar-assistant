<?php

declare(strict_types=1);

namespace BarAssistant\Domain\PartyMode;

/**
 * Party mode related settings of a bar. Everything is off unless a bar opts in.
 */
final readonly class PartyModeSettings
{
    private function __construct(
        public bool $guestsSeeOnlyAvailableCocktails,
        public bool $membersCanAddBottles,
    ) {
    }

    /**
     * @param bool $guestsSeeOnlyAvailableCocktails Leave cocktails that can't be made now out of the public bar page
     * @param bool $membersCanAddBottles Let general members add bottles, so the touchscreen doesn't need an admin account
     */
    public static function create(bool $guestsSeeOnlyAvailableCocktails, bool $membersCanAddBottles): self
    {
        return new self(guestsSeeOnlyAvailableCocktails: $guestsSeeOnlyAvailableCocktails, membersCanAddBottles: $membersCanAddBottles);
    }

    public function equals(self $other): bool
    {
        return $this->guestsSeeOnlyAvailableCocktails === $other->guestsSeeOnlyAvailableCocktails
            && $this->membersCanAddBottles === $other->membersCanAddBottles;
    }
}
