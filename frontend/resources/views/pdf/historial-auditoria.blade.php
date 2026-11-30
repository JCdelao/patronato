@php
    $filtros = $historial['filtros'];
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Historial de modificaciones</title>
    <style>
        @page { margin: 32px 40px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #1f2933; }
        h1 { font-size: 16px; margin: 0 0 4px; }
        .filtros { color: #52606d; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; background: #f0f4f8; padding: 5px; }
        td { padding: 4px 5px; border-bottom: 1px solid #d9e2ec; vertical-align: top; }
        .cambio { margin: 0 0 2px; }
        .secundario { color: #52606d; }
    </style>
</head>
<body>
    @include('pdf.partials.encabezado-reporte')

    <h1>Historial de modificaciones y operaciones</h1>
    <div class="filtros">
        Desde: {{ $filtros['desde'] ?? 'sin fecha inicial' }}
        · Hasta: {{ $filtros['hasta'] ?? 'sin fecha final' }}
        · Usuario: {{ $filtros['usuario'] }}
        · Módulo: {{ $filtros['modulo'] }}
        · Acción: {{ $filtros['accion'] }}
        · {{ count($historial['registros']) }} {{ count($historial['registros']) === 1 ? 'registro' : 'registros' }}
    </div>

    <table>
        <thead>
            <tr>
                <th style="width: 12%;">Fecha y hora</th>
                <th style="width: 13%;">Usuario</th>
                <th style="width: 15%;">Módulo y acción</th>
                <th style="width: 15%;">Referencia</th>
                <th>Cambios</th>
                <th style="width: 15%;">Motivo</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($historial['registros'] as $registro)
                <tr>
                    <td>{{ $registro['fecha'] }}</td>
                    <td>{{ $registro['usuario'] }}</td>
                    <td>{{ $registro['modulo'] }}<div class="secundario">{{ $registro['accion'] }}</div></td>
                    <td>{{ $registro['referencia'] ?? '—' }}</td>
                    <td>
                        @foreach ($registro['cambios'] as $cambio)
                            <div class="cambio">{{ $cambio['campo'] }}: {{ $cambio['antes'] ?? '—' }} → {{ $cambio['despues'] ?? '—' }}</div>
                        @endforeach
                    </td>
                    <td>{{ $registro['motivo'] ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="6">No hay registros con estos filtros.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
