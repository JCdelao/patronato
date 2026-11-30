<?php

use Database\Seeders\RolesSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Patronato\Backend\Contratos\GeneradorPdf;
use Patronato\Backend\Reportes\ReporteGastos;
use Patronato\Backend\Services\ReporteGastosService;
use Patronato\Persistencia\Models\Auditoria;
use Patronato\Persistencia\Models\CategoriaFinanciera;
use Patronato\Persistencia\Models\Egreso;
use Patronato\Persistencia\Models\Residencial;
use Patronato\Persistencia\Models\Rol;
use Patronato\Persistencia\Models\User;
use Patronato\Persistencia\Repositorios\InformeFinancieroRepositorio;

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

    $this->categoria = fn (string $nombre, ?Residencial $residencial = null): int => (int) CategoriaFinanciera::query()
        ->withoutGlobalScopes()
        ->where('residencial_id', ($residencial ?? $this->residencial)->id)
        ->where('tipo', CategoriaFinanciera::EGRESO)
        ->where('nombre', $nombre)
        ->value('id');

    $comprobante = 0;

    // Inserta el egreso directo en la tabla, con lo que dejaría el registro de egresos
    $this->gasto = function (string $fecha, string $monto, string $categoria, array $datos = []) use (&$comprobante): int {
        $comprobante++;
        $residencial = $datos['residencial'] ?? $this->residencial;
        $estado = $datos['estado'] ?? Egreso::VIGENTE;

        return DB::table('egresos')->insertGetId([
            'residencial_id' => $residencial->id,
            'categoria_id' => ($this->categoria)($categoria, $residencial),
            'fecha' => $fecha,
            'concepto' => $datos['concepto'] ?? "Gasto {$comprobante}",
            'proveedor' => array_key_exists('proveedor', $datos) ? $datos['proveedor'] : null,
            'monto' => $monto,
            'forma_pago' => $datos['forma_pago'] ?? null,
            'numero_comprobante' => "C-{$comprobante}",
            'factura_path' => $datos['factura'] ?? null,
            'estado' => $estado,
            'motivo_anulacion' => $estado === Egreso::ANULADO ? ($datos['motivo'] ?? 'Registro duplicado') : null,
            'registrado_por' => array_key_exists('registrado_por', $datos) ? $datos['registrado_por'] : $this->tesorero->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    };

    // Noviembre hasta hoy: tres con proveedor, dos sin proveedor y dos anulados
    ($this->gasto)('2026-11-02', '1500.00', 'Vigilancia', ['proveedor' => 'Seguridad Total', 'forma_pago' => 'transferencia', 'factura' => 'facturas/1/secreto-factura.pdf']);
    ($this->gasto)('2026-11-05', '500.25', 'Vigilancia', ['proveedor' => 'Seguridad Total', 'forma_pago' => 'cheque']);
    ($this->gasto)('2026-11-06', '320.00', 'Mantenimiento y reparaciones', ['proveedor' => 'Ferretería López', 'forma_pago' => 'efectivo']);
    ($this->gasto)('2026-11-07', '80.00', 'Mantenimiento y reparaciones', ['registrado_por' => null]);
    ($this->gasto)('2026-11-08', '45.50', 'Vigilancia', ['proveedor' => '   ']);
    ($this->gasto)('2026-11-09', '700.00', 'Mantenimiento y reparaciones', ['proveedor' => 'Ferretería López', 'estado' => Egreso::ANULADO, 'motivo' => 'Registrado dos veces']);
    ($this->gasto)('2026-11-10', '60.00', 'Servicios públicos', ['estado' => Egreso::ANULADO, 'motivo' => 'Monto equivocado']);

    // De octubre: fuera del rango predeterminado
    ($this->gasto)('2026-10-31', '999.00', 'Vigilancia', ['proveedor' => 'Seguridad Total']);

    $this->ver = fn (array $consulta = [], ?User $usuario = null) => $this->actingAs($usuario ?? $this->tesorero)
        ->get(route('reportes.gastos.index', $consulta));

    $this->exportar = fn (string $formato, array $consulta = [], ?User $usuario = null) => $this->actingAs($usuario ?? $this->tesorero)
        ->get(route('reportes.gastos.exportar', ['formato' => $formato, ...$consulta]));

    $this->props = fn ($respuesta): array => $respuesta->viewData('page')['props'];

    $this->clave = fn (string $proveedor): string => ReporteGastosService::clave($proveedor);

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
            public ?ReporteGastos $reporte = null;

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

    // Gastos en bloque de L 1.00 con proveedor
    $this->muchos = fn (int $cantidad, string $fecha, string $estado = Egreso::VIGENTE): bool => collect(range(1, $cantidad))->chunk(500)->every(fn ($bloque) => DB::table('egresos')->insert($bloque->map(fn (): array => [
        'residencial_id' => $this->residencial->id,
        'categoria_id' => ($this->categoria)('Otros gastos'),
        'fecha' => $fecha,
        'concepto' => 'Gasto en bloque',
        'proveedor' => 'Proveedor en bloque',
        'monto' => '1.00',
        'numero_comprobante' => 'B-1',
        'estado' => $estado,
        'motivo_anulacion' => $estado === Egreso::ANULADO ? 'Prueba' : null,
        'created_at' => now(),
        'updated_at' => now(),
    ])->all()));

    $this->resumenNoviembre = [
        'con_proveedor' => [
            'categorias' => [
                ['categoria' => 'Mantenimiento y reparaciones', 'gastos' => 1, 'monto' => '320.00', 'proveedores' => [
                    ['proveedor' => 'Ferretería López', 'gastos' => 1, 'monto' => '320.00'],
                ]],
                ['categoria' => 'Vigilancia', 'gastos' => 2, 'monto' => '2000.25', 'proveedores' => [
                    ['proveedor' => 'Seguridad Total', 'gastos' => 2, 'monto' => '2000.25'],
                ]],
            ],
            'gastos' => 3,
            'monto' => '2320.25',
        ],
        'sin_proveedor' => [
            'categorias' => [
                ['categoria' => 'Mantenimiento y reparaciones', 'gastos' => 1, 'monto' => '80.00', 'proveedores' => []],
                ['categoria' => 'Vigilancia', 'gastos' => 1, 'monto' => '45.50', 'proveedores' => []],
            ],
            'gastos' => 2,
            'monto' => '125.50',
        ],
        'anulados' => [
            'categorias' => [
                ['categoria' => 'Mantenimiento y reparaciones', 'gastos' => 1, 'monto' => '700.00', 'proveedores' => [
                    ['proveedor' => 'Ferretería López', 'gastos' => 1, 'monto' => '700.00'],
                ]],
                ['categoria' => 'Servicios públicos', 'gastos' => 1, 'monto' => '60.00', 'proveedores' => [
                    ['proveedor' => null, 'gastos' => 1, 'monto' => '60.00'],
                ]],
            ],
            'gastos' => 2,
            'monto' => '760.00',
        ],
    ];
});

test('without filters the screen shows the current month with the three sections and the totals of every result', function () {
    ($this->ver)()
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('reportes/gastos')
            ->where('filtros', ['desde' => '2026-11-01', 'hasta' => '2026-11-20', 'categoria' => null, 'proveedor' => null, 'sin_proveedor' => false, 'seccion' => 'vigentes'])
            ->where('resumen', $this->resumenNoviembre)
            ->where('totales', ['vigentes' => ['gastos' => 5, 'monto' => '2445.75'], 'anulados' => ['gastos' => 2, 'monto' => '760.00']]));
});

test('the active totals by category match the financial report and the voided ones never add', function () {
    $resumen = ($this->props)(($this->ver)())['resumen'];

    $this->actingAs($this->tesorero);
    $informe = app(InformeFinancieroRepositorio::class)->totalesPorCategoria('2026-11-01', '2026-11-20')['egresos'];

    $porCategoria = [];

    foreach (['con_proveedor', 'sin_proveedor'] as $seccion) {
        foreach ($resumen[$seccion]['categorias'] as $categoria) {
            $porCategoria[$categoria['categoria']] = ($porCategoria[$categoria['categoria']] ?? 0) + (int) round((float) $categoria['monto'] * 100);
        }
    }

    ksort($porCategoria);

    expect($porCategoria)->toBe(collect($informe)->mapWithKeys(fn (array $fila): array => [$fila['categoria'] => (int) round((float) $fila['total'] * 100)])->sortKeys()->all())
        ->and($porCategoria)->toBe(['Mantenimiento y reparaciones' => 40000, 'Vigilancia' => 204575]);
});

test('null, empty and blank providers made of spaces, tabs or line breaks are «Sin proveedor»', function () {
    foreach ([null, '', '   ', "\t", "\n", "\r\n", " \t \n "] as $proveedor) {
        ($this->gasto)('2026-11-12', '10.00', 'Otros gastos', ['proveedor' => $proveedor]);
    }

    $dia = ['desde' => '2026-11-12', 'hasta' => '2026-11-12'];
    $pantalla = ($this->props)(($this->ver)($dia));

    expect($pantalla['resumen']['con_proveedor']['categorias'])->toBe([])
        ->and($pantalla['resumen']['sin_proveedor']['categorias'])->toBe([['categoria' => 'Otros gastos', 'gastos' => 7, 'monto' => '70.00', 'proveedores' => []]])
        ->and(array_column($pantalla['gastos']['data'], 'proveedor'))->toBe(array_fill(0, 7, null))
        ->and(array_column($pantalla['opciones']['proveedores'], 'texto'))->toBe(['Ferretería López', 'Seguridad Total']);

    // El filtro «Sin proveedor» trae los mismos siete y los dos del mes que no tienen proveedor
    expect(($this->props)(($this->ver)(['sin_proveedor' => 1, ...$dia]))['totales']['vigentes'])->toBe(['gastos' => 7, 'monto' => '70.00'])
        ->and(($this->props)(($this->ver)(['sin_proveedor' => 1]))['totales'])->toBe(['vigentes' => ['gastos' => 9, 'monto' => '195.50'], 'anulados' => ['gastos' => 1, 'monto' => '60.00']]);

    $hojas = leerExcel((string) ($this->exportar)('excel', $dia)->getContent());

    expect(array_column(array_slice($hojas['Detalle'], 1), 2))->toBe(array_fill(0, 7, 'Sin proveedor'));
});

test('providers with text are grouped exactly as they were written, without normalizing them', function () {
    foreach ([' Ferretería López', 'Ferretería López ', 'Ferretería López', "Ferretería\tLópez"] as $proveedor) {
        ($this->gasto)('2026-11-13', '10.00', 'Otros gastos', ['proveedor' => $proveedor]);
    }

    $dia = ['desde' => '2026-11-13', 'hasta' => '2026-11-13'];
    $pantalla = ($this->props)(($this->ver)($dia));
    $proveedores = array_column($pantalla['resumen']['con_proveedor']['categorias'][0]['proveedores'], 'proveedor');

    expect($proveedores)->toHaveCount(4)
        ->and($proveedores)->toEqualCanonicalizing([' Ferretería López', 'Ferretería López ', 'Ferretería López', "Ferretería\tLópez"])
        ->and($pantalla['resumen']['sin_proveedor']['categorias'])->toBe([])
        ->and(array_column($pantalla['gastos']['data'], 'proveedor'))->toEqualCanonicalizing($proveedores)
        ->and(array_column($pantalla['opciones']['proveedores'], 'texto'))->toEqualCanonicalizing([' Ferretería López', 'Ferretería López ', 'Ferretería López', "Ferretería\tLópez", 'Seguridad Total']);

    $espia = ($this->espia)();
    ($this->exportar)('pdf', $dia)->assertOk();

    expect($espia->html)->toContain('<td class="proveedor"> Ferretería López</td>')
        ->toContain('<td class="proveedor">Ferretería López </td>')
        ->toContain('<td class="proveedor">Ferretería López</td>')
        ->toContain("<td class=\"proveedor\">Ferretería\tLópez</td>");

    $hojas = leerExcel((string) ($this->exportar)('excel', $dia)->getContent());

    expect(array_column(array_slice($hojas['Detalle'], 1), 2))->toEqualCanonicalizing($proveedores)
        ->and(array_column(array_filter($hojas['Resumen'], fn (array $fila): bool => $fila[0] === 'Por categoría y proveedor' && $fila[1] === 'Otros gastos' && $fila[2] !== 'Subtotal de la categoría'), 2))->toEqualCanonicalizing($proveedores);
});

test('the provider filter uses the exact text of its key even when it has surrounding spaces', function () {
    ($this->gasto)('2026-11-13', '11.00', 'Otros gastos', ['proveedor' => 'Ferretería López ']);
    ($this->gasto)('2026-11-13', '22.00', 'Otros gastos', ['proveedor' => ' Ferretería López']);

    $clave = ($this->clave)('Ferretería López ');

    // La clave no tiene espacios, así que el middleware que recorta textos no la cambia
    expect($clave)->toMatch('/^[A-Za-z0-9_-]+$/');

    ($this->ver)(['proveedor' => $clave])->assertInertia(fn (AssertableInertia $page) => $page
        ->where('filtros.proveedor', $clave)
        ->where('totales.vigentes', ['gastos' => 1, 'monto' => '11.00'])
        ->where('gastos.data.0.proveedor', 'Ferretería López '));

    // Sin los espacios es otro proveedor: el gasto de 320.00 y el anulado de 700.00
    ($this->ver)(['proveedor' => ($this->clave)('Ferretería López')])->assertInertia(fn (AssertableInertia $page) => $page
        ->where('totales.vigentes', ['gastos' => 1, 'monto' => '320.00'])
        ->where('totales.anulados', ['gastos' => 1, 'monto' => '700.00']));

    $espia = ($this->espia)();
    ($this->exportar)('pdf', ['proveedor' => $clave])->assertOk();

    expect($espia->reporte->filtros['proveedor'])->toBe('Ferretería López ')
        ->and($espia->html)->toContain('<span class="proveedor">Ferretería López </span>')
        ->and(($this->ordenado)(Auditoria::query()->sole()->valor_nuevo['filtros']))->toBe(($this->ordenado)([
            'desde' => '2026-11-01',
            'hasta' => '2026-11-20',
            'categoria_id' => null,
            'proveedor' => 'Ferretería López ',
            'sin_proveedor' => false,
        ]));

    $hojas = leerExcel((string) ($this->exportar)('excel', ['proveedor' => $clave])->getContent());

    expect($hojas['Filtros'][4])->toBe(['Proveedor', 'Ferretería López '])
        ->and($hojas['Detalle'])->toHaveCount(2);
});

test('invalid or foreign provider keys are rejected, and so is mixing a provider with «Sin proveedor»', function () {
    ($this->gasto)('2026-11-09', '9999.00', 'Vigilancia', ['proveedor' => 'Solo del otro', 'residencial' => $this->otro]);

    $claves = [
        'malformed' => 'no es*una clave',
        'raw text' => 'Ferretería López',
        'padding' => ($this->clave)('Seguridad Total').'=',
        'unknown provider' => ($this->clave)('Nadie'),
        'blank provider' => ($this->clave)('   '),
        'other residential' => ($this->clave)('Solo del otro'),
        'too long' => ($this->clave)(str_repeat('a', 151)),
        'not utf-8' => ($this->clave)("\xFF\xFE"),
    ];

    foreach ($claves as $clave) {
        ($this->ver)(['proveedor' => $clave])->assertSessionHasErrors(['proveedor' => 'Elige un proveedor de la lista.']);
        ($this->exportar)('excel', ['proveedor' => $clave])->assertSessionHasErrors(['proveedor' => 'Elige un proveedor de la lista.']);
    }

    $mezcla = ['proveedor' => ($this->clave)('Seguridad Total'), 'sin_proveedor' => 1];

    ($this->ver)($mezcla)->assertSessionHasErrors(['proveedor' => 'Elige un proveedor o «Sin proveedor», no los dos.']);
    ($this->exportar)('pdf', $mezcla)->assertSessionHasErrors(['proveedor' => 'Elige un proveedor o «Sin proveedor», no los dos.']);

    expect(Auditoria::query()->count())->toBe(0);
});

test('invalid filters are rejected', function (array $filtros, string $campo, string $mensaje) {
    ($this->ver)($filtros)->assertSessionHasErrors([$campo => $mensaje]);
    ($this->exportar)('excel', $filtros)->assertSessionHasErrors([$campo => $mensaje]);
})->with([
    'unknown category' => [['categoria' => 999999], 'categoria', 'Elige una categoría de la lista.'],
    'text category' => [['categoria' => 'vigilancia'], 'categoria', 'Elige una categoría de la lista.'],
    'bad date' => [['desde' => '01/11/2026'], 'desde', 'La fecha inicial no es válida.'],
    'end before start' => [['desde' => '2026-11-10', 'hasta' => '2026-11-01'], 'hasta', 'La fecha final no puede ser anterior a la inicial.'],
    'unknown section' => [['seccion' => 'todas'], 'seccion', 'Elige una sección de la lista.'],
    'bad without provider' => [['sin_proveedor' => 'quizas'], 'sin_proveedor', 'El filtro «Sin proveedor» no es válido.'],
]);

test('an income category or a category of another residential cannot be used as filter', function () {
    $ingreso = (int) CategoriaFinanciera::query()->withoutGlobalScopes()->where('residencial_id', $this->residencial->id)->where('tipo', CategoriaFinanciera::INGRESO)->value('id');
    $ajena = ($this->categoria)('Vigilancia', $this->otro);

    foreach ([$ingreso, $ajena] as $categoria) {
        ($this->ver)(['categoria' => $categoria])->assertSessionHasErrors(['categoria' => 'Elige una categoría de la lista.']);
        ($this->exportar)('pdf', ['categoria' => $categoria])->assertSessionHasErrors(['categoria' => 'Elige una categoría de la lista.']);
    }
});

test('the category filter accepts inactive categories and lists every expense category of the residential', function () {
    $servicios = ($this->categoria)('Servicios públicos');
    DB::table('categorias_financieras')->where('id', $servicios)->update(['activa' => false]);

    $pantalla = ($this->props)(($this->ver)(['categoria' => $servicios]));

    expect($pantalla['opciones']['categorias'])->toHaveCount(6)
        ->and(collect($pantalla['opciones']['categorias'])->firstWhere('id', $servicios))->toBe(['id' => $servicios, 'nombre' => 'Servicios públicos', 'activa' => false])
        ->and($pantalla['totales'])->toBe(['vigentes' => ['gastos' => 0, 'monto' => '0.00'], 'anulados' => ['gastos' => 1, 'monto' => '60.00']]);

    ($this->ver)(['categoria' => ($this->categoria)('Vigilancia')])->assertInertia(fn (AssertableInertia $page) => $page
        ->where('resumen.con_proveedor.categorias.0.categoria', 'Vigilancia')
        ->where('resumen.sin_proveedor.categorias', [['categoria' => 'Vigilancia', 'gastos' => 1, 'monto' => '45.50', 'proveedores' => []]])
        ->where('totales.vigentes', ['gastos' => 3, 'monto' => '2045.75']));

    $hojas = leerExcel((string) ($this->exportar)('excel', ['categoria' => $servicios])->getContent());

    expect($hojas['Filtros'][3])->toBe(['Categoría', 'Servicios públicos']);
});

test('the detail has two tabs of 50 expenses while the summary and totals count every result and the screen audits nothing', function () {
    ($this->muchos)(60, '2026-11-15');

    $primera = ($this->props)(($this->ver)());

    expect($primera['gastos']['data'])->toHaveCount(50)
        ->and($primera['gastos']['total'])->toBe(65)
        ->and(array_unique(array_column($primera['gastos']['data'], 'estado')))->toBe([Egreso::VIGENTE])
        ->and($primera['totales']['vigentes'])->toBe(['gastos' => 65, 'monto' => '2505.75']);

    $segunda = ($this->props)($this->get($primera['gastos']['next_page_url']));

    expect($segunda['gastos']['data'])->toHaveCount(15)
        ->and($segunda['totales']['vigentes']['gastos'])->toBe(65);

    $anulados = ($this->props)(($this->ver)(['seccion' => 'anulados']));

    expect(array_column($anulados['gastos']['data'], 'monto'))->toBe(['60.00', '700.00'])
        ->and(array_column($anulados['gastos']['data'], 'motivo_anulacion'))->toBe(['Monto equivocado', 'Registrado dos veces'])
        ->and($anulados['filtros']['seccion'])->toBe('anulados')
        ->and($anulados['resumen'])->toBe($primera['resumen'])
        ->and(Auditoria::query()->count())->toBe(0);
});

test('the detail shows only whether there is an invoice and who registered it, never the invoice path', function () {
    $pantalla = ($this->props)(($this->ver)());
    $filas = collect($pantalla['gastos']['data'])->keyBy('numero_comprobante');

    expect($filas['C-1'])->toBe([
        'id' => $filas['C-1']['id'],
        'fecha' => '2026-11-02',
        'categoria' => 'Vigilancia',
        'proveedor' => 'Seguridad Total',
        'concepto' => 'Gasto 1',
        'numero_comprobante' => 'C-1',
        'forma_pago' => 'transferencia',
        'forma_pago_texto' => 'Transferencia',
        'monto' => '1500.00',
        'estado' => Egreso::VIGENTE,
        'estado_texto' => 'Vigente',
        'factura' => true,
        'registrado_por' => 'Tomás Tesorero',
        'motivo_anulacion' => null,
    ])
        ->and($filas['C-2']['factura'])->toBeFalse()
        ->and($filas['C-4']['registrado_por'])->toBeNull();

    $espia = ($this->espia)();
    ($this->exportar)('pdf')->assertOk();
    $hojas = leerExcel((string) ($this->exportar)('excel')->getContent());

    expect(array_column(array_slice($hojas['Detalle'], 1), 8))->toBe(['No', 'No', 'No', 'No', 'Sí', 'No', 'No'])
        ->and(array_column(array_slice($hojas['Detalle'], 1), 9))->toEqual(['Tomás Tesorero', '', 'Tomás Tesorero', 'Tomás Tesorero', 'Tomás Tesorero', 'Tomás Tesorero', 'Tomás Tesorero']);

    foreach ([json_encode($pantalla, JSON_UNESCAPED_UNICODE), $espia->html, json_encode($hojas, JSON_UNESCAPED_UNICODE)] as $contenido) {
        expect($contenido)->not->toContain('secreto-factura')->not->toContain('facturas/')->not->toContain('factura_path');
    }
});

test('the payment method is only a column with the same names as the screen and is never a filter', function () {
    $todos = ($this->props)(($this->ver)());
    $conForma = ($this->props)(($this->ver)(['forma_pago' => 'cheque']));

    expect(collect($todos['gastos']['data'])->pluck('forma_pago_texto', 'numero_comprobante')->sortKeys()->all())->toBe([
        'C-1' => 'Transferencia',
        'C-2' => 'Cheque',
        'C-3' => 'Efectivo',
        'C-4' => null,
        'C-5' => null,
    ])
        ->and($conForma['totales'])->toBe($todos['totales'])
        ->and($conForma['filtros'])->not->toHaveKey('forma_pago');

    ($this->exportar)('excel', ['forma_pago' => 'cheque'])->assertOk();

    expect(Auditoria::query()->sole()->valor_nuevo['filtros'])->not->toHaveKey('forma_pago')
        ->and(Auditoria::query()->sole()->valor_nuevo['registros'])->toBe(7);
});

test('the expenses are exported to PDF and Excel with the right type, name and no cache', function () {
    ($this->espia)();

    ($this->exportar)('pdf')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename="gastos-2026-11-01_2026-11-20.pdf"')
        ->assertHeader('Cache-Control', 'no-store, private');

    ($this->exportar)('excel')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
        ->assertHeader('Content-Disposition', 'attachment; filename="gastos-2026-11-01_2026-11-20.xlsx"')
        ->assertHeader('Cache-Control', 'no-store, private');

    $this->actingAs($this->tesorero)->get('/reportes/gastos/exportar/csv')->assertNotFound();
});

test('the real PDF is generated', function () {
    $respuesta = ($this->exportar)('pdf')->assertOk();

    expect(substr((string) $respuesta->getContent(), 0, 4))->toBe('%PDF');
});

test('the PDF has only the summary and the Excel has the summary, the detail and the filters, both as on the screen', function () {
    $pantalla = ($this->props)(($this->ver)());
    $anulados = ($this->props)(($this->ver)(['seccion' => 'anulados']))['gastos']['data'];
    $espia = ($this->espia)();

    ($this->exportar)('pdf')->assertOk();

    expect($espia->reporte->resumen)->toBe($pantalla['resumen'])
        ->and($espia->reporte->totales)->toBe($pantalla['totales'])
        ->and($espia->reporte->detalle)->toBe([])
        ->and($espia->html)->toContain('Por categoría y proveedor')->toContain('Sin proveedor')->toContain('Anulados (no suman)')
        ->toContain('Subtotal de Vigilancia')->toContain('L 2,000.25')->toContain('L 2,445.75')->toContain('L 760.00')
        ->not->toContain('Gasto 1');

    $hojas = leerExcel((string) ($this->exportar)('excel')->getContent());

    // toEqual: Excel guarda 320 y 320.0 igual, y las celdas vacías se leen como ''
    expect(array_keys($hojas))->toBe(['Resumen', 'Detalle', 'Filtros', 'Datos del reporte'])
        ->and($hojas['Resumen'])->toEqual([
            ['Sección', 'Categoría', 'Proveedor', 'Gastos', 'Monto (L)'],
            ['Por categoría y proveedor', 'Mantenimiento y reparaciones', 'Ferretería López', 1, 320],
            ['Por categoría y proveedor', 'Mantenimiento y reparaciones', 'Subtotal de la categoría', 1, 320],
            ['Por categoría y proveedor', 'Vigilancia', 'Seguridad Total', 2, 2000.25],
            ['Por categoría y proveedor', 'Vigilancia', 'Subtotal de la categoría', 2, 2000.25],
            ['Por categoría y proveedor', 'Total de la sección', '', 3, 2320.25],
            ['Sin proveedor', 'Mantenimiento y reparaciones', 'Sin proveedor', 1, 80],
            ['Sin proveedor', 'Vigilancia', 'Sin proveedor', 1, 45.5],
            ['Sin proveedor', 'Total de la sección', '', 2, 125.5],
            ['Anulados (no suman)', 'Mantenimiento y reparaciones', 'Ferretería López', 1, 700],
            ['Anulados (no suman)', 'Mantenimiento y reparaciones', 'Subtotal de la categoría', 1, 700],
            ['Anulados (no suman)', 'Servicios públicos', 'Sin proveedor', 1, 60],
            ['Anulados (no suman)', 'Servicios públicos', 'Subtotal de la categoría', 1, 60],
            ['Anulados (no suman)', 'Total de la sección', '', 2, 760],
            ['Total vigente', '', '', 5, 2445.75],
            ['Total anulado (no suma)', '', '', 2, 760],
        ])
        ->and($hojas['Detalle'][0])->toBe(['Fecha', 'Categoría', 'Proveedor', 'Concepto', 'N.º comprobante', 'Forma de pago', 'Monto (L)', 'Estado', 'Factura', 'Registrado por', 'Motivo de anulación'])
        // Vigentes primero, del más reciente al más antiguo, y después los anulados
        ->and(array_column(array_slice($hojas['Detalle'], 1), 4))->toBe([...array_column($pantalla['gastos']['data'], 'numero_comprobante'), ...array_column($anulados, 'numero_comprobante')])
        ->and($hojas['Detalle'][5])->toEqual(['2026-11-02', 'Vigilancia', 'Seguridad Total', 'Gasto 1', 'C-1', 'Transferencia', 1500, 'Vigente', 'Sí', 'Tomás Tesorero', ''])
        ->and($hojas['Detalle'][6])->toEqual(['2026-11-10', 'Servicios públicos', 'Sin proveedor', 'Gasto 7', 'C-7', '', 60, 'Anulado', 'No', 'Tomás Tesorero', 'Monto equivocado'])
        ->and($hojas['Detalle'][5][6])->toBe(1500)
        ->and($hojas['Filtros'])->toBe([
            ['Dato', 'Valor'],
            ['Desde', '2026-11-01'],
            ['Hasta', '2026-11-20'],
            ['Categoría', 'Todas'],
            ['Proveedor', 'Todos'],
        ]);

    $hojas = leerExcel((string) ($this->exportar)('excel', ['sin_proveedor' => 1])->getContent());

    expect($hojas['Filtros'][4])->toBe(['Proveedor', 'Sin proveedor']);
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

test('the default range starts at midnight of the first day in Honduras', function () {
    // 05:59 en UTC del 1 de diciembre todavía es 30 de noviembre en Honduras
    Carbon::setTestNow('2026-12-01 05:59:00');

    ($this->ver)()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('filtros.desde', '2026-11-01')
        ->where('filtros.hasta', '2026-11-30')
        ->where('totales.vigentes.gastos', 5));

    // A las 06:00 en UTC ya es 1 de diciembre en Honduras
    Carbon::setTestNow('2026-12-01 06:00:00');

    ($this->ver)()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('filtros.desde', '2026-12-01')
        ->where('filtros.hasta', '2026-12-01')
        ->where('totales.vigentes.gastos', 0));
});

test('each accepted export leaves one audit record with the filters and the screen leaves none', function () {
    ($this->ver)()->assertOk();
    ($this->ver)(['seccion' => 'anulados'])->assertOk();

    expect(Auditoria::query()->count())->toBe(0);

    $vigilancia = ($this->categoria)('Vigilancia');
    ($this->exportar)('excel', ['categoria' => $vigilancia, 'sin_proveedor' => 1, 'seccion' => 'anulados'])->assertOk();

    $registro = Auditoria::query()->sole();

    expect($registro->modulo)->toBe('reportes')
        ->and($registro->accion)->toBe('reporte_exportado')
        ->and($registro->user_id)->toBe($this->tesorero->id)
        ->and($registro->residencial_id)->toBe($this->residencial->id)
        ->and(($this->ordenado)($registro->valor_nuevo))->toBe(($this->ordenado)([
            'reporte' => 'gastos',
            'formato' => 'excel',
            'filtros' => ['desde' => '2026-11-01', 'hasta' => '2026-11-20', 'categoria_id' => $vigilancia, 'proveedor' => null, 'sin_proveedor' => true],
            'registros' => 1,
        ]));
});

test('exporting the PDF alone leaves exactly one audit record', function () {
    ($this->espia)();

    ($this->exportar)('pdf', ['proveedor' => ($this->clave)('Seguridad Total')])->assertOk();

    $registro = Auditoria::query()->sole();

    expect($registro->accion)->toBe('reporte_exportado')
        ->and(($this->ordenado)($registro->valor_nuevo))->toBe(($this->ordenado)([
            'reporte' => 'gastos',
            'formato' => 'pdf',
            'filtros' => ['desde' => '2026-11-01', 'hasta' => '2026-11-20', 'categoria_id' => null, 'proveedor' => 'Seguridad Total', 'sin_proveedor' => false],
            'registros' => 2,
        ]));
});

test('2000 individual expenses, active and voided, are exported and 2001 are rejected while the screen still shows them all', function () {
    ($this->muchos)(1999, '2025-03-15');
    ($this->muchos)(1, '2025-03-16', Egreso::ANULADO);
    $marzo = ['desde' => '2025-03-01', 'hasta' => '2025-03-31'];

    $espia = ($this->espia)();
    ($this->exportar)('pdf', $marzo)->assertOk();

    expect($espia->llamadas)->toBe(1)
        ->and($espia->reporte->totales['vigentes']['gastos'])->toBe(1999);

    $hojas = leerExcel((string) ($this->exportar)('excel', $marzo)->assertOk()->getContent());

    expect($hojas['Detalle'])->toHaveCount(2001);

    ($this->muchos)(1, '2025-03-17', Egreso::ANULADO);

    foreach (['pdf', 'excel'] as $formato) {
        $this->actingAs($this->tesorero)
            ->from(route('reportes.gastos.index'))
            ->get(route('reportes.gastos.exportar', ['formato' => $formato, ...$marzo]))
            ->assertRedirect(route('reportes.gastos.index'))
            ->assertSessionHasErrors(['exportar' => 'Hay más de 2000 registros. Reduce el rango de fechas o agrega filtros para exportar.']);
    }

    $rechazos = Auditoria::query()->where('accion', 'reporte_exportacion_rechazada')->orderBy('id')->get();

    expect($espia->llamadas)->toBe(1)
        ->and($rechazos->pluck('valor_nuevo.formato')->all())->toBe(['pdf', 'excel'])
        ->and($rechazos->pluck('valor_nuevo.registros')->all())->toBe([2001, 2001])
        ->and(Auditoria::query()->where('accion', 'reporte_exportado')->count())->toBe(2);

    // La pantalla no tiene límite: los totales y las páginas cubren los 2001
    $pantalla = ($this->props)(($this->ver)($marzo));

    expect($pantalla['totales'])->toBe(['vigentes' => ['gastos' => 1999, 'monto' => '1999.00'], 'anulados' => ['gastos' => 2, 'monto' => '2.00']])
        ->and($pantalla['gastos']['total'])->toBe(1999);
});

test('the president, the treasurer and the auditor can see and export the report', function () {
    ($this->espia)();

    foreach ([($this->usuario)(Rol::PRESIDENTE), $this->tesorero, ($this->usuario)('fiscal')] as $usuario) {
        ($this->ver)([], $usuario)->assertOk();
        ($this->exportar)('pdf', [], $usuario)->assertOk();
        ($this->exportar)('excel', [], $usuario)->assertOk();
    }
});

test('the access needs to see reports and to see the income and expenses', function () {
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

    $permiso('tesoreria', 'ver');
    ($this->ver)([], $vocal)->assertOk();
    ($this->exportar)('excel', [], $vocal)->assertOk();

    // Ver los ingresos y egresos sin ver reportes tampoco alcanza
    $cobrador = ($this->usuario)('cobrador');
    DB::table('rol_permisos')->insert(['residencial_id' => $this->residencial->id, 'rol_id' => $cobrador->rol_id, 'modulo' => 'tesoreria', 'accion' => 'ver']);

    ($this->ver)([], $cobrador)->assertForbidden();
    ($this->exportar)('pdf', [], $cobrador)->assertForbidden();
});

test('the other roles, accounts without a residential and guests cannot use the report', function () {
    foreach (['pdf', 'excel'] as $formato) {
        $this->get(route('reportes.gastos.exportar', ['formato' => $formato]))->assertRedirect(route('login'));
    }

    $this->get(route('reportes.gastos.index'))->assertRedirect(route('login'));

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
    ($this->gasto)('2026-11-09', '9999.00', 'Vigilancia', ['proveedor' => 'Proveedor ajeno', 'residencial' => $this->otro]);

    $tecnico = ($this->usuario)(Rol::ADMIN_TECNICO);

    ($this->ver)([], $tecnico)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('totales.vigentes', ['gastos' => 5, 'monto' => '2445.75']));

    $hojas = leerExcel((string) ($this->exportar)('excel', [], $tecnico)->assertOk()->getContent());

    expect(json_encode($hojas, JSON_UNESCAPED_UNICODE))->not->toContain('Proveedor ajeno');
});

test('the report only includes, lists and counts expenses of the residential of the user', function () {
    ($this->gasto)('2026-11-09', '9999.00', 'Vigilancia', ['proveedor' => 'Proveedor ajeno', 'residencial' => $this->otro]);
    ($this->gasto)('2026-11-09', '8888.00', 'Vigilancia', ['residencial' => $this->otro, 'estado' => Egreso::ANULADO]);

    ($this->ver)()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('resumen', $this->resumenNoviembre)
        ->where('opciones.proveedores', [
            ['clave' => ($this->clave)('Ferretería López'), 'texto' => 'Ferretería López'],
            ['clave' => ($this->clave)('Seguridad Total'), 'texto' => 'Seguridad Total'],
        ])
        ->where('opciones.categorias', fn ($categorias) => collect($categorias)->pluck('id')->diff(CategoriaFinanciera::query()->withoutGlobalScopes()->where('residencial_id', $this->residencial->id)->pluck('id'))->isEmpty()));

    $hojas = leerExcel((string) ($this->exportar)('excel')->getContent());

    expect(json_encode($hojas, JSON_UNESCAPED_UNICODE))->not->toContain('Proveedor ajeno')->not->toContain('9999')
        ->and(Auditoria::query()->sole()->valor_nuevo['registros'])->toBe(7)
        ->and(Auditoria::query()->sole()->residencial_id)->toBe($this->residencial->id);

    // El tesorero del otro residencial solo ve lo suyo
    ($this->ver)([], ($this->usuario)('tesorero', $this->otro))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('totales', ['vigentes' => ['gastos' => 1, 'monto' => '9999.00'], 'anulados' => ['gastos' => 1, 'monto' => '8888.00']])
            ->where('opciones.proveedores', [['clave' => ($this->clave)('Proveedor ajeno'), 'texto' => 'Proveedor ajeno']]));
});

test('the screen and the exports only read: no updates or deletes and a single audit insert', function () {
    $antes = DB::table('egresos')->orderBy('id')->get()->toArray();
    $escrituras = [];

    DB::listen(function ($consulta) use (&$escrituras) {
        if (preg_match('/^\s*(insert|update|delete)\b/i', $consulta->sql) === 1) {
            $escrituras[] = strtolower($consulta->sql);
        }
    });

    ($this->ver)()->assertOk();
    ($this->ver)(['seccion' => 'anulados'])->assertOk();
    ($this->exportar)('excel')->assertOk();

    expect($escrituras)->toHaveCount(1)
        ->and($escrituras[0])->toStartWith('insert into "auditoria"')
        ->and(DB::table('egresos')->orderBy('id')->get()->toArray())->toEqual($antes);
});
