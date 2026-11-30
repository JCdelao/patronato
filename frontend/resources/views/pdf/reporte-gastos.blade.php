@php
    use Carbon\CarbonImmutable;
    use Patronato\Backend\Reportes\ReporteGastos;

    $lempiras = fn (string $monto): string => 'L '.number_format((float) $monto, 2, '.', ',');
    $fecha = fn (string $valor): string => CarbonImmutable::parse($valor)->locale('es')->isoFormat('D [de] MMMM [de] YYYY');
    $filtros = $reporte->filtros;
    $totales = $reporte->totales;
    $notas = [
        'con_proveedor' => 'Gastos vigentes agrupados por el proveedor tal como se registró.',
        'sin_proveedor' => 'Gastos vigentes registrados sin proveedor.',
        'anulados' => 'Solo son informativos: no suman en ningún total.',
    ];
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Gastos por categoría y proveedor</title>
    <style>
        @page { margin: 28px 32px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #1f2933; }
        h1 { font-size: 16px; margin: 0 0 4px; }
        h2 { font-size: 12px; margin: 16px 0 4px; }
        .filtros, .nota { color: #52606d; margin-bottom: 8px; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; background: #f0f4f8; padding: 4px; }
        td { padding: 3px 4px; border-bottom: 1px solid #d9e2ec; vertical-align: top; }
        .derecha { text-align: right; }
        .subtotal td { font-weight: bold; }
        .total td { font-weight: bold; border-bottom: none; }
        .proveedor { white-space: pre-wrap; }
        .resumen { width: 60%; }
    </style>
</head>
<body>
    @include('pdf.partials.encabezado-reporte')

    <h1>Gastos por categoría y proveedor</h1>
    <div class="filtros">
        Del {{ $fecha($filtros['desde']) }} al {{ $fecha($filtros['hasta']) }}
        · Categoría: {{ $filtros['categoria'] ?? 'Todas' }}
        · Proveedor: <span class="proveedor">{{ ReporteGastos::filtroProveedor($filtros) }}</span>
    </div>

    <h2>Totales</h2>
    <table class="resumen">
        <tbody>
            <tr class="total"><td>Total vigente</td><td class="derecha">{{ $totales['vigentes']['gastos'] }}</td><td class="derecha">{{ $lempiras($totales['vigentes']['monto']) }}</td></tr>
            <tr class="total"><td>Total anulado (no suma)</td><td class="derecha">{{ $totales['anulados']['gastos'] }}</td><td class="derecha">{{ $lempiras($totales['anulados']['monto']) }}</td></tr>
        </tbody>
    </table>

    @foreach (ReporteGastos::SECCIONES as $clave => $titulo)
        @php($seccion = $reporte->resumen[$clave])
        <h2>{{ $titulo }}</h2>
        <div class="nota">{{ $notas[$clave] }}</div>
        <table>
            <thead>
                <tr>
                    <th>Categoría</th>
                    @if ($clave !== 'sin_proveedor')
                        <th>Proveedor</th>
                    @endif
                    <th class="derecha">Gastos</th>
                    <th class="derecha">Monto</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($seccion['categorias'] as $categoria)
                    @if ($clave !== 'sin_proveedor')
                        @foreach ($categoria['proveedores'] as $proveedor)
                            <tr>
                                <td>{{ $categoria['categoria'] }}</td>
                                <td class="proveedor">{{ $proveedor['proveedor'] ?? ReporteGastos::SIN_PROVEEDOR }}</td>
                                <td class="derecha">{{ $proveedor['gastos'] }}</td>
                                <td class="derecha">{{ $lempiras($proveedor['monto']) }}</td>
                            </tr>
                        @endforeach
                        <tr class="subtotal">
                            <td colspan="2">Subtotal de {{ $categoria['categoria'] }}</td>
                            <td class="derecha">{{ $categoria['gastos'] }}</td>
                            <td class="derecha">{{ $lempiras($categoria['monto']) }}</td>
                        </tr>
                    @else
                        <tr>
                            <td>{{ $categoria['categoria'] }}</td>
                            <td class="derecha">{{ $categoria['gastos'] }}</td>
                            <td class="derecha">{{ $lempiras($categoria['monto']) }}</td>
                        </tr>
                    @endif
                @empty
                    <tr><td colspan="{{ $clave !== 'sin_proveedor' ? 4 : 3 }}">No hay gastos en esta sección con estos filtros.</td></tr>
                @endforelse
                <tr class="total">
                    <td colspan="{{ $clave !== 'sin_proveedor' ? 2 : 1 }}">Total de la sección</td>
                    <td class="derecha">{{ $seccion['gastos'] }}</td>
                    <td class="derecha">{{ $lempiras($seccion['monto']) }}</td>
                </tr>
            </tbody>
        </table>
    @endforeach
</body>
</html>
