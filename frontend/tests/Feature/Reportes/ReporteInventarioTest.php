<?php

use Database\Seeders\RolesSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Patronato\Backend\Contratos\GeneradorPdf;
use Patronato\Backend\Reportes\ReporteInventario;
use Patronato\Persistencia\Models\Auditoria;
use Patronato\Persistencia\Models\Residencial;
use Patronato\Persistencia\Models\Residente;
use Patronato\Persistencia\Models\Rol;
use Patronato\Persistencia\Models\User;
use Patronato\Persistencia\Models\Vivienda;

beforeEach(function () {
    // 15:00 en UTC son las 09:00 del 20 de noviembre en Honduras
    Carbon::setTestNow('2026-11-20 15:00:00');

    $this->seed(RolesSeeder::class);

    $this->residencial = Residencial::query()->create(['nombre' => 'Las Palmas']);
    $this->otro = Residencial::query()->create(['nombre' => 'Otro residencial']);

    $this->rol = fn (string $codigo): int => (int) Rol::query()->where('codigo', $codigo)->value('id');

    $this->usuario = fn (string $rol, ?Residencial $residencial = null, array $datos = []): User => User::factory()->create([
        'residencial_id' => ($residencial ?? $this->residencial)->id,
        'rol_id' => ($this->rol)($rol),
        ...$datos,
    ]);

    $this->secretario = ($this->usuario)(Rol::SECRETARIO, null, ['name' => 'Sara Secretaria']);

    $this->vivienda = fn (string $codigo, ?Residencial $residencial = null): Vivienda => Vivienda::query()->create([
        'residencial_id' => ($residencial ?? $this->residencial)->id,
        'codigo' => $codigo,
        'tipo_vivienda_id' => tipoVivienda(($residencial ?? $this->residencial)->id),
        'estado_ocupacion' => 'ocupada',
        'activa' => true,
    ]);

    $this->a01 = ($this->vivienda)('A-01');
    $this->b02 = ($this->vivienda)('B-02');
    $this->c03 = ($this->vivienda)('C-03');

    $this->vehiculo = fn (Vivienda $vivienda, array $datos): int => DB::table('vehiculos')->insertGetId([
        'residencial_id' => $vivienda->residencial_id,
        'vivienda_id' => $vivienda->id,
        'tipo' => 'carro',
        'activo' => true,
        'created_at' => now(),
        'updated_at' => now(),
        ...$datos,
    ]);

    $this->sticker = fn (int $vehiculoId, string $numero, string $estado, string $emision, ?string $motivo = null, ?Residencial $residencial = null): int => DB::table('stickers')->insertGetId([
        'residencial_id' => ($residencial ?? $this->residencial)->id,
        'vehiculo_id' => $vehiculoId,
        'numero' => $numero,
        'estado' => $estado,
        'fecha_emision' => $emision,
        'motivo' => $motivo,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->residente = function (string $nombres, string $apellidos, array $viviendas = [], array $terminadas = [], bool $activo = true, ?Residencial $residencial = null): Residente {
        $residencial ??= $this->residencial;

        $residente = Residente::query()->create([
            'residencial_id' => $residencial->id,
            'nombres' => $nombres,
            'apellidos' => $apellidos,
            'identidad' => '0801-1990-'.random_int(10000, 99999),
            'telefono' => '9876-5432',
            'correo' => strtolower($nombres).'@correo-privado.hn',
            'foto_path' => 'fotos/foto-privada.jpg',
            'activo' => $activo,
        ]);

        foreach ([...array_map(fn (Vivienda $v): array => [$v, null], $viviendas), ...array_map(fn (Vivienda $v): array => [$v, '2025-12-31'], $terminadas)] as [$vivienda, $fin]) {
            DB::table('vivienda_residentes')->insert([
                'residencial_id' => $residencial->id,
                'vivienda_id' => $vivienda->id,
                'residente_id' => $residente->id,
                'tipo' => 'propietario',
                'fecha_inicio' => '2024-01-01',
                'fecha_fin' => $fin,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $residente;
    };

    $this->carnet = fn (Residente $residente, string $numero, string $estado, string $emision, ?string $vigenteHasta, ?string $motivo = null): int => DB::table('carnets')->insertGetId([
        'residencial_id' => $residente->residencial_id,
        'residente_id' => $residente->id,
        'numero' => $numero,
        'estado' => $estado,
        'fecha_emision' => $emision,
        'vigente_hasta' => $vigenteHasta,
        'motivo' => $motivo,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Stickers: uno en cada estado
    $corolla = ($this->vehiculo)($this->a01, ['placa' => 'HAA1234', 'marca' => 'Toyota', 'modelo' => 'Corolla', 'color' => 'Gris']);
    $this->moto = ($this->vehiculo)($this->b02, [
        'tipo' => 'moto',
        'marca' => 'Honda',
        'comprobante_tipo' => 'permiso_provisional',
        'comprobante_numero' => 'PP-77',
        'comprobante_vence' => '2026-12-31',
        'comprobante_path' => 'comprobantes/comprobante-privado.pdf',
    ]);
    $vendido = ($this->vehiculo)($this->a01, ['placa' => 'HBB5678', 'marca' => 'Nissan', 'activo' => false]);

    ($this->sticker)($corolla, 'S-001', 'activo', '2026-11-01');
    ($this->sticker)($corolla, 'S-000', 'reemplazado', '2026-01-05', 'Se despegó');
    ($this->sticker)($this->moto, 'S-002', 'suspendido', '2026-10-10', 'Pago pendiente');
    ($this->sticker)($vendido, 'S-003', 'dado_de_baja', '2026-03-01', 'Vehículo vendido');
    ($this->sticker)($vendido, 'S-004', 'vencido', '2026-02-01', 'Venció');
    $this->corolla = $corolla;

    // Carnets: uno en cada estado; la vigencia del activo terminó ayer y la tarea diaria todavía no lo vence
    $this->ana = ($this->residente)('Ana', 'Pérez', [$this->a01, $this->c03], [$this->b02]);
    $this->luis = ($this->residente)('Luis', 'Mejía', [$this->b02]);
    $this->marta = ($this->residente)('Marta', 'Rivas', [], [$this->a01], false);

    ($this->carnet)($this->ana, 'C-0001', 'activo', '2025-11-20', '2026-11-19');
    ($this->carnet)($this->ana, 'C-0000', 'reemplazado', '2024-07-01', '2026-06-30', 'Renovación');
    ($this->carnet)($this->luis, 'C-0002', 'suspendido', '2026-01-15', '2027-01-01', 'Mora');
    ($this->carnet)($this->marta, 'C-0003', 'dado_de_baja', '2025-03-01', null, 'Se mudó');
    ($this->carnet)($this->marta, 'C-0004', 'vencido', '2025-05-02', '2026-05-01', 'Terminó su vigencia el 2026-05-01.');

    $this->ver = fn (array $consulta = [], ?User $usuario = null) => $this->actingAs($usuario ?? $this->secretario)
        ->get(route('reportes.inventario.index', $consulta));

    $this->exportar = fn (string $formato, array $consulta = [], ?User $usuario = null) => $this->actingAs($usuario ?? $this->secretario)
        ->get(route('reportes.inventario.exportar', ['formato' => $formato, ...$consulta]));

    $this->props = fn ($respuesta): array => $respuesta->viewData('page')['props'];

    // Rol sin permisos predeterminados al que se le dan solo los indicados
    $this->conPermisos = function (array $permisos): User {
        $usuario = ($this->usuario)('vocal');

        foreach ($permisos as [$modulo, $accion]) {
            DB::table('rol_permisos')->insert(['residencial_id' => $this->residencial->id, 'rol_id' => $usuario->rol_id, 'modulo' => $modulo, 'accion' => $accion]);
        }

        return $usuario;
    };

    // PostgreSQL guarda la auditoría en jsonb, que reordena las claves; los valores y sus tipos no cambian
    $ordenar = function (array $valor) use (&$ordenar): array {
        // Las listas conservan su orden; solo se ordenan las claves de texto
        if (! array_is_list($valor)) {
            ksort($valor, SORT_STRING);
        }

        return array_map(fn (mixed $dato): mixed => is_array($dato) ? $ordenar($dato) : $dato, $valor);
    };
    $this->ordenado = $ordenar;

    // Guarda lo que recibe la plantilla en lugar de dibujar el PDF
    $this->espia = function (): object {
        $espia = new class implements GeneradorPdf
        {
            public ?ReporteInventario $reporte = null;

            public string $html = '';

            public int $llamadas = 0;

            public function generar(string $vista, array $datos): string
            {
                $this->llamadas++;
                $this->reporte = $datos['reporte'];
                $this->html = view($vista, $datos)->render();

                return '%PDF-simulado';
            }
        };

        $this->app->instance(GeneradorPdf::class, $espia);

        return $espia;
    };

    // Stickers reemplazados en bloque, para no chocar con el número único de los activos
    $this->muchosStickers = fn (int $cantidad): bool => collect(range(1, $cantidad))->chunk(500)->every(fn ($bloque) => DB::table('stickers')->insert($bloque->map(fn (int $i): array => [
        'residencial_id' => $this->residencial->id,
        'vehiculo_id' => $this->corolla,
        'numero' => "R-{$i}",
        'estado' => 'reemplazado',
        'fecha_emision' => '2020-01-01',
        'motivo' => 'Prueba',
        'created_at' => now(),
        'updated_at' => now(),
    ])->all()));

    $this->muchosCarnets = fn (int $cantidad, string $prefijo = 'M'): bool => collect(range(1, $cantidad))->chunk(500)->every(fn ($bloque) => DB::table('carnets')->insert($bloque->map(fn (int $i): array => [
        'residencial_id' => $this->residencial->id,
        'residente_id' => $this->luis->id,
        'numero' => "{$prefijo}-{$i}",
        'estado' => 'reemplazado',
        'fecha_emision' => '2020-01-01',
        'vigente_hasta' => '2021-01-01',
        'motivo' => 'Prueba',
        'created_at' => now(),
        'updated_at' => now(),
    ])->all()));

    $this->todosLosEstados = fn (int $cada = 1): array => [
        'estados' => [
            ['estado' => 'activo', 'cantidad' => $cada],
            ['estado' => 'suspendido', 'cantidad' => $cada],
            ['estado' => 'vencido', 'cantidad' => $cada],
            ['estado' => 'reemplazado', 'cantidad' => $cada],
            ['estado' => 'dado_de_baja', 'cantidad' => $cada],
        ],
        'total' => 5 * $cada,
    ];
});

test('without filters the screen shows the whole inventory with the five stored states of both sections', function () {
    ($this->ver)()
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('reportes/inventario')
            ->where('filtros', ['estado' => null, 'vivienda' => null, 'desde' => null, 'hasta' => null, 'seccion' => 'stickers'])
            ->where('secciones', ['stickers', 'carnets'])
            ->where('totales.stickers', ($this->todosLosEstados)())
            ->where('totales.carnets', ($this->todosLosEstados)())
            ->where('registros.total', 5));
});

test('the stickers show their vehicle, housing unit and plate or receipt, newest first', function () {
    $filas = ($this->props)(($this->ver)())['registros']['data'];

    expect(array_column($filas, 'numero'))->toBe(['S-001', 'S-002', 'S-003', 'S-004', 'S-000'])
        ->and(array_column($filas, 'estado'))->toBe(['activo', 'suspendido', 'dado_de_baja', 'vencido', 'reemplazado'])
        ->and($filas[0])->toBe([
            'id' => $filas[0]['id'],
            'numero' => 'S-001',
            'estado' => 'activo',
            'estado_texto' => 'Activo',
            'fecha_emision' => '2026-11-01',
            'motivo' => null,
            'vivienda' => 'A-01',
            'vehiculo_tipo' => 'carro',
            'vehiculo_tipo_texto' => 'Carro',
            'marca' => 'Toyota',
            'modelo' => 'Corolla',
            'color' => 'Gris',
            'identificacion' => 'HAA1234',
            'vehiculo_activo' => true,
        ])
        ->and($filas[1])->toMatchArray(['vivienda' => 'B-02', 'vehiculo_tipo_texto' => 'Moto', 'identificacion' => 'Comprobante N.º PP-77', 'motivo' => 'Pago pendiente', 'estado_texto' => 'Suspendido'])
        ->and($filas[2])->toMatchArray(['vehiculo_activo' => false, 'estado_texto' => 'Dado de baja']);
});

test('the carnets keep their stored state, show the current housing units and flag an ended validity without changing anything', function () {
    $antes = DB::table('carnets')->orderBy('id')->get()->toArray();
    $filas = ($this->props)(($this->ver)(['seccion' => 'carnets']))['registros']['data'];

    expect(array_column($filas, 'numero'))->toBe(['C-0002', 'C-0001', 'C-0004', 'C-0003', 'C-0000'])
        ->and($filas[1])->toBe([
            'id' => $filas[1]['id'],
            'numero' => 'C-0001',
            // La vigencia terminó ayer pero sigue activo hasta que corra la tarea diaria
            'estado' => 'activo',
            'estado_texto' => 'Activo',
            'fecha_emision' => '2025-11-20',
            'vigente_hasta' => '2026-11-19',
            'vigencia_terminada' => true,
            'motivo' => null,
            'residente' => 'Ana Pérez',
            'viviendas' => ['A-01', 'C-03'],
            'residente_activo' => true,
        ])
        ->and(array_column($filas, 'vigencia_terminada'))->toBe([false, true, true, false, true])
        ->and($filas[0]['viviendas'])->toBe(['B-02'])
        ->and($filas[2]['viviendas'])->toBe([])
        ->and($filas[2]['residente_activo'])->toBeFalse()
        ->and(DB::table('carnets')->orderBy('id')->get()->toArray())->toEqual($antes)
        ->and(Auditoria::query()->where('accion', 'carnet_vencido')->count())->toBe(0);
});

test('the ended validity follows the date in Honduras', function () {
    $activo = fn (): bool => collect(($this->props)(($this->ver)(['seccion' => 'carnets']))['registros']['data'])->firstWhere('numero', 'C-0001')['vigencia_terminada'];

    // 05:59 en UTC del 20 todavía es el 19 en Honduras: el último día de vigencia
    Carbon::setTestNow('2026-11-20 05:59:00');
    expect($activo())->toBeFalse();

    // A las 06:00 en UTC ya es el 20 en Honduras
    Carbon::setTestNow('2026-11-20 06:00:00');
    expect($activo())->toBeTrue();
});

test('the housing unit filter uses the vehicle unit for stickers and only the current units of the resident for carnets', function () {
    $numeros = fn (array $consulta): array => array_column(($this->props)(($this->ver)($consulta))['registros']['data'], 'numero');

    expect($numeros(['vivienda' => $this->a01->id]))->toBe(['S-001', 'S-003', 'S-004', 'S-000'])
        // Marta tuvo A-01 y Ana tuvo B-02, pero esos vínculos terminaron
        ->and($numeros(['vivienda' => $this->a01->id, 'seccion' => 'carnets']))->toBe(['C-0001', 'C-0000'])
        ->and($numeros(['vivienda' => $this->b02->id]))->toBe(['S-002'])
        ->and($numeros(['vivienda' => $this->b02->id, 'seccion' => 'carnets']))->toBe(['C-0002'])
        ->and($numeros(['vivienda' => $this->c03->id]))->toBe([])
        ->and($numeros(['vivienda' => $this->c03->id, 'seccion' => 'carnets']))->toBe(['C-0001', 'C-0000']);

    ($this->ver)(['vivienda' => $this->a01->id])->assertInertia(fn (AssertableInertia $page) => $page
        ->where('totales.stickers.total', 4)
        ->where('totales.carnets.total', 2));
});

test('the state and issue date filters apply only when given', function () {
    $numeros = fn (array $consulta): array => array_column(($this->props)(($this->ver)($consulta))['registros']['data'], 'numero');

    expect($numeros(['estado' => 'suspendido']))->toBe(['S-002'])
        ->and($numeros(['estado' => 'vencido', 'seccion' => 'carnets']))->toBe(['C-0004'])
        ->and($numeros(['desde' => '2026-01-01', 'seccion' => 'carnets']))->toBe(['C-0002'])
        ->and($numeros(['hasta' => '2025-12-31', 'seccion' => 'carnets']))->toBe(['C-0001', 'C-0004', 'C-0003', 'C-0000'])
        ->and($numeros(['hasta' => '2025-12-31']))->toBe([])
        ->and($numeros(['desde' => '2026-02-01', 'hasta' => '2026-10-10']))->toBe(['S-002', 'S-003', 'S-004'])
        ->and($numeros(['desde' => '2026-02-01', 'hasta' => '2026-02-01']))->toBe(['S-004']);
});

test('invalid filters are rejected', function (array $filtros, string $campo, string $mensaje) {
    ($this->ver)($filtros)->assertSessionHasErrors([$campo => $mensaje]);
    ($this->exportar)('excel', $filtros)->assertSessionHasErrors([$campo => $mensaje]);
})->with([
    'unknown state' => [['estado' => 'perdido'], 'estado', 'Elige un estado de la lista.'],
    'text housing unit' => [['vivienda' => 'A-01'], 'vivienda', 'Elige una vivienda del residencial.'],
    'bad date' => [['desde' => '01/11/2026'], 'desde', 'La fecha inicial no es válida.'],
    'bad end date' => [['hasta' => '2026-13-01'], 'hasta', 'La fecha final no es válida.'],
    'end before start' => [['desde' => '2026-11-10', 'hasta' => '2026-11-01'], 'hasta', 'La fecha final no puede ser anterior a la inicial.'],
    'unknown section' => [['seccion' => 'todas'], 'seccion', 'Elige una sección de la lista.'],
]);

test('a housing unit of another residential cannot be used as filter', function () {
    $ajena = ($this->vivienda)('Z-01', $this->otro);

    ($this->ver)(['vivienda' => $ajena->id])->assertSessionHasErrors(['vivienda' => 'Elige una vivienda del residencial.']);
    ($this->exportar)('pdf', ['vivienda' => $ajena->id])->assertSessionHasErrors(['vivienda' => 'Elige una vivienda del residencial.']);
});

test('with only vehiculos.ver the stickers are shown and exported and the carnets are never queried', function () {
    $usuario = ($this->conPermisos)([['vehiculos', 'ver']]);
    $consultas = [];

    DB::listen(function ($consulta) use (&$consultas) {
        $consultas[] = $consulta->sql;
    });

    ($this->ver)([], $usuario)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('secciones', ['stickers'])
        ->where('totales', ['stickers' => ($this->todosLosEstados)()])
        ->where('filtros.seccion', 'stickers'));

    $hojas = leerExcel((string) ($this->exportar)('excel', [], $usuario)->assertOk()->getContent());

    expect(array_keys($hojas))->toBe(['Stickers', 'Resumen', 'Filtros', 'Datos del reporte'])
        ->and(implode(' ', $consultas))->not->toContain('"carnets"')->not->toContain('vivienda_residentes')
        ->and(($this->ordenado)(Auditoria::query()->sole()->valor_nuevo))->toBe(($this->ordenado)([
            'reporte' => 'inventario',
            'formato' => 'excel',
            'filtros' => ['estado' => null, 'vivienda_id' => null, 'desde' => null, 'hasta' => null, 'secciones' => 'stickers'],
            'registros' => 5,
        ]));

    // Pedir la sección sin permiso se rechaza
    ($this->ver)(['seccion' => 'carnets'], $usuario)->assertForbidden();
    ($this->exportar)('pdf', ['seccion' => 'carnets'], $usuario)->assertForbidden();
});

test('with only carnets.ver the carnets are shown and exported and the stickers are never queried', function () {
    $usuario = ($this->conPermisos)([['carnets', 'ver']]);
    $consultas = [];

    DB::listen(function ($consulta) use (&$consultas) {
        $consultas[] = $consulta->sql;
    });

    ($this->ver)([], $usuario)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('secciones', ['carnets'])
        ->where('totales', ['carnets' => ($this->todosLosEstados)()])
        ->where('filtros.seccion', 'carnets')
        ->where('registros.total', 5));

    $espia = ($this->espia)();
    ($this->exportar)('pdf', [], $usuario)->assertOk();

    expect($espia->reporte->stickers)->toBeNull()
        ->and($espia->reporte->carnets)->toHaveCount(5)
        ->and($espia->html)->not->toContain('<h2>Stickers</h2>')->toContain('<h2>Carnets</h2>')
        ->and(implode(' ', $consultas))->not->toContain('"stickers"')->not->toContain('"vehiculos"')
        ->and(Auditoria::query()->sole()->valor_nuevo['filtros']['secciones'])->toBe('carnets');

    ($this->ver)(['seccion' => 'stickers'], $usuario)->assertForbidden();
});

test('the president, the secretary, the guard and the technical admin see and export both sections', function () {
    ($this->espia)();

    foreach ([($this->usuario)(Rol::PRESIDENTE), $this->secretario, ($this->usuario)(Rol::GUARDIA), ($this->usuario)(Rol::ADMIN_TECNICO)] as $usuario) {
        ($this->ver)([], $usuario)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('secciones', ['stickers', 'carnets']));
        ($this->ver)(['seccion' => 'carnets'], $usuario)->assertOk();
        ($this->exportar)('pdf', [], $usuario)->assertOk();
        ($this->exportar)('excel', [], $usuario)->assertOk();
    }
});

test('reportes.ver is neither required nor enough, and the other roles, accounts without a residential and guests cannot use it', function () {
    foreach (['pdf', 'excel'] as $formato) {
        $this->get(route('reportes.inventario.exportar', ['formato' => $formato]))->assertRedirect(route('login'));
    }

    $this->get(route('reportes.inventario.index'))->assertRedirect(route('login'));

    // El tesorero y el fiscal ven reportes, pero no vehículos ni carnets
    foreach (['tesorero', 'fiscal', 'vocal', 'cobrador', Rol::RESIDENTE] as $rol) {
        $usuario = ($this->usuario)($rol);

        ($this->ver)([], $usuario)->assertForbidden();
        ($this->exportar)('pdf', [], $usuario)->assertForbidden();
    }

    $plataforma = User::factory()->create(['residencial_id' => null, 'rol_id' => ($this->rol)(Rol::ADMIN_PLATAFORMA)]);
    $sinResidencial = User::factory()->create(['residencial_id' => null, 'rol_id' => ($this->rol)(Rol::GUARDIA)]);

    foreach ([$plataforma, $sinResidencial] as $usuario) {
        ($this->ver)([], $usuario)->assertForbidden();
        ($this->exportar)('excel', [], $usuario)->assertForbidden();
    }

    expect(Auditoria::query()->count())->toBe(0);
});

test('no personal data of the residents nor the vehicle receipt file is read or shown', function () {
    $consultas = [];

    DB::listen(function ($consulta) use (&$consultas) {
        $consultas[] = $consulta->sql;
    });

    $pantallas = json_encode([($this->props)(($this->ver)()), ($this->props)(($this->ver)(['seccion' => 'carnets']))], JSON_UNESCAPED_UNICODE);
    $espia = ($this->espia)();
    ($this->exportar)('pdf')->assertOk();
    $excel = json_encode(leerExcel((string) ($this->exportar)('excel')->getContent()), JSON_UNESCAPED_UNICODE);

    foreach ([$pantallas, $espia->html, $excel] as $contenido) {
        expect($contenido)->not->toContain('0801-1990-')
            ->not->toContain('9876-5432')
            ->not->toContain('correo-privado')
            ->not->toContain('foto-privada')
            ->not->toContain('comprobante-privado')
            ->toContain('Ana Pérez')
            ->toContain('PP-77');
    }

    expect(implode(' ', $consultas))->not->toContain('identidad')
        ->not->toContain('telefono')
        ->not->toContain('correo')
        ->not->toContain('foto_path')
        ->not->toContain('comprobante_path');
});

test('each tab pages 50 records at a time while the totals count every result and the screen audits nothing', function () {
    ($this->muchosStickers)(60);
    ($this->muchosCarnets)(60);

    $primera = ($this->props)(($this->ver)());

    expect($primera['registros']['data'])->toHaveCount(50)
        ->and($primera['registros']['total'])->toBe(65)
        ->and($primera['totales']['stickers']['total'])->toBe(65)
        ->and($primera['totales']['stickers']['estados'][3])->toBe(['estado' => 'reemplazado', 'cantidad' => 61]);

    $segunda = ($this->props)($this->get($primera['registros']['next_page_url']));

    expect($segunda['registros']['data'])->toHaveCount(15)
        ->and($segunda['totales']['carnets']['total'])->toBe(65);

    $carnets = ($this->props)(($this->ver)(['seccion' => 'carnets']));
    $ultima = ($this->props)($this->get($carnets['registros']['next_page_url']));

    // La página de carnets conserva los filtros y carga las viviendas de sus residentes
    expect($carnets['registros']['data'])->toHaveCount(50)
        ->and($carnets['registros']['next_page_url'])->toContain('seccion=carnets')
        ->and($ultima['registros']['data'])->toHaveCount(15)
        ->and(collect($carnets['registros']['data'])->firstWhere('numero', 'C-0000')['viviendas'])->toBe(['A-01', 'C-03'])
        // Los del bloque son de Luis, los más antiguos, y quedan en la última página
        ->and(array_unique(array_column(array_column($ultima['registros']['data'], 'viviendas'), 0)))->toBe(['B-02'])
        ->and(Auditoria::query()->count())->toBe(0);
});

test('the inventory is exported to PDF and Excel with the right type, name and no cache', function () {
    ($this->espia)();

    ($this->exportar)('pdf')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename="inventario-2026-11-20.pdf"')
        ->assertHeader('Cache-Control', 'no-store, private');

    ($this->exportar)('excel')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
        ->assertHeader('Content-Disposition', 'attachment; filename="inventario-2026-11-20.xlsx"')
        ->assertHeader('Cache-Control', 'no-store, private');

    $this->actingAs($this->secretario)->get('/reportes/inventario/exportar/csv')->assertNotFound();
});

test('the real PDF is generated', function () {
    $respuesta = ($this->exportar)('pdf')->assertOk();

    expect(substr((string) $respuesta->getContent(), 0, 4))->toBe('%PDF');
});

test('both files have the same records and totals as the screen', function () {
    $stickers = ($this->props)(($this->ver)());
    $carnets = ($this->props)(($this->ver)(['seccion' => 'carnets']));
    $espia = ($this->espia)();

    ($this->exportar)('pdf')->assertOk();

    expect($espia->reporte->totales)->toBe($stickers['totales'])
        ->and($espia->reporte->stickers)->toBe($stickers['registros']['data'])
        ->and($espia->reporte->carnets)->toBe($carnets['registros']['data'])
        ->and($espia->html)->toContain('Toyota Corolla Gris')->toContain('Comprobante N.º PP-77')->toContain('A-01, C-03')->toContain('Dado de baja');

    $hojas = leerExcel((string) ($this->exportar)('excel', ['estado' => 'activo', 'vivienda' => $this->a01->id, 'hasta' => '2026-11-20'])->getContent());

    // toEqual: las celdas vacías se leen como ''
    expect(array_keys($hojas))->toBe(['Stickers', 'Carnets', 'Resumen', 'Filtros', 'Datos del reporte'])
        ->and($hojas['Stickers'])->toEqual([
            ['Número', 'Estado', 'Fecha de emisión', 'Vivienda', 'Tipo de vehículo', 'Marca', 'Modelo', 'Color', 'Placa o comprobante', 'Vehículo activo', 'Motivo'],
            ['S-001', 'Activo', '2026-11-01', 'A-01', 'Carro', 'Toyota', 'Corolla', 'Gris', 'HAA1234', 'Sí', ''],
        ])
        ->and($hojas['Carnets'])->toEqual([
            ['Número', 'Estado', 'Fecha de emisión', 'Vigente hasta', 'Vigencia terminada', 'Residente', 'Viviendas', 'Residente activo', 'Motivo'],
            ['C-0001', 'Activo', '2025-11-20', '2026-11-19', 'Sí', 'Ana Pérez', 'A-01, C-03', 'Sí', ''],
        ])
        ->and($hojas['Resumen'])->toEqual([
            ['Sección', 'Estado', 'Cantidad'],
            ['Stickers', 'Activo', 1], ['Stickers', 'Suspendido', 0], ['Stickers', 'Vencido', 0], ['Stickers', 'Reemplazado', 0], ['Stickers', 'Dado de baja', 0], ['Stickers', 'Total', 1],
            ['Carnets', 'Activo', 1], ['Carnets', 'Suspendido', 0], ['Carnets', 'Vencido', 0], ['Carnets', 'Reemplazado', 0], ['Carnets', 'Dado de baja', 0], ['Carnets', 'Total', 1],
        ])
        ->and($hojas['Filtros'])->toBe([
            ['Dato', 'Valor'],
            ['Estado', 'Activo'],
            ['Vivienda', 'A-01'],
            ['Emitidos desde', 'Sin límite'],
            ['Emitidos hasta', '2026-11-20'],
            ['Secciones', 'Stickers, Carnets'],
        ]);

    $hojas = leerExcel((string) ($this->exportar)('excel', ['seccion' => 'carnets'])->getContent());

    // La pestaña de la pantalla no recorta el archivo: lleva las dos secciones
    expect($hojas['Stickers'])->toHaveCount(6)
        ->and($hojas['Carnets'])->toHaveCount(6)
        ->and(array_column(array_slice($hojas['Carnets'], 1), 6))->toBe(['B-02', 'A-01, C-03', '—', '—', 'A-01, C-03']);
});

test('the exported files carry the residential, the user and the Honduras date and time', function () {
    // 05:59 en UTC del 21 todavía es el 20 en Honduras
    Carbon::setTestNow('2026-11-21 05:59:00');

    $espia = ($this->espia)();
    ($this->exportar)('pdf')->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="inventario-2026-11-20.pdf"');

    expect($espia->html)->toContain('Las Palmas')
        ->toContain('Generado por Sara Secretaria el 20 de noviembre de 2026, 23:59 (hora de Honduras)');

    $hojas = leerExcel((string) ($this->exportar)('excel')->getContent());

    expect(array_key_last($hojas))->toBe('Datos del reporte')
        ->and($hojas['Datos del reporte'])->toBe([
            ['Dato', 'Valor'],
            ['Residencial', 'Las Palmas'],
            ['Generado por', 'Sara Secretaria'],
            ['Fecha y hora de generación', '2026-11-20 23:59 (hora de Honduras)'],
        ]);
});

test('each accepted export leaves one audit record with the filters and sections and the screen leaves none', function () {
    ($this->ver)()->assertOk();
    ($this->ver)(['seccion' => 'carnets'])->assertOk();

    expect(Auditoria::query()->count())->toBe(0);

    ($this->exportar)('excel', ['estado' => 'activo', 'vivienda' => $this->a01->id, 'desde' => '2025-01-01', 'seccion' => 'carnets'])->assertOk();

    $registro = Auditoria::query()->sole();

    expect($registro->modulo)->toBe('reportes')
        ->and($registro->accion)->toBe('reporte_exportado')
        ->and($registro->user_id)->toBe($this->secretario->id)
        ->and($registro->residencial_id)->toBe($this->residencial->id)
        ->and(($this->ordenado)($registro->valor_nuevo))->toBe(($this->ordenado)([
            'reporte' => 'inventario',
            'formato' => 'excel',
            'filtros' => ['estado' => 'activo', 'vivienda_id' => $this->a01->id, 'desde' => '2025-01-01', 'hasta' => null, 'secciones' => 'stickers,carnets'],
            'registros' => 2,
        ]));
});

test('exporting the PDF alone leaves exactly one audit record', function () {
    ($this->espia)();

    ($this->exportar)('pdf', [], ($this->usuario)(Rol::GUARDIA))->assertOk();

    $registro = Auditoria::query()->sole();

    expect($registro->accion)->toBe('reporte_exportado')
        ->and(($this->ordenado)($registro->valor_nuevo))->toBe(($this->ordenado)([
            'reporte' => 'inventario',
            'formato' => 'pdf',
            'filtros' => ['estado' => null, 'vivienda_id' => null, 'desde' => null, 'hasta' => null, 'secciones' => 'stickers,carnets'],
            'registros' => 10,
        ]));
});

test('the limit counts both sections together: 2000 are exported, 2001 are rejected whole and the screen still shows them all', function () {
    // 5 + 995 stickers y 5 + 995 carnets
    ($this->muchosStickers)(995);
    ($this->muchosCarnets)(995);

    $espia = ($this->espia)();
    ($this->exportar)('pdf')->assertOk();

    expect($espia->llamadas)->toBe(1)
        ->and($espia->reporte->stickers)->toHaveCount(1000)
        ->and($espia->reporte->carnets)->toHaveCount(1000);

    $hojas = leerExcel((string) ($this->exportar)('excel')->assertOk()->getContent());

    expect($hojas['Stickers'])->toHaveCount(1001)
        ->and($hojas['Carnets'])->toHaveCount(1001);

    ($this->muchosCarnets)(1, 'X');

    foreach (['pdf', 'excel'] as $formato) {
        $this->actingAs($this->secretario)
            ->from(route('reportes.inventario.index'))
            ->get(route('reportes.inventario.exportar', ['formato' => $formato]))
            ->assertRedirect(route('reportes.inventario.index'))
            ->assertSessionHasErrors(['exportar' => 'Hay más de 2000 registros. Reduce el rango de fechas o agrega filtros para exportar.']);
    }

    $rechazos = Auditoria::query()->where('accion', 'reporte_exportacion_rechazada')->orderBy('id')->get();

    expect($espia->llamadas)->toBe(1)
        ->and($rechazos->pluck('valor_nuevo.formato')->all())->toBe(['pdf', 'excel'])
        ->and($rechazos->pluck('valor_nuevo.registros')->all())->toBe([2001, 2001])
        ->and(Auditoria::query()->where('accion', 'reporte_exportado')->count())->toBe(2);

    // La pantalla no tiene límite
    $pantalla = ($this->props)(($this->ver)());

    expect($pantalla['totales']['stickers']['total'] + $pantalla['totales']['carnets']['total'])->toBe(2001);

    // Quien solo ve stickers exporta sus 1000: los carnets no cuentan porque no van en su archivo
    $soloStickers = ($this->conPermisos)([['vehiculos', 'ver']]);
    ($this->exportar)('pdf', [], $soloStickers)->assertOk();

    expect(Auditoria::query()->where('accion', 'reporte_exportado')->latest('id')->first()->valor_nuevo['registros'])->toBe(1000);
});

test('the technical admin only sees the inventory of their residential', function () {
    $ajena = ($this->vivienda)('Z-01', $this->otro);
    ($this->sticker)(($this->vehiculo)($ajena, ['placa' => 'ZZZ9999']), 'S-AJENO', 'activo', '2026-11-02', null, $this->otro);
    ($this->carnet)(($this->residente)('Pedro', 'Ajeno', [$ajena], [], true, $this->otro), 'C-AJENO', 'activo', '2026-11-02', null);

    $tecnico = ($this->usuario)(Rol::ADMIN_TECNICO);

    ($this->ver)([], $tecnico)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('totales.stickers.total', 5)
        ->where('totales.carnets.total', 5));

    $hojas = json_encode(leerExcel((string) ($this->exportar)('excel', [], $tecnico)->assertOk()->getContent()), JSON_UNESCAPED_UNICODE);

    expect($hojas)->not->toContain('AJENO')->not->toContain('ZZZ9999')->not->toContain('Pedro');
});

test('the report only includes, lists and counts the inventory of the residential of the user', function () {
    $ajena = ($this->vivienda)('Z-01', $this->otro);
    ($this->sticker)(($this->vehiculo)($ajena, ['placa' => 'ZZZ9999']), 'S-AJENO', 'activo', '2026-11-02', null, $this->otro);
    ($this->carnet)(($this->residente)('Pedro', 'Ajeno', [$ajena], [], true, $this->otro), 'C-AJENO', 'activo', '2026-11-02', null);

    ($this->ver)()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('totales.stickers', ($this->todosLosEstados)())
        ->where('totales.carnets', ($this->todosLosEstados)())
        ->where('opciones.viviendas', [
            ['id' => $this->a01->id, 'codigo' => 'A-01'],
            ['id' => $this->b02->id, 'codigo' => 'B-02'],
            ['id' => $this->c03->id, 'codigo' => 'C-03'],
        ]));

    $hojas = json_encode(leerExcel((string) ($this->exportar)('excel')->getContent()), JSON_UNESCAPED_UNICODE);

    expect($hojas)->not->toContain('AJENO')->not->toContain('Pedro')
        ->and(Auditoria::query()->sole()->valor_nuevo['registros'])->toBe(10)
        ->and(Auditoria::query()->sole()->residencial_id)->toBe($this->residencial->id);

    // El secretario del otro residencial solo ve lo suyo
    ($this->ver)(['seccion' => 'carnets'], ($this->usuario)(Rol::SECRETARIO, $this->otro))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('totales.stickers.total', 1)
            ->where('totales.carnets.total', 1)
            ->where('registros.data.0.numero', 'C-AJENO')
            ->where('registros.data.0.viviendas', ['Z-01']));
});

test('the screen and the exports only read: no updates or deletes and a single audit insert', function () {
    $tablas = fn (): array => array_map(fn (string $tabla): array => DB::table($tabla)->orderBy('id')->get()->toArray(), ['stickers', 'carnets', 'vehiculos', 'residentes', 'vivienda_residentes']);
    $antes = $tablas();
    $escrituras = [];

    DB::listen(function ($consulta) use (&$escrituras) {
        if (preg_match('/^\s*(insert|update|delete)\b/i', $consulta->sql) === 1) {
            $escrituras[] = strtolower($consulta->sql);
        }
    });

    ($this->ver)()->assertOk();
    ($this->ver)(['seccion' => 'carnets'])->assertOk();
    ($this->exportar)('excel')->assertOk();

    expect($escrituras)->toHaveCount(1)
        ->and($escrituras[0])->toStartWith('insert into "auditoria"')
        ->and($tablas())->toEqual($antes)
        ->and(Auditoria::query()->where('accion', 'carnet_vencido')->count())->toBe(0);
});
