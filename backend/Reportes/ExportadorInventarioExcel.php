<?php

namespace Patronato\Backend\Reportes;

use Patronato\Backend\Contratos\GeneradorHojaCalculo;

/**
 * Inventario en Excel: una hoja por sección permitida, el resumen por estado y los filtros
 */
class ExportadorInventarioExcel implements ExportadorInventario
{
    private const ENCABEZADOS_STICKERS = ['Número', 'Estado', 'Fecha de emisión', 'Vivienda', 'Tipo de vehículo', 'Marca', 'Modelo', 'Color', 'Placa o comprobante', 'Vehículo activo', 'Motivo'];

    private const ENCABEZADOS_CARNETS = ['Número', 'Estado', 'Fecha de emisión', 'Vigente hasta', 'Vigencia terminada', 'Residente', 'Viviendas', 'Residente activo', 'Motivo'];

    public function __construct(private GeneradorHojaCalculo $generador) {}

    public function exportar(ReporteInventario $reporte, EncabezadoReporte $encabezado): string
    {
        $hojas = [];

        if ($reporte->stickers !== null) {
            $hojas['Stickers'] = [
                'encabezados' => self::ENCABEZADOS_STICKERS,
                'filas' => array_map(fn (array $fila): array => [
                    $fila['numero'],
                    $fila['estado_texto'],
                    $fila['fecha_emision'],
                    $fila['vivienda'],
                    $fila['vehiculo_tipo_texto'],
                    $fila['marca'],
                    $fila['modelo'],
                    $fila['color'],
                    $fila['identificacion'],
                    ReporteInventario::siNo($fila['vehiculo_activo']),
                    $fila['motivo'],
                ], $reporte->stickers),
            ];
        }

        if ($reporte->carnets !== null) {
            $hojas['Carnets'] = [
                'encabezados' => self::ENCABEZADOS_CARNETS,
                'filas' => array_map(fn (array $fila): array => [
                    $fila['numero'],
                    $fila['estado_texto'],
                    $fila['fecha_emision'],
                    $fila['vigente_hasta'],
                    ReporteInventario::siNo($fila['vigencia_terminada']),
                    $fila['residente'],
                    $fila['viviendas'] === [] ? '—' : implode(', ', $fila['viviendas']),
                    ReporteInventario::siNo($fila['residente_activo']),
                    $fila['motivo'],
                ], $reporte->carnets),
            ];
        }

        $resumen = [];

        foreach ($reporte->totales as $seccion => $totales) {
            $titulo = ReporteInventario::SECCIONES[$seccion];

            foreach ($totales['estados'] as $fila) {
                $resumen[] = [$titulo, ReporteInventario::estado($fila['estado']), $fila['cantidad']];
            }

            $resumen[] = [$titulo, 'Total', $totales['total']];
        }

        $filtros = $reporte->filtros;

        return $this->generador->generar([
            ...$hojas,
            'Resumen' => ['encabezados' => ['Sección', 'Estado', 'Cantidad'], 'filas' => $resumen],
            'Filtros' => [
                'encabezados' => ['Dato', 'Valor'],
                'filas' => [
                    ['Estado', $filtros['estado'] === null ? 'Todos' : ReporteInventario::estado($filtros['estado'])],
                    ['Vivienda', $filtros['vivienda'] ?? 'Todas'],
                    ['Emitidos desde', $filtros['desde'] ?? 'Sin límite'],
                    ['Emitidos hasta', $filtros['hasta'] ?? 'Sin límite'],
                    ['Secciones', implode(', ', array_map(fn (string $seccion): string => ReporteInventario::SECCIONES[$seccion], $reporte->secciones))],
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
