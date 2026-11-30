<?php

use Database\Seeders\RolesSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Patronato\Backend\Contratos\GeneradorPdf;
use Patronato\Backend\Reportes\ReporteTransferencias;
use Patronato\Persistencia\Models\Auditoria;
use Patronato\Persistencia\Models\Pago;
use Patronato\Persistencia\Models\Residencial;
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
    $this->presidente = ($this->usuario)(Rol::PRESIDENTE, null, ['name' => 'Paula Presidenta']);
    $this->vecina = ($this->usuario)(Rol::RESIDENTE, null, ['name' => 'Rosa Vecina']);

    $this->vivienda = fn (Residencial $residencial, string $codigo): Vivienda => Vivienda::query()->create([
        'residencial_id' => $residencial->id,
        'codigo' => $codigo,
        'tipo_vivienda_id' => tipoVivienda($residencial->id),
        'estado_ocupacion' => 'ocupada',
        'activa' => true,
    ]);

    $this->a01 = ($this->vivienda)($this->residencial, 'A-01');
    $this->b02 = ($this->vivienda)($this->residencial, 'B-02');

    $referencia = 0;

    // Crea la transferencia con los datos que su estado y origen tendrían en el sistema
    $this->transferencia = function (string $estado, string $fecha, string $monto, array $datos = []) use (&$referencia): Pago {
        $referencia++;
        $origen = $datos['origen'] ?? Pago::SISTEMA;
        $verificada = in_array($estado, [Pago::CONFIRMADO, Pago::RECHAZADO, Pago::ANULADO], true) && $origen !== 'migracion';

        return Pago::query()->create([
            'residencial_id' => ($datos['vivienda'] ?? $this->a01)->residencial_id,
            'vivienda_id' => ($datos['vivienda'] ?? $this->a01)->id,
            'forma_pago' => Pago::TRANSFERENCIA,
            'estado' => $estado,
            'origen' => $origen,
            'monto' => $monto,
            'fecha_pago' => $fecha,
            'numero_recibo' => in_array($estado, [Pago::CONFIRMADO, Pago::ANULADO], true) ? "T-{$referencia}" : null,
            'registrado_por' => $origen === 'migracion' ? null : ($origen === Pago::PORTAL ? $this->vecina->id : $this->tesorero->id),
            'banco' => 'Banco Atlántida',
            'numero_referencia' => $datos['referencia'] ?? "REF-{$referencia}",
            'cuenta_receptora' => '200-123456-7',
            'verificado_por' => $verificada ? $this->presidente->id : null,
            'verificado_en' => $verificada ? ($datos['verificado_en'] ?? now()) : null,
            'motivo_rechazo' => $estado === Pago::RECHAZADO ? 'El depósito no aparece en el banco' : null,
            'anulado_por' => $estado === Pago::ANULADO ? $this->tesorero->id : null,
            'anulacion_aprobada_por' => $estado === Pago::ANULADO ? $this->presidente->id : null,
            'anulado_en' => $estado === Pago::ANULADO ? now() : null,
            'motivo_anulacion' => $estado === Pago::ANULADO ? 'Registrada dos veces' : null,
        ]);
    };

    // Noviembre hasta hoy: dos pendientes, dos confirmadas y dos sin efecto
    ($this->transferencia)(Pago::CONFIRMADO, '2026-11-03', '600.00', ['verificado_en' => '2026-11-03 20:00:00']);
    ($this->transferencia)(Pago::PENDIENTE_VERIFICACION, '2026-11-04', '300.00', ['vivienda' => $this->b02]);
    ($this->transferencia)(Pago::REPORTADO_POR_VECINO, '2026-11-06', '150.00', ['origen' => Pago::PORTAL]);
    ($this->transferencia)(Pago::RECHAZADO, '2026-11-06', '80.00');
    ($this->transferencia)(Pago::ANULADO, '2026-11-07', '999.00');
    ($this->transferencia)(Pago::CONFIRMADO, '2026-11-10', '250.50', ['origen' => 'migracion']);

    // Pagada en octubre y verificada en noviembre: el filtro es por fecha de pago
    ($this->transferencia)(Pago::CONFIRMADO, '2026-10-31', '700.00', ['verificado_en' => '2026-11-02 15:00:00']);

    // El efectivo no entra en este reporte
    Pago::query()->create([
        'residencial_id' => $this->residencial->id,
        'vivienda_id' => $this->a01->id,
        'forma_pago' => Pago::EFECTIVO,
        'estado' => Pago::CONFIRMADO,
        'origen' => 'migracion',
        'monto' => '400.00',
        'fecha_pago' => '2026-11-05',
    ]);

    $this->ver = fn (array $consulta = [], ?User $usuario = null) => $this->actingAs($usuario ?? $this->tesorero)
        ->get(route('reportes.transferencias.index', $consulta));

    $this->exportar = fn (string $formato, array $consulta = [], ?User $usuario = null) => $this->actingAs($usuario ?? $this->tesorero)
        ->get(route('reportes.transferencias.exportar', ['formato' => $formato, ...$consulta]));

    $this->props = fn ($respuesta): array => $respuesta->viewData('page')['props'];

    // Guarda lo que recibe la plantilla en lugar de dibujar el PDF
    $this->espia = function (): object {
        $espia = new class implements GeneradorPdf
        {
            public ?ReporteTransferencias $reporte = null;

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

    // Transferencias confirmadas en bloque, sin referencia para no chocar con la regla de referencias únicas
    $this->muchas = fn (int $cantidad, string $fecha): bool => collect(range(1, $cantidad))->chunk(500)->every(fn ($bloque) => DB::table('pagos')->insert($bloque->map(fn (): array => [
        'residencial_id' => $this->residencial->id,
        'vivienda_id' => $this->a01->id,
        'forma_pago' => Pago::TRANSFERENCIA,
        'estado' => Pago::CONFIRMADO,
        'origen' => 'migracion',
        'monto' => '1.00',
        'fecha_pago' => $fecha,
        'created_at' => now(),
        'updated_at' => now(),
    ])->all()));

    // PostgreSQL guarda la auditoría en jsonb, que reordena las claves; los valores y sus tipos no cambian
    $ordenar = function (array $valor) use (&$ordenar): array {
        // Las listas conservan su orden; solo se ordenan las claves de texto
        if (! array_is_list($valor)) {
            ksort($valor, SORT_STRING);
        }

        return array_map(fn (mixed $dato): mixed => is_array($dato) ? $ordenar($dato) : $dato, $valor);
    };
    $this->ordenado = $ordenar;
});

test('without filters the screen shows the current month by payment date with the totals of every result', function () {
    ($this->ver)()
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('reportes/transferencias')
            ->where('filtros', ['desde' => '2026-11-01', 'hasta' => '2026-11-20', 'estado' => null, 'origen' => null, 'vivienda' => null, 'seccion' => 'vigentes'])
            ->where('totales.pendientes', ['pagos' => 2, 'monto' => '450.00'])
            ->where('totales.confirmadas', ['pagos' => 2, 'monto' => '850.50'])
            ->where('totales.vigentes', ['pagos' => 4, 'monto' => '1300.50'])
            ->where('totales.sin_efecto', ['pagos' => 2, 'monto' => '1079.00'])
            ->where('totales.estados', [
                ['estado' => Pago::PENDIENTE_VERIFICACION, 'pagos' => 1, 'monto' => '300.00'],
                ['estado' => Pago::REPORTADO_POR_VECINO, 'pagos' => 1, 'monto' => '150.00'],
                ['estado' => Pago::CONFIRMADO, 'pagos' => 2, 'monto' => '850.50'],
                ['estado' => Pago::RECHAZADO, 'pagos' => 1, 'monto' => '80.00'],
                ['estado' => Pago::ANULADO, 'pagos' => 1, 'monto' => '999.00'],
            ]));
});

test('each section lists its states and the voided and rejected ones never add to the confirmed total', function () {
    $vigentes = ($this->props)(($this->ver)())['transferencias']['data'];
    $sinEfecto = ($this->props)(($this->ver)(['seccion' => 'sin_efecto']))['transferencias']['data'];

    expect(array_column($vigentes, 'estado'))->toBe([Pago::CONFIRMADO, Pago::REPORTADO_POR_VECINO, Pago::PENDIENTE_VERIFICACION, Pago::CONFIRMADO])
        ->and(array_column($vigentes, 'fecha_pago'))->toBe(['2026-11-10', '2026-11-06', '2026-11-04', '2026-11-03'])
        ->and(array_column($sinEfecto, 'estado'))->toBe([Pago::ANULADO, Pago::RECHAZADO])
        ->and(array_column($sinEfecto, 'motivo'))->toBe(['Registrada dos veces', 'El depósito no aparece en el banco'])
        ->and($vigentes[3])->toMatchArray([
            'vivienda' => 'A-01',
            'monto' => '600.00',
            'banco' => 'Banco Atlántida',
            'origen_texto' => 'Tesorería',
            'registrado_por' => 'Tomás Tesorero',
            'verificado_por' => 'Paula Presidenta',
            // 20:00 en UTC son las 14:00 en Honduras
            'verificado_en' => '2026-11-03 14:00',
            'motivo' => null,
        ])
        ->and($vigentes[1]['registrado_por'])->toBe('Rosa Vecina')
        ->and($vigentes[1]['origen_texto'])->toBe('Portal del residente')
        ->and($vigentes[0]['origen_texto'])->toBe('Migración')
        ->and($vigentes[0]['registrado_por'])->toBeNull();
});

test('the filters are by payment date, state, origin and housing unit, and cash is left out', function () {
    $estados = fn (array $consulta): array => array_column(($this->props)(($this->ver)($consulta))['transferencias']['data'], 'monto');

    // Pagada el 31 de octubre aunque se verificó en noviembre
    expect($estados(['desde' => '2026-10-31', 'hasta' => '2026-10-31']))->toBe(['700.00'])
        ->and($estados(['estado' => Pago::PENDIENTE_VERIFICACION]))->toBe(['300.00'])
        ->and($estados(['origen' => Pago::PORTAL]))->toBe(['150.00'])
        ->and($estados(['origen' => 'migracion']))->toBe(['250.50'])
        ->and($estados(['vivienda' => $this->b02->id]))->toBe(['300.00'])
        ->and($estados(['desde' => '2026-11-05', 'hasta' => '2026-11-06']))->toBe(['150.00'])
        ->and($estados(['estado' => Pago::RECHAZADO, 'seccion' => 'sin_efecto']))->toBe(['80.00']);

    // El efectivo de 400.00 no aparece en ningún total
    ($this->ver)(['desde' => '2026-11-05', 'hasta' => '2026-11-05'])
        ->assertInertia(fn (AssertableInertia $page) => $page->where('totales.vigentes', ['pagos' => 0, 'monto' => '0.00']));
});

test('the default range starts at midnight of the first day in Honduras', function () {
    // 05:59 en UTC del 1 de diciembre todavía es 30 de noviembre en Honduras
    Carbon::setTestNow('2026-12-01 05:59:00');

    ($this->ver)()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('filtros.desde', '2026-11-01')
        ->where('filtros.hasta', '2026-11-30'));

    // A las 06:00 en UTC ya es 1 de diciembre en Honduras
    Carbon::setTestNow('2026-12-01 06:00:00');

    ($this->ver)()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('filtros.desde', '2026-12-01')
        ->where('filtros.hasta', '2026-12-01')
        ->where('totales.vigentes.pagos', 0));
});

test('invalid filters are rejected', function (array $filtros, string $campo, string $mensaje) {
    ($this->ver)($filtros)->assertSessionHasErrors([$campo => $mensaje]);
    ($this->exportar)('excel', $filtros)->assertSessionHasErrors([$campo => $mensaje]);
})->with([
    'unknown state' => [['estado' => 'perdida'], 'estado', 'Elige un estado de la lista.'],
    'unknown origin' => [['origen' => 'banco'], 'origen', 'Elige un origen de la lista.'],
    'bad date' => [['desde' => '01/11/2026'], 'desde', 'La fecha inicial no es válida.'],
    'end before start' => [['desde' => '2026-11-10', 'hasta' => '2026-11-01'], 'hasta', 'La fecha final no puede ser anterior a la inicial.'],
    'unknown section' => [['seccion' => 'todas'], 'seccion', 'Elige una sección de la lista.'],
]);

test('a housing unit of another residential cannot be used as filter', function () {
    $ajena = ($this->vivienda)($this->otro, 'Z-01');

    ($this->ver)(['vivienda' => $ajena->id])->assertSessionHasErrors(['vivienda' => 'Elige una vivienda del residencial.']);
    ($this->exportar)('pdf', ['vivienda' => $ajena->id])->assertSessionHasErrors(['vivienda' => 'Elige una vivienda del residencial.']);
});

test('the screen pages 50 transfers at a time while the totals count every result', function () {
    ($this->muchas)(60, '2026-11-15');

    $primera = ($this->props)(($this->ver)());

    expect($primera['transferencias']['data'])->toHaveCount(50)
        ->and($primera['transferencias']['total'])->toBe(64)
        ->and($primera['transferencias']['next_page_url'])->not->toBeNull()
        ->and($primera['totales']['confirmadas'])->toBe(['pagos' => 62, 'monto' => '910.50']);

    $segunda = ($this->props)($this->get($primera['transferencias']['next_page_url']));

    expect($segunda['transferencias']['data'])->toHaveCount(14)
        ->and($segunda['totales']['confirmadas']['pagos'])->toBe(62);
});

test('the reference is shown and the receiving account is never read nor shown', function () {
    $pantalla = json_encode(($this->props)(($this->ver)()), JSON_UNESCAPED_UNICODE);
    $espia = ($this->espia)();

    ($this->exportar)('pdf')->assertOk();
    $excel = json_encode(leerExcel((string) ($this->exportar)('excel')->getContent()), JSON_UNESCAPED_UNICODE);

    foreach ([$pantalla, $espia->html, $excel] as $contenido) {
        expect($contenido)->toContain('REF-1')
            ->toContain('Banco Atlántida')
            ->not->toContain('200-123456-7')
            ->not->toContain('cuenta_receptora')
            ->not->toContain('Cuenta receptora');
    }

    // La consulta tampoco la pide
    $consultas = [];
    DB::listen(function ($consulta) use (&$consultas) {
        $consultas[] = $consulta->sql;
    });

    ($this->exportar)('excel')->assertOk();
    ($this->ver)()->assertOk();

    expect(implode(' ', $consultas))->not->toContain('cuenta_receptora');
});

test('the origin is shown in Spanish on the screen and in both files', function () {
    $espia = ($this->espia)();

    ($this->exportar)('pdf')->assertOk();
    $excel = json_encode(leerExcel((string) ($this->exportar)('excel')->getContent()), JSON_UNESCAPED_UNICODE);

    expect(array_column(($this->props)(($this->ver)())['opciones']['origenes'], 'texto'))->toBe(['Tesorería', 'Portal del residente', 'Migración']);

    foreach ([$espia->html, $excel] as $contenido) {
        expect($contenido)->toContain('Tesorería')->toContain('Portal del residente')->toContain('Migración')
            ->not->toContain('"sistema"')->not->toContain('"migracion"');
    }

    // La base conserva los códigos
    expect(Pago::query()->where('forma_pago', Pago::TRANSFERENCIA)->distinct()->pluck('origen')->sort()->values()->all())->toBe(['migracion', 'portal', 'sistema']);
});

test('the transfers are exported to PDF and Excel with the right type, name and no cache', function () {
    ($this->espia)();

    ($this->exportar)('pdf')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename="transferencias-2026-11-01_2026-11-20.pdf"')
        ->assertHeader('Cache-Control', 'no-store, private');

    ($this->exportar)('excel')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
        ->assertHeader('Content-Disposition', 'attachment; filename="transferencias-2026-11-01_2026-11-20.xlsx"')
        ->assertHeader('Cache-Control', 'no-store, private');

    $this->actingAs($this->tesorero)->get('/reportes/transferencias/exportar/csv')->assertNotFound();
});

test('the real PDF is generated', function () {
    $respuesta = ($this->exportar)('pdf')->assertOk();

    expect(substr((string) $respuesta->getContent(), 0, 4))->toBe('%PDF');
});

test('both files have the same transfers and totals as the screen, with numeric amounts', function () {
    $pantalla = ($this->props)(($this->ver)());
    $sinEfecto = ($this->props)(($this->ver)(['seccion' => 'sin_efecto']))['transferencias']['data'];
    $espia = ($this->espia)();

    ($this->exportar)('pdf')->assertOk();

    expect($espia->reporte->totales)->toBe($pantalla['totales'])
        ->and($espia->reporte->vigentes)->toBe($pantalla['transferencias']['data'])
        ->and($espia->reporte->sinEfecto)->toBe($sinEfecto)
        ->and($espia->html)->toContain('L 450.00')->toContain('L 850.50')->toContain('L 1,079.00');

    $hojas = leerExcel((string) ($this->exportar)('excel')->getContent());

    // toEqual: Excel guarda 600 y 600.0 igual, y las celdas vacías se leen como ''
    expect(array_keys($hojas))->toBe(['Pendientes y confirmadas', 'Rechazadas y anuladas', 'Resumen', 'Filtros', 'Datos del reporte'])
        ->and($hojas['Pendientes y confirmadas'][0])->toBe(['Fecha de pago', 'Vivienda', 'Monto (L)', 'Banco', 'Número de referencia', 'Origen', 'Estado', 'Registrada por', 'Verificada por', 'Verificada el', 'Motivo'])
        ->and(array_column(array_slice($hojas['Pendientes y confirmadas'], 1), 2))->toEqual([250.5, 150, 300, 600])
        ->and($hojas['Pendientes y confirmadas'][4])->toEqual(['2026-11-03', 'A-01', 600, 'Banco Atlántida', 'REF-1', 'Tesorería', 'Confirmado', 'Tomás Tesorero', 'Paula Presidenta', '2026-11-03 14:00', ''])
        ->and($hojas['Rechazadas y anuladas'][1])->toEqual(['2026-11-07', 'A-01', 999, 'Banco Atlántida', 'REF-5', 'Tesorería', 'Anulado', 'Tomás Tesorero', 'Paula Presidenta', '2026-11-20 09:00', 'Registrada dos veces'])
        ->and($hojas['Resumen'])->toEqual([
            ['Estado', 'Transferencias', 'Monto (L)'],
            ['Por verificar', 1, 300],
            ['Reportado', 1, 150],
            ['Confirmado', 2, 850.5],
            ['Rechazado', 1, 80],
            ['Anulado', 1, 999],
            ['Total pendiente', 2, 450],
            ['Total confirmado', 2, 850.5],
            ['Total sin efecto (no suma)', 2, 1079],
        ])
        ->and($hojas['Filtros'])->toBe([
            ['Dato', 'Valor'],
            ['Desde', '2026-11-01'],
            ['Hasta', '2026-11-20'],
            ['Estado', 'Todos'],
            ['Origen', 'Todos'],
            ['Vivienda', 'Todas'],
        ])
        ->and($hojas['Pendientes y confirmadas'][1][2])->toBe(250.5);

    $hojas = leerExcel((string) ($this->exportar)('excel', ['vivienda' => $this->b02->id, 'origen' => Pago::SISTEMA])->getContent());

    expect(array_slice($hojas['Filtros'], 4))->toBe([['Origen', 'Tesorería'], ['Vivienda', 'B-02']]);
});

test('the exported files carry the residential, the user and the Honduras date and time', function () {
    // 05:59 en UTC del 21 todavía es el 20 en Honduras
    Carbon::setTestNow('2026-11-21 05:59:00');

    $espia = ($this->espia)();
    ($this->exportar)('pdf')->assertOk();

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
});

test('each accepted export leaves one audit record and the screen leaves none', function () {
    ($this->ver)(['estado' => Pago::CONFIRMADO])->assertOk();
    ($this->ver)(['seccion' => 'sin_efecto'])->assertOk();

    expect(Auditoria::query()->count())->toBe(0);

    ($this->exportar)('excel', ['origen' => Pago::SISTEMA, 'vivienda' => $this->a01->id, 'seccion' => 'sin_efecto'])->assertOk();

    $registro = Auditoria::query()->sole();

    expect($registro->modulo)->toBe('reportes')
        ->and($registro->accion)->toBe('reporte_exportado')
        ->and($registro->user_id)->toBe($this->tesorero->id)
        ->and($registro->residencial_id)->toBe($this->residencial->id)
        ->and(($this->ordenado)($registro->valor_nuevo))->toBe(($this->ordenado)([
            'reporte' => 'transferencias',
            'formato' => 'excel',
            'filtros' => ['desde' => '2026-11-01', 'hasta' => '2026-11-20', 'estado' => null, 'origen' => 'sistema', 'vivienda_id' => $this->a01->id],
            'registros' => 3,
        ]));
});

test('exporting the PDF alone leaves exactly one audit record', function () {
    ($this->espia)();

    ($this->exportar)('pdf', ['estado' => Pago::CONFIRMADO])->assertOk();

    $registro = Auditoria::query()->sole();

    expect($registro->modulo)->toBe('reportes')
        ->and($registro->accion)->toBe('reporte_exportado')
        ->and($registro->user_id)->toBe($this->tesorero->id)
        ->and($registro->residencial_id)->toBe($this->residencial->id)
        ->and(($this->ordenado)($registro->valor_nuevo))->toBe(($this->ordenado)([
            'reporte' => 'transferencias',
            'formato' => 'pdf',
            'filtros' => ['desde' => '2026-11-01', 'hasta' => '2026-11-20', 'estado' => 'confirmado', 'origen' => null, 'vivienda_id' => null],
            'registros' => 2,
        ]));
});

test('2000 transfers are exported to PDF and Excel and 2001 are rejected while the screen still shows them all', function () {
    ($this->muchas)(2000, '2025-03-15');
    $marzo = ['desde' => '2025-03-01', 'hasta' => '2025-03-31'];

    $espia = ($this->espia)();
    ($this->exportar)('pdf', $marzo)->assertOk();

    expect($espia->llamadas)->toBe(1)
        ->and($espia->reporte->vigentes)->toHaveCount(2000);

    $hojas = leerExcel((string) ($this->exportar)('excel', $marzo)->assertOk()->getContent());

    expect($hojas['Pendientes y confirmadas'])->toHaveCount(2001);

    ($this->muchas)(1, '2025-03-15');

    foreach (['pdf', 'excel'] as $formato) {
        $this->actingAs($this->tesorero)
            ->from(route('reportes.transferencias.index'))
            ->get(route('reportes.transferencias.exportar', ['formato' => $formato, ...$marzo]))
            ->assertRedirect(route('reportes.transferencias.index'))
            ->assertSessionHasErrors(['exportar' => 'Hay más de 2000 registros. Reduce el rango de fechas o agrega filtros para exportar.']);
    }

    $rechazos = Auditoria::query()->where('accion', 'reporte_exportacion_rechazada')->orderBy('id')->get();

    expect($espia->llamadas)->toBe(1)
        ->and($rechazos->pluck('valor_nuevo.formato')->all())->toBe(['pdf', 'excel'])
        ->and($rechazos->pluck('valor_nuevo.registros')->all())->toBe([2001, 2001])
        ->and(Auditoria::query()->where('accion', 'reporte_exportado')->count())->toBe(2);

    // La pantalla no tiene límite: los totales y las páginas cubren las 2001
    $pantalla = ($this->props)(($this->ver)($marzo));

    expect($pantalla['totales']['confirmadas'])->toBe(['pagos' => 2001, 'monto' => '2001.00'])
        ->and($pantalla['transferencias']['total'])->toBe(2001);
});

test('the president and the treasurer can see and export the report, the auditor cannot', function () {
    ($this->espia)();

    foreach ([$this->presidente, $this->tesorero] as $usuario) {
        ($this->ver)([], $usuario)->assertOk();
        ($this->exportar)('pdf', [], $usuario)->assertOk();
    }

    $fiscal = ($this->usuario)('fiscal');

    ($this->ver)([], $fiscal)->assertForbidden();
    ($this->exportar)('pdf', [], $fiscal)->assertForbidden();
    ($this->exportar)('excel', [], $fiscal)->assertForbidden();
});

test('the access needs to see reports and either verify transfers or see the payments', function () {
    ($this->espia)();
    $vocal = ($this->usuario)('vocal');
    $permiso = fn (string $modulo, string $accion) => DB::table('rol_permisos')->insert([
        'residencial_id' => $this->residencial->id,
        'rol_id' => $vocal->rol_id,
        'modulo' => $modulo,
        'accion' => $accion,
    ]);

    // Solo ver reportes no alcanza
    $permiso('reportes', 'ver');
    ($this->ver)([], $vocal)->assertForbidden();
    ($this->exportar)('excel', [], $vocal)->assertForbidden();

    // Ver los cobros completa el acceso
    $permiso('cobros', 'ver');
    ($this->ver)([], $vocal)->assertOk();
    ($this->exportar)('excel', [], $vocal)->assertOk();
});

test('the other roles, accounts without a residential and guests cannot use the report', function () {
    foreach (['pdf', 'excel'] as $formato) {
        $this->get(route('reportes.transferencias.exportar', ['formato' => $formato]))->assertRedirect(route('login'));
    }

    $this->get(route('reportes.transferencias.index'))->assertRedirect(route('login'));

    foreach (['cobrador', 'vocal', 'guardia', Rol::SECRETARIO, Rol::RESIDENTE] as $rol) {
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

test('the technical admin has the access of their full catalog but only for their residential', function () {
    $ajena = ($this->vivienda)($this->otro, 'Z-01');
    ($this->transferencia)(Pago::CONFIRMADO, '2026-11-09', '9999.00', ['vivienda' => $ajena, 'referencia' => 'REF-AJENA']);

    $tecnico = ($this->usuario)(Rol::ADMIN_TECNICO);

    ($this->ver)([], $tecnico)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('totales.confirmadas', ['pagos' => 2, 'monto' => '850.50']));

    $hojas = leerExcel((string) ($this->exportar)('excel', [], $tecnico)->assertOk()->getContent());

    expect(json_encode($hojas))->not->toContain('REF-AJENA');
});

test('the report only includes and counts transfers of the residential of the user', function () {
    $ajena = ($this->vivienda)($this->otro, 'Z-01');
    ($this->transferencia)(Pago::CONFIRMADO, '2026-11-09', '9999.00', ['vivienda' => $ajena, 'referencia' => 'REF-AJENA']);
    ($this->transferencia)(Pago::PENDIENTE_VERIFICACION, '2026-11-09', '8888.00', ['vivienda' => $ajena, 'referencia' => 'REF-AJENA-2']);

    ($this->ver)()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('totales.confirmadas.monto', '850.50')
        ->where('totales.pendientes.monto', '450.00')
        ->where('opciones.viviendas', [['id' => $this->a01->id, 'codigo' => 'A-01'], ['id' => $this->b02->id, 'codigo' => 'B-02']]));

    $hojas = leerExcel((string) ($this->exportar)('excel')->getContent());

    expect(json_encode($hojas))->not->toContain('REF-AJENA')
        ->and(Auditoria::query()->sole()->valor_nuevo['registros'])->toBe(6)
        ->and(Auditoria::query()->sole()->residencial_id)->toBe($this->residencial->id);

    // El tesorero del otro residencial solo ve lo suyo
    ($this->ver)([], ($this->usuario)('tesorero', $this->otro))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('totales.confirmadas', ['pagos' => 1, 'monto' => '9999.00'])
            ->where('totales.pendientes', ['pagos' => 1, 'monto' => '8888.00']));
});

test('the screen and the exports only read: no updates or deletes and a single audit insert', function () {
    $antes = Pago::query()->withoutGlobalScopes()->orderBy('id')->get()->toArray();
    $escrituras = [];

    DB::listen(function ($consulta) use (&$escrituras) {
        if (preg_match('/^\s*(insert|update|delete)\b/i', $consulta->sql) === 1) {
            $escrituras[] = strtolower($consulta->sql);
        }
    });

    ($this->ver)()->assertOk();
    ($this->ver)(['seccion' => 'sin_efecto'])->assertOk();
    ($this->exportar)('excel')->assertOk();

    expect($escrituras)->toHaveCount(1)
        ->and($escrituras[0])->toStartWith('insert into "auditoria"')
        ->and(Pago::query()->withoutGlobalScopes()->orderBy('id')->get()->toArray())->toBe($antes);
});
