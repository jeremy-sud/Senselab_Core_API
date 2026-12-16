<?php

declare(strict_types=1);

namespace App\Traits;

use App\Models\AuditoriaActividad;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Trait HasAuditFields (Endurecido en FASE 48)
 *
 * - Registra quién creó, actualizó o eliminó un registro (cuando existen las columnas)
 * - Guarda arrays nativos en AuditoriaActividad (elimina doble json_encode que corrompía getCambiosAttribute)
 * - Filtra timestamps estándar y custom (creado_en / actualizado_en)
 * - Redacta 13 campos sensibles (tokens, secretos MFA, contraseñas, certificados)
 */
trait HasAuditFields
{
    /**
     * Campos sensibles que nunca deben persistirse en el rastro de auditoría
     *
     * @var array<int, string>
     */
    private const CAMPOS_SENSIBLES_AUDITORIA = [
        'password',
        'password_hash',
        'password_encrypted',
        'pin_llave_fe_hash',
        'certificado_llave_fe',
        'mfa_secret',
        'mfa_recovery_codes',
        'token_hash',
        'access_token',
        'refresh_token',
        'secret',
        'api_key',
        'remember_token',
    ];

    protected static function bootHasAuditFields(): void
    {
        static::creating(function (Model $model): void {
            if (Auth::check()) {
                /** @var static $model */
                if ($model->hasColumn('created_by')) {
                    $model->setAttribute('created_by', Auth::id());
                }
                if ($model->hasColumn('updated_by')) {
                    $model->setAttribute('updated_by', Auth::id());
                }
            }
        });

        static::updating(function (Model $model): void {
            /** @var static $model */
            if (Auth::check() && $model->hasColumn('updated_by')) {
                $model->setAttribute('updated_by', Auth::id());
            }
        });

        static::deleting(function (Model $model): void {
            /** @var static $model */
            if (Auth::check() && $model->hasColumn('deleted_by')) {
                $isForceDeleting = method_exists($model, 'isForceDeleting') && (bool) $model->isForceDeleting();
                if (method_exists($model, 'trashed') && ! $isForceDeleting) {
                    $model->setAttribute('deleted_by', Auth::id());
                }
            }
        });

        static::created(function (Model $model): void {
            /** @var static $model */
            $model->registrarAuditoria('crear', null, $model->getAttributes());
        });

        static::updated(function (Model $model): void {
            /** @var static $model */
            $cambios = $model->getChanges();
            unset($cambios['updated_at'], $cambios['created_at'], $cambios['actualizado_en'], $cambios['creado_en']);
            if ($cambios !== []) {
                $model->registrarAuditoria('actualizar', $model->getOriginal(), $cambios);
            }
        });

        static::deleted(function (Model $model): void {
            /** @var static $model */
            $model->registrarAuditoria('eliminar', $model->getAttributes(), null);
        });

        $traits = class_uses_recursive(static::class);
        $hasSoftDeletes = isset($traits[HasCustomSoftDeletes::class])
            || isset($traits[\Illuminate\Database\Eloquent\SoftDeletes::class]);
        if ($hasSoftDeletes) {
            /** @phpstan-ignore-next-line staticMethod.notFound */
            static::restored(function (Model $model): void {
                /** @var static $model */
                $model->registrarAuditoria('restaurar', ['eliminado' => true], ['eliminado' => false]);
            });
        }
    }

    protected function hasColumn(string $column): bool
    {
        return in_array($column, $this->getFillable(), true)
            || array_key_exists($column, $this->getAttributes());
    }

    /**
     * Registra la actividad en la tabla auditoria_actividades sin doble codificación JSON.
     *
     * @param array<string, mixed>|null $datosAnteriores
     * @param array<string, mixed>|null $datosNuevos
     */
    protected function registrarAuditoria(string $accion, ?array $datosAnteriores, ?array $datosNuevos): void
    {
        try {
            if (!Auth::check()) {
                return;
            }

            $usuario = Auth::user();
            if (! $usuario instanceof Usuario) {
                return;
            }

            $empresaId = $this->getAttribute('empresa_id') ?? $usuario->empresa_id;
            if (!$empresaId) {
                return;
            }

            $mask = array_flip(self::CAMPOS_SENSIBLES_AUDITORIA);

            if ($datosAnteriores !== null) {
                $datosAnteriores = array_diff_key($datosAnteriores, $mask);
            }

            if ($datosNuevos !== null) {
                $datosNuevos = array_diff_key($datosNuevos, $mask);
            }

            // Pasar arrays nativos (AuditoriaActividad::$casts los serializa a JSON una sola vez)
            AuditoriaActividad::createForTenant((int) $empresaId, [
                'usuario_id' => $usuario->getKey(),
                'accion' => $accion,
                'tabla' => $this->getTable(),
                'registro_id' => $this->getKey(),
                'datos_anteriores' => $datosAnteriores,
                'datos_nuevos' => $datosNuevos,
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Error al registrar auditoría: ' . $e->getMessage(), [
                'model' => static::class,
                'action' => $accion,
            ]);
        }
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, AuditoriaActividad>
     */
    public function historialAuditoria(): \Illuminate\Database\Eloquent\Collection
    {
        return AuditoriaActividad::where('tabla', $this->getTable())
            ->where('registro_id', $this->getKey())
            ->orderBy('creado_en', 'desc')
            ->get();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Usuario, $this>|null
     */
    public function creador(): ?\Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        if ($this->hasColumn('created_by')) {
            return $this->belongsTo(\App\Models\Usuario::class, 'created_by');
        }

        return null;
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Usuario, $this>|null
     */
    public function actualizador(): ?\Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        if ($this->hasColumn('updated_by')) {
            return $this->belongsTo(\App\Models\Usuario::class, 'updated_by');
        }

        return null;
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Usuario, $this>|null
     */
    public function eliminador(): ?\Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        if ($this->hasColumn('deleted_by')) {
            return $this->belongsTo(\App\Models\Usuario::class, 'deleted_by');
        }

        return null;
    }
}
