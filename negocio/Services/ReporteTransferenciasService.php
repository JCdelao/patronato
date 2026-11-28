<?php

namespace Patronato\Negocio\Services;

use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Patronato\Negocio\Reportes\ExportadorTransferencias;
use Patronato\Negocio\Reportes\ExportadorTransferenciasExcel;
use Patronato\Negocio\Reportes\ExportadorTransferenciasPdf;
use Patronato\Negocio\Reportes\ReporteTransferencias;
use Patronato\Negocio\Reportes\TransferenciasTextos;
use Patronato\Persistencia\Models\Pago;
use Patronato\Persistencia\Models\User;
use Patronato\Persistencia\Repositorios\ReporteTransferenciasRepositorio;

/**
 * Transferencias pendientes y confirmadas por fecha de pago, para conciliar con el banco
 *
 * Reglas:
 * - Solo transferencias del residencial, filtradas por fecha_pago, no por la fecha de verificación.
 * - Las pendientes y las reportadas por el vecino nunca se suman a lo confirmado.
 * - Las rechazadas y las anuladas van aparte y no suman en ningún total.
 * - Los totales cuentan todos los resultados filtrados, no solo la página visible.
 * - Se muestra el número de referencia; la cuenta receptora no se consulta.
 * - El límite de registros solo aplica a la exportación; la pantalla muestra todo por páginas.
 *
 * @phpstan-import-type FiltrosTransferencias from ReporteTransferenciasRepositorio
 * @phpstan-import-type FilaTransferencia from ReporteTransferenciasRepositorio
 * @phpstan-import-type Fila from ReporteTransferencias
 * @phpstan-import-type Totales from ReporteTransferencias
 */
class ReporteTransferenciasService
{
    public const FORMATOS = ['pdf', 'excel'];

    /**
     * Nombre del reporte en la auditoría de exportaciones
     */
    public const REPORTE = 'transferencias';

    public const POR_PAGINA = 50;

    public const VIGENTES = 'vigentes';

    public const SIN_EFECTO = 'sin_efecto';

    public const SECCIONES = [self::VIGENTES, self::SIN_EFECTO];

    /**
     * Estados de cada sección, en el orden en que se muestran
     */
    public const ESTADOS_DE = [
        self::VIGENTES => [Pago::PENDIENTE_VERIFICACION, Pago::REPORTADO_POR_VECINO, Pago::CONFIRMADO],
        self::SIN_EFECTO => [Pago::RECHAZADO, Pago::ANULADO],
    ];

    public const ESTADOS = [Pago::PENDIENTE_VERIFICACION, Pago::REPORTADO_POR_VECINO, Pago::CONFIRMADO, Pago::RECHAZADO, Pago::ANULADO];

    private const ZONA_LOCAL = 'America/Tegucigalpa';

    public function __construct(
        private ReporteTransferenciasRepositorio $transferencias,
        private PeriodoService $periodos,
        private ExportadorTransferenciasPdf $pdf,
        private ExportadorTransferenciasExcel $excel,
        private ExportacionReportesService $exportacion,
    ) {}

    /**
     * El mes en curso hasta hoy, en la hora de Honduras
     *
     * @return array{desde: string, hasta: string}
     */
    public function fechasPredeterminadas(): array
    {
        $hoy = $this->periodos->hoy();

        return ['desde' => $hoy->startOfMonth()->toDateString(), 'hasta' => $hoy->toDateString()];
    }

    /**
     * Viviendas del residencial para el filtro
     *
     * @return list<array{id: int, codigo: string}>
     */
    public function viviendas(int $residencialId): array
    {
        return $this->transferencias->viviendas($residencialId);
    }

    /**
     * Totales por estado y por sección sobre todos los resultados filtrados
     *
     * @param  FiltrosTransferencias  $filtros
     * @return Totales
     */
    public function totales(int $residencialId, array $filtros): array
    {
        $porEstado = $this->transferencias->totalesPorEstado($residencialId, $filtros);

        $grupo = fn (array $estados): array => [
            'pagos' => array_sum(array_map(fn (string $estado): int => $porEstado[$estado]['pagos'] ?? 0, $estados)),
            'monto' => AplicacionPagoService::monto(array_sum(array_map(fn (string $estado): int => $porEstado[$estado]['centavos'] ?? 0, $estados))),
        ];

        return [
            'estados' => array_map(fn (string $estado): array => ['estado' => $estado, ...$grupo([$estado])], self::ESTADOS),
            'pendientes' => $grupo([Pago::PENDIENTE_VERIFICACION, Pago::REPORTADO_POR_VECINO]),
            'confirmadas' => $grupo([Pago::CONFIRMADO]),
            'vigentes' => $grupo(self::ESTADOS_DE[self::VIGENTES]),
            'sin_efecto' => $grupo(self::ESTADOS_DE[self::SIN_EFECTO]),
        ];
    }

    /**
     * Página de una sección para la pantalla
     *
     * @param  FiltrosTransferencias  $filtros
     * @return LengthAwarePaginator<int, Fila>
     */
    public function listado(int $residencialId, array $filtros, string $seccion): LengthAwarePaginator
    {
        if (! in_array($seccion, self::SECCIONES, true)) {
            throw new InvalidArgumentException("Sección no válida: {$seccion}");
        }

        return $this->transferencias->paginar($residencialId, $filtros, self::ESTADOS_DE[$seccion], self::POR_PAGINA)
            ->through(fn (array $fila): array => $this->presentar($fila));
    }

    /**
     * Reporte completo con los filtros, el mismo que muestra la pantalla
     *
     * @param  FiltrosTransferencias  $filtros
     */
    public function generar(int $residencialId, array $filtros): ReporteTransferencias
    {
        $filas = array_map(
            fn (array $fila): array => $this->presentar($fila),
            $this->transferencias->todas($residencialId, $filtros, ExportacionReportesService::MAXIMO_REGISTROS),
        );

        $vivienda = null;

        foreach ($this->viviendas($residencialId) as $opcion) {
            if ($opcion['id'] === $filtros['vivienda_id']) {
                $vivienda = $opcion['codigo'];
            }
        }

        return new ReporteTransferencias(
            filtros: [...$filtros, 'vivienda' => $vivienda],
            totales: $this->totales($residencialId, $filtros),
            vigentes: array_values(array_filter($filas, fn (array $fila): bool => in_array($fila['estado'], self::ESTADOS_DE[self::VIGENTES], true))),
            sinEfecto: array_values(array_filter($filas, fn (array $fila): bool => in_array($fila['estado'], self::ESTADOS_DE[self::SIN_EFECTO], true))),
        );
    }

    /**
     * Elige el exportador del formato pedido
     */
    public function exportador(string $formato): ExportadorTransferencias
    {
        return match ($formato) {
            'pdf' => $this->pdf,
            'excel' => $this->excel,
            default => throw new InvalidArgumentException("Formato no disponible: {$formato}"),
        };
    }

    /**
     * Archivo con las dos secciones y los filtros de la pantalla
     *
     * El límite cuenta las transferencias de las dos secciones antes de cargarlas.
     *
     * @param  FiltrosTransferencias  $filtros
     * @return array{contenido: string, tipo: string, nombre: string}
     *
     * @throws ValidationException si hay más transferencias de las que caben en el archivo
     */
    public function exportar(User $usuario, array $filtros, string $formato): array
    {
        $residencialId = (int) $usuario->residencial_id;
        $exportador = $this->exportador($formato);

        $contenido = $this->exportacion->exportar(
            $usuario,
            self::REPORTE,
            $formato,
            $filtros,
            $this->transferencias->contar($residencialId, $filtros),
            fn (): string => $exportador->exportar($this->generar($residencialId, $filtros), $this->exportacion->encabezado($usuario)),
        );

        return [
            'contenido' => $contenido,
            'tipo' => $exportador->tipoContenido(),
            'nombre' => "transferencias-{$filtros['desde']}_{$filtros['hasta']}.".$exportador->extension(),
        ];
    }

    /**
     * Fila con el origen en español, el monto con dos decimales y la verificación en hora de Honduras
     *
     * @param  FilaTransferencia  $fila
     * @return Fila
     */
    private function presentar(array $fila): array
    {
        return [
            'id' => $fila['id'],
            'fecha_pago' => $fila['fecha_pago'],
            'vivienda' => $fila['vivienda'],
            'monto' => AplicacionPagoService::monto(AplicacionPagoService::centavos($fila['monto'])),
            'banco' => $fila['banco'],
            'numero_referencia' => $fila['numero_referencia'],
            'origen' => $fila['origen'],
            'origen_texto' => TransferenciasTextos::origen($fila['origen']),
            'estado' => $fila['estado'],
            'registrado_por' => $fila['registrado_por'],
            'verificado_por' => $fila['verificado_por'],
            'verificado_en' => $fila['verificado_en'] === null ? null : CarbonImmutable::parse($fila['verificado_en'], 'UTC')->setTimezone(self::ZONA_LOCAL)->format('Y-m-d H:i'),
            'motivo' => $fila['estado'] === Pago::ANULADO ? $fila['motivo_anulacion'] : ($fila['estado'] === Pago::RECHAZADO ? $fila['motivo_rechazo'] : null),
        ];
    }
}
