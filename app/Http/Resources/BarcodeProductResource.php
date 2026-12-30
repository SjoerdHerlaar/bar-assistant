<?php

declare(strict_types=1);

namespace Kami\Cocktail\Http\Resources;

use OpenApi\Attributes as OAT;
use Kami\Cocktail\Models\Ingredient;
use Illuminate\Http\Resources\Json\JsonResource;
use BarAssistant\Application\Stock\DTO\BarcodeProductResult;

/**
 * @mixin \BarAssistant\Application\Stock\DTO\BarcodeProductResult
 */
#[OAT\Schema(
    schema: 'BarcodeProduct',
    description: 'The ingredient and bottle size that belong to a barcode',
    properties: [
        new OAT\Property(property: 'barcode', type: 'string', example: '4006381333931', description: 'A 12 digit UPC-A code is returned with a leading zero'),
        new OAT\Property(property: 'ingredient', type: IngredientBasicResource::class),
        new OAT\Property(property: 'bottle_size_ml', type: 'number', format: 'float', example: 700, description: 'Volume of one full bottle'),
    ],
    required: ['barcode', 'ingredient', 'bottle_size_ml']
)]
class BarcodeProductResource extends JsonResource
{
    public function __construct(BarcodeProductResult $product, private readonly Ingredient $ingredient)
    {
        parent::__construct($product);
    }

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
            'barcode' => $this->barcode,
            'ingredient' => new IngredientBasicResource($this->ingredient),
            'bottle_size_ml' => $this->bottleSizeMl,
        ];
    }
}
