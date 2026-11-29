<?php

namespace Patronato\Negocio\Reportes;

use Patronato\Negocio\Contratos\GeneradorHojaCalculo;

/**
 * Reporte de incidencias en Excel: una fila por incidencia, sin fotos, y una hoja con los filtros
 */
class ExportadorIncidenciasExcel implements ExportadorIncidencias
{
    public function __construct(private GeneradorHojaCalculo $generador) {}

    public function exportar(array $reporte, EncabezadoReporte $encabezado): string
    {
        $filas = array_map(fn (array $incidencia): array => [
            $incidencia['ocurrida_en'],
            $incidencia['tipo'],
            $incidencia['guardia'],
            $incidencia['descripcion'],
            $incidencia['urgente'] ? 'Sí' : 'No',
            $incidencia['tiene_foto'] ? 'Sí' : 'No',
        ], $reporte['incidencias']);

        $filtros = $reporte['filtros'];

        return $this->generador->generar([
            'Incidencias' => [
                'encabezados' => ['Fecha y hora', 'Tipo', 'Guardia', 'Qué pasó', 'Urgente', 'Tiene foto'],
                'filas' => $filas,
            ],
            'Filtros' => [
                'encabezados' => ['Dato', 'Valor'],
                'filas' => [
                    ['Desde', $filtros['desde'] ?? 'Sin fecha inicial'],
                    ['Hasta', $filtros['hasta'] ?? 'Sin fecha final'],
                    ['Tipo', $filtros['tipo']],
                    ['Guardia', $filtros['guardia']],
                    ['Solo urgentes', $filtros['urgentes'] ? 'Sí' : 'No'],
                    ['Incidencias', count($reporte['incidencias'])],
                ],
            ],
            ...$encabezado->hoja(),
        ]);
    }

    public function tipoContenido(): string
    {
        return 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    }

    public function extension(): string
    {
        return 'xlsx';
    }
}
