<?php

use Database\Seeders\RolesSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Patronato\Negocio\Contratos\GeneradorPdf;
use Patronato\Negocio\Reportes\ReporteVecinosSaldos;
use Patronato\Negocio\Services\ReporteMorosidadService;
use Patronato\Persistencia\Models\Auditoria;
use Patronato\Persistencia\Models\Pago;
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

    $this->tesorero = ($this->usuario)('tesorero', null, ['name' => 'Tomás Tesorero']);

    $this->casa = tipoVivienda($this->residencial->id, 'Casa');
    $this->apartamento = tipoVivienda($this->residencial->id, 'Apartamento');

    $this->vivienda = fn (string $codigo, array $datos = [], ?Residencial $residencial = null): Vivienda => Vivienda::query()->create([
        'residencial_id' => ($residencial ?? $this->residencial)->id,
        'codigo' => $codigo,
        'tipo_vivienda_id' => $datos['tipo'] ?? tipoVivienda(($residencial ?? $this->residencial)->id),
        'estado_ocupacion' => $datos['ocupacion'] ?? 'ocupada',
        'activa' => $datos['activa'] ?? true,
    ]);

    $this->conceptos = [];

    $this->cargo = function (Vivienda $vivienda, string $periodo, string $monto): void {
        $this->conceptos[$vivienda->residencial_id] ??= DB::table('conceptos_cobro')->insertGetId([
            'residencial_id' => $vivienda->residencial_id,
            'nombre' => 'Cuota mensual',
            'tipo' => 'recurrente',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('cargos')->insert([
            'residencial_id' => $vivienda->residencial_id,
            'vivienda_id' => $vivienda->id,
            'concepto_id' => $this->conceptos[$vivienda->residencial_id],
            'periodo' => $periodo,
            'monto' => $monto,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    };

    $referencia = 0;

    $this->pago = function (Vivienda $vivienda, string $estado, string $monto) use (&$referencia): void {
        $referencia++;
        $transferencia = $estado !== Pago::CONFIRMADO;

        DB::table('pagos')->insert([
            'residencial_id' => $vivienda->residencial_id,
            'vivienda_id' => $vivienda->id,
            'forma_pago' => $transferencia ? Pago::TRANSFERENCIA : Pago::EFECTIVO,
            'estado' => $estado,
            'monto' => $monto,
            'fecha_pago' => '2026-11-10',
            'banco' => $transferencia ? 'BAC' : null,
            'numero_referencia' => $transferencia ? "REF-{$referencia}" : null,
            'motivo_rechazo' => $estado === Pago::RECHAZADO ? 'No aparece en el banco' : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    };

    $this->ajuste = fn (Vivienda $vivienda, string $monto) => DB::table('ajustes')->insert([
        'residencial_id' => $vivienda->residencial_id,
        'vivienda_id' => $vivienda->id,
        'tipo' => 'descuento',
        'monto' => $monto,
        'fecha' => '2026-11-05',
        'motivo' => 'Descuento aprobado',
        'autorizado_por' => $this->tesorero->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->residente = fn (string $nombres, string $apellidos, ?Residencial $residencial = null): Residente => Residente::query()->create([
        'residencial_id' => ($residencial ?? $this->residencial)->id,
        'nombres' => $nombres,
        'apellidos' => $apellidos,
        'identidad' => '0801-1980-'.random_int(10000, 99999),
        'telefono' => '9876-5432',
        'correo' => 'vecino@correo-privado.hn',
        'foto_path' => 'fotos/foto-privada.jpg',
        'activo' => true,
    ]);

    $this->vinculo = fn (Vivienda $vivienda, Residente $residente, bool $responsable, ?string $fin = null) => DB::table('vivienda_residentes')->insert([
        'residencial_id' => $vivienda->residencial_id,
        'vivienda_id' => $vivienda->id,
        'residente_id' => $residente->id,
        'tipo' => $responsable ? 'propietario' : 'familiar',
        'es_responsable_pago' => $responsable,
        'fecha_inicio' => '2024-01-01',
        'fecha_fin' => $fin,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // A-01 debe 800.00 y tiene 300.00 por verificar; su responsable anterior ya no cuenta
    $this->a01 = ($this->vivienda)('A-01');
    foreach (['2026-09-01', '2026-10-01', '2026-11-01'] as $periodo) {
        ($this->cargo)($this->a01, $periodo, '500.00');
    }
    ($this->pago)($this->a01, Pago::CONFIRMADO, '600.00');
    ($this->ajuste)($this->a01, '-100.00');
    ($this->pago)($this->a01, Pago::PENDIENTE_VERIFICACION, '300.00');
    ($this->vinculo)($this->a01, ($this->residente)('Rosa', 'Vecina'), true);
    ($this->vinculo)($this->a01, ($this->residente)('Pedro', 'Familiar'), false);
    ($this->vinculo)($this->a01, ($this->residente)('Juan', 'Anterior'), true, '2025-12-31');

    // B-02 queda exactamente en cero con montos que en punto flotante no suman cero
    $this->b02 = ($this->vivienda)('B-02', ['tipo' => $this->apartamento]);
    ($this->cargo)($this->b02, '2026-10-01', '100.10');
    ($this->cargo)($this->b02, '2026-11-01', '200.20');
    ($this->pago)($this->b02, Pago::CONFIRMADO, '300.30');
    ($this->vinculo)($this->b02, ($this->residente)('José', 'Ñúñez'), true);

    // C-03 pagó de más y no tiene responsable de pago
    $this->c03 = ($this->vivienda)('C-03', ['ocupacion' => 'desocupada']);
    ($this->cargo)($this->c03, '2026-11-01', '500.00');
    ($this->pago)($this->c03, Pago::CONFIRMADO, '750.00');

    // D-04 está inactiva y debe 400.00
    $this->d04 = ($this->vivienda)('D-04', ['activa' => false]);
    ($this->cargo)($this->d04, '2026-11-01', '400.00');
    ($this->vinculo)($this->d04, ($this->residente)('María', 'López'), true);

    // E-05 no tiene movimientos con efecto: el rechazado no suma ni queda por verificar
    $this->e05 = ($this->vivienda)('E-05');
    ($this->pago)($this->e05, Pago::RECHAZADO, '999.00');

    $this->ver = fn (array $consulta = [], ?User $usuario = null) => $this->actingAs($usuario ?? $this->tesorero)
        ->get(route('reportes.vecinos-saldos.index', $consulta));

    $this->exportar = fn (string $formato, array $consulta = [], ?User $usuario = null) => $this->actingAs($usuario ?? $this->tesorero)
        ->get(route('reportes.vecinos-saldos.exportar', ['formato' => $formato, ...$consulta]));

    $this->props = fn ($respuesta): array => $respuesta->viewData('page')['props'];

    $this->codigos = fn (array $consulta = []): array => array_column(($this->props)(($this->ver)($consulta))['viviendas']['data'], 'codigo');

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
            public ?ReporteVecinosSaldos $reporte = null;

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

    // Viviendas sin movimientos en bloque, todas al día
    $this->muchas = fn (int $cantidad, string $prefijo = 'Z'): bool => collect(range(1, $cantidad))->chunk(500)->every(fn ($bloque) => DB::table('viviendas')->insert($bloque->map(fn (int $i): array => [
        'residencial_id' => $this->residencial->id,
        'codigo' => sprintf('%s-%04d', $prefijo, $i),
        'tipo_vivienda_id' => $this->casa,
        'estado_ocupacion' => 'ocupada',
        'activa' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ])->all()));

    $this->resumenCompleto = [
        'situaciones' => [
            ['situacion' => 'pendiente', 'viviendas' => 2, 'saldo' => '1200.00', 'por_verificar' => '300.00'],
            ['situacion' => 'al_dia', 'viviendas' => 2, 'saldo' => '0.00', 'por_verificar' => '0.00'],
            ['situacion' => 'a_favor', 'viviendas' => 1, 'saldo' => '-250.00', 'por_verificar' => '0.00'],
        ],
        'viviendas' => 5,
        'por_cobrar' => '1200.00',
        'a_favor' => '250.00',
        'neto' => '950.00',
        'por_verificar' => '300.00',
    ];
});

test('without filters the screen shows every housing unit, active or not, with any balance and the summary of all of them', function () {
    ($this->ver)()
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('reportes/vecinos-saldos')
            ->where('filtros', ['situacion' => null, 'activa' => null, 'tipo_vivienda' => null, 'ocupacion' => null, 'buscar' => null])
            ->where('resumen', $this->resumenCompleto)
            ->where('viviendas.total', 5));

    expect(($this->codigos)())->toBe(['A-01', 'B-02', 'C-03', 'D-04', 'E-05']);
});

test('each row shows the official breakdown, the balance, its situation and what is pending verification', function () {
    $filas = collect(($this->props)(($this->ver)())['viviendas']['data'])->keyBy('codigo');

    expect($filas['A-01'])->toBe([
        'vivienda_id' => $this->a01->id,
        'codigo' => 'A-01',
        'tipo' => 'Casa',
        'ocupacion' => 'ocupada',
        'ocupacion_texto' => 'Ocupada',
        'activa' => true,
        'responsable' => 'Rosa Vecina',
        'cargos' => '1500.00',
        'pagos_confirmados' => '600.00',
        'ajustes' => '-100.00',
        'saldo' => '800.00',
        'situacion' => 'pendiente',
        'situacion_texto' => 'Pendiente',
        // Lo pendiente de verificar no reduce el saldo
        'por_verificar' => '300.00',
    ])
        ->and($filas['B-02'])->toMatchArray(['tipo' => 'Apartamento', 'saldo' => '0.00', 'situacion' => 'al_dia', 'situacion_texto' => 'Al día', 'responsable' => 'José Ñúñez'])
        ->and($filas['C-03'])->toMatchArray(['ocupacion_texto' => 'Desocupada', 'saldo' => '-250.00', 'situacion' => 'a_favor', 'situacion_texto' => 'Saldo a favor', 'responsable' => null])
        ->and($filas['D-04'])->toMatchArray(['activa' => false, 'saldo' => '400.00', 'situacion' => 'pendiente', 'responsable' => 'María López'])
        ->and($filas['E-05'])->toMatchArray(['cargos' => '0.00', 'pagos_confirmados' => '0.00', 'saldo' => '0.00', 'por_verificar' => '0.00', 'situacion' => 'al_dia']);

    // Coinciden con la vista oficial
    foreach ($filas as $fila) {
        $vista = DB::table('v_saldos_vivienda')->where('vivienda_id', $fila['vivienda_id'])->first();

        expect((int) round((float) $vista->saldo * 100))->toBe((int) round((float) $fila['saldo'] * 100))
            ->and((int) round((float) $vista->total_por_verificar * 100))->toBe((int) round((float) $fila['por_verificar'] * 100));
    }
});

test('only the current payment responsible is shown, never other residents or ended links', function () {
    $pantalla = json_encode(($this->props)(($this->ver)()), JSON_UNESCAPED_UNICODE);

    expect($pantalla)->toContain('Rosa Vecina')
        ->not->toContain('Pedro')
        ->not->toContain('Juan Anterior');

    // Una sola fila por vivienda
    expect(($this->codigos)())->toBe(['A-01', 'B-02', 'C-03', 'D-04', 'E-05']);
});

test('the housing units without a payment responsible are included and shown as such in both files', function () {
    $espia = ($this->espia)();
    ($this->exportar)('pdf')->assertOk();
    $hojas = leerExcel((string) ($this->exportar)('excel')->getContent());

    expect(collect($espia->reporte->viviendas)->whereNull('responsable')->pluck('codigo')->all())->toBe(['C-03', 'E-05'])
        ->and(substr_count($espia->html, 'Sin responsable de pago'))->toBe(2)
        ->and(array_column(array_slice($hojas['Viviendas'], 1), 4))->toBe(['Rosa Vecina', 'José Ñúñez', 'Sin responsable de pago', 'María López', 'Sin responsable de pago']);
});

test('the situation is decided in cents, and the pending ones match the delinquency report', function () {
    expect(($this->codigos)(['situacion' => 'pendiente']))->toBe(['A-01', 'D-04'])
        ->and(($this->codigos)(['situacion' => 'al_dia']))->toBe(['B-02', 'E-05'])
        ->and(($this->codigos)(['situacion' => 'a_favor']))->toBe(['C-03']);

    $this->actingAs($this->tesorero);
    $morosidad = app(ReporteMorosidadService::class)->generar($this->residencial->id);
    $pendientes = ($this->props)(($this->ver)(['situacion' => 'pendiente']));

    expect(collect($morosidad->viviendas)->pluck('codigo')->sort()->values()->all())->toBe(array_column($pendientes['viviendas']['data'], 'codigo'))
        ->and($morosidad->total)->toBe($pendientes['resumen']['por_cobrar']);
});

test('the filters by state, type, occupancy and search combine', function () {
    expect(($this->codigos)(['activa' => 1]))->toBe(['A-01', 'B-02', 'C-03', 'E-05'])
        ->and(($this->codigos)(['activa' => 0]))->toBe(['D-04'])
        ->and(($this->codigos)(['tipo_vivienda' => $this->apartamento]))->toBe(['B-02'])
        ->and(($this->codigos)(['ocupacion' => 'desocupada']))->toBe(['C-03'])
        ->and(($this->codigos)(['ocupacion' => 'ocupada', 'situacion' => 'pendiente', 'activa' => 1]))->toBe(['A-01']);

    ($this->ver)(['activa' => 0])->assertInertia(fn (AssertableInertia $page) => $page
        ->where('resumen.viviendas', 1)
        ->where('resumen.por_cobrar', '400.00')
        ->where('resumen.por_verificar', '0.00'));
});

test('the search finds by housing code or by the full name of the responsible, without case or accents', function () {
    expect(($this->codigos)(['buscar' => 'a-01']))->toBe(['A-01'])
        ->and(($this->codigos)(['buscar' => 'rosa vecina']))->toBe(['A-01'])
        ->and(($this->codigos)(['buscar' => 'VECINA']))->toBe(['A-01'])
        ->and(($this->codigos)(['buscar' => 'jose nunez']))->toBe(['B-02'])
        ->and(($this->codigos)(['buscar' => 'Maria Lopez']))->toBe(['D-04'])
        // Los otros residentes y los vínculos terminados no se buscan
        ->and(($this->codigos)(['buscar' => 'Pedro']))->toBe([])
        ->and(($this->codigos)(['buscar' => 'Juan Anterior']))->toBe([])
        ->and(($this->codigos)(['buscar' => 'no existe']))->toBe([]);
});

test('the audit only says whether the search was used, never the text', function () {
    ($this->espia)();

    ($this->exportar)('pdf', ['buscar' => 'Rosa Vecina'])->assertOk();
    ($this->exportar)('excel')->assertOk();

    $registros = Auditoria::query()->orderBy('id')->get();

    expect($registros->pluck('valor_nuevo.filtros.buscar')->all())->toBe([true, false])
        ->and($registros->pluck('valor_nuevo.registros')->all())->toBe([1, 5])
        ->and(json_encode($registros->toArray(), JSON_UNESCAPED_UNICODE))->not->toContain('Rosa')->not->toContain('Vecina');

    $hojas = leerExcel((string) ($this->exportar)('excel', ['buscar' => 'Rosa'])->getContent());

    expect($hojas['Filtros'][5])->toBe(['Búsqueda', 'Sí'])
        ->and(json_encode($hojas['Filtros'], JSON_UNESCAPED_UNICODE))->not->toContain('Rosa');
});

test('invalid filters are rejected', function (array $filtros, string $campo, string $mensaje) {
    ($this->ver)($filtros)->assertSessionHasErrors([$campo => $mensaje]);
    ($this->exportar)('excel', $filtros)->assertSessionHasErrors([$campo => $mensaje]);
})->with([
    'unknown situation' => [['situacion' => 'morosa'], 'situacion', 'Elige una situación de la lista.'],
    'bad active' => [['activa' => 'quizas'], 'activa', 'Elige viviendas activas, inactivas o todas.'],
    'unknown type' => [['tipo_vivienda' => 999999], 'tipo_vivienda', 'Elige un tipo de vivienda de la lista.'],
    'unknown occupancy' => [['ocupacion' => 'alquilada'], 'ocupacion', 'Elige una ocupación de la lista.'],
    'long search' => [['buscar' => str_repeat('a', 101)], 'buscar', 'La búsqueda admite hasta 100 caracteres.'],
]);

test('a housing type of another residential cannot be used as filter', function () {
    $ajeno = tipoVivienda($this->otro->id, 'Casa');

    ($this->ver)(['tipo_vivienda' => $ajeno])->assertSessionHasErrors(['tipo_vivienda' => 'Elige un tipo de vivienda de la lista.']);
    ($this->exportar)('pdf', ['tipo_vivienda' => $ajeno])->assertSessionHasErrors(['tipo_vivienda' => 'Elige un tipo de vivienda de la lista.']);
});

test('no personal data of the residents is read or shown', function () {
    $consultas = [];

    DB::listen(function ($consulta) use (&$consultas) {
        $consultas[] = $consulta->sql;
    });

    $pantalla = json_encode(($this->props)(($this->ver)(['buscar' => 'a'])), JSON_UNESCAPED_UNICODE);
    $espia = ($this->espia)();
    ($this->exportar)('pdf')->assertOk();
    $excel = json_encode(leerExcel((string) ($this->exportar)('excel')->getContent()), JSON_UNESCAPED_UNICODE);

    foreach ([$pantalla, $espia->html, $excel] as $contenido) {
        expect($contenido)->toContain('Rosa Vecina')
            ->not->toContain('0801-1980-')
            ->not->toContain('9876-5432')
            ->not->toContain('correo-privado')
            ->not->toContain('foto-privada');
    }

    expect(implode(' ', $consultas))->not->toContain('identidad')
        ->not->toContain('telefono')
        ->not->toContain('correo')
        ->not->toContain('foto_path');
});

test('the screen pages 50 housing units at a time while the summary counts every result and audits nothing', function () {
    ($this->muchas)(60);

    $primera = ($this->props)(($this->ver)());

    expect($primera['viviendas']['data'])->toHaveCount(50)
        ->and($primera['viviendas']['total'])->toBe(65)
        ->and($primera['resumen']['viviendas'])->toBe(65)
        ->and($primera['resumen']['situaciones'][1])->toBe(['situacion' => 'al_dia', 'viviendas' => 62, 'saldo' => '0.00', 'por_verificar' => '0.00']);

    $segunda = ($this->props)($this->get($primera['viviendas']['next_page_url']));

    expect($segunda['viviendas']['data'])->toHaveCount(15)
        ->and($segunda['resumen'])->toBe($primera['resumen'])
        ->and(Auditoria::query()->count())->toBe(0);
});

test('the report is exported to PDF and Excel with the right type, name and no cache', function () {
    ($this->espia)();

    ($this->exportar)('pdf')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename="vecinos-saldos-2026-11-20.pdf"')
        ->assertHeader('Cache-Control', 'no-store, private');

    ($this->exportar)('excel')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
        ->assertHeader('Content-Disposition', 'attachment; filename="vecinos-saldos-2026-11-20.xlsx"')
        ->assertHeader('Cache-Control', 'no-store, private');

    $this->actingAs($this->tesorero)->get('/reportes/vecinos-saldos/exportar/csv')->assertNotFound();
});

test('the real PDF is generated', function () {
    $respuesta = ($this->exportar)('pdf')->assertOk();

    expect(substr((string) $respuesta->getContent(), 0, 4))->toBe('%PDF');
});

test('both files have the same housing units and summary as the screen, with signed numeric amounts', function () {
    $pantalla = ($this->props)(($this->ver)());
    $espia = ($this->espia)();

    ($this->exportar)('pdf')->assertOk();

    expect($espia->reporte->resumen)->toBe($pantalla['resumen'])
        ->and($espia->reporte->viviendas)->toBe($pantalla['viviendas']['data'])
        ->and($espia->html)->toContain('L 1,200.00')->toContain('-L 250.00')->toContain('L 950.00')->toContain('-L 100.00');

    $hojas = leerExcel((string) ($this->exportar)('excel', ['situacion' => 'pendiente', 'activa' => 1, 'tipo_vivienda' => $this->casa, 'ocupacion' => 'ocupada'])->getContent());

    // toEqual: Excel guarda 800 y 800.0 igual, y las celdas vacías se leen como ''
    expect(array_keys($hojas))->toBe(['Viviendas', 'Resumen', 'Filtros', 'Datos del reporte'])
        ->and($hojas['Viviendas'])->toEqual([
            ['Vivienda', 'Tipo', 'Ocupación', 'Activa', 'Responsable de pago', 'Cargos (L)', 'Pagos confirmados (L)', 'Ajustes (L)', 'Saldo (L)', 'Situación', 'Por verificar (L)'],
            ['A-01', 'Casa', 'Ocupada', 'Sí', 'Rosa Vecina', 1500, 600, -100, 800, 'Pendiente', 300],
        ])
        ->and($hojas['Viviendas'][1][7])->toBe(-100)
        ->and($hojas['Resumen'])->toEqual([
            ['Situación', 'Viviendas', 'Saldo (L)', 'Por verificar (L)'],
            ['Pendiente', 1, 800, 300],
            ['Al día', 0, 0, 0],
            ['Saldo a favor', 0, 0, 0],
            ['Total', 1, 800, 300],
            ['Total por cobrar', '', 800, ''],
            ['Total a favor', '', 0, ''],
        ])
        ->and($hojas['Filtros'])->toBe([
            ['Dato', 'Valor'],
            ['Situación', 'Pendiente'],
            ['Viviendas', 'Solo activas'],
            ['Tipo de vivienda', 'Casa'],
            ['Ocupación', 'Ocupada'],
            ['Búsqueda', 'No'],
        ]);

    $todas = leerExcel((string) ($this->exportar)('excel')->getContent());

    expect(array_column(array_slice($todas['Viviendas'], 1), 8))->toEqual([800, 0, -250, 400, 0])
        ->and(array_slice($todas['Resumen'], 4))->toEqual([['Total', 5, 950, 300], ['Total por cobrar', '', 1200, ''], ['Total a favor', '', 250, '']]);
});

test('the exported files carry the residential, the user and the Honduras date and time', function () {
    // 05:59 en UTC del 21 todavía es el 20 en Honduras
    Carbon::setTestNow('2026-11-21 05:59:00');

    $espia = ($this->espia)();
    ($this->exportar)('pdf')->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="vecinos-saldos-2026-11-20.pdf"');

    expect($espia->html)->toContain('Las Palmas')
        ->toContain('Generado por Tomás Tesorero el 20 de noviembre de 2026, 23:59 (hora de Honduras)');

    $hojas = leerExcel((string) ($this->exportar)('excel')->getContent());

    expect(array_key_last($hojas))->toBe('Datos del reporte')
        ->and($hojas['Datos del reporte'])->toBe([
            ['Dato', 'Valor'],
            ['Residencial', 'Las Palmas'],
            ['Generado por', 'Tomás Tesorero'],
            ['Fecha y hora de generación', '2026-11-20 23:59 (hora de Honduras)'],
        ]);

    // A las 06:00 en UTC ya es el 21 en Honduras
    Carbon::setTestNow('2026-11-21 06:00:00');
    ($this->exportar)('excel')->assertHeader('Content-Disposition', 'attachment; filename="vecinos-saldos-2026-11-21.xlsx"');
});

test('each accepted export leaves one audit record with the filters and the screen leaves none', function () {
    ($this->ver)(['buscar' => 'Rosa'])->assertOk();

    expect(Auditoria::query()->count())->toBe(0);

    ($this->exportar)('excel', ['situacion' => 'pendiente', 'activa' => 0, 'tipo_vivienda' => $this->casa, 'ocupacion' => 'ocupada'])->assertOk();

    $registro = Auditoria::query()->sole();

    expect($registro->modulo)->toBe('reportes')
        ->and($registro->accion)->toBe('reporte_exportado')
        ->and($registro->user_id)->toBe($this->tesorero->id)
        ->and($registro->residencial_id)->toBe($this->residencial->id)
        ->and(($this->ordenado)($registro->valor_nuevo))->toBe(($this->ordenado)([
            'reporte' => 'vecinos_saldos',
            'formato' => 'excel',
            'filtros' => ['situacion' => 'pendiente', 'activa' => false, 'tipo_vivienda_id' => $this->casa, 'ocupacion' => 'ocupada', 'buscar' => false],
            'registros' => 1,
        ]));
});

test('exporting the PDF alone leaves exactly one audit record without amounts', function () {
    ($this->espia)();

    ($this->exportar)('pdf')->assertOk();

    $registro = Auditoria::query()->sole();

    expect($registro->accion)->toBe('reporte_exportado')
        ->and(($this->ordenado)($registro->valor_nuevo))->toBe(($this->ordenado)([
            'reporte' => 'vecinos_saldos',
            'formato' => 'pdf',
            'filtros' => ['situacion' => null, 'activa' => null, 'tipo_vivienda_id' => null, 'ocupacion' => null, 'buscar' => false],
            'registros' => 5,
        ]))
        ->and(json_encode($registro->toArray()))->not->toContain('800')->not->toContain('1200');
});

test('2000 housing units are exported and 2001 are rejected whole while the screen still shows them all', function () {
    ($this->muchas)(1995);

    $espia = ($this->espia)();
    ($this->exportar)('pdf')->assertOk();

    expect($espia->llamadas)->toBe(1)
        ->and($espia->reporte->viviendas)->toHaveCount(2000);

    $hojas = leerExcel((string) ($this->exportar)('excel')->assertOk()->getContent());

    expect($hojas['Viviendas'])->toHaveCount(2001);

    ($this->muchas)(1, 'Y');

    foreach (['pdf', 'excel'] as $formato) {
        $this->actingAs($this->tesorero)
            ->from(route('reportes.vecinos-saldos.index'))
            ->get(route('reportes.vecinos-saldos.exportar', ['formato' => $formato]))
            ->assertRedirect(route('reportes.vecinos-saldos.index'))
            ->assertSessionHasErrors(['exportar' => 'Hay más de 2000 registros. Reduce el rango de fechas o agrega filtros para exportar.']);
    }

    $rechazos = Auditoria::query()->where('accion', 'reporte_exportacion_rechazada')->orderBy('id')->get();

    expect($espia->llamadas)->toBe(1)
        ->and($rechazos->pluck('valor_nuevo.formato')->all())->toBe(['pdf', 'excel'])
        ->and($rechazos->pluck('valor_nuevo.registros')->all())->toBe([2001, 2001])
        ->and(Auditoria::query()->where('accion', 'reporte_exportado')->count())->toBe(2);

    // La pantalla no tiene límite, y un filtro más específico sí se puede exportar
    expect(($this->props)(($this->ver)())['resumen']['viviendas'])->toBe(2001);

    ($this->exportar)('excel', ['situacion' => 'pendiente'])->assertOk();
});

test('the president, the treasurer, the auditor and the technical admin can see and export the report', function () {
    ($this->espia)();

    foreach ([($this->usuario)(Rol::PRESIDENTE), $this->tesorero, ($this->usuario)('fiscal'), ($this->usuario)(Rol::ADMIN_TECNICO)] as $usuario) {
        ($this->ver)([], $usuario)->assertOk();
        ($this->exportar)('pdf', [], $usuario)->assertOk();
        ($this->exportar)('excel', [], $usuario)->assertOk();
    }
});

test('the access needs both to see reports and to see the register', function () {
    $vocal = ($this->usuario)('vocal');
    $permiso = fn (User $usuario, string $modulo) => DB::table('rol_permisos')->insert([
        'residencial_id' => $this->residencial->id,
        'rol_id' => $usuario->rol_id,
        'modulo' => $modulo,
        'accion' => 'ver',
    ]);

    // El vocal ya ve el padrón; sin ver reportes no alcanza
    ($this->ver)([], $vocal)->assertForbidden();

    $permiso($vocal, 'reportes');
    ($this->ver)([], $vocal)->assertOk();
    ($this->exportar)('excel', [], $vocal)->assertOk();

    // Ver reportes sin ver el padrón tampoco alcanza
    $cobrador = ($this->usuario)('cobrador');
    $permiso($cobrador, 'reportes');

    ($this->ver)([], $cobrador)->assertForbidden();
    ($this->exportar)('pdf', [], $cobrador)->assertForbidden();
});

test('the other roles, accounts without a residential and guests cannot use the report', function () {
    foreach (['pdf', 'excel'] as $formato) {
        $this->get(route('reportes.vecinos-saldos.exportar', ['formato' => $formato]))->assertRedirect(route('login'));
    }

    $this->get(route('reportes.vecinos-saldos.index'))->assertRedirect(route('login'));

    foreach ([Rol::SECRETARIO, Rol::GUARDIA, 'vocal', 'cobrador', Rol::RESIDENTE] as $rol) {
        $usuario = ($this->usuario)($rol);

        ($this->ver)([], $usuario)->assertForbidden();
        ($this->exportar)('pdf', [], $usuario)->assertForbidden();
    }

    $plataforma = User::factory()->create(['residencial_id' => null, 'rol_id' => ($this->rol)(Rol::ADMIN_PLATAFORMA)]);
    $sinResidencial = User::factory()->create(['residencial_id' => null, 'rol_id' => ($this->rol)('tesorero')]);

    foreach ([$plataforma, $sinResidencial] as $usuario) {
        ($this->ver)([], $usuario)->assertForbidden();
        ($this->exportar)('excel', [], $usuario)->assertForbidden();
    }

    expect(Auditoria::query()->count())->toBe(0);
});

test('the report only includes, lists and counts housing units of the residential of the user, also for the technical admin', function () {
    $ajena = ($this->vivienda)('Z-AJENA', ['tipo' => tipoVivienda($this->otro->id, 'Casa')], $this->otro);
    ($this->cargo)($ajena, '2026-11-01', '9999.00');
    ($this->vinculo)($ajena, ($this->residente)('Pedro', 'Ajeno', $this->otro), true);

    foreach ([$this->tesorero, ($this->usuario)(Rol::ADMIN_TECNICO)] as $usuario) {
        ($this->ver)([], $usuario)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('resumen', $this->resumenCompleto)
            ->where('opciones.tipos', [
                ['id' => $this->apartamento, 'nombre' => 'Apartamento', 'activo' => true],
                ['id' => $this->casa, 'nombre' => 'Casa', 'activo' => true],
            ]));
    }

    $hojas = json_encode(leerExcel((string) ($this->exportar)('excel')->getContent()), JSON_UNESCAPED_UNICODE);

    expect($hojas)->not->toContain('Z-AJENA')->not->toContain('Ajeno')->not->toContain('9999')
        ->and(Auditoria::query()->sole()->valor_nuevo['registros'])->toBe(5)
        ->and(Auditoria::query()->sole()->residencial_id)->toBe($this->residencial->id);

    // El tesorero del otro residencial solo ve lo suyo
    ($this->ver)([], ($this->usuario)('tesorero', $this->otro))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('resumen.viviendas', 1)
            ->where('resumen.por_cobrar', '9999.00')
            ->where('viviendas.data.0.responsable', 'Pedro Ajeno'));
});

test('the screen and the exports only read: no updates or deletes and a single audit insert', function () {
    $tablas = fn (): array => array_map(fn (string $tabla): array => DB::table($tabla)->orderBy('id')->get()->toArray(), ['viviendas', 'cargos', 'pagos', 'ajustes', 'residentes', 'vivienda_residentes']);
    $saldos = fn (): array => DB::table('v_saldos_vivienda')->orderBy('vivienda_id')->get()->toArray();
    $antes = [$tablas(), $saldos()];
    $escrituras = [];

    DB::listen(function ($consulta) use (&$escrituras) {
        if (preg_match('/^\s*(insert|update|delete)\b/i', $consulta->sql) === 1) {
            $escrituras[] = strtolower($consulta->sql);
        }
    });

    ($this->ver)()->assertOk();
    ($this->ver)(['buscar' => 'rosa', 'situacion' => 'pendiente'])->assertOk();
    ($this->exportar)('excel')->assertOk();

    expect($escrituras)->toHaveCount(1)
        ->and($escrituras[0])->toStartWith('insert into "auditoria"')
        ->and([$tablas(), $saldos()])->toEqual($antes);
});
