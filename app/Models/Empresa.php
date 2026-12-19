<?php

declare(strict_types=1);

namespace App\Models;

/** @use HasFactory<\Database\Factories\EmpresaFactory> */
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Spatie\Multitenancy\Models\Tenant;
use App\Traits\HasCustomSoftDeletes;
use App\Traits\HasAuditFields;
use App\Traits\HasActiveScope;

class Empresa extends Tenant
{
    /** @use HasFactory<\Database\Factories\EmpresaFactory> */
    use HasFactory;
    use HasCustomSoftDeletes;
    use HasAuditFields;
    use HasActiveScope;

    protected $table = 'empresas';

    protected $fillable = [
        'nombre',
        'nombre_comercial',
        'razon_social',
        'num_identificacion_dgt',
        'tipo_identificacion',
        'actividad_economica_principal',
        'proveedor_sistemas', // Nuevo en v4.4 - Identificación del proveedor del sistema
        'direccion',
        'provincia',
        'canton',
        'distrito',
        'barrio',
        'registro_fiscal_8707',
        'telefono',
        'email',
        'subdominio',
        'certificado_llave_fe',
        'pin_llave_fe_hash',
        'prefijo_orden_compra',
        'moneda_defecto',
        'regimen_tributario_id',
        'ai_data_processing_consent',
        'activo',
    ];

    protected $hidden = [
        'certificado_llave_fe',
        'pin_llave_fe_hash'
    ];

    protected $casts = [
        'ai_data_processing_consent' => 'boolean',
        'activo' => 'boolean',
        'eliminado' => 'boolean',
        'creado_en' => 'datetime',
        'actualizado_en' => 'datetime'
    ];

    /**
     * Nombres personalizados de las marcas de tiempo.
     */
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    // Relaciones principales
    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\Almacen, $this>
     */
    public function almacenes(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Almacen::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\Sucursal, $this>
     */
    public function sucursales(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Sucursal::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\Producto, $this>
     */
    public function productos(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Producto::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\Cliente, $this>
     */
    public function clientes(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Cliente::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\Usuario, $this>
     */
    public function usuarios(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Usuario::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\Configuracion, $this>
     */
    public function configuraciones(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Configuracion::class);
    }

    // Relaciones de documentos
    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\Venta, $this>
     */
    public function ventas(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Venta::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\ComprobanteRecibidoElectronico, $this>
     */
    public function comprobantesRecibidos(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ComprobanteRecibidoElectronico::class);
    }

    // Relaciones de catálogos
    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\CategoriaProducto, $this>
     */
    public function categoriasProductos(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CategoriaProducto::class);
    }

    // Relación con régimen tributario
    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\RegimenTributario, $this>
     */
    public function regimenTributario(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(RegimenTributario::class);
    }

    // Relaciones adicionales
    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\Proveedor, $this>
     */
    public function proveedores(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Proveedor::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\Empleado, $this>
     */
    public function empleados(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Empleado::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\OrdenCompra, $this>
     */
    public function ordenesCompra(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(OrdenCompra::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\CuentaContable, $this>
     */
    public function cuentasContables(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CuentaContable::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\AsientoContable, $this>
     */
    public function asientosContables(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AsientoContable::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\Presupuesto, $this>
     */
    public function presupuestos(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Presupuesto::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\CajaChica, $this>
     */
    public function cajaChica(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CajaChica::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\CuentaPorCobrar, $this>
     */
    public function cuentasPorCobrar(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CuentaPorCobrar::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\CuentaPorPagar, $this>
     */
    public function cuentasPorPagar(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CuentaPorPagar::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\PeriodoNomina, $this>
     */
    public function periodosNomina(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PeriodoNomina::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\Etiqueta, $this>
     */
    public function etiquetas(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Etiqueta::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\Ruta, $this>
     */
    public function rutas(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Ruta::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\ConsecutivoFe, $this>
     */
    public function consecutivosFe(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ConsecutivoFe::class);
    }

    // Scopes
    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeActivos(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('activo', true)->where('eliminado', false);
    }
}
