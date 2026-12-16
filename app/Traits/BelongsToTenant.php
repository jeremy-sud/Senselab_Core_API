<?php

declare(strict_types=1);

namespace App\Traits;

use App\Exceptions\MultiTenancyException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        // Global scope calificado con tabla para evitar ambigüedad en JOINs y fail-closed en HTTP sin tenant
        static::addGlobalScope('tenant', function (Builder $builder): void {
            $tenantId = static::resolveTenantId();

            if ($tenantId !== null) {
                $builder->where($builder->qualifyColumn('empresa_id'), $tenantId);
            } elseif (! app()->runningInConsole() || (bool) config('multitenancy.fail_closed_in_console', false)) {
                $builder->whereRaw('1 = 0');
            }
        });

        // Forzar siempre el empresa_id del tenant autenticado/activo; rechazar creación sin tenant en contexto HTTP
        static::creating(function (Model $model): void {
            $tenantId = static::resolveTenantId();

            if ($tenantId !== null) {
                $model->setAttribute('empresa_id', $tenantId);
            } elseif (empty($model->getAttribute('empresa_id'))) {
                if (! app()->runningInConsole() || (bool) config('multitenancy.fail_closed_in_console', false)) {
                    throw MultiTenancyException::empresaNoEncontrada();
                }
            }
        });

        // Impedir reasignación cross-tenant de empresa_id en registros existentes
        static::updating(function (Model $model): void {
            if ($model->isDirty('empresa_id') && $model->getOriginal('empresa_id') !== null) {
                $originalId = (int) $model->getOriginal('empresa_id');
                $newId = (int) $model->getAttribute('empresa_id');

                if ($originalId !== $newId) {
                    throw MultiTenancyException::sinAccesoAEmpresa($newId);
                }
            }
        });
    }

    /**
     * Crea una instancia asignando explícitamente empresa_id fuera de $fillable,
     * preservando la protección de mass-assignment para todos los demás atributos.
     *
     * @param array<string, mixed> $attributes
     */
    public static function createForTenant(?int $empresaId, array $attributes): static
    {
        unset($attributes['empresa_id']);

        /** @var static $model */
        $model = static::query()->newModelInstance();
        $model->fill($attributes);

        if ($empresaId !== null) {
            $model->setAttribute('empresa_id', $empresaId);
        }

        $model->save();

        return $model;
    }

    /**
     * Crea una instancia extrayendo empresa_id explícito del arreglo y respetando
     * $fillable para el resto de atributos.
     *
     * @param array<string, mixed> $attributes
     */
    public static function createWithTenant(array $attributes): static
    {
        $empresaId = isset($attributes['empresa_id']) && is_numeric($attributes['empresa_id'])
            ? (int) $attributes['empresa_id']
            : null;
        unset($attributes['empresa_id']);

        return static::createForTenant($empresaId, $attributes);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Empresa, $this>
     */
    public function empresa(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\Empresa');
    }

    protected static function resolveTenantId(): ?int
    {
        if (auth('sanctum')->check()) {
            $user = auth('sanctum')->user();

            return $user instanceof \App\Models\Usuario && $user->empresa_id > 0
                ? (int) $user->empresa_id
                : null;
        }

        $containerKey = config('multitenancy.current_tenant_container_key');

        if (is_string($containerKey) && $containerKey !== '' && app()->has($containerKey)) {
            $tenant = app($containerKey);

            return $tenant ? (int) $tenant->getKey() : null;
        }

        return null;
    }
}
