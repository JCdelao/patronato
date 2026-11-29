<?php

namespace Patronato\Negocio\Reportes;

use Patronato\Negocio\Contratos\GeneradorHojaCalculo;

/**
 * Vecinos y saldos en Excel: las viviendas, el resumen por situación y los filtros
 *
 * Los montos van como números con signo para que se puedan sumar en Excel.
 */
class ExportadorVecinosSaldosExcel implements ExportadorVecinosSaldos
{
    private const ENCABEZADOS = ['Vivienda', 'Tipo', 'Ocupación', 'Activa', 'Responsable de pago', 'Cargos (L)', 'Pagos confirmados (L)', 'Ajustes (L)', 'Saldo (L)', 'Situación', 'Por verificar (L)'];

    public function __construct(private GeneradorHojaCalculo $generador) {}

    public function exportar(ReporteVecinosSaldos $reporte, EncabezadoReporte $encabezado): string
    {
        $resumen = $reporte->resumen;

        $filasResumen = array_map(fn (array $fila): array => [
            ReporteVecinosSaldos::situacion($fila['situacion']),
            $fila['viviendas'],
            (float) $fila['saldo'],
            (float) $fila['por_verificar'],
        ], $resumen['situaciones']);

        $filasResumen[] = ['Total', $resumen['viviendas'], (float) $resumen['neto'], (float) $resumen['por_verificar']];
        $filasResumen[] = ['Total por cobrar', null, (float) $resumen['por_cobrar'], null];
        $filasResumen[] = ['Total a favor', null, (float) $resumen['a_favor'], null];

        $filtros = $reporte->filtros;

        return $this->generador->generar([
            'Viviendas' => [
                'encabezados' => self::ENCABEZADOS,
                'filas' => array_map(fn (array $fila): array => [
                    $fila['codigo'],
                    $fila['tipo'],
                    $fila['ocupacion_texto'],
                    ReporteVecinosSaldos::siNo($fila['activa']),
                    $fila['responsable'] ?? ReporteVecinosSaldos::SIN_RESPONSABLE,
                    (float) $fila['cargos'],
                    (float) $fila['pagos_confirmados'],
                    (float) $fila['ajustes'],
                    (float) $fila['saldo'],
                    $fila['situacion_texto'],
                    (float) $fila['por_verificar'],
                ], $reporte->viviendas),
            ],
            'Resumen' => ['encabezados' => ['Situación', 'Viviendas', 'Saldo (L)', 'Por verificar (L)'], 'filas' => $filasResumen],
            'Filtros' => [
                'encabezados' => ['Dato', 'Valor'],
                'filas' => [
                    ['Situación', $filtros['situacion'] === null ? 'Todas' : ReporteVecinosSaldos::situacion($filtros['situacion'])],
                    ['Viviendas', ReporteVecinosSaldos::filtroActiva($filtros['activa'])],
                    ['Tipo de vivienda', $filtros['tipo_vivienda'] ?? 'Todos'],
                    ['Ocupación', $filtros['ocupacion'] === null ? 'Todas' : ReporteVecinosSaldos::ocupacion($filtros['ocupacion'])],
                    ['Búsqueda', ReporteVecinosSaldos::siNo($filtros['buscar'])],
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
