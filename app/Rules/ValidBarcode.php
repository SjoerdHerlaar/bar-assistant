<?php

declare(strict_types=1);

namespace Kami\Cocktail\Rules;

use Closure;
use BarAssistant\Domain\Stock\Barcode;
use BarAssistant\Domain\Exception\DomainException;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidBarcode implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  \Closure(string): \Illuminate\Translation\PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            Barcode::fromString(is_string($value) ? $value : '');
        } catch (DomainException $e) {
            $fail($e->getMessage());
        }
    }
}
