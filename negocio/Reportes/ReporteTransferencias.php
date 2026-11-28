<?php

namespace Patronato\Negocio\Reportes;

/**
 * Transferencias por fecha de pago: pendientes y confirmadas, y aparte las rechazadas y anuladas
 *
 * Los montos son textos con dos decimales; la cuenta receptora no forma parte del reporte.
 *
 * @phpstan-type Fila array{id: int, fecha_pago: string, vivienda: string, monto: string, banco: string|null, numero_referencia: string|null, origen: string, origen_texto: string, estado: string, registrado_por: string|null, verificado_por: string|null, verificado_en: string|null, motivo: string|null}
 * @phpstan-type Totales array{estados: list<array{estado: string, pagos: int, monto: string}>, pendientes: array{pagos: int, monto: string}, confirmadas: array{pagos: int, monto: string}, vigentes: array{pagos: int, monto: string}, sin_efecto: array{pagos: int, monto: string}}
 */
final class ReporteTransferencias
{
    /**
     * @param  array{desde: string, hasta: string, estado: string|null, origen: string|null, vivienda_id: int|null, vivienda: string|null}  $filtros
     * @param  Totales  $totales
     * @param  list<Fila>  $vigentes  pendientes y confirmadas
     * @param  list<Fila>  $sinEfecto  rechazadas y anuladas
     */
    public function __construct(
        public readonly array $filtros,
        public readonly array $totales,
        public readonly array $vigentes,
        public readonly array $sinEfecto,
    ) {}
}
