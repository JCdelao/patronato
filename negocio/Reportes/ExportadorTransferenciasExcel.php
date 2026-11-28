<?php

namespace Patronato\Negocio\Reportes;

use Patronato\Negocio\Contratos\GeneradorHojaCalculo;

/**
 * Reporte de transferencias en Excel: una hoja por sección, el resumen por estado y los filtros
 *
 * Los montos van como números para que se puedan sumar en Excel.
 *
 * @phpstan-import-type Fila from ReporteTransferencias
 */
class ExportadorTransferenciasExcel implements ExportadorTransferencias
{
    private const ENCABEZADOS = ['Fecha de pago', 'Vivienda', 'Monto (L)', 'Banco', 'Número de referencia', 'Origen', 'Estado', 'Registrada por', 'Verificada por', 'Verificada el', 'Motivo'];

    public function __construct(private GeneradorHojaCalculo $generador) {}

    public function exportar(ReporteTransferencias $reporte, EncabezadoReporte $encabezado): string
    {
        $totales = $reporte->totales;

        $resumen = array_map(fn (array $fila): array => [RecaudacionTextos::estado($fila['estado']), $fila['pagos'], (float) $fila['monto']], $totales['estados']);
        $resumen[] = ['Total pendiente', $totales['pendientes']['pagos'], (float) $totales['pendientes']['monto']];
        $resumen[] = ['Total confirmado', $totales['confirmadas']['pagos'], (float) $totales['confirmadas']['monto']];
        $resumen[] = ['Total sin efecto (no suma)', $totales['sin_efecto']['pagos'], (float) $totales['sin_efecto']['monto']];

        $filtros = $reporte->filtros;

        return $this->generador->generar([
            'Pendientes y confirmadas' => ['encabezados' => self::ENCABEZADOS, 'filas' => $this->filas($reporte->vigentes)],
            'Rechazadas y anuladas' => ['encabezados' => self::ENCABEZADOS, 'filas' => $this->filas($reporte->sinEfecto)],
            'Resumen' => ['encabezados' => ['Estado', 'Transferencias', 'Monto (L)'], 'filas' => $resumen],
            'Filtros' => [
                'encabezados' => ['Dato', 'Valor'],
                'filas' => [
                    ['Desde', $filtros['desde']],
                    ['Hasta', $filtros['hasta']],
                    ['Estado', $filtros['estado'] === null ? 'Todos' : RecaudacionTextos::estado($filtros['estado'])],
                    ['Origen', $filtros['origen'] === null ? 'Todos' : TransferenciasTextos::origen($filtros['origen'])],
                    ['Vivienda', $filtros['vivienda'] ?? 'Todas'],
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

    /**
     * @param  list<Fila>  $filas
     * @return list<list<string|float|null>>
     */
    private function filas(array $filas): array
    {
        return array_map(fn (array $fila): array => [
            $fila['fecha_pago'],
            $fila['vivienda'],
            (float) $fila['monto'],
            $fila['banco'],
            $fila['numero_referencia'],
            $fila['origen_texto'],
            RecaudacionTextos::estado($fila['estado']),
            $fila['registrado_por'],
            $fila['verificado_por'],
            $fila['verificado_en'],
            $fila['motivo'],
        ], $filas);
    }
}
