<?php

declare(strict_types=1);

namespace Kami\Cocktail\Http\Resources;

use OpenApi\Attributes as OAT;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property ?\BarAssistant\Application\Stock\DTO\StockChangeResult $resource
 */
#[OAT\Schema(
    schema: 'StockChange',
    description: 'A change to the bar stock that can be undone as long as it is the last one',
    properties: [
        new OAT\Property(property: 'id', type: 'string', nullable: true, example: '01KDQ5V3B6Q8J4T2M9XW7ZC1RA', description: 'Empty when the stock stayed the same'),
    ],
    required: ['id']
)]
class StockChangeResource extends JsonResource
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
        return ['id' => $this->resource?->id];
    }
}
