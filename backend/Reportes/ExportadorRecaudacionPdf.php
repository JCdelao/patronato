<?php

namespace Patronato\Backend\Reportes;

use Patronato\Backend\Contratos\GeneradorPdf;

/**
 * Reporte de recaudación en PDF, con los mismos bloques que la pantalla
 */
class ExportadorRecaudacionPdf implements ExportadorRecaudacion
{
    public function __construct(private GeneradorPdf $generador) {}

    public function exportar(ReporteRecaudacion $reporte, EncabezadoReporte $encabezado): string
    {
        return $this->generador->generar('pdf.reporte-recaudacion', ['reporte' => $reporte, 'encabezado' => $encabezado]);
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
