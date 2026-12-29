<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Tax;

use App\Services\Tax\TaxCurrencyConverter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(TaxCurrencyConverter::class)]
class TaxCurrencyConverterTest extends TestCase
{
    private TaxCurrencyConverter $converter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->converter = new TaxCurrencyConverter();
    }

    #[Test]
    public function neutralizes_csv_formula_injection_prefixes(): void
    {
        $this->assertSame("'=CMD|' /C calc'!A0", $this->converter->sanitizeCsvCell("=CMD|' /C calc'!A0"));
        $this->assertSame("'+1+2", $this->converter->sanitizeCsvCell('+1+2'));
        $this->assertSame("'-100", $this->converter->sanitizeCsvCell('-100'));
        $this->assertSame("'@SUM(A1:A2)", $this->converter->sanitizeCsvCell('@SUM(A1:A2)'));
        $this->assertSame('Proveedor Seguro S.A.', $this->converter->sanitizeCsvCell('Proveedor Seguro S.A.'));
        $this->assertSame('', $this->converter->sanitizeCsvCell(''));
    }

    #[Test]
    public function converts_foreign_currency_amounts_to_crc_with_bcmath_precision(): void
    {
        $this->assertSame('51500.00', $this->converter->convertirACrc('100.00', '515.00000'));
        $this->assertSame('12345.68', $this->converter->convertirACrc('12345.678', '1.00000'));
    }

    #[Test]
    public function identifies_credit_note_document_types(): void
    {
        $this->assertTrue($this->converter->esNotaCredito('03'));
        $this->assertTrue($this->converter->esNotaCredito('Nota de Crédito'));
        $this->assertFalse($this->converter->esNotaCredito('01'));
    }
}
