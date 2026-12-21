<?php

namespace Tests\Unit;

use App\Services\Auth\TotpService;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TotpServiceTest extends TestCase
{
    /** Secreto ASCII "12345678901234567890" de los vectores de prueba de la RFC 6238, en base32. */
    private const RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    private TotpService $totp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->totp = new TotpService();
    }

    /**
     * RFC 6238, Apéndice B (SHA-1). Los valores de 8 dígitos publicados se truncan a 6.
     *
     * @return array<string, array{int, string}>
     */
    public static function rfcVectors(): array
    {
        return [
            't=59' => [59, '287082'],
            't=1111111109' => [1111111109, '081804'],
            't=1111111111' => [1111111111, '050471'],
            't=1234567890' => [1234567890, '005924'],
            't=2000000000' => [2000000000, '279037'],
            't=20000000000' => [20000000000, '353130'],
        ];
    }

    #[DataProvider('rfcVectors')]
    public function test_genera_los_codigos_de_la_rfc_6238(int $timestamp, string $esperado): void
    {
        $this->assertSame($esperado, $this->totp->codeAt(self::RFC_SECRET, $timestamp));
    }

    public function test_verify_acepta_el_codigo_vigente_y_devuelve_su_intervalo(): void
    {
        $step = $this->totp->verify(self::RFC_SECRET, '287082', null, 59);

        $this->assertSame(1, $step);
    }

    public function test_verify_tolera_un_intervalo_de_desfase_de_reloj(): void
    {
        // Código del intervalo 1 (t=59) presentado cuando el servidor está en el intervalo 2 (+1 paso) o intervalo 0 (-1 paso).
        $this->assertSame(1, $this->totp->verify(self::RFC_SECRET, '287082', null, 89));
        $this->assertSame(1, $this->totp->verify(self::RFC_SECRET, '287082', null, 29));
    }

    public function test_base32_normaliza_minusculas_espacios_y_padding_igual(): void
    {
        $dirtySecret = 'gezd gnbv gy3t qojq gezd gnbv gy3t qojq====';

        $this->assertSame('287082', $this->totp->codeAt($dirtySecret, 59));
        $this->assertSame(1, $this->totp->verify($dirtySecret, '287082', null, 59));
    }

    public function test_verify_rechaza_codigos_fuera_de_la_ventana(): void
    {
        // Dos intervalos (60 s) después ya no es aceptable.
        $this->assertNull($this->totp->verify(self::RFC_SECRET, '287082', null, 59 + 90));
    }

    public function test_verify_rechaza_reutilizar_un_intervalo_ya_consumido(): void
    {
        $this->assertNull($this->totp->verify(self::RFC_SECRET, '287082', 1, 59));
    }

    public function test_verify_rechaza_formatos_invalidos(): void
    {
        foreach (['', '12345', '1234567', 'abcdef', '28708 ', '287 082'] as $code) {
            $this->assertNull($this->totp->verify(self::RFC_SECRET, $code, null, 59), "Aceptó '{$code}'");
        }
    }

    public function test_el_secreto_generado_es_base32_de_160_bits_y_unico(): void
    {
        $a = $this->totp->generateSecret();
        $b = $this->totp->generateSecret();

        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $a);
        $this->assertNotSame($a, $b);
    }

    public function test_un_secreto_generado_verifica_su_propio_codigo(): void
    {
        $secret = $this->totp->generateSecret();
        $now = 1_800_000_000;

        $this->assertNotNull($this->totp->verify($secret, $this->totp->codeAt($secret, $now), null, $now));
    }

    public function test_la_uri_de_aprovisionamiento_sigue_el_formato_estandar(): void
    {
        $uri = $this->totp->provisioningUri('JBSWY3DPEHPK3PXP', 'ana@empresa.com');

        $this->assertStringStartsWith('otpauth://totp/Senselab:ana%40empresa.com?', $uri);
        $this->assertStringContainsString('secret=JBSWY3DPEHPK3PXP', $uri);
        $this->assertStringContainsString('issuer=Senselab', $uri);
        $this->assertStringContainsString('digits=6', $uri);
        $this->assertStringContainsString('period=30', $uri);
    }

    public function test_un_secreto_con_caracteres_no_base32_lanza_excepcion(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->totp->codeAt('NO-ES-BASE32!', 59);
    }
}
