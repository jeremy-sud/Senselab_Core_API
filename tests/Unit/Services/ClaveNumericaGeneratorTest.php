<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\Hacienda\ClaveNumericaGenerator;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Tests para ClaveNumericaGenerator
 *
 * Valida:
 * - Generación correcta de clave numérica 50 posiciones
 * - Formato de cada segmento y limpieza de caracteres no numéricos
 * - Validación de claves existentes y bordes de fecha/país/situación
 * - Extracción completa de información
 * - Generación múltiple y límites de cantidad
 */
class ClaveNumericaGeneratorTest extends TestCase
{
    protected ClaveNumericaGenerator $generator;

    protected function setUp(): void
    {
        parent::setUp();
        Log::spy();
        $this->generator = new ClaveNumericaGenerator();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function puede_generar_clave_numerica_valida(): void
    {
        $fecha = Carbon::parse('2025-11-26');
        $cedula = '310112345678';
        $consecutivo = '1';
        $situacion = '1';

        $clave = $this->generator->generar($fecha, $cedula, $consecutivo, $situacion);

        $this->assertSame(50, strlen($clave));
        $this->assertMatchesRegularExpression('/^\d{50}$/', $clave);
        $this->assertSame('506', substr($clave, 0, 3));
        $this->assertSame('261125', substr($clave, 3, 6));
        $this->assertSame('310112345678', substr($clave, 9, 12));
        $this->assertSame('00000000000000000001', substr($clave, 21, 20));
        $this->assertSame('1', substr($clave, 41, 1));

        $codigoSeguridad = substr($clave, 42, 8);
        $this->assertSame(8, strlen($codigoSeguridad));
        $this->assertMatchesRegularExpression('/^[1-9]\d{7}$/', $codigoSeguridad);
        $this->assertGreaterThanOrEqual(10000000, (int) $codigoSeguridad);
        $this->assertLessThanOrEqual(99999999, (int) $codigoSeguridad);

        Log::shouldHaveReceived('debug')->with('Clave numérica generada', [
            'clave' => $clave,
            'fecha' => '26/11/2025',
            'cedula' => '3101****78',
            'consecutivo' => '1',
            'situacion' => '1',
        ]);
    }

    #[Test]
    public function usa_situacion_normal_por_defecto_y_limpia_caracteres_no_numericos(): void
    {
        $fecha = Carbon::parse('2025-11-26');
        $clave = $this->generator->generar($fecha, '3-101-123456-78', '001-00001-01-0000000009');

        $this->assertSame(50, strlen($clave));
        $this->assertSame('310112345678', substr($clave, 9, 12));
        $this->assertSame('00100001010000000009', substr($clave, 21, 20));
        $this->assertSame('1', substr($clave, 41, 1));
    }

    #[Test]
    public function acepta_fecha_limite_exacta_hoy_y_diez_anos_atras(): void
    {
        $ahora = Carbon::parse('2025-11-26 12:00:00');
        Carbon::setTestNow($ahora);

        $claveHoy = $this->generator->generar($ahora->copy(), '310112345678', '1', '1');
        $this->assertSame('261125', substr($claveHoy, 3, 6));

        $claveDiezAnosExactos = $this->generator->generar(
            $ahora->copy()->subYears(10),
            '310112345678',
            '12345678901234567890',
            '1'
        );
        $this->assertSame('261115', substr($claveDiezAnosExactos, 3, 6));
        $this->assertSame('12345678901234567890', substr($claveDiezAnosExactos, 21, 20));
    }

    #[Test]
    public function valida_clave_correctamente(): void
    {
        foreach (['1', '2', '3'] as $situacion) {
            $claveValida = '50626112531011234567800100001010000000001' . $situacion . '54489877';

            $resultado = $this->generator->validar($claveValida);

            $this->assertIsArray($resultado);
            $this->assertTrue($resultado['valido']);
            $this->assertSame([], $resultado['errores']);
        }
    }

    #[Test]
    public function valida_fechas_limite_y_ano_bisiesto(): void
    {
        $fechasValidas = [
            '010125', // dia = 1, mes = 1
            '311225', // dia = 31, mes = 12
            '290212', // año bisiesto 2012 (si muta offset año a '2', 2002 falla)
            '290224', // año bisiesto 2024
            '290200', // año bisiesto 2000
        ];

        foreach ($fechasValidas as $fecha) {
            $clave = '506' . $fecha . '31011234567800100001010000000001154489877';
            $resultado = $this->generator->validar($clave);

            $this->assertIsArray($resultado);
            $this->assertTrue($resultado['valido'], "La fecha {$fecha} debería ser válida");
            $this->assertSame([], $resultado['errores']);
        }

        $fechasInvalidas = [
            '001125', // dia = 0
            '321125', // dia = 32
            '260025', // mes = 0
            '261325', // mes = 13
            '310425', // abril tiene 30 días
            '290225', // 2025 no es bisiesto
        ];

        foreach ($fechasInvalidas as $fecha) {
            $clave = '506' . $fecha . '31011234567800100001010000000001154489877';
            $resultado = $this->generator->validar($clave);

            $this->assertIsArray($resultado);
            $this->assertFalse($resultado['valido'], "La fecha {$fecha} debería ser inválida");
            $this->assertSame(['Formato de fecha inválido'], $resultado['errores']);
        }
    }

    #[Test]
    public function detecta_clave_invalida_por_longitud(): void
    {
        foreach ([str_repeat('5', 49), str_repeat('5', 51), '123456789'] as $claveInvalida) {
            $resultado = $this->generator->validar($claveInvalida);

            $this->assertIsArray($resultado);
            $this->assertFalse($resultado['valido']);
            $this->assertSame(['La clave debe tener exactamente 50 caracteres'], $resultado['errores']);
        }
    }

    #[Test]
    public function detecta_clave_invalida_por_formato(): void
    {
        $claveInvalida = 'ABCDEFGHIJ' . str_repeat('0', 40);

        $resultado = $this->generator->validar($claveInvalida);

        $this->assertIsArray($resultado);
        $this->assertFalse($resultado['valido']);
        $this->assertSame(['La clave debe contener solo números'], $resultado['errores']);
    }

    #[Test]
    public function detecta_clave_corta_y_no_numerica_con_ambos_errores(): void
    {
        $resultado = $this->generator->validar('ABC123');

        $this->assertIsArray($resultado);
        $this->assertFalse($resultado['valido']);
        $this->assertSame([
            'La clave debe tener exactamente 50 caracteres',
            'La clave debe contener solo números',
        ], $resultado['errores']);
    }

    #[Test]
    public function detecta_pais_invalido(): void
    {
        $claveInvalida = '50726112531011234567800100001010000000001154489877';

        $resultado = $this->generator->validar($claveInvalida);

        $this->assertIsArray($resultado);
        $this->assertFalse($resultado['valido']);
        $this->assertSame(['Código de país inválido'], $resultado['errores']);
    }

    #[Test]
    public function detecta_situacion_invalida_en_validacion(): void
    {
        foreach (['0', '4', '9'] as $situacionInvalida) {
            $claveInvalida = '50626112531011234567800100001010000000001' . $situacionInvalida . '54489877';
            $resultado = $this->generator->validar($claveInvalida);

            $this->assertIsArray($resultado);
            $this->assertFalse($resultado['valido']);
            $this->assertSame(['Código de situación inválido'], $resultado['errores']);
        }
    }

    #[Test]
    public function extrae_informacion_correctamente(): void
    {
        $situaciones = [
            '1' => 'Normal',
            '2' => 'Contingencia',
            '3' => 'Sin internet',
        ];

        foreach ($situaciones as $codigo => $nombreEsperado) {
            $clave = '50626112500000000012300000000000000000045' . $codigo . '54489877';

            $info = $this->generator->extraerInformacion($clave);

            $this->assertSame($clave, $info['clave_completa']);
            $this->assertSame('506', $info['pais']);
            $this->assertSame('Costa Rica', $info['pais_nombre']);
            $this->assertSame('261125', $info['fecha']);
            $this->assertInstanceOf(Carbon::class, $info['fecha_emision']);
            $this->assertSame('2025-11-26 00:00:00', $info['fecha_emision']->format('Y-m-d H:i:s'));
            $this->assertSame('26/11/2025', $info['fecha_emision_str']);
            $this->assertSame('000000000123', $info['cedula']);
            $this->assertSame('123', $info['cedula_emisor_sin_padding']);
            $this->assertSame('00000000000000000045', $info['consecutivo']);
            $this->assertSame('45', $info['consecutivo_sin_padding']);
            $this->assertSame((string) $codigo, $info['situacion']);
            $this->assertSame($nombreEsperado, $info['situacion_nombre']);
            $this->assertSame('54489877', $info['codigo_seguridad']);
        }
    }

    #[Test]
    public function extraer_informacion_rechaza_clave_invalida(): void
    {
        try {
            $this->generator->extraerInformacion('short');
            $this->fail('Debió lanzar InvalidArgumentException para clave corta');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame('Clave numérica inválida: Clave inválida', $e->getMessage());
        }

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Clave numérica inválida: Clave inválida');

        $this->generator->extraerInformacion('50726112531011234567800000000000000000001154489877');
    }

    #[Test]
    public function puede_generar_multiples_claves_consecutivas(): void
    {
        $fecha = Carbon::parse('2025-11-26');
        $cedula = '310112345678';
        $consecutivoInicio = '000-001';
        $cantidad = 5;
        $situacion = '2';

        $claves = $this->generator->generarMultiples(
            $fecha,
            $cedula,
            $consecutivoInicio,
            $cantidad,
            $situacion
        );

        $this->assertCount(5, $claves);
        $this->assertSame(5, count(array_unique($claves)));

        for ($i = 0; $i < $cantidad; $i++) {
            $consecutivoEsperado = str_pad((string) (1 + $i), 20, '0', STR_PAD_LEFT);
            $this->assertSame($consecutivoEsperado, substr($claves[$i], 21, 20));
            $this->assertSame('2', substr($claves[$i], 41, 1));
        }
    }

    #[Test]
    public function genera_multiples_en_los_limites_1_y_1000(): void
    {
        $fecha = Carbon::parse('2025-11-26');

        $una = $this->generator->generarMultiples($fecha, '310112345678', '10', 1);
        $this->assertCount(1, $una);
        $this->assertSame('00000000000000000010', substr($una[0], 21, 20));
        $this->assertSame('1', substr($una[0], 41, 1));

        $mil = $this->generator->generarMultiples($fecha, '310112345678', '1', 1000, '1');
        $this->assertCount(1000, $mil);
        $this->assertSame('00000000000000001000', substr($mil[999], 21, 20));
    }

    #[Test]
    public function rechaza_cantidad_cero_en_generar_multiples(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('No se pueden generar más de 1000 claves a la vez');

        $this->generator->generarMultiples(Carbon::now(), '310112345678', '1', 0, '1');
    }

    #[Test]
    public function rechaza_fecha_futura(): void
    {
        $ahora = Carbon::parse('2025-11-26 12:00:00');
        Carbon::setTestNow($ahora);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('La fecha no puede ser futura');

        $this->generator->generar($ahora->copy()->addSecond(), '310112345678', '1', '1');
    }

    #[Test]
    public function rechaza_fecha_muy_antigua(): void
    {
        $ahora = Carbon::parse('2025-11-26 12:00:00');
        Carbon::setTestNow($ahora);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('La fecha no puede ser mayor a 10 años atrás');

        $this->generator->generar($ahora->copy()->subYears(10)->subSecond(), '310112345678', '1', '1');
    }

    #[Test]
    public function rechaza_cedula_vacia_o_sin_digitos(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('La cédula del emisor no puede estar vacía');

        $this->generator->generar(Carbon::now(), '---abc---', '1', '1');
    }

    #[Test]
    public function rechaza_consecutivo_vacio_o_sin_digitos(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('El consecutivo no puede estar vacío');

        $this->generator->generar(Carbon::now(), '310112345678', '---', '1');
    }

    #[Test]
    public function rechaza_cedula_muy_larga(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('La cédula no puede exceder 12 dígitos');

        $cedulaLarga = '1234567890123'; // 13 dígitos
        $this->generator->generar(Carbon::now(), $cedulaLarga, '1', '1');
    }

    #[Test]
    public function rechaza_consecutivo_muy_largo(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('El consecutivo no puede exceder 20 dígitos');

        $consecutivoLargo = '123456789012345678901'; // 21 dígitos
        $this->generator->generar(Carbon::now(), '310112345678', $consecutivoLargo, '1');
    }

    #[Test]
    public function rechaza_situacion_invalida(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('La situación debe ser 1, 2 o 3');

        $this->generator->generar(Carbon::now(), '310112345678', '1', '5');
    }

    #[Test]
    public function formatea_cedula_con_padding(): void
    {
        $fecha = Carbon::parse('2025-11-26');
        $cedulaCorta = '123';

        $clave = $this->generator->generar($fecha, $cedulaCorta, '1', '1');

        $cedulaFormateada = substr($clave, 9, 12);
        $this->assertSame('000000000123', $cedulaFormateada);
    }

    #[Test]
    public function codigo_seguridad_es_aleatorio(): void
    {
        $fecha = Carbon::now();
        $cedula = '310112345678';

        $clave1 = $this->generator->generar($fecha, $cedula, '1', '1');
        $clave2 = $this->generator->generar($fecha, $cedula, '1', '1');

        $codigo1 = substr($clave1, 42, 8);
        $codigo2 = substr($clave2, 42, 8);

        $this->assertNotEquals($codigo1, $codigo2);
    }

    #[Test]
    public function situacion_normal_es_1(): void
    {
        $clave = $this->generator->generar(Carbon::now(), '310112345678', '1', '1');
        $this->assertSame('1', substr($clave, 41, 1));
    }

    #[Test]
    public function situacion_contingencia_es_2(): void
    {
        $clave = $this->generator->generar(Carbon::now(), '310112345678', '1', '2');
        $this->assertSame('2', substr($clave, 41, 1));
    }

    #[Test]
    public function situacion_sin_internet_es_3(): void
    {
        $clave = $this->generator->generar(Carbon::now(), '310112345678', '1', '3');
        $this->assertSame('3', substr($clave, 41, 1));
    }

    #[Test]
    public function no_genera_mas_de_1000_claves_multiples(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('No se pueden generar más de 1000 claves a la vez');

        $this->generator->generarMultiples(
            Carbon::now(),
            '310112345678',
            '1',
            1001,
            '1'
        );
    }
}
