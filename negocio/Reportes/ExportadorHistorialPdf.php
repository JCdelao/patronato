<?php

namespace Patronato\Negocio\Reportes;

use Patronato\Negocio\Contratos\GeneradorPdf;

/**
 * Historial de auditoría en PDF, un registro por fila con sus cambios
 */
class ExportadorHistorialPdf implements ExportadorHistorial
{
    public function __construct(private GeneradorPdf $generador) {}

    public function exportar(array $historial, EncabezadoReporte $encabezado): string
    {
        return $this->generador->generar('pdf.historial-auditoria', ['historial' => $historial, 'encabezado' => $encabezado]);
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
