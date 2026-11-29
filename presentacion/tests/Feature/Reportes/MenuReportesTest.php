<?php

use Database\Seeders\RolesSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Patronato\Persistencia\Models\Residencial;
use Patronato\Persistencia\Models\Rol;
use Patronato\Persistencia\Models\User;

/**
 * Las condiciones del grupo Reportes de app-sidebar.tsx, en el mismo orden
 *
 * No hay pruebas de frontend: si cambian en el menú, hay que cambiarlas aquí.
 *
 * @return array<string, array{ruta: string, visible: Closure(list<string>): bool}>
 */
function menuDeReportes(): array
{
    $permite = fn (array $permisos, string $permiso): bool => in_array($permiso, $permisos, true);

    return [
        'Reporte de cobros' => ['ruta' => 'reportes.cobros.index', 'visible' => fn (array $p): bool => $permite($p, 'reportes.ver')],
        'Recaudación' => ['ruta' => 'reportes.recaudacion.index', 'visible' => fn (array $p): bool => $permite($p, 'reportes.ver')],
        'Transferencias' => ['ruta' => 'reportes.transferencias.index', 'visible' => fn (array $p): bool => $permite($p, 'reportes.ver') && ($permite($p, 'transferencias.verificar') || $permite($p, 'cobros.ver'))],
        'Morosidad' => ['ruta' => 'reportes.morosidad.index', 'visible' => fn (array $p): bool => $permite($p, 'reportes.ver')],
        'Vecinos y saldos' => ['ruta' => 'reportes.vecinos-saldos.index', 'visible' => fn (array $p): bool => $permite($p, 'reportes.ver') && $permite($p, 'padron.ver')],
        'Gastos por categoría y proveedor' => ['ruta' => 'reportes.gastos.index', 'visible' => fn (array $p): bool => $permite($p, 'reportes.ver') && $permite($p, 'tesoreria.ver')],
        'Informe financiero' => ['ruta' => 'reportes.financiero.index', 'visible' => fn (array $p): bool => $permite($p, 'reportes.ver')],
        'Inventario de stickers y carnets' => ['ruta' => 'reportes.inventario.index', 'visible' => fn (array $p): bool => $permite($p, 'vehiculos.ver') || $permite($p, 'carnets.ver')],
    ];
}

beforeEach(function () {
    Carbon::setTestNow('2026-11-20 15:00:00');

    $this->seed(RolesSeeder::class);

    $this->residencial = Residencial::query()->create(['nombre' => 'Las Palmas']);

    $this->rol = fn (string $codigo): int => (int) Rol::query()->where('codigo', $codigo)->value('id');

    $this->usuario = fn (string $rol): User => User::factory()->create([
        'residencial_id' => $this->residencial->id,
        'rol_id' => ($this->rol)($rol),
    ]);

    // Los permisos que recibe el menú, tal como los comparte cada página
    $this->permisos = fn (User $usuario): array => $this->actingAs($usuario)->get(route('dashboard'))->assertOk()->viewData('page')['props']['auth']['permisos'];

    $this->visibles = fn (array $permisos): array => array_keys(array_filter(menuDeReportes(), fn (array $opcion): bool => ($opcion['visible'])($permisos)));

    // Comprueba que cada opción visible abre y cada opción oculta responde 403
    $this->coincide = function (User $usuario, array $permisos): void {
        foreach (menuDeReportes() as $titulo => $opcion) {
            $estado = $this->actingAs($usuario)->get(route($opcion['ruta']))->getStatusCode();

            expect([$titulo => $estado])->toBe([$titulo => ($opcion['visible'])($permisos) ? 200 : 403]);
        }
    };

    $this->menuTsx = (string) file_get_contents(resource_path('js/components/app-sidebar.tsx'));
});

test('each default role sees exactly the reports it can open', function (string $rol, array $esperados) {
    $usuario = ($this->usuario)($rol);
    $permisos = ($this->permisos)($usuario);

    expect(($this->visibles)($permisos))->toBe($esperados);

    ($this->coincide)($usuario, $permisos);
})->with([
    'president' => [Rol::PRESIDENTE, ['Reporte de cobros', 'Recaudación', 'Transferencias', 'Morosidad', 'Vecinos y saldos', 'Gastos por categoría y proveedor', 'Informe financiero', 'Inventario de stickers y carnets']],
    'treasurer' => ['tesorero', ['Reporte de cobros', 'Recaudación', 'Transferencias', 'Morosidad', 'Vecinos y saldos', 'Gastos por categoría y proveedor', 'Informe financiero']],
    // El fiscal no verifica transferencias ni ve los cobros
    'auditor' => ['fiscal', ['Reporte de cobros', 'Recaudación', 'Morosidad', 'Vecinos y saldos', 'Gastos por categoría y proveedor', 'Informe financiero']],
    'secretary' => [Rol::SECRETARIO, ['Inventario de stickers y carnets']],
    'guard' => [Rol::GUARDIA, ['Inventario de stickers y carnets']],
    'technical admin' => [Rol::ADMIN_TECNICO, ['Reporte de cobros', 'Recaudación', 'Transferencias', 'Morosidad', 'Vecinos y saldos', 'Gastos por categoría y proveedor', 'Informe financiero', 'Inventario de stickers y carnets']],
    'member' => ['vocal', []],
    'collector' => ['cobrador', []],
    'resident' => [Rol::RESIDENTE, []],
]);

test('single permissions show only the reports whose whole condition they meet', function (array $permisos, array $esperados) {
    $usuario = ($this->usuario)('cobrador');

    // El cobrador queda solo con los permisos de la prueba
    DB::table('rol_permisos')->where('residencial_id', $this->residencial->id)->where('rol_id', $usuario->rol_id)->delete();

    foreach ($permisos as $permiso) {
        [$modulo, $accion] = explode('.', $permiso);
        DB::table('rol_permisos')->insert(['residencial_id' => $this->residencial->id, 'rol_id' => $usuario->rol_id, 'modulo' => $modulo, 'accion' => $accion]);
    }

    $compartidos = ($this->permisos)($usuario);

    expect($compartidos)->toEqualCanonicalizing($permisos)
        ->and(($this->visibles)($compartidos))->toBe($esperados);

    ($this->coincide)($usuario, $compartidos);
})->with([
    'only reports' => [['reportes.ver'], ['Reporte de cobros', 'Recaudación', 'Morosidad', 'Informe financiero']],
    'reports and payments' => [['reportes.ver', 'cobros.ver'], ['Reporte de cobros', 'Recaudación', 'Transferencias', 'Morosidad', 'Informe financiero']],
    'reports and verification' => [['reportes.ver', 'transferencias.verificar'], ['Reporte de cobros', 'Recaudación', 'Transferencias', 'Morosidad', 'Informe financiero']],
    'reports and register' => [['reportes.ver', 'padron.ver'], ['Reporte de cobros', 'Recaudación', 'Morosidad', 'Vecinos y saldos', 'Informe financiero']],
    'reports and treasury' => [['reportes.ver', 'tesoreria.ver'], ['Reporte de cobros', 'Recaudación', 'Morosidad', 'Gastos por categoría y proveedor', 'Informe financiero']],
    'only treasury' => [['tesoreria.ver'], []],
    'only register' => [['padron.ver'], []],
    'only payments' => [['cobros.ver'], []],
    'only vehicles' => [['vehiculos.ver'], ['Inventario de stickers y carnets']],
    'only carnets' => [['carnets.ver'], ['Inventario de stickers y carnets']],
]);

test('accounts without a residential and the platform admin receive no permissions and open no report', function () {
    $plataforma = User::factory()->create(['residencial_id' => null, 'rol_id' => ($this->rol)(Rol::ADMIN_PLATAFORMA)]);
    $sinResidencial = User::factory()->create(['residencial_id' => null, 'rol_id' => ($this->rol)('tesorero')]);

    foreach ([$plataforma, $sinResidencial] as $usuario) {
        $permisos = ($this->permisos)($usuario);

        expect($permisos)->toBe([])
            ->and(($this->visibles)($permisos))->toBe([]);

        ($this->coincide)($usuario, $permisos);
    }
});

test('guests see no menu and every report sends them to log in', function () {
    foreach (menuDeReportes() as $opcion) {
        $this->get(route($opcion['ruta']))->assertRedirect(route('login'));
    }
});

test('the Reports group lists the eight reports in the approved order with the conditions of their routes', function () {
    $inicio = strpos($this->menuTsx, "title: 'Reportes',");
    $fin = strpos($this->menuTsx, "title: 'Seguridad',");
    $grupo = substr($this->menuTsx, (int) $inicio, (int) $fin - (int) $inicio);

    preg_match_all("/title: '([^']+)'/", $grupo, $titulos);

    expect(array_slice($titulos[1], 1))->toBe(array_keys(menuDeReportes()))
        ->and($grupo)->toContain("veReportes &&\n                        (permite('transferencias.verificar') ||\n                            permite('cobros.ver'))")
        ->toContain("veReportes && permite('padron.ver')")
        ->toContain("veReportes && permite('tesoreria.ver')")
        ->toContain("permite('vehiculos.ver') || permite('carnets.ver')")
        ->and($this->menuTsx)->toContain("const veReportes = permite('reportes.ver');");
});

test('each report has a single menu entry and the exports add none', function () {
    foreach (['ReporteCobrosController', 'ReporteRecaudacionController', 'ReporteTransferenciasController', 'ReporteMorosidadController', 'ReporteVecinosSaldosController', 'ReporteGastosController', 'InformeFinancieroController', 'ReporteInventarioController', 'EstadoCuentaPdfController', 'AuditoriaController', 'BitacoraAccesosController'] as $controlador) {
        expect(substr_count($this->menuTsx, "{$controlador}.index()"))->toBe(1);
    }

    expect($this->menuTsx)->not->toContain('.exportar')
        ->not->toContain('.excel(')
        ->not->toContain('.pdf(');
});
