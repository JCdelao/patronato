@php
    use Patronato\Negocio\Reportes\ReporteVecinosSaldos;

    $lempiras = fn (string $monto): string => ((float) $monto < 0 ? '-L ' : 'L ').number_format(abs((float) $monto), 2, '.', ',');
    $filtros = $reporte->filtros;
    $resumen = $reporte->resumen;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Vecinos y saldos</title>
    <style>
        @page { margin: 28px 32px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5px; color: #1f2933; }
        h1 { font-size: 16px; margin: 0 0 4px; }
        h2 { font-size: 12px; margin: 16px 0 4px; }
        .filtros, .nota { color: #52606d; margin-bottom: 8px; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; background: #f0f4f8; padding: 4px; }
        td { padding: 3px 4px; border-bottom: 1px solid #d9e2ec; vertical-align: top; }
        .derecha { text-align: right; }
        .total td { font-weight: bold; border-bottom: none; }
        .resumen { width: 70%; }
    </style>
</head>
<body>
    @include('pdf.partials.encabezado-reporte')

    <h1>Vecinos y saldos</h1>
    <div class="filtros">
        Situación: {{ $filtros['situacion'] === null ? 'Todas' : ReporteVecinosSaldos::situacion($filtros['situacion']) }}
        · Viviendas: {{ ReporteVecinosSaldos::filtroActiva($filtros['activa']) }}
        · Tipo: {{ $filtros['tipo_vivienda'] ?? 'Todos' }}
        · Ocupación: {{ $filtros['ocupacion'] === null ? 'Todas' : ReporteVecinosSaldos::ocupacion($filtros['ocupacion']) }}
        · Búsqueda: {{ ReporteVecinosSaldos::siNo($filtros['buscar']) }}
    </div>
    <div class="nota">Saldo oficial = cargos − pagos confirmados + ajustes. Lo pendiente de verificar no reduce el saldo.</div>

    <h2>Resumen</h2>
    <table class="resumen">
        <thead>
            <tr><th>Situación</th><th class="derecha">Viviendas</th><th class="derecha">Saldo</th><th class="derecha">Por verificar</th></tr>
        </thead>
        <tbody>
            @foreach ($resumen['situaciones'] as $fila)
                <tr>
                    <td>{{ ReporteVecinosSaldos::situacion($fila['situacion']) }}</td>
                    <td class="derecha">{{ $fila['viviendas'] }}</td>
                    <td class="derecha">{{ $lempiras($fila['saldo']) }}</td>
                    <td class="derecha">{{ $lempiras($fila['por_verificar']) }}</td>
                </tr>
            @endforeach
            <tr class="total"><td>Total</td><td class="derecha">{{ $resumen['viviendas'] }}</td><td class="derecha">{{ $lempiras($resumen['neto']) }}</td><td class="derecha">{{ $lempiras($resumen['por_verificar']) }}</td></tr>
            <tr class="total"><td>Total por cobrar</td><td></td><td class="derecha">{{ $lempiras($resumen['por_cobrar']) }}</td><td></td></tr>
            <tr class="total"><td>Total a favor</td><td></td><td class="derecha">{{ $lempiras($resumen['a_favor']) }}</td><td></td></tr>
        </tbody>
    </table>

    <h2>Viviendas</h2>
    <table>
        <thead>
            <tr>
                <th>Vivienda</th>
                <th>Tipo</th>
                <th>Ocupación</th>
                <th>Activa</th>
                <th>Responsable de pago</th>
                <th class="derecha">Cargos</th>
                <th class="derecha">Pagos confirmados</th>
                <th class="derecha">Ajustes</th>
                <th class="derecha">Saldo</th>
                <th>Situación</th>
                <th class="derecha">Por verificar</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($reporte->viviendas as $fila)
                <tr>
                    <td>{{ $fila['codigo'] }}</td>
                    <td>{{ $fila['tipo'] ?? '—' }}</td>
                    <td>{{ $fila['ocupacion_texto'] }}</td>
                    <td>{{ ReporteVecinosSaldos::siNo($fila['activa']) }}</td>
                    <td>{{ $fila['responsable'] ?? ReporteVecinosSaldos::SIN_RESPONSABLE }}</td>
                    <td class="derecha">{{ $lempiras($fila['cargos']) }}</td>
                    <td class="derecha">{{ $lempiras($fila['pagos_confirmados']) }}</td>
                    <td class="derecha">{{ $lempiras($fila['ajustes']) }}</td>
                    <td class="derecha">{{ $lempiras($fila['saldo']) }}</td>
                    <td>{{ $fila['situacion_texto'] }}</td>
                    <td class="derecha">{{ $lempiras($fila['por_verificar']) }}</td>
                </tr>
            @empty
                <tr><td colspan="11">No hay viviendas con estos filtros.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
