# Kanban API · módulos 1 a 5

Backend del tablero Kanban compartido construido con Laravel 13, PHP 8.4, PostgreSQL 17, Laravel Reverb y autenticación JWT (`tymon/jwt-auth`). Las reglas de negocio residen en `TareaService` y `AuthService`, con excepciones de dominio tipificadas, transacciones ACID con auditoría en `movimientos`, logs dedicados en `storage/logs/tablero.log` y difusión por canal privado WebSocket.

## Qué funciona

- Registro, inicio de sesión, consulta de perfil (`/api/me`), renovación de token (`/api/refresh`) y cierre de sesión con lista negra (`/api/logout`) mediante JWT; todas las rutas de datos y `/api/broadcasting/auth` exigen `Authorization: Bearer <token>`.
- Tablero compartido con cinco columnas (`creado`, `por_hacer`, `en_progreso`, `suspendido`, `hecho`) y filtro de tarjetas propias (`/api/mis-tareas`).
- Crear tarjetas con título (1–100 caracteres), clase de servicio (`estandar`, `urgente`, `fecha_fija`) y fecha límite obligatoria en `fecha_fija`; editar título con control optimista de versión (`409`); eliminar en `creado` o `por_hacer`.
- Flujo completo de transiciones: `creado → por_hacer` (`comprometida_en`), `por_hacer → en_progreso` (límite WIP con `pg_advisory_xact_lock(42001)` y excepción `urgente`), `en_progreso → suspendido` (motivo obligatorio 1–255 caracteres), `suspendido → en_progreso` (limpia motivo) y `en_progreso → hecho` (`finalizada_en` y cálculo de `leadTimeMinutos`).
- Historial ACID de movimientos en la tabla `movimientos`, consultable por tarjeta en `GET /api/tareas/{tarea}/movimientos`.
- Tiempo real con `TareaCreada`, `TareaActualizada`, `TareaMovida` y `TareaEliminada` sobre `private-tablero`.
- Archivado automático con `php artisan tareas:archivar` programado cada 10 segundos en el contenedor `scheduler`.
- Comando `php artisan tareas:mover {tarea} {estado} {usuario} {motivo?}` reutilizando `TareaService`.

## Abrir lo que ya está instalado

Con Docker Desktop iniciado, abre PowerShell en esta carpeta (`pry-kanban-board/kanban-board-api`):

```powershell
docker compose up -d
```

Levanta los 4 servicios (`db`, `app`, `reverb` y `scheduler`). Abre **http://localhost:8000** e inicia sesión con las cuentas de demostración o crea una cuenta nueva; abre otra ventana en incógnito para comprobar el tiempo real.

## Preparar otra copia

Solo en una copia nueva sin `.env`:

```powershell
Copy-Item .env.example .env
docker compose build
docker compose run --rm app composer install --no-interaction
docker compose run --rm app php artisan key:generate --no-interaction
docker compose run --rm app php artisan jwt:secret --no-interaction
docker compose run --rm app php artisan migrate --force --no-interaction
docker compose run --rm app php artisan db:seed --force --no-interaction
docker compose up -d
```

Si ya tenías el proyecto de antes, actualízalo así, una sola vez:

```powershell
docker compose up -d
docker compose exec app composer install --no-interaction
docker compose exec app php artisan jwt:secret --no-interaction
docker compose exec app php artisan migrate --force --no-interaction
docker compose exec app php artisan db:seed --force --no-interaction
```

Cada copia tiene su propio `JWT_SECRET` en `.env`; Git no lo comparte. Las cuentas de demostración son `ana@kanban.test` y `luis@kanban.test`, ambas con la contraseña `secreto123`. `TareaSeeder` agrega tarjetas iniciales de ejemplo si aún no existen.

No necesitas PHP, Composer ni Node instalados en Windows. Echo y Pusher se cargan desde CDN en el navegador.

## Comandos habituales

```powershell
docker compose ps
docker compose logs --tail 30 app reverb scheduler
docker compose exec app php artisan route:list --except-vendor
docker compose exec app php artisan migrate:status
docker compose exec app php artisan schedule:list
docker compose down
```

`down` detiene y retira los contenedores conservando el volumen `postgres_data`. Evita `-v` si quieres conservar los datos.

Mover una tarjeta desde consola (sustituye `1` por el id de tarea y `2` por el id de usuario; el cuarto argumento `motivo` es obligatorio al suspender):

```powershell
docker compose exec app php artisan tareas:mover 1 por_hacer 2
docker compose exec app php artisan tareas:mover 1 suspendido 2 "Bloqueado por dependencia externa"
docker compose exec app php artisan tareas:archivar
```

Consultar usuarios, tareas e historial en PostgreSQL:

```powershell
docker compose exec db psql -U kanban -d kanban -c "SELECT id, name, email FROM users ORDER BY id;"
docker compose exec db psql -U kanban -d kanban -c "SELECT id, titulo, estado, clase_servicio, version, archivada FROM tareas ORDER BY id;"
docker compose exec db psql -U kanban -d kanban -c "SELECT id, tarea_id, user_id, estado_anterior, estado_nuevo, created_at FROM movimientos ORDER BY id DESC LIMIT 10;"
```

Ver logs dedicados del tablero:

```powershell
docker compose exec app tail -n 30 storage/logs/tablero.log
```

## Pruebas

Las pruebas usan **kanban_testing**, una base distinta de la aplicación. Créala una sola vez:

```powershell
docker compose exec db psql -U kanban -d postgres -c "CREATE DATABASE kanban_testing;"
docker compose exec app composer test -- --compact tests/Feature/TableroTest.php
```

Resultado verificado (15/12/2026): **41 pruebas aprobadas, 316 comprobaciones**. Esto cubre los módulos 1 a 5 en entorno automatizado; siguen pendientes las mediciones formales de carga y compatibilidad indicadas en la guía de implementación.

## Archivos para estudiar

| Archivo | Para qué sirve |
|---|---|
| `app/Services/TareaService.php` | Reglas Kanban, WIP con `pg_advisory_xact_lock`, ACID, historial, archivado, logs y eventos |
| `app/Services/AuthService.php` | Registro, login, renovación (`refresh`) y logout con JWT + logs |
| `app/Exceptions/ReglaTableroException.php` y 11 subclases | Excepciones de dominio con código HTTP propio (`401`, `404`, `409`, `422`) |
| `app/Http/Controllers/*` | Controladores delgados (`AuthController`, `TareaController`, `TableroController`) |
| `app/Models/Tarea.php`, `Movimiento.php`, `User.php` | Relaciones, `JWTSubject` y contrato `datosTablero()` |
| `app/Events/*` | `TareaCreada`, `TareaActualizada`, `TareaMovida` y `TareaEliminada` |
| `config/logging.php`, `config/kanban.php` | Canal de log `tablero` (`storage/logs/tablero.log`) y parámetros WIP/archivado |
| `routes/api.php`, `routes/channels.php` | 13 endpoints JWT y autorización del canal privado `tablero` |
| `routes/web.php` | 4 vistas Blade sin datos privados |
| `routes/console.php` | Comandos `tareas:mover`, `tareas:archivar` y programación `everyTenSeconds()` |
| `database/seeders/UserSeeder.php`, `TareaSeeder.php` | Cuentas y tarjetas de demostración idempotentes |
| `../kanban-board-app/resources/views/*` | Páginas Blade y modales |
| `../kanban-board-app/public/js/*` | `sesion.js`, `acceso.js`, `conexion.js`, `notificaciones.js`, `tablero.js` |
| `../kanban-board-app/public/css/*` | `kanban.css` y `notificaciones.css` |
| `tests/Feature/TableroTest.php` | Suite completa de 41 pruebas de integración |

Docker monta las vistas de `../kanban-board-app/resources` en `/var/www/html/resources` y sus recursos estáticos en `/var/www/html/public`.

La explicación completa, contratos y trazabilidad están en [la guía de implementación](../docs/04-desarrollo/02_implementacion_kanban.md), [la teoría y arquitectura](../docs/03-arquitectura/01_teoria_kanban.md) y los documentos de negocio ([Requisitos](../docs/02-negocio/RequisitosTableroKanban_CuzcoMorilloRaura.docx) y [SRS IEEE 830](../docs/02-negocio/SRS_IEEE830_TableroKanban_CuzcoMorilloRaura.docx)).
