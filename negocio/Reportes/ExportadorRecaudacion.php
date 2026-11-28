<?php

namespace Patronato\Negocio\Reportes;

// Patrón Strategy (comportamiento): el PDF y el Excel son dos formas intercambiables de exportar
/**
 * Convierte el reporte de recaudación en un archivo descargable
 *
 * Cada formato es una implementación; se eligen en ReporteRecaudacionService::exportador().
 */
interface ExportadorRecaudacion
{
    /**
     * Contenido del archivo
     */
    public function exportar(ReporteRecaudacion $reporte, EncabezadoReporte $encabezado): string;

    /**
     * Tipo MIME del archivo
     */
    public function tipoContenido(): string;

    /**
     * Extensión del archivo, sin punto
     */
    public function extension(): string;
}
