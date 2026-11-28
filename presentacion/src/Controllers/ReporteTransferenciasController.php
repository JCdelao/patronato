<?php

namespace Patronato\Presentacion\Controllers;

use Inertia\Inertia;
use Inertia\Response;
use Patronato\Negocio\Reportes\RecaudacionTextos;
use Patronato\Negocio\Reportes\TransferenciasTextos;
use Patronato\Negocio\Services\ReporteTransferenciasService;
use Patronato\Persistencia\Models\User;
use Patronato\Presentacion\Requests\FiltrarTransferenciasRequest;
use Symfony\Component\HttpFoundation\Response as RespuestaHttp;

class ReporteTransferenciasController extends Controller
{
    public function __construct(private ReporteTransferenciasService $reportes) {}

    /**
     * Muestra los totales de todos los resultados y una página de la sección elegida
     */
    public function index(FiltrarTransferenciasRequest $request): Response
    {
        $residencialId = (int) $request->user()->residencial_id;
        $filtros = $request->filtros($this->reportes->fechasPredeterminadas());
        $seccion = $request->seccion();

        return Inertia::render('reportes/transferencias', [
            'filtros' => [
                'desde' => $filtros['desde'],
                'hasta' => $filtros['hasta'],
                'estado' => $filtros['estado'],
                'origen' => $filtros['origen'],
                'vivienda' => $filtros['vivienda_id'],
                'seccion' => $seccion,
            ],
            'opciones' => [
                'estados' => array_map(fn (string $estado): array => ['valor' => $estado, 'texto' => RecaudacionTextos::estado($estado)], ReporteTransferenciasService::ESTADOS),
                'origenes' => array_map(fn (string $origen, string $texto): array => ['valor' => $origen, 'texto' => $texto], array_keys(TransferenciasTextos::ORIGENES), TransferenciasTextos::ORIGENES),
                'viviendas' => $this->reportes->viviendas($residencialId),
            ],
            'totales' => $this->reportes->totales($residencialId, $filtros),
            'transferencias' => $this->reportes->listado($residencialId, $filtros, $seccion),
        ]);
    }

    /**
     * Descarga las dos secciones en PDF o Excel con los mismos filtros
     */
    public function exportar(FiltrarTransferenciasRequest $request, string $formato): RespuestaHttp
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
