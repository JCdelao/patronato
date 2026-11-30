<?php

namespace Patronato\Backend\Reportes;

use Patronato\Backend\Contratos\GeneradorPdf;

/**
 * Reporte de morosidad en PDF
 */
class ExportadorMorosidadPdf implements ExportadorMorosidad
{
    public function __construct(private GeneradorPdf $generador) {}

    public function exportar(ReporteMorosidad $reporte, EncabezadoReporte $encabezado): string
    {
        return $this->generador->generar('pdf.reporte-morosidad', ['reporte' => $reporte, 'encabezado' => $encabezado]);
    }

    public function tipoContenido(): string
    {
        return 'application/pdf';
    }

    public function extension(): string
    {
        return 'pdf';
    }
}
