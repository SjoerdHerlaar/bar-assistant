<?php

declare(strict_types=1);

namespace Kami\Cocktail\Http\Resources;

use OpenApi\Attributes as OAT;
use BarAssistant\Domain\Common\Unit;
use BarAssistant\Domain\Stock\RecipeVolume;
use BarAssistant\Domain\Common\AmountWithUnits;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \Kami\Cocktail\Models\CocktailIngredientSubstitute
 */
#[OAT\Schema(
    schema: 'CocktailIngredientSubstitute',
    description: 'Cocktail ingredient substitute',
    properties: [
        new OAT\Property(property: 'ingredient', type: IngredientBasicResource::class),
        new OAT\Property(property: 'amount', type: 'number', example: 30, nullable: true),
        new OAT\Property(property: 'amount_max', type: 'number', example: 60, nullable: true),
        new OAT\Property(property: 'units', type: 'string', example: 'ml', nullable: true),
        new OAT\Property(property: 'volume_ml', type: 'number', format: 'float', example: 30, description: 'Volume that making the cocktail takes from the stock, null for units without a volume, and when the amount of the replaced ingredient applies', nullable: true),
        new OAT\Property(property: 'in_bar_shelf', type: 'boolean', example: true),
    ],
    required: ['ingredient', 'amount', 'amount_max', 'units', 'in_shelf', 'in_bar_shelf']
)]
class CocktailIngredientSubstituteResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array<string, mixed>
     */
    #[\Override]
    public function toArray($request)
    {
        return [
            'ingredient' => new IngredientBasicResource($this->ingredient),
            'amount' => $this->amount,
            'amount_max' => $this->amount_max,
            'units' => $this->units,
            'volume_ml' => $this->amount !== null && $this->units !== null
                ? RecipeVolume::inMl(AmountWithUnits::from((float) $this->amount, Unit::from($this->units)))
                : null,
            'in_bar_shelf' => $this->barHasInShelf(),
        ];
    }
}
