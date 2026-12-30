<?php

declare(strict_types=1);

namespace Kami\Cocktail\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use BarAssistant\Domain\PartyMode\PartyModePin;

class PartyModePinRequest extends FormRequest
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
            'pin' => ['required', 'string', 'regex:' . PartyModePin::PATTERN],
        ];
    }

    /**
     * @return array<string, string>
     */
    #[\Override]
    public function messages()
    {
        return [
            'pin.regex' => 'The PIN must have 4 to 8 digits.',
        ];
    }
}
