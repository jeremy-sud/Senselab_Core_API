<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Usuario;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Spatie\Multitenancy\Jobs\NotTenantAware;

/**
 * Job para procesar importaciones CSV de forma asíncrona en streaming por chunks (FASE 51 — PERF-03).
 *
 * - Implementa NotTenantAware con binding explícito de tenant en try/finally.
 * - Lectura en streaming con fgetcsv() (sin cargar el archivo entero en RAM).
 * - Transacciones acotadas en chunks de 500 filas con upsert idempotente por clave natural.
 */
class ProcessImportJob implements ShouldQueue, NotTenantAware
{
    use Queueable;

    public int $tries = 3;

    public int $maxExceptions = 2;

    public int $timeout = 600; // 10 minutos

    /** @var array<int, int> */
    public array $backoff = [120, 300, 600];

    private const int CHUNK_SIZE = 500;

    /**
     * @param string $filePath Ruta relativa al archivo CSV en disco compartido
     * @param string $importType Tipo de importación (productos|clientes|proveedores)
     */
    public function __construct(
        public string $filePath,
        public string $importType,
        public int $empresaId,
        public ?int $userId = null,
        public ?string $disk = null,
    ) {
        $this->onQueue('imports');
    }

    public function handle(): void
    {
        $empresa = Empresa::findOrFail($this->empresaId);
        $empresa->makeCurrent();
        $diskName = $this->resolveStorageDisk();

        try {
            Log::info('ProcessImportJob: Iniciando importación en streaming', [
                'file_path' => $this->filePath,
                'disk' => $diskName,
                'import_type' => $this->importType,
                'empresa_id' => $this->empresaId,
                'user_id' => $this->userId,
            ]);

            if (! in_array($this->importType, ['productos', 'clientes', 'proveedores'], true)) {
                throw new \InvalidArgumentException("Tipo de importación no soportado: {$this->importType}");
            }

            $stream = Storage::disk($diskName)->readStream($this->filePath);
            if (! is_resource($stream)) {
                throw new \RuntimeException("No se pudo abrir el stream de importación: {$this->filePath}");
            }

            try {
                $result = $this->processCsvStream($stream, $empresa);
            } finally {
                fclose($stream);
            }

            Log::info('ProcessImportJob: Importación completada', [
                'empresa_id' => $this->empresaId,
                'import_type' => $this->importType,
                'imported' => $result['imported'],
                'errors' => count($result['errors']),
                'total' => $result['total'],
            ]);

            Storage::disk($diskName)->delete($this->filePath);

            if ($this->userId) {
                $user = Usuario::withoutGlobalScopes()
                    ->where('empresa_id', $this->empresaId)
                    ->find($this->userId);
                if ($user && $user->email) {
                    dispatch(new SendEmailJob(
                        to: $user->email,
                        subject: "Importación de {$this->importType} completada",
                        view: 'emails.imports.completed',
                        data: [
                            'user_name' => $user->nombre,
                            'import_type' => $this->importType,
                            'total' => $result['total'],
                            'imported' => $result['imported'],
                            'errors' => $result['errors'],
                        ]
                    ));
                }
            }
        } catch (\Throwable $e) {
            Log::error('ProcessImportJob: Error procesando importación', [
                'empresa_id' => $this->empresaId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        } finally {
            Empresa::forgetCurrent();
        }
    }

    /**
     * Procesa un stream CSV con fgetcsv() en chunks de 500 filas con commit independiente por chunk.
     *
     * @param resource $stream
     * @return array{imported: int, errors: array<int, string>, total: int}
     */
    protected function processCsvStream($stream, Empresa $empresa): array
    {
        $rawHeaders = fgetcsv($stream, 0, ',', '"', '\\');
        if (! is_array($rawHeaders) || ($rawHeaders === [null])) {
            return ['imported' => 0, 'errors' => ['Archivo CSV vacío o sin encabezados'], 'total' => 0];
        }

        // Eliminar BOM UTF-8 si está presente en el primer encabezado
        $headers = array_map(
            static fn (?string $header): string => trim(ltrim((string) $header, "\xEF\xBB\xBF")),
            $rawHeaders
        );

        $imported = 0;
        $total = 0;
        /** @var array<int, string> $errors */
        $errors = [];
        /** @var array<int, array{line: int, row: array<string, string>}> $chunk */
        $chunk = [];
        $lineNumber = 1;

        while (($data = fgetcsv($stream, 0, ',', '"', '\\')) !== false) {
            $lineNumber++;

            // Saltar líneas vacías
            if ($data === [null] || (count($data) === 1 && trim((string) $data[0]) === '')) {
                continue;
            }

            $total++;

            if (count($headers) !== count($data)) {
                $errors[] = "Línea {$lineNumber}: Número de columnas incorrecto";
                continue;
            }

            /** @var array<string, string> $row */
            $row = array_combine($headers, array_map(static fn (?string $v): string => trim((string) $v), $data));
            $chunk[] = ['line' => $lineNumber, 'row' => $row];

            if (count($chunk) >= self::CHUNK_SIZE) {
                $this->flushChunk($chunk, $empresa, $imported, $errors);
                $chunk = [];
            }
        }

        if ($chunk !== []) {
            $this->flushChunk($chunk, $empresa, $imported, $errors);
        }

        return [
            'imported' => $imported,
            'errors' => $errors,
            'total' => $total,
        ];
    }

    /**
     * @param array<int, array{line: int, row: array<string, string>}> $chunk
     * @param array<int, string> $errors
     */
    private function flushChunk(array $chunk, Empresa $empresa, int &$imported, array &$errors): void
    {
        DB::transaction(function () use ($chunk, $empresa, &$imported, &$errors): void {
            foreach ($chunk as $entry) {
                $line = $entry['line'];
                $row = $entry['row'];

                try {
                    match ($this->importType) {
                        'productos' => $this->upsertProducto($row, $empresa),
                        'clientes' => $this->upsertCliente($row, $empresa),
                        'proveedores' => $this->upsertProveedor($row, $empresa),
                        default => throw new \InvalidArgumentException("Tipo no soportado: {$this->importType}"),
                    };
                    $imported++;
                } catch (\Throwable $e) {
                    $errors[] = "Línea {$line}: " . $e->getMessage();
                }
            }
        });
    }

    /**
     * @param array<string, string> $row
     */
    private function upsertProducto(array $row, Empresa $empresa): void
    {
        $nombre = $row['nombre'] ?? '';
        if ($nombre === '') {
            throw new \InvalidArgumentException('El campo nombre es obligatorio');
        }

        $codigo = ($row['codigo'] ?? '') !== '' ? $row['codigo'] : null;

        $attributes = [
            'empresa_id' => $empresa->id,
            'codigo' => $codigo,
            'nombre' => $nombre,
            'descripcion' => ($row['descripcion'] ?? '') !== '' ? $row['descripcion'] : null,
            'precio_compra' => is_numeric($row['precio_compra'] ?? null) ? $row['precio_compra'] : '0.0000',
            'precio_venta' => is_numeric($row['precio_venta'] ?? null) ? $row['precio_venta'] : '0.00',
            'activo' => true,
            'eliminado' => false,
        ];

        if ($codigo !== null) {
            $existing = Producto::withoutGlobalScopes()
                ->where('empresa_id', $empresa->id)
                ->where('codigo', $codigo)
                ->where('eliminado', false)
                ->first();

            if ($existing !== null) {
                $existing->forceFill($attributes)->save();

                return;
            }
        }

        Producto::withoutGlobalScopes()->forceCreate($attributes);
    }

    /**
     * @param array<string, string> $row
     */
    private function upsertCliente(array $row, Empresa $empresa): void
    {
        $identificacion = $row['numero_identificacion'] ?? $row['identificacion'] ?? '';
        $nombre = $row['nombre'] ?? '';
        if ($identificacion === '' || $nombre === '') {
            throw new \InvalidArgumentException('Los campos numero_identificacion y nombre son obligatorios');
        }

        $attributes = [
            'empresa_id' => $empresa->id,
            'tipo_identificacion' => ($row['tipo_identificacion'] ?? '') !== '' ? $row['tipo_identificacion'] : '01',
            'numero_identificacion' => $identificacion,
            'nombre' => $nombre,
            'email' => ($row['email'] ?? $row['correo'] ?? '') !== '' ? ($row['email'] ?? $row['correo']) : null,
            'telefono' => ($row['telefono'] ?? '') !== '' ? $row['telefono'] : null,
            'activo' => true,
            'eliminado' => false,
        ];

        $existing = Cliente::withoutGlobalScopes()
            ->where('empresa_id', $empresa->id)
            ->where('numero_identificacion', $identificacion)
            ->where('eliminado', false)
            ->first();

        if ($existing !== null) {
            $existing->forceFill($attributes)->save();

            return;
        }

        Cliente::withoutGlobalScopes()->forceCreate($attributes);
    }

    /**
     * @param array<string, string> $row
     */
    private function upsertProveedor(array $row, Empresa $empresa): void
    {
        $identificacion = $row['numero_identificacion'] ?? $row['identificacion'] ?? '';
        $nombre = $row['nombre'] ?? '';
        if ($identificacion === '' || $nombre === '') {
            throw new \InvalidArgumentException('Los campos numero_identificacion y nombre son obligatorios');
        }

        $attributes = [
            'empresa_id' => $empresa->id,
            'tipo_identificacion' => ($row['tipo_identificacion'] ?? '') !== '' ? $row['tipo_identificacion'] : '01',
            'numero_identificacion' => $identificacion,
            'nombre' => $nombre,
            'email' => ($row['email'] ?? $row['correo'] ?? '') !== '' ? ($row['email'] ?? $row['correo']) : null,
            'telefono' => ($row['telefono'] ?? '') !== '' ? $row['telefono'] : null,
            'activo' => true,
            'eliminado' => false,
        ];

        $existing = Proveedor::withoutGlobalScopes()
            ->where('empresa_id', $empresa->id)
            ->where('numero_identificacion', $identificacion)
            ->where('eliminado', false)
            ->first();

        if ($existing !== null) {
            $existing->forceFill($attributes)->save();

            return;
        }

        Proveedor::withoutGlobalScopes()->forceCreate($attributes);
    }

    private function resolveStorageDisk(): string
    {
        if ($this->disk !== null && $this->disk !== '') {
            return $this->disk;
        }

        $preferred = (string) config('filesystems.exports_disk', 'private');
        if (Storage::disk($preferred)->exists($this->filePath)) {
            return $preferred;
        }

        return 'local';
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('ProcessImportJob: Job failed permanently', [
            'file_path' => $this->filePath,
            'import_type' => $this->importType,
            'empresa_id' => $this->empresaId,
            'error' => $exception->getMessage(),
        ]);

        Storage::disk($this->resolveStorageDisk())->delete($this->filePath);

        if ($this->userId) {
            $user = Usuario::withoutGlobalScopes()
                ->where('empresa_id', $this->empresaId)
                ->find($this->userId);
            if ($user && $user->email) {
                dispatch(new SendEmailJob(
                    to: $user->email,
                    subject: "Error en importación de {$this->importType}",
                    view: 'emails.imports.failed',
                    data: [
                        'user_name' => $user->nombre,
                        'import_type' => $this->importType,
                        'error_message' => 'Ocurrió un error al procesar el archivo. Por favor, verifique el formato e intente nuevamente.',
                    ]
                ));
            }
        }
    }
}
