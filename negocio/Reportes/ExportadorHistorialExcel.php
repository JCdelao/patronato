<?php

namespace Patronato\Negocio\Reportes;

use Patronato\Negocio\Contratos\GeneradorHojaCalculo;

/**
 * Historial de auditoría en Excel: un registro por fila, con sus cambios en una celda
 */
class ExportadorHistorialExcel implements ExportadorHistorial
{
    public function __construct(private GeneradorHojaCalculo $generador) {}

    public function exportar(array $historial, EncabezadoReporte $encabezado): string
    {
        $filas = array_map(fn (array $registro): array => [
            $registro['fecha'],
            $registro['usuario'],
            $registro['modulo'],
            $registro['accion'],
            $registro['referencia'],
            self::cambios($registro['cambios']),
            $registro['motivo'],
        ], $historial['registros']);

        $filtros = $historial['filtros'];

        return $this->generador->generar([
            'Historial' => [
                'encabezados' => ['Fecha y hora', 'Usuario', 'Módulo', 'Acción', 'Referencia', 'Cambios', 'Motivo'],
                'filas' => $filas,
            ],
            'Filtros' => [
                'encabezados' => ['Dato', 'Valor'],
                'filas' => [
                    ['Desde', $filtros['desde'] ?? 'Sin fecha inicial'],
                    ['Hasta', $filtros['hasta'] ?? 'Sin fecha final'],
                    ['Usuario', $filtros['usuario']],
                    ['Módulo', $filtros['modulo']],
                    ['Acción', $filtros['accion']],
                ],
            ],
            ...$encabezado->hoja(),
        ]);
    }

    /**
     * Cada cambio en su línea: "Campo: antes → después"
     *
     * @param  list<array{campo: string, antes: string|null, despues: string|null}>  $cambios
     */
    public static function cambios(array $cambios): ?string
    {
        if ($cambios === []) {
            return null;
        }

        return implode("\n", array_map(fn (array $cambio): string => "{$cambio['campo']}: ".($cambio['antes'] ?? '—').' → '.($cambio['despues'] ?? '—'), $cambios));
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
