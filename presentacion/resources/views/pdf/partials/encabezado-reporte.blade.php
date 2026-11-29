@php
    use Carbon\CarbonImmutable;

    /** @var \Patronato\Negocio\Reportes\EncabezadoReporte $encabezado */
    $generado = CarbonImmutable::createFromFormat('Y-m-d H:i', $encabezado->generadoEn)->locale('es')->isoFormat('D [de] MMMM [de] YYYY, HH:mm');
@endphp
<div class="encabezado-reporte" style="margin-bottom: 10px; padding-bottom: 6px; border-bottom: 1px solid #cbd2d9; font-size: 10px; color: #52606d;">
    <div style="font-size: 12px; font-weight: bold; color: #1f2933;">{{ $encabezado->residencial }}</div>
    <div>Generado por {{ $encabezado->generadoPor }} el {{ $generado }} (hora de Honduras)</div>
</div>
