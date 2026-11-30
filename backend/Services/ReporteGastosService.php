<?php

namespace Patronato\Backend\Services;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Patronato\Backend\Reportes\ExportadorGastos;
use Patronato\Backend\Reportes\ExportadorGastosExcel;
use Patronato\Backend\Reportes\ExportadorGastosPdf;
use Patronato\Backend\Reportes\ReporteGastos;
use Patronato\Persistencia\Models\Egreso;
use Patronato\Persistencia\Models\User;
use Patronato\Persistencia\Repositorios\ReporteGastosRepositorio;

/**
 * Gastos por categoría y proveedor, con los anulados aparte
 *
 * Reglas:
 * - Solo egresos del residencial, filtrados por la fecha del gasto.
 * - Sin proveedor: nulo, vacío o solo espacios, tabuladores o saltos de línea.
 * - Los proveedores con texto no se normalizan: se agrupan y se filtran tal como están guardados.
 * - El filtro de proveedor viaja como una clave base64url para que ningún middleware recorte el texto.
 * - Los anulados no suman en ningún total; los vigentes coinciden con el informe financiero.
 * - La forma de pago y la factura (solo Sí o No) se muestran, pero no filtran.
 * - El límite de registros solo aplica a la exportación; la pantalla muestra todo por páginas.
 *
 * @phpstan-import-type FiltrosGastos from ReporteGastosRepositorio
 * @phpstan-import-type GrupoGastos from ReporteGastosRepositorio
 * @phpstan-import-type FilaGasto from ReporteGastosRepositorio
 * @phpstan-import-type Fila from ReporteGastos
 * @phpstan-import-type Resumen from ReporteGastos
 * @phpstan-import-type Totales from ReporteGastos
 * @phpstan-import-type Seccion from ReporteGastos
 */
class ReporteGastosService
{
    public const FORMATOS = ['pdf', 'excel'];

    /**
     * Nombre del reporte en la auditoría de exportaciones
     */
    public const REPORTE = 'gastos';

    public const POR_PAGINA = 50;

    public const VIGENTES = 'vigentes';

    public const ANULADOS = 'anulados';

    public const SECCIONES = [self::VIGENTES, self::ANULADOS];

    /**
     * Estado de los egresos de cada pestaña
     */
    public const ESTADO_DE = [
        self::VIGENTES => Egreso::VIGENTE,
        self::ANULADOS => Egreso::ANULADO,
    ];

    /**
     * Longitud máxima del proveedor de un egreso
     */
    public const MAXIMO_PROVEEDOR = 150;

    public function __construct(
        private ReporteGastosRepositorio $gastos,
        private PeriodoService $periodos,
        private ExportadorGastosPdf $pdf,
        private ExportadorGastosExcel $excel,
        private ExportacionReportesService $exportacion,
    ) {}

    /**
     * Indica si el texto cuenta como «Sin proveedor», con la misma regla que la consulta
     */
    public static function sinProveedor(?string $proveedor): bool
    {
        return str_replace([' ', "\t", "\n", "\r"], '', (string) $proveedor) === '';
    }

    /**
     * Clave base64url del texto exacto del proveedor
     */
    public static function clave(string $proveedor): string
    {
        return rtrim(strtr(base64_encode($proveedor), '+/', '-_'), '=');
    }

    /**
     * Texto exacto que guarda una clave, o null si la clave no es válida
     */
    public static function proveedorDeClave(string $clave): ?string
    {
        if (preg_match('/^[A-Za-z0-9_-]+$/', $clave) !== 1) {
            return null;
        }

        $texto = base64_decode(strtr($clave, '-_', '+/'), true);

        // Solo una clave escrita como la escribe clave() devuelve el texto
        if ($texto === false || self::clave($texto) !== $clave || ! mb_check_encoding($texto, 'UTF-8')) {
            return null;
        }

        if (mb_strlen($texto) > self::MAXIMO_PROVEEDOR || self::sinProveedor($texto)) {
            return null;
        }

        return $texto;
    }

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
     * Categorías de egreso del residencial para el filtro, incluidas las inactivas
     *
     * @return list<array{id: int, nombre: string, activa: bool}>
     */
    public function categorias(int $residencialId): array
    {
        return $this->gastos->categorias($residencialId);
    }

    /**
     * Proveedores con texto para el filtro, cada uno con su clave
     *
     * @return list<array{clave: string, texto: string}>
     */
    public function proveedores(int $residencialId): array
    {
        return array_map(
            fn (string $proveedor): array => ['clave' => self::clave($proveedor), 'texto' => $proveedor],
            $this->gastos->proveedores($residencialId),
        );
    }

    /**
     * Indica si el proveedor exacto aparece en algún gasto del residencial
     */
    public function existeProveedor(int $residencialId, string $proveedor): bool
    {
        return $this->gastos->existeProveedor($residencialId, $proveedor);
    }

    /**
     * Las tres secciones del resumen y los totales, sobre todos los resultados filtrados
     *
     * @param  FiltrosGastos  $filtros
     * @param  list<array{id: int, nombre: string, activa: bool}>|null  $categorias  en el orden en que se muestran
     * @return array{resumen: Resumen, totales: Totales}
     */
    public function resumen(int $residencialId, array $filtros, ?array $categorias = null): array
    {
        $orden = array_flip(array_column($categorias ?? $this->categorias($residencialId), 'id'));
        $secciones = ['con_proveedor' => [], 'sin_proveedor' => [], 'anulados' => []];

        foreach ($this->gastos->totales($residencialId, $filtros) as $grupo) {
            $seccion = match (true) {
                $grupo['estado'] === Egreso::ANULADO => 'anulados',
                $grupo['proveedor'] === null => 'sin_proveedor',
                default => 'con_proveedor',
            };

            $secciones[$seccion][$grupo['categoria_id']] ??= ['categoria' => $grupo['categoria'], 'grupos' => []];
            $secciones[$seccion][$grupo['categoria_id']]['grupos'][] = $grupo;
        }

        // Las categorías siguen el orden del filtro, el mismo en las tres secciones
        $ordenadas = function (array $porCategoria) use ($orden): array {
            uksort($porCategoria, fn (int $a, int $b): int => ($orden[$a] ?? PHP_INT_MAX) <=> ($orden[$b] ?? PHP_INT_MAX));

            return array_values($porCategoria);
        };

        $resumen = [
            'con_proveedor' => $this->seccion($ordenadas($secciones['con_proveedor']), true),
            'sin_proveedor' => $this->seccion($ordenadas($secciones['sin_proveedor']), false),
            'anulados' => $this->seccion($ordenadas($secciones['anulados']), true),
        ];

        $centavos = fn (array $seccion): int => AplicacionPagoService::centavos($seccion['monto']);

        return [
            'resumen' => $resumen,
            'totales' => [
                'vigentes' => [
                    'gastos' => $resumen['con_proveedor']['gastos'] + $resumen['sin_proveedor']['gastos'],
                    'monto' => AplicacionPagoService::monto($centavos($resumen['con_proveedor']) + $centavos($resumen['sin_proveedor'])),
                ],
                'anulados' => ['gastos' => $resumen['anulados']['gastos'], 'monto' => $resumen['anulados']['monto']],
            ],
        ];
    }

    /**
     * Página de una pestaña para la pantalla
     *
     * @param  FiltrosGastos  $filtros
     * @return LengthAwarePaginator<int, Fila>
     */
    public function listado(int $residencialId, array $filtros, string $seccion): LengthAwarePaginator
    {
        if (! in_array($seccion, self::SECCIONES, true)) {
            throw new InvalidArgumentException("Sección no válida: {$seccion}");
        }

        return $this->gastos->paginar($residencialId, $filtros, self::ESTADO_DE[$seccion], self::POR_PAGINA)
            ->through(fn (array $fila): array => $this->presentar($fila));
    }

    /**
     * Reporte completo con los filtros, el mismo que muestra la pantalla
     *
     * @param  FiltrosGastos  $filtros
     * @param  bool  $conDetalle  el PDF solo lleva el resumen, así que no carga los gastos
     */
    public function generar(int $residencialId, array $filtros, bool $conDetalle = true): ReporteGastos
    {
        $categorias = $this->categorias($residencialId);
        $nombre = null;

        foreach ($categorias as $categoria) {
            if ($categoria['id'] === $filtros['categoria_id']) {
                $nombre = $categoria['nombre'];
            }
        }

        $detalle = [];

        if ($conDetalle) {
            $filas = array_map(
                fn (array $fila): array => $this->presentar($fila),
                $this->gastos->todos($residencialId, $filtros, ExportacionReportesService::MAXIMO_REGISTROS),
            );

            $detalle = [
                ...array_filter($filas, fn (array $fila): bool => $fila['estado'] === Egreso::VIGENTE),
                ...array_filter($filas, fn (array $fila): bool => $fila['estado'] === Egreso::ANULADO),
            ];
        }

        $datos = $this->resumen($residencialId, $filtros, $categorias);

        return new ReporteGastos(
            filtros: [...$filtros, 'categoria' => $nombre],
            resumen: $datos['resumen'],
            totales: $datos['totales'],
            detalle: $detalle,
        );
    }

    /**
     * Elige el exportador del formato pedido
     */
    public function exportador(string $formato): ExportadorGastos
    {
        return match ($formato) {
            'pdf' => $this->pdf,
            'excel' => $this->excel,
            default => throw new InvalidArgumentException("Formato no disponible: {$formato}"),
        };
    }

    /**
     * Archivo con el resumen, y en Excel también el detalle, con los filtros de la pantalla
     *
     * El límite cuenta los gastos individuales, vigentes y anulados, antes de cargarlos.
     *
     * @param  FiltrosGastos  $filtros
     * @return array{contenido: string, tipo: string, nombre: string}
     *
     * @throws ValidationException si hay más gastos de los que caben en el archivo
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
            $this->gastos->contar($residencialId, $filtros),
            fn (): string => $exportador->exportar($this->generar($residencialId, $filtros, $formato === 'excel'), $this->exportacion->encabezado($usuario)),
        );

        return [
            'contenido' => $contenido,
            'tipo' => $exportador->tipoContenido(),
            'nombre' => "gastos-{$filtros['desde']}_{$filtros['hasta']}.".$exportador->extension(),
        ];
    }

    /**
     * Una sección del resumen con el subtotal de cada categoría y su total
     *
     * @param  list<array{categoria: string, grupos: list<GrupoGastos>}>  $categorias
     * @param  bool  $porProveedor  la sección sin proveedor solo lleva el subtotal de la categoría
     * @return Seccion
     */
    private function seccion(array $categorias, bool $porProveedor): array
    {
        $filas = [];
        $gastos = 0;
        $centavos = 0;

        foreach ($categorias as $categoria) {
            // El grupo sin proveedor va al final de su categoría
            usort($categoria['grupos'], fn (array $a, array $b): int => ($a['proveedor'] === null) <=> ($b['proveedor'] === null));

            $subtotalGastos = array_sum(array_column($categoria['grupos'], 'gastos'));
            $subtotalCentavos = array_sum(array_column($categoria['grupos'], 'centavos'));

            $filas[] = [
                'categoria' => $categoria['categoria'],
                'gastos' => $subtotalGastos,
                'monto' => AplicacionPagoService::monto($subtotalCentavos),
                'proveedores' => $porProveedor
                    ? array_map(fn (array $grupo): array => [
                        'proveedor' => $grupo['proveedor'],
                        'gastos' => $grupo['gastos'],
                        'monto' => AplicacionPagoService::monto($grupo['centavos']),
                    ], $categoria['grupos'])
                    : [],
            ];

            $gastos += $subtotalGastos;
            $centavos += $subtotalCentavos;
        }

        return ['categorias' => $filas, 'gastos' => $gastos, 'monto' => AplicacionPagoService::monto($centavos)];
    }

    /**
     * Fila con los textos en español, el monto con dos decimales y sin proveedor si solo tiene espacios
     *
     * @param  FilaGasto  $fila
     * @return Fila
     */
    private function presentar(array $fila): array
    {
        return [
            'id' => $fila['id'],
            'fecha' => $fila['fecha'],
            'categoria' => $fila['categoria'],
            'proveedor' => self::sinProveedor($fila['proveedor']) ? null : $fila['proveedor'],
            'concepto' => $fila['concepto'],
            'numero_comprobante' => $fila['numero_comprobante'],
            'forma_pago' => $fila['forma_pago'],
            'forma_pago_texto' => ReporteGastos::formaPago($fila['forma_pago']),
            'monto' => AplicacionPagoService::monto(AplicacionPagoService::centavos($fila['monto'])),
            'estado' => $fila['estado'],
            'estado_texto' => ReporteGastos::estado($fila['estado']),
            'factura' => $fila['factura'],
            'registrado_por' => $fila['registrado_por'],
            'motivo_anulacion' => $fila['motivo_anulacion'],
        ];
    }
}
