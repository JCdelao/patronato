<?php

namespace Patronato\Presentacion\Controllers;

use Inertia\Inertia;
use Inertia\Response;
use Patronato\Negocio\Services\AuditoriaService;
use Patronato\Negocio\Services\BitacoraService;
use Patronato\Negocio\Services\CuentaService;
use Patronato\Negocio\Services\HistorialAuditoriaService;
use Patronato\Persistencia\Models\Auditoria;
use Patronato\Persistencia\Models\User;
use Patronato\Presentacion\Requests\FiltrarAuditoriaRequest;
use Symfony\Component\HttpFoundation\Response as RespuestaHttp;

class AuditoriaController extends Controller
{
    /**
     * Muestra la bitácora de auditoría
     */
    public function index(FiltrarAuditoriaRequest $request, AuditoriaService $auditoria, BitacoraService $bitacora, CuentaService $cuentas): Response
    {
        $residencialId = (int) $request->user()->residencial_id;
        $filtros = $request->filtros();

        $registros = $auditoria->buscar($residencialId, $filtros);
        $detalles = $bitacora->presentar($registros->getCollection());

        return Inertia::render('identidad/auditoria', [
            'registros' => $registros->through(fn (Auditoria $registro) => [
                'id' => $registro->id,
                'fecha' => $registro->created_at->toIso8601String(),
                'usuario' => $registro->usuario->name ?? 'Sistema',
                'modulo' => $registro->modulo,
                'accion' => $registro->accion,
                'referencia' => $detalles[$registro->id]['referencia'],
                'cambios' => $detalles[$registro->id]['cambios'],
                'motivo' => $registro->motivo,
            ]),
            'usuarios' => $cuentas->opcionesDelResidencial($residencialId),
            'modulos' => $auditoria->modulos($residencialId),
            'acciones' => $auditoria->acciones($residencialId),
            'filtros' => $filtros,
        ]);
    }

    /**
     * Descarga el historial en PDF o Excel con los mismos filtros, sin datos protegidos ni IP
     */
    public function exportar(FiltrarAuditoriaRequest $request, HistorialAuditoriaService $historial, string $formato): RespuestaHttp
    {
        /** @var User $usuario */
        $usuario = $request->user();

        $archivo = $historial->exportar($usuario, $request->filtros(), $formato);

        return response($archivo['contenido'], 200, [
            'Content-Type' => $archivo['tipo'],
            'Content-Disposition' => 'attachment; filename="'.$archivo['nombre'].'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
