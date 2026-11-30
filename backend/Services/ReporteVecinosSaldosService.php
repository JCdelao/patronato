<?php

namespace Patronato\Backend\Services;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Patronato\Backend\Reportes\ExportadorVecinosSaldos;
use Patronato\Backend\Reportes\ExportadorVecinosSaldosExcel;
use Patronato\Backend\Reportes\ExportadorVecinosSaldosPdf;
use Patronato\Backend\Reportes\ReporteVecinosSaldos;
use Patronato\Persistencia\Models\User;
use Patronato\Persistencia\Repositorios\ReporteVecinosSaldosRepositorio;

/**
 * Vecinos y saldos: todas las viviendas con su saldo oficial y su responsable de pago
 *
 * Reglas:
 * - El saldo es el de v_saldos_vivienda (cargos - pagos confirmados + ajustes), sin recalcularlo.
 * - Entran las viviendas activas e inactivas con saldo pendiente, en cero o a favor.
 * - La situación se decide en centavos: mayor que cero pendiente, cero al día y menor que cero a favor.
 * - Lo pendiente de verificar se muestra aparte y no reduce el saldo.
 * - Del responsable de pago vigente solo se muestra el nombre; sin responsable se indica.
 * - La auditoría solo registra si se usó la búsqueda, nunca el texto buscado.
 * - El límite de registros solo aplica a la exportación; la pantalla muestra todo por páginas.
 *
 * @phpstan-import-type FiltrosVecinos from ReporteVecinosSaldosRepositorio
 * @phpstan-import-type FilaVecino from ReporteVecinosSaldosRepositorio
 * @phpstan-import-type Fila from ReporteVecinosSaldos
 * @phpstan-import-type Resumen from ReporteVecinosSaldos
 */
class ReporteVecinosSaldosService
{
    public const FORMATOS = ['pdf', 'excel'];

    /**
     * Nombre del reporte en la auditoría de exportaciones
     */
    public const REPORTE = 'vecinos_saldos';

    public const POR_PAGINA = 50;

    public const MAXIMO_BUSQUEDA = 100;

    public function __construct(
        private ReporteVecinosSaldosRepositorio $vecinos,
        private PeriodoService $periodos,
        private ExportadorVecinosSaldosPdf $pdf,
        private ExportadorVecinosSaldosExcel $excel,
        private ExportacionReportesService $exportacion,
    ) {}

    /**
     * Tipos de vivienda del residencial para el filtro
     *
     * @return list<array{id: int, nombre: string, activo: bool}>
     */
    public function tipos(int $residencialId): array
    {
        return $this->vecinos->tipos($residencialId);
    }

    /**
     * Viviendas y saldos de cada situación y los totales, sobre todos los resultados filtrados
     *
     * @param  FiltrosVecinos  $filtros
     * @return Resumen
     */
    public function resumen(int $residencialId, array $filtros): array
    {
        $grupos = $this->vecinos->totalesPorSituacion($residencialId, $filtros);
        $dato = fn (string $situacion, string $clave): int => $grupos[$situacion][$clave] ?? 0;

        $porVerificar = array_sum(array_map(fn (string $situacion): int => $dato($situacion, 'por_verificar_centavos'), array_keys(ReporteVecinosSaldos::SITUACIONES)));

        return [
            'situaciones' => array_map(fn (string $situacion): array => [
                'situacion' => $situacion,
                'viviendas' => $dato($situacion, 'viviendas'),
                'saldo' => AplicacionPagoService::monto($dato($situacion, 'saldo_centavos')),
                'por_verificar' => AplicacionPagoService::monto($dato($situacion, 'por_verificar_centavos')),
            ], array_keys(ReporteVecinosSaldos::SITUACIONES)),
            'viviendas' => array_sum(array_map(fn (string $situacion): int => $dato($situacion, 'viviendas'), array_keys(ReporteVecinosSaldos::SITUACIONES))),
            'por_cobrar' => AplicacionPagoService::monto($dato('pendiente', 'saldo_centavos')),
            // El saldo a favor se muestra como monto positivo
            'a_favor' => AplicacionPagoService::monto(-$dato('a_favor', 'saldo_centavos')),
            'neto' => AplicacionPagoService::monto($dato('pendiente', 'saldo_centavos') + $dato('a_favor', 'saldo_centavos')),
            'por_verificar' => AplicacionPagoService::monto($porVerificar),
        ];
    }

    /**
     * Página de viviendas para la pantalla
     *
     * @param  FiltrosVecinos  $filtros
     * @return LengthAwarePaginator<int, Fila>
     */
    public function listado(int $residencialId, array $filtros): LengthAwarePaginator
    {
        return $this->vecinos->paginar($residencialId, $filtros, self::POR_PAGINA)
            ->through(fn (array $fila): array => $this->presentar($fila));
    }

    /**
     * Reporte completo con los filtros, el mismo que muestra la pantalla
     *
     * @param  FiltrosVecinos  $filtros
     */
    public function generar(int $residencialId, array $filtros): ReporteVecinosSaldos
    {
        $tipo = null;

        foreach ($this->tipos($residencialId) as $opcion) {
            if ($opcion['id'] === $filtros['tipo_vivienda_id']) {
                $tipo = $opcion['nombre'];
            }
        }

        return new ReporteVecinosSaldos(
            filtros: [...$this->filtrosAuditados($filtros), 'tipo_vivienda' => $tipo],
            resumen: $this->resumen($residencialId, $filtros),
            viviendas: array_map(
                fn (array $fila): array => $this->presentar($fila),
                $this->vecinos->todas($residencialId, $filtros, ExportacionReportesService::MAXIMO_REGISTROS),
            ),
        );
    }

    /**
     * Elige el exportador del formato pedido
     */
    public function exportador(string $formato): ExportadorVecinosSaldos
    {
        return match ($formato) {
            'pdf' => $this->pdf,
            'excel' => $this->excel,
            default => throw new InvalidArgumentException("Formato no disponible: {$formato}"),
        };
    }

    /**
     * Archivo con las viviendas y el resumen de los filtros de la pantalla
     *
     * El límite cuenta las viviendas antes de cargarlas.
     *
     * @param  FiltrosVecinos  $filtros
     * @return array{contenido: string, tipo: string, nombre: string}
     *
     * @throws ValidationException si hay más viviendas de las que caben en el archivo
     */
    public function exportar(User $usuario, array $filtros, string $formato): array
    {
        $residencialId = (int) $usuario->residencial_id;
        $exportador = $this->exportador($formato);

        $contenido = $this->exportacion->exportar(
            $usuario,
            self::REPORTE,
            $formato,
            $this->filtrosAuditados($filtros),
            $this->vecinos->contar($residencialId, $filtros),
            fn (): string => $exportador->exportar($this->generar($residencialId, $filtros), $this->exportacion->encabezado($usuario)),
        );

        return [
            'contenido' => $contenido,
            'tipo' => $exportador->tipoContenido(),
            'nombre' => 'vecinos-saldos-'.$this->periodos->hoy()->toDateString().'.'.$exportador->extension(),
        ];
    }

    /**
     * Filtros que se pueden guardar: de la búsqueda solo queda si se usó
     *
     * @param  FiltrosVecinos  $filtros
     * @return array{situacion: string|null, activa: bool|null, tipo_vivienda_id: int|null, ocupacion: string|null, buscar: bool}
     */
    private function filtrosAuditados(array $filtros): array
    {
        return [
            'situacion' => $filtros['situacion'],
            'activa' => $filtros['activa'],
            'tipo_vivienda_id' => $filtros['tipo_vivienda_id'],
            'ocupacion' => $filtros['ocupacion'],
            'buscar' => $filtros['buscar'] !== null,
        ];
    }

    /**
     * Fila con los montos en dos decimales, la situación en centavos y los textos en español
     *
     * @param  FilaVecino  $fila
     * @return Fila
     */
    private function presentar(array $fila): array
    {
        $monto = fn (string $valor): string => AplicacionPagoService::monto(AplicacionPagoService::centavos($valor));
        $saldo = AplicacionPagoService::centavos($fila['saldo']);
        $situacion = $saldo > 0 ? 'pendiente' : ($saldo < 0 ? 'a_favor' : 'al_dia');

        return [
            'vivienda_id' => $fila['vivienda_id'],
            'codigo' => $fila['codigo'],
            'tipo' => $fila['tipo'],
            'ocupacion' => $fila['ocupacion'],
            'ocupacion_texto' => ReporteVecinosSaldos::ocupacion($fila['ocupacion']),
            'activa' => $fila['activa'],
            'responsable' => $fila['responsable'],
            'cargos' => $monto($fila['cargos']),
            'pagos_confirmados' => $monto($fila['pagos_confirmados']),
            'ajustes' => $monto($fila['ajustes']),
            'saldo' => AplicacionPagoService::monto($saldo),
            'situacion' => $situacion,
            'situacion_texto' => ReporteVecinosSaldos::situacion($situacion),
            'por_verificar' => $monto($fila['por_verificar']),
        ];
    }
}
