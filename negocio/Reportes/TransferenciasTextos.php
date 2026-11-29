<?php

namespace Patronato\Negocio\Reportes;

/**
 * Nombres del origen de una transferencia; la base guarda los códigos
 */
final class TransferenciasTextos
{
    public const ORIGENES = [
        'sistema' => 'Tesorería',
        'portal' => 'Portal del residente',
        'migracion' => 'Migración',
    ];

    public static function origen(string $origen): string
    {
        return self::ORIGENES[$origen] ?? $origen;
    }
}
