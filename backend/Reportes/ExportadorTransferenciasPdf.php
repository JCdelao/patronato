<?php

namespace Patronato\Backend\Reportes;

use Patronato\Backend\Contratos\GeneradorPdf;

/**
 * Reporte de transferencias en PDF, con el resumen y las dos secciones
 */
class ExportadorTransferenciasPdf implements ExportadorTransferencias
{
    public function __construct(private GeneradorPdf $generador) {}

    public function exportar(ReporteTransferencias $reporte, EncabezadoReporte $encabezado): string
    {
        return $this->generador->generar('pdf.reporte-transferencias', ['reporte' => $reporte, 'encabezado' => $encabezado]);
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
