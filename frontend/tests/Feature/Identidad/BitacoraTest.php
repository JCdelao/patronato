<?php

use Database\Seeders\RolesSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Patronato\Backend\Contratos\GeneradorPdf;
use Patronato\Backend\Services\PermisoService;
use Patronato\Persistencia\Models\Auditoria;
use Patronato\Persistencia\Models\Residencial;
use Patronato\Persistencia\Models\Rol;
use Patronato\Persistencia\Models\User;
use Patronato\Persistencia\Models\Vivienda;

beforeEach(function () {
    $this->seed(RolesSeeder::class);

    $this->residencial = Residencial::query()->create(['nombre' => 'Las Palmas']);
    $this->otro = Residencial::query()->create(['nombre' => 'Otro']);

    $rol = fn (string $codigo) => Rol::query()->where('codigo', $codigo)->value('id');

    $this->fiscal = User::factory()->create(['residencial_id' => $this->residencial->id, 'rol_id' => $rol('fiscal')]);
    $this->secretario = User::factory()->create(['residencial_id' => $this->residencial->id, 'rol_id' => $rol(Rol::SECRETARIO)]);
    $this->guardia = User::factory()->create(['residencial_id' => $this->residencial->id, 'rol_id' => $rol('guardia')]);

    $this->registro = fn (array $datos) => Auditoria::query()->forceCreate([
        'residencial_id' => $this->residencial->id,
        'user_id' => $this->secretario->id,
        'modulo' => 'finanzas',
        'accion' => 'pago_anulado',
        ...$datos,
    ]);
});

test('only roles with the permission can read the log', function () {
    $this->actingAs($this->fiscal)->get(route('auditoria.index'))->assertOk();
    $this->actingAs($this->secretario)->get(route('auditoria.index'))->assertForbidden();
    $this->actingAs($this->guardia)->get(route('auditoria.index'))->assertForbidden();
    auth()->logout();
    $this->get(route('auditoria.index'))->assertRedirect(route('login'));
});

test('the log shows who, what, when, why and the values', function () {
    ($this->registro)(['motivo' => 'Error de digitación', 'valor_anterior' => ['monto' => 500], 'valor_nuevo' => ['monto' => 0]]);

    $this->actingAs($this->fiscal)->get(route('auditoria.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('identidad/auditoria')
            ->where('registros.data.0.usuario', $this->secretario->name)
            ->where('registros.data.0.accion', 'pago_anulado')
            ->where('registros.data.0.motivo', 'Error de digitación')
            ->where('registros.data.0.cambios', [['campo' => 'Monto', 'antes' => '500', 'despues' => '0']])
            ->has('registros.data.0.fecha'));
});

test('the log shows names instead of ids', function () {
    $rol = Rol::query()->where('codigo', Rol::RESIDENTE)->sole();
    $vivienda = Vivienda::query()->create(['residencial_id' => $this->residencial->id, 'codigo' => 'A-01', 'tipo_vivienda_id' => tipoVivienda($this->residencial->id)]);

    ($this->registro)([
        'modulo' => 'identidad',
        'accion' => 'cuenta_creada',
        'entidad' => 'users',
        'entidad_id' => $this->guardia->id,
        'valor_nuevo' => ['email' => 'luis@laspalmas.test', 'rol_id' => $rol->id, 'vivienda_id' => $vivienda->id],
    ]);
    ($this->registro)(['entidad' => 'viviendas', 'entidad_id' => 999, 'valor_anterior' => ['permisos' => ['padron.ver']]]);

    $this->actingAs($this->fiscal)->get(route('auditoria.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('registros.data.1.referencia', "Cuenta: {$this->guardia->name}")
            ->where('registros.data.1.cambios', [
                ['campo' => 'Correo', 'antes' => null, 'despues' => 'luis@laspalmas.test'],
                ['campo' => 'Rol', 'antes' => null, 'despues' => $rol->nombre],
                ['campo' => 'Vivienda', 'antes' => null, 'despues' => 'A-01'],
            ])
            ->where('registros.data.0.referencia', 'Vivienda (ya no existe)')
            ->where('registros.data.0.cambios.0.antes', 'Viviendas y residentes: ver'));
});

test('only records of the residencial are visible', function () {
    ($this->registro)(['accion' => 'propio']);
    ($this->registro)(['accion' => 'ajeno', 'residencial_id' => $this->otro->id]);

    $this->actingAs($this->fiscal)->get(route('auditoria.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->count('registros.data', 1)
            ->where('registros.data.0.accion', 'propio')
            ->where('acciones', ['propio']));
});

test('the log can be filtered', function (array $filtros, array $esperadas) {
    ($this->registro)(['accion' => 'a', 'modulo' => 'finanzas', 'created_at' => '2026-03-10 18:00:00']);
    ($this->registro)(['accion' => 'b', 'modulo' => 'identidad', 'created_at' => '2026-03-20 18:00:00']);
    ($this->registro)(['accion' => 'c', 'modulo' => 'finanzas', 'user_id' => $this->fiscal->id, 'created_at' => '2026-03-30 18:00:00']);

    if (isset($filtros['user_id'])) {
        $filtros['user_id'] = $this->fiscal->id;
    }

    $this->actingAs($this->fiscal)->get(route('auditoria.index', $filtros))
        ->assertInertia(fn (AssertableInertia $page) => $page->where(
            'registros.data',
            fn ($datos) => collect($datos)->pluck('accion')->sort()->values()->all() === $esperadas,
        ));
})->with([
    'sin filtros' => [[], ['a', 'b', 'c']],
    'opcion todos' => [['modulo' => 'todos', 'accion' => 'todos', 'user_id' => null], ['a', 'b', 'c']],
    'desde' => [['desde' => '2026-03-15'], ['b', 'c']],
    'hasta' => [['hasta' => '2026-03-15'], ['a']],
    'rango' => [['desde' => '2026-03-15', 'hasta' => '2026-03-25'], ['b']],
    'modulo' => [['modulo' => 'identidad'], ['b']],
    'accion' => [['accion' => 'c'], ['c']],
    'usuario' => [['user_id' => 'x'], ['c']],
    'combinados' => [['modulo' => 'finanzas', 'desde' => '2026-03-15'], ['c']],
]);

test('date filters use the local day, not the UTC day', function () {
    // 20 de marzo a las 10 p. m. en Honduras son las 4 a. m. del 21 en UTC
    ($this->registro)(['accion' => 'noche', 'created_at' => '2026-03-21 04:00:00']);

    $this->actingAs($this->fiscal)->get(route('auditoria.index', ['hasta' => '2026-03-20']))
        ->assertInertia(fn (AssertableInertia $page) => $page->count('registros.data', 1));

    $this->get(route('auditoria.index', ['desde' => '2026-03-21']))
        ->assertInertia(fn (AssertableInertia $page) => $page->count('registros.data', 0));
});

test('no route can change the log', function () {
    $this->actingAs($this->fiscal);

    $this->put(route('auditoria.index'))->assertMethodNotAllowed();
    $this->delete(route('auditoria.index'))->assertMethodNotAllowed();
});

test('the model refuses to edit or delete records', function (string $operacion) {
    $registro = ($this->registro)([]);

    expect(fn () => $operacion === 'editar' ? $registro->update(['accion' => 'x']) : $registro->delete())
        ->toThrow(LogicException::class);

    expect(Auditoria::query()->sole()->accion)->toBe('pago_anulado');
})->with(['editar', 'eliminar']);

test('pages are limited', function () {
    Carbon::setTestNow('2026-03-01 12:00:00');

    foreach (range(1, 30) as $numero) {
        ($this->registro)([]);
    }

    $this->actingAs($this->fiscal)->get(route('auditoria.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->count('registros.data', 25)
            ->whereNot('registros.next_page_url', null));
});

// Exportación del historial

describe('export', function () {
    beforeEach(function () {
        $this->exportar = fn (string $formato, array $consulta = [], ?User $usuario = null) => $this->actingAs($usuario ?? $this->fiscal)
            ->get(route('auditoria.exportar', ['formato' => $formato, ...$consulta]));

        // PostgreSQL guarda la auditoría en jsonb, que reordena las claves; los valores y sus tipos no cambian
        $ordenar = function (array $valor) use (&$ordenar): array {
            // Las listas conservan su orden; solo se ordenan las claves de texto
            if (! array_is_list($valor)) {
                ksort($valor, SORT_STRING);
            }

            return array_map(fn (mixed $dato): mixed => is_array($dato) ? $ordenar($dato) : $dato, $valor);
        };
        $this->ordenado = $ordenar;

        // Guarda el HTML de la plantilla en lugar de dibujar el PDF
        $this->espia = function (): object {
            $espia = new class implements GeneradorPdf
            {
                public string $html = '';

                public int $llamadas = 0;

                /** @var array<string, mixed> */
                public array $historial = [];

                public function generar(string $vista, array $datos): string
                {
                    $this->llamadas++;
                    $this->historial = $datos['historial'];
                    $this->html = view($vista, $datos)->render();

                    return '%PDF-simulado';
                }
            };

            $this->app->instance(GeneradorPdf::class, $espia);

            return $espia;
        };

        $this->texto = fn (string $contenido): string => (string) json_encode(leerExcel($contenido), JSON_UNESCAPED_UNICODE);

        // Registros reales con datos personales y bancarios, y la IP de quien los hizo
        $this->sensibles = function (): void {
            ($this->registro)([
                'modulo' => 'padron',
                'accion' => 'residente_registrado',
                'ip_address' => '203.0.113.77',
                'valor_nuevo' => ['nombres' => 'Rosa', 'apellidos' => 'Vecina', 'identidad' => '0801-1990-12345', 'telefono' => '9999-8888', 'correo' => 'rosa@correo.test', 'tipo' => 'propietario'],
            ]);
            ($this->registro)([
                'modulo' => 'vigilancia',
                'accion' => 'guardia_editado',
                'ip_address' => '203.0.113.77',
                'valor_anterior' => ['identidad' => '0801-1985-55555', 'telefono' => '3333-4444'],
                'valor_nuevo' => ['identidad' => '0801-1985-66666', 'telefono' => '3333-5555'],
            ]);
            ($this->registro)([
                'modulo' => 'identidad',
                'accion' => 'cuenta_creada',
                'valor_nuevo' => ['email' => 'luis@laspalmas.test'],
            ]);
            ($this->registro)([
                'modulo' => 'cobros',
                'accion' => 'comprobante_enviado',
                'valor_nuevo' => ['numero_recibo' => '15', 'correos' => ['dueno@correo.test', 'inquilino@correo.test']],
            ]);
            ($this->registro)([
                'modulo' => 'transferencias',
                'accion' => 'transferencia_confirmada',
                'motivo' => 'Depósito verificado en el estado bancario',
                'valor_nuevo' => ['banco' => 'Banco Atlántida', 'numero_referencia' => 'REF-998877', 'cuenta_receptora' => '200-123456-7', 'monto' => '500.00'],
            ]);
        };

        // Lo que nunca debe aparecer en un archivo exportado
        $this->ocultos = ['0801-1990-12345', '9999-8888', 'rosa@correo.test', '0801-1985-55555', '0801-1985-66666', '3333-4444', '3333-5555', 'luis@laspalmas.test', 'dueno@correo.test', 'inquilino@correo.test', 'REF-998877', '200-123456-7', '203.0.113.77'];
    });

    test('the log is exported to PDF and Excel with the right type, name and no cache', function () {
        ($this->registro)([]);
        ($this->espia)();

        ($this->exportar)('pdf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="historial-de-modificaciones-todo_todo.pdf"')
            ->assertHeader('Cache-Control', 'no-store, private');

        ($this->exportar)('excel', ['desde' => '2026-03-01', 'hasta' => '2026-03-31'])
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertHeader('Content-Disposition', 'attachment; filename="historial-de-modificaciones-2026-03-01_2026-03-31.xlsx"')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->actingAs($this->fiscal)->get('/auditoria/exportar/csv')->assertNotFound();
    });

    test('the real PDF is generated', function () {
        ($this->sensibles)();

        $respuesta = ($this->exportar)('pdf')->assertOk();

        expect(substr((string) $respuesta->getContent(), 0, 4))->toBe('%PDF');
    });

    test('personal and bank data and the IP do not appear in the PDF or the Excel', function () {
        ($this->sensibles)();
        $espia = ($this->espia)();

        ($this->exportar)('pdf')->assertOk();
        $excel = ($this->texto)((string) ($this->exportar)('excel')->getContent());

        foreach ([$espia->html, $excel] as $archivo) {
            foreach ($this->ocultos as $valor) {
                expect($archivo)->not->toContain($valor);
            }

            // Se ve qué cambió, sin el valor, y se conserva lo que sí se audita
            expect($archivo)->toContain('Dato protegido')
                ->toContain('Identidad')
                ->toContain('Teléfono')
                ->toContain('Correo')
                ->toContain('Número de referencia')
                ->toContain('Cuenta receptora')
                ->toContain('Banco Atlántida')
                ->toContain('500.00')
                ->toContain('Rosa')
                ->toContain('Vecina')
                ->toContain('Depósito verificado en el estado bancario');
        }
    });

    test('the screen keeps showing the log as before', function () {
        ($this->sensibles)();

        $registros = $this->actingAs($this->fiscal)->get(route('auditoria.index'))->assertOk()->viewData('page')['props']['registros']['data'];

        // Los campos siguen el orden de las claves guardadas, que en PostgreSQL es el de jsonb
        $porCampo = fn (array $cambios): array => collect($cambios)->map(fn (array $cambio): array => ($this->ordenado)($cambio))->sortBy('campo')->values()->all();

        expect($porCampo($registros[4]['cambios']))->toBe($porCampo([
            ['campo' => 'Nombres', 'antes' => null, 'despues' => 'Rosa'],
            ['campo' => 'Apellidos', 'antes' => null, 'despues' => 'Vecina'],
            ['campo' => 'Identidad', 'antes' => null, 'despues' => '0801-1990-12345'],
            ['campo' => 'Teléfono', 'antes' => null, 'despues' => '9999-8888'],
            ['campo' => 'Correo', 'antes' => null, 'despues' => 'rosa@correo.test'],
            ['campo' => 'Tipo', 'antes' => null, 'despues' => 'Propietario'],
        ]))
            ->and($porCampo($registros[0]['cambios']))->toContain(($this->ordenado)(['campo' => 'Número de referencia', 'antes' => null, 'despues' => 'REF-998877']))
            ->and($registros[0]['modulo'])->toBe('transferencias');

        expect(Auditoria::query()->count())->toBe(5);
    });

    test('the Excel has the same records, order and readable names as the screen', function () {
        ($this->registro)(['accion' => 'primero', 'modulo' => 'identidad', 'motivo' => 'Alta de la cuenta', 'created_at' => '2026-03-21 04:00:00']);
        ($this->registro)(['accion' => 'pago_anulado', 'modulo' => 'tesoreria', 'valor_anterior' => ['monto' => 500], 'valor_nuevo' => ['monto' => 0], 'created_at' => '2026-03-22 15:00:00']);

        $hojas = leerExcel((string) ($this->exportar)('excel')->getContent());

        expect(array_keys($hojas))->toBe(['Historial', 'Filtros', 'Datos del reporte'])
            ->and($hojas['Historial'])->toBe([
                ['Fecha y hora', 'Usuario', 'Módulo', 'Acción', 'Referencia', 'Cambios', 'Motivo'],
                // Del más reciente al más antiguo, en hora de Honduras
                ['2026-03-22 09:00', $this->secretario->name, 'tesoreria', 'pago anulado', '', 'Monto: 500 → 0', ''],
                ['2026-03-20 22:00', $this->secretario->name, 'Cuentas y permisos', 'primero', '', '', 'Alta de la cuenta'],
            ])
            ->and($hojas['Filtros'])->toBe([
                ['Dato', 'Valor'],
                ['Desde', 'Sin fecha inicial'],
                ['Hasta', 'Sin fecha final'],
                ['Usuario', 'Todos'],
                ['Módulo', 'Todos'],
                ['Acción', 'Todas'],
            ]);
    });

    test('the export follows the same filters as the screen', function () {
        ($this->registro)(['accion' => 'a', 'modulo' => 'finanzas', 'created_at' => '2026-03-10 18:00:00']);
        ($this->registro)(['accion' => 'b', 'modulo' => 'identidad', 'created_at' => '2026-03-20 18:00:00']);
        ($this->registro)(['accion' => 'c', 'modulo' => 'finanzas', 'user_id' => $this->fiscal->id, 'created_at' => '2026-03-30 18:00:00']);
        // 20 de marzo a las 10 p. m. en Honduras son las 4 a. m. del 21 en UTC
        ($this->registro)(['accion' => 'noche', 'modulo' => 'finanzas', 'created_at' => '2026-03-21 04:00:00']);

        $acciones = fn (array $consulta): array => array_column(array_slice(leerExcel((string) ($this->exportar)('excel', $consulta)->getContent())['Historial'], 1), 3);

        // El mismo orden que la pantalla: del registro más nuevo al más antiguo
        expect($acciones(['modulo' => 'finanzas', 'desde' => '2026-03-15']))->toBe(['noche', 'c'])
            ->and($acciones(['hasta' => '2026-03-20']))->toBe(['noche', 'b', 'a'])
            // Las exportaciones anteriores del fiscal también son historial; se aíslan por módulo
            ->and($acciones(['user_id' => (string) $this->fiscal->id, 'modulo' => 'finanzas']))->toBe(['c'])
            ->and($acciones(['user_id' => (string) $this->fiscal->id, 'modulo' => 'reportes']))->toBe(['reporte exportado', 'reporte exportado', 'reporte exportado'])
            ->and($acciones(['modulo' => 'todos', 'accion' => 'b']))->toBe(['b']);

        $hojas = leerExcel((string) ($this->exportar)('excel', ['user_id' => (string) $this->fiscal->id, 'modulo' => 'identidad'])->getContent());

        expect($hojas['Filtros'][3])->toBe(['Usuario', $this->fiscal->name])
            ->and($hojas['Filtros'][4])->toBe(['Módulo', 'Cuentas y permisos']);

        // Los filtros se validan igual que en la pantalla
        ($this->exportar)('excel', ['desde' => 'no-es-fecha'])->assertSessionHasErrors('desde');
        ($this->exportar)('excel', ['modulo' => str_repeat('x', 41)])->assertSessionHasErrors('modulo');
    });

    test('the exported files carry the residential, the user and the Honduras date and time', function () {
        // 03:30 en UTC del 21 todavía es el 20 en Honduras
        Carbon::setTestNow('2026-11-21 03:30:00');
        $this->fiscal->forceFill(['name' => 'Fiscal Rivera'])->save();
        ($this->registro)([]);

        $espia = ($this->espia)();
        ($this->exportar)('pdf')->assertOk();

        expect($espia->html)->toContain('Las Palmas')
            ->toContain('Generado por Fiscal Rivera el 20 de noviembre de 2026, 21:30 (hora de Honduras)');

        $hojas = leerExcel((string) ($this->exportar)('excel')->getContent());

        expect(array_key_last($hojas))->toBe('Datos del reporte')
            ->and($hojas['Datos del reporte'])->toBe([
                ['Dato', 'Valor'],
                ['Residencial', 'Las Palmas'],
                ['Generado por', 'Fiscal Rivera'],
                ['Fecha y hora de generación', '2026-11-20 21:30 (hora de Honduras)'],
            ]);
    });

    test('each export is audited once and the file does not include its own record', function () {
        ($this->registro)(['accion' => 'a']);
        ($this->registro)(['accion' => 'b']);

        $this->actingAs($this->fiscal)->get(route('auditoria.index'))->assertOk();

        expect(Auditoria::query()->count())->toBe(2);

        $hojas = leerExcel((string) ($this->exportar)('excel', ['modulo' => 'todos'])->getContent());

        $registro = Auditoria::query()->where('accion', 'reporte_exportado')->sole();

        expect($hojas['Historial'])->toHaveCount(3)
            ->and(array_column($hojas['Historial'], 3))->not->toContain('reporte exportado')
            ->and($registro->modulo)->toBe('reportes')
            ->and($registro->user_id)->toBe($this->fiscal->id)
            ->and($registro->residencial_id)->toBe($this->residencial->id)
            ->and(($this->ordenado)($registro->valor_nuevo))->toBe(($this->ordenado)([
                'reporte' => 'historial',
                'formato' => 'excel',
                'filtros' => ['desde' => null, 'hasta' => null, 'user_id' => null, 'modulo' => null, 'accion' => null],
                'registros' => 2,
            ]));

        // La siguiente exportación ya ve la anterior, pero no a sí misma
        $hojas = leerExcel((string) ($this->exportar)('excel')->getContent());

        expect($hojas['Historial'])->toHaveCount(4)
            ->and(array_column($hojas['Historial'], 3))->toContain('reporte exportado')
            ->and(Auditoria::query()->where('accion', 'reporte_exportado')->count())->toBe(2);
    });

    test('2000 records are exported to PDF and Excel and 2001 are rejected, audited and not generated', function () {
        $registros = fn (int $cantidad): array => array_fill(0, $cantidad, [
            'residencial_id' => $this->residencial->id,
            'user_id' => $this->secretario->id,
            'modulo' => 'finanzas',
            'accion' => 'pago_anulado',
            'created_at' => '2026-03-10 18:00:00',
        ]);

        foreach (array_chunk($registros(2000), 500) as $bloque) {
            DB::table('auditoria')->insert($bloque);
        }

        // Las exportaciones quedan en el módulo de reportes y no cuentan para este filtro
        $filtro = ['modulo' => 'finanzas'];

        $espia = ($this->espia)();
        ($this->exportar)('pdf', $filtro)->assertOk();

        expect($espia->llamadas)->toBe(1)
            ->and($espia->historial['registros'])->toHaveCount(2000);

        $hojas = leerExcel((string) ($this->exportar)('excel', $filtro)->assertOk()->getContent());

        expect($hojas['Historial'])->toHaveCount(2001);

        DB::table('auditoria')->insert($registros(1));

        foreach (['pdf', 'excel'] as $formato) {
            $this->actingAs($this->fiscal)
                ->from(route('auditoria.index'))
                ->get(route('auditoria.exportar', ['formato' => $formato, ...$filtro]))
                ->assertRedirect(route('auditoria.index'))
                ->assertSessionHasErrors(['exportar' => 'Hay más de 2000 registros. Reduce el rango de fechas o agrega filtros para exportar.']);
        }

        $rechazos = Auditoria::query()->where('accion', 'reporte_exportacion_rechazada')->orderBy('id')->get();

        expect($espia->llamadas)->toBe(1)
            ->and($rechazos->pluck('valor_nuevo.formato')->all())->toBe(['pdf', 'excel'])
            ->and($rechazos->pluck('valor_nuevo.registros')->all())->toBe([2001, 2001])
            ->and(Auditoria::query()->where('accion', 'reporte_exportado')->count())->toBe(2);
    });

    test('a long change fits in one Excel cell without losing information', function () {
        // El cambio más largo que guarda el sistema: todos los permisos de un rol
        $permisos = app(PermisoService::class)->catalogo();
        ($this->registro)(['modulo' => 'identidad', 'accion' => 'permisos_actualizados', 'valor_anterior' => ['permisos' => []], 'valor_nuevo' => ['permisos' => $permisos]]);

        $hojas = leerExcel((string) ($this->exportar)('excel')->getContent());
        $cambios = (string) $hojas['Historial'][1][5];

        expect(mb_strlen($cambios))->toBeLessThan(32767);

        foreach (PermisoService::MODULOS as $definicion) {
            expect($cambios)->toContain($definicion['etiqueta']);
        }

        expect(substr_count($cambios, ', ') + 1)->toBe(count($permisos));
    });

    test('only users with the audit permission can export the log', function () {
        foreach (['pdf', 'excel'] as $formato) {
            $this->get(route('auditoria.exportar', ['formato' => $formato]))->assertRedirect(route('login'));
        }

        ($this->espia)();
        $rol = fn (string $codigo) => Rol::query()->where('codigo', $codigo)->value('id');

        foreach (['pdf', 'excel'] as $formato) {
            ($this->exportar)($formato, [], $this->secretario)->assertForbidden();
            ($this->exportar)($formato, [], $this->guardia)->assertForbidden();
            ($this->exportar)($formato, [], User::factory()->create(['residencial_id' => null, 'rol_id' => $rol(Rol::ADMIN_PLATAFORMA)]))->assertForbidden();
            ($this->exportar)($formato, [], User::factory()->create(['residencial_id' => null, 'rol_id' => $rol('fiscal')]))->assertForbidden();
        }

        expect(Auditoria::query()->count())->toBe(0);

        foreach (['fiscal', Rol::PRESIDENTE] as $codigo) {
            ($this->exportar)('pdf', [], User::factory()->create(['residencial_id' => $this->residencial->id, 'rol_id' => $rol($codigo)]))->assertOk();
        }
    });

    test('the export only includes and counts records of the residential of the user', function () {
        ($this->registro)(['accion' => 'propio']);
        ($this->registro)(['accion' => 'ajeno', 'residencial_id' => $this->otro->id]);
        ($this->registro)(['accion' => 'de_plataforma', 'residencial_id' => null]);

        $hojas = leerExcel((string) ($this->exportar)('excel')->getContent());

        expect(array_column(array_slice($hojas['Historial'], 1), 3))->toBe(['propio'])
            ->and(Auditoria::query()->where('accion', 'reporte_exportado')->sole()->valor_nuevo['registros'])->toBe(1)
            ->and(Auditoria::query()->where('accion', 'reporte_exportado')->sole()->residencial_id)->toBe($this->residencial->id);

        // El administrador técnico solo exporta lo de su residencial
        $tecnico = User::factory()->create(['residencial_id' => $this->residencial->id, 'rol_id' => Rol::query()->where('codigo', Rol::ADMIN_TECNICO)->value('id')]);
        $hojas = leerExcel((string) ($this->exportar)('excel', ['accion' => 'ajeno'], $tecnico)->assertOk()->getContent());

        expect($hojas['Historial'])->toHaveCount(1);
    });

    test('exporting only reads: no updates or deletes and a single audit insert', function () {
        ($this->sensibles)();
        $antes = Auditoria::query()->orderBy('id')->get()->toArray();
        $escrituras = [];

        DB::listen(function ($consulta) use (&$escrituras) {
            if (preg_match('/^\s*(insert|update|delete)\b/i', $consulta->sql) === 1) {
                $escrituras[] = strtolower($consulta->sql);
            }
        });

        ($this->exportar)('excel')->assertOk();

        expect($escrituras)->toHaveCount(1)
            ->and($escrituras[0])->toStartWith('insert into "auditoria"')
            ->and(array_slice(Auditoria::query()->orderBy('id')->get()->toArray(), 0, 5))->toBe($antes);
    });
});
