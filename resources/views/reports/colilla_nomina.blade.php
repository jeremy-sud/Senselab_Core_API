<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Colilla de Pago de Nómina</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 12px; color: #1f2937; }
        h1 { font-size: 17px; margin-bottom: 4px; }
        .meta { color: #4b5563; margin-bottom: 14px; font-size: 11px; line-height: 1.5; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #d1d5db; padding: 6px 8px; text-align: left; }
        th { background-color: #f3f4f6; }
        .num { text-align: right; }
        .total-row { font-weight: bold; background-color: #f9fafb; }
        .deduccion { color: #991b1b; }
    </style>
</head>
<body>
    <h1>Colilla / Comprobante de Pago de Nómina</h1>
    <div class="meta">
        <strong>Empresa:</strong> {{ $empresa->razon_social ?? $empresa->nombre ?? '' }} ({{ $empresa->num_identificacion_dgt ?? '' }})<br>
        <strong>Empleado:</strong> {{ $empleado->nombre_completo ?? trim(($empleado->nombre ?? '') . ' ' . ($empleado->primer_apellido ?? '') . ' ' . ($empleado->segundo_apellido ?? '')) }}
        — Cédula: {{ $empleado->numero_documento ?? '' }}<br>
        <strong>Período:</strong> {{ $periodo->nombre_periodo ?? '' }}
        ({{ $periodo->fecha_inicio ? \Carbon\Carbon::parse((string) $periodo->fecha_inicio)->format('d/m/Y') : '' }}
        - {{ $periodo->fecha_fin ? \Carbon\Carbon::parse((string) $periodo->fecha_fin)->format('d/m/Y') : '' }})<br>
        <strong>Emitido:</strong> {{ now('America/Costa_Rica')->format('d/m/Y H:i') }}
    </div>

    <table>
        <thead>
            <tr>
                <th>Concepto</th>
                <th class="num" style="width: 28%;">Monto (CRC)</th>
            </tr>
        </thead>
        <tbody>
            <tr><td>Salario Bruto Ordinario</td><td class="num">{{ number_format((float) ($nomina->salario_bruto ?? 0), 2) }}</td></tr>
            <tr><td>Horas Extra ({{ number_format((float) ($nomina->horas_extras ?? 0), 2) }} h)</td><td class="num">{{ number_format((float) ($nomina->monto_horas_extras ?? 0), 2) }}</td></tr>
            <tr><td>Bonificaciones</td><td class="num">{{ number_format((float) ($nomina->bonificaciones ?? 0), 2) }}</td></tr>
            <tr class="total-row"><td>Total Devengado</td><td class="num">{{ number_format((float) ($nomina->total_devengado ?? 0), 2) }}</td></tr>
            <tr class="deduccion"><td>Cuota Obrera CCSS (SEM / IVM / BP)</td><td class="num">-{{ number_format((float) ($nomina->deducciones_ccss ?? 0), 2) }}</td></tr>
            <tr class="deduccion"><td>Impuesto Único sobre el Salario (Art. 33 LISR)</td><td class="num">-{{ number_format((float) ($nomina->deducciones_impuesto_renta ?? 0), 2) }}</td></tr>
            <tr class="deduccion"><td>Otras Deducciones</td><td class="num">-{{ number_format((float) ($nomina->otras_deducciones ?? 0), 2) }}</td></tr>
            <tr class="total-row deduccion"><td>Total Deducciones</td><td class="num">-{{ number_format((float) ($nomina->total_deducciones ?? 0), 2) }}</td></tr>
            <tr class="total-row"><td>Salario Neto a Pagar</td><td class="num">{{ number_format((float) ($nomina->salario_neto ?? 0), 2) }}</td></tr>
        </tbody>
    </table>
</body>
</html>
