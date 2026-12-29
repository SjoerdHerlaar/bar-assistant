<?php

declare(strict_types=1);

namespace Kami\Cocktail\Http\Resources;

use OpenApi\Attributes as OAT;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \BarAssistant\Application\Stock\DTO\IngredientStockResult
 */
#[OAT\Schema(
    schema: 'IngredientStock',
    description: 'How much of an ingredient is left in one bottle size',
    properties: [
        new OAT\Property(property: 'ingredient_id', type: 'integer', example: 1),
        new OAT\Property(property: 'bottle_size_ml', type: 'number', format: 'float', example: 700, description: 'Volume of one full bottle'),
        new OAT\Property(property: 'open_volume_ml', type: 'number', format: 'float', example: 250, description: 'What is left in the open bottle'),
        new OAT\Property(property: 'sealed_count', type: 'integer', example: 1, description: 'Number of unopened spare bottles'),
        new OAT\Property(property: 'total_ml', type: 'number', format: 'float', example: 950, description: 'Open volume and all sealed bottles together'),
    ],
    required: ['ingredient_id', 'bottle_size_ml', 'open_volume_ml', 'sealed_count', 'total_ml']
)]
class IngredientStockResource extends JsonResource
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
            'ingredient_id' => $this->ingredientId,
            'bottle_size_ml' => $this->bottleSizeMl,
            'open_volume_ml' => $this->openVolumeMl,
            'sealed_count' => $this->sealedCount,
            'total_ml' => $this->totalMl,
        ];
    }
}
