<?php

namespace Patronato\Presentacion\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Patronato\Negocio\Reportes\ReporteInventario;
use Patronato\Negocio\Services\ReporteInventarioService;
use Patronato\Persistencia\Models\User;

/**
 * Filtros del inventario de stickers y carnets, para la pantalla y sus archivos
 *
 * No exige reportes.ver: basta con ver los vehículos o los carnets, y cada sección pide su permiso.
 */
class FiltrarInventarioRequest extends FormRequest
{
    public function authorize(ReporteInventarioService $reportes): bool
    {
        $usuario = $this->user();

        if (! $usuario instanceof User || $reportes->secciones($usuario) === []) {
            return false;
        }

        // Pedir una sección sin permiso se rechaza en lugar de consultarla
        return ! $this->filled('seccion')
            || ! in_array($this->input('seccion'), array_keys(ReporteInventario::SECCIONES), true)
            || in_array($this->input('seccion'), $reportes->secciones($usuario), true);
    }

    /**
     * Reglas de validación de los filtros
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'estado' => ['nullable', Rule::in(array_keys(ReporteInventario::ESTADOS))],
            // La vivienda debe ser del residencial de quien consulta
            'vivienda' => ['nullable', 'integer', Rule::exists('viviendas', 'id')->where('residencial_id', $this->user()->residencial_id)],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('desde'), 'after_or_equal:desde')],
            'seccion' => ['nullable', Rule::in(array_keys(ReporteInventario::SECCIONES))],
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
            'estado.in' => 'Elige un estado de la lista.',
            'vivienda.integer' => 'Elige una vivienda del residencial.',
            'vivienda.exists' => 'Elige una vivienda del residencial.',
            'desde.date_format' => 'La fecha inicial no es válida.',
            'hasta.date_format' => 'La fecha final no es válida.',
            'hasta.after_or_equal' => 'La fecha final no puede ser anterior a la inicial.',
            'seccion.in' => 'Elige una sección de la lista.',
        ];
    }

    /**
     * Filtros listos para el servicio; sin fechas, el inventario es completo
     *
     * @return array{estado: string|null, vivienda_id: int|null, desde: string|null, hasta: string|null}
     */
    public function filtros(): array
    {
        return [
            'estado' => $this->filled('estado') ? $this->string('estado')->toString() : null,
            'vivienda_id' => $this->filled('vivienda') ? $this->integer('vivienda') : null,
            'desde' => $this->filled('desde') ? $this->string('desde')->toString() : null,
            'hasta' => $this->filled('hasta') ? $this->string('hasta')->toString() : null,
        ];
    }

    /**
     * Pestaña pedida, o la primera que el usuario puede ver
     *
     * @param  list<string>  $permitidas
     */
    public function seccion(array $permitidas): string
    {
        return $this->filled('seccion') ? $this->string('seccion')->toString() : $permitidas[0];
    }
}
