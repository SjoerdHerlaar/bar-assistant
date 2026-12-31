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
    ) {
    }

    /**
     * @param bool $guestsSeeOnlyAvailableCocktails Leave cocktails that can't be made now out of the public bar page
     */
    public static function create(bool $guestsSeeOnlyAvailableCocktails): self
    {
        return new self(guestsSeeOnlyAvailableCocktails: $guestsSeeOnlyAvailableCocktails);
    }

    public function equals(self $other): bool
    {
        return $this->guestsSeeOnlyAvailableCocktails === $other->guestsSeeOnlyAvailableCocktails;
    }
}
