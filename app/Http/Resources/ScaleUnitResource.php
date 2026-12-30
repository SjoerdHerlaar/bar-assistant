<?php

declare(strict_types=1);

namespace Kami\Cocktail\Http\Resources;

use OpenApi\Attributes as OAT;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \BarAssistant\Application\Stock\DTO\ScaleUnitResult
 */
#[OAT\Schema(
    schema: 'ScaleUnit',
    description: 'State of the scale unit of a bar',
    properties: [
        new OAT\Property(property: 'is_online', type: 'boolean', example: true, description: 'Whether the unit was heard from in the last 90 seconds'),
        new OAT\Property(property: 'last_seen_at', type: 'string', format: 'date-time', nullable: true, description: 'Empty when the bar never heard from a unit'),
        new OAT\Property(property: 'last_reading', type: 'object', nullable: true, required: ['barcode', 'weight_g', 'received_at'], properties: [
            new OAT\Property(property: 'barcode', type: 'string', example: '4006381333931'),
            new OAT\Property(property: 'weight_g', type: 'number', format: 'float', example: 1165.5),
            new OAT\Property(property: 'received_at', type: 'string', format: 'date-time'),
        ]),
    ],
    required: ['is_online', 'last_seen_at', 'last_reading']
)]
class ScaleUnitResource extends JsonResource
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
            'is_online' => $this->isOnline,
            'last_seen_at' => $this->lastSeenAt?->format(DATE_ATOM),
            'last_reading' => $this->lastReadingAt === null ? null : [
                'barcode' => $this->lastBarcode,
                'weight_g' => $this->lastWeightG,
                'received_at' => $this->lastReadingAt->format(DATE_ATOM),
            ],
        ];
    }
}
