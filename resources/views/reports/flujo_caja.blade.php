<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Flujo de Caja</title>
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
    <h1>Estado de Flujo de Caja</h1>
    <div class="meta">
        Período: {{ $data['periodo']['inicio'] ?? '' }} al {{ $data['periodo']['fin'] ?? '' }} |
        Moneda: {{ $data['moneda'] ?? 'CRC' }} |
        Generado: {{ now()->format('d/m/Y H:i') }}
    </div>

    <h2>Actividades Operativas</h2>
    <table>
        <thead>
            <tr>
                <th>Concepto</th>
                <th class="num" style="width: 28%;">Monto</th>
            </tr>
        </thead>
        <tbody>
            @foreach($data['actividades_operativas'] ?? [] as $concepto => $monto)
                <tr>
                    <td>{{ ucfirst(str_replace('_', ' ', (string) $concepto)) }}</td>
                    <td class="num">{{ number_format((float) $monto, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>Totales</h2>
    <table>
        <tbody>
            <tr><td>Total Ingresos</td><td class="num">{{ number_format((float) ($data['totales']['total_ingresos'] ?? 0), 2) }}</td></tr>
            <tr><td>Total Egresos</td><td class="num">{{ number_format((float) ($data['totales']['total_egresos'] ?? 0), 2) }}</td></tr>
            <tr class="total-row"><td>Flujo Neto</td><td class="num">{{ number_format((float) ($data['totales']['flujo_neto'] ?? 0), 2) }}</td></tr>
        </tbody>
    </table>
</body>
</html>
