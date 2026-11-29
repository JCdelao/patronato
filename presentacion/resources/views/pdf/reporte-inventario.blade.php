@php
    use Carbon\CarbonImmutable;
    use Patronato\Negocio\Reportes\ReporteInventario;

    $fecha = fn (string $valor): string => CarbonImmutable::parse($valor)->locale('es')->isoFormat('D [de] MMMM [de] YYYY');
    $filtros = $reporte->filtros;
    $secciones = implode(' y ', array_map(fn (string $seccion): string => ReporteInventario::SECCIONES[$seccion], $reporte->secciones));
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Inventario de stickers y carnets</title>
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
        .total td { font-weight: bold; border-bottom: none; }
        .resumen { width: 50%; }
    </style>
</head>
<body>
    @include('pdf.partials.encabezado-reporte')

    <h1>Inventario de {{ mb_strtolower($secciones) }}</h1>
    <div class="filtros">
        Estado: {{ $filtros['estado'] === null ? 'Todos' : ReporteInventario::estado($filtros['estado']) }}
        · Vivienda: {{ $filtros['vivienda'] ?? 'Todas' }}
        · Emitidos desde: {{ $filtros['desde'] === null ? 'sin límite' : $fecha($filtros['desde']) }}
        · Emitidos hasta: {{ $filtros['hasta'] === null ? 'sin límite' : $fecha($filtros['hasta']) }}
    </div>
    <div class="nota">Los estados son los guardados. «Vigencia terminada» es informativa: el carnet cambia de estado con la tarea diaria.</div>

    <h2>Resumen por estado</h2>
    <table class="resumen">
        <thead>
            <tr><th>Sección</th><th>Estado</th><th class="derecha">Cantidad</th></tr>
        </thead>
        <tbody>
            @foreach ($reporte->totales as $seccion => $totales)
                @foreach ($totales['estados'] as $fila)
                    <tr>
                        <td>{{ ReporteInventario::SECCIONES[$seccion] }}</td>
                        <td>{{ ReporteInventario::estado($fila['estado']) }}</td>
                        <td class="derecha">{{ $fila['cantidad'] }}</td>
                    </tr>
                @endforeach
                <tr class="total"><td>{{ ReporteInventario::SECCIONES[$seccion] }}</td><td>Total</td><td class="derecha">{{ $totales['total'] }}</td></tr>
            @endforeach
        </tbody>
    </table>

    @if ($reporte->stickers !== null)
        <h2>Stickers</h2>
        <table>
            <thead>
                <tr>
                    <th>Número</th>
                    <th>Estado</th>
                    <th>Emisión</th>
                    <th>Vivienda</th>
                    <th>Vehículo</th>
                    <th>Placa o comprobante</th>
                    <th>Vehículo activo</th>
                    <th>Motivo</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($reporte->stickers as $fila)
                    <tr>
                        <td>{{ $fila['numero'] }}</td>
                        <td>{{ $fila['estado_texto'] }}</td>
                        <td>{{ $fila['fecha_emision'] }}</td>
                        <td>{{ $fila['vivienda'] }}</td>
                        <td>{{ ReporteInventario::vehiculo($fila) }}</td>
                        <td>{{ $fila['identificacion'] }}</td>
                        <td>{{ ReporteInventario::siNo($fila['vehiculo_activo']) }}</td>
                        <td>{{ $fila['motivo'] ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8">No hay stickers con estos filtros.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endif

    @if ($reporte->carnets !== null)
        <h2>Carnets</h2>
        <table>
            <thead>
                <tr>
                    <th>Número</th>
                    <th>Estado</th>
                    <th>Emisión</th>
                    <th>Vigente hasta</th>
                    <th>Vigencia terminada</th>
                    <th>Residente</th>
                    <th>Viviendas</th>
                    <th>Residente activo</th>
                    <th>Motivo</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($reporte->carnets as $fila)
                    <tr>
                        <td>{{ $fila['numero'] }}</td>
                        <td>{{ $fila['estado_texto'] }}</td>
                        <td>{{ $fila['fecha_emision'] }}</td>
                        <td>{{ $fila['vigente_hasta'] ?? '—' }}</td>
                        <td>{{ ReporteInventario::siNo($fila['vigencia_terminada']) }}</td>
                        <td>{{ $fila['residente'] }}</td>
                        <td>{{ $fila['viviendas'] === [] ? '—' : implode(', ', $fila['viviendas']) }}</td>
                        <td>{{ ReporteInventario::siNo($fila['residente_activo']) }}</td>
                        <td>{{ $fila['motivo'] ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9">No hay carnets con estos filtros.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endif
</body>
</html>
