<?php

declare(strict_types=1);

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;

/**
 * Trait HasActiveScope (Endurecido en FASE 48)
 *
 * Soporta nombres de columna personalizados (`activo` por defecto o `activa` vía
 * `public const ACTIVE_COLUMN = 'activa';` en CuentaBancaria, DeduccionLegal y ZonaGeografica).
 */
trait HasActiveScope
{
    /**
     * Nombre de la columna booleana de estado activo del modelo.
     */
    public function getActiveColumn(): string
    {
        return defined('static::ACTIVE_COLUMN') ? (string) constant('static::ACTIVE_COLUMN') : 'activo';
    }

    /**
     * Scope para obtener solo registros activos.
     *
     * @param Builder<static> $query
     * @return Builder<static>
     */
    public function scopeActivo(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn($this->getActiveColumn()), true);
    }

    /**
     * Scope para obtener solo registros inactivos.
     *
     * @param Builder<static> $query
     * @return Builder<static>
     */
    public function scopeInactivo(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn($this->getActiveColumn()), false);
    }

    /**
     * Scope para incluir registros activos e inactivos.
     *
     * @param Builder<static> $query
     * @return Builder<static>
     */
    public function scopeConInactivos(Builder $query): Builder
    {
        return $query;
    }

    /**
     * Determina si el registro está activo.
     */
    public function estaActivo(): bool
    {
        return (bool) $this->getAttribute($this->getActiveColumn());
    }

    /**
     * Activa el registro.
     */
    public function activar(): bool
    {
        $this->setAttribute($this->getActiveColumn(), true);

        return $this->save();
    }

    /**
     * Desactiva el registro.
     */
    public function desactivar(): bool
    {
        $this->setAttribute($this->getActiveColumn(), false);

        return $this->save();
    }

    /**
     * Alterna el estado activo/inactivo.
     */
    public function toggleActivo(): bool
    {
        $col = $this->getActiveColumn();
        $this->setAttribute($col, !$this->getAttribute($col));

        return $this->save();
    }
}
