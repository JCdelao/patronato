<?php

namespace Patronato\Backend\Reportes;

use Patronato\Backend\Contratos\GeneradorPdf;

/**
 * Vecinos y saldos en PDF, con el resumen por situación y la lista de viviendas
 */
class ExportadorVecinosSaldosPdf implements ExportadorVecinosSaldos
{
    public function __construct(private GeneradorPdf $generador) {}

    public function exportar(ReporteVecinosSaldos $reporte, EncabezadoReporte $encabezado): string
    {
        return $this->generador->generar('pdf.reporte-vecinos-saldos', ['reporte' => $reporte, 'encabezado' => $encabezado]);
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
