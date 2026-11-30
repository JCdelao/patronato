<?php

namespace Patronato\Backend\Reportes;

use Patronato\Backend\Services\IncidenciaService;

// Patrón Strategy (comportamiento): el PDF y el Excel son dos formas intercambiables de exportar
/**
 * Convierte el reporte de incidencias en un archivo descargable
 *
 * Cada formato es una implementación; se eligen en IncidenciaService::exportador().
 *
 * @phpstan-import-type IncidenciaDatos from IncidenciaService
 */
interface ExportadorIncidencias
{
    /**
     * Contenido del archivo
     *
     * @param  array{filtros: array{desde: string|null, hasta: string|null, tipo: string, guardia: string, urgentes: bool}, incidencias: list<IncidenciaDatos>}  $reporte
     */
    public function exportar(array $reporte, EncabezadoReporte $encabezado): string;

    /**
     * Tipo MIME del archivo
     */
    public function tipoContenido(): string;

    /**
     * Extensión del archivo, sin punto
     */
    public function extension(): string;
}
