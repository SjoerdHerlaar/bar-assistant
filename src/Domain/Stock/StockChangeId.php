<?php

declare(strict_types=1);

namespace BarAssistant\Domain\Stock;

use Symfony\Component\Uid\Ulid;

final readonly class StockChangeId
{
    private function __construct(public string $value)
    {
    }

    public static function create(): self
    {
        return new self(Ulid::generate());
    }

    public static function createFrom(string $value): self
    {
        return new self($value);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
