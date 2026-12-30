<?php

declare(strict_types=1);

namespace Kami\Cocktail\OpenAPI\Schemas;

use OpenApi\Attributes as OAT;

#[OAT\Schema()]
class BarSettings
{
    #[OAT\Property(property: 'default_units')]
    public ?string $defaultUnits = null;
    #[OAT\Property(property: 'default_currency')]
    public ?string $defaultCurrency = null;
    #[OAT\Property(property: 'standard_drink_region', type: 'string', enum: ['us', 'uk'], example: 'uk', description: 'Convention used to express the alcohol content of cocktails. `uk` for UK alcohol units, `us` for US standard drinks.')]
    public ?string $standardDrinkRegion = null;
    #[OAT\Property(property: 'stock_tracking_enabled', example: false, description: 'Whether the bar tracks how much is left of each ingredient. Change it with `PUT /bars/{id}/stock-settings`.')]
    public bool $stockTrackingEnabled = false;
    #[OAT\Property(property: 'keep_full_stock_history', example: false, description: 'Whether the bar keeps all stock changes instead of the last 50. Change it with `PUT /bars/{id}/stock-settings`.')]
    public bool $keepFullStockHistory = false;
    #[OAT\Property(property: 'low_stock_threshold_ml', example: 100, description: 'Alcoholic ingredients with less stock than this go on the shopping list of the bar owner. Null when this is off. Change it with `PUT /bars/{id}/stock-settings`.')]
    public ?float $lowStockThresholdMl = null;
    #[OAT\Property(property: 'party_mode_pin_set', example: false, description: 'Whether the bar has a PIN to leave party mode. Set it with `PUT /bars/{id}/party-mode/pin`.')]
    public bool $partyModePinSet = false;
    #[OAT\Property(property: 'guests_see_only_available_cocktails', example: false, description: 'Whether the public list leaves out cocktails that can not be made with the current stock. Change it with `PUT /bars/{id}/party-mode/settings`.')]
    public bool $guestsSeeOnlyAvailableCocktails = false;
    #[OAT\Property(property: 'members_can_add_bottles', example: false, description: 'Whether general members can add bottles. Change it with `PUT /bars/{id}/party-mode/settings`.')]
    public bool $membersCanAddBottles = false;

    /**
     * @return array<string, string|bool|float|null>
     */
    public function toArray(): array
    {
        return [
            'default_units' => $this->defaultUnits,
            'default_currency' => $this->defaultCurrency,
            'standard_drink_region' => $this->standardDrinkRegion,
            'stock_tracking_enabled' => $this->stockTrackingEnabled,
            'keep_full_stock_history' => $this->keepFullStockHistory,
            'low_stock_threshold_ml' => $this->lowStockThresholdMl,
            'party_mode_pin_set' => $this->partyModePinSet,
            'guests_see_only_available_cocktails' => $this->guestsSeeOnlyAvailableCocktails,
            'members_can_add_bottles' => $this->membersCanAddBottles,
        ];
    }
}
