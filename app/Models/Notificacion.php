<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
/** @use HasFactory<\Database\Factories\NotificacionFactory> */
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToTenant;

class Notificacion extends Model
{
    /** @use HasFactory<\Database\Factories\NotificacionFactory> */
    use HasFactory;
    use BelongsToTenant;

    protected $table = 'notificaciones';

    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = null; // Solo tiene timestamp de creación

    protected $fillable = [
        'usuario_id',
        'tipo',
        'titulo',
        'mensaje',
        'datos',
        'leida',
        'leida_en',
        'url',
        'prioridad',
    ];

    protected $casts = [
        'datos' => 'array',
        'leida' => 'boolean',
        'leida_en' => 'datetime',
        'prioridad' => 'integer',
        'creado_en' => 'datetime',
    ];

    // Constantes para tipos de notificación
    public const TIPO_INFO = 'info';
    public const TIPO_WARNING = 'warning';
    public const TIPO_ERROR = 'error';
    public const TIPO_SUCCESS = 'success';

    // Constantes para prioridad
    public const PRIORIDAD_NORMAL = 0;
    public const PRIORIDAD_ALTA = 1;
    public const PRIORIDAD_URGENTE = 2;

    /**
     * Relación con el usuario
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Usuario, $this>
     */
    public function usuario(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /**
     * Relación con la empresa
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Empresa, $this>
     */
    public function empresa(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    /**
     * Scope para notificaciones no leídas
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeNoLeidas(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('leida', false);
    }

    /**
     * Scope para notificaciones leídas
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeLeidas(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('leida', true);
    }

    /**
     * Scope para filtrar por tipo
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeTipo(Builder $query, mixed $tipo): Builder
    {
        return $query->where('tipo', $tipo);
    }

    /**
     * Scope para filtrar por prioridad
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePrioridad(Builder $query, mixed $prioridad): Builder
    {
        return $query->where('prioridad', $prioridad);
    }

    /**
     * Scope para notificaciones recientes (últimas 24 horas)
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeRecientes(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('creado_en', '>=', now()->subDay());
    }

    /**
     * Scope para notificaciones de alta prioridad
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeAltaPrioridad(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('prioridad', '>=', self::PRIORIDAD_ALTA);
    }

    /**
     * Marcar notificación como leída
     */
    public function marcarComoLeida(): void
    {
        $this->update([
            'leida' => true,
            'leida_en' => now(),
        ]);
    }

    /**
     * Marcar notificación como no leída
     */
    public function marcarComoNoLeida(): void
    {
        $this->update([
            'leida' => false,
            'leida_en' => null,
        ]);
    }

    /**
     * Crear notificación para un usuario
     */
    public static function crear(mixed $usuarioId, mixed $tipo, mixed $titulo, mixed $mensaje, mixed $datos = null, mixed $url = null, mixed $prioridad = self::PRIORIDAD_NORMAL): mixed
    {
        $usuario = Usuario::find((int) $usuarioId);

        return self::withoutGlobalScopes()->forceCreate([
            'usuario_id' => $usuarioId,
            'empresa_id' => $usuario instanceof Usuario ? $usuario->empresa_id : null,
            'tipo' => $tipo,
            'titulo' => $titulo,
            'mensaje' => $mensaje,
            'datos' => $datos,
            'url' => $url,
            'prioridad' => $prioridad,
            'leida' => false,
        ]);
    }

    /**
     * Crear notificación de información
     */
    public static function info(mixed $usuarioId, mixed $titulo, mixed $mensaje, mixed $datos = null, mixed $url = null): mixed
    {
        return self::crear($usuarioId, self::TIPO_INFO, $titulo, $mensaje, $datos, $url);
    }

    /**
     * Crear notificación de advertencia
     */
    public static function warning(mixed $usuarioId, mixed $titulo, mixed $mensaje, mixed $datos = null, mixed $url = null): mixed
    {
        return self::crear($usuarioId, self::TIPO_WARNING, $titulo, $mensaje, $datos, $url, self::PRIORIDAD_ALTA);
    }

    /**
     * Crear notificación de error
     */
    public static function error(mixed $usuarioId, mixed $titulo, mixed $mensaje, mixed $datos = null, mixed $url = null): mixed
    {
        return self::crear($usuarioId, self::TIPO_ERROR, $titulo, $mensaje, $datos, $url, self::PRIORIDAD_URGENTE);
    }

    /**
     * Crear notificación de éxito
     */
    public static function success(mixed $usuarioId, mixed $titulo, mixed $mensaje, mixed $datos = null, mixed $url = null): mixed
    {
        return self::crear($usuarioId, self::TIPO_SUCCESS, $titulo, $mensaje, $datos, $url);
    }
}
