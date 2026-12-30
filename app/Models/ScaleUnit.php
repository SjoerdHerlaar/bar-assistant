<?php

declare(strict_types=1);

namespace Kami\Cocktail\Models;

#[\Illuminate\Database\Eloquent\Attributes\WithoutTimestamps]
class ScaleUnit extends BaseModel
{
    /**
     * @return array{last_seen_at: 'immutable_datetime', last_reading_at: 'immutable_datetime'}
     */
    protected function casts(): array
    {
        return [
            'last_seen_at' => 'immutable_datetime',
            'last_reading_at' => 'immutable_datetime',
        ];
    }
}
