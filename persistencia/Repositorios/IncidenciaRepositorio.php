<?php

namespace Patronato\Persistencia\Repositorios;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Patronato\Persistencia\Models\Incidencia;

/**
 * @phpstan-type FiltrosIncidencias array{tipo_id: int|null, urgentes: bool, desde: string|null, hasta: string|null, guardia_id: int|null}
 */
class IncidenciaRepositorio extends Repositorio
{
    /**
     * Incidencias del residencial, de la más reciente a la más antigua
     *
     * Las fechas son instantes en UTC: desde incluido, hasta excluido.
     *
     * @param  FiltrosIncidencias  $filtros
     * @return LengthAwarePaginator<int, Incidencia>
     */
    public function paginar(int $residencialId, array $filtros, int $porPagina): LengthAwarePaginator
    {
        return $this->filtradas($residencialId, $filtros)
            ->with(['tipo:id,nombre', 'guardia:id,nombre'])
            ->latest('ocurrida_en')
            ->latest('id')
            ->paginate($porPagina)
            ->withQueryString();
    }

    /**
     * Cantidad de incidencias con los mismos filtros, sin cargarlas
     *
     * @param  FiltrosIncidencias  $filtros
     */
    public function contar(int $residencialId, array $filtros): int
    {
        return $this->filtradas($residencialId, $filtros)->count();
    }

    /**
     * Incidencias con los mismos filtros y orden de la pantalla, hasta el límite
     *
     * Quien llama cuenta antes, así que el límite nunca deja incidencias fuera.
     *
     * @param  FiltrosIncidencias  $filtros
     * @return Collection<int, Incidencia>
     */
    public function todas(int $residencialId, array $filtros, int $limite): Collection
    {
        return $this->filtradas($residencialId, $filtros)
            ->with(['tipo:id,nombre', 'guardia:id,nombre'])
            ->latest('ocurrida_en')
            ->latest('id')
            ->limit($limite)
            ->get();
    }

    /**
     * @param  FiltrosIncidencias  $filtros
     * @return Builder<Incidencia>
     */
    private function filtradas(int $residencialId, array $filtros): Builder
    {
        return Incidencia::query()
            ->where('incidencias.residencial_id', $residencialId)
            ->when($filtros['tipo_id'], fn (Builder $query, int $id) => $query->where('tipo_incidencia_id', $id))
            ->when($filtros['urgentes'], fn (Builder $query) => $query->where('urgente', true))
            ->when($filtros['guardia_id'], fn (Builder $query, int $id) => $query->where('guardia_id', $id))
            ->when($filtros['desde'], fn (Builder $query, string $desde) => $query->where('ocurrida_en', '>=', $desde))
            ->when($filtros['hasta'], fn (Builder $query, string $hasta) => $query->where('ocurrida_en', '<', $hasta));
    }

    /**
     * Incidencias que registró el guardia desde la fecha, de la más reciente a la más antigua
     *
     * @return Collection<int, Incidencia>
     */
    public function deGuardia(int $guardiaId, CarbonInterface $desde): Collection
    {
        return Incidencia::query()
            ->where('guardia_id', $guardiaId)
            ->where('ocurrida_en', '>=', $desde)
            ->with(['tipo:id,nombre', 'guardia:id,nombre'])
            ->latest('ocurrida_en')
            ->latest('id')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function crear(array $datos): Incidencia
    {
        return Incidencia::query()->create($datos);
    }
}
