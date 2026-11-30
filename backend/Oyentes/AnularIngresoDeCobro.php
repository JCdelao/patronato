<?php

namespace Patronato\Backend\Oyentes;

use Patronato\Backend\Eventos\PagoAnulado;
use Patronato\Backend\Services\IngresoService;

// Patrón Observer (comportamiento): oyente que reacciona al evento PagoAnulado
/**
 * Al anularse un pago, su ingreso queda anulado con el mismo motivo
 */
class AnularIngresoDeCobro
{
    public function __construct(private IngresoService $ingresos) {}

    public function handle(PagoAnulado $evento): void
    {
        $this->ingresos->anularDeCobro($evento->usuario, $evento->pago, $evento->motivo);
    }
}
