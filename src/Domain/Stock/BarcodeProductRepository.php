<?php

declare(strict_types=1);

namespace BarAssistant\Domain\Stock;

use BarAssistant\Domain\Bar\BarId;

interface BarcodeProductRepository
{
    public function findByBarcode(BarId $barId, Barcode $barcode): ?BarcodeProduct;

    /**
     * Replaces the product when the bar already knows the barcode
     */
    public function save(BarId $barId, BarcodeProduct $product): void;
}
