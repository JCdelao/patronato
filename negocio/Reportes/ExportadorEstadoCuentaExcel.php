<?php

namespace Patronato\Negocio\Reportes;

use Carbon\CarbonImmutable;
use Patronato\Negocio\Contratos\GeneradorHojaCalculo;

/**
 * Estado de cuenta de una vivienda en Excel: los movimientos del rango, un resumen y los datos de generación
 *
 * Usa los mismos datos que el PDF, con el saldo de cada línea ya calculado; no recalcula nada.
 * Los montos van como números para que se puedan sumar en Excel.
 */
class ExportadorEstadoCuentaExcel
{
    private const FORMAS = ['efectivo' => 'Efectivo', 'transferencia' => 'Transferencia'];

    public function __construct(private GeneradorHojaCalculo $generador) {}

    /**
     * Contenido del libro
     *
     * @param  array<string, mixed>  $datos  los que arma EstadoCuentaPdfService::datos()
     */
    public function exportar(array $datos, EncabezadoReporte $encabezado): string
    {
        /** @var list<array<string, mixed>> $movimientos */
        $movimientos = $datos['movimientos'];

        /** @var array<string, mixed> $vivienda */
        $vivienda = $datos['vivienda'];

        $filas = array_map(fn (array $movimiento): array => [
            (string) $movimiento['fecha'],
            $this->tipo($movimiento),
            $this->descripcion($movimiento),
            $this->detalle($movimiento),
            self::numero($movimiento['debe'] ?? null),
            self::numero($movimiento['haber'] ?? null),
            self::numero($movimiento['saldo']),
        ], $movimientos);

        return $this->generador->generar([
            'Estado de cuenta' => [
                'encabezados' => ['Fecha', 'Tipo', 'Descripción', 'Detalle', 'Debe (L)', 'Haber (L)', 'Saldo (L)'],
                'filas' => $filas,
            ],
            'Resumen' => [
                'encabezados' => ['Dato', 'Valor'],
                'filas' => [
                    ['Vivienda', $vivienda['codigo'].($vivienda['activa'] ? '' : ' (inactiva)')],
                    ['Responsable de pago', $vivienda['responsable'] ?? 'Sin responsable de pago'],
                    ['Desde', (string) $datos['desde']],
                    ['Hasta', (string) $datos['hasta']],
                    ['Saldo inicial del período (L)', self::numero($datos['saldo_inicial'])],
                    ['Saldo final del período (L)', self::numero($datos['saldo_final'])],
                    ['Saldo actual (L)', self::numero($datos['saldo_oficial'])],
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
     * Monto de dos decimales como número; sin monto, la celda queda vacía
     */
    private static function numero(mixed $monto): ?float
    {
        return $monto === null || $monto === '' ? null : (float) $monto;
    }

    /**
     * @param  array<string, mixed>  $movimiento
     */
    private function tipo(array $movimiento): string
    {
        return match ($movimiento['clase']) {
            'cargo' => 'Cargo',
            'ajuste' => 'Ajuste',
            default => $movimiento['tipo'] === 'abono' ? 'Abono' : 'Pago',
        };
    }

    /**
     * El mismo texto que muestra el PDF
     *
     * @param  array<string, mixed>  $movimiento
     */
    private function descripcion(array $movimiento): string
    {
        if ($movimiento['clase'] === 'cargo') {
            $periodo = ucfirst(CarbonImmutable::parse((string) $movimiento['periodo'])->settings(['locale' => 'es'])->isoFormat('MMMM [de] YYYY'));

            return "{$movimiento['concepto']} · {$periodo}";
        }

        if ($movimiento['clase'] === 'ajuste') {
            return "Ajuste · {$movimiento['concepto']}";
        }

        $forma = (string) $movimiento['forma_pago'];
        $texto = ($movimiento['tipo'] === 'abono' ? 'Abono' : 'Pago').' · '.(self::FORMAS[$forma] ?? $forma);

        return empty($movimiento['numero_recibo']) ? $texto : "{$texto} · Recibo N.º {$movimiento['numero_recibo']}";
    }

    /**
     * Motivo del ajuste o referencia de la transferencia
     *
     * @param  array<string, mixed>  $movimiento
     */
    private function detalle(array $movimiento): ?string
    {
        $detalle = match ($movimiento['clase']) {
            'ajuste' => $movimiento['motivo'] ?? null,
            'pago' => $movimiento['referencia'] ?? null,
            default => null,
        };

        return $detalle === null || $detalle === '' ? null : (string) $detalle;
    }
}
