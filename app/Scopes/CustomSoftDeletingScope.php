<?php

declare(strict_types=1);

namespace App\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Global Scope + Builder Macros para HasCustomSoftDeletes (columna booleana `eliminado`).
 *
 * Equivalente nativo a Illuminate\Database\Eloquent\SoftDeletingScope:
 * - Intercepta bulk `Model::where(...)->delete()` vía `$builder->onDelete(...)` ejecutando soft-delete
 *   en lugar de hard-delete físico (cierra DB-09).
 * - Provee macros encadenables: `withTrashed()`, `onlyTrashed()`, `withoutTrashed()`, `restore()`, `forceDelete()`.
 */
class CustomSoftDeletingScope implements Scope
{
    /**
     * @var array<int, string>
     */
    protected array $extensions = ['Restore', 'WithTrashed', 'WithoutTrashed', 'OnlyTrashed', 'ForceDelete'];

    /**
     * Aplicar filtro de no eliminados a toda consulta Eloquent.
     *
     * @param Builder<Model> $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        $column = method_exists($model, 'getDeletedAtColumn')
            ? $model->getDeletedAtColumn()
            : 'eliminado';

        $builder->where($model->qualifyColumn($column), false);
    }

    /**
     * Extender el Builder con `onDelete` (bulk soft-delete) y macros encadenables.
     *
     * @param Builder<Model> $builder
     */
    public function extend(Builder $builder): void
    {
        foreach ($this->extensions as $extension) {
            $this->{"add{$extension}"}($builder);
        }

        $builder->onDelete(function (Builder $builder): int {
            $model = $builder->getModel();
            $deletedColumn = method_exists($model, 'getDeletedAtColumn')
                ? $model->getDeletedAtColumn()
                : 'eliminado';

            $updateData = [
                $deletedColumn => true,
            ];

            if (method_exists($model, 'supportsActiveColumn') && $model->supportsActiveColumn()) {
                $activeColumn = method_exists($model, 'getActiveColumn') ? $model->getActiveColumn() : 'activo';
                $updateData[$activeColumn] = false;
            }

            if (method_exists($model, 'supportsDeletedByColumn') && $model->supportsDeletedByColumn() && Auth::check()) {
                $deletedByCol = method_exists($model, 'getDeletedByColumn') ? $model->getDeletedByColumn() : 'deleted_by';
                $updateData[$deletedByCol] = Auth::id();
            }

            if ($model->usesTimestamps() && $model->getUpdatedAtColumn() !== null) {
                $updateData[$model->getUpdatedAtColumn()] = $model->freshTimestampString();
            }

            return $builder->update($updateData);
        });
    }

    /**
     * @param Builder<Model> $builder
     */
    protected function addRestore(Builder $builder): void
    {
        $scope = $this;
        $builder->macro('restore', function (Builder $builder) use ($scope): int {
            $builder->withoutGlobalScope($scope);

            $model = $builder->getModel();
            $deletedColumn = method_exists($model, 'getDeletedAtColumn')
                ? $model->getDeletedAtColumn()
                : 'eliminado';

            $updateData = [
                $deletedColumn => false,
            ];

            if (method_exists($model, 'supportsActiveColumn') && $model->supportsActiveColumn()) {
                $activeColumn = method_exists($model, 'getActiveColumn') ? $model->getActiveColumn() : 'activo';
                $updateData[$activeColumn] = true;
            }

            if (method_exists($model, 'supportsDeletedByColumn') && $model->supportsDeletedByColumn()) {
                $deletedByCol = method_exists($model, 'getDeletedByColumn') ? $model->getDeletedByColumn() : 'deleted_by';
                $updateData[$deletedByCol] = null;
            }

            if ($model->usesTimestamps() && $model->getUpdatedAtColumn() !== null) {
                $updateData[$model->getUpdatedAtColumn()] = $model->freshTimestampString();
            }

            return $builder->update($updateData);
        });
    }

    /**
     * @param Builder<Model> $builder
     */
    protected function addWithTrashed(Builder $builder): void
    {
        $scope = $this;
        $builder->macro('withTrashed', function (Builder $builder, bool $withTrashed = true) use ($scope): Builder {
            if (!$withTrashed) {
                $model = $builder->getModel();
                $deletedColumn = method_exists($model, 'getDeletedAtColumn')
                    ? $model->getDeletedAtColumn()
                    : 'eliminado';

                return $builder->withoutGlobalScope($scope)
                    ->where($model->qualifyColumn($deletedColumn), false);
            }

            return $builder->withoutGlobalScope($scope);
        });
    }

    /**
     * @param Builder<Model> $builder
     */
    protected function addWithoutTrashed(Builder $builder): void
    {
        $scope = $this;
        $builder->macro('withoutTrashed', function (Builder $builder) use ($scope): Builder {
            $model = $builder->getModel();
            $deletedColumn = method_exists($model, 'getDeletedAtColumn')
                ? $model->getDeletedAtColumn()
                : 'eliminado';

            return $builder->withoutGlobalScope($scope)
                ->where($model->qualifyColumn($deletedColumn), false);
        });
    }

    /**
     * @param Builder<Model> $builder
     */
    protected function addOnlyTrashed(Builder $builder): void
    {
        $scope = $this;
        $builder->macro('onlyTrashed', function (Builder $builder) use ($scope): Builder {
            $model = $builder->getModel();
            $deletedColumn = method_exists($model, 'getDeletedAtColumn')
                ? $model->getDeletedAtColumn()
                : 'eliminado';

            return $builder->withoutGlobalScope($scope)
                ->where($model->qualifyColumn($deletedColumn), true);
        });
    }

    /**
     * @param Builder<Model> $builder
     */
    protected function addForceDelete(Builder $builder): void
    {
        $builder->macro('forceDelete', function (Builder $builder): int {
            return $builder->getQuery()->delete();
        });
    }
}
