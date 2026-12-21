<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Rol;
use App\Models\RolUsuario;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Servicio para gestionar la relación Rol-Usuario con aislamiento multi-tenant,
 * prevención de escalada de privilegios e invalidación inmediata de caché RBAC.
 */
class RolUsuarioService
{
    /**
     * @param array<string, mixed> $filtros
     * @return LengthAwarePaginator<int, RolUsuario>
     */
    public function listar(int $empresaId, array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = RolUsuario::where('activo', 1)->where('eliminado', 0)
            ->whereHas('usuario', function ($q) use ($empresaId) {
                $q->where('empresa_id', $empresaId);
            });

        if (!empty($filtros['usuario_id'])) {
            $query->where('usuario_id', $filtros['usuario_id']);
        }

        if (!empty($filtros['rol_id'])) {
            $query->where('rol_id', $filtros['rol_id']);
        }

        return $query->paginate($perPage);
    }

    /**
     * @param array<string, mixed> $data
     * @throws AuthorizationException
     */
    public function asignar(array $data, ?Usuario $actor = null): RolUsuario
    {
        $usuarioId = (int) $data['usuario_id'];
        $rolId = (int) $data['rol_id'];

        $targetUsuario = $this->resolveTargetUsuario($usuarioId, $actor);
        $this->assertRoleAssignmentAllowed($actor, $targetUsuario, [$rolId]);

        $rolUsuario = RolUsuario::updateOrCreate(
            [
                'usuario_id' => $targetUsuario->id,
                'rol_id' => $rolId,
            ],
            [
                'activo' => 1,
                'eliminado' => 0,
            ]
        );

        $targetUsuario->clearPermissionCache();

        return $rolUsuario;
    }

    /**
     * @param array<string, mixed> $data
     * @throws AuthorizationException
     */
    public function actualizar(RolUsuario $rolUsuario, array $data, ?Usuario $actor = null): RolUsuario
    {
        $targetUsuario = $this->resolveTargetUsuario((int) $rolUsuario->usuario_id, $actor);

        $rolIds = isset($data['rol_id']) ? [(int) $data['rol_id']] : [(int) $rolUsuario->rol_id];
        $this->assertRoleAssignmentAllowed($actor, $targetUsuario, $rolIds);

        $rolUsuario->update($data);
        $targetUsuario->clearPermissionCache();

        return $rolUsuario;
    }

    /**
     * @throws AuthorizationException
     */
    public function eliminar(RolUsuario $rolUsuario, ?Usuario $actor = null): void
    {
        $targetUsuario = $this->resolveTargetUsuario((int) $rolUsuario->usuario_id, $actor);
        $this->assertCanModifyTarget($actor, $targetUsuario);

        $rolUsuario->update(['eliminado' => 1, 'activo' => 0]);
        $targetUsuario->clearPermissionCache();
    }

    /**
     * @return Collection<int, RolUsuario>
     */
    public function rolesPorUsuario(int $empresaId, int $usuarioId): Collection
    {
        Usuario::where('empresa_id', $empresaId)->findOrFail($usuarioId);

        return RolUsuario::where('usuario_id', $usuarioId)
            ->where('activo', 1)
            ->where('eliminado', 0)
            ->get();
    }

    /**
     * @return Collection<int, RolUsuario>
     */
    public function usuariosPorRol(int $empresaId, int $rolId): Collection
    {
        return RolUsuario::where('rol_id', $rolId)
            ->where('activo', 1)
            ->where('eliminado', 0)
            ->whereHas('usuario', function ($q) use ($empresaId) {
                $q->where('empresa_id', $empresaId);
            })
            ->get();
    }

    /**
     * @param array<int, int> $roles
     * @return array<int, RolUsuario>
     * @throws AuthorizationException
     */
    public function asignarRoles(int $empresaId, int $usuarioId, array $roles, ?Usuario $actor = null): array
    {
        $targetUsuario = $actor !== null
            ? $this->resolveTargetUsuario($usuarioId, $actor)
            : Usuario::where('empresa_id', $empresaId)->findOrFail($usuarioId);

        $this->assertRoleAssignmentAllowed($actor, $targetUsuario, array_map('intval', $roles));

        $rolesAsignados = [];

        DB::transaction(function () use ($targetUsuario, $roles, &$rolesAsignados): void {
            RolUsuario::where('usuario_id', $targetUsuario->id)
                ->update(['activo' => 0]);

            foreach ($roles as $rolId) {
                $rolesAsignados[] = RolUsuario::updateOrCreate(
                    [
                        'usuario_id' => $targetUsuario->id,
                        'rol_id' => (int) $rolId,
                    ],
                    [
                        'activo' => 1,
                        'eliminado' => 0,
                    ]
                );
            }
        });

        $targetUsuario->clearPermissionCache();

        return $rolesAsignados;
    }

    /**
     * @throws AuthorizationException
     */
    private function resolveTargetUsuario(int $usuarioId, ?Usuario $actor): Usuario
    {
        if ($actor !== null && !$actor->hasRole('Super Administrador')) {
            /** @var Usuario|null $target */
            $target = Usuario::find($usuarioId);
            if ($target === null) {
                throw new \Illuminate\Database\Eloquent\ModelNotFoundException('Usuario no encontrado.');
            }
            if ($target->empresa_id !== $actor->empresa_id) {
                throw new AuthorizationException('No tiene permisos para gestionar roles de usuarios de otra empresa.');
            }

            return $target;
        }

        return Usuario::findOrFail($usuarioId);
    }

    /**
     * @param array<int, int> $rolIds
     * @throws AuthorizationException
     */
    private function assertRoleAssignmentAllowed(?Usuario $actor, Usuario $targetUsuario, array $rolIds): void
    {
        if ($actor === null || $actor->hasRole('Super Administrador')) {
            return;
        }

        $this->assertCanModifyTarget($actor, $targetUsuario);

        if ($rolIds !== []) {
            $containsSuperAdmin = Rol::whereIn('id', $rolIds)
                ->where('nombre', 'Super Administrador')
                ->exists();

            if ($containsSuperAdmin) {
                throw new AuthorizationException('Solo un Super Administrador puede asignar el rol Super Administrador.');
            }
        }
    }

    /**
     * @throws AuthorizationException
     */
    private function assertCanModifyTarget(?Usuario $actor, Usuario $targetUsuario): void
    {
        if ($actor === null || $actor->hasRole('Super Administrador')) {
            return;
        }

        if ($targetUsuario->empresa_id !== $actor->empresa_id) {
            throw new AuthorizationException('No tiene permisos para gestionar usuarios de otra empresa.');
        }

        if ($targetUsuario->hasRole('Super Administrador')) {
            throw new AuthorizationException('No tiene permisos para modificar los roles de un Super Administrador.');
        }
    }
}
