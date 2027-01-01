<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;
use App\Traits\HasCustomSoftDeletes;
use App\Traits\HasAuditFields;
use App\Traits\HasActiveScope;
use App\Traits\HasPermissionCache;

class Usuario extends Authenticatable
{
    use HasApiTokens;
    /** @use HasFactory<\Database\Factories\UsuarioFactory> */
    use HasFactory;
    use HasCustomSoftDeletes;
    use HasAuditFields;
    use HasActiveScope;
    use HasPermissionCache;

    /**
     * Campo de password personalizado
     *
     * @return string
     */
    public function getAuthPassword(): ?string
    {
        return $this->password_hash;
    }

    /**
     * Tabla asociada al modelo.
     *
     * @var string
     */
    protected $table = 'usuarios';

    /**
     * Clave primaria de la tabla.
     *
     * @var string
     */
    protected $primaryKey = 'id';

    /**
     * Atributos que se pueden asignar de manera masiva.
     *
     * @var list<string>
     */
    protected $fillable = [
        'nombre',
        'apellidos',
        'cargo_id',
        'email',
        'password_hash',
        'empresa_id',
        'telefono',
        'direccion',
        'activo',
        'eliminado',
    ];

    /**
     * Atributos ocultos en serialización JSON.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password_hash',
        'mfa_secret',
        'mfa_recovery_codes',
        'mfa_last_used_step',
    ];

    /**
     * Atributos que deben ser convertidos a tipos nativos.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'activo' => 'boolean',
        'eliminado' => 'boolean',
        'creado_en' => 'datetime',
        'actualizado_en' => 'datetime',
        'mfa_secret' => 'encrypted',
        'mfa_enabled' => 'boolean',
        'mfa_confirmed_at' => 'datetime',
        'mfa_recovery_codes' => 'encrypted:array',
        'mfa_last_used_step' => 'integer',
        'preferences' => 'array',
    ];

    /**
     * Indica si el modelo tiene marcas de tiempo.
     *
     * @var bool
     */
    public $timestamps = true;

    /**
     * Nombres personalizados de las marcas de tiempo.
     */
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    /**
     * Relación con el modelo Empresa.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Empresa, $this>
     */
    public function empresa(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    /**
     * Relación con el modelo Cargo.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Cargo, $this>
     */
    public function cargo(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Cargo::class, 'cargo_id');
    }

    /**
     * Relación muchos a muchos con Rol.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany<\App\Models\Rol, $this>
     */
    public function roles(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Rol::class, 'rol_usuario', 'usuario_id', 'rol_id')
                    ->wherePivot('activo', true)
                    ->wherePivot('eliminado', false)
                    ->withTimestamps('creado_en', 'actualizado_en');
    }

    /**
     * Relación con Ventas creadas por el usuario.
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\Venta, $this>
     */
    public function ventas(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Venta::class, 'usuario_id');
    }

    /**
     * Relación con Órdenes de Compra creadas por el usuario.
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\OrdenCompra, $this>
     */
    public function ordenesCompra(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(OrdenCompra::class, 'usuario_id');
    }

    /**
     * Relación con Asientos Contables creados por el usuario.
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\AsientoContable, $this>
     */
    public function asientosContables(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AsientoContable::class, 'usuario_id');
    }

    /**
     * Scope para filtrar solo los registros activos.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeActivos(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('activo', true);
    }

    /**
     * Scope para filtrar solo los registros no eliminados.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeNoEliminados(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('eliminado', false);
    }

    /**
     * Verificar si el usuario tiene un permiso específico.
     *
     * @param string $permissionSlug Slug del permiso
     * @return bool
     */
    public function hasPermission(string $permissionSlug): bool
    {
        // Usar cache de permisos para mejor performance
        return $this->hasCachedPermission($permissionSlug);
    }

    /**
     * Verificar si el usuario tiene un rol específico.
     *
     * @param string $roleName Nombre del rol
     * @return bool
     */
    public function hasRole(string $roleName): bool
    {
        return $this->roles()
            ->where('nombre', $roleName)
            ->where('roles.activo', true)
            ->where('roles.eliminado', false)
            ->exists();
    }

    /**
     * Verificar si el usuario tiene alguno de los roles especificados.
     *
     * @param array<string> $roleNames Array de nombres de roles
     * @return bool
     */
    public function hasAnyRole(array $roleNames): bool
    {
        return $this->roles()
            ->whereIn('nombre', $roleNames)
            ->where('roles.activo', true)
            ->where('roles.eliminado', false)
            ->exists();
    }

    /**
     * @return array<int, string>
     */
    protected function loadPermissionsFromDatabase(): array
    {
        return $this->getAllPermissions();
    }

    /**
     * Obtener todos los permisos del usuario a través de sus roles.
     *
     * @return array<int, string> Array de slugs de permisos
     */
    public function getAllPermissions(): array
    {
        return \App\Models\Permiso::whereHas('roles', function (\Illuminate\Database\Eloquent\Builder $query) {
            $query->whereHas('usuarios', function (\Illuminate\Database\Eloquent\Builder $q) {
                $q->where('usuarios.id', $this->id)
                  ->where('rol_usuario.activo', true);
            })
            ->where('roles.activo', true)
            ->where('roles.eliminado', false);
        })
        ->where('permisos.activo', true)
        ->where('permisos.eliminado', false)
        ->pluck('slug')
        ->toArray();
    }

    /**
     * Asignar roles al usuario.
     *
     * @param array<int> $roleIds Array de IDs de roles
     * @return void
     */
    public function assignRoles(array $roleIds): void
    {
        // Primero, desactivar todos los roles actuales
        \Illuminate\Support\Facades\DB::table('rol_usuario')
            ->where('usuario_id', $this->id)
            ->update(['activo' => false]);

        // Luego, asignar o reactivar los nuevos roles
        foreach ($roleIds as $roleId) {
            \Illuminate\Support\Facades\DB::table('rol_usuario')
                ->updateOrInsert(
                    ['usuario_id' => $this->id, 'rol_id' => $roleId],
                    ['activo' => true, 'eliminado' => false]
                );
        }

        $this->clearPermissionCache();
    }
}
