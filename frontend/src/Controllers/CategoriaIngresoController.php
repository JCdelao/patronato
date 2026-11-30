<?php

namespace Patronato\Frontend\Controllers;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Patronato\Backend\Services\CategoriaFinancieraService;
use Patronato\Frontend\Requests\RegistrarCategoriaIngresoRequest;
use Patronato\Persistencia\Models\CategoriaFinanciera;
use Patronato\Persistencia\Models\User;

class CategoriaIngresoController extends Controller
{
    /**
     * Registra una categoría de ingreso propia del residencial
     */
    public function store(RegistrarCategoriaIngresoRequest $request, CategoriaFinancieraService $categorias): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();

        $categoria = $categorias->registrar($usuario, CategoriaFinanciera::INGRESO, (string) $request->input('nombre'));

        Inertia::flash('toast', ['type' => 'success', 'message' => "Categoría {$categoria->nombre} agregada."]);

        return back();
    }
}
