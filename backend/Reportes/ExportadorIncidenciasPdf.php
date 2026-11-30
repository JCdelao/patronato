<?php

namespace Patronato\Backend\Reportes;

use Patronato\Backend\Contratos\GeneradorPdf;

/**
 * Reporte de incidencias en PDF, una por fila y sin fotos
 */
class ExportadorIncidenciasPdf implements ExportadorIncidencias
{
    public function __construct(private GeneradorPdf $generador) {}

    public function exportar(array $reporte, EncabezadoReporte $encabezado): string
    {
        return $this->generador->generar('pdf.incidencias', ['reporte' => $reporte, 'encabezado' => $encabezado]);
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
