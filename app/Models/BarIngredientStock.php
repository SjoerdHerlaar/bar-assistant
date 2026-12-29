<?php

declare(strict_types=1);

namespace Kami\Cocktail\Models;

#[\Illuminate\Database\Eloquent\Attributes\WithoutTimestamps]
class BarIngredientStock extends BaseModel
{
    protected $table = 'bar_ingredient_stock';
}
