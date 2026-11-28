@php
    use Carbon\CarbonImmutable;
    use Patronato\Negocio\Reportes\RecaudacionTextos;

    $lempiras = fn (string $monto): string => 'L '.number_format((float) $monto, 2, '.', ',');
    $fecha = fn (string $valor): string => CarbonImmutable::parse($valor)->locale('es')->isoFormat('D [de] MMMM [de] YYYY');
    $agrupacion = $reporte->filtros['agrupacion'];
    $periodo = fn (string $valor): string => match ($agrupacion) {
        'anio' => $valor,
        'mes' => ucfirst(CarbonImmutable::parse($valor.'-01')->locale('es')->isoFormat('MMMM [de] YYYY')),
        default => CarbonImmutable::parse($valor)->locale('es')->isoFormat('ddd D [de] MMM YYYY'),
    };
    $conCobrador = $reporte->filtros['cobrador_id'] !== null;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Recaudación</title>
    <style>
        @page { margin: 32px 40px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #1f2933; }
        h1 { font-size: 16px; margin: 0 0 4px; }
        h2 { font-size: 13px; margin: 20px 0 6px; }
        .filtros { color: #52606d; margin-bottom: 12px; }
        .nota { color: #52606d; margin: 4px 0 8px; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; background: #f0f4f8; padding: 6px; }
        td { padding: 5px 6px; border-bottom: 1px solid #d9e2ec; }
        .derecha { text-align: right; }
        .total td { font-weight: bold; font-size: 12px; border-bottom: none; }
        .resumen td { border-bottom: none; padding: 0 12px 0 0; }
        .resumen strong { font-size: 13px; }
    </style>
</head>
<body>
    @include('pdf.partials.encabezado-reporte')

    <h1>Recaudación</h1>
    <div class="filtros">
        Del {{ $fecha($reporte->filtros['desde']) }} al {{ $fecha($reporte->filtros['hasta']) }}
        · Cobrador: {{ $reporte->filtros['cobrador'] ?? 'Todos' }}
        · Agrupado por {{ mb_strtolower(RecaudacionTextos::agrupacion($agrupacion)) }}
    </div>
    @if ($conCobrador)
        <p class="nota">{{ RecaudacionTextos::NOTA_COBRADOR }}</p>
    @endif

    <table class="resumen">
        <tr>
            <td>Efectivo: <strong>{{ $lempiras($reporte->totales['efectivo']) }}</strong></td>
            <td>Transferencia: <strong>{{ $lempiras($reporte->totales['transferencia']) }}</strong></td>
            <td>Total recaudado ({{ $reporte->totales['pagos'] }} {{ $reporte->totales['pagos'] === 1 ? 'pago' : 'pagos' }}): <strong>{{ $lempiras($reporte->totales['total']) }}</strong></td>
        </tr>
    </table>

    <h2>Recaudación confirmada</h2>
    <table>
        <thead>
            <tr>
                <th>{{ RecaudacionTextos::agrupacion($agrupacion) }}</th>
                <th class="derecha">Pagos</th>
                <th class="derecha">Efectivo</th>
                <th class="derecha">Transferencia</th>
                <th class="derecha">Total</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($reporte->periodos as $fila)
                <tr>
                    <td>{{ $periodo($fila['periodo']) }}</td>
                    <td class="derecha">{{ $fila['pagos'] }}</td>
                    <td class="derecha">{{ $lempiras($fila['efectivo']) }}</td>
                    <td class="derecha">{{ $lempiras($fila['transferencia']) }}</td>
                    <td class="derecha">{{ $lempiras($fila['total']) }}</td>
                </tr>
            @empty
                <tr><td colspan="5">No hay pagos confirmados con estos filtros.</td></tr>
            @endforelse
            <tr class="total">
                <td>Total</td>
                <td class="derecha">{{ $reporte->totales['pagos'] }}</td>
                <td class="derecha">{{ $lempiras($reporte->totales['efectivo']) }}</td>
                <td class="derecha">{{ $lempiras($reporte->totales['transferencia']) }}</td>
                <td class="derecha">{{ $lempiras($reporte->totales['total']) }}</td>
            </tr>
        </tbody>
    </table>

    <h2>Pendientes de verificar</h2>
    <p class="nota">Transferencias del mismo rango que tesorería todavía no confirma. No suman en la recaudación.</p>
    @if ($conCobrador)
        <p class="nota">Con un cobrador elegido no se muestran pendientes: el filtro solo aplica al efectivo y todos los pendientes son transferencias.</p>
    @endif
    <table>
        <thead>
            <tr>
                <th>Estado</th>
                <th class="derecha">Pagos</th>
                <th class="derecha">Monto</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($reporte->pendientes['estados'] as $fila)
                <tr>
                    <td>{{ RecaudacionTextos::estado($fila['estado']) }}</td>
                    <td class="derecha">{{ $fila['pagos'] }}</td>
                    <td class="derecha">{{ $lempiras($fila['monto']) }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td>Total pendiente</td>
                <td class="derecha">{{ $reporte->pendientes['pagos'] }}</td>
                <td class="derecha">{{ $lempiras($reporte->pendientes['monto']) }}</td>
            </tr>
        </tbody>
    </table>

    <h2>Sin efecto</h2>
    <p class="nota">Pagos anulados y transferencias rechazadas del mismo rango. Solo son informativos: no suman en la recaudación ni en los pendientes.</p>
    <table>
        <thead>
            <tr>
                <th>Estado</th>
                <th class="derecha">Pagos</th>
                <th class="derecha">Monto</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($reporte->sinEfecto as $fila)
                <tr>
                    <td>{{ RecaudacionTextos::estado($fila['estado']) }}</td>
                    <td class="derecha">{{ $fila['pagos'] }}</td>
                    <td class="derecha">{{ $lempiras($fila['monto']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
