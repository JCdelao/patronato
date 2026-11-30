<?php

namespace Patronato\Backend\Reportes;

/**
 * Nombres de los estados de pago y de la agrupación para mostrar en la recaudación exportada
 *
 * Los estados usan los mismos nombres que la pantalla.
 */
final class RecaudacionTextos
{
    public const ESTADOS = [
        'confirmado' => 'Confirmado',
        'pendiente_verificacion' => 'Por verificar',
        'reportado_por_vecino' => 'Reportado',
        'anulado' => 'Anulado',
        'rechazado' => 'Rechazado',
    ];

    public const AGRUPACIONES = [
        'dia' => 'Día',
        'mes' => 'Mes',
        'anio' => 'Año',
    ];

    /**
     * Nota que acompaña al reporte cuando se eligió un cobrador
     */
    public const NOTA_COBRADOR = 'Con un cobrador elegido solo se muestra su efectivo; las transferencias no se incluyen.';

    public static function estado(string $estado): string
    {
        return self::ESTADOS[$estado] ?? $estado;
    }

    public static function agrupacion(string $agrupacion): string
    {
        return self::AGRUPACIONES[$agrupacion] ?? $agrupacion;
    }
}
