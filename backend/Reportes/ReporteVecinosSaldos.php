<?php

namespace Patronato\Backend\Reportes;

/**
 * Viviendas del residencial con su saldo oficial y su responsable de pago
 *
 * Los montos son textos con dos decimales y con signo: un saldo negativo es saldo a favor.
 * Lo pendiente de verificar es informativo y no forma parte del saldo.
 *
 * @phpstan-type Fila array{vivienda_id: int, codigo: string, tipo: string|null, ocupacion: string, ocupacion_texto: string, activa: bool, responsable: string|null, cargos: string, pagos_confirmados: string, ajustes: string, saldo: string, situacion: string, situacion_texto: string, por_verificar: string}
 * @phpstan-type Resumen array{situaciones: list<array{situacion: string, viviendas: int, saldo: string, por_verificar: string}>, viviendas: int, por_cobrar: string, a_favor: string, neto: string, por_verificar: string}
 */
final class ReporteVecinosSaldos
{
    public const SIN_RESPONSABLE = 'Sin responsable de pago';

    public const SITUACIONES = [
        'pendiente' => 'Pendiente',
        'al_dia' => 'Al día',
        'a_favor' => 'Saldo a favor',
    ];

    public const OCUPACIONES = [
        'ocupada' => 'Ocupada',
        'desocupada' => 'Desocupada',
    ];

    /**
     * @param  array{situacion: string|null, activa: bool|null, tipo_vivienda_id: int|null, tipo_vivienda: string|null, ocupacion: string|null, buscar: bool}  $filtros  la búsqueda solo dice si se usó
     * @param  Resumen  $resumen
     * @param  list<Fila>  $viviendas
     */
    public function __construct(
        public readonly array $filtros,
        public readonly array $resumen,
        public readonly array $viviendas,
    ) {}

    public static function situacion(string $situacion): string
    {
        return self::SITUACIONES[$situacion] ?? $situacion;
    }

    public static function ocupacion(string $ocupacion): string
    {
        return self::OCUPACIONES[$ocupacion] ?? $ocupacion;
    }

    public static function siNo(bool $valor): string
    {
        return $valor ? 'Sí' : 'No';
    }

    /**
     * Texto del filtro de viviendas activas
     */
    public static function filtroActiva(?bool $activa): string
    {
        return match ($activa) {
            true => 'Solo activas',
            false => 'Solo inactivas',
            null => 'Todas',
        };
    }
}
