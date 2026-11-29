<?php

namespace Patronato\Persistencia\Repositorios;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Patronato\Persistencia\Models\Pago;
use stdClass;

/**
 * Consultas del reporte de transferencias por fecha de pago
 *
 * Nunca lee la cuenta receptora.
 *
 * @phpstan-type FiltrosTransferencias array{desde: string, hasta: string, estado: string|null, origen: string|null, vivienda_id: int|null}
 * @phpstan-type FilaTransferencia array{id: int, fecha_pago: string, vivienda: string, monto: string, banco: string|null, numero_referencia: string|null, origen: string, estado: string, registrado_por: string|null, verificado_por: string|null, verificado_en: string|null, motivo_rechazo: string|null, motivo_anulacion: string|null}
 */
class ReporteTransferenciasRepositorio
{
    /**
     * Cantidad y monto en centavos de cada estado con los filtros, sobre todos los resultados
     *
     * @param  FiltrosTransferencias  $filtros
     * @return array<string, array{pagos: int, centavos: int}>
     */
    public function totalesPorEstado(int $residencialId, array $filtros): array
    {
        // La suma en centavos no pierde precisión en ninguna base de datos
        return $this->transferencias($residencialId, $filtros)
            ->groupBy('pagos.estado')
            ->selectRaw('pagos.estado, count(*) as pagos, sum(round(pagos.monto * 100)) as centavos')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (stdClass $fila): array => [(string) $fila->estado => ['pagos' => (int) $fila->pagos, 'centavos' => (int) $fila->centavos]])
            ->all();
    }

    /**
     * Página de las transferencias de los estados indicados, de la más reciente a la más antigua
     *
     * @param  FiltrosTransferencias  $filtros
     * @param  list<string>  $estados
     * @return LengthAwarePaginator<int, FilaTransferencia>
     */
    public function paginar(int $residencialId, array $filtros, array $estados, int $porPagina): LengthAwarePaginator
    {
        /** @var LengthAwarePaginator<int, stdClass> $pagina */
        $pagina = $this->conDatos($this->transferencias($residencialId, $filtros)->whereIn('pagos.estado', $estados))
            ->toBase()
            ->paginate($porPagina)
            ->withQueryString();

        return $pagina->through(fn (stdClass $fila): array => $this->fila($fila));
    }

    /**
     * Cantidad de transferencias con los filtros, de todos los estados, sin cargarlas
     *
     * @param  FiltrosTransferencias  $filtros
     */
    public function contar(int $residencialId, array $filtros): int
    {
        return $this->transferencias($residencialId, $filtros)->count();
    }

    /**
     * Transferencias con los filtros, de todos los estados, hasta el límite
     *
     * Quien llama cuenta antes, así que el límite nunca deja transferencias fuera.
     *
     * @param  FiltrosTransferencias  $filtros
     * @return list<FilaTransferencia>
     */
    public function todas(int $residencialId, array $filtros, int $limite): array
    {
        return array_values($this->conDatos($this->transferencias($residencialId, $filtros))
            ->limit($limite)
            ->toBase()
            ->get()
            ->map(fn (stdClass $fila): array => $this->fila($fila))
            ->all());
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
     * Transferencias del residencial con los filtros; las fechas son de fecha_pago, que ya es la de Honduras
     *
     * @param  FiltrosTransferencias  $filtros
     * @return Builder<Pago>
     */
    private function transferencias(int $residencialId, array $filtros): Builder
    {
        return Pago::query()
            ->where('pagos.residencial_id', $residencialId)
            ->where('pagos.forma_pago', Pago::TRANSFERENCIA)
            ->whereDate('pagos.fecha_pago', '>=', $filtros['desde'])
            ->whereDate('pagos.fecha_pago', '<=', $filtros['hasta'])
            ->when($filtros['estado'] !== null, fn (Builder $query) => $query->where('pagos.estado', $filtros['estado']))
            ->when($filtros['origen'] !== null, fn (Builder $query) => $query->where('pagos.origen', $filtros['origen']))
            ->when($filtros['vivienda_id'] !== null, fn (Builder $query) => $query->where('pagos.vivienda_id', $filtros['vivienda_id']));
    }

    /**
     * Columnas que muestra el reporte, sin la cuenta receptora
     *
     * @param  Builder<Pago>  $consulta
     * @return Builder<Pago>
     */
    private function conDatos(Builder $consulta): Builder
    {
        return $consulta
            ->join('viviendas', 'viviendas.id', '=', 'pagos.vivienda_id')
            ->leftJoin('users as registro', 'registro.id', '=', 'pagos.registrado_por')
            ->leftJoin('users as verificacion', 'verificacion.id', '=', 'pagos.verificado_por')
            ->orderByDesc('pagos.fecha_pago')
            ->orderByDesc('pagos.id')
            ->select([
                'pagos.id',
                'pagos.fecha_pago',
                'viviendas.codigo as vivienda',
                'pagos.monto',
                'pagos.banco',
                'pagos.numero_referencia',
                'pagos.origen',
                'pagos.estado',
                'registro.name as registrado_por',
                'verificacion.name as verificado_por',
                'pagos.verificado_en',
                'pagos.motivo_rechazo',
                'pagos.motivo_anulacion',
            ]);
    }

    /**
     * @return FilaTransferencia
     */
    private function fila(stdClass $fila): array
    {
        $texto = fn (mixed $valor): ?string => $valor === null ? null : (string) $valor;

        return [
            'id' => (int) $fila->id,
            'fecha_pago' => substr((string) $fila->fecha_pago, 0, 10),
            'vivienda' => (string) $fila->vivienda,
            'monto' => (string) $fila->monto,
            'banco' => $texto($fila->banco),
            'numero_referencia' => $texto($fila->numero_referencia),
            'origen' => (string) $fila->origen,
            'estado' => (string) $fila->estado,
            'registrado_por' => $texto($fila->registrado_por),
            'verificado_por' => $texto($fila->verificado_por),
            'verificado_en' => $texto($fila->verificado_en),
            'motivo_rechazo' => $texto($fila->motivo_rechazo),
            'motivo_anulacion' => $texto($fila->motivo_anulacion),
        ];
    }
}
