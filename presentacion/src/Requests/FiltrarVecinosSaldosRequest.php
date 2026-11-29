<?php

namespace Patronato\Presentacion\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Patronato\Negocio\Reportes\ReporteVecinosSaldos;
use Patronato\Negocio\Services\ReporteVecinosSaldosService;

/**
 * Filtros del reporte de vecinos y saldos, para la pantalla y sus archivos
 *
 * Los permisos reportes.ver y padron.ver los exige la ruta.
 */
class FiltrarVecinosSaldosRequest extends FormRequest
{
    /**
     * Reglas de validación de los filtros
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'situacion' => ['nullable', Rule::in(array_keys(ReporteVecinosSaldos::SITUACIONES))],
            'activa' => ['nullable', 'boolean'],
            // Los tipos inactivos también se pueden consultar, pero solo los del residencial
            'tipo_vivienda' => ['nullable', 'integer', Rule::exists('tipos_vivienda', 'id')->where('residencial_id', $this->user()->residencial_id)],
            'ocupacion' => ['nullable', Rule::in(array_keys(ReporteVecinosSaldos::OCUPACIONES))],
            'buscar' => ['nullable', 'string', 'max:'.ReporteVecinosSaldosService::MAXIMO_BUSQUEDA],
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
            'situacion.in' => 'Elige una situación de la lista.',
            'activa.boolean' => 'Elige viviendas activas, inactivas o todas.',
            'tipo_vivienda.integer' => 'Elige un tipo de vivienda de la lista.',
            'tipo_vivienda.exists' => 'Elige un tipo de vivienda de la lista.',
            'ocupacion.in' => 'Elige una ocupación de la lista.',
            'buscar.string' => 'La búsqueda no es válida.',
            'buscar.max' => 'La búsqueda admite hasta '.ReporteVecinosSaldosService::MAXIMO_BUSQUEDA.' caracteres.',
        ];
    }

    /**
     * Filtros listos para el servicio; sin filtros se ve el padrón completo
     *
     * @return array{situacion: string|null, activa: bool|null, tipo_vivienda_id: int|null, ocupacion: string|null, buscar: string|null}
     */
    public function filtros(): array
    {
        return [
            'situacion' => $this->filled('situacion') ? $this->string('situacion')->toString() : null,
            'activa' => $this->filled('activa') ? $this->boolean('activa') : null,
            'tipo_vivienda_id' => $this->filled('tipo_vivienda') ? $this->integer('tipo_vivienda') : null,
            'ocupacion' => $this->filled('ocupacion') ? $this->string('ocupacion')->toString() : null,
            'buscar' => $this->filled('buscar') ? $this->string('buscar')->toString() : null,
        ];
    }
}
