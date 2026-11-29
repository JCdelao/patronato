<?php

namespace Patronato\Persistencia\Repositorios;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Consulta;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Patronato\Persistencia\Models\Carnet;
use Patronato\Persistencia\Models\Sticker;
use stdClass;

/**
 * Consultas del inventario de stickers y carnets con los estados tal como están guardados
 *
 * Solo lee: nunca vence carnets ni cambia estados. No lee datos personales del residente
 * ni el archivo del comprobante del vehículo.
 *
 * @phpstan-type FiltrosInventario array{estado: string|null, vivienda_id: int|null, desde: string|null, hasta: string|null}
 * @phpstan-type FilaSticker array{id: int, numero: string, estado: string, fecha_emision: string, motivo: string|null, vivienda: string, vehiculo_tipo: string, marca: string|null, modelo: string|null, color: string|null, placa: string|null, comprobante_numero: string|null, vehiculo_activo: bool}
 * @phpstan-type FilaCarnet array{id: int, numero: string, estado: string, fecha_emision: string, vigente_hasta: string|null, motivo: string|null, residente_id: int, residente: string, residente_activo: bool}
 */
class ReporteInventarioRepositorio
{
    /**
     * Cantidad de stickers por estado con los filtros, sobre todos los resultados
     *
     * @param  FiltrosInventario  $filtros
     * @return array<string, int>
     */
    public function totalesStickers(int $residencialId, array $filtros): array
    {
        return $this->porEstado($this->stickers($residencialId, $filtros), 'stickers.estado');
    }

    /**
     * Cantidad de carnets por estado con los filtros, sobre todos los resultados
     *
     * @param  FiltrosInventario  $filtros
     * @return array<string, int>
     */
    public function totalesCarnets(int $residencialId, array $filtros): array
    {
        return $this->porEstado($this->carnets($residencialId, $filtros), 'carnets.estado');
    }

    /**
     * @param  FiltrosInventario  $filtros
     */
    public function contarStickers(int $residencialId, array $filtros): int
    {
        return $this->stickers($residencialId, $filtros)->count();
    }

    /**
     * @param  FiltrosInventario  $filtros
     */
    public function contarCarnets(int $residencialId, array $filtros): int
    {
        return $this->carnets($residencialId, $filtros)->count();
    }

    /**
     * Página de stickers, de la emisión más reciente a la más antigua
     *
     * @param  FiltrosInventario  $filtros
     * @return LengthAwarePaginator<int, FilaSticker>
     */
    public function paginarStickers(int $residencialId, array $filtros, int $porPagina): LengthAwarePaginator
    {
        /** @var LengthAwarePaginator<int, stdClass> $pagina */
        $pagina = $this->conDatosSticker($this->stickers($residencialId, $filtros))
            ->toBase()
            ->paginate($porPagina)
            ->withQueryString();

        return $pagina->through(fn (stdClass $fila): array => $this->filaSticker($fila));
    }

    /**
     * Página de carnets, de la emisión más reciente a la más antigua
     *
     * @param  FiltrosInventario  $filtros
     * @return LengthAwarePaginator<int, FilaCarnet>
     */
    public function paginarCarnets(int $residencialId, array $filtros, int $porPagina): LengthAwarePaginator
    {
        /** @var LengthAwarePaginator<int, stdClass> $pagina */
        $pagina = $this->conDatosCarnet($this->carnets($residencialId, $filtros))
            ->toBase()
            ->paginate($porPagina)
            ->withQueryString();

        return $pagina->through(fn (stdClass $fila): array => $this->filaCarnet($fila));
    }

    /**
     * Stickers con los filtros hasta el límite; quien llama cuenta antes, así que no deja ninguno fuera
     *
     * @param  FiltrosInventario  $filtros
     * @return list<FilaSticker>
     */
    public function todosStickers(int $residencialId, array $filtros, int $limite): array
    {
        return array_values($this->conDatosSticker($this->stickers($residencialId, $filtros))
            ->limit($limite)
            ->toBase()
            ->get()
            ->map(fn (stdClass $fila): array => $this->filaSticker($fila))
            ->all());
    }

    /**
     * Carnets con los filtros hasta el límite; quien llama cuenta antes, así que no deja ninguno fuera
     *
     * @param  FiltrosInventario  $filtros
     * @return list<FilaCarnet>
     */
    public function todosCarnets(int $residencialId, array $filtros, int $limite): array
    {
        return array_values($this->conDatosCarnet($this->carnets($residencialId, $filtros))
            ->limit($limite)
            ->toBase()
            ->get()
            ->map(fn (stdClass $fila): array => $this->filaCarnet($fila))
            ->all());
    }

    /**
     * Códigos de las viviendas actuales de cada residente, sin los vínculos terminados
     *
     * Se consulta aparte para no depender de funciones de agregación distintas en cada base de datos.
     *
     * @param  list<int>  $residenteIds
     * @return array<int, list<string>>
     */
    public function viviendasActuales(int $residencialId, array $residenteIds): array
    {
        $viviendas = [];

        foreach (array_chunk(array_values(array_unique($residenteIds)), 1000) as $bloque) {
            $filas = DB::table('vivienda_residentes')
                ->join('viviendas', 'viviendas.id', '=', 'vivienda_residentes.vivienda_id')
                ->where('vivienda_residentes.residencial_id', $residencialId)
                ->whereNull('vivienda_residentes.fecha_fin')
                ->whereIn('vivienda_residentes.residente_id', $bloque)
                ->orderBy('viviendas.codigo')
                ->get(['vivienda_residentes.residente_id', 'viviendas.codigo']);

            foreach ($filas as $fila) {
                $codigo = (string) $fila->codigo;
                $residenteId = (int) $fila->residente_id;

                if (! in_array($codigo, $viviendas[$residenteId] ?? [], true)) {
                    $viviendas[$residenteId][] = $codigo;
                }
            }
        }

        return $viviendas;
    }

    /**
     * Viviendas del residencial para el filtro, incluidas las inactivas
     *
     * @return list<array{id: int, codigo: string}>
     */
    public function viviendas(int $residencialId): array
    {
        return array_values(DB::table('viviendas')
            ->where('residencial_id', $residencialId)
            ->orderBy('codigo')
            ->get(['id', 'codigo'])
            ->map(fn (stdClass $fila): array => ['id' => (int) $fila->id, 'codigo' => (string) $fila->codigo])
            ->all());
    }

    /**
     * Stickers del residencial con los filtros; la vivienda es la del vehículo
     *
     * @param  FiltrosInventario  $filtros
     * @return Builder<Sticker>
     */
    private function stickers(int $residencialId, array $filtros): Builder
    {
        return Sticker::query()
            ->join('vehiculos', 'vehiculos.id', '=', 'stickers.vehiculo_id')
            ->where('stickers.residencial_id', $residencialId)
            ->where('vehiculos.residencial_id', $residencialId)
            ->when($filtros['estado'] !== null, fn (Builder $query) => $query->where('stickers.estado', $filtros['estado']))
            ->when($filtros['vivienda_id'] !== null, fn (Builder $query) => $query->where('vehiculos.vivienda_id', $filtros['vivienda_id']))
            ->when($filtros['desde'] !== null, fn (Builder $query) => $query->where('stickers.fecha_emision', '>=', $filtros['desde']))
            ->when($filtros['hasta'] !== null, fn (Builder $query) => $query->where('stickers.fecha_emision', '<=', $filtros['hasta']));
    }

    /**
     * Carnets del residencial con los filtros; la vivienda es una actual del residente
     *
     * @param  FiltrosInventario  $filtros
     * @return Builder<Carnet>
     */
    private function carnets(int $residencialId, array $filtros): Builder
    {
        return Carnet::query()
            ->join('residentes', 'residentes.id', '=', 'carnets.residente_id')
            ->where('carnets.residencial_id', $residencialId)
            ->where('residentes.residencial_id', $residencialId)
            ->when($filtros['estado'] !== null, fn (Builder $query) => $query->where('carnets.estado', $filtros['estado']))
            ->when($filtros['vivienda_id'] !== null, fn (Builder $query) => $query->whereExists(fn (Consulta $vinculo) => $vinculo
                ->from('vivienda_residentes')
                ->whereColumn('vivienda_residentes.residente_id', 'carnets.residente_id')
                ->where('vivienda_residentes.residencial_id', $residencialId)
                ->where('vivienda_residentes.vivienda_id', $filtros['vivienda_id'])
                ->whereNull('vivienda_residentes.fecha_fin')))
            ->when($filtros['desde'] !== null, fn (Builder $query) => $query->where('carnets.fecha_emision', '>=', $filtros['desde']))
            ->when($filtros['hasta'] !== null, fn (Builder $query) => $query->where('carnets.fecha_emision', '<=', $filtros['hasta']));
    }

    /**
     * @param  Builder<Sticker>|Builder<Carnet>  $consulta
     * @return array<string, int>
     */
    private function porEstado(Builder $consulta, string $columna): array
    {
        return $consulta
            ->groupBy($columna)
            ->select($columna.' as estado')
            ->selectRaw('count(*) as cantidad')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (stdClass $fila): array => [(string) $fila->estado => (int) $fila->cantidad])
            ->all();
    }

    /**
     * Columnas del sticker y de su vehículo, sin el archivo del comprobante
     *
     * @param  Builder<Sticker>  $consulta
     * @return Builder<Sticker>
     */
    private function conDatosSticker(Builder $consulta): Builder
    {
        return $consulta
            ->join('viviendas', 'viviendas.id', '=', 'vehiculos.vivienda_id')
            ->orderByDesc('stickers.fecha_emision')
            ->orderByDesc('stickers.id')
            ->select([
                'stickers.id',
                'stickers.numero',
                'stickers.estado',
                'stickers.fecha_emision',
                'stickers.motivo',
                'viviendas.codigo as vivienda',
                'vehiculos.tipo as vehiculo_tipo',
                'vehiculos.marca',
                'vehiculos.modelo',
                'vehiculos.color',
                'vehiculos.placa',
                'vehiculos.comprobante_numero',
                'vehiculos.activo as vehiculo_activo',
            ]);
    }

    /**
     * Columnas del carnet y el nombre del residente, sin identidad, teléfono, correo ni foto
     *
     * @param  Builder<Carnet>  $consulta
     * @return Builder<Carnet>
     */
    private function conDatosCarnet(Builder $consulta): Builder
    {
        return $consulta
            ->orderByDesc('carnets.fecha_emision')
            ->orderByDesc('carnets.id')
            ->select([
                'carnets.id',
                'carnets.numero',
                'carnets.estado',
                'carnets.fecha_emision',
                'carnets.vigente_hasta',
                'carnets.motivo',
                'residentes.id as residente_id',
                'residentes.nombres',
                'residentes.apellidos',
                'residentes.activo as residente_activo',
            ]);
    }

    /**
     * @return FilaSticker
     */
    private function filaSticker(stdClass $fila): array
    {
        $texto = fn (mixed $valor): ?string => $valor === null ? null : (string) $valor;

        return [
            'id' => (int) $fila->id,
            'numero' => (string) $fila->numero,
            'estado' => (string) $fila->estado,
            'fecha_emision' => substr((string) $fila->fecha_emision, 0, 10),
            'motivo' => $texto($fila->motivo),
            'vivienda' => (string) $fila->vivienda,
            'vehiculo_tipo' => (string) $fila->vehiculo_tipo,
            'marca' => $texto($fila->marca),
            'modelo' => $texto($fila->modelo),
            'color' => $texto($fila->color),
            'placa' => $texto($fila->placa),
            'comprobante_numero' => $texto($fila->comprobante_numero),
            'vehiculo_activo' => (bool) $fila->vehiculo_activo,
        ];
    }

    /**
     * @return FilaCarnet
     */
    private function filaCarnet(stdClass $fila): array
    {
        return [
            'id' => (int) $fila->id,
            'numero' => (string) $fila->numero,
            'estado' => (string) $fila->estado,
            'fecha_emision' => substr((string) $fila->fecha_emision, 0, 10),
            'vigente_hasta' => $fila->vigente_hasta === null ? null : substr((string) $fila->vigente_hasta, 0, 10),
            'motivo' => $fila->motivo === null ? null : (string) $fila->motivo,
            'residente_id' => (int) $fila->residente_id,
            'residente' => trim("{$fila->nombres} {$fila->apellidos}"),
            'residente_activo' => (bool) $fila->residente_activo,
        ];
    }
}
