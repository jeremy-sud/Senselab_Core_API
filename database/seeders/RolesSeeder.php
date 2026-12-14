<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RolesSeeder extends Seeder
{
    /**
     * Permisos exclusivos de administración de plataforma (multi-tenant/compliance global).
     * Solo se asignan al rol "Super Administrador", nunca al rol operativo "Administrador" de tenant.
     *
     * @var array<int, string>
     */
    public const PLATFORM_ONLY_PERMISSIONS = [
        'crear-roles',
        'editar-roles',
        'eliminar-roles',
        'crear-permisos',
        'editar-permisos',
        'eliminar-permisos',
        'ver-empresas',
        'crear-empresas',
        'editar-empresas',
        'eliminar-empresas',
        'ver-compliance',
        'aprobar-gdpr',
        'rechazar-gdpr',
        'ver-gdpr-estadisticas',
        'ver-audit-logs',
        'ver-retencion',
        'ejecutar-retencion',
        'ver-reportes-compliance',
        'ver-sistema-detalles',
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $roles = [
            [
                'nombre' => 'Super Administrador',
                'descripcion' => 'Acceso total absoluto al sistema - Solo fundadores',
                'activo' => true,
                'eliminado' => false,
            ],
            [
                'nombre' => 'Administrador',
                'descripcion' => 'Acceso operativo completo dentro de su empresa',
                'activo' => true,
                'eliminado' => false,
            ],
            [
                'nombre' => 'Gerente',
                'descripcion' => 'Acceso a gestión y reportes',
                'activo' => true,
                'eliminado' => false,
            ],
            [
                'nombre' => 'Contador',
                'descripcion' => 'Acceso a módulos contables y financieros',
                'activo' => true,
                'eliminado' => false,
            ],
            [
                'nombre' => 'Vendedor',
                'descripcion' => 'Acceso a ventas, clientes y facturación',
                'activo' => true,
                'eliminado' => false,
            ],
            [
                'nombre' => 'Comprador',
                'descripcion' => 'Acceso a compras y proveedores',
                'activo' => true,
                'eliminado' => false,
            ],
            [
                'nombre' => 'Bodeguero',
                'descripcion' => 'Acceso a inventario y almacenes',
                'activo' => true,
                'eliminado' => false,
            ],
            [
                'nombre' => 'Usuario',
                'descripcion' => 'Acceso básico de solo lectura',
                'activo' => true,
                'eliminado' => false,
            ],
        ];

        foreach ($roles as $rol) {
            DB::table('roles')->updateOrInsert(
                ['nombre' => $rol['nombre']],
                $rol
            );
        }

        // Sincronizar idempotentemente permisos segregando plataforma vs tenant:
        // - Super Administrador: 100% de permisos activos
        // - Administrador: solo permisos operativos de tenant (excluye PLATFORM_ONLY_PERMISSIONS)
        $superAdminId = DB::table('roles')->where('nombre', 'Super Administrador')->value('id');
        $tenantAdminId = DB::table('roles')->where('nombre', 'Administrador')->value('id');

        $allPermisos = DB::table('permisos')
            ->where('activo', true)
            ->where('eliminado', false)
            ->get(['id', 'slug']);

        if ($allPermisos->isNotEmpty()) {
            $now = now();
            $platformSet = array_flip(self::PLATFORM_ONLY_PERMISSIONS);

            if ($superAdminId !== null) {
                $this->syncRolePermissions((int) $superAdminId, $allPermisos->pluck('id')->map(fn ($id) => (int) $id)->all(), $now);
            }

            if ($tenantAdminId !== null) {
                $tenantPermisoIds = $allPermisos
                    ->reject(static fn (object $permiso): bool => isset($platformSet[(string) $permiso->slug]))
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->values()
                    ->all();

                $platformPermisoIds = $allPermisos
                    ->filter(static fn (object $permiso): bool => isset($platformSet[(string) $permiso->slug]))
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->values()
                    ->all();

                if ($platformPermisoIds !== []) {
                    DB::table('roles_permisos')
                        ->where('rol_id', (int) $tenantAdminId)
                        ->whereIn('permiso_id', $platformPermisoIds)
                        ->delete();
                }

                $this->syncRolePermissions((int) $tenantAdminId, $tenantPermisoIds, $now);
            }
        }

        if ($this->command) {
            $this->command->info('✓ Roles cargados y sincronizados con permisos RBAC segregados exitosamente.');
        }
    }

    /**
     * @param array<int, int> $permisoIds
     */
    private function syncRolePermissions(int $rolId, array $permisoIds, \DateTimeInterface $now): void
    {
        $existing = DB::table('roles_permisos')
            ->where('rol_id', $rolId)
            ->pluck('permiso_id')
            ->flip();

        $toInsert = [];
        foreach ($permisoIds as $permisoId) {
            if (!$existing->has($permisoId)) {
                $toInsert[] = [
                    'rol_id' => $rolId,
                    'permiso_id' => $permisoId,
                    'activo' => true,
                    'creado_en' => $now,
                    'actualizado_en' => $now,
                ];
            }
        }

        foreach (array_chunk($toInsert, 200) as $chunk) {
            DB::table('roles_permisos')->insert($chunk);
        }
    }
}
