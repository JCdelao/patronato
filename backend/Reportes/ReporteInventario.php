<?php

namespace Patronato\Backend\Reportes;

/**
 * Inventario de stickers y carnets con los estados tal como están guardados
 *
 * Solo lleva las secciones que el usuario puede ver; una sección sin permiso queda en null.
 * La vigencia terminada de un carnet es informativa: no cambia su estado.
 *
 * @phpstan-type Totales array{estados: list<array{estado: string, cantidad: int}>, total: int}
 * @phpstan-type FilaSticker array{id: int, numero: string, estado: string, estado_texto: string, fecha_emision: string, motivo: string|null, vivienda: string, vehiculo_tipo: string, vehiculo_tipo_texto: string, marca: string|null, modelo: string|null, color: string|null, identificacion: string, vehiculo_activo: bool}
 * @phpstan-type FilaCarnet array{id: int, numero: string, estado: string, estado_texto: string, fecha_emision: string, vigente_hasta: string|null, vigencia_terminada: bool, motivo: string|null, residente: string, viviendas: list<string>, residente_activo: bool}
 */
final class ReporteInventario
{
    public const STICKERS = 'stickers';

    public const CARNETS = 'carnets';

    public const SECCIONES = [
        self::STICKERS => 'Stickers',
        self::CARNETS => 'Carnets',
    ];

    /**
     * Los mismos nombres que muestran las pantallas de vehículos y carnets
     */
    public const ESTADOS = [
        'activo' => 'Activo',
        'suspendido' => 'Suspendido',
        'vencido' => 'Vencido',
        'reemplazado' => 'Reemplazado',
        'dado_de_baja' => 'Dado de baja',
    ];

    public const TIPOS_VEHICULO = [
        'carro' => 'Carro',
        'moto' => 'Moto',
        'otro' => 'Otro',
    ];

    /**
     * @param  array{estado: string|null, vivienda_id: int|null, vivienda: string|null, desde: string|null, hasta: string|null}  $filtros
     * @param  list<string>  $secciones  las que puede ver el usuario
     * @param  array{stickers?: Totales, carnets?: Totales}  $totales
     * @param  list<FilaSticker>|null  $stickers
     * @param  list<FilaCarnet>|null  $carnets
     */
    public function __construct(
        public readonly array $filtros,
        public readonly array $secciones,
        public readonly array $totales,
        public readonly ?array $stickers,
        public readonly ?array $carnets,
    ) {}

    public static function estado(string $estado): string
    {
        return self::ESTADOS[$estado] ?? $estado;
    }

    public static function tipoVehiculo(string $tipo): string
    {
        return self::TIPOS_VEHICULO[$tipo] ?? $tipo;
    }

    /**
     * Placa del vehículo o, si todavía no tiene, su comprobante, igual que en la pantalla de vehículos
     */
    public static function identificacion(?string $placa, ?string $comprobante): string
    {
        return $placa ?? 'Comprobante N.º '.($comprobante ?? '');
    }

    /**
     * Marca, modelo y color del vehículo en una sola línea
     *
     * @param  array{vehiculo_tipo_texto: string, marca: string|null, modelo: string|null, color: string|null}  $fila
     */
    public static function vehiculo(array $fila): string
    {
        return implode(' ', array_filter([$fila['vehiculo_tipo_texto'], $fila['marca'], $fila['modelo'], $fila['color']], fn (?string $parte): bool => $parte !== null && $parte !== ''));
    }

    public static function siNo(bool $valor): string
    {
        return $valor ? 'Sí' : 'No';
    }
}
