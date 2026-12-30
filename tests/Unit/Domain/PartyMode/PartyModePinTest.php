<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\PartyMode;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use BarAssistant\Domain\PartyMode\PartyModePin;

final class PartyModePinTest extends TestCase
{
    public function test_only_the_same_pin_matches(): void
    {
        $pin = PartyModePin::fromHash(PartyModePin::fromPlain('0123')->hash);

        $this->assertTrue($pin->matches('0123'));
        $this->assertFalse($pin->matches('123'));
        $this->assertFalse($pin->matches('0124'));
    }

    #[DataProvider('invalidPins')]
    public function test_rejects_anything_but_4_to_8_digits(string $pin): void
    {
        $this->expectException(InvalidArgumentException::class);

        PartyModePin::fromPlain($pin);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidPins(): array
    {
        return [
            'empty' => [''],
            'too short' => ['123'],
            'too long' => ['123456789'],
            'letters' => ['12a4'],
            'line break at the end' => ["1234\n"],
        ];
    }
}
