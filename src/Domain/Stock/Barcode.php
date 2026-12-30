<?php

declare(strict_types=1);

namespace BarAssistant\Domain\Stock;

use BarAssistant\Domain\Exception\DomainException;

/**
 * The EAN-8, EAN-13 or UPC-A code printed on a product
 */
final readonly class Barcode
{
    private function __construct(private string $value)
    {
    }

    public static function fromString(string $value): self
    {
        // Labels often print the digits in groups
        $value = str_replace(' ', '', $value);

        if (preg_match('/^(\d{8}|\d{12,13})$/D', $value) !== 1) {
            throw new DomainException('Barcode must have 8, 12 or 13 digits');
        }

        // A 12 digit UPC-A code is the same product as its EAN-13 code with a leading zero
        if (strlen($value) === 12) {
            $value = '0' . $value;
        }

        if (!self::hasValidCheckDigit($value)) {
            throw new DomainException('Barcode is not valid, check the digits');
        }

        return new self($value);
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    /**
     * Counted from the right, every second digit weighs 3. The sum has to be a multiple of 10.
     */
    private static function hasValidCheckDigit(string $value): bool
    {
        $sum = 0;
        foreach (str_split(strrev($value)) as $position => $digit) {
            $sum += (int) $digit * ($position % 2 === 0 ? 1 : 3);
        }

        return $sum % 10 === 0;
    }
}
