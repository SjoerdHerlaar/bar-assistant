<?php

declare(strict_types=1);

namespace Kami\Cocktail\Http\Requests;

use Kami\Cocktail\Rules\ValidBarcode;
use Illuminate\Foundation\Http\FormRequest;

class ScaleReadingRequest extends FormRequest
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
            'barcode' => ['required', new ValidBarcode()],
            'weight_g' => 'required|numeric|decimal:0,2|gt:0|max:100000',
        ];
    }
}
