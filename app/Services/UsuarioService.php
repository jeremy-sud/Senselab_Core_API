<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** @extends BaseService<Usuario> */
class UsuarioService extends BaseService
{
    protected string $modelClass = Usuario::class;

    protected array $searchFields = ['nombre', 'apellido1', 'email'];

    protected array $defaultRelations = ['roles', 'cargo', 'empresa'];

    /**
     * @param Builder<Usuario> $query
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

        if (!empty($filtros['cargo_id'])) {
            $query->where('cargo_id', $filtros['cargo_id']);
        }
    }

    /** @return array<int, string|array<string, \Closure>> */
    protected function getRelationsForDetail(): array
    {
        return ['roles.permisos', 'cargo', 'empresa'];
    }

    /**
     * @param array<string, mixed> $data
     * @return Usuario
     * @throws AuthorizationException
     */
    public function crear(array $data, ?Usuario $actor = null): Model
    {
        $roles = isset($data['roles']) && is_array($data['roles']) ? array_map('intval', $data['roles']) : null;
        if ($roles !== null && $roles !== []) {
            $this->assertNoRoleEscalation($actor, $roles);
        }

        return DB::transaction(function () use ($data, $roles): Usuario {
            $data['password_hash'] = Hash::make($data['password']);
            unset($data['password'], $data['roles']);

            /** @var Usuario $usuario */
            $usuario = Usuario::create($data);

            if ($roles !== null && $roles !== []) {
                $usuario->roles()->attach($roles, ['activo' => true, 'eliminado' => false]);
                $usuario->clearPermissionCache();
            }

            return $usuario->load($this->getRelationsForDetail());
        });
    }

    /**
     * @param Usuario $model
     * @param array<string, mixed> $data
     * @return Usuario
     * @throws AuthorizationException
     */
    public function actualizar(Model $model, array $data, ?Usuario $actor = null): Model
    {
        /** @var Usuario $model */
        $roles = array_key_exists('roles', $data) && is_array($data['roles'])
            ? array_map('intval', $data['roles'])
            : null;

        if ($roles !== null) {
            $this->assertCanManageTargetRoles($actor, $model, $roles);
        }

        return DB::transaction(function () use ($model, $data, $roles): Usuario {
            if (isset($data['password'])) {
                $data['password_hash'] = Hash::make($data['password']);
                unset($data['password']);
            }

            unset($data['roles']);

            $model->update($data);

            if ($roles !== null) {
                $model->assignRoles($roles);
            } else {
                $model->clearPermissionCache();
            }

            return $model->load($this->getRelationsForDetail());
        });
    }

    public function eliminar(Model $model): bool
    {
        /** @var Usuario $model */
        return DB::transaction(function () use ($model): bool {
            // SEC-21: `eliminado` es columna booleana (nunca now())
            $model->forceFill([
                'eliminado' => true,
                'activo' => false,
            ])->save();
            $model->tokens()->delete();
            $model->clearPermissionCache();

            return true;
        });
    }

    /**
     * @param array<int, int> $roleIds
     * @throws AuthorizationException
     */
    public function asignarRoles(Usuario $usuario, array $roleIds, ?Usuario $actor = null): Usuario
    {
        $normalizedIds = array_map('intval', $roleIds);
        $this->assertCanManageTargetRoles($actor, $usuario, $normalizedIds);

        $usuario->assignRoles($normalizedIds);

        /** @var Usuario */
        return $usuario->load('roles');
    }

    public function cambiarPassword(Usuario $usuario, string $passwordActual, string $passwordNueva): void
    {
        if (!Hash::check($passwordActual, $usuario->password_hash)) {
            throw new BusinessException('La contraseña actual es incorrecta');
        }

        $usuario->password_hash = Hash::make($passwordNueva);
        $usuario->save();
    }

    public function toggleActivo(Usuario $usuario): Usuario
    {
        $usuario->activo = !$usuario->activo;
        $usuario->save();
        $usuario->clearPermissionCache();

        /** @var Usuario */
        return $usuario->fresh(['roles']) ?? $usuario;
    }

    /**
     * @param array<int, int> $roleIds
     * @throws AuthorizationException
     */
    private function assertCanManageTargetRoles(?Usuario $actor, Usuario $target, array $roleIds): void
    {
        if ($actor === null || $actor->hasRole('Super Administrador')) {
            return;
        }

        if ($target->empresa_id !== $actor->empresa_id) {
            throw new AuthorizationException('No tiene permisos para gestionar roles de usuarios de otra empresa.');
        }

        if ($target->hasRole('Super Administrador')) {
            throw new AuthorizationException('No tiene permisos para modificar los roles de un Super Administrador.');
        }

        $this->assertNoRoleEscalation($actor, $roleIds);
    }

    /**
     * @param array<int, int> $roleIds
     * @throws AuthorizationException
     */
    private function assertNoRoleEscalation(?Usuario $actor, array $roleIds): void
    {
        if ($actor === null || $actor->hasRole('Super Administrador') || $roleIds === []) {
            return;
        }

        $hasSuperAdmin = Rol::whereIn('id', $roleIds)
            ->where('nombre', 'Super Administrador')
            ->exists();

        if ($hasSuperAdmin) {
            throw new AuthorizationException('Solo un Super Administrador puede asignar el rol Super Administrador.');
        }
    }
}
