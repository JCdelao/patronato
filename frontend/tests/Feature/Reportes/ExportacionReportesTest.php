<?php

use Database\Seeders\RolesSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Patronato\Backend\Contratos\GeneradorHojaCalculo;
use Patronato\Backend\Reportes\EncabezadoReporte;
use Patronato\Backend\Services\ExportacionReportesService;
use Patronato\Persistencia\Models\Auditoria;
use Patronato\Persistencia\Models\Residencial;
use Patronato\Persistencia\Models\Rol;
use Patronato\Persistencia\Models\User;
use Patronato\Persistencia\Repositorios\AuditoriaRepositorio;

beforeEach(function () {
    // 15:00 en UTC son las 09:00 en Honduras
    Carbon::setTestNow('2026-11-20 15:00:00');

    $this->seed(RolesSeeder::class);

    $this->residencial = Residencial::query()->create(['nombre' => 'Las Palmas']);
    $this->otro = Residencial::query()->create(['nombre' => 'Otro residencial']);

    $this->usuario = fn (string $rol, ?Residencial $residencial = null, string $nombre = 'Ana Tesorera'): User => User::factory()->create([
        'name' => $nombre,
        'residencial_id' => ($residencial ?? $this->residencial)->id,
        'rol_id' => (int) Rol::query()->where('codigo', $rol)->value('id'),
    ]);

    $this->tesorero = ($this->usuario)('tesorero');

    $this->servicio = fn (): ExportacionReportesService => app(ExportacionReportesService::class);

    $this->filtros = ['desde' => '2026-11-01', 'hasta' => '2026-11-20', 'cobrador' => 7, 'solo_urgentes' => false, 'vivienda' => null];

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

test('the header carries the residencial, the user and the Honduras date and time', function () {
    // 03:30 del 1 de diciembre en UTC todavía es 30 de noviembre en Honduras
    Carbon::setTestNow('2026-12-01 03:30:00');

    $encabezado = ($this->servicio)()->encabezado($this->tesorero);

    expect($encabezado->residencial)->toBe('Las Palmas')
        ->and($encabezado->generadoPor)->toBe('Ana Tesorera')
        ->and($encabezado->generadoEn)->toBe('2026-11-30 21:30')
        ->and($encabezado->filas())->toBe([
            ['Residencial', 'Las Palmas'],
            ['Generado por', 'Ana Tesorera'],
            ['Fecha y hora de generación', '2026-11-30 21:30 (hora de Honduras)'],
        ]);
});

test('the header always takes the residencial of the user who exports', function () {
    $ajeno = ($this->usuario)('tesorero', $this->otro, 'Luis Ajeno');

    expect(($this->servicio)()->encabezado($ajeno)->residencial)->toBe('Otro residencial')
        ->and(($this->servicio)()->encabezado($this->tesorero)->residencial)->toBe('Las Palmas');
});

test('a user without residencial cannot export and nothing is audited', function () {
    $sinResidencial = User::factory()->create(['residencial_id' => null, 'rol_id' => null]);

    expect(fn () => ($this->servicio)()->encabezado($sinResidencial))->toThrow(LogicException::class)
        ->and(fn () => ($this->servicio)()->exportar($sinResidencial, 'cobros', 'pdf', [], 1, fn (): string => 'archivo'))->toThrow(LogicException::class)
        ->and(Auditoria::query()->count())->toBe(0);
});

test('exactly 2000 records pass the limit without writing to the audit', function () {
    ($this->servicio)()->comprobarLimite($this->tesorero, 'cobros', 'excel', $this->filtros, 2000);

    expect(ExportacionReportesService::MAXIMO_REGISTROS)->toBe(2000)
        ->and(Auditoria::query()->count())->toBe(0);
});

test('2001 records are rejected before generating the file and the attempt is audited', function () {
    $generado = false;

    try {
        ($this->servicio)()->exportar($this->tesorero, 'cobros', 'pdf', $this->filtros, 2001, function () use (&$generado): string {
            $generado = true;

            return 'archivo';
        });
        $this->fail('Se esperaba el rechazo por el límite');
    } catch (ValidationException $error) {
        expect($error->errors())->toBe(['exportar' => ['Hay más de 2000 registros. Reduce el rango de fechas o agrega filtros para exportar.']]);
    }

    $registro = Auditoria::query()->sole();

    expect($generado)->toBeFalse()
        ->and($registro->modulo)->toBe('reportes')
        ->and($registro->accion)->toBe('reporte_exportacion_rechazada')
        ->and($registro->residencial_id)->toBe($this->residencial->id)
        ->and($registro->user_id)->toBe($this->tesorero->id)
        ->and($registro->entidad)->toBe('residenciales')
        ->and($registro->entidad_id)->toBe($this->residencial->id)
        ->and($registro->motivo)->toBe('Supera el máximo de registros por archivo')
        ->and(($this->ordenado)($registro->valor_nuevo))->toBe(($this->ordenado)([
            'reporte' => 'cobros',
            'formato' => 'pdf',
            'filtros' => $this->filtros,
            'registros' => 2001,
            'maximo' => 2000,
        ]));
});

test('the limit applies the same to Excel', function () {
    expect(fn () => ($this->servicio)()->exportar($this->tesorero, 'cobros', 'excel', [], 2001, fn (): string => 'archivo'))
        ->toThrow(ValidationException::class);

    expect(Auditoria::query()->sole()->valor_nuevo['formato'])->toBe('excel');
});

test('a successful export returns the file and leaves a single audit record', function () {
    $llamadas = 0;

    $contenido = ($this->servicio)()->exportar($this->tesorero, 'recaudacion', 'excel', $this->filtros, 2000, function () use (&$llamadas): string {
        $llamadas++;

        return 'contenido del archivo';
    });

    $registro = Auditoria::query()->sole();

    expect($contenido)->toBe('contenido del archivo')
        ->and($llamadas)->toBe(1)
        ->and($registro->modulo)->toBe('reportes')
        ->and($registro->accion)->toBe('reporte_exportado')
        ->and($registro->residencial_id)->toBe($this->residencial->id)
        ->and($registro->user_id)->toBe($this->tesorero->id)
        ->and($registro->entidad)->toBe('residenciales')
        ->and($registro->entidad_id)->toBe($this->residencial->id)
        ->and($registro->motivo)->toBeNull()
        ->and($registro->valor_anterior)->toBeNull()
        ->and(($this->ordenado)($registro->valor_nuevo))->toBe(($this->ordenado)([
            'reporte' => 'recaudacion',
            'formato' => 'excel',
            'filtros' => $this->filtros,
            'registros' => 2000,
        ]));
});

test('the audit keeps only simple filter values and never the file content', function () {
    ($this->servicio)()->exportar($this->tesorero, 'cobros', 'pdf', [
        'desde' => '2026-11-01',
        'ids' => [1, 2, 3],
        'usuario' => $this->tesorero,
        'monto' => 10.5,
    ], 3, fn (): string => 'CONTENIDO-SECRETO');

    $registro = Auditoria::query()->sole();

    expect($registro->valor_nuevo['filtros'])->toBe(['desde' => '2026-11-01', 'monto' => 10.5])
        ->and(json_encode($registro->valor_nuevo))->not->toContain('CONTENIDO-SECRETO');
});

test('the file is not delivered when the audit cannot be written', function () {
    $this->mock(AuditoriaRepositorio::class)
        ->shouldReceive('registrar')
        ->andThrow(new RuntimeException('Sin auditoría'));

    $entregado = null;

    expect(function () use (&$entregado) {
        $entregado = ($this->servicio)()->exportar($this->tesorero, 'cobros', 'pdf', [], 5, fn (): string => 'archivo');
    })->toThrow(RuntimeException::class, 'Sin auditoría');

    expect($entregado)->toBeNull();
});

test('each export is audited in the residencial of whoever exports', function () {
    $ajeno = ($this->usuario)('tesorero', $this->otro, 'Luis Ajeno');

    ($this->servicio)()->registrar($this->tesorero, 'cobros', 'pdf', [], 1);
    ($this->servicio)()->registrar($ajeno, 'cobros', 'pdf', [], 1);

    $registros = Auditoria::query()->orderBy('id')->get();

    expect($registros->pluck('residencial_id')->all())->toBe([$this->residencial->id, $this->otro->id])
        ->and($registros->pluck('entidad_id')->all())->toBe([$this->residencial->id, $this->otro->id])
        ->and($registros->pluck('user_id')->all())->toBe([$this->tesorero->id, $ajeno->id]);
});

test('the technical administrator exports only within their own residencial', function () {
    $tecnico = ($this->usuario)(Rol::ADMIN_TECNICO, null, 'Técnico');

    $encabezado = ($this->servicio)()->encabezado($tecnico);
    ($this->servicio)()->registrar($tecnico, 'cobros', 'excel', [], 1);

    expect($encabezado->residencial)->toBe('Las Palmas')
        ->and(Auditoria::query()->sole()->residencial_id)->toBe($this->residencial->id);
});

test('an export only reads: its single write is the audit insert', function () {
    $consultas = [];
    DB::listen(function ($consulta) use (&$consultas) {
        $consultas[] = strtolower($consulta->sql);
    });

    ($this->servicio)()->exportar($this->tesorero, 'cobros', 'pdf', $this->filtros, 10, fn (): string => 'archivo');

    $escrituras = array_values(array_filter($consultas, fn (string $sql): bool => preg_match('/^\s*(insert|update|delete)\b/', $sql) === 1));

    expect($escrituras)->toHaveCount(1)
        ->and($escrituras[0])->toStartWith('insert into "auditoria"');
});

test('the Excel header sheet goes at the end and leaves the report sheets intact', function () {
    $servicio = ($this->servicio)();
    $encabezado = new EncabezadoReporte('Las Palmas', 'Ana Tesorera', '2026-11-20 09:00');

    $hojas = [
        'Resumen' => ['encabezados' => ['Cobrador', 'Total (L)'], 'filas' => [['Marta', 750.5], ['Total', 750.5]]],
        'Detalle' => ['encabezados' => ['Fecha', 'Monto (L)'], 'filas' => [['2026-11-02', 500], ['2026-11-02', 250.5]]],
    ];

    $libro = leerExcel(app(GeneradorHojaCalculo::class)->generar([...$hojas, ...$servicio->hojaEncabezado($encabezado)]));

    expect(array_keys($libro))->toBe(['Resumen', 'Detalle', 'Datos del reporte'])
        ->and($libro['Resumen'])->toEqual([['Cobrador', 'Total (L)'], ['Marta', 750.5], ['Total', 750.5]])
        ->and($libro['Detalle'])->toEqual([['Fecha', 'Monto (L)'], ['2026-11-02', 500], ['2026-11-02', 250.5]])
        ->and($libro['Datos del reporte'])->toBe([
            ['Dato', 'Valor'],
            ['Residencial', 'Las Palmas'],
            ['Generado por', 'Ana Tesorera'],
            ['Fecha y hora de generación', '2026-11-20 09:00 (hora de Honduras)'],
        ]);
});

test('the PDF header shows the residencial, the user and the date, escaping HTML', function () {
    $html = view('pdf.partials.encabezado-reporte', [
        'encabezado' => new EncabezadoReporte('Las <script>Palmas</script>', 'Ana & <b>Tesorera</b>', '2026-11-30 21:30'),
    ])->render();

    expect($html)->toContain('Las &lt;script&gt;Palmas&lt;/script&gt;')
        ->and($html)->toContain('Generado por Ana &amp; &lt;b&gt;Tesorera&lt;/b&gt;')
        ->and($html)->toContain('30 de noviembre de 2026, 21:30 (hora de Honduras)')
        ->and($html)->not->toContain('<script>')
        ->and($html)->not->toContain('<b>');
});
