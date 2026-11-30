<?php

namespace Patronato\Backend\Services;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Patronato\Backend\Reportes\ExportadorInventario;
use Patronato\Backend\Reportes\ExportadorInventarioExcel;
use Patronato\Backend\Reportes\ExportadorInventarioPdf;
use Patronato\Backend\Reportes\ReporteInventario;
use Patronato\Persistencia\Models\User;
use Patronato\Persistencia\Repositorios\ReporteInventarioRepositorio;

/**
 * Inventario de stickers y carnets para la junta y la vigilancia
 *
 * Reglas:
 * - Cada sección exige el permiso de su módulo; una sección sin permiso nunca se consulta.
 * - Se muestran los cinco estados tal como están guardados; el reporte nunca vence carnets.
 * - «Vigencia terminada» se calcula al consultar con la fecha de Honduras y es solo informativa.
 * - Las viviendas de un carnet son las actuales del residente.
 * - Sin fechas predeterminadas: el inventario completo, salvo que se pida un rango de emisión.
 * - El archivo lleva todas las secciones permitidas y el límite cuenta la suma de las dos.
 *
 * @phpstan-import-type FiltrosInventario from ReporteInventarioRepositorio
 * @phpstan-import-type FilaSticker from ReporteInventarioRepositorio as StickerGuardado
 * @phpstan-import-type FilaCarnet from ReporteInventarioRepositorio as CarnetGuardado
 * @phpstan-import-type FilaSticker from ReporteInventario
 * @phpstan-import-type FilaCarnet from ReporteInventario
 * @phpstan-import-type Totales from ReporteInventario
 */
class ReporteInventarioService
{
    public const FORMATOS = ['pdf', 'excel'];

    /**
     * Nombre del reporte en la auditoría de exportaciones
     */
    public const REPORTE = 'inventario';

    public const POR_PAGINA = 50;

    /**
     * Permiso que exige cada sección
     */
    public const PERMISOS = [
        ReporteInventario::STICKERS => ['vehiculos', 'ver'],
        ReporteInventario::CARNETS => ['carnets', 'ver'],
    ];

    public function __construct(
        private ReporteInventarioRepositorio $inventario,
        private PermisoService $permisos,
        private PeriodoService $periodos,
        private ExportadorInventarioPdf $pdf,
        private ExportadorInventarioExcel $excel,
        private ExportacionReportesService $exportacion,
    ) {}

    /**
     * Secciones que el usuario puede ver, en el orden en que se muestran
     *
     * @return list<string>
     */
    public function secciones(User $usuario): array
    {
        return array_values(array_filter(
            array_keys(self::PERMISOS),
            fn (string $seccion): bool => $this->permisos->puede($usuario, ...self::PERMISOS[$seccion]),
        ));
    }

    /**
     * Viviendas del residencial para el filtro
     *
     * @return list<array{id: int, codigo: string}>
     */
    public function viviendas(int $residencialId): array
    {
        return $this->inventario->viviendas($residencialId);
    }

    /**
     * Cantidad por estado de cada sección indicada, sobre todos los resultados filtrados
     *
     * @param  FiltrosInventario  $filtros
     * @param  list<string>  $secciones
     * @return array{stickers?: Totales, carnets?: Totales}
     */
    public function totales(int $residencialId, array $filtros, array $secciones): array
    {
        $totales = [];

        if (in_array(ReporteInventario::STICKERS, $secciones, true)) {
            $totales[ReporteInventario::STICKERS] = $this->agrupar($this->inventario->totalesStickers($residencialId, $filtros));
        }

        if (in_array(ReporteInventario::CARNETS, $secciones, true)) {
            $totales[ReporteInventario::CARNETS] = $this->agrupar($this->inventario->totalesCarnets($residencialId, $filtros));
        }

        return $totales;
    }

    /**
     * Página de stickers para la pantalla; quien llama ya comprobó el permiso
     *
     * @param  FiltrosInventario  $filtros
     * @return LengthAwarePaginator<int, FilaSticker>
     */
    public function listadoStickers(int $residencialId, array $filtros): LengthAwarePaginator
    {
        return $this->inventario->paginarStickers($residencialId, $filtros, self::POR_PAGINA)
            ->through(fn (array $fila): array => $this->presentarSticker($fila));
    }

    /**
     * Página de carnets para la pantalla; quien llama ya comprobó el permiso
     *
     * @param  FiltrosInventario  $filtros
     * @return LengthAwarePaginator<int, FilaCarnet>
     */
    public function listadoCarnets(int $residencialId, array $filtros): LengthAwarePaginator
    {
        $pagina = $this->inventario->paginarCarnets($residencialId, $filtros, self::POR_PAGINA);
        $filas = $this->presentarCarnets($residencialId, array_values($pagina->items()), $this->periodos->hoy()->toDateString());

        $presentada = new LengthAwarePaginator($filas, $pagina->total(), $pagina->perPage(), $pagina->currentPage(), $pagina->getOptions());

        return $presentada->withQueryString();
    }

    /**
     * Inventario completo con los filtros, solo de las secciones que el usuario puede ver
     *
     * @param  FiltrosInventario  $filtros
     */
    public function generar(User $usuario, array $filtros): ReporteInventario
    {
        $residencialId = (int) $usuario->residencial_id;
        $secciones = $this->secciones($usuario);
        $hoy = $this->periodos->hoy()->toDateString();
        $limite = ExportacionReportesService::MAXIMO_REGISTROS;

        $stickers = null;
        $carnets = null;

        if (in_array(ReporteInventario::STICKERS, $secciones, true)) {
            $stickers = array_map(fn (array $fila): array => $this->presentarSticker($fila), $this->inventario->todosStickers($residencialId, $filtros, $limite));
        }

        if (in_array(ReporteInventario::CARNETS, $secciones, true)) {
            $carnets = $this->presentarCarnets($residencialId, $this->inventario->todosCarnets($residencialId, $filtros, $limite), $hoy);
        }

        $vivienda = null;

        foreach ($this->viviendas($residencialId) as $opcion) {
            if ($opcion['id'] === $filtros['vivienda_id']) {
                $vivienda = $opcion['codigo'];
            }
        }

        return new ReporteInventario(
            filtros: [...$filtros, 'vivienda' => $vivienda],
            secciones: $secciones,
            totales: $this->totales($residencialId, $filtros, $secciones),
            stickers: $stickers,
            carnets: $carnets,
        );
    }

    /**
     * Elige el exportador del formato pedido
     */
    public function exportador(string $formato): ExportadorInventario
    {
        return match ($formato) {
            'pdf' => $this->pdf,
            'excel' => $this->excel,
            default => throw new InvalidArgumentException("Formato no disponible: {$formato}"),
        };
    }

    /**
     * Archivo con todas las secciones permitidas y los filtros de la pantalla
     *
     * El límite cuenta la suma de las secciones del archivo antes de cargarlas.
     *
     * @param  FiltrosInventario  $filtros
     * @return array{contenido: string, tipo: string, nombre: string}
     *
     * @throws ValidationException si hay más registros de los que caben en el archivo
     */
    public function exportar(User $usuario, array $filtros, string $formato): array
    {
        $residencialId = (int) $usuario->residencial_id;
        $secciones = $this->secciones($usuario);
        $exportador = $this->exportador($formato);

        $registros = 0;

        if (in_array(ReporteInventario::STICKERS, $secciones, true)) {
            $registros += $this->inventario->contarStickers($residencialId, $filtros);
        }

        if (in_array(ReporteInventario::CARNETS, $secciones, true)) {
            $registros += $this->inventario->contarCarnets($residencialId, $filtros);
        }

        $contenido = $this->exportacion->exportar(
            $usuario,
            self::REPORTE,
            $formato,
            // La auditoría solo guarda filtros simples, así que las secciones van como texto
            [...$filtros, 'secciones' => implode(',', $secciones)],
            $registros,
            fn (): string => $exportador->exportar($this->generar($usuario, $filtros), $this->exportacion->encabezado($usuario)),
        );

        return [
            'contenido' => $contenido,
            'tipo' => $exportador->tipoContenido(),
            'nombre' => 'inventario-'.$this->periodos->hoy()->toDateString().'.'.$exportador->extension(),
        ];
    }

    /**
     * Los cinco estados en orden, con cero si no hay ninguno, y el total
     *
     * @param  array<string, int>  $porEstado
     * @return Totales
     */
    private function agrupar(array $porEstado): array
    {
        $estados = array_map(
            fn (string $estado): array => ['estado' => $estado, 'cantidad' => $porEstado[$estado] ?? 0],
            array_keys(ReporteInventario::ESTADOS),
        );

        return ['estados' => $estados, 'total' => array_sum($porEstado)];
    }

    /**
     * @param  StickerGuardado  $fila
     * @return FilaSticker
     */
    private function presentarSticker(array $fila): array
    {
        $tipo = ReporteInventario::tipoVehiculo($fila['vehiculo_tipo']);

        return [
            'id' => $fila['id'],
            'numero' => $fila['numero'],
            'estado' => $fila['estado'],
            'estado_texto' => ReporteInventario::estado($fila['estado']),
            'fecha_emision' => $fila['fecha_emision'],
            'motivo' => $fila['motivo'],
            'vivienda' => $fila['vivienda'],
            'vehiculo_tipo' => $fila['vehiculo_tipo'],
            'vehiculo_tipo_texto' => $tipo,
            'marca' => $fila['marca'],
            'modelo' => $fila['modelo'],
            'color' => $fila['color'],
            'identificacion' => ReporteInventario::identificacion($fila['placa'], $fila['comprobante_numero']),
            'vehiculo_activo' => $fila['vehiculo_activo'],
        ];
    }

    /**
     * Carnets con las viviendas actuales del residente y la vigencia terminada según hoy en Honduras
     *
     * @param  list<CarnetGuardado>  $filas
     * @return list<FilaCarnet>
     */
    private function presentarCarnets(int $residencialId, array $filas, string $hoy): array
    {
        $viviendas = $this->inventario->viviendasActuales($residencialId, array_column($filas, 'residente_id'));

        return array_map(fn (array $fila): array => [
            'id' => $fila['id'],
            'numero' => $fila['numero'],
            'estado' => $fila['estado'],
            'estado_texto' => ReporteInventario::estado($fila['estado']),
            'fecha_emision' => $fila['fecha_emision'],
            'vigente_hasta' => $fila['vigente_hasta'],
            // La misma regla que usa la tarea diaria, sin escribir nada
            'vigencia_terminada' => $fila['vigente_hasta'] !== null && $fila['vigente_hasta'] < $hoy,
            'motivo' => $fila['motivo'],
            'residente' => $fila['residente'],
            'viviendas' => $viviendas[$fila['residente_id']] ?? [],
            'residente_activo' => $fila['residente_activo'],
        ], $filas);
    }
}
