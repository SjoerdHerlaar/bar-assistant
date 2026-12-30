<?php

declare(strict_types=1);

namespace Kami\Cocktail\Http\Requests;

use Kami\Cocktail\Rules\ValidBarcode;
use Illuminate\Foundation\Http\FormRequest;

class AddBottlesRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'ingredient_id' => 'required|integer',
            'bottle_size_ml' => 'required|numeric|decimal:0,2|gt:0|max:100000',
            'count' => 'required|integer|min:1|max:1000',
            'open_volume_ml' => 'nullable|numeric|min:0|lte:bottle_size_ml',
            'keep_open_bottle' => 'boolean',
            'barcode' => ['nullable', new ValidBarcode()],
        ];
    }
}
