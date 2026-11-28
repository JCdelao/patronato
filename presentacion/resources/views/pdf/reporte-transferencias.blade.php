@php
    use Carbon\CarbonImmutable;
    use Patronato\Negocio\Reportes\RecaudacionTextos;
    use Patronato\Negocio\Reportes\TransferenciasTextos;

    $lempiras = fn (string $monto): string => 'L '.number_format((float) $monto, 2, '.', ',');
    $fecha = fn (string $valor): string => CarbonImmutable::parse($valor)->locale('es')->isoFormat('D [de] MMMM [de] YYYY');
    $filtros = $reporte->filtros;
    $totales = $reporte->totales;
    $secciones = [
        ['titulo' => 'Pendientes y confirmadas', 'nota' => 'Lo pendiente de verificar no se suma a lo confirmado.', 'filas' => $reporte->vigentes],
        ['titulo' => 'Rechazadas y anuladas', 'nota' => 'Solo son informativas: no suman en ningún total.', 'filas' => $reporte->sinEfecto],
    ];
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Transferencias</title>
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
        .resumen { width: 60%; }
    </style>
</head>
<body>
    @include('pdf.partials.encabezado-reporte')

    <h1>Transferencias pendientes y confirmadas</h1>
    <div class="filtros">
        Por fecha de pago del {{ $fecha($filtros['desde']) }} al {{ $fecha($filtros['hasta']) }}
        · Estado: {{ $filtros['estado'] === null ? 'Todos' : RecaudacionTextos::estado($filtros['estado']) }}
        · Origen: {{ $filtros['origen'] === null ? 'Todos' : TransferenciasTextos::origen($filtros['origen']) }}
        · Vivienda: {{ $filtros['vivienda'] ?? 'Todas' }}
    </div>

    <h2>Resumen</h2>
    <table class="resumen">
        <thead>
            <tr><th>Estado</th><th class="derecha">Transferencias</th><th class="derecha">Monto</th></tr>
        </thead>
        <tbody>
            @foreach ($totales['estados'] as $fila)
                <tr>
                    <td>{{ RecaudacionTextos::estado($fila['estado']) }}</td>
                    <td class="derecha">{{ $fila['pagos'] }}</td>
                    <td class="derecha">{{ $lempiras($fila['monto']) }}</td>
                </tr>
            @endforeach
            <tr class="total"><td>Total pendiente</td><td class="derecha">{{ $totales['pendientes']['pagos'] }}</td><td class="derecha">{{ $lempiras($totales['pendientes']['monto']) }}</td></tr>
            <tr class="total"><td>Total confirmado</td><td class="derecha">{{ $totales['confirmadas']['pagos'] }}</td><td class="derecha">{{ $lempiras($totales['confirmadas']['monto']) }}</td></tr>
            <tr class="total"><td>Total sin efecto (no suma)</td><td class="derecha">{{ $totales['sin_efecto']['pagos'] }}</td><td class="derecha">{{ $lempiras($totales['sin_efecto']['monto']) }}</td></tr>
        </tbody>
    </table>

    @foreach ($secciones as $seccion)
        <h2>{{ $seccion['titulo'] }}</h2>
        <div class="nota">{{ $seccion['nota'] }}</div>
        <table>
            <thead>
                <tr>
                    <th>Fecha de pago</th>
                    <th>Vivienda</th>
                    <th class="derecha">Monto</th>
                    <th>Banco</th>
                    <th>Referencia</th>
                    <th>Origen</th>
                    <th>Estado</th>
                    <th>Registrada por</th>
                    <th>Verificada por</th>
                    <th>Verificada el</th>
                    <th>Motivo</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($seccion['filas'] as $fila)
                    <tr>
                        <td>{{ $fila['fecha_pago'] }}</td>
                        <td>{{ $fila['vivienda'] }}</td>
                        <td class="derecha">{{ $lempiras($fila['monto']) }}</td>
                        <td>{{ $fila['banco'] ?? '—' }}</td>
                        <td>{{ $fila['numero_referencia'] ?? '—' }}</td>
                        <td>{{ $fila['origen_texto'] }}</td>
                        <td>{{ RecaudacionTextos::estado($fila['estado']) }}</td>
                        <td>{{ $fila['registrado_por'] ?? '—' }}</td>
                        <td>{{ $fila['verificado_por'] ?? '—' }}</td>
                        <td>{{ $fila['verificado_en'] ?? '—' }}</td>
                        <td>{{ $fila['motivo'] ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="11">No hay transferencias en esta sección con estos filtros.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endforeach
</body>
</html>
