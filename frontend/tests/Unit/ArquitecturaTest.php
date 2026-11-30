<?php

// Cada capa solo usa la capa de abajo: frontend, backend, persistencia

arch('the persistence layer does not depend on the upper layers')
    ->expect('Patronato\Persistencia')
    ->not->toUse(['Patronato\Backend', 'Patronato\Frontend']);

arch('the backend layer does not depend on the frontend layer')
    ->expect('Patronato\Backend')
    ->not->toUse('Patronato\Frontend');

arch('the frontend layer reaches the data only through the backend layer')
    ->expect('Patronato\Frontend')
    ->not->toUse(['Patronato\Persistencia\Repositorios', 'Patronato\Persistencia\Transaccion']);

arch('only the persistence layer talks to the database, the cache and the database tools')
    ->expect(['Patronato\Backend', 'Patronato\Frontend'])
    ->not->toUse([
        'Illuminate\Support\Facades\DB',
        'Illuminate\Support\Facades\Cache',
        'Illuminate\Support\Facades\Process',
        'Illuminate\Database\Eloquent\Builder',
    ]);

arch('repositories live in the persistence layer')
    ->expect('Patronato\Persistencia\Repositorios')
    ->classes()
    ->toHaveSuffix('Repositorio')
    ->ignoring(['Patronato\Persistencia\Repositorios\Busqueda', 'Patronato\Persistencia\Repositorios\Repositorio']);

test('the backend and frontend layers do not read or write models directly', function () {
    $prohibido = '/::query\(|::create\(|->save\(|->delete\(|->update\(|->forceFill\(|->increment\(|->decrement\(/';

    $raiz = dirname(__DIR__, 3);
    $infracciones = [];

    // Capa backend y código PHP de la capa frontend
    foreach (["{$raiz}/backend", dirname(__DIR__, 2).'/src'] as $capa) {
        $archivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($capa, FilesystemIterator::SKIP_DOTS));

        foreach ($archivos as $archivo) {
            foreach (file($archivo->getPathname()) ?: [] as $numero => $linea) {
                // Los archivos subidos, como el logo, no son registros de la base
                if (preg_match($prohibido, $linea) === 1 && ! str_contains($linea, 'Storage::')) {
                    $infracciones[] = substr($archivo->getPathname(), strlen($raiz) + 1).':'.($numero + 1).' '.trim($linea);
                }
            }
        }
    }

    expect($infracciones)->toBe([]);
});
