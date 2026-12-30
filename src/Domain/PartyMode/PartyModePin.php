<?php

declare(strict_types=1);

namespace BarAssistant\Domain\PartyMode;

use InvalidArgumentException;

/**
 * The code that is needed to leave party mode. Only its hash is kept, so it can be checked but not read back.
 */
final readonly class PartyModePin
{
    public const string PATTERN = '/^[0-9]{4,8}$/D';

    private function __construct(public string $hash)
    {
    }

    public static function fromPlain(#[\SensitiveParameter] string $pin): self
    {
        if (preg_match(self::PATTERN, $pin) !== 1) {
            throw new InvalidArgumentException('PIN must have 4 to 8 digits');
        }

        return new self(password_hash($pin, PASSWORD_BCRYPT));
    }

    public static function fromHash(string $hash): self
    {
        return new self($hash);
    }

    public function matches(#[\SensitiveParameter] string $pin): bool
    {
        return password_verify($pin, $this->hash);
    }

    public function equals(self $other): bool
    {
        return $this->hash === $other->hash;
    }
}
