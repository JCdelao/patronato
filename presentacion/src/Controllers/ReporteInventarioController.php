<?php

namespace Patronato\Presentacion\Controllers;

use Inertia\Inertia;
use Inertia\Response;
use Patronato\Negocio\Reportes\ReporteInventario;
use Patronato\Negocio\Services\ReporteInventarioService;
use Patronato\Persistencia\Models\User;
use Patronato\Presentacion\Requests\FiltrarInventarioRequest;
use Symfony\Component\HttpFoundation\Response as RespuestaHttp;

class ReporteInventarioController extends Controller
{
    public function __construct(private ReporteInventarioService $reportes) {}

    /**
     * Muestra los totales de las secciones permitidas y una página de la pestaña elegida
     */
    public function index(FiltrarInventarioRequest $request): Response
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $residencialId = (int) $usuario->residencial_id;
        $secciones = $this->reportes->secciones($usuario);
        $filtros = $request->filtros();
        $seccion = $request->seccion($secciones);

        return Inertia::render('reportes/inventario', [
            'filtros' => [
                'estado' => $filtros['estado'],
                'vivienda' => $filtros['vivienda_id'],
                'desde' => $filtros['desde'],
                'hasta' => $filtros['hasta'],
                'seccion' => $seccion,
            ],
            'secciones' => $secciones,
            'opciones' => [
                'estados' => array_map(fn (string $estado, string $texto): array => ['valor' => $estado, 'texto' => $texto], array_keys(ReporteInventario::ESTADOS), ReporteInventario::ESTADOS),
                'viviendas' => $this->reportes->viviendas($residencialId),
            ],
            'totales' => $this->reportes->totales($residencialId, $filtros, $secciones),
            // Solo se consulta la pestaña elegida, que ya es una de las permitidas
            'registros' => $seccion === ReporteInventario::CARNETS
                ? $this->reportes->listadoCarnets($residencialId, $filtros)
                : $this->reportes->listadoStickers($residencialId, $filtros),
        ]);
    }

    /**
     * Descarga las secciones permitidas en PDF o Excel con los mismos filtros
     */
    public function exportar(FiltrarInventarioRequest $request, string $formato): RespuestaHttp
    {
        /** @var User $usuario */
        $usuario = $request->user();

        $archivo = $this->reportes->exportar($usuario, $request->filtros(), $formato);

        return response($archivo['contenido'], 200, [
            'Content-Type' => $archivo['tipo'],
            'Content-Disposition' => 'attachment; filename="'.$archivo['nombre'].'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
