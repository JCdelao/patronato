<?php

namespace Patronato\Presentacion\Requests;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Patronato\Negocio\Services\ReporteGastosService;
use Patronato\Persistencia\Models\CategoriaFinanciera;

/**
 * Filtros del reporte de gastos, para la pantalla y sus archivos
 *
 * El proveedor llega como la clave base64url de su texto exacto: así ningún middleware
 * le recorta los espacios. La forma de pago no es un filtro y se ignora si llega.
 */
class FiltrarGastosRequest extends FormRequest
{
    /**
     * Reglas de validación de los filtros
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(ReporteGastosService $reportes): array
    {
        $residencialId = (int) $this->user()->residencial_id;

        return [
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            // Las categorías inactivas también se pueden consultar
            'categoria' => ['nullable', 'integer', Rule::exists('categorias_financieras', 'id')
                ->where('residencial_id', $residencialId)
                ->where('tipo', CategoriaFinanciera::EGRESO)],
            'proveedor' => ['bail', 'nullable', 'string', function (string $atributo, mixed $valor, Closure $falla) use ($reportes, $residencialId): void {
                $proveedor = ReporteGastosService::proveedorDeClave((string) $valor);

                if ($proveedor === null || ! $reportes->existeProveedor($residencialId, $proveedor)) {
                    $falla('Elige un proveedor de la lista.');

                    return;
                }

                if ($this->boolean('sin_proveedor')) {
                    $falla('Elige un proveedor o «Sin proveedor», no los dos.');
                }
            }],
            'sin_proveedor' => ['nullable', 'boolean'],
            'seccion' => ['nullable', Rule::in(ReporteGastosService::SECCIONES)],
        ];
    }

    /**
     * Mensajes de validación
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'desde.date_format' => 'La fecha inicial no es válida.',
            'hasta.date_format' => 'La fecha final no es válida.',
            'hasta.after_or_equal' => 'La fecha final no puede ser anterior a la inicial.',
            'categoria.integer' => 'Elige una categoría de la lista.',
            'categoria.exists' => 'Elige una categoría de la lista.',
            'proveedor.string' => 'Elige un proveedor de la lista.',
            'sin_proveedor.boolean' => 'El filtro «Sin proveedor» no es válido.',
            'seccion.in' => 'Elige una sección de la lista.',
        ];
    }

    /**
     * Filtros listos para el servicio; las fechas vacías toman las predeterminadas
     *
     * @param  array{desde: string, hasta: string}  $predeterminadas
     * @return array{desde: string, hasta: string, categoria_id: int|null, proveedor: string|null, sin_proveedor: bool}
     */
    public function filtros(array $predeterminadas): array
    {
        return [
            'desde' => $this->filled('desde') ? $this->string('desde')->toString() : $predeterminadas['desde'],
            'hasta' => $this->filled('hasta') ? $this->string('hasta')->toString() : $predeterminadas['hasta'],
            'categoria_id' => $this->filled('categoria') ? $this->integer('categoria') : null,
            'proveedor' => $this->filled('proveedor') ? ReporteGastosService::proveedorDeClave($this->string('proveedor')->toString()) : null,
            'sin_proveedor' => $this->boolean('sin_proveedor'),
        ];
    }

    /**
     * Pestaña que muestra la pantalla
     */
    public function seccion(): string
    {
        return $this->filled('seccion') ? $this->string('seccion')->toString() : ReporteGastosService::VIGENTES;
    }
}
