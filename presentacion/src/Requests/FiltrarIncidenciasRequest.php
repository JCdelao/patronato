<?php

namespace Patronato\Presentacion\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filtros de las incidencias, para la pantalla y sus archivos
 *
 * El tipo y el guardia deben ser del residencial de quien consulta. Sin fechas no hay rango.
 */
class FiltrarIncidenciasRequest extends FormRequest
{
    /**
     * Reglas de validación de los filtros
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $residencialId = $this->user()->residencial_id;

        return [
            'tipo' => ['nullable', 'integer', Rule::exists('tipos_incidencia', 'id')->where('residencial_id', $residencialId)],
            'guardia' => ['nullable', 'integer', Rule::exists('guardias', 'id')->where('residencial_id', $residencialId)],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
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
            'tipo.integer' => 'Elige un tipo de incidencia del residencial.',
            'tipo.exists' => 'Elige un tipo de incidencia del residencial.',
            'guardia.integer' => 'Elige un guardia del residencial.',
            'guardia.exists' => 'Elige un guardia del residencial.',
            'desde.date_format' => 'La fecha inicial no es válida.',
            'hasta.date_format' => 'La fecha final no es válida.',
            'hasta.after_or_equal' => 'La fecha final no puede ser anterior a la inicial.',
        ];
    }

    /**
     * Filtros listos para el servicio
     *
     * @return array{tipo_id: int|null, urgentes: bool, desde: string|null, hasta: string|null, guardia_id: int|null}
     */
    public function filtros(): array
    {
        return [
            'tipo_id' => $this->integer('tipo') ?: null,
            'urgentes' => $this->boolean('urgentes'),
            'desde' => $this->filled('desde') ? $this->string('desde')->toString() : null,
            'hasta' => $this->filled('hasta') ? $this->string('hasta')->toString() : null,
            'guardia_id' => $this->integer('guardia') ?: null,
        ];
    }
}
