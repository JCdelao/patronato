<?php

namespace Patronato\Persistencia\Repositorios;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Consultas del reporte de vecinos y saldos sobre la vista oficial v_saldos_vivienda
 *
 * Solo lee. Del responsable de pago toma solo nombres y apellidos; nunca su identidad,
 * teléfono, correo ni foto, ni a los demás residentes de la vivienda.
 *
 * @phpstan-type FiltrosVecinos array{situacion: string|null, activa: bool|null, tipo_vivienda_id: int|null, ocupacion: string|null, buscar: string|null}
 * @phpstan-type FilaVecino array{vivienda_id: int, codigo: string, tipo: string|null, ocupacion: string, activa: bool, responsable: string|null, cargos: string, pagos_confirmados: string, ajustes: string, saldo: string, por_verificar: string}
 * @phpstan-type GrupoSituacion array{viviendas: int, saldo_centavos: int, por_verificar_centavos: int}
 */
class ReporteVecinosSaldosRepositorio
{
    /**
     * Situación de la vivienda según su saldo en centavos, igual en PostgreSQL y en SQLite
     */
    private const SITUACION = "case when round(saldos.saldo * 100) > 0 then 'pendiente' when round(saldos.saldo * 100) < 0 then 'a_favor' else 'al_dia' end";

    /**
     * Cantidad de viviendas y sumas en centavos de cada situación, sobre todos los resultados
     *
     * @param  FiltrosVecinos  $filtros
     * @return array<string, GrupoSituacion>
     */
    public function totalesPorSituacion(int $residencialId, array $filtros): array
    {
        // La suma en centavos no pierde precisión en ninguna base de datos
        return $this->viviendas($residencialId, $filtros)
            ->selectRaw(self::SITUACION.' as situacion, count(*) as viviendas, sum(round(saldos.saldo * 100)) as saldo_centavos, sum(round(saldos.total_por_verificar * 100)) as por_verificar_centavos')
            ->groupByRaw(self::SITUACION)
            ->get()
            ->mapWithKeys(fn (stdClass $fila): array => [(string) $fila->situacion => [
                'viviendas' => (int) $fila->viviendas,
                'saldo_centavos' => (int) $fila->saldo_centavos,
                'por_verificar_centavos' => (int) $fila->por_verificar_centavos,
            ]])
            ->all();
    }

    /**
     * Página de viviendas ordenadas por código
     *
     * @param  FiltrosVecinos  $filtros
     * @return LengthAwarePaginator<int, FilaVecino>
     */
    public function paginar(int $residencialId, array $filtros, int $porPagina): LengthAwarePaginator
    {
        /** @var LengthAwarePaginator<int, stdClass> $pagina */
        $pagina = $this->conDatos($this->viviendas($residencialId, $filtros))
            ->paginate($porPagina)
            ->withQueryString();

        return $pagina->through(fn (stdClass $fila): array => $this->fila($fila));
    }

    /**
     * Cantidad de viviendas con los filtros, sin cargarlas
     *
     * @param  FiltrosVecinos  $filtros
     */
    public function contar(int $residencialId, array $filtros): int
    {
        return $this->viviendas($residencialId, $filtros)->count();
    }

    /**
     * Viviendas con los filtros hasta el límite; quien llama cuenta antes, así que no deja ninguna fuera
     *
     * @param  FiltrosVecinos  $filtros
     * @return list<FilaVecino>
     */
    public function todas(int $residencialId, array $filtros, int $limite): array
    {
        return array_values($this->conDatos($this->viviendas($residencialId, $filtros))
            ->limit($limite)
            ->get()
            ->map(fn (stdClass $fila): array => $this->fila($fila))
            ->all());
    }

    /**
     * Tipos de vivienda del residencial para el filtro, incluidos los inactivos
     *
     * @return list<array{id: int, nombre: string, activo: bool}>
     */
    public function tipos(int $residencialId): array
    {
        return array_values(DB::table('tipos_vivienda')
            ->where('residencial_id', $residencialId)
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'activo'])
            ->map(fn (stdClass $fila): array => ['id' => (int) $fila->id, 'nombre' => (string) $fila->nombre, 'activo' => (bool) $fila->activo])
            ->all());
    }

    /**
     * Viviendas del residencial con su saldo oficial y su responsable de pago vigente, si tiene
     *
     * Hay como máximo un responsable vigente por vivienda, así que la unión no repite viviendas.
     *
     * @param  FiltrosVecinos  $filtros
     */
    private function viviendas(int $residencialId, array $filtros): Builder
    {
        return DB::table('viviendas')
            ->join('v_saldos_vivienda as saldos', 'saldos.vivienda_id', '=', 'viviendas.id')
            ->leftJoin('vivienda_residentes as responsable', function (JoinClause $join) use ($residencialId) {
                $join->on('responsable.vivienda_id', '=', 'viviendas.id')
                    ->where('responsable.residencial_id', $residencialId)
                    ->where('responsable.es_responsable_pago', true)
                    ->whereNull('responsable.fecha_fin');
            })
            ->leftJoin('residentes', 'residentes.id', '=', 'responsable.residente_id')
            ->where('viviendas.residencial_id', $residencialId)
            ->where('saldos.residencial_id', $residencialId)
            ->when($filtros['situacion'] === 'pendiente', fn (Builder $query) => $query->whereRaw('round(saldos.saldo * 100) > 0'))
            ->when($filtros['situacion'] === 'al_dia', fn (Builder $query) => $query->whereRaw('round(saldos.saldo * 100) = 0'))
            ->when($filtros['situacion'] === 'a_favor', fn (Builder $query) => $query->whereRaw('round(saldos.saldo * 100) < 0'))
            ->when($filtros['activa'] !== null, fn (Builder $query) => $query->where('viviendas.activa', $filtros['activa']))
            ->when($filtros['tipo_vivienda_id'] !== null, fn (Builder $query) => $query->where('viviendas.tipo_vivienda_id', $filtros['tipo_vivienda_id']))
            ->when($filtros['ocupacion'] !== null, fn (Builder $query) => $query->where('viviendas.estado_ocupacion', $filtros['ocupacion']))
            ->when($filtros['buscar'] !== null, function (Builder $query) use ($filtros) {
                $patron = Busqueda::patron((string) $filtros['buscar']);

                // El nombre completo permite buscar nombres y apellidos juntos
                $query->where(fn (Builder $query) => $query
                    ->whereRaw(Busqueda::columna('viviendas.codigo').' like ?', [$patron])
                    ->orWhereRaw(Busqueda::columna("residentes.nombres || ' ' || residentes.apellidos").' like ?', [$patron]));
            });
    }

    /**
     * Columnas que muestra el reporte
     */
    private function conDatos(Builder $consulta): Builder
    {
        return $consulta
            ->leftJoin('tipos_vivienda', 'tipos_vivienda.id', '=', 'viviendas.tipo_vivienda_id')
            ->orderBy('viviendas.codigo')
            ->orderBy('viviendas.id')
            ->select([
                'viviendas.id as vivienda_id',
                'viviendas.codigo',
                'tipos_vivienda.nombre as tipo',
                'viviendas.estado_ocupacion',
                'viviendas.activa',
                'residentes.nombres',
                'residentes.apellidos',
                'saldos.total_cargos',
                'saldos.total_pagos_confirmados',
                'saldos.total_ajustes',
                'saldos.saldo',
                'saldos.total_por_verificar',
            ]);
    }

    /**
     * @return FilaVecino
     */
    private function fila(stdClass $fila): array
    {
        return [
            'vivienda_id' => (int) $fila->vivienda_id,
            'codigo' => (string) $fila->codigo,
            'tipo' => $fila->tipo === null ? null : (string) $fila->tipo,
            'ocupacion' => (string) $fila->estado_ocupacion,
            'activa' => (bool) $fila->activa,
            'responsable' => $fila->nombres === null ? null : trim("{$fila->nombres} {$fila->apellidos}"),
            'cargos' => (string) $fila->total_cargos,
            'pagos_confirmados' => (string) $fila->total_pagos_confirmados,
            'ajustes' => (string) $fila->total_ajustes,
            'saldo' => (string) $fila->saldo,
            'por_verificar' => (string) $fila->total_por_verificar,
        ];
    }
}
