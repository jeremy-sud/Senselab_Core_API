<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Money;

use App\Support\Money\BcMath;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class BcMathTest extends TestCase
{
    #[Test]
    public function decimal_normalizes_null_empty_int_float_and_high_precision_strings(): void
    {
        $this->assertSame('0.00', BcMath::decimal(null));
        $this->assertSame('0.0000', BcMath::decimal('', 4));
        $this->assertSame('42.00', BcMath::decimal(42));
        $this->assertSame('9007199254740993.00', BcMath::decimal(9007199254740993, 2));
        $this->assertSame('-7.000', BcMath::decimal(-7, 3));
        $this->assertSame('1234567890123456.78', BcMath::decimal(' 1234567890123456.789 ', 2));
        $this->assertSame('0.0100', BcMath::decimal('1e-2', 4));
        $this->assertSame('150.00', BcMath::decimal('1.5E+2', 2));
        $this->assertSame('12.35', BcMath::decimal(12.345, 2));
        $this->assertSame('0.00', BcMath::decimal('no-numerico', 2));
    }

    #[Test]
    public function round_applies_half_away_from_zero_without_negative_zero(): void
    {
        $this->assertSame('10.13', BcMath::round('10.125'));
        $this->assertSame('10.12', BcMath::round('10.124', 2));
        $this->assertSame('-10.13', BcMath::round('-10.125', 2));
        $this->assertSame('-10.12', BcMath::round('-10.124', 2));
        $this->assertSame('0.00', BcMath::round('-0.001', 2));
        $this->assertSame('0.00', BcMath::round('0.000', 2));
        $this->assertSame('1.235', BcMath::round('1.2345', 3));
    }

    #[Test]
    public function abs_returns_non_negative_decimal_at_requested_scale(): void
    {
        $this->assertSame('12.34', BcMath::abs('-12.34'));
        $this->assertSame('12.34', BcMath::abs('12.34', 2));
        $this->assertSame('0.00', BcMath::abs('-0.00', 2));
        $this->assertSame('99.1234', BcMath::abs('-99.1234', 4));
    }
}
