<?php

namespace Patronato\Backend\Reportes;

/**
 * Gastos por categoría y proveedor: los vigentes con proveedor, los vigentes sin proveedor y aparte los anulados
 *
 * Los montos son textos con dos decimales. El proveedor va tal como está guardado, o null si no tiene.
 * De la factura solo se sabe si existe; su ruta no forma parte del reporte.
 *
 * @phpstan-type Grupo array{gastos: int, monto: string}
 * @phpstan-type Proveedor array{proveedor: string|null, gastos: int, monto: string}
 * @phpstan-type Categoria array{categoria: string, gastos: int, monto: string, proveedores: list<Proveedor>}
 * @phpstan-type Seccion array{categorias: list<Categoria>, gastos: int, monto: string}
 * @phpstan-type Resumen array{con_proveedor: Seccion, sin_proveedor: Seccion, anulados: Seccion}
 * @phpstan-type Totales array{vigentes: Grupo, anulados: Grupo}
 * @phpstan-type Fila array{id: int, fecha: string, categoria: string, proveedor: string|null, concepto: string, numero_comprobante: string, forma_pago: string|null, forma_pago_texto: string|null, monto: string, estado: string, estado_texto: string, factura: bool, registrado_por: string|null, motivo_anulacion: string|null}
 */
final class ReporteGastos
{
    public const SIN_PROVEEDOR = 'Sin proveedor';

    /**
     * Los mismos nombres que muestra la pantalla de egresos
     */
    public const FORMAS_PAGO = [
        'efectivo' => 'Efectivo',
        'transferencia' => 'Transferencia',
        'cheque' => 'Cheque',
    ];

    public const ESTADOS = [
        'vigente' => 'Vigente',
        'anulado' => 'Anulado',
    ];

    public const SECCIONES = [
        'con_proveedor' => 'Por categoría y proveedor',
        'sin_proveedor' => 'Sin proveedor',
        'anulados' => 'Anulados (no suman)',
    ];

    /**
     * @param  array{desde: string, hasta: string, categoria_id: int|null, categoria: string|null, proveedor: string|null, sin_proveedor: bool}  $filtros
     * @param  Resumen  $resumen
     * @param  Totales  $totales
     * @param  list<Fila>  $detalle  vigentes primero y después los anulados
     */
    public function __construct(
        public readonly array $filtros,
        public readonly array $resumen,
        public readonly array $totales,
        public readonly array $detalle,
    ) {}

    public static function formaPago(?string $forma): ?string
    {
        return $forma === null ? null : (self::FORMAS_PAGO[$forma] ?? $forma);
    }

    public static function estado(string $estado): string
    {
        return self::ESTADOS[$estado] ?? $estado;
    }

    /**
     * Texto del filtro de proveedor, igual en el PDF y en el Excel
     *
     * @param  array{proveedor: string|null, sin_proveedor: bool}  $filtros
     */
    public static function filtroProveedor(array $filtros): string
    {
        return $filtros['sin_proveedor'] ? self::SIN_PROVEEDOR : ($filtros['proveedor'] ?? 'Todos');
    }
}
