<?php

namespace Patronato\Presentacion\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Filtros de la bitácora de auditoría, para la pantalla y sus archivos
 */
class FiltrarAuditoriaRequest extends FormRequest
{
    /**
     * Reglas de validación de los filtros
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date'],
            'user_id' => ['nullable', 'string'],
            'modulo' => ['nullable', 'string', 'max:40'],
            'accion' => ['nullable', 'string', 'max:40'],
        ];
    }

    /**
     * Filtros listos para el servicio; "todos" o vacío no filtra
     *
     * @return array{desde: string|null, hasta: string|null, user_id: string|null, modulo: string|null, accion: string|null}
     */
    public function filtros(): array
    {
        /** @var array{desde?: string|null, hasta?: string|null, user_id?: string|null, modulo?: string|null, accion?: string|null} $validados */
        $validados = $this->validated();

        $aplicar = fn (?string $valor): ?string => $valor === 'todos' || $valor === '' ? null : $valor;

        return [
            'desde' => $validados['desde'] ?? null,
            'hasta' => $validados['hasta'] ?? null,
            'user_id' => $aplicar($validados['user_id'] ?? null),
            'modulo' => $aplicar($validados['modulo'] ?? null),
            'accion' => $aplicar($validados['accion'] ?? null),
        ];
    }
}
