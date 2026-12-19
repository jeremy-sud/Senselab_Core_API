<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modelo ConciliacionBancaria — Conciliación Bancaria SINPE / ACH (FASE 26.4).
 *
 * @property int $id
 * @property int $empresa_id
 * @property int $cuenta_bancaria_id
 * @property int|null $usuario_id
 * @property string $banco
 * @property \Illuminate\Support\Carbon $periodo_inicio
 * @property \Illuminate\Support\Carbon $periodo_fin
 * @property string $saldo_banco
 * @property string $saldo_libros
 * @property string $diferencia
 * @property int $total_extracto
 * @property int $total_conciliados
 * @property int $total_pendientes
 * @property string $estado
 * @property array<string, mixed>|null $resumen_matching
 */
class ConciliacionBancaria extends Model
{
    /** @use HasFactory<\Database\Factories\ConciliacionBancariaFactory> */
    use HasFactory;
    use BelongsToTenant;

    protected $table = 'conciliaciones_bancarias';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'cuenta_bancaria_id',
        'usuario_id',
        'banco',
        'periodo_inicio',
        'periodo_fin',
        'saldo_banco',
        'saldo_libros',
        'diferencia',
        'total_extracto',
        'total_conciliados',
        'total_pendientes',
        'estado',
        'resumen_matching',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'periodo_inicio' => 'date',
        'periodo_fin' => 'date',
        'saldo_banco' => 'decimal:2',
        'saldo_libros' => 'decimal:2',
        'diferencia' => 'decimal:2',
        'total_extracto' => 'integer',
        'total_conciliados' => 'integer',
        'total_pendientes' => 'integer',
        'resumen_matching' => 'array',
    ];

    /**
     * @return BelongsTo<Empresa, $this>
     */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    /**
     * @return BelongsTo<CuentaBancaria, $this>
     */
    public function cuentaBancaria(): BelongsTo
    {
        return $this->belongsTo(CuentaBancaria::class, 'cuenta_bancaria_id');
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
