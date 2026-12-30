<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Stock;

use PHPUnit\Framework\TestCase;
use BarAssistant\Domain\Stock\Barcode;
use PHPUnit\Framework\Attributes\DataProvider;
use BarAssistant\Domain\Exception\DomainException;

final class BarcodeTest extends TestCase
{
    #[DataProvider('validBarcodes')]
    public function test_valid_barcodes(string $input, string $expected): void
    {
        $this->assertSame($expected, Barcode::fromString($input)->toString());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function validBarcodes(): array
    {
        return [
            'EAN-13' => ['4006381333931', '4006381333931'],
            'EAN-13 with spaces' => [' 4 006381 333931 ', '4006381333931'],
            'EAN-8' => ['73513537', '73513537'],
            'UPC-A gets a leading zero' => ['036000291452', '0036000291452'],
        ];
    }

    #[DataProvider('invalidBarcodes')]
    public function test_invalid_barcodes_are_rejected(string $input): void
    {
        $this->expectException(DomainException::class);

        Barcode::fromString($input);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidBarcodes(): array
    {
        return [
            'empty' => [''],
            'one wrong digit' => ['4006381333932'],
            'two digits swapped' => ['4006381339331'],
            'too short' => ['400638133'],
            'too long' => ['40063813339310'],
            'letters' => ['400638133393A'],
        ];
    }

    public function test_upc_and_ean_of_the_same_product_are_equal(): void
    {
        $this->assertTrue(Barcode::fromString('036000291452')->equals(Barcode::fromString('0036000291452')));
        $this->assertFalse(Barcode::fromString('036000291452')->equals(Barcode::fromString('4006381333931')));
    }
}
