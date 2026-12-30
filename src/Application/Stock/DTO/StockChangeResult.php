<?php

declare(strict_types=1);

namespace BarAssistant\Application\Stock\DTO;

use BarAssistant\Domain\Stock\StockChange;

final readonly class StockChangeResult
{
    /**
     * @param string $source How the stock was changed, see StockMovementSource
     */
    public function __construct(
        public string $id,
        public string $source,
    ) {
    }

    public static function fromDomain(StockChange $change): self
    {
        return new self(id: $change->id->value, source: $change->source->value);
    }
}
