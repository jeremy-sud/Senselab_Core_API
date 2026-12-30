<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Estado de Resultados</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 12px; color: #1f2937; }
        h1 { font-size: 18px; margin-bottom: 4px; }
        h2 { font-size: 13px; margin-top: 16px; margin-bottom: 6px; color: #111827; border-bottom: 1px solid #d1d5db; padding-bottom: 3px; }
        .meta { color: #4b5563; margin-bottom: 14px; font-size: 11px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        th, td { border: 1px solid #e5e7eb; padding: 6px 8px; text-align: left; }
        th { background-color: #f3f4f6; font-weight: bold; }
        .num { text-align: right; }
        .total-row { font-weight: bold; background-color: #f9fafb; }
    </style>
</head>
<body>
    <h1>Estado de Resultados (P&amp;L)</h1>
    <div class="meta">
        Período: {{ $data['periodo']['inicio'] ?? '' }} al {{ $data['periodo']['fin'] ?? '' }} |
        Moneda: {{ $data['moneda'] ?? 'CRC' }} |
        Generado: {{ now()->format('d/m/Y H:i') }}
    </div>

    @foreach(['ingresos' => 'Ingresos', 'costos_venta' => 'Costos de Venta', 'gastos_operativos' => 'Gastos Operativos'] as $key => $label)
        <h2>{{ $label }}</h2>
        <table>
            <thead>
                <tr>
                    <th style="width: 22%;">Código</th>
                    <th>Cuenta</th>
                    <th class="num" style="width: 24%;">Monto</th>
                </tr>
            </thead>
            <tbody>
                @forelse($data[$key] ?? [] as $item)
                    <tr>
                        <td>{{ $item['codigo'] ?? '' }}</td>
                        <td>{{ $item['nombre'] ?? '' }}</td>
                        <td class="num">{{ number_format((float) ($item['monto'] ?? 0), 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3">Sin movimientos en el período</td></tr>
                @endforelse
            </tbody>
        </table>
    @endforeach

    <h2>Resumen de Resultados</h2>
    <table>
        <tbody>
            <tr><td>Total Ingresos</td><td class="num">{{ number_format((float) ($data['totales']['total_ingresos'] ?? 0), 2) }}</td></tr>
            <tr><td>Total Costos de Venta</td><td class="num">{{ number_format((float) ($data['totales']['total_costos'] ?? 0), 2) }}</td></tr>
            <tr class="total-row"><td>Utilidad Bruta</td><td class="num">{{ number_format((float) ($data['totales']['utilidad_bruta'] ?? 0), 2) }}</td></tr>
            <tr><td>Total Gastos Operativos</td><td class="num">{{ number_format((float) ($data['totales']['total_gastos'] ?? 0), 2) }}</td></tr>
            <tr class="total-row"><td>Utilidad Neta</td><td class="num">{{ number_format((float) ($data['totales']['utilidad_neta'] ?? 0), 2) }}</td></tr>
        </tbody>
    </table>
</body>
</html>
