<?php

namespace Patronato\Negocio\Reportes;

use Patronato\Negocio\Contratos\GeneradorHojaCalculo;

/**
 * Reporte de gastos en Excel: el resumen de las tres secciones, el detalle de cada gasto y los filtros
 *
 * Los montos van como números para que se puedan sumar en Excel.
 *
 * @phpstan-import-type Seccion from ReporteGastos
 */
class ExportadorGastosExcel implements ExportadorGastos
{
    private const ENCABEZADOS_DETALLE = ['Fecha', 'Categoría', 'Proveedor', 'Concepto', 'N.º comprobante', 'Forma de pago', 'Monto (L)', 'Estado', 'Factura', 'Registrado por', 'Motivo de anulación'];

    public function __construct(private GeneradorHojaCalculo $generador) {}

    public function exportar(ReporteGastos $reporte, EncabezadoReporte $encabezado): string
    {
        $resumen = [];

        foreach (ReporteGastos::SECCIONES as $clave => $titulo) {
            array_push($resumen, ...$this->seccion($titulo, $reporte->resumen[$clave], $clave !== 'sin_proveedor'));
        }

        $totales = $reporte->totales;
        $resumen[] = ['Total vigente', null, null, $totales['vigentes']['gastos'], (float) $totales['vigentes']['monto']];
        $resumen[] = ['Total anulado (no suma)', null, null, $totales['anulados']['gastos'], (float) $totales['anulados']['monto']];

        $filtros = $reporte->filtros;

        return $this->generador->generar([
            'Resumen' => ['encabezados' => ['Sección', 'Categoría', 'Proveedor', 'Gastos', 'Monto (L)'], 'filas' => $resumen],
            'Detalle' => [
                'encabezados' => self::ENCABEZADOS_DETALLE,
                'filas' => array_map(fn (array $fila): array => [
                    $fila['fecha'],
                    $fila['categoria'],
                    $fila['proveedor'] ?? ReporteGastos::SIN_PROVEEDOR,
                    $fila['concepto'],
                    $fila['numero_comprobante'],
                    $fila['forma_pago_texto'],
                    (float) $fila['monto'],
                    $fila['estado_texto'],
                    $fila['factura'] ? 'Sí' : 'No',
                    $fila['registrado_por'],
                    $fila['motivo_anulacion'],
                ], $reporte->detalle),
            ],
            'Filtros' => [
                'encabezados' => ['Dato', 'Valor'],
                'filas' => [
                    ['Desde', $filtros['desde']],
                    ['Hasta', $filtros['hasta']],
                    ['Categoría', $filtros['categoria'] ?? 'Todas'],
                    ['Proveedor', ReporteGastos::filtroProveedor($filtros)],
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
     * Filas de una sección: cada proveedor, el subtotal de la categoría y el total de la sección
     *
     * @param  Seccion  $seccion
     * @return list<list<string|int|float|null>>
     */
    private function seccion(string $titulo, array $seccion, bool $porProveedor): array
    {
        $filas = [];

        foreach ($seccion['categorias'] as $categoria) {
            if ($porProveedor) {
                foreach ($categoria['proveedores'] as $proveedor) {
                    $filas[] = [$titulo, $categoria['categoria'], $proveedor['proveedor'] ?? ReporteGastos::SIN_PROVEEDOR, $proveedor['gastos'], (float) $proveedor['monto']];
                }
            }

            $filas[] = [$titulo, $categoria['categoria'], $porProveedor ? 'Subtotal de la categoría' : ReporteGastos::SIN_PROVEEDOR, $categoria['gastos'], (float) $categoria['monto']];
        }

        $filas[] = [$titulo, 'Total de la sección', null, $seccion['gastos'], (float) $seccion['monto']];

        return $filas;
    }
}
