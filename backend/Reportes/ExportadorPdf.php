<?php

namespace Patronato\Backend\Reportes;

use Patronato\Backend\Contratos\GeneradorPdf;

/**
 * Reporte de cobros en PDF, con el resumen y el detalle de cada cobro
 */
class ExportadorPdf implements ExportadorReporte
{
    public function __construct(private GeneradorPdf $generador) {}

    public function exportar(ReporteCobros $reporte, EncabezadoReporte $encabezado): string
    {
        return $this->generador->generar('pdf.reporte-cobros', ['reporte' => $reporte, 'encabezado' => $encabezado]);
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
