<?php

declare(strict_types=1);

namespace App\Services\Hacienda\Xml;

use App\Exceptions\HaciendaException;
use App\Models\FeCertificadoDigital;
use Carbon\Carbon;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Cargador y validador de certificados PKCS#12 (.p12) de Hacienda CR (FASE 61.4).
 *
 * Soporta certificados legacy RC2-40-CBC bajo OpenSSL 3.x mediante `proc_open`
 * con contraseña entregada por descriptor `fd:3` (nunca en CLI ni /proc).
 */
class Pkcs12CertificateLoader
{
    /**
     * Cargar y validar certificado digital con verificación explícita de tenant.
     *
     * @return array{certificado: FeCertificadoDigital, certData: array<string, mixed>, privateKey: string}
     * @throws HaciendaException
     */
    public function load(int $certificadoId, ?int $empresaId = null): array
    {
        if ($empresaId !== null) {
            $certificado = FeCertificadoDigital::withoutGlobalScopes()
                ->where('id', $certificadoId)
                ->where('empresa_id', $empresaId)
                ->first();
        } else {
            $certificado = FeCertificadoDigital::find($certificadoId);
        }

        if (!$certificado) {
            throw HaciendaException::certificadoNoEncontrado($certificadoId);
        }

        if (!$certificado->activo) {
            throw HaciendaException::certificadoInactivo();
        }

        if ($certificado->vencido) {
            throw HaciendaException::certificadoVencido(
                $certificado->fecha_vencimiento?->format('d/m/Y') ?? 'desconocida'
            );
        }

        if ($certificado->proximo_vencer) {
            Log::warning('Certificado digital próximo a vencer', [
                'certificado_id' => $certificadoId,
                'fecha_vencimiento' => $certificado->fecha_vencimiento?->format('d/m/Y'),
                'dias_restantes' => $certificado->dias_restantes,
            ]);
        }

        if (!Storage::exists($certificado->ruta_archivo)) {
            throw HaciendaException::certificadoArchivoNoEncontrado($certificado->ruta_archivo);
        }

        $certs = $this->leerCertificadoP12($certificado);

        return [
            'certificado' => $certificado,
            'certData' => $certs,
            'privateKey' => (string) $certs['pkey'],
        ];
    }

    /**
     * @return array<string, mixed>
     * @throws HaciendaException
     */
    protected function leerCertificadoP12(FeCertificadoDigital $certificado): array
    {
        $rutaCompleta = Storage::path($certificado->ruta_archivo);

        if (!file_exists($rutaCompleta)) {
            throw HaciendaException::certificadoArchivoNoEncontrado($rutaCompleta);
        }

        $p12Content = file_get_contents($rutaCompleta);
        if ($p12Content === false) {
            throw HaciendaException::certificadoLecturaError();
        }

        $password = $this->desencriptarPassword($certificado);

        $certs = [];
        $success = @openssl_pkcs12_read($p12Content, $certs, $password);

        if (!$success) {
            Log::warning('openssl_pkcs12_read falló, intentando conversión legacy→modern', [
                'certificado_id' => $certificado->id,
                'openssl_error' => openssl_error_string(),
            ]);

            $convertedP12 = $this->convertirP12Legacy($rutaCompleta, $password);
            if ($convertedP12 !== null) {
                $certs = [];
                $success = @openssl_pkcs12_read($convertedP12, $certs, $password);
            }
        }

        if (!$success) {
            throw HaciendaException::certificadoPasswordError(
                'Error al leer el certificado .p12. Verifica que la contraseña sea correcta. ' .
                'Error OpenSSL: ' . (openssl_error_string() ?: 'sin detalle')
            );
        }

        if (!isset($certs['pkey']) || !isset($certs['cert'])) {
            throw HaciendaException::certificadoParseError(
                'El certificado .p12 no contiene la clave privada o el certificado público'
            );
        }

        $this->validarInformacionCertificado($certificado, (string) $certs['cert']);

        Log::debug('Certificado .p12 cargado correctamente', [
            'certificado_id' => $certificado->id,
            'tiene_clave_privada' => isset($certs['pkey']),
            'tiene_certificado' => isset($certs['cert']),
            'tiene_cadena' => isset($certs['extracerts']),
        ]);

        return $certs;
    }

    /**
     * Validar información del certificado X.509 y sincronizar metadatos en BD.
     *
     * @throws HaciendaException
     */
    protected function validarInformacionCertificado(FeCertificadoDigital $certificado, string $certPem): void
    {
        $certData = openssl_x509_parse($certPem);

        if ($certData === false) {
            throw HaciendaException::certificadoParseError('Error al parsear el certificado X.509');
        }

        $validFrom = Carbon::createFromTimestamp((int) $certData['validFrom_time_t']);
        $validTo = Carbon::createFromTimestamp((int) $certData['validTo_time_t']);
        $now = Carbon::now();

        if ($now->isBefore($validFrom)) {
            throw HaciendaException::certificadoParseError(
                'El certificado aún no es válido. Será válido desde: ' . $validFrom->format('d/m/Y H:i:s')
            );
        }

        if ($now->isAfter($validTo)) {
            throw HaciendaException::certificadoVencido($validTo->format('d/m/Y H:i:s'));
        }

        $actualizaciones = [];
        $serial = (string) ($certData['serialNumber'] ?? '');
        $emisor = (string) ($certData['issuer']['CN'] ?? $certData['issuer']['O'] ?? 'Desconocido');
        $sujeto = (string) ($certData['subject']['CN'] ?? $certData['subject']['O'] ?? 'Desconocido');

        if (!$certificado->numero_serie || $certificado->numero_serie !== $serial) {
            $actualizaciones['numero_serie'] = $serial;
        }

        if (!$certificado->emisor || $certificado->emisor !== $emisor) {
            $actualizaciones['emisor'] = $emisor;
        }

        if (!$certificado->sujeto || $certificado->sujeto !== $sujeto) {
            $actualizaciones['sujeto'] = $sujeto;
        }

        if (!$certificado->fecha_emision || $certificado->fecha_emision->ne($validFrom)) {
            $actualizaciones['fecha_emision'] = $validFrom;
        }

        if (!$certificado->fecha_vencimiento || $certificado->fecha_vencimiento->ne($validTo)) {
            $actualizaciones['fecha_vencimiento'] = $validTo;
        }

        if ($actualizaciones !== []) {
            $certificado->update($actualizaciones);

            Log::info('Información del certificado actualizada en BD', [
                'certificado_id' => $certificado->id,
                'campos_actualizados' => array_keys($actualizaciones),
            ]);
        }
    }

    /**
     * Convertir certificado .p12 legacy (RC2-40-CBC / 3DES) a PKCS#12 moderno AES-256
     * usando `openssl pkcs12 -legacy` por `proc_open` con contraseña entregada vía pipe fd:3.
     */
    protected function convertirP12Legacy(string $rutaP12, string $password): ?string
    {
        if (!file_exists($rutaP12) || !is_readable($rutaP12)) {
            Log::error('Archivo .p12 no encontrado o no es legible', ['ruta' => $rutaP12]);

            return null;
        }

        try {
            $cmd = [
                'openssl',
                'pkcs12',
                '-legacy',
                '-in',
                $rutaP12,
                '-nodes',
                '-passin',
                'fd:3',
            ];

            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
                3 => ['pipe', 'r'],
            ];

            $process = @proc_open($cmd, $descriptors, $pipes);
            if (!is_resource($process)) {
                Log::error('No se pudo iniciar proceso openssl pkcs12 -legacy');

                return null;
            }

            fclose($pipes[0]);
            fwrite($pipes[3], $password . "\n");
            fclose($pipes[3]);

            $pemOutput = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);

            $exitCode = proc_close($process);

            if ($exitCode !== 0 || !is_string($pemOutput) || $pemOutput === '') {
                Log::error('Conversión openssl pkcs12 -legacy falló', [
                    'exit_code' => $exitCode,
                    'stderr' => is_string($stderr) ? trim($stderr) : '',
                ]);

                return null;
            }

            if (!preg_match('/-----BEGIN CERTIFICATE-----.*?-----END CERTIFICATE-----/s', $pemOutput, $certMatch)) {
                Log::error('Bundle PEM extraído no contiene bloque CERTIFICATE');

                return null;
            }

            if (!preg_match('/-----BEGIN [A-Z ]*PRIVATE KEY-----.*?-----END [A-Z ]*PRIVATE KEY-----/s', $pemOutput, $keyMatch)) {
                Log::error('Bundle PEM extraído no contiene bloque PRIVATE KEY');

                return null;
            }

            $newP12 = '';
            $exportSuccess = openssl_pkcs12_export(
                $certMatch[0],
                $newP12,
                $keyMatch[0],
                $password,
                [
                    'friendly_name' => 'Certificado Digital Hacienda',
                    'encrypting_algorithm' => OPENSSL_CIPHER_AES_256_CBC,
                ]
            );

            if (!$exportSuccess) {
                Log::error('No se pudo re-exportar certificado moderno AES-256', [
                    'error' => openssl_error_string(),
                ]);

                return null;
            }

            return $newP12;
        } catch (\Throwable $e) {
            Log::error('Error durante conversión de certificado legacy', [
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Desencriptar password del certificado usando exclusivamente Laravel Crypt (AES-256).
     *
     * @throws HaciendaException
     */
    protected function desencriptarPassword(FeCertificadoDigital $certificado): string
    {
        try {
            $password = (string) ($certificado->getAttribute('password_encrypted') ?? '');
        } catch (\Throwable $e) {
            if ($e instanceof DecryptException) {
                throw HaciendaException::certificadoPasswordError(
                    'No se pudo desencriptar la contraseña del certificado (debe estar cifrada con Crypt).'
                );
            }

            throw $e;
        }

        if ($password === '') {
            throw HaciendaException::certificadoPasswordError(
                'El certificado no tiene contraseña configurada'
            );
        }

        return $password;
    }
}
