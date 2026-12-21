<?php

declare(strict_types=1);

namespace Tests\Unit\Rules;

use App\Rules\CrIdentificacion;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CrIdentificacionTest extends TestCase
{
    #[Test]
    public function validates_all_six_dgt_identification_formats_and_text_aliases(): void
    {
        $validCases = [
            ['01', '1-1234-5678'],
            ['fisica', '112345678'],
            ['02', '3-101-123456'],
            ['juridica', '3101123456'],
            ['03', '12345678901'],
            ['dimex', '123456789012'],
            ['04', '1234567890'],
            ['nite', '1234-5678-90'],
            ['05', 'AB123456789012345678'],
            ['extranjero', 'X'],
            ['06', 'NC-2026-0001'],
            ['no_contribuyente', 'A1B2C3'],
        ];

        foreach ($validCases as [$tipo, $value]) {
            $errors = [];
            $rule = new CrIdentificacion($tipo);
            $rule->validate('identificacion', $value, static function (string $msg) use (&$errors): void {
                $errors[] = $msg;
            });

            $this->assertSame([], $errors, "Expected tipo={$tipo} value={$value} to pass");
        }
    }

    #[Test]
    public function rejects_non_string_and_invalid_formats_with_expected_messages(): void
    {
        $nonStringErrors = [];
        (new CrIdentificacion('01'))->validate('identificacion', 123456789, static function (string $msg) use (&$nonStringErrors): void {
            $nonStringErrors[] = $msg;
        });
        $this->assertSame(['El :attribute debe ser una cadena de texto.'], $nonStringErrors);

        $invalidCases = [
            ['01', '12345678', 'cédula física (9 dígitos)'],
            ['01', '1234567890', 'cédula física (9 dígitos)'],
            ['02', '2101123456', 'cédula jurídica (10 dígitos, inicia con 3)'],
            ['02', '310112345', 'cédula jurídica (10 dígitos, inicia con 3)'],
            ['03', '1234567890', 'DIMEX (11-12 dígitos)'],
            ['03', '1234567890123', 'DIMEX (11-12 dígitos)'],
            ['04', '123456789', 'NITE (10 dígitos)'],
            ['05', 'AB1234567890123456789', 'Extranjero No Domiciliado'],
            ['05', 'AB@123', 'Extranjero No Domiciliado'],
            ['06', '', 'No Contribuyente'],
        ];

        foreach ($invalidCases as [$tipo, $value, $expectedLabel]) {
            $errors = [];
            (new CrIdentificacion($tipo))->validate('identificacion', $value, static function (string $msg) use (&$errors): void {
                $errors[] = $msg;
            });

            $this->assertCount(1, $errors, "Expected tipo={$tipo} value={$value} to fail");
            $this->assertStringContainsString($expectedLabel, $errors[0]);
        }
    }

    #[Test]
    public function skips_validation_when_type_is_unknown_or_missing_and_resolves_from_request(): void
    {
        $errors = [];
        (new CrIdentificacion('99'))->validate('identificacion', 'anything', static function (string $msg) use (&$errors): void {
            $errors[] = $msg;
        });
        $this->assertSame([], $errors);

        $missingErrors = [];
        (new CrIdentificacion())->validate('identificacion', 'anything', static function (string $msg) use (&$missingErrors): void {
            $missingErrors[] = $msg;
        });
        $this->assertSame([], $missingErrors);

        request()->merge(['tipo_identificacion' => 'fisica']);
        $reqErrors = [];
        (new CrIdentificacion())->validate('identificacion', '12345', static function (string $msg) use (&$reqErrors): void {
            $reqErrors[] = $msg;
        });
        $this->assertCount(1, $reqErrors);
        $this->assertStringContainsString('cédula física (9 dígitos)', $reqErrors[0]);

        // Constructor explicit type takes precedence over request input
        $explicitErrors = [];
        (new CrIdentificacion('02'))->validate('identificacion', '3101123456', static function (string $msg) use (&$explicitErrors): void {
            $explicitErrors[] = $msg;
        });
        $this->assertSame([], $explicitErrors);
    }
}
