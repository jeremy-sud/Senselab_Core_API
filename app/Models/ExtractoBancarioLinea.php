<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modelo ExtractoBancarioLinea — Líneas de extracto bancario CSV importadas (FASE 49).
 *
 * Almacena las transacciones provenientes del banco de forma independiente a
 * `movimientos_bancarios` (libros contables) para prevenir auto-conciliación.
 *
 * @property int $id
 * @property int $empresa_id
 * @property int $cuenta_bancaria_id
 * @property int|null $conciliacion_bancaria_id
 * @property int|null $movimiento_bancario_id
 * @property string $banco
 * @property \Illuminate\Support\Carbon $fecha_movimiento
 * @property string $tipo_movimiento
 * @property string|null $numero_referencia
 * @property string $descripcion
 * @property string $monto
 * @property int $line_seq
 * @property string $dedupe_hash
 * @property bool $conciliado
 * @property \Illuminate\Support\Carbon|null $fecha_conciliacion
 */
class ExtractoBancarioLinea extends Model
{
    /** @use HasFactory<\Database\Factories\ExtractoBancarioLineaFactory> */
    use HasFactory;
    use BelongsToTenant;

    protected $table = 'extractos_bancarios_lineas';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'cuenta_bancaria_id',
        'conciliacion_bancaria_id',
        'movimiento_bancario_id',
        'banco',
        'fecha_movimiento',
        'tipo_movimiento',
        'numero_referencia',
        'descripcion',
        'monto',
        'line_seq',
        'dedupe_hash',
        'conciliado',
        'fecha_conciliacion',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'fecha_movimiento' => 'date',
        'fecha_conciliacion' => 'date',
        'monto' => 'decimal:2',
        'line_seq' => 'integer',
        'conciliado' => 'boolean',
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
     * @return BelongsTo<ConciliacionBancaria, $this>
     */
    public function conciliacionBancaria(): BelongsTo
    {
        return $this->belongsTo(ConciliacionBancaria::class, 'conciliacion_bancaria_id');
    }

    /**
     * @return BelongsTo<MovimientoBancario, $this>
     */
    public function movimientoBancario(): BelongsTo
    {
        return $this->belongsTo(MovimientoBancario::class, 'movimiento_bancario_id');
    }

    /**
     * Calcula el hash determinístico de deduplicación del extracto bancario.
     */
    public static function generarHashDeduplicacion(
        int $cuentaBancariaId,
        string $fecha,
        string $tipoMovimiento,
        string $monto,
        ?string $referencia,
        int $lineSeq
    ): string {
        $ref50 = substr(trim((string) $referencia), 0, 50);
        $montoNormalizado = is_numeric($monto) ? $monto : '0';

        return hash('sha256', implode('|', [
            (string) $cuentaBancariaId,
            $fecha,
            strtolower(trim($tipoMovimiento)),
            bcadd($montoNormalizado, '0', 2),
            $ref50,
            (string) $lineSeq,
        ]));
    }
}
