<?php

namespace Patronato\Persistencia\Repositorios;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Patronato\Persistencia\Models\CategoriaFinanciera;
use Patronato\Persistencia\Models\Egreso;
use stdClass;

/**
 * Consultas del reporte de gastos por categoría y proveedor
 *
 * Nunca lee la ruta de la factura: solo si el gasto tiene una.
 *
 * @phpstan-type FiltrosGastos array{desde: string, hasta: string, categoria_id: int|null, proveedor: string|null, sin_proveedor: bool}
 * @phpstan-type GrupoGastos array{estado: string, categoria_id: int, categoria: string, proveedor: string|null, gastos: int, centavos: int}
 * @phpstan-type FilaGasto array{id: int, fecha: string, categoria: string, proveedor: string|null, concepto: string, numero_comprobante: string, forma_pago: string|null, monto: string, estado: string, factura: bool, registrado_por: string|null, motivo_anulacion: string|null}
 */
class ReporteGastosRepositorio
{
    /**
     * Caracteres que, solos, dejan a un gasto sin proveedor; el espacio va escrito en la expresión
     */
    private const BLANCOS = ["\t", "\n", "\r"];

    /**
     * Verdadera si el proveedor es nulo, vacío o solo tiene espacios, tabuladores o saltos de línea
     *
     * Usa solo replace y coalesce, que se comportan igual en PostgreSQL y en SQLite.
     */
    private const SIN_PROVEEDOR = "replace(replace(replace(replace(coalesce(egresos.proveedor, ''), ' ', ''), ?, ''), ?, ''), ?, '') = ''";

    private const CON_PROVEEDOR = 'not ('.self::SIN_PROVEEDOR.')';

    /**
     * La misma regla para las consultas que solo leen la tabla de egresos
     */
    private const CON_PROVEEDOR_PROPIO = "not (replace(replace(replace(replace(coalesce(proveedor, ''), ' ', ''), ?, ''), ?, ''), ?, '') = '')";

    /**
     * Cantidad y monto en centavos por estado, categoría y proveedor, sobre todos los resultados
     *
     * Los gastos sin proveedor forman un solo grupo por categoría, con el proveedor en null.
     * Los proveedores con texto se agrupan tal como están guardados.
     *
     * @param  FiltrosGastos  $filtros
     * @return list<GrupoGastos>
     */
    public function totales(int $residencialId, array $filtros): array
    {
        // La suma en centavos no pierde precisión en ninguna base de datos
        $conProveedor = $this->gastos($residencialId, $filtros)
            ->whereRaw(self::CON_PROVEEDOR, self::BLANCOS)
            ->groupBy('egresos.estado', 'categorias_financieras.id', 'categorias_financieras.nombre', 'egresos.proveedor')
            ->orderBy('categorias_financieras.nombre')
            ->orderBy('egresos.proveedor')
            ->selectRaw('egresos.estado, categorias_financieras.id as categoria_id, categorias_financieras.nombre as categoria, egresos.proveedor, count(*) as gastos, sum(round(egresos.monto * 100)) as centavos')
            ->toBase()
            ->get();

        $sinProveedor = $this->gastos($residencialId, $filtros)
            ->whereRaw(self::SIN_PROVEEDOR, self::BLANCOS)
            ->groupBy('egresos.estado', 'categorias_financieras.id', 'categorias_financieras.nombre')
            ->orderBy('categorias_financieras.nombre')
            ->selectRaw('egresos.estado, categorias_financieras.id as categoria_id, categorias_financieras.nombre as categoria, null as proveedor, count(*) as gastos, sum(round(egresos.monto * 100)) as centavos')
            ->toBase()
            ->get();

        return array_values($conProveedor->concat($sinProveedor)
            ->map(fn (stdClass $fila): array => [
                'estado' => (string) $fila->estado,
                'categoria_id' => (int) $fila->categoria_id,
                'categoria' => (string) $fila->categoria,
                'proveedor' => $fila->proveedor === null ? null : (string) $fila->proveedor,
                'gastos' => (int) $fila->gastos,
                'centavos' => (int) $fila->centavos,
            ])
            ->all());
    }

    /**
     * Página de los gastos de un estado, del más reciente al más antiguo
     *
     * @param  FiltrosGastos  $filtros
     * @return LengthAwarePaginator<int, FilaGasto>
     */
    public function paginar(int $residencialId, array $filtros, string $estado, int $porPagina): LengthAwarePaginator
    {
        /** @var LengthAwarePaginator<int, stdClass> $pagina */
        $pagina = $this->conDatos($this->gastos($residencialId, $filtros)->where('egresos.estado', $estado))
            ->toBase()
            ->paginate($porPagina)
            ->withQueryString();

        return $pagina->through(fn (stdClass $fila): array => $this->fila($fila));
    }

    /**
     * Cantidad de gastos individuales con los filtros, vigentes y anulados, sin cargarlos
     *
     * @param  FiltrosGastos  $filtros
     */
    public function contar(int $residencialId, array $filtros): int
    {
        return $this->gastos($residencialId, $filtros)->count();
    }

    /**
     * Gastos con los filtros, vigentes y anulados, hasta el límite
     *
     * Quien llama cuenta antes, así que el límite nunca deja gastos fuera.
     *
     * @param  FiltrosGastos  $filtros
     * @return list<FilaGasto>
     */
    public function todos(int $residencialId, array $filtros, int $limite): array
    {
        return array_values($this->conDatos($this->gastos($residencialId, $filtros))
            ->limit($limite)
            ->toBase()
            ->get()
            ->map(fn (stdClass $fila): array => $this->fila($fila))
            ->all());
    }

    /**
     * Categorías de egreso del residencial para el filtro, incluidas las inactivas
     *
     * @return list<array{id: int, nombre: string, activa: bool}>
     */
    public function categorias(int $residencialId): array
    {
        return array_values(DB::table('categorias_financieras')
            ->where('residencial_id', $residencialId)
            ->where('tipo', CategoriaFinanciera::EGRESO)
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'activa'])
            ->map(fn (stdClass $fila): array => ['id' => (int) $fila->id, 'nombre' => (string) $fila->nombre, 'activa' => (bool) $fila->activa])
            ->all());
    }

    /**
     * Proveedores con texto de los gastos del residencial, escritos tal como están guardados
     *
     * @return list<string>
     */
    public function proveedores(int $residencialId): array
    {
        return array_values(DB::table('egresos')
            ->where('residencial_id', $residencialId)
            ->whereRaw(self::CON_PROVEEDOR_PROPIO, self::BLANCOS)
            ->distinct()
            ->orderBy('proveedor')
            ->pluck('proveedor')
            ->map(fn (mixed $proveedor): string => (string) $proveedor)
            ->all());
    }

    /**
     * Indica si algún gasto del residencial tiene exactamente ese proveedor
     */
    public function existeProveedor(int $residencialId, string $proveedor): bool
    {
        return DB::table('egresos')
            ->where('residencial_id', $residencialId)
            ->where('proveedor', $proveedor)
            ->exists();
    }

    /**
     * Gastos del residencial con los filtros; las fechas son las del gasto, no las de registro
     *
     * @param  FiltrosGastos  $filtros
     * @return Builder<Egreso>
     */
    private function gastos(int $residencialId, array $filtros): Builder
    {
        return Egreso::query()
            ->join('categorias_financieras', 'categorias_financieras.id', '=', 'egresos.categoria_id')
            ->where('egresos.residencial_id', $residencialId)
            ->where('categorias_financieras.residencial_id', $residencialId)
            ->whereBetween('egresos.fecha', [$filtros['desde'], $filtros['hasta']])
            ->when($filtros['categoria_id'] !== null, fn (Builder $query) => $query->where('egresos.categoria_id', $filtros['categoria_id']))
            ->when($filtros['proveedor'] !== null, fn (Builder $query) => $query->where('egresos.proveedor', $filtros['proveedor']))
            ->when($filtros['sin_proveedor'], fn (Builder $query) => $query->whereRaw(self::SIN_PROVEEDOR, self::BLANCOS));
    }

    /**
     * Columnas que muestra el detalle, sin la ruta de la factura
     *
     * @param  Builder<Egreso>  $consulta
     * @return Builder<Egreso>
     */
    private function conDatos(Builder $consulta): Builder
    {
        return $consulta
            ->leftJoin('users as registro', 'registro.id', '=', 'egresos.registrado_por')
            ->orderByDesc('egresos.fecha')
            ->orderByDesc('egresos.id')
            ->select([
                'egresos.id',
                'egresos.fecha',
                'categorias_financieras.nombre as categoria',
                'egresos.proveedor',
                'egresos.concepto',
                'egresos.numero_comprobante',
                'egresos.forma_pago',
                'egresos.monto',
                'egresos.estado',
                'registro.name as registrado_por',
                'egresos.motivo_anulacion',
            ])
            ->selectRaw('case when egresos.factura_path is null then 0 else 1 end as factura');
    }

    /**
     * @return FilaGasto
     */
    private function fila(stdClass $fila): array
    {
        $texto = fn (mixed $valor): ?string => $valor === null ? null : (string) $valor;

        return [
            'id' => (int) $fila->id,
            'fecha' => substr((string) $fila->fecha, 0, 10),
            'categoria' => (string) $fila->categoria,
            'proveedor' => $texto($fila->proveedor),
            'concepto' => (string) $fila->concepto,
            'numero_comprobante' => (string) $fila->numero_comprobante,
            'forma_pago' => $texto($fila->forma_pago),
            'monto' => (string) $fila->monto,
            'estado' => (string) $fila->estado,
            'factura' => (int) $fila->factura === 1,
            'registrado_por' => $texto($fila->registrado_por),
            'motivo_anulacion' => $texto($fila->motivo_anulacion),
        ];
    }
}
