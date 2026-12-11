<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Archivo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ArchivoService
{
    /**
     * @param array<string, mixed> $data
     */
    public function subir(UploadedFile $file, array $data, int $empresaId, int $usuarioId): Archivo
    {
        return DB::transaction(static function () use ($file, $data, $empresaId, $usuarioId): Archivo {
            $nombreOriginal = $file->getClientOriginalName();
            $extension = $file->getClientOriginalExtension();
            $nombreAlmacenado = uniqid() . '_' . time() . '.' . $extension;

            $ruta = $file->storeAs('archivos', $nombreAlmacenado, 'private');
            $hashSha256 = hash_file('sha256', $file->getRealPath());

            $archivo = Archivo::withoutGlobalScopes()->forceCreate([
                'empresa_id' => $empresaId,
                'usuario_id' => $usuarioId,
                'entidad_tipo' => $data['entidad_tipo'],
                'entidad_id' => $data['entidad_id'],
                'nombre_original' => $nombreOriginal,
                'nombre_almacenado' => $nombreAlmacenado,
                'ruta' => $ruta,
                'tipo_mime' => $file->getMimeType(),
                'extension' => $extension,
                'tamano_bytes' => $file->getSize(),
                'categoria' => $data['categoria'] ?? 'general',
                'hash_sha256' => $hashSha256 ?: null,
            ]);

            return $archivo->load(['empresa', 'usuario']);
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(Archivo $archivo, array $data): Archivo
    {
        return DB::transaction(static function () use ($archivo, $data): Archivo {
            $archivo->update($data);

            return $archivo->fresh(['empresa', 'usuario']) ?? $archivo;
        });
    }

    public function eliminar(Archivo $archivo): bool
    {
        return DB::transaction(static function () use ($archivo): bool {
            if (Storage::disk('private')->exists($archivo->ruta)) {
                Storage::disk('private')->delete($archivo->ruta);
            }

            $archivo->update([
                'eliminado' => true,
                'activo' => false,
            ]);

            return true;
        });
    }
}
