<?php

namespace Patronato\Presentacion\Controllers;

use Inertia\Inertia;
use Inertia\Response;
use Patronato\Negocio\Reportes\ReporteVecinosSaldos;
use Patronato\Negocio\Services\ReporteVecinosSaldosService;
use Patronato\Persistencia\Models\User;
use Patronato\Presentacion\Requests\FiltrarVecinosSaldosRequest;
use Symfony\Component\HttpFoundation\Response as RespuestaHttp;

class ReporteVecinosSaldosController extends Controller
{
    public function __construct(private ReporteVecinosSaldosService $reportes) {}

    /**
     * Muestra el resumen de todos los resultados y una página de viviendas
     */
    public function index(FiltrarVecinosSaldosRequest $request): Response
    {
        $residencialId = (int) $request->user()->residencial_id;
        $filtros = $request->filtros();

        return Inertia::render('reportes/vecinos-saldos', [
            'filtros' => [
                'situacion' => $filtros['situacion'],
                'activa' => $filtros['activa'],
                'tipo_vivienda' => $filtros['tipo_vivienda_id'],
                'ocupacion' => $filtros['ocupacion'],
                'buscar' => $filtros['buscar'],
            ],
            'opciones' => [
                'situaciones' => array_map(fn (string $valor, string $texto): array => ['valor' => $valor, 'texto' => $texto], array_keys(ReporteVecinosSaldos::SITUACIONES), ReporteVecinosSaldos::SITUACIONES),
                'ocupaciones' => array_map(fn (string $valor, string $texto): array => ['valor' => $valor, 'texto' => $texto], array_keys(ReporteVecinosSaldos::OCUPACIONES), ReporteVecinosSaldos::OCUPACIONES),
                'tipos' => $this->reportes->tipos($residencialId),
            ],
            'resumen' => $this->reportes->resumen($residencialId, $filtros),
            'viviendas' => $this->reportes->listado($residencialId, $filtros),
        ]);
    }

    /**
     * Descarga las viviendas en PDF o Excel con los mismos filtros
     */
    public function exportar(FiltrarVecinosSaldosRequest $request, string $formato): RespuestaHttp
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
