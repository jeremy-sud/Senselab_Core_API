<?php

declare(strict_types=1);

namespace Tests\Unit\Rules;

use App\Rules\CrTelefono;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class CrTelefonoTest extends TestCase
{
    #[Test]
    public function accepts_valid_costa_rica_phone_formats(): void
    {
        $rule = new CrTelefono();

        foreach ([
            '22223333',
            '88887777',
            '2222-3333',
            '(2222) 3333',
            '+50622223333',
            '+506 8888-7777',
            '+506 (4000) 1234',
        ] as $phone) {
            $errors = [];
            $rule->validate('telefono', $phone, static function (string $msg) use (&$errors): void {
                $errors[] = $msg;
            });

            $this->assertSame([], $errors, "Phone {$phone} should be valid");
        }
    }

    #[Test]
    public function rejects_non_string_and_invalid_phone_numbers(): void
    {
        $rule = new CrTelefono();

        $nonStringErrors = [];
        $rule->validate('telefono', 88887777, static function (string $msg) use (&$nonStringErrors): void {
            $nonStringErrors[] = $msg;
        });
        $this->assertSame(['El :attribute debe ser una cadena de texto.'], $nonStringErrors);

        foreach ([
            '12345678',      // starts with 1 (invalid)
            '92345678',      // starts with 9 (invalid)
            '2222333',       // 7 digits
            '222233334',     // 9 digits
            '+50722223333',  // wrong country prefix
            '50622223333',   // missing + before 506
            'abcd1234',
        ] as $invalid) {
            $errors = [];
            $rule->validate('telefono', $invalid, static function (string $msg) use (&$errors): void {
                $errors[] = $msg;
            });

            $this->assertCount(1, $errors, "Phone {$invalid} should fail");
            $this->assertStringContainsString('teléfono costarricense válido', $errors[0]);
        }
    }
}
