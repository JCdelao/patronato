<?php

namespace Patronato\Backend\Reportes;

use Patronato\Backend\Contratos\GeneradorPdf;

/**
 * Reporte de gastos en PDF, solo con el resumen de las tres secciones
 */
class ExportadorGastosPdf implements ExportadorGastos
{
    public function __construct(private GeneradorPdf $generador) {}

    public function exportar(ReporteGastos $reporte, EncabezadoReporte $encabezado): string
    {
        return $this->generador->generar('pdf.reporte-gastos', ['reporte' => $reporte, 'encabezado' => $encabezado]);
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
