@php
    $filtros = $reporte['filtros'];
    $cantidad = count($reporte['incidencias']);
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Incidencias</title>
    <style>
        @page { margin: 32px 40px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #1f2933; }
        h1 { font-size: 16px; margin: 0 0 4px; }
        .filtros { color: #52606d; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; background: #f0f4f8; padding: 5px; }
        td { padding: 4px 5px; border-bottom: 1px solid #d9e2ec; vertical-align: top; }
        .urgente { color: #b42318; font-weight: bold; }
    </style>
</head>
<body>
    @include('pdf.partials.encabezado-reporte')

    <h1>Incidencias</h1>
    <div class="filtros">
        Desde: {{ $filtros['desde'] ?? 'sin fecha inicial' }}
        · Hasta: {{ $filtros['hasta'] ?? 'sin fecha final' }}
        · Tipo: {{ $filtros['tipo'] }}
        · Guardia: {{ $filtros['guardia'] }}
        · {{ $filtros['urgentes'] ? 'Solo urgentes' : 'Urgentes y no urgentes' }}
        · {{ $cantidad }} {{ $cantidad === 1 ? 'incidencia' : 'incidencias' }}
    </div>

    <table>
        <thead>
            <tr>
                <th style="width: 13%;">Fecha y hora</th>
                <th style="width: 14%;">Tipo</th>
                <th style="width: 15%;">Guardia</th>
                <th>Qué pasó</th>
                <th style="width: 8%;">Urgente</th>
                <th style="width: 8%;">Tiene foto</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($reporte['incidencias'] as $incidencia)
                <tr>
                    <td>{{ $incidencia['ocurrida_en'] }}</td>
                    <td>{{ $incidencia['tipo'] }}</td>
                    <td>{{ $incidencia['guardia'] }}</td>
                    <td>{{ $incidencia['descripcion'] }}</td>
                    <td class="{{ $incidencia['urgente'] ? 'urgente' : '' }}">{{ $incidencia['urgente'] ? 'Sí' : 'No' }}</td>
                    <td>{{ $incidencia['tiene_foto'] ? 'Sí' : 'No' }}</td>
                </tr>
            @empty
                <tr><td colspan="6">No hay incidencias con estos filtros.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
