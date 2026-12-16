<?php

declare(strict_types=1);

namespace App\Traits;

use App\Scopes\CustomSoftDeletingScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Trait HasCustomSoftDeletes (Endurecido en FASE 48 — DB-09)
 *
 * Implementa soft-deletes reales sobre la columna booleana `eliminado` mediante
 * `CustomSoftDeletingScope` + macros de Builder (`onDelete`, `withTrashed`, `onlyTrashed`,
 * `withoutTrashed`, `restore`, `forceDelete`):
 * - `Model::where(...)->delete()` ejecuta soft-delete (NO hard-delete)
 * - `deleted_by` se persiste en BD cuando existe la columna
 * - `restore()` restablece `eliminado = false`, `activo = true` y `$this->exists = true`
 *
 * @method static Builder<static> withTrashed(bool $withTrashed = true)
 * @method static Builder<static> onlyTrashed()
 * @method static Builder<static> withoutTrashed()
 */
trait HasCustomSoftDeletes
{
    /**
     * Indica si el modelo está ejecutando un forceDelete físico.
     */
    protected bool $forceDeleting = false;

    /**
     * Boot the soft deleting trait for a model.
     */
    protected static function bootHasCustomSoftDeletes(): void
    {
        static::addGlobalScope(new CustomSoftDeletingScope());
    }

    /**
     * Force a physical hard delete on a model instance.
     */
    public function forceDelete(): ?bool
    {
        if ($this->getKeyName() === '') {
            throw new \RuntimeException('No primary key defined on model.');
        }

        if ($this->fireModelEvent('forceDeleting') === false) {
            return false;
        }

        $this->forceDeleting = true;

        try {
            $deleted = $this->newQueryWithoutScopes()
                ->where($this->getKeyName(), $this->getKey())
                ->toBase()
                ->delete();

            $this->exists = false;
            $this->fireModelEvent('forceDeleted', false);

            return $deleted > 0;
        } finally {
            $this->forceDeleting = false;
        }
    }

    /**
     * Perform the actual soft-delete query on this model instance.
     */
    protected function runSoftDelete(): void
    {
        $query = $this->newQueryWithoutScopes()->where($this->getKeyName(), $this->getKey());

        $deletedColumn = $this->getDeletedAtColumn();
        $this->{$deletedColumn} = true;

        $updateData = [
            $deletedColumn => true,
        ];

        if ($this->supportsActiveColumn()) {
            $activeColumn = method_exists($this, 'getActiveColumn') ? $this->getActiveColumn() : 'activo';
            $this->{$activeColumn} = false;
            $updateData[$activeColumn] = false;
        }

        if ($this->supportsDeletedByColumn() && Auth::check()) {
            $deletedByColumn = $this->getDeletedByColumn();
            $this->{$deletedByColumn} = Auth::id();
            $updateData[$deletedByColumn] = Auth::id();
        }

        if ($this->usesTimestamps() && $this->getUpdatedAtColumn() !== null) {
            $time = $this->freshTimestamp();
            $this->setUpdatedAt($time);
            $updateData[$this->getUpdatedAtColumn()] = $this->fromDateTime($time);
        }

        $query->update($updateData);

        $this->syncOriginalAttributes(array_keys($updateData));
        $this->fireModelEvent('trashed', false);
    }

    /**
     * Restore a soft-deleted model instance (restablece eliminado=false, activo=true y exists=true).
     */
    public function restore(): bool
    {
        $deletedColumn = $this->getDeletedAtColumn();

        if (!$this->{$deletedColumn}) {
            $this->exists = true;
            return true;
        }

        if ($this->fireModelEvent('restoring') === false) {
            return false;
        }

        $updateData = [
            $deletedColumn => false,
        ];
        $this->{$deletedColumn} = false;

        if ($this->supportsActiveColumn()) {
            $activeColumn = method_exists($this, 'getActiveColumn') ? $this->getActiveColumn() : 'activo';
            $this->{$activeColumn} = true;
            $updateData[$activeColumn] = true;
        }

        if ($this->supportsDeletedByColumn()) {
            $deletedByColumn = $this->getDeletedByColumn();
            $this->{$deletedByColumn} = null;
            $updateData[$deletedByColumn] = null;
        }

        if ($this->usesTimestamps() && $this->getUpdatedAtColumn() !== null) {
            $time = $this->freshTimestamp();
            $this->setUpdatedAt($time);
            $updateData[$this->getUpdatedAtColumn()] = $this->fromDateTime($time);
        }

        $query = $this->newQueryWithoutScopes()->where($this->getKeyName(), $this->getKey());
        $result = $query->update($updateData);

        $this->exists = true;
        $this->syncOriginal();

        $this->fireModelEvent('restored', false);

        return $result > 0;
    }

    /**
     * Determine if the model instance has been soft-deleted.
     */
    public function trashed(): bool
    {
        return (bool) $this->{$this->getDeletedAtColumn()};
    }

    /**
     * Get the name of the soft-delete boolean column.
     */
    public function getDeletedAtColumn(): string
    {
        return 'eliminado';
    }

    /**
     * Get the qualified name of the soft-delete column.
     */
    public function getQualifiedDeletedAtColumn(): string
    {
        return $this->qualifyColumn($this->getDeletedAtColumn());
    }

    /**
     * Get the name of the deleted_by column.
     */
    public function getDeletedByColumn(): string
    {
        return 'deleted_by';
    }

    /**
     * Determina si el modelo cuenta con columna activo/activa.
     */
    public function supportsActiveColumn(): bool
    {
        $activeColumn = method_exists($this, 'getActiveColumn') ? $this->getActiveColumn() : 'activo';

        return in_array($activeColumn, $this->getFillable(), true)
            || array_key_exists($activeColumn, $this->attributes);
    }

    /**
     * Determina si el modelo cuenta con columna deleted_by.
     */
    public function supportsDeletedByColumn(): bool
    {
        $col = $this->getDeletedByColumn();

        return in_array($col, $this->getFillable(), true)
            || array_key_exists($col, $this->attributes);
    }

    /**
     * Determine if the model is currently force deleting.
     */
    public function isForceDeleting(): bool
    {
        return $this->forceDeleting;
    }

    /**
     * Register a "trashed" model event callback with the dispatcher.
     *
     * @param \Illuminate\Events\QueuedClosure|\Closure|class-string|array<mixed> $callback
     */
    public static function trashedEvent($callback): void
    {
        static::registerModelEvent('trashed', $callback);
    }

    /**
     * Register a "restoring" model event callback with the dispatcher.
     *
     * @param \Illuminate\Events\QueuedClosure|\Closure|class-string|array<mixed> $callback
     */
    public static function restoring($callback): void
    {
        static::registerModelEvent('restoring', $callback);
    }

    /**
     * Register a "restored" model event callback with the dispatcher.
     *
     * @param \Illuminate\Events\QueuedClosure|\Closure|class-string|array<mixed> $callback
     */
    public static function restored($callback): void
    {
        static::registerModelEvent('restored', $callback);
    }

    /**
     * Override default delete to execute soft-delete (preserves `$this->exists = true` semantics
     * during restore, and marks `$this->exists = false` only after soft-deleting).
     */
    public function delete(): ?bool
    {
        if ($this->getKeyName() === '') {
            throw new \RuntimeException('No primary key defined on model.');
        }

        if (!$this->exists) {
            return false;
        }

        if ($this->fireModelEvent('deleting') === false) {
            return false;
        }

        $this->runSoftDelete();

        $this->exists = false;

        $this->fireModelEvent('deleted', false);

        return true;
    }
}
