<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Banking;

use App\Services\Banking\BankStatementCsvParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(BankStatementCsvParser::class)]
class BankStatementCsvParserTest extends TestCase
{
    private BankStatementCsvParser $parser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parser = new BankStatementCsvParser();
    }

    #[Test]
    public function normalizes_costa_rican_european_and_us_decimal_amounts_without_inflation(): void
    {
        $this->assertSame('1250.50', $this->parser->normalizarMonto('₡1.250,50'));
        $this->assertSame('1250.50', $this->parser->normalizarMonto('1250,50'));
        $this->assertSame('1250.50', $this->parser->normalizarMonto('$1,250.50'));
        $this->assertSame('-450.25', $this->parser->normalizarMonto('-450,25'));
        $this->assertSame('0.00', $this->parser->normalizarMonto(''));
    }

    #[Test]
    public function normalizes_latin_and_iso_bank_dates(): void
    {
        $this->assertSame('2026-12-15', $this->parser->normalizarFecha('15/12/2026'));
        $this->assertSame('2026-12-15', $this->parser->normalizarFecha('15/12/2026 14:30:00'));
        $this->assertSame('2026-12-15', $this->parser->normalizarFecha('15-12-2026'));
        $this->assertSame('2026-12-15', $this->parser->normalizarFecha('2026-12-15'));
    }

    #[Test]
    public function parses_semicolon_csv_with_bom_and_debit_credit_columns(): void
    {
        $csv = "\xEF\xBB\xBFfecha;referencia;descripcion;debito;credito\n"
            . "15/12/2026;SINPE-001;Pago cliente;0;1.250,50\n"
            . "16/12/2026;COM-002;Comision bancaria;250,00;0\n";

        $rows = $this->parser->parsearExtractoCsv($csv, 'BNCR');

        $this->assertCount(2, $rows);
        $this->assertSame('2026-12-15', $rows[0]['fecha']);
        $this->assertSame('transferencia_entrada', $rows[0]['tipo_movimiento']);
        $this->assertSame('1250.50', $rows[0]['monto']);
        $this->assertSame('comision', $rows[1]['tipo_movimiento']);
        $this->assertSame('250.00', $rows[1]['monto']);
    }
}
