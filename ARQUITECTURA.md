# Arquitectura por capas

El sistema se organiza en cuatro capas, cada una en su carpeta. Cada capa solo usa la que está debajo de ella.

| Capa          | Carpeta          | Qué hace                                                                                      |
| ------------- | ---------------- | --------------------------------------------------------------------------------------------- |
| Frontend      | `frontend/`      | Muestra las pantallas, recibe las solicitudes, valida los datos y llama al backend           |
| Backend       | `backend/`       | Aplica las reglas del patronato: permisos, cobros, cuotas, auditoría                          |
| Persistencia  | `persistencia/`  | Lee y guarda los datos: modelos y repositorios                                                |
| Base de datos | `base-de-datos/` | Migraciones, seeders, fábricas y scripts de PostgreSQL 18                                     |

`frontend/` es la aplicación Laravel: ahí están `composer.json`, `package.json`, `artisan`,
las rutas, la configuración y las pruebas. Las otras tres carpetas se cargan desde ella.

El espacio de nombres sigue la carpeta: `backend/Services/CobroService.php` es
`Patronato\Backend\Services\CobroService`, y `frontend/src/Controllers/CobroController.php` es
`Patronato\Frontend\Controllers\CobroController`.

## Carpetas

**frontend/**

- `resources/js/`: pantallas de React (`pages/`) y sus componentes.
- `src/Controllers/`: un controlador por pantalla o recurso.
- `src/Requests/`: validación de los formularios.
- `src/Middleware/` y `src/Respuestas/`: filtros de las solicitudes y respuestas del inicio de sesión.
- `routes/`, `config/`, `bootstrap/`, `public/`: rutas y configuración de Laravel.
- `app/Providers/`: conecta las capas con Laravel y Fortify.
- `tests/`: las pruebas de todo el sistema.

**backend/**

- `Services/`: las reglas de cada funcionalidad.
- `Permisos/`: las estrategias para calcular los permisos de un usuario.
- `Contratos/`: acuerdos entre servicios que todavía no están completos.
- `Acciones/` y `Reglas/`: acciones de Fortify y reglas de contraseña y perfil.
- `Notificaciones/`: correos que envía el sistema.
- `Adaptadores/`: envuelven librerías externas, como la de PDF, detrás de una interfaz de `Contratos/`.
- `Reportes/`: arman los reportes con sus filtros y los exportan a cada formato (PDF, Excel).
- `Eventos/` y `Oyentes/`: avisos entre módulos, como `PagoConfirmado`, y quienes reaccionan a ellos. Se registran en `AppServiceProvider`.

**persistencia/**

- `Models/`: los modelos de Eloquent, con sus relaciones y el aislamiento por residencial.
- `Repositorios/`: todas las consultas a la base de datos.
- `Excepciones/`: errores de integridad que lanzan los modelos, como editar un cobro de una caja cerrada.
- `Transaccion.php`: agrupa operaciones que se guardan todas o ninguna.

**base-de-datos/**

- `migrations/`: tablas, vistas, restricciones e índices.
- `seeders/` y `factories/`: datos iniciales y datos de prueba.
- `scripts/`: SQL para crear el usuario y la base en una máquina nueva.

`scripts/azure/` tiene el arranque del servidor en Azure; no es una capa.

## Reglas

- Frontend llama a los servicios de Backend. No usa repositorios ni consulta modelos.
- Backend llama a los repositorios. No escribe consultas ni usa `DB`, `Cache` o `Process`.
- Persistencia no conoce a Backend ni a Frontend.
- Los modelos se pueden pasar entre capas para leer sus datos, pero solo un repositorio los guarda o los borra.
- Las validaciones `Rule::unique` y `Rule::exists` de los formularios son de Laravel y se pueden usar en Frontend.
- Toda consulta se filtra por `residencial_id`.

`frontend/tests/Unit/ArquitecturaTest.php` revisa estas reglas en cada ejecución del CI.
