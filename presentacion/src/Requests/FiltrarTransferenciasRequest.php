<?php

namespace Patronato\Presentacion\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Patronato\Negocio\Reportes\TransferenciasTextos;
use Patronato\Negocio\Services\PermisoService;
use Patronato\Negocio\Services\ReporteTransferenciasService;
use Patronato\Persistencia\Models\User;

/**
 * Filtros del reporte de transferencias, para la pantalla y sus archivos
 *
 * Además de reportes.ver de la ruta, exige verificar transferencias o ver los cobros.
 */
class FiltrarTransferenciasRequest extends FormRequest
{
    public function authorize(PermisoService $permisos): bool
    {
        $usuario = $this->user();

        return $usuario instanceof User
            && ($permisos->puede($usuario, 'transferencias', 'verificar') || $permisos->puede($usuario, 'cobros', 'ver'));
    }

    /**
     * Reglas de validación de los filtros
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'estado' => ['nullable', Rule::in(ReporteTransferenciasService::ESTADOS)],
            'origen' => ['nullable', Rule::in(array_keys(TransferenciasTextos::ORIGENES))],
            // La vivienda debe ser del residencial de quien consulta
            'vivienda' => ['nullable', 'integer', Rule::exists('viviendas', 'id')->where('residencial_id', $this->user()->residencial_id)],
            'seccion' => ['nullable', Rule::in(ReporteTransferenciasService::SECCIONES)],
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
            'estado.in' => 'Elige un estado de la lista.',
            'origen.in' => 'Elige un origen de la lista.',
            'vivienda.integer' => 'Elige una vivienda del residencial.',
            'vivienda.exists' => 'Elige una vivienda del residencial.',
            'seccion.in' => 'Elige una sección de la lista.',
        ];
    }

    /**
     * Filtros listos para el servicio; las fechas vacías toman las predeterminadas
     *
     * @param  array{desde: string, hasta: string}  $predeterminadas
     * @return array{desde: string, hasta: string, estado: string|null, origen: string|null, vivienda_id: int|null}
     */
    public function filtros(array $predeterminadas): array
    {
        return [
            'desde' => $this->filled('desde') ? $this->string('desde')->toString() : $predeterminadas['desde'],
            'hasta' => $this->filled('hasta') ? $this->string('hasta')->toString() : $predeterminadas['hasta'],
            'estado' => $this->filled('estado') ? $this->string('estado')->toString() : null,
            'origen' => $this->filled('origen') ? $this->string('origen')->toString() : null,
            'vivienda_id' => $this->filled('vivienda') ? $this->integer('vivienda') : null,
        ];
    }

    /**
     * Sección que muestra la pantalla
     */
    public function seccion(): string
    {
        return $this->filled('seccion') ? $this->string('seccion')->toString() : ReporteTransferenciasService::VIGENTES;
    }
}
