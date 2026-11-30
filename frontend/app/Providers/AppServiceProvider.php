<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Patronato\Backend\Adaptadores\HojaCalculoOpenSpout;
use Patronato\Backend\Adaptadores\PdfDompdf;
use Patronato\Backend\Contratos\CargosPendientes;
use Patronato\Backend\Contratos\GeneradorHojaCalculo;
use Patronato\Backend\Contratos\GeneradorPdf;
use Patronato\Backend\Eventos\CargosGenerados;
use Patronato\Backend\Eventos\PagoAnulado;
use Patronato\Backend\Eventos\PagoConfirmado;
use Patronato\Backend\Eventos\ResidenteDadoDeBaja;
use Patronato\Backend\Eventos\VehiculoDadoDeBaja;
use Patronato\Backend\Oyentes\AnularIngresoDeCobro;
use Patronato\Backend\Oyentes\AplicarSaldoAFavor;
use Patronato\Backend\Oyentes\DarDeBajaCarnetDelResidente;
use Patronato\Backend\Oyentes\DarDeBajaStickerDelVehiculo;
use Patronato\Backend\Oyentes\RegistrarIngresoDeCobro;
use Patronato\Backend\Services\CargosPendientesService;
use Patronato\Backend\Services\CategoriaFinancieraService;
use Patronato\Backend\Services\MedioEntradaService;
use Patronato\Backend\Services\PermisoService;
use Patronato\Backend\Services\TipoIncidenciaService;
use Patronato\Backend\Services\TipoViviendaService;
use Patronato\Persistencia\Models\Residencial;
use Patronato\Persistencia\Models\Rol;
use Patronato\Persistencia\Models\User;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Registra los servicios
     */
    public function register(): void
    {
        // El cobro conoce los meses pendientes a partir de los cargos generados
        $this->app->bind(CargosPendientes::class, CargosPendientesService::class);

        // Patrón Singleton (creacional): el contenedor crea una sola instancia y la reutiliza
        // Una sola instancia: los adaptadores no guardan estado entre documentos
        $this->app->singleton(GeneradorPdf::class, PdfDompdf::class);
        $this->app->singleton(GeneradorHojaCalculo::class, HojaCalculoOpenSpout::class);
    }

    /**
     * Inicializa los servicios
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // Patrón Observer (comportamiento): reacciona cuando se crea un residencial
        // Cada residencial nuevo recibe sus permisos y catálogos iniciales.
        Residencial::created(function (Residencial $residencial) {
            app(PermisoService::class)->asignarPredeterminados($residencial->id);
            app(TipoViviendaService::class)->crearPredeterminados($residencial->id);
            app(CategoriaFinancieraService::class)->crearPredeterminadas($residencial->id);
            app(TipoIncidenciaService::class)->crearPredeterminados($residencial->id);
            app(MedioEntradaService::class)->crearPredeterminados($residencial->id);
        });

        // Patrón Observer (comportamiento): los oyentes reaccionan a los eventos del pago
        // Tesorería escucha a los cobros: cada pago confirmado es un ingreso y su anulación lo anula
        Event::listen(PagoConfirmado::class, RegistrarIngresoDeCobro::class);
        Event::listen(PagoAnulado::class, AnularIngresoDeCobro::class);

        // Cada generación de cargos aplica el saldo a favor que tengan las viviendas
        Event::listen(CargosGenerados::class, AplicarSaldoAFavor::class);

        // Un vehículo dado de baja no conserva su sticker
        Event::listen(VehiculoDadoDeBaja::class, DarDeBajaStickerDelVehiculo::class);

        // Un residente dado de baja no conserva su carnet
        Event::listen(ResidenteDadoDeBaja::class, DarDeBajaCarnetDelResidente::class);

        Gate::define('administrar-plataforma', fn (User $user): bool => $user->esAdminPlataforma());
        Gate::define('administrar-usuarios', fn (User $user): Response => $user->puedeAdministrarUsuarios()
            ? Response::allow()
            : Response::deny('Acceso denegado'));
        Gate::define('configurar-accesos', fn (User $user): Response => $user->residencial_id !== null && $user->rol?->codigo === Rol::ADMIN_TECNICO
            ? Response::allow()
            : Response::deny('Acceso denegado'));

        // Uso en rutas: can:permiso,'modulo','accion'
        Gate::define('permiso', fn (User $user, string $modulo, string $accion): Response => app(PermisoService::class)->puede($user, $modulo, $accion)
            ? Response::allow()
            : Response::deny('Acceso denegado'));
    }

    /**
     * Configura los valores predeterminados de la aplicación
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Política mínima de contraseñas
        Password::defaults(fn (): Password => Password::min(8)->letters()->numbers());
    }
}
