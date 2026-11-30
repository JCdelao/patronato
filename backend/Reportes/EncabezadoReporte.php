<?php

namespace Patronato\Backend\Reportes;

/**
 * Datos de generación que lleva todo archivo exportado
 *
 * La fecha va en hora de Honduras como AAAA-MM-DD HH:MM.
 */
final class EncabezadoReporte
{
    /**
     * Hoja que se agrega al final de cada Excel
     */
    public const HOJA = 'Datos del reporte';

    public function __construct(
        public readonly string $residencial,
        public readonly string $generadoPor,
        public readonly string $generadoEn,
    ) {}

    /**
     * Filas de la hoja de Excel con los datos de generación
     *
     * @return list<list<string>>
     */
    public function filas(): array
    {
        return [
            ['Residencial', $this->residencial],
            ['Generado por', $this->generadoPor],
            ['Fecha y hora de generación', "{$this->generadoEn} (hora de Honduras)"],
        ];
    }

    /**
     * Hoja de Excel con los datos de generación, para agregarla después de las del reporte
     *
     * @return array<string, array{encabezados: list<string>, filas: list<list<string>>}>
     */
    public function hoja(): array
    {
        return [self::HOJA => ['encabezados' => ['Dato', 'Valor'], 'filas' => $this->filas()]];
    }
}
