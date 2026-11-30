<?php

namespace Patronato\Backend\Reportes;

use Patronato\Backend\Services\HistorialAuditoriaService;

// Patrón Strategy (comportamiento): el PDF y el Excel son dos formas intercambiables de exportar
/**
 * Convierte el historial de auditoría en un archivo descargable
 *
 * Cada formato es una implementación; se eligen en HistorialAuditoriaService::exportador().
 *
 * @phpstan-import-type Historial from HistorialAuditoriaService
 */
interface ExportadorHistorial
{
    /**
     * Contenido del archivo
     *
     * @param  Historial  $historial
     */
    public function exportar(array $historial, EncabezadoReporte $encabezado): string;

    /**
     * Tipo MIME del archivo
     */
    public function tipoContenido(): string;

    /**
     * Extensión del archivo, sin punto
     */
    public function extension(): string;
}
