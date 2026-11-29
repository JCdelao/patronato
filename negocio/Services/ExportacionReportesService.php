<?php

namespace Patronato\Negocio\Services;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Validation\ValidationException;
use LogicException;
use Patronato\Negocio\Reportes\EncabezadoReporte;
use Patronato\Persistencia\Models\Residencial;
use Patronato\Persistencia\Models\User;
use Patronato\Persistencia\Repositorios\ResidencialRepositorio;

/**
 * Reglas comunes de toda exportación: encabezado, límite de registros y auditoría
 *
 * El residencial sale siempre del usuario que exporta, nunca de la petición.
 */
class ExportacionReportesService
{
    /**
     * Registros que admite un archivo, en PDF y en Excel
     */
    public const MAXIMO_REGISTROS = 2000;

    public const MODULO = 'reportes';

    public const ACCION = 'reporte_exportado';

    public const ACCION_RECHAZADA = 'reporte_exportacion_rechazada';

    /**
     * Hoja que se agrega al final de cada Excel
     */
    public const HOJA_ENCABEZADO = EncabezadoReporte::HOJA;

    private const ZONA_LOCAL = 'America/Tegucigalpa';

    public function __construct(
        private AuditoriaService $auditoria,
        private ResidencialRepositorio $residenciales,
    ) {}

    /**
     * Residencial, usuario y fecha y hora de Honduras para el archivo
     */
    public function encabezado(User $usuario): EncabezadoReporte
    {
        return new EncabezadoReporte(
            $this->residencialDe($usuario)->nombre,
            $usuario->name,
            CarbonImmutable::now(self::ZONA_LOCAL)->format('Y-m-d H:i'),
        );
    }

    /**
     * Rechaza y audita la exportación si supera el máximo; se llama antes de cargar los registros
     *
     * @param  array<string, mixed>  $filtros
     *
     * @throws ValidationException
     */
    public function comprobarLimite(User $usuario, string $reporte, string $formato, array $filtros, int $registros): void
    {
        if ($registros <= self::MAXIMO_REGISTROS) {
            return;
        }

        $this->auditoria->registrar($usuario, self::MODULO, self::ACCION_RECHAZADA, $this->residencialDe($usuario), [
            'valor_nuevo' => [
                ...$this->datos($reporte, $formato, $filtros, $registros),
                'maximo' => self::MAXIMO_REGISTROS,
            ],
            'motivo' => 'Supera el máximo de registros por archivo',
        ]);

        throw ValidationException::withMessages(['exportar' => self::mensajeLimite()]);
    }

    /**
     * Deja constancia de la exportación sin guardar el contenido del archivo
     *
     * @param  array<string, mixed>  $filtros
     */
    public function registrar(User $usuario, string $reporte, string $formato, array $filtros, int $registros): void
    {
        $this->auditoria->registrar($usuario, self::MODULO, self::ACCION, $this->residencialDe($usuario), [
            'valor_nuevo' => $this->datos($reporte, $formato, $filtros, $registros),
        ]);
    }

    /**
     * Comprueba el límite, genera el archivo y lo audita; si la auditoría falla, no se entrega
     *
     * @param  array<string, mixed>  $filtros
     * @param  Closure(): string  $generar
     *
     * @throws ValidationException
     */
    public function exportar(User $usuario, string $reporte, string $formato, array $filtros, int $registros, Closure $generar): string
    {
        $this->comprobarLimite($usuario, $reporte, $formato, $filtros, $registros);

        $contenido = $generar();

        $this->registrar($usuario, $reporte, $formato, $filtros, $registros);

        return $contenido;
    }

    /**
     * Hoja de Excel con los datos de generación, para agregarla al final del libro
     *
     * @return array<string, array{encabezados: list<string>, filas: list<list<string>>}>
     */
    public function hojaEncabezado(EncabezadoReporte $encabezado): array
    {
        return $encabezado->hoja();
    }

    public static function mensajeLimite(): string
    {
        return 'Hay más de '.self::MAXIMO_REGISTROS.' registros. Reduce el rango de fechas o agrega filtros para exportar.';
    }

    private function residencialDe(User $usuario): Residencial
    {
        if ($usuario->residencial_id === null) {
            throw new LogicException('Solo se exporta con un usuario de un residencial.');
        }

        return $this->residenciales->buscar((int) $usuario->residencial_id);
    }

    /**
     * Datos de la auditoría; de los filtros solo quedan valores simples
     *
     * @param  array<string, mixed>  $filtros
     * @return array{reporte: string, formato: string, filtros: array<string, string|int|float|bool|null>, registros: int}
     */
    private function datos(string $reporte, string $formato, array $filtros, int $registros): array
    {
        $simples = [];

        foreach ($filtros as $nombre => $valor) {
            if ($valor === null || is_scalar($valor)) {
                $simples[(string) $nombre] = $valor;
            }
        }

        return [
            'reporte' => $reporte,
            'formato' => $formato,
            'filtros' => $simples,
            'registros' => $registros,
        ];
    }
}
