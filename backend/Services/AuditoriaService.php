<?php

namespace Patronato\Backend\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Patronato\Persistencia\Models\Auditoria;
use Patronato\Persistencia\Models\User;
use Patronato\Persistencia\Repositorios\AuditoriaRepositorio;

class AuditoriaService
{
    /**
     * Zona horaria de los filtros de fecha
     */
    private const ZONA_LOCAL = 'America/Tegucigalpa';

    public function __construct(private AuditoriaRepositorio $registros) {}

    /**
     * Agrega un registro a la bitácora de auditoría
     *
     * @param  array{residencial_id?: int|null, valor_anterior?: array<string, mixed>, valor_nuevo?: array<string, mixed>, motivo?: string}  $datos
     */
    public function registrar(User $usuario, string $modulo, string $accion, Model $modelo, array $datos = []): void
    {
        $this->registros->registrar($usuario, $modulo, $accion, $modelo, $datos);
    }

    /**
     * Agrega un registro hecho por el sistema, como una tarea programada, sin usuario
     *
     * @param  array{valor_anterior?: array<string, mixed>, valor_nuevo?: array<string, mixed>, motivo?: string}  $datos
     */
    public function registrarSistema(int $residencialId, string $modulo, string $accion, Model $modelo, array $datos = []): void
    {
        $this->registros->registrarSistema($residencialId, $modulo, $accion, $modelo, $datos);
    }

    /**
     * Audita un intento de abrir un registro de otro residencial
     */
    public function registrarAccesoDenegado(User $usuario, Model $modelo): void
    {
        $this->registrar($usuario, 'seguridad', 'acceso_denegado', $modelo, [
            'motivo' => 'Intento de acceder a un registro de otro residencial',
        ]);
    }

    /**
     * Devuelve el registro más reciente de una acción para cada entidad
     *
     * @param  array<int, int>  $ids
     * @return array<int, Auditoria>
     */
    public function ultimosPorEntidad(string $entidad, array $ids, string $accion): array
    {
        return $this->registros->ultimosPorEntidad($entidad, $ids, $accion);
    }

    /**
     * Bitácora del residencial filtrada; las fechas son días completos de la hora local
     *
     * @param  array{desde: string|null, hasta: string|null, user_id: string|null, modulo: string|null, accion: string|null}  $filtros
     * @return LengthAwarePaginator<int, Auditoria>
     */
    public function buscar(int $residencialId, array $filtros): LengthAwarePaginator
    {
        return $this->registros->paginar($residencialId, $this->consulta($filtros), 25);
    }

    /**
     * Cantidad de registros con los mismos filtros de la pantalla, sin cargarlos
     *
     * @param  array{desde: string|null, hasta: string|null, user_id: string|null, modulo: string|null, accion: string|null}  $filtros
     */
    public function contar(int $residencialId, array $filtros): int
    {
        return $this->registros->contar($residencialId, $this->consulta($filtros));
    }

    /**
     * Registros con los mismos filtros y orden de la pantalla, hasta el límite indicado
     *
     * @param  array{desde: string|null, hasta: string|null, user_id: string|null, modulo: string|null, accion: string|null}  $filtros
     * @return Collection<int, Auditoria>
     */
    public function todos(int $residencialId, array $filtros, int $limite): Collection
    {
        return $this->registros->todos($residencialId, $this->consulta($filtros), $limite);
    }

    /**
     * Módulos que aparecen en la bitácora del residencial
     *
     * @return list<string>
     */
    public function modulos(int $residencialId): array
    {
        return $this->registros->valoresDe($residencialId, 'modulo');
    }

    /**
     * Acciones que aparecen en la bitácora del residencial
     *
     * @return list<string>
     */
    public function acciones(int $residencialId): array
    {
        return $this->registros->valoresDe($residencialId, 'accion');
    }

    /**
     * Filtros para la consulta: las fechas son días completos de Honduras en UTC
     *
     * @param  array{desde: string|null, hasta: string|null, user_id: string|null, modulo: string|null, accion: string|null}  $filtros
     * @return array{desde: CarbonImmutable|null, hasta: CarbonImmutable|null, user_id: int|null, modulo: string|null, accion: string|null}
     */
    private function consulta(array $filtros): array
    {
        return [
            'desde' => $filtros['desde'] === null ? null : CarbonImmutable::parse($filtros['desde'], self::ZONA_LOCAL)->startOfDay()->utc(),
            'hasta' => $filtros['hasta'] === null ? null : CarbonImmutable::parse($filtros['hasta'], self::ZONA_LOCAL)->endOfDay()->utc(),
            'user_id' => $filtros['user_id'] === null ? null : (int) $filtros['user_id'],
            'modulo' => $filtros['modulo'],
            'accion' => $filtros['accion'],
        ];
    }
}
