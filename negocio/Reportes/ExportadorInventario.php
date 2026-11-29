<?php

namespace Patronato\Negocio\Reportes;

// Patrón Strategy (comportamiento): el PDF y el Excel son dos formas intercambiables de exportar
/**
 * Convierte el inventario de stickers y carnets en un archivo descargable
 *
 * Cada formato es una implementación; se eligen en ReporteInventarioService::exportador().
 */
interface ExportadorInventario
{
    /**
     * Contenido del archivo
     */
    public function exportar(ReporteInventario $reporte, EncabezadoReporte $encabezado): string;

    /**
     * Tipo MIME del archivo
     */
    public function tipoContenido(): string;

    /**
     * Extensión del archivo, sin punto
     */
    public function extension(): string;
}
