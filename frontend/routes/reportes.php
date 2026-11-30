<?php

use Illuminate\Support\Facades\Route;
use Patronato\Backend\Services\InformeFinancieroService;
use Patronato\Backend\Services\ReporteCobrosService;
use Patronato\Backend\Services\ReporteGastosService;
use Patronato\Backend\Services\ReporteInventarioService;
use Patronato\Backend\Services\ReporteMorosidadService;
use Patronato\Backend\Services\ReporteRecaudacionService;
use Patronato\Backend\Services\ReporteTransferenciasService;
use Patronato\Backend\Services\ReporteVecinosSaldosService;
use Patronato\Frontend\Controllers\InformeFinancieroController;
use Patronato\Frontend\Controllers\ReporteCobrosController;
use Patronato\Frontend\Controllers\ReporteGastosController;
use Patronato\Frontend\Controllers\ReporteInventarioController;
use Patronato\Frontend\Controllers\ReporteMorosidadController;
use Patronato\Frontend\Controllers\ReporteRecaudacionController;
use Patronato\Frontend\Controllers\ReporteTransferenciasController;
use Patronato\Frontend\Controllers\ReporteVecinosSaldosController;

Route::middleware(['auth', 'verified', "can:permiso,'reportes','ver'"])
    ->prefix('reportes')
    ->name('reportes.')
    ->group(function () {
        Route::get('cobros', [ReporteCobrosController::class, 'index'])->name('cobros.index');
        Route::get('cobros/exportar/{formato}', [ReporteCobrosController::class, 'exportar'])
            ->whereIn('formato', ReporteCobrosService::FORMATOS)
            ->middleware('throttle:20,1')
            ->name('cobros.exportar');

        Route::get('financiero', [InformeFinancieroController::class, 'index'])->name('financiero.index');
        Route::get('financiero/exportar/{formato}', [InformeFinancieroController::class, 'exportar'])
            ->whereIn('formato', InformeFinancieroService::FORMATOS)
            ->middleware('throttle:20,1')
            ->name('financiero.exportar');

        Route::get('morosidad', [ReporteMorosidadController::class, 'index'])->name('morosidad.index');
        Route::get('morosidad/exportar/{formato}', [ReporteMorosidadController::class, 'exportar'])
            ->whereIn('formato', ReporteMorosidadService::FORMATOS)
            ->middleware('throttle:20,1')
            ->name('morosidad.exportar');

        Route::get('recaudacion', [ReporteRecaudacionController::class, 'index'])->name('recaudacion.index');
        Route::get('recaudacion/exportar/{formato}', [ReporteRecaudacionController::class, 'exportar'])
            ->whereIn('formato', ReporteRecaudacionService::FORMATOS)
            ->middleware('throttle:20,1')
            ->name('recaudacion.exportar');

        // Además de reportes.ver, la solicitud exige verificar transferencias o ver los cobros
        Route::get('transferencias', [ReporteTransferenciasController::class, 'index'])->name('transferencias.index');
        Route::get('transferencias/exportar/{formato}', [ReporteTransferenciasController::class, 'exportar'])
            ->whereIn('formato', ReporteTransferenciasService::FORMATOS)
            ->middleware('throttle:20,1')
            ->name('transferencias.exportar');

        // Además de reportes.ver, los gastos exigen ver los ingresos y egresos
        Route::middleware("can:permiso,'tesoreria','ver'")->group(function () {
            Route::get('gastos', [ReporteGastosController::class, 'index'])->name('gastos.index');
            Route::get('gastos/exportar/{formato}', [ReporteGastosController::class, 'exportar'])
                ->whereIn('formato', ReporteGastosService::FORMATOS)
                ->middleware('throttle:20,1')
                ->name('gastos.exportar');
        });

        // Además de reportes.ver, vecinos y saldos exige ver el padrón
        Route::middleware("can:permiso,'padron','ver'")->group(function () {
            Route::get('vecinos-saldos', [ReporteVecinosSaldosController::class, 'index'])->name('vecinos-saldos.index');
            Route::get('vecinos-saldos/exportar/{formato}', [ReporteVecinosSaldosController::class, 'exportar'])
                ->whereIn('formato', ReporteVecinosSaldosService::FORMATOS)
                ->middleware('throttle:20,1')
                ->name('vecinos-saldos.exportar');
        });

        // Solo quien registra ingresos y egresos fija el saldo de apertura
        Route::post('financiero/apertura', [InformeFinancieroController::class, 'apertura'])
            ->middleware("can:permiso,'tesoreria','registrar'")
            ->name('financiero.apertura');
    });

// El inventario no exige reportes.ver: la solicitud pide ver los vehículos o los carnets, y cada sección su permiso
Route::middleware(['auth', 'verified'])
    ->prefix('reportes')
    ->name('reportes.')
    ->group(function () {
        Route::get('inventario', [ReporteInventarioController::class, 'index'])->name('inventario.index');
        Route::get('inventario/exportar/{formato}', [ReporteInventarioController::class, 'exportar'])
            ->whereIn('formato', ReporteInventarioService::FORMATOS)
            ->middleware('throttle:20,1')
            ->name('inventario.exportar');
    });
