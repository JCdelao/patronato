<?php

namespace Patronato\Negocio\Reportes;

use Patronato\Negocio\Contratos\GeneradorHojaCalculo;

/**
 * Reporte de recaudación en Excel: lo confirmado por período, los pendientes, lo sin efecto y los filtros
 *
 * Los montos van como números para que se puedan sumar en Excel.
 */
class ExportadorRecaudacionExcel implements ExportadorRecaudacion
{
    public function __construct(private GeneradorHojaCalculo $generador) {}

    public function exportar(ReporteRecaudacion $reporte, EncabezadoReporte $encabezado): string
    {
        $periodos = array_map(fn (array $fila): array => [
            $fila['periodo'],
            $fila['pagos'],
            (float) $fila['efectivo'],
            (float) $fila['transferencia'],
            (float) $fila['total'],
        ], $reporte->periodos);

        $periodos[] = [
            'Total',
            $reporte->totales['pagos'],
            (float) $reporte->totales['efectivo'],
            (float) $reporte->totales['transferencia'],
            (float) $reporte->totales['total'],
        ];

        $pendientes = array_map(fn (array $fila): array => [RecaudacionTextos::estado($fila['estado']), $fila['pagos'], (float) $fila['monto']], $reporte->pendientes['estados']);
        $pendientes[] = ['Total pendiente', $reporte->pendientes['pagos'], (float) $reporte->pendientes['monto']];

        $filtros = $reporte->filtros;
        $datosFiltros = [
            ['Desde', $filtros['desde']],
            ['Hasta', $filtros['hasta']],
            ['Cobrador', $filtros['cobrador'] ?? 'Todos'],
            ['Agrupación', RecaudacionTextos::agrupacion($filtros['agrupacion'])],
        ];

        if ($filtros['cobrador_id'] !== null) {
            $datosFiltros[] = ['Nota', RecaudacionTextos::NOTA_COBRADOR];
        }

        return $this->generador->generar([
            'Recaudación' => [
                'encabezados' => [RecaudacionTextos::agrupacion($filtros['agrupacion']), 'Pagos', 'Efectivo (L)', 'Transferencia (L)', 'Total (L)'],
                'filas' => $periodos,
            ],
            'Pendientes' => [
                'encabezados' => ['Estado', 'Pagos', 'Monto (L)'],
                'filas' => $pendientes,
            ],
            'Sin efecto' => [
                'encabezados' => ['Estado', 'Pagos', 'Monto (L)'],
                'filas' => array_map(fn (array $fila): array => [RecaudacionTextos::estado($fila['estado']), $fila['pagos'], (float) $fila['monto']], $reporte->sinEfecto),
            ],
            'Filtros' => [
                'encabezados' => ['Dato', 'Valor'],
                'filas' => $datosFiltros,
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
