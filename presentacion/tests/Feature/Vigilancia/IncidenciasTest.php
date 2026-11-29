<?php

use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Patronato\Negocio\Contratos\GeneradorPdf;
use Patronato\Negocio\Notificaciones\IncidenciaUrgente;
use Patronato\Negocio\Services\TipoIncidenciaService;
use Patronato\Persistencia\Models\Auditoria;
use Patronato\Persistencia\Models\Guardia;
use Patronato\Persistencia\Models\Incidencia;
use Patronato\Persistencia\Models\Residencial;
use Patronato\Persistencia\Models\Rol;
use Patronato\Persistencia\Models\TipoIncidencia;
use Patronato\Persistencia\Models\Turno;
use Patronato\Persistencia\Models\User;

beforeEach(function () {
    // Miércoles 18 de noviembre de 2026 a las 10:00 en Honduras
    $this->travelTo(CarbonImmutable::parse('2026-11-18 16:00:00', 'UTC'));

    Storage::fake('local');
    Notification::fake();

    $this->seed(RolesSeeder::class);

    $this->residencial = Residencial::query()->create(['nombre' => 'Las Palmas']);
    $this->otro = Residencial::query()->create(['nombre' => 'Otro residencial']);

    $this->usuario = fn (string $rol, ?Residencial $residencial = null): User => User::factory()->create([
        'residencial_id' => ($residencial ?? $this->residencial)->id,
        'rol_id' => (int) Rol::query()->where('codigo', $rol)->value('id'),
    ]);

    // Guardia activo con su cuenta
    $this->guardia = function (string $nombre, ?Residencial $residencial = null): Guardia {
        $residencial ??= $this->residencial;

        return Guardia::query()->create([
            'residencial_id' => $residencial->id,
            'user_id' => ($this->usuario)('guardia', $residencial)->id,
            'nombre' => $nombre,
            'identidad' => fake()->unique()->numerify('0801-####-#####'),
            'telefono' => '9999-0000',
            'turno' => 'dia',
            'activo' => true,
        ]);
    };

    $this->presidente = ($this->usuario)('presidente');
    $this->carlos = ($this->guardia)('Carlos Mejía');

    // Sin el filtro del residencial de la sesión, para buscar el de cualquier residencial
    $this->tipo = fn (string $nombre, ?Residencial $residencial = null): TipoIncidencia => TipoIncidencia::query()
        ->withoutGlobalScopes()
        ->where('residencial_id', ($residencial ?? $this->residencial)->id)
        ->where('nombre', $nombre)
        ->firstOrFail();

    $this->registrar = fn (array $cambios = [], ?Guardia $guardia = null) => $this->actingAs(($guardia ?? $this->carlos)->cuenta)
        ->post(route('vigilancia.incidencias.store'), [
            'tipo_incidencia_id' => ($this->tipo)('Persona sospechosa')->id,
            'descripcion' => 'Un hombre revisaba los carros del bloque C.',
            'ocurrida_en' => '2026-11-18T09:40',
            ...$cambios,
        ]);
});

test('every residential starts with the default incident types', function () {
    expect(TipoIncidencia::query()->where('residencial_id', $this->residencial->id)->orderBy('id')->pluck('nombre')->all())
        ->toBe(TipoIncidenciaService::PREDETERMINADOS);
});

test('a guard registers an incident linked to the shift in progress', function () {
    $turno = Turno::query()->create([
        'residencial_id' => $this->residencial->id,
        'guardia_id' => $this->carlos->id,
        'tipo' => 'dia',
        'inicio' => CarbonImmutable::parse('2026-11-18 12:00', 'UTC'),
        'fin' => CarbonImmutable::parse('2026-11-19 00:00', 'UTC'),
        'inicio_real' => CarbonImmutable::parse('2026-11-18 12:00', 'UTC'),
    ]);

    ($this->registrar)()
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Incidencia registrada.');

    $incidencia = Incidencia::query()->sole();

    expect($incidencia->guardia_id)->toBe($this->carlos->id)
        ->and($incidencia->turno_id)->toBe($turno->id)
        ->and($incidencia->ocurrida_en->toDateTimeString())->toBe('2026-11-18 15:40:00')
        ->and($incidencia->urgente)->toBeFalse()
        ->and($incidencia->foto_path)->toBeNull()
        ->and(Auditoria::query()->where('accion', 'incidencia_registrada')->count())->toBe(1);

    Notification::assertNothingSent();
});

test('without a shift in progress the incident has no shift', function () {
    ($this->registrar)()->assertSessionHasNoErrors();

    expect(Incidencia::query()->sole()->turno_id)->toBeNull();
});

test('the photo is optional and is kept on the private disk', function () {
    ($this->registrar)(['foto' => UploadedFile::fake()->image('ventana.jpg')])->assertSessionHasNoErrors();

    $incidencia = Incidencia::query()->sole();

    expect($incidencia->foto_path)->toStartWith("incidencias/{$this->residencial->id}/");
    Storage::disk('local')->assertExists($incidencia->foto_path);
});

test('an urgent incident is sent by email to who manages the vigilance', function () {
    $secretario = ($this->usuario)('secretario');
    $inactivo = ($this->usuario)('presidente');
    $inactivo->forceFill(['activo' => false])->save();
    $deOtro = ($this->usuario)('presidente', $this->otro);

    ($this->registrar)(['urgente' => '1'])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Incidencia registrada. Se avisó al presidente por correo.');

    expect(Incidencia::query()->sole()->urgente)->toBeTrue();

    Notification::assertSentTo($this->presidente, IncidenciaUrgente::class, fn (IncidenciaUrgente $aviso): bool => $aviso->tipo === 'Persona sospechosa'
        && $aviso->guardia === 'Carlos Mejía'
        && $aviso->ocurridaEn === '18/11/2026 a las 09:40'
        && ! $aviso->conFoto);
    Notification::assertNotSentTo([$secretario, $inactivo, $deOtro, $this->carlos->cuenta], IncidenciaUrgente::class);
});

test('the incident is kept even if the urgent email fails', function () {
    Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('Sin servidor de correo'));

    ($this->registrar)(['urgente' => '1'])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.type', 'warning');

    expect(Incidencia::query()->count())->toBe(1);
});

test('the incident data is validated', function (Closure $cambios, string $campo, string $mensaje) {
    ($this->registrar)($cambios($this))->assertSessionHasErrors([$campo => $mensaje]);

    expect(Incidencia::query()->count())->toBe(0);
})->with([
    'sin tipo' => [fn () => ['tipo_incidencia_id' => null], 'tipo_incidencia_id', 'Elige el tipo de incidencia.'],
    'tipo inactivo' => [fn ($prueba) => ['tipo_incidencia_id' => tap(($prueba->tipo)('Ruido'))->update(['activo' => false])->id], 'tipo_incidencia_id', 'Elige un tipo de incidencia activo.'],
    'tipo de otro residencial' => [fn ($prueba) => ['tipo_incidencia_id' => ($prueba->tipo)('Ruido', $prueba->otro)->id], 'tipo_incidencia_id', 'Elige un tipo de incidencia activo.'],
    'sin descripción' => [fn () => ['descripcion' => ''], 'descripcion', 'Describe lo que pasó.'],
    'descripción larga' => [fn () => ['descripcion' => str_repeat('a', 2001)], 'descripcion', 'La descripción no puede pasar de 2000 caracteres.'],
    'fecha mal escrita' => [fn () => ['ocurrida_en' => '18/11/2026'], 'ocurrida_en', 'Escribe la fecha y la hora en que ocurrió.'],
    'en el futuro' => [fn () => ['ocurrida_en' => '2026-11-18T10:30'], 'ocurrida_en', 'La incidencia no puede haber ocurrido en el futuro.'],
    'hace más de una semana' => [fn () => ['ocurrida_en' => '2026-11-11T09:00'], 'ocurrida_en', 'Solo se registran incidencias de la última semana.'],
    'foto en PDF' => [fn () => ['foto' => UploadedFile::fake()->create('foto.pdf', 100, 'application/pdf')], 'foto', 'La foto debe ser una imagen JPG o PNG.'],
    'foto muy grande' => [fn () => ['foto' => UploadedFile::fake()->image('foto.jpg')->size(6000)], 'foto', 'La foto no puede pasar de 5 MB.'],
]);

test('a few minutes ahead are accepted for the phone clock', function () {
    ($this->registrar)(['ocurrida_en' => '2026-11-18T10:04'])->assertSessionHasNoErrors();
});

test('the guard sees the active types and their incidents of the last week', function () {
    ($this->tipo)('Ruido')->update(['activo' => false]);
    ($this->registrar)();
    ($this->registrar)([], ($this->guardia)('Ana López'));
    Incidencia::query()->create([
        'residencial_id' => $this->residencial->id,
        'tipo_incidencia_id' => ($this->tipo)('Robo')->id,
        'guardia_id' => $this->carlos->id,
        'descripcion' => 'Antigua',
        'ocurrida_en' => CarbonImmutable::parse('2026-11-01 12:00', 'UTC'),
    ]);

    $this->actingAs($this->carlos->cuenta)->get(route('vigilancia.incidencias.mias'))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('vigilancia/mis-incidencias')
            ->where('guardia', 'Carlos Mejía')
            ->has('incidencias', 1)
            ->where('incidencias.0.tipo', 'Persona sospechosa')
            ->where('incidencias.0.ocurrida_en', '2026-11-18 09:40')
            ->has('tipos', 6)
            ->where('tipos', fn ($tipos) => ! collect($tipos)->contains('nombre', 'Ruido')));
});

test('only accounts of an active guard register incidents', function () {
    $this->actingAs($this->presidente)->get(route('vigilancia.incidencias.mias'))->assertForbidden();
    $this->post(route('vigilancia.incidencias.store'), [])->assertForbidden();

    $this->carlos->update(['activo' => false]);
    ($this->registrar)()->assertForbidden();

    expect(Incidencia::query()->count())->toBe(0);
});

test('without the permission the guard account does not report incidents', function () {
    DB::table('rol_permisos')->where('modulo', 'incidencias')->where('accion', 'registrar')->delete();

    $this->actingAs($this->carlos->cuenta)->get(route('vigilancia.incidencias.mias'))->assertForbidden();
    ($this->registrar)()->assertForbidden();

    expect(Incidencia::query()->count())->toBe(0);
});

test('the president lists the incidents filtered by type and urgency', function () {
    ($this->registrar)(['urgente' => '1']);
    ($this->registrar)(['tipo_incidencia_id' => ($this->tipo)('Ruido')->id, 'ocurrida_en' => '2026-11-18T08:00']);
    ($this->registrar)([], ($this->guardia)('Luis Rivera', $this->otro));

    $this->actingAs($this->presidente)->get(route('vigilancia.incidencias.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('vigilancia/incidencias')
            ->has('incidencias.data', 2)
            ->where('incidencias.data.0.tipo', 'Persona sospechosa')
            ->where('incidencias.data.0.urgente', true)
            ->where('incidencias.data.0.guardia', 'Carlos Mejía')
            ->where('incidencias.data.1.tipo', 'Ruido')
            ->has('tipos', 7));

    $this->get(route('vigilancia.incidencias.index', ['urgentes' => 1]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('urgentes', true)->has('incidencias.data', 1));

    $this->get(route('vigilancia.incidencias.index', ['tipo' => ($this->tipo)('Ruido')->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('incidencias.data', 1)->where('incidencias.data.0.tipo', 'Ruido'));
});

test('only roles with the vigilance permission list the incidents', function () {
    $this->actingAs(($this->usuario)('secretario'))->get(route('vigilancia.incidencias.index'))->assertForbidden();
    $this->actingAs($this->carlos->cuenta)->get(route('vigilancia.incidencias.index'))->assertForbidden();
});

test('the photo is seen by the president and by the guard who registered it', function () {
    ($this->registrar)(['foto' => UploadedFile::fake()->image('ventana.png')]);
    $incidencia = Incidencia::query()->sole();

    $this->actingAs($this->carlos->cuenta)->get(route('vigilancia.incidencias.foto', $incidencia))->assertOk();
    $this->actingAs($this->presidente)->get(route('vigilancia.incidencias.foto', $incidencia))->assertOk();

    $this->actingAs(($this->guardia)('Ana López')->cuenta)->get(route('vigilancia.incidencias.foto', $incidencia))->assertForbidden();
    $this->actingAs(($this->usuario)('presidente', $this->otro))->get(route('vigilancia.incidencias.foto', $incidencia))->assertForbidden();
});

test('an incident without photo has nothing to show', function () {
    ($this->registrar)();

    $this->actingAs($this->presidente)->get(route('vigilancia.incidencias.foto', Incidencia::query()->sole()))->assertNotFound();
});

test('the president manages the catalog of incident types', function () {
    $this->actingAs($this->presidente)->post(route('vigilancia.tipos-incidencia.store'), ['nombre' => ' Fuga de agua '])
        ->assertSessionHasNoErrors();

    $fuga = ($this->tipo)('Fuga de agua');

    $this->post(route('vigilancia.tipos-incidencia.store'), ['nombre' => 'ROBO'])
        ->assertSessionHasErrors(['nombre' => 'Ya existe un tipo de incidencia con ese nombre.']);

    $this->put(route('vigilancia.tipos-incidencia.update', $fuga), ['nombre' => 'Fuga de agua o gas'])->assertSessionHasNoErrors();
    $this->put(route('vigilancia.tipos-incidencia.update', $fuga), ['nombre' => 'Ruido'])
        ->assertSessionHasErrors(['nombre' => 'Ya existe un tipo de incidencia con ese nombre.']);

    $this->post(route('vigilancia.tipos-incidencia.desactivar', $fuga))->assertSessionHasNoErrors();
    expect($fuga->fresh()->activo)->toBeFalse();

    $this->post(route('vigilancia.tipos-incidencia.activar', $fuga))->assertSessionHasNoErrors();
    expect($fuga->fresh())->nombre->toBe('Fuga de agua o gas')->activo->toBeTrue()
        ->and(Auditoria::query()->where('modulo', 'vigilancia')->pluck('accion')->all())
        ->toBe(['tipo_incidencia_creado', 'tipo_incidencia_actualizado', 'tipo_incidencia_desactivado', 'tipo_incidencia_activado']);
});

test('only roles that register vigilance manage the catalog', function () {
    $robo = ($this->tipo)('Robo');

    $this->actingAs($this->carlos->cuenta)->post(route('vigilancia.tipos-incidencia.store'), ['nombre' => 'Otro más'])->assertForbidden();
    $this->post(route('vigilancia.tipos-incidencia.desactivar', $robo))->assertForbidden();

    $this->actingAs(($this->usuario)('presidente', $this->otro))->post(route('vigilancia.tipos-incidencia.desactivar', $robo))->assertForbidden();

    expect($robo->fresh()->activo)->toBeTrue();
});

// Filtros por fechas y guardia, y exportación

describe('filters and export', function () {
    beforeEach(function () {
        // PostgreSQL guarda la auditoría en jsonb, que reordena las claves; los valores y sus tipos no cambian
        $ordenar = function (array $valor) use (&$ordenar): array {
            // Las listas conservan su orden; solo se ordenan las claves de texto
            if (! array_is_list($valor)) {
                ksort($valor, SORT_STRING);
            }

            return array_map(fn (mixed $dato): mixed => is_array($dato) ? $ordenar($dato) : $dato, $valor);
        };
        $this->ordenado = $ordenar;

        // Incidencia con la hora en UTC, sin pasar por el registro del guardia
        $this->incidencia = fn (string $ocurrida, array $datos = []): int => DB::table('incidencias')->insertGetId([
            'residencial_id' => $this->residencial->id,
            'tipo_incidencia_id' => ($this->tipo)('Ruido')->id,
            'guardia_id' => $this->carlos->id,
            'descripcion' => 'Fiesta con música alta',
            'ocurrida_en' => $ocurrida,
            'urgente' => false,
            'created_at' => now(),
            'updated_at' => now(),
            ...$datos,
        ]);

        $this->ver = fn (array $consulta = [], ?User $usuario = null) => $this->actingAs($usuario ?? $this->presidente)
            ->get(route('vigilancia.incidencias.index', $consulta));

        $this->exportar = fn (string $formato, array $consulta = [], ?User $usuario = null) => $this->actingAs($usuario ?? $this->presidente)
            ->get(route('vigilancia.incidencias.exportar', ['formato' => $formato, ...$consulta]));

        $this->espia = function (): object {
            $espia = new class implements GeneradorPdf
            {
                public string $html = '';

                public int $llamadas = 0;

                /** @var array<string, mixed> */
                public array $reporte = [];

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

        $this->ana = ($this->guardia)('Ana López');

        // 16 de noviembre a las 10 p. m. en Honduras son las 4 a. m. del 17 en UTC
        ($this->incidencia)('2026-11-17 04:00:00', ['descripcion' => 'Ruido de noche', 'foto_path' => 'incidencias/foto-secreta.jpg']);
        ($this->incidencia)('2026-11-18 14:00:00', ['descripcion' => 'Robo de bicicleta', 'tipo_incidencia_id' => ($this->tipo)('Robo')->id, 'guardia_id' => $this->ana->id, 'urgente' => true]);
        ($this->incidencia)('2026-09-01 15:00:00', ['descripcion' => 'Incidencia antigua']);
    });

    test('without dates the screen still lists every incident', function () {
        ($this->ver)()
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('incidencias.data', 3)
                ->where('desde', null)
                ->where('hasta', null)
                ->where('guardia', null)
                ->where('incidencias.data.0.descripcion', 'Robo de bicicleta')
                ->where('incidencias.data.2.descripcion', 'Incidencia antigua'));
    });

    test('the dates filter by the day in Honduras and the guard filter by who registered it', function () {
        $descripciones = fn (array $consulta): array => array_column(($this->ver)($consulta)->viewData('page')['props']['incidencias']['data'], 'descripcion');

        expect($descripciones(['desde' => '2026-11-17']))->toBe(['Robo de bicicleta'])
            ->and($descripciones(['hasta' => '2026-11-16']))->toBe(['Ruido de noche', 'Incidencia antigua'])
            ->and($descripciones(['desde' => '2026-11-16', 'hasta' => '2026-11-16']))->toBe(['Ruido de noche'])
            ->and($descripciones(['guardia' => $this->ana->id]))->toBe(['Robo de bicicleta'])
            ->and($descripciones(['guardia' => $this->carlos->id, 'desde' => '2026-11-01']))->toBe(['Ruido de noche'])
            ->and($descripciones(['tipo' => ($this->tipo)('Robo')->id, 'urgentes' => 1]))->toBe(['Robo de bicicleta']);
    });

    test('the guard filter lists the guards of the residential, also the inactive ones', function () {
        $this->ana->update(['activo' => false]);
        ($this->guardia)('Luis Rivera', $this->otro);

        ($this->ver)()->assertInertia(fn (AssertableInertia $page) => $page->where('guardias', [
            ['id' => $this->ana->id, 'nombre' => 'Ana López'],
            ['id' => $this->carlos->id, 'nombre' => 'Carlos Mejía'],
        ]));
    });

    test('types and guards of another residential and invalid dates are rejected', function () {
        $ajeno = ($this->guardia)('Luis Rivera', $this->otro);

        foreach ([$this->ver, fn (array $consulta) => ($this->exportar)('excel', $consulta)] as $pedir) {
            $pedir(['tipo' => ($this->tipo)('Ruido', $this->otro)->id])->assertSessionHasErrors(['tipo' => 'Elige un tipo de incidencia del residencial.']);
            $pedir(['guardia' => $ajeno->id])->assertSessionHasErrors(['guardia' => 'Elige un guardia del residencial.']);
            $pedir(['desde' => '18/11/2026'])->assertSessionHasErrors(['desde' => 'La fecha inicial no es válida.']);
            $pedir(['desde' => '2026-11-18', 'hasta' => '2026-11-01'])->assertSessionHasErrors(['hasta' => 'La fecha final no puede ser anterior a la inicial.']);
        }

        expect(Auditoria::query()->where('accion', 'reporte_exportado')->exists())->toBeFalse();
    });

    test('the incidents are exported to PDF and Excel with the right type, name and no cache', function () {
        ($this->espia)();

        ($this->exportar)('pdf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="incidencias-todo_todo.pdf"')
            ->assertHeader('Cache-Control', 'no-store, private');

        ($this->exportar)('excel', ['desde' => '2026-11-01', 'hasta' => '2026-11-18'])
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertHeader('Content-Disposition', 'attachment; filename="incidencias-2026-11-01_2026-11-18.xlsx"')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->actingAs($this->presidente)->get('/vigilancia/incidencias/exportar/csv')->assertNotFound();
    });

    test('the real PDF is generated', function () {
        $respuesta = ($this->exportar)('pdf')->assertOk();

        expect(substr((string) $respuesta->getContent(), 0, 4))->toBe('%PDF');
    });

    test('the export has the same incidents as the screen, without the photos', function () {
        $pantalla = ($this->ver)(['desde' => '2026-11-01'])->viewData('page')['props']['incidencias']['data'];
        $espia = ($this->espia)();

        ($this->exportar)('pdf', ['desde' => '2026-11-01'])->assertOk();
        $hojas = leerExcel((string) ($this->exportar)('excel', ['desde' => '2026-11-01'])->getContent());

        expect($espia->reporte['incidencias'])->toBe($pantalla)
            ->and(array_keys($hojas))->toBe(['Incidencias', 'Filtros', 'Datos del reporte'])
            ->and($hojas['Incidencias'])->toBe([
                ['Fecha y hora', 'Tipo', 'Guardia', 'Qué pasó', 'Urgente', 'Tiene foto'],
                ['2026-11-18 08:00', 'Robo', 'Ana López', 'Robo de bicicleta', 'Sí', 'No'],
                ['2026-11-16 22:00', 'Ruido', 'Carlos Mejía', 'Ruido de noche', 'No', 'Sí'],
            ])
            ->and($hojas['Filtros'])->toBe([
                ['Dato', 'Valor'],
                ['Desde', '2026-11-01'],
                ['Hasta', 'Sin fecha final'],
                ['Tipo', 'Todos'],
                ['Guardia', 'Todos'],
                ['Solo urgentes', 'No'],
                ['Incidencias', 2],
            ]);

        // Ni la ruta ni el contenido de la foto van en el archivo
        expect($espia->html)->not->toContain('foto-secreta')
            ->and((string) json_encode($hojas))->not->toContain('foto-secreta');

        $hojas = leerExcel((string) ($this->exportar)('excel', ['guardia' => $this->ana->id, 'tipo' => ($this->tipo)('Robo')->id, 'urgentes' => 1])->getContent());

        expect(array_column(array_slice($hojas['Incidencias'], 1), 3))->toBe(['Robo de bicicleta'])
            ->and(array_slice($hojas['Filtros'], 3, 3))->toBe([['Tipo', 'Robo'], ['Guardia', 'Ana López'], ['Solo urgentes', 'Sí']]);
    });

    test('the exported files carry the residential, the user and the Honduras date and time', function () {
        // 03:30 en UTC del 19 todavía es el 18 en Honduras
        $this->travelTo(CarbonImmutable::parse('2026-11-19 03:30:00', 'UTC'));
        $this->presidente->forceFill(['name' => 'Presidenta Flores'])->save();

        $espia = ($this->espia)();
        ($this->exportar)('pdf')->assertOk();

        expect($espia->html)->toContain('Las Palmas')
            ->toContain('Generado por Presidenta Flores el 18 de noviembre de 2026, 21:30 (hora de Honduras)');

        $hojas = leerExcel((string) ($this->exportar)('excel')->getContent());

        expect(array_key_last($hojas))->toBe('Datos del reporte')
            ->and($hojas['Datos del reporte'])->toBe([
                ['Dato', 'Valor'],
                ['Residencial', 'Las Palmas'],
                ['Generado por', 'Presidenta Flores'],
                ['Fecha y hora de generación', '2026-11-18 21:30 (hora de Honduras)'],
            ]);
    });

    test('each accepted export leaves one audit record and the screen leaves none', function () {
        ($this->ver)(['guardia' => $this->carlos->id])->assertOk();

        expect(Auditoria::query()->count())->toBe(0);

        ($this->exportar)('excel', ['guardia' => $this->carlos->id, 'desde' => '2026-11-01'])->assertOk();

        $registro = Auditoria::query()->sole();

        expect($registro->modulo)->toBe('reportes')
            ->and($registro->accion)->toBe('reporte_exportado')
            ->and($registro->user_id)->toBe($this->presidente->id)
            ->and($registro->residencial_id)->toBe($this->residencial->id)
            ->and(($this->ordenado)($registro->valor_nuevo))->toBe(($this->ordenado)([
                'reporte' => 'incidencias',
                'formato' => 'excel',
                'filtros' => ['tipo_id' => null, 'urgentes' => false, 'desde' => '2026-11-01', 'hasta' => null, 'guardia_id' => $this->carlos->id],
                'registros' => 1,
            ]));
    });

    test('2000 incidents are exported to PDF and Excel and 2001 are rejected, audited and not generated', function () {
        $rondas = fn (int $cantidad): array => array_fill(0, $cantidad, [
            'residencial_id' => $this->residencial->id,
            'tipo_incidencia_id' => ($this->tipo)('Ruido')->id,
            'guardia_id' => $this->carlos->id,
            'descripcion' => 'Ronda',
            'ocurrida_en' => '2026-10-10 15:00:00',
            'urgente' => false,
        ]);

        foreach (array_chunk($rondas(2000), 500) as $bloque) {
            DB::table('incidencias')->insert($bloque);
        }

        $octubre = ['desde' => '2026-10-01', 'hasta' => '2026-10-31'];

        $espia = ($this->espia)();
        ($this->exportar)('pdf', $octubre)->assertOk();

        expect($espia->llamadas)->toBe(1)
            ->and($espia->reporte['incidencias'])->toHaveCount(2000);

        $hojas = leerExcel((string) ($this->exportar)('excel', $octubre)->assertOk()->getContent());

        expect($hojas['Incidencias'])->toHaveCount(2001);

        DB::table('incidencias')->insert($rondas(1));

        foreach (['pdf', 'excel'] as $formato) {
            $this->actingAs($this->presidente)
                ->from(route('vigilancia.incidencias.index'))
                ->get(route('vigilancia.incidencias.exportar', ['formato' => $formato, ...$octubre]))
                ->assertRedirect(route('vigilancia.incidencias.index'))
                ->assertSessionHasErrors(['exportar' => 'Hay más de 2000 registros. Reduce el rango de fechas o agrega filtros para exportar.']);
        }

        $rechazos = Auditoria::query()->where('accion', 'reporte_exportacion_rechazada')->orderBy('id')->get();

        expect($espia->llamadas)->toBe(1)
            ->and($rechazos->pluck('valor_nuevo.formato')->all())->toBe(['pdf', 'excel'])
            ->and($rechazos->pluck('valor_nuevo.registros')->all())->toBe([2001, 2001])
            ->and(Auditoria::query()->where('accion', 'reporte_exportado')->count())->toBe(2);
    });

    test('only roles with the permission to see incidents can export them', function () {
        foreach (['pdf', 'excel'] as $formato) {
            $this->get(route('vigilancia.incidencias.exportar', ['formato' => $formato]))->assertRedirect(route('login'));
        }

        ($this->espia)();
        $rol = fn (string $codigo) => (int) Rol::query()->where('codigo', $codigo)->value('id');

        foreach (['pdf', 'excel'] as $formato) {
            ($this->exportar)($formato, [], ($this->usuario)('secretario'))->assertForbidden();
            ($this->exportar)($formato, [], ($this->usuario)('tesorero'))->assertForbidden();
            ($this->exportar)($formato, [], $this->carlos->cuenta)->assertForbidden();
            ($this->exportar)($formato, [], User::factory()->create(['residencial_id' => null, 'rol_id' => $rol(Rol::ADMIN_PLATAFORMA)]))->assertForbidden();
            ($this->exportar)($formato, [], User::factory()->create(['residencial_id' => null, 'rol_id' => $rol('presidente')]))->assertForbidden();
        }

        expect(Auditoria::query()->count())->toBe(0);

        ($this->exportar)('pdf')->assertOk();
    });

    test('the export only includes and counts incidents of the residential of the user', function () {
        $ajeno = ($this->guardia)('Luis Rivera', $this->otro);
        ($this->incidencia)('2026-11-18 13:00:00', [
            'residencial_id' => $this->otro->id,
            'tipo_incidencia_id' => ($this->tipo)('Ruido', $this->otro)->id,
            'guardia_id' => $ajeno->id,
            'descripcion' => 'Incidencia ajena',
        ]);

        $hojas = leerExcel((string) ($this->exportar)('excel')->getContent());

        expect(array_column($hojas['Incidencias'], 3))->not->toContain('Incidencia ajena')
            ->and($hojas['Incidencias'])->toHaveCount(4)
            ->and(Auditoria::query()->sole()->valor_nuevo['registros'])->toBe(3)
            ->and(Auditoria::query()->sole()->residencial_id)->toBe($this->residencial->id);

        // El administrador técnico solo exporta lo de su residencial
        $hojas = leerExcel((string) ($this->exportar)('excel', [], ($this->usuario)(Rol::ADMIN_TECNICO))->assertOk()->getContent());

        expect($hojas['Incidencias'])->toHaveCount(4);
    });

    test('exporting only reads: no updates or deletes and a single audit insert', function () {
        $antes = DB::table('incidencias')->orderBy('id')->get()->toArray();
        $escrituras = [];

        DB::listen(function ($consulta) use (&$escrituras) {
            if (preg_match('/^\s*(insert|update|delete)\b/i', $consulta->sql) === 1) {
                $escrituras[] = strtolower($consulta->sql);
            }
        });

        ($this->exportar)('excel')->assertOk();

        expect($escrituras)->toHaveCount(1)
            ->and($escrituras[0])->toStartWith('insert into "auditoria"')
            ->and(DB::table('incidencias')->orderBy('id')->get()->toArray())->toEqual($antes);
    });
});
