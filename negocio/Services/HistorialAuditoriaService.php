<?php

namespace Patronato\Negocio\Services;

use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Patronato\Negocio\Reportes\ExportadorHistorial;
use Patronato\Negocio\Reportes\ExportadorHistorialExcel;
use Patronato\Negocio\Reportes\ExportadorHistorialPdf;
use Patronato\Persistencia\Models\Auditoria;
use Patronato\Persistencia\Models\User;

/**
 * Historial de modificaciones y operaciones de la auditoría, exportado con los filtros de la pantalla
 *
 * Reglas:
 * - Los mismos registros y el mismo orden que la pantalla, del residencial de quien exporta.
 * - Los datos personales y bancarios se muestran como "Dato protegido"; la IP nunca se incluye.
 * - El límite se revisa contando antes de cargar; el registro de la propia exportación no entra.
 *
 * @phpstan-type Filtros array{desde: string|null, hasta: string|null, user_id: string|null, modulo: string|null, accion: string|null}
 * @phpstan-type Historial array{filtros: array{desde: string|null, hasta: string|null, usuario: string, modulo: string, accion: string}, registros: list<array{fecha: string, usuario: string, modulo: string, accion: string, referencia: string|null, cambios: list<array{campo: string, antes: string|null, despues: string|null}>, motivo: string|null}>}
 */
class HistorialAuditoriaService
{
    public const FORMATOS = ['pdf', 'excel'];

    /**
     * Nombre del reporte en la auditoría de exportaciones
     */
    public const REPORTE = 'historial';

    /**
     * Los mismos nombres de módulo que muestra la pantalla de auditoría; el resto va con su código
     */
    public const MODULOS = [
        'identidad' => 'Cuentas y permisos',
        'padron' => 'Viviendas y residentes',
        'plataforma' => 'Plataforma',
        'finanzas' => 'Finanzas',
    ];

    private const ZONA_LOCAL = 'America/Tegucigalpa';

    public function __construct(
        private AuditoriaService $auditoria,
        private BitacoraService $bitacora,
        private CuentaService $cuentas,
        private ExportadorHistorialPdf $pdf,
        private ExportadorHistorialExcel $excel,
        private ExportacionReportesService $exportacion,
    ) {}

    /**
     * Elige el exportador del formato pedido
     */
    public function exportador(string $formato): ExportadorHistorial
    {
        return match ($formato) {
            'pdf' => $this->pdf,
            'excel' => $this->excel,
            default => throw new InvalidArgumentException("Formato no disponible: {$formato}"),
        };
    }

    /**
     * Archivo del historial con los filtros de la pantalla en el formato pedido
     *
     * @param  Filtros  $filtros
     * @return array{contenido: string, tipo: string, nombre: string}
     *
     * @throws ValidationException si hay más registros de los que caben en el archivo
     */
    public function exportar(User $usuario, array $filtros, string $formato): array
    {
        $residencialId = (int) $usuario->residencial_id;
        $exportador = $this->exportador($formato);

        // Se cuenta antes de registrar la exportación, así que el archivo no se incluye a sí mismo
        $contenido = $this->exportacion->exportar(
            $usuario,
            self::REPORTE,
            $formato,
            $filtros,
            $this->auditoria->contar($residencialId, $filtros),
            fn (): string => $exportador->exportar($this->historial($residencialId, $filtros), $this->exportacion->encabezado($usuario)),
        );

        $rango = ($filtros['desde'] ?? 'todo').'_'.($filtros['hasta'] ?? 'todo');

        return [
            'contenido' => $contenido,
            'tipo' => $exportador->tipoContenido(),
            'nombre' => "historial-de-modificaciones-{$rango}.".$exportador->extension(),
        ];
    }

    public static function modulo(string $modulo): string
    {
        return self::MODULOS[$modulo] ?? $modulo;
    }

    /**
     * La acción como la muestra la pantalla: sin guiones bajos
     */
    public static function accion(string $accion): string
    {
        return str_replace('_', ' ', $accion);
    }

    /**
     * Registros listos para el archivo, con los datos protegidos ocultos y sin la IP
     *
     * @param  Filtros  $filtros
     * @return Historial
     */
    private function historial(int $residencialId, array $filtros): array
    {
        $registros = $this->auditoria->todos($residencialId, $filtros, ExportacionReportesService::MAXIMO_REGISTROS);
        $detalles = $this->bitacora->presentar($registros, protegerDatos: true);

        $usuario = 'Todos';

        foreach ($this->cuentas->opcionesDelResidencial($residencialId) as $cuenta) {
            if ((string) $cuenta['id'] === $filtros['user_id']) {
                $usuario = $cuenta['name'];
            }
        }

        return [
            'filtros' => [
                'desde' => $filtros['desde'],
                'hasta' => $filtros['hasta'],
                'usuario' => $usuario,
                'modulo' => $filtros['modulo'] === null ? 'Todos' : self::modulo($filtros['modulo']),
                'accion' => $filtros['accion'] === null ? 'Todas' : self::accion($filtros['accion']),
            ],
            'registros' => array_values($registros->map(fn (Auditoria $registro): array => [
                'fecha' => $registro->created_at->toImmutable()->setTimezone(self::ZONA_LOCAL)->format('Y-m-d H:i'),
                'usuario' => $registro->usuario->name ?? 'Sistema',
                'modulo' => self::modulo($registro->modulo),
                'accion' => self::accion($registro->accion),
                'referencia' => $detalles[$registro->id]['referencia'],
                'cambios' => $detalles[$registro->id]['cambios'],
                'motivo' => $registro->motivo,
            ])->all()),
        ];
    }
}
