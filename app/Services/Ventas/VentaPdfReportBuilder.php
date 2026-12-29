<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\Models\Venta;
use App\Support\Money\BcMath;

/**
 * Generador de reportes PDF de ventas vía DomPDF (FASE 61.2).
 */
class VentaPdfReportBuilder
{
    /**
     * Generar reporte PDF de ventas para un período.
     *
     * @param array<string, mixed> $filtros
     */
    public function generar(int $empresaId, array $filtros = []): string
    {
        $query = Venta::withoutGlobalScopes()
            ->with('cliente')
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false);

        if (!empty($filtros['fecha_inicio'])) {
            $query->whereDate('fecha_venta', '>=', (string) $filtros['fecha_inicio']);
        }
        if (!empty($filtros['fecha_fin'])) {
            $query->whereDate('fecha_venta', '<=', (string) $filtros['fecha_fin']);
        }
        if (!empty($filtros['estado'])) {
            $query->where('estado_venta', (string) $filtros['estado']);
        }

        $ventas = $query->orderByDesc('fecha_venta')->limit(500)->get();
        $totalGeneral = '0.00';
        $rowsHtml = '';

        foreach ($ventas as $v) {
            $montoStr = BcMath::decimal($v->monto_total_venta ?? 0, 2);
            $totalGeneral = bcadd($totalGeneral, $montoStr, 2);
            $clienteNombre = e((string) ($v->cliente->nombre ?? 'Consumidor Final'));
            $numero = e((string) ($v->numero_comprobante ?? $v->id));
            $fecha = e((string) $v->fecha_venta);
            $estado = e((string) ($v->estado_venta ?? 'Completada'));
            $montoFmt = number_format((float) $montoStr, 2);
            $rowsHtml .= "<tr><td>{$numero}</td><td>{$fecha}</td><td>{$clienteNombre}</td><td>{$estado}</td><td style='text-align:right'>{$montoFmt}</td></tr>";
        }

        $totalFmt = number_format((float) $totalGeneral, 2);
        $count = $ventas->count();
        $generado = now()->format('Y-m-d H:i:s');
        $html = "<!DOCTYPE html><html><head><meta charset='utf-8'><style>body{font-family:DejaVu Sans,sans-serif;font-size:12px}table{width:100%;border-collapse:collapse;margin-top:12px}th,td{border:1px solid #ddd;padding:6px}th{background:#f4f4f4;text-align:left}</style></head><body><h2>Reporte de Ventas — Senselab ERP</h2><p>Generado: {$generado} | Total registros: {$count} | Total acumulado: {$totalFmt}</p><table><thead><tr><th>Comprobante</th><th>Fecha</th><th>Cliente</th><th>Estado</th><th>Total</th></tr></thead><tbody>{$rowsHtml}</tbody></table></body></html>";

        return \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->output();
    }
}
