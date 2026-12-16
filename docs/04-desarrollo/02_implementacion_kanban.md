# Tablero Kanban: implementación completa (módulos 1 a 5)

Implementación realizada en `Proyecto/pry-kanban-board`, con backend en `kanban-board-api` y frontend en `kanban-board-app`, verificada el **15 de diciembre de 2026**. Esta guía describe el código actual tomando como base [RequisitosTableroKanban_CuzcoMorilloRaura.docx](../02-negocio/RequisitosTableroKanban_CuzcoMorilloRaura.docx) (Rev. 02), [SRS_IEEE830_TableroKanban_CuzcoMorilloRaura.docx](../02-negocio/SRS_IEEE830_TableroKanban_CuzcoMorilloRaura.docx) (v2.0) y [01_teoria_kanban.md](../03-arquitectura/01_teoria_kanban.md).

**Alcance confirmado:** módulos 1 a 5 implementados y verificados en entorno Docker de cuatro contenedores, más edición optimista de título, historial ACID de movimientos, renovación de JWT y filtro de tarjetas propias.

## 1. Estado de los módulos implementados

| Módulo | Qué está implementado y verificado |
|---|---|
| 1 | Docker (`db`, `app`, `reverb`), autenticación JWT stateless (`tymon/jwt-auth`), canal privado `tablero`, cinco columnas, crear y eliminar tarjetas en vivo |
| 2 | Transición `creado → por_hacer`, `comprometida_en`, autor del movimiento, versión optimista (`409`), bloqueo de fila (`lockForUpdate`), historial ACID (`movimientos`) y comando `tareas:mover` |
| 3 | Entrada a `en_progreso`, clases de servicio (`estandar`, `urgente`, `fecha_fija`), límite WIP configurable (`KANBAN_LIMITE_WIP=3`), bloqueo consultivo `pg_advisory_xact_lock(42001)` y excepción `urgente` |
| 4 | Suspensión `en_progreso → suspendido` con motivo obligatorio (1–255 caracteres), estilos distintivos y reanudación `suspendido → en_progreso` sujeta a WIP con limpieza de motivo |
| 5 | Entrega `en_progreso → hecho`, `finalizada_en`, cálculo de `leadTimeMinutos`, barra de métricas visibles, archivado automático (`tareas:archivar` cada 10 s en contenedor `scheduler`), edición optimista (`TareaActualizada`), `GET /api/mis-tareas` y `POST /api/refresh` |

Además se incorporaron transversalmente los pilares de arquitectura distribuida del curso: servicios SOLID (`AuthService`, `TareaService`), 11 excepciones de dominio tipificadas con código HTTP propio (`401`, `404`, `409`, `422`), transacciones ACID con historial auditable y canal de logs dedicado (`storage/logs/tablero.log`).

## 2. Entorno real utilizado

| Componente | Versión / configuración |
|---|---|
| Laravel | Restricción `^13.17` (`composer.json`) |
| PHP | 8.4 en contenedor Linux |
| Autenticación JWT | `tymon/jwt-auth ^2.3`, guard `auth:api` |
| Tiempo real | `laravel/reverb ^1.12` y Laravel Echo / Pusher JS por CDN |
| Base de datos | PostgreSQL 17 (`postgres:17-alpine`) |
| Interfaz | Blade, CSS editorial mate y JavaScript modular (sin bundler requerido) |
| Contenedores Docker | `db`, `app`, `reverb` y `scheduler` |
| Pruebas | PHPUnit `^12.5.12`, base PostgreSQL separada `kanban_testing` |

Las dependencias exactas quedan fijadas en `kanban-board-api/composer.lock`.

## 3. Instalación y arranque en orden

### 3.1 Abrir una copia ya preparada

Con Docker Desktop iniciado, desde la raíz del repositorio:

```powershell
cd pry-kanban-board/kanban-board-api
docker compose up -d
docker compose ps
```

Abre **http://localhost:8000**. Si no hay token guardado en el navegador, la vista redirige a `/login`. Puedes ingresar con `ana@kanban.test` o `luis@kanban.test` (contraseña `secreto123`) o registrar una cuenta nueva en `/registro`.

### 3.2 Preparar una copia nueva del repositorio

En una copia nueva sin `.env`:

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

En una copia ya existente tras actualizar desde Git:

```powershell
docker compose up -d
docker compose exec app composer install --no-interaction
docker compose exec app php artisan jwt:secret --no-interaction
docker compose exec app php artisan migrate --force --no-interaction
docker compose exec app php artisan db:seed --force --no-interaction
```

En Linux o macOS utiliza `cp .env.example .env` en lugar de `Copy-Item .env.example .env`. No sobrescribas un `.env` ya configurado si quieres mantener el mismo `JWT_SECRET`.

### 3.3 Servicios y puertos

| Servicio | Función | Puerto |
|---|---|---|
| `db` | PostgreSQL 17 (usuarios, tareas, movimientos) | `5432` interno |
| `app` | API REST + vistas Blade (`php artisan serve --host=0.0.0.0 --port=8000 --no-reload`) | `8000` en host |
| `reverb` | Servidor WebSocket (`php artisan reverb:start --host=0.0.0.0 --port=8080`) | `8080` en host |
| `scheduler` | Planificador (`php artisan schedule:work`, ejecuta `tareas:archivar` cada 10 s) | Interno |

`.env` define `PHP_CLI_SERVER_WORKERS=4`, `KANBAN_LIMITE_WIP=3` y `KANBAN_ARCHIVAR_MINUTOS=2`.

Comprobaciones útiles:

```powershell
docker compose exec app php artisan migrate:status
docker compose exec app php artisan route:list --except-vendor
docker compose exec app php artisan schedule:list
docker compose logs --tail 30 app reverb scheduler
```

Para detener sin perder la base:

```powershell
docker compose down
```

## 4. Archivos y responsabilidades

Las rutas de backend son relativas a `kanban-board-api`. Las vistas y recursos visuales viven en `kanban-board-app` y Docker los monta dentro de `app`.

| Capa | Archivos | Responsabilidad |
|---|---|---|
| Controladores | `app/Http/Controllers/AuthController.php`, `TareaController.php`, `TableroController.php` | Validar entrada HTTP, invocar servicios y traducir `ReglaTableroException` con `codigoHttp()` |
| Servicios | `app/Services/AuthService.php`, `app/Services/TareaService.php` | Lógica de negocio, JWT, transacciones ACID, bloqueos, auditoría, logs y difusión de eventos |
| Excepciones | `app/Exceptions/ReglaTableroException.php` + 11 subclases concretas | Rechazos de negocio con código HTTP semántico (`401`, `404`, `409`, `422`) |
| Modelos | `app/Models/Tarea.php`, `Movimiento.php`, `User.php` | Relaciones, cast `hashed`, `JWTSubject` y contrato `Tarea::datosTablero()` |
| Persistencia | `database/migrations/2026_11_22_*` y `2026_12_15_*`, `database/seeders/UserSeeder.php`, `TareaSeeder.php` | Esquema incremental (`tareas`, `movimientos`) y datos de demostración idempotentes |
| Eventos | `app/Events/TareaCreada.php`, `TareaActualizada.php`, `TareaMovida.php`, `TareaEliminada.php` | Broadcast inmediato (`ShouldBroadcastNow`) por el canal privado `tablero` |
| Rutas | `routes/api.php`, `routes/web.php`, `routes/channels.php` | 13 endpoints JWT, 4 páginas Blade sin datos y autorización del canal privado |
| Terminal y cron | `routes/console.php` | Comandos `tareas:mover`, `tareas:archivar` y programación `everyTenSeconds()` |
| Logs y config | `config/logging.php` (canal `tablero`), `config/kanban.php`, `config/auth.php`, `config/reverb.php` | `storage/logs/tablero.log`, límites configurables, guard `api` (JWT) y Reverb |
| Interfaz | `kanban-board-app/resources/views/*`, `public/js/{sesion,acceso,conexion,notificaciones,tablero}.js`, `public/css/{kanban,notificaciones}.css` | Autenticación JWT en cliente, tablero interactivo, drag & drop, modales, métricas y Echo |
| Pruebas | `tests/Feature/TableroTest.php`, `database/factories/TareaFactory.php` | Suite automatizada completa en `kanban_testing` |

### Catálogo de excepciones de dominio (`app/Exceptions/`)

Todas heredan de `ReglaTableroException` (HTTP `422` por defecto):

| Excepción | HTTP | Cuándo se lanza |
|---|---|---|
| `CredencialesInvalidasException` | `401` | Correo o contraseña incorrectos en login |
| `TareaNoEncontradaException` | `404` | Identificador de tarjeta inexistente |
| `VersionDesactualizadaException` | `409` | Versión enviada distinta a la vigente al mover o editar |
| `TituloInvalidoException` | `422` | Título vacío o superior a 100 caracteres |
| `ClaseServicioInvalidaException` | `422` | Clase distinta a `estandar`, `urgente` o `fecha_fija` |
| `FechaLimiteInvalidaException` | `422` | Tarea de `fecha_fija` sin fecha límite o con una fecha pasada |
| `ColumnaInexistenteException` | `422` | Estado destino no reconocido |
| `TransicionNoPermitidaException` | `422` | Movimiento fuera de las 5 transiciones habilitadas |
| `TareaNoEliminableException` | `422` | Intento de eliminar tarjeta en `en_progreso`, `suspendido` o `hecho` |
| `TareaNoEditableException` | `422` | Intento de editar el título de una tarjeta en `hecho` |
| `UsuarioNoEncontradoException` | `422` | Usuario inexistente (por ejemplo, desde Artisan) |
| `LimiteWipAlcanzadoException` | `422` | `en_progreso` alcanzó `KANBAN_LIMITE_WIP` para tarjeta no urgente |
| `MotivoBloqueoRequeridoException` | `422` | Suspensión sin motivo o con más de 255 caracteres |

## 5. Autenticación JWT y tiempo real

- `POST /api/registro` y `POST /api/login` (limitados con `throttle:10,1`) devuelven `access_token`, `token_type: "bearer"`, `expires_in` (en segundos) y `usuario`.
- `kanban-board-app/public/js/sesion.js` guarda el token en `localStorage` (`jwt_token`) y adjunta `Authorization: Bearer <token>` y `X-Socket-ID` en las peticiones a `/api/*`, además de autorizar Echo en `POST /api/broadcasting/auth`.
- `POST /api/refresh` renueva el token e invalida el anterior; `POST /api/logout` agrega el token activo a la lista negra para impedir su reutilización.
- `GET /sala` permite verificar en vivo la conexión WebSocket y la autorización JWT contra `private-tablero`.

## 6. Reglas de negocio, ACID y comandos Artisan

### Flujo de transiciones y atomicidad

Las transiciones habilitadas en `TareaService::TRANSICIONES` son:

- `creado → por_hacer` (registra `comprometida_en`)
- `por_hacer → en_progreso` (verifica límite WIP; `urgente` lo omite)
- `en_progreso → suspendido` (exige `motivo` de 1 a 255 caracteres)
- `suspendido → en_progreso` (verifica límite WIP y limpia `motivo_bloqueo`)
- `en_progreso → hecho` (registra `finalizada_en` y habilita `leadTimeMinutos`)

Cada movimiento se ejecuta dentro de `DB::transaction`: si el destino es `en_progreso` en PostgreSQL toma `pg_advisory_xact_lock(42001)`, bloquea la fila con `lockForUpdate()`, valida versión y reglas, actualiza `tareas` e inserta el registro de auditoría en `movimientos`. Si cualquier paso falla (por ejemplo al descomentar la línea de falla simulada en `TareaService::mover`), la transacción completa se revierte.

### Logs dedicados

`config/logging.php` define el canal `tablero` apuntando a `storage/logs/tablero.log` (nivel `info`). `AuthService` y `TareaService` registran creaciones, ediciones, movimientos, eliminaciones, archivados, rechazos controlados, logins, renovaciones de token y cierres de sesión con contexto estructurado (`tarea_id`, `usuario_id`, `estado_anterior`, `estado_nuevo`, etc.).

### Comandos Artisan

Mover una tarjeta reutilizando `TareaService`:

```powershell
docker compose exec app php artisan tareas:mover 1 por_hacer 2
docker compose exec app php artisan tareas:mover 1 suspendido 2 "Esperando aprobacion de API"
```

Archivar manualmente tarjetas entregadas que superaron `KANBAN_ARCHIVAR_MINUTOS`:

```powershell
docker compose exec app php artisan tareas:archivar
```

Consultar usuarios, tareas e historial en PostgreSQL:

```powershell
docker compose exec db psql -U kanban -d kanban -c "SELECT id, name, email FROM users ORDER BY id;"
docker compose exec db psql -U kanban -d kanban -c "SELECT id, titulo, estado, clase_servicio, version, archivada FROM tareas ORDER BY id;"
docker compose exec db psql -U kanban -d kanban -c "SELECT id, tarea_id, user_id, estado_anterior, estado_nuevo, created_at FROM movimientos ORDER BY id DESC LIMIT 10;"
```

## 7. Contratos HTTP y WebSocket

### Endpoints API (`/api/*`)

Todas las rutas protegidas exigen `Accept: application/json` y `Authorization: Bearer <token>`:

| Método y ruta | Cuerpo / parámetros | Éxito |
|---|---|---|
| `POST /api/registro` | `{"name","email","password","password_confirmation"}` | `201`: `{"access_token","token_type","expires_in","usuario"}` |
| `POST /api/login` | `{"email","password"}` | `200`: `{"access_token","token_type","expires_in","usuario"}` |
| `GET /api/me` | — | `200`: `{"id","name","email"}` |
| `POST /api/refresh` | — | `200`: `{"access_token","token_type","expires_in","usuario"}` |
| `POST /api/logout` | — | `200`: `{"mensaje":"Sesión cerrada correctamente."}` |
| `GET /api/tareas` | — | `200`: `{"tareas":[...]}` |
| `GET /api/tareas/archivadas` | — | `200`: `{"tareas":[...]}` |
| `GET /api/mis-tareas` | — | `200`: `{"usuario":"...","tareas":[...]}` |
| `POST /api/tareas` | `{"titulo","claseServicio?","fechaLimite?"}` | `201`: `{"tarea":{...},"aviso":null}` |
| `PATCH /api/tareas/{id}` | `{"titulo","version"}` | `200`: `{"tarea":{...},"aviso":null}` |
| `PATCH /api/tareas/{id}/mover` | `{"estado","version","motivo?"}` | `200`: `{"tarea":{...},"aviso":null}` |
| `DELETE /api/tareas/{id}` | — | `200`: `{"tareaId":1,"aviso":null}` |
| `GET /api/tareas/{id}/movimientos` | — | `200`: `{"tareaId":1,"titulo":"...","movimientos":[...]}` |
| `POST /api/broadcasting/auth` | `{"socket_id","channel_name"}` | `200`: firma de autorización Echo |

### Contrato único de tarjeta (`Tarea::datosTablero()`)

```json
{
  "id": 1,
  "titulo": "Preparar clase",
  "estado": "hecho",
  "version": 4,
  "claseServicio": "estandar",
  "fechaLimite": null,
  "motivoBloqueo": null,
  "creadorId": 1,
  "creador": "Ana",
  "movidaPor": "Luis",
  "creadaEn": "2026-12-15T18:00:00.000000Z",
  "comprometidaEn": "2026-12-15T18:05:00.000000Z",
  "finalizadaEn": "2026-12-15T18:20:00.000000Z",
  "actualizadaEn": "2026-12-15T18:20:00.000000Z",
  "leadTimeMinutos": 15
}
```

### Eventos WebSocket (canal privado `tablero`)

| Evento | Contenido público |
|---|---|
| `TareaCreada` | `tarea` (contrato `datosTablero()`) |
| `TareaActualizada` | `tarea` (contrato `datosTablero()`) y `editadaPor` |
| `TareaMovida` | `tarea` (contrato `datosTablero()`) |
| `TareaEliminada` | `tareaId` entero y `eliminadaPor` (`null` en archivado) |

Los eventos se emiten con `dontBroadcastToCurrentUser()`: la pestaña emisora actualiza con la respuesta HTTP y el resto de clientes conectados recibe el evento por WebSocket.

### Códigos de respuesta y recuperación

| Situación | Código / comportamiento |
|---|---|
| Credenciales inválidas o token ausente/expirado/revocado | `401`; el cliente limpia sesión y redirige a `/login` |
| Tarjeta inexistente | `404` con `{"error":"..."}` |
| Conflicto de versión optimista al mover o editar | `409` con `{"error":"..."}` |
| Error de validación o regla de negocio (WIP, transición, motivo, clase, borrado) | `422` con `errors` o `{"error":"..."}` |
| Escritura confirmada y fallo posterior de Reverb | `200`/`201` con `aviso` no nulo; la interfaz recomienda recargar sin repetir la escritura |

## 8. Comportamiento del navegador (`kanban-board-app`)

`tablero.js` mantiene las tarjetas en un `Map` y el filtro activo (`Todas` / `Mis tarjetas`) protegido contra carreras de red mediante un contador incremental (`solicitudCargaId`). En cada evento:

- Aplica una tarjeta solo si su `version` supera la conocida.
- Conserva en un `Set` los identificadores retirados por `TareaEliminada` para no reinsertarlos por eventos atrasados.
- Ordena por `creadaEn` ascendente e `id` como desempate.
- Inserta títulos y motivos con `textContent` para prevenir XSS.
- Soporta arrastrar y soltar en las cinco columnas, botones de transición directa, modales editoriales para suspender, editar título y consultar la línea de tiempo de movimientos, además de recalcular el contador WIP (`n/limite`) y la barra de métricas (`Flujo actual`) en vivo.

## 9. Verificaciones realizadas y límites de la evidencia

### 9.1 Pruebas automáticas

Creación de la base de pruebas (una sola vez):

```powershell
docker compose exec db psql -U kanban -d postgres -c "CREATE DATABASE kanban_testing;"
```

Ejecución de la suite completa:

```powershell
docker compose exec app composer test -- --compact tests/Feature/TableroTest.php
```

**Resultado verificado (15/12/2026):** **41 pruebas aprobadas, 316 comprobaciones**, ejecutadas sobre `kanban_testing`. Cubren:
- Registro, login, hash, perfil `/api/me`, renovación `/api/refresh`, logout e invalidación JWT.
- Autorización del canal privado `tablero` con Bearer token y rechazo sin token (`401`).
- Contrato `datosTablero()`, orden inicial, creación con clases de servicio y rechazo de clase/título inválidos.
- Flujo completo de 5 columnas, punto de compromiso, límite WIP, excepción `urgente` y concurrencia.
- Suspensión con motivo obligatorio, rechazo sin motivo y limpieza al reanudar.
- Entrega en `hecho`, cálculo de `leadTimeMinutos`, archivado automático (`tareas:archivar`) e idempotencia.
- Edición optimista de título (`PATCH /api/tareas/{tarea}`, `409` y `TareaActualizada`).
- Historial ACID en `movimientos` (`GET /api/tareas/{tarea}/movimientos`) y filtro `GET /api/mis-tareas`.
- Escritura de logs en el canal `tablero`, fallos simulados de difusión y comandos Artisan válidos/inválidos.

### 9.2 Verificación en entorno Docker y navegador real

- Pila completa levantada y verificada con los 4 servicios activos (`db` healthy, `app` en `:8000`, `reverb` en `:8080`, `scheduler` ejecutando `schedule:work`).
- Interfaz verificada en navegador real (login JWT, creación con clase de servicio, filtro `Todas / Mis tarjetas`, movimientos entre columnas, modal de suspensión, modal de edición, modal de historial de movimientos, contador WIP y barra de métricas).

### 9.3 Pendiente de medir formalmente

Siguen pendientes pruebas formales de carga y compatibilidad multiplataforma:

- `RNF-01`: medición formal de 20 acciones consecutivas (< 5 s por actualización).
- `RNF-02`: carga medida con 200 tarjetas activas (< 7 s).
- `RNF-03`: prueba de estrés con al menos 10 usuarios simultáneos conectados.
- `RNF-14` y `RNF-21`: matriz formal en Linux/macOS y en Chrome, Firefox y Edge, además de verificación móvil en dispositivo real.

## 10. Trazabilidad de la entrega

| Requisitos | Código principal | Estado |
|---|---|---|
| `RF-01`, `RF-02` | `AuthController`, `AuthService`, `User`, `auth:api` | Implementado y cubierto en pruebas automáticas |
| `RF-03` a `RF-07` | `TareaService::listar/crear/eliminar`, `TareaCreada`, `TareaEliminada`, `tablero.js` | Implementado y cubierto en pruebas automáticas |
| `RF-08` a `RF-11` | `TareaService::mover`, `TareaMovida`, `VersionDesactualizadaException`, `tareas:mover` | Implementado y cubierto en pruebas automáticas |
| `RF-12` a `RF-15` | `pg_advisory_xact_lock`, `LimiteWipAlcanzadoException`, `clase_servicio`, contador WIP | Implementado y cubierto en pruebas automáticas |
| `RF-16` a `RF-19` | `MotivoBloqueoRequeridoException`, `motivo_bloqueo`, modal de suspensión | Implementado y cubierto en pruebas automáticas |
| `RF-20` | `finalizada_en`, `leadTimeMinutos`, métricas visibles, `tareas:archivar`, `scheduler` | Implementado y cubierto en pruebas automáticas |
| `RF-21` | `TareaService::editar`, `PATCH /api/tareas/{tarea}`, `TareaActualizada` | Implementado y cubierto en pruebas automáticas |
| `RF-22` | `Movimiento`, `movimientos`, `GET /api/tareas/{tarea}/movimientos` | Implementado y cubierto en pruebas automáticas |
| `RF-23` | `TareaService::listarPorUsuario`, `GET /api/mis-tareas`, filtro de vista | Implementado y cubierto en pruebas automáticas |
| `RNF-04` a `RNF-10` | JWT Bearer, `hashed`, `textContent`, `refresh`/`logout`, `datosTablero()` | Implementado y cubierto en pruebas automáticas |
| `RNF-11` a `RNF-13` | `docker-compose.yml` (4 servicios), `postgres_data`, manejo de fallos Reverb | Implementado y verificado |
| `RNF-15` a `RNF-19`, `RNF-22` | Servicios SOLID, 11 excepciones, canal `tablero.log`, migraciones, `config/kanban.php` | Implementado y cubierto en pruebas automáticas |
| `RNF-01` a `RNF-03`, `RNF-14`, `RNF-20`, `RNF-21` | Arquitectura preparada | Pendientes de medición formal de carga y matriz multiplataforma |
