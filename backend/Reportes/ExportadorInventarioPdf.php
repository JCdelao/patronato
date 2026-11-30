<?php

namespace Patronato\Backend\Reportes;

use Patronato\Backend\Contratos\GeneradorPdf;

/**
 * Inventario en PDF, con el resumen por estado y el listado de cada sección permitida
 */
class ExportadorInventarioPdf implements ExportadorInventario
{
    public function __construct(private GeneradorPdf $generador) {}

    public function exportar(ReporteInventario $reporte, EncabezadoReporte $encabezado): string
    {
        return $this->generador->generar('pdf.reporte-inventario', ['reporte' => $reporte, 'encabezado' => $encabezado]);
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
