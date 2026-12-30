<?php

declare(strict_types=1);

namespace BarAssistant\Domain\Stock;

use BarAssistant\Domain\Bar\BarId;

interface StockChangeRepository
{
    public function findLast(BarId $barId): ?StockChange;

    public function add(BarId $barId, StockChange $change): void;

    public function delete(BarId $barId, StockChangeId $id): void;

    /**
     * Delete all changes except the latest ones
     */
    public function keepLatest(BarId $barId, int $count): void;
}
