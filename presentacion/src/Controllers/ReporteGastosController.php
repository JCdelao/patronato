<?php

namespace Patronato\Presentacion\Controllers;

use Inertia\Inertia;
use Inertia\Response;
use Patronato\Negocio\Services\ReporteGastosService;
use Patronato\Persistencia\Models\User;
use Patronato\Presentacion\Requests\FiltrarGastosRequest;
use Symfony\Component\HttpFoundation\Response as RespuestaHttp;

class ReporteGastosController extends Controller
{
    public function __construct(private ReporteGastosService $reportes) {}

    /**
     * Muestra el resumen de todos los resultados y una página de la pestaña elegida
     */
    public function index(FiltrarGastosRequest $request): Response
    {
        $residencialId = (int) $request->user()->residencial_id;
        $filtros = $request->filtros($this->reportes->fechasPredeterminadas());
        $seccion = $request->seccion();
        $categorias = $this->reportes->categorias($residencialId);
        $datos = $this->reportes->resumen($residencialId, $filtros, $categorias);

        return Inertia::render('reportes/gastos', [
            'filtros' => [
                'desde' => $filtros['desde'],
                'hasta' => $filtros['hasta'],
                'categoria' => $filtros['categoria_id'],
                // La pantalla vuelve a enviar la clave, nunca el texto
                'proveedor' => $filtros['proveedor'] === null ? null : ReporteGastosService::clave($filtros['proveedor']),
                'sin_proveedor' => $filtros['sin_proveedor'],
                'seccion' => $seccion,
            ],
            'opciones' => [
                'categorias' => $categorias,
                'proveedores' => $this->reportes->proveedores($residencialId),
            ],
            'resumen' => $datos['resumen'],
            'totales' => $datos['totales'],
            'gastos' => $this->reportes->listado($residencialId, $filtros, $seccion),
        ]);
    }

    /**
     * Descarga el reporte en PDF o Excel con los mismos filtros
     */
    public function exportar(FiltrarGastosRequest $request, string $formato): RespuestaHttp
    {
        /** @var User $usuario */
        $usuario = $request->user();

        $archivo = $this->reportes->exportar($usuario, $request->filtros($this->reportes->fechasPredeterminadas()), $formato);

        return response($archivo['contenido'], 200, [
            'Content-Type' => $archivo['tipo'],
            'Content-Disposition' => 'attachment; filename="'.$archivo['nombre'].'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
