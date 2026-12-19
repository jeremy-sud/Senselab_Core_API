<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\ParametroPlanillaFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Modelo global de parámetros regulatorios versionados por fecha de vigencia
 * para cálculo de Planilla, CCSS, INS, Impuesto al Salario (Art. 33 LISR) y
 * prestaciones laborales de Costa Rica (FASE 56 — DOM-12 / FASE 26.1).
 *
 * Excepción documentada a Regla 1 (catálogo global normativo como RegimenTributario).
 *
 * @property int $id
 * @property \Illuminate\Support\Carbon $vigente_desde
 * @property \Illuminate\Support\Carbon|null $vigente_hasta
 * @property string $tipo
 * @property string $clave
 * @property string $nombre
 * @property string|null $porcentaje
 * @property string|null $monto_desde
 * @property string|null $monto_hasta
 * @property string|null $monto_fijo
 * @property int $orden
 * @property string|null $descripcion
 * @property bool $activo
 */
class ParametroPlanilla extends Model
{
    /** @use HasFactory<ParametroPlanillaFactory> */
    use HasFactory;

    public const string TIPO_CCSS_OBRERO = 'ccss_obrero';
    public const string TIPO_CCSS_PATRONAL = 'ccss_patronal';
    public const string TIPO_INS_RIESGOS = 'ins_riesgos';
    public const string TIPO_LISR_TRAMO = 'lisr_tramo';
    public const string TIPO_LISR_CREDITO = 'lisr_credito';
    public const string TIPO_PRESTACION = 'prestacion';
    public const string TIPO_CESANTIA_TRAMO = 'cesantia_tramo';

    protected $table = 'parametros_planilla';

    /** @var list<string> */
    protected $fillable = [
        'vigente_desde',
        'vigente_hasta',
        'tipo',
        'clave',
        'nombre',
        'porcentaje',
        'monto_desde',
        'monto_hasta',
        'monto_fijo',
        'orden',
        'descripcion',
        'activo',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'vigente_desde' => 'date',
        'vigente_hasta' => 'date',
        'porcentaje' => 'decimal:4',
        'monto_desde' => 'decimal:2',
        'monto_hasta' => 'decimal:2',
        'monto_fijo' => 'decimal:2',
        'orden' => 'integer',
        'activo' => 'boolean',
    ];

    /**
     * Filtra parámetros activos vigentes en la fecha indicada.
     *
     * @param Builder<ParametroPlanilla> $query
     * @return Builder<ParametroPlanilla>
     */
    public function scopeVigentesEn(Builder $query, CarbonInterface|string $fecha): Builder
    {
        $fechaStr = $fecha instanceof CarbonInterface ? $fecha->toDateString() : (string) $fecha;

        return $query->where('activo', true)
            ->whereDate('vigente_desde', '<=', $fechaStr)
            ->where(static function (Builder $sub) use ($fechaStr): void {
                $sub->whereNull('vigente_hasta')
                    ->orWhereDate('vigente_hasta', '>=', $fechaStr);
            });
    }

    /**
     * Obtiene la versión más reciente vigente para un `tipo` dado en una fecha.
     * Si existen múltiples vigencias históricas (ej. 2025 vs 2026), selecciona la última `vigente_desde <= fecha`.
     *
     * @return Collection<int, ParametroPlanilla>
     */
    public static function obtenerVigentesPorTipo(string $tipo, CarbonInterface|string $fecha): Collection
    {
        $fechaStr = $fecha instanceof CarbonInterface ? $fecha->toDateString() : (string) $fecha;

        $ultimaVigencia = static::query()
            ->vigentesEn($fechaStr)
            ->where('tipo', $tipo)
            ->max('vigente_desde');

        if ($ultimaVigencia === null) {
            return new Collection();
        }

        $ultimaVigenciaStr = \Carbon\Carbon::parse((string) $ultimaVigencia)->toDateString();

        /** @var Collection<int, ParametroPlanilla> $rows */
        $rows = static::query()
            ->vigentesEn($fechaStr)
            ->where('tipo', $tipo)
            ->whereDate('vigente_desde', $ultimaVigenciaStr)
            ->orderBy('orden')
            ->orderBy('id')
            ->get();

        return $rows;
    }
}
