<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de Ventas</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 11px; color: #1f2937; }
        h1 { font-size: 17px; margin-bottom: 4px; }
        .meta { color: #4b5563; margin-bottom: 12px; font-size: 10px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #e5e7eb; padding: 5px 7px; text-align: left; }
        th { background-color: #f3f4f6; font-weight: bold; }
        .num { text-align: right; }
    </style>
</head>
<body>
    <h1>Reporte de Ventas</h1>
    <div class="meta">
        Empresa: {{ $empresa->nombre ?? 'Senselab' }} |
        Generado: {{ now()->format('d/m/Y H:i') }}
    </div>

    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Fecha</th>
                <th>Cliente</th>
                <th>Estado</th>
                <th class="num">Total</th>
            </tr>
        </thead>
        <tbody>
            @forelse($ventas ?? [] as $venta)
                <tr>
                    <td>{{ $venta->numero_factura ?? $venta->id }}</td>
                    <td>{{ $venta->fecha_venta ? \Carbon\Carbon::parse($venta->fecha_venta)->format('d/m/Y') : '' }}</td>
                    <td>{{ $venta->cliente->nombre ?? 'Consumidor Final' }}</td>
                    <td>{{ $venta->estado_venta ?? '' }}</td>
                    <td class="num">{{ number_format((float) ($venta->monto_total_venta ?? 0), 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="5">Sin ventas en el período seleccionado</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
