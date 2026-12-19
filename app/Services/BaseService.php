<?php

declare(strict_types=1);

namespace App\Services;

use App\Traits\HasCustomSoftDeletes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Clase base abstracta para servicios con operaciones CRUD.
 *
 * FASE 16: Elimina duplicación de listar/crear/actualizar/eliminar
 * en los 22+ servicios del proyecto.
 *
 * Cada servicio concreto:
 *  - Define $modelClass (FQCN del modelo Eloquent)
 *  - Define $searchFields (campos para búsqueda textual)
 *  - Define $defaultRelations (eager loading por defecto)
 *  - Sobreescribe hooks cuando necesita lógica adicional
 *
 * @template TModel of Model
 */
abstract class BaseService
{
    /** @var class-string<TModel> */
    protected string $modelClass;

    /** @var string[] Campos para búsqueda textual (LIKE %term%) */
    protected array $searchFields = [];

    /** @var array<int|string, array<int|string, string>|\Closure|string> Relaciones eager load por defecto */
    protected array $defaultRelations = [];

    /** @var string Campo de ordenamiento por defecto */
    protected string $defaultOrderBy = 'id';

    /** @var string Dirección de ordenamiento por defecto */
    protected string $defaultOrderDirection = 'asc';

    /** @var string[] Campos permitidos para ordenamiento (anti-SQLi SEC-15) */
    protected array $sortableFields = [];

    // ─── CRUD ────────────────────────────────────────────────────

    /**
     * @param array<string, mixed> $filtros
     * @return LengthAwarePaginator<int, TModel>
     */
    public function listar(array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = $this->newQuery();
        $this->applyEagerLoad($query);
        $this->applyFilters($query, $filtros);
        $this->applySearch($query, $filtros);
        $this->applyOrdering($query, $filtros);

        return $query->paginate($perPage);
    }

    /**
     * Listado completo sin paginación (para catálogos pequeños).
     *
     * @param array<string, mixed> $filtros
     * @return \Illuminate\Database\Eloquent\Collection<int, TModel>
     */
    public function listarTodos(array $filtros = []): \Illuminate\Database\Eloquent\Collection
    {
        $query = $this->newQuery();
        $this->applyEagerLoad($query);
        $this->applyFilters($query, $filtros);
        $this->applySearch($query, $filtros);
        $this->applyOrdering($query, $filtros);

        /** @var \Illuminate\Database\Eloquent\Collection<int, TModel> */
        return $query->get();
    }

    /**
     * @param array<string, mixed> $data
     * @return TModel
     */
    public function crear(array $data): Model
    {
        return DB::transaction(function () use ($data) {
            $this->beforeCreate($data);

            $explicitEmpresaId = isset($data['empresa_id']) && is_numeric($data['empresa_id'])
                ? (int) $data['empresa_id']
                : null;
            unset($data['empresa_id']);

            /** @var TModel $model */
            $model = ($this->modelClass)::query()->newModelInstance();
            $model->fill($data);

            // En contexto CLI/colas sin usuario Sanctum autenticado, asignar empresa_id explícito del servicio
            // (si existe tenant autenticado, BelongsToTenant::creating sobrescribe siempre con dicho tenant)
            if (
                $explicitEmpresaId !== null
                && in_array(\App\Traits\BelongsToTenant::class, class_uses_recursive($model), true)
                && ! auth('sanctum')->check()
                && $model->getAttribute('empresa_id') === null
            ) {
                $model->setAttribute('empresa_id', $explicitEmpresaId);
            }

            $model->save();
            $this->afterCreate($model, $data);

            return $model->load($this->getRelationsForDetail());
        });
    }

    /**
     * @return TModel
     */
    public function obtener(int $id): Model
    {
        /** @var TModel */
        return ($this->modelClass)::with($this->getRelationsForDetail())
            ->findOrFail($id);
    }

    /**
     * @param TModel $model
     * @param array<string, mixed> $data
     * @return TModel
     */
    public function actualizar(Model $model, array $data): Model
    {
        return DB::transaction(function () use ($model, $data) {
            $this->beforeUpdate($model, $data);
            $model->update($data);
            $this->afterUpdate($model, $data);

            return $model->load($this->getRelationsForDetail());
        });
    }

    /**
     * @param TModel $model
     */
    public function eliminar(Model $model): bool
    {
        return DB::transaction(function () use ($model): bool {
            $this->beforeDelete($model);

            $traits = class_uses_recursive($model);
            if (
                in_array(HasCustomSoftDeletes::class, $traits, true)
                || in_array(\Illuminate\Database\Eloquent\SoftDeletes::class, $traits, true)
            ) {
                $model->delete();
            } else {
                $model->forceFill(['activo' => false, 'eliminado' => true])->save();
            }

            return true;
        });
    }

    // ─── Hooks (sobreescribir en servicios concretos) ────────────

    /**
     * Se ejecuta antes de crear el modelo.
     * Útil para asignar campos calculados o validar reglas de negocio.
     *
     * @param array<string, mixed> $data
     */
    protected function beforeCreate(array &$data): void
    {
    }

    /**
     * Se ejecuta después de crear el modelo.
     * Útil para relaciones, side-effects, etc.
     *
     * @param TModel $model
     * @param array<string, mixed> $data
     */
    protected function afterCreate(Model $model, array $data): void
    {
    }

    /**
     * Se ejecuta antes de actualizar el modelo.
     *
     * @param TModel $model
     * @param array<string, mixed> $data
     */
    protected function beforeUpdate(Model $model, array &$data): void
    {
    }

    /**
     * Se ejecuta después de actualizar el modelo.
     *
     * @param TModel $model
     * @param array<string, mixed> $data
     */
    protected function afterUpdate(Model $model, array $data): void
    {
    }

    /**
     * Se ejecuta antes de eliminar (soft delete).
     * Lanzar excepción para abortar.
     *
     * @param TModel $model
     */
    protected function beforeDelete(Model $model): void
    {
    }

    // ─── Query helpers ──────────────────────────────────────────

    /**
     * @return Builder<TModel>
     */
    protected function newQuery(): Builder
    {
        /** @var Builder<TModel> */
        return ($this->modelClass)::query();
    }

    /**
     * @param Builder<TModel> $query
     */
    protected function applyEagerLoad(Builder $query): void
    {
        if (!empty($this->defaultRelations)) {
            $query->with($this->defaultRelations);
        }
    }

    /**
     * Aplica filtros WHERE exactos. Sobreescribible para filtros especiales.
     *
     * @param Builder<TModel> $query
     * @param array<string, mixed> $filtros
     */
    protected function applyFilters(Builder $query, array $filtros): void
    {
        if (!empty($filtros['empresa_id'])) {
            $query->where('empresa_id', $filtros['empresa_id']);
        }

        if (isset($filtros['activo'])) {
            $query->where('activo', (bool) $filtros['activo']);
        }
    }

    /**
     * Aplica búsqueda textual multi-campo.
     *
     * @param Builder<TModel> $query
     * @param array<string, mixed> $filtros
     */
    protected function applySearch(Builder $query, array $filtros): void
    {
        $term = $filtros['search'] ?? '';
        if ($term === '' || empty($this->searchFields)) {
            return;
        }

        $query->where(function (Builder $q) use ($term): void {
            foreach ($this->searchFields as $i => $field) {
                $method = $i === 0 ? 'where' : 'orWhere';
                $q->{$method}($field, 'like', "%{$term}%");
            }
        });
    }

    /**
     * Aplica ordenamiento seguro mediante whitelist de columnas permitidas (SEC-15).
     * Bloquea columnas ocultas, expresiones SQL y selectores JSON (`->`).
     *
     * @param Builder<TModel> $query
     * @param array<string, mixed> $filtros
     */
    protected function applyOrdering(Builder $query, array $filtros): void
    {
        $requested = isset($filtros['sort_by']) && is_string($filtros['sort_by'])
            ? trim($filtros['sort_by'])
            : $this->defaultOrderBy;

        $allowed = $this->getAllowedSortableFields();
        $sortBy = (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $requested) === 1 && in_array($requested, $allowed, true))
            ? $requested
            : $this->defaultOrderBy;

        $rawDir = isset($filtros['sort_order']) && is_string($filtros['sort_order'])
            ? strtolower(trim($filtros['sort_order']))
            : strtolower($this->defaultOrderDirection);
        $sortDir = in_array($rawDir, ['asc', 'desc'], true) ? $rawDir : $this->defaultOrderDirection;

        $query->orderBy($sortBy, $sortDir);
    }

    /**
     * Resuelve las columnas permitidas para ordenamiento, excluyendo atributos sensibles ($hidden).
     *
     * @return array<int, string>
     */
    protected function getAllowedSortableFields(): array
    {
        if (!empty($this->sortableFields)) {
            return $this->sortableFields;
        }

        /** @var Model $instance */
        $instance = new ($this->modelClass)();
        $hidden = $instance->getHidden();

        $candidates = array_merge(
            ['id', $this->defaultOrderBy, 'creado_en', 'actualizado_en', 'created_at', 'updated_at'],
            $this->searchFields,
            $instance->getFillable()
        );

        return array_values(array_unique(array_filter(
            $candidates,
            static fn (string $col): bool => preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $col) === 1
                && !in_array($col, $hidden, true)
                && !str_contains($col, 'password')
                && !str_contains($col, 'secret')
                && !str_contains($col, 'token')
        )));
    }

    /**
     * Relaciones a cargar para vistas de detalle (obtener/crear/actualizar).
     * Por defecto usa $defaultRelations, pero puede sobreescribirse
     * para cargar relaciones más profundas en detalle.
     *
     * @return array<int|string, array<int|string, string>|\Closure|string>
     */
    protected function getRelationsForDetail(): array
    {
        return $this->defaultRelations;
    }
}
