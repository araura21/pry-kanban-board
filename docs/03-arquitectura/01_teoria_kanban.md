# Tablero Kanban en tiempo real: teoría y diseño

Tablero Kanban interactivo con actualización en tiempo real, basado en servicios distribuidos. Varios usuarios comparten un mismo tablero de cinco columnas y ven los cambios de los demás al instante, sin recargar la página. Construido con Laravel 13, PHP 8.4, PostgreSQL 17, Laravel Reverb (WebSockets), autenticación JWT (`tymon/jwt-auth`) y Docker.

Este documento reúne el diseño completo del sistema y desarrolla los requisitos de [RequisitosTableroKanban_CuzcoMorilloRaura.docx](../02-negocio/RequisitosTableroKanban_CuzcoMorilloRaura.docx) (Rev. 02, 15 de diciembre de 2026) y [SRS_IEEE830_TableroKanban_CuzcoMorilloRaura.docx](../02-negocio/SRS_IEEE830_TableroKanban_CuzcoMorilloRaura.docx) (v2.0, 15 de diciembre de 2026). La documentación de negocio define qué debe cumplirse y este documento precisa cómo se diseña y verifica. [02_implementacion_kanban.md](../04-desarrollo/02_implementacion_kanban.md) detalla la implementación real de los **módulos 1 a 5** en `kanban-board-api` y `kanban-board-app`, sus contratos verificados y las pruebas de carga/compatibilidad que siguen pendientes de medición.

## Contenido

1. Descripción
2. Tecnologías y decisiones de diseño
3. Alcance
4. Funcionamiento completo del sistema
5. Módulos y backlog
6. Detalle técnico de los módulos 3, 4 y 5
7. Mejoras futuras
8. Trazabilidad y verificación

## 1. Descripción

El tablero tiene cinco columnas fijas (`CREADO`, `POR HACER`, `EN PROGRESO`, `SUSPENDIDO` y `HECHO`) y sigue las prácticas del método Kanban: visualizar el flujo, limitar el trabajo en curso (WIP), hacer explícitas las políticas y medir el tiempo de entrega (Lead Time). Las reglas se validan en el servidor dentro de servicios dedicados y cada cambio se reparte por WebSocket a todos los navegadores conectados.

El sistema se estructuró en cinco módulos incrementales, hoy implementados en su totalidad:

| Módulo | Alcance |
|---|---|
| 1 | Base Docker y Reverb, autenticación JWT, tablero de 5 columnas, crear y eliminar tarjetas en vivo |
| 2 | Mover de `CREADO` a `POR HACER` (punto de compromiso), versión optimista, bloqueo de fila, historial ACID (`movimientos`) y comando Artisan |
| 3 | `EN PROGRESO` con límite WIP (`pg_advisory_xact_lock`) y clases de servicio (`estandar`, `urgente`, `fecha_fija`) |
| 4 | `SUSPENDIDO` y bloqueos con motivo obligatorio |
| 5 | `HECHO`, cálculo de Lead Time, barra de métricas, archivado automático con `scheduler`, edición optimista y filtro por usuario |

Las secciones 4 y 5 describen el funcionamiento completo y el estado de los módulos, y la sección 6 precisa los detalles técnicos de los módulos 3, 4 y 5. La guía práctica con comandos, contratos y verificaciones está en [02_implementacion_kanban.md](../04-desarrollo/02_implementacion_kanban.md).

## 2. Tecnologías y decisiones de diseño

- **Framework:** Laravel (`laravel/framework ^13.17`), PHP 8.4 dentro de Docker.
- **Tiempo real:** Laravel Reverb (`laravel/reverb ^1.12`) y Laravel Echo en el navegador.
- **Base de datos:** PostgreSQL 17 en su propio contenedor, con volumen persistente `postgres_data`.
- **Autenticación:** registro, login, consulta de perfil (`/api/me`), renovación (`/api/refresh`) y cierre de sesión con invalidación en lista negra (`/api/logout`) mediante **JWT stateless** (`tymon/jwt-auth ^2.3`, guard `auth:api`). Todos los usuarios autenticados comparten un único tablero.
- **Columnas y estados:** cinco columnas fijas con los valores `creado`, `por_hacer`, `en_progreso`, `suspendido` y `hecho`. El **punto de compromiso** es la entrada a `por_hacer` y el **punto de entrega** es la entrada a `hecho`.
- **Canal de Reverb:** privado (`tablero`), obligatorio desde el módulo 1. La suscripción se autoriza con `Authorization: Bearer <token>` en `POST /api/broadcasting/auth`; Echo usa `private('tablero')`. La interfaz desconecta Echo y revoca el token al cerrar sesión.
- **Comunicación del navegador:** las vistas Blade se sirven sin datos sensibles desde `routes/web.php`. Todas las lecturas y escrituras viajan por `fetch` hacia `/api/*` con `Accept: application/json` y `Authorization: Bearer <token>`, sin sesiones ni CSRF.
- **Contraseñas:** el modelo `User` utiliza el cast `hashed`; se guardan hashes criptográficos irreversibles y nunca se exponen en respuestas ni eventos.
- **Excepciones de dominio:** todas las reglas del tablero lanzan subclases concretas de `ReglaTableroException`, cada una con su código HTTP semántico (`401`, `404`, `409` o `422`), separadas de fallos técnicos de infraestructura.
- **Logs dedicados:** el canal `tablero` (`config/logging.php`) registra operaciones de negocio, rechazos controlados y eventos de autenticación en `storage/logs/tablero.log`, separado de `storage/logs/laravel.log`.
- **Configuración:** conexiones, secreto JWT y parámetros Kanban se obtienen del entorno. `config/kanban.php` expone `KANBAN_LIMITE_WIP` (entero positivo, valor inicial `3`) y `KANBAN_ARCHIVAR_MINUTOS` (entero positivo, valor inicial `2`). La vista recibe del servidor la configuración que necesita y no duplica reglas ni puertos.

### Arquitectura en capas

| Capa | Archivos | Responsabilidad |
|---|---|---|
| Controladores | `AuthController`, `TareaController`, `TableroController` | `TableroController` renderiza la vista base con configuración; `AuthController` y `TareaController` validan entrada HTTP, delegan al servicio y traducen `ReglaTableroException` usando `codigoHttp()` |
| Servicios | `AuthService`, `TareaService` | Concentran las reglas de negocio, transacciones ACID, auditoría, logs en el canal `tablero` y emisión de eventos. `TareaService` es reutilizado por HTTP y comandos Artisan |
| Excepciones | `ReglaTableroException` y 11 subclases concretas | Tipifican rechazos de dominio (`401`, `404`, `409`, `422`) sin mezclarlos con fallos de base de datos o red |
| Modelos | `Tarea`, `Movimiento`, `User` | Datos, relaciones y contrato único `Tarea::datosTablero()` |
| Eventos | `TareaCreada`, `TareaActualizada`, `TareaMovida`, `TareaEliminada` | Mensajes privados (`ShouldBroadcastNow`) que Reverb reparte por `private-tablero` |
| Vistas y UI | `kanban-board-app/resources/views/*`, `public/js/*`, `public/css/*` | Interfaz editorial mate, modales, arrastrar y soltar, JWT en cliente y Echo |

### Organización del repositorio

El backend Laravel está en `kanban-board-api`. Las vistas y recursos del frontend están en `kanban-board-app/resources` y `kanban-board-app/public`. Docker los monta en las rutas internas habituales de Laravel; la separación de carpetas conserva la misma aplicación, servicios y reglas. Los comandos Docker se ejecutan desde `kanban-board-api`.

### Contenedores

| Contenedor | Función |
|---|---|
| `db` | PostgreSQL 17 con healthcheck `pg_isready` y volumen `postgres_data` |
| `app` | Laravel HTTP en el puerto `8000`: `php artisan serve --host=0.0.0.0 --port=8000 --no-reload` con `PHP_CLI_SERVER_WORKERS=4` |
| `reverb` | `php artisan reverb:start --host=0.0.0.0 --port=8080` en el puerto `8080` |
| `scheduler` | `php artisan schedule:work` para ejecutar `tareas:archivar` cada 10 segundos |

### Distribución y autoridad de los datos

Los procesos se comunican por red: el navegador envía peticiones autenticadas con JWT a `app`; `app` lee/escribe en `db` (PostgreSQL) y notifica eventos a `reverb` por red interna; `reverb` difunde por WebSocket a todos los clientes autorizados; `scheduler` ejecuta periódicamente el archivado contra `db` y difunde por `reverb`.

`app` concentra las reglas y PostgreSQL conserva el estado confirmado. Las transacciones ACID protegen cada escritura (incluyendo la inserción del historial en `movimientos`); las versiones optimistas detectan escrituras concurrentes sobre datos antiguos. La difusión ocurre después de confirmar la transacción y puede retrasarse o fallar: ante una caída de Reverb, la persistencia no se revierte y las pantallas recuperan el estado real desde PostgreSQL al recargar.

## 3. Alcance

Dentro del sistema actual:

- Registro, login, consulta de perfil (`/api/me`), renovación de token (`/api/refresh`) y logout con lista negra (`/api/logout`) mediante JWT, además de autorización del canal privado con Bearer token.
- Tablero compartido con 5 columnas fijas y orden cronológico estable.
- Crear tarjetas con título y clase de servicio (`estandar`, `urgente`, `fecha_fija`), editar título con control de versión optimista mientras no esté en `hecho` y eliminar en estados no iniciados (`creado` o `por_hacer`).
- Flujo completo de transiciones: `creado → por_hacer`, `por_hacer → en_progreso`, `en_progreso → suspendido`, `suspendido → en_progreso` y `en_progreso → hecho`.
- Actualización en vivo para todos los usuarios conectados (`TareaCreada`, `TareaActualizada`, `TareaMovida`, `TareaEliminada`).
- Límite WIP configurable en `en_progreso` validado en servidor con bloqueo consultivo PostgreSQL y excepción para tarjetas `urgente`.
- Bloqueos en `suspendido` con motivo obligatorio visible y limpieza del motivo al reanudar.
- Entrega en `hecho`, cálculo de Lead Time, barra de métricas visibles y archivado automático cada 10 segundos mediante `scheduler`.
- Historial ACID de movimientos por tarjeta (`movimientos` + `GET /api/tareas/{tarea}/movimientos`) y vista filtrada por usuario (`GET /api/mis-tareas`).
- Excepciones de dominio tipificadas, logs estructurados en `storage/logs/tablero.log` y comandos Artisan (`tareas:mover`, `tareas:archivar`).
- Cuatro contenedores Docker: `db`, `app`, `reverb` y `scheduler`.

Fuera de alcance:

- El proceso STATIK (talleres de análisis previos al tablero).
- Cadencias y reuniones (Daily Kanban Meeting, retrospectivas, videollamadas).
- Gráficos estadísticos complejos (diagrama de flujo acumulado, histogramas). Solo contadores numéricos de WIP actual, entregadas visibles y Lead Time promedio.
- Subcolumnas y carriles (*swimlanes*) múltiples: un solo tablero con cinco columnas fijas.
- Varios tableros, asignación de tareas a terceros, comentarios, notificaciones externas, reordenación manual dentro de una misma columna o columnas personalizables.

## 4. Funcionamiento completo del sistema

### 4.1 Columnas y puntos de control

| Columna | Estado | Significado |
|---|---|---|
| Creado | `creado` | Ideas o tareas registradas, todavía sin compromiso |
| Por hacer | `por_hacer` | Punto de compromiso: el equipo se comprometió a hacerla. Aquí empieza a contar el Lead Time |
| En progreso | `en_progreso` | Trabajo en curso. Sujeto a límite WIP configurable |
| Suspendido | `suspendido` | Bloqueada por un impedimento, con motivo visible |
| Hecho | `hecho` | Punto de entrega. Aquí termina el Lead Time y comienza la cuenta para archivado |

### 4.2 Políticas explícitas (reglas del tablero)

Estas políticas viven exclusivamente en el servidor (`TareaService`). El límite WIP aplica solo a la columna `en_progreso`; suspender libera un cupo de esa columna, aunque la tarea sigue comprometida y su Lead Time continúa contando:

1. Una tarjeta nueva siempre entra en `creado`, con `version = 1` y `clase_servicio` válida (`estandar`, `urgente` o `fecha_fija`).
2. Solo se permiten estas cinco transiciones (cualquier otra lanza `TransicionNoPermitidaException`, HTTP 422):

| Desde | Hacia | Regla extra | Módulo |
|---|---|---|---|
| `creado` | `por_hacer` | Se guarda `comprometida_en` | 2 |
| `por_hacer` | `en_progreso` | Límite WIP con `pg_advisory_xact_lock` (`urgente` puede saltarlo) | 3 |
| `en_progreso` | `suspendido` | Exige motivo de bloqueo (1 a 255 caracteres) | 4 |
| `suspendido` | `en_progreso` | Límite WIP con excepción `urgente`; borra `motivo_bloqueo` solo si se acepta | 4 |
| `en_progreso` | `hecho` | Guarda `finalizada_en` y calcula `leadTimeMinutos` | 5 |

3. Solo se pueden eliminar tarjetas en `creado` o `por_hacer` (`TareaNoEliminableException`, HTTP 422). La comprobación y el borrado ocurren en transacción con `lockForUpdate()`.
4. Las tarjetas en `suspendido` no cuentan para el límite WIP; solo cuenta `en_progreso`.
5. Límite WIP inicial de `en_progreso`: `3` tarjetas (`KANBAN_LIMITE_WIP`). El conteo incluye todas las tarjetas en `en_progreso`, incluso las `urgente`. Si el conteo es mayor o igual al límite, se rechaza cualquier entrada no urgente (`LimiteWipAlcanzadoException`, HTTP 422).
6. Clases de servicio: `estandar`, `urgente` (puede superar el límite WIP) y `fecha_fija` (exige `fecha_limite` de hoy en adelante, hora de Ecuador; si falta o ya pasó se lanza `FechaLimiteInvalidaException`, HTTP 422). La tarjeta muestra la entrega y avisa si está atrasada. La fecha de creación la asigna siempre el sistema.
7. `hecho` es final. Al cumplirse `KANBAN_ARCHIVAR_MINUTOS` (por defecto `2`) desde `finalizada_en`, el comando `tareas:archivar` (ejecutado cada 10 segundos por `scheduler`) marca `archivada = true` y emite `TareaEliminada`, conservando la fila y su historial en PostgreSQL.
8. Dentro de cada columna, las tarjetas se ordenan por `created_at` ascendente e `id` como desempate, tanto al cargar como al recibir eventos. No existe reordenación manual.
9. Cada transición válida inserta atómicamente un registro en `movimientos` dentro de la misma transacción ACID del movimiento.
10. La edición de título exige control optimista de versión (`VersionDesactualizadaException`, HTTP 409) y difunde `TareaActualizada`.

### 4.3 Modelo de datos (tablas `tareas` y `movimientos`)

**Tabla `tareas`:**

| Columna | Tipo | Migración |
|---|---|---|
| `id` | bigint PK | `2026_11_22_000001_create_tareas_table` |
| `user_id` | FK a `users` (creador) | `2026_11_22_000001_create_tareas_table` |
| `movida_por` | FK a `users`, nullable | `2026_11_22_000001_create_tareas_table` |
| `titulo` | string(100) | `2026_11_22_000001_create_tareas_table` |
| `estado` | string, default `creado` | `2026_11_22_000001_create_tareas_table` |
| `version` | unsigned int, default `1` | `2026_11_22_000001_create_tareas_table` |
| `created_at`, `updated_at` | timestamps | `2026_11_22_000001_create_tareas_table` |
| `comprometida_en` | timestamp, nullable | `2026_11_22_000002_agregar_comprometida_en_a_tareas` |
| `clase_servicio` | string, default `estandar` | `2026_12_15_000002_agregar_campos_flujo_kanban_a_tareas` |
| `motivo_bloqueo` | string(255), nullable | `2026_12_15_000002_agregar_campos_flujo_kanban_a_tareas` |
| `finalizada_en` | timestamp, nullable | `2026_12_15_000002_agregar_campos_flujo_kanban_a_tareas` |
| `fecha_limite` | date, nullable | `2026_12_15_000003_agregar_fecha_limite_a_tareas` |
| `archivada` | boolean, default `false` | `2026_12_15_000002_agregar_campos_flujo_kanban_a_tareas` |

**Tabla `movimientos` (`2026_12_15_000001_create_movimientos_table`):**

| Columna | Tipo | Propósito |
|---|---|---|
| `id` | bigint PK | Identificador del evento de auditoría |
| `tarea_id` | FK a `tareas` (`onDelete cascade`) | Tarjeta desplazada |
| `user_id` | FK a `users` | Usuario responsable de la transición |
| `estado_anterior` | string | Columna de origen |
| `estado_nuevo` | string | Columna de destino |
| `created_at` | timestamp | Momento exacto del movimiento (sin `updated_at`) |

### 4.4 Eventos y contrato de tarjeta

| Evento | Se dispara cuando | Datos |
|---|---|---|
| `TareaCreada` | Se crea una tarjeta | `tarea` (contrato `datosTablero()`) |
| `TareaActualizada` | Se edita el título de una tarjeta | `tarea` (contrato `datosTablero()`) y `editadaPor` |
| `TareaMovida` | Una tarjeta cambia de columna (incluye bloquear, desbloquear y entregar) | `tarea` (contrato `datosTablero()`) |
| `TareaEliminada` | Se elimina o se archiva una tarjeta | `tareaId` y `eliminadaPor` (`null` en archivado) |

Los cuatro eventos implementan `ShouldBroadcastNow` y se difunden por el canal privado `tablero`. `Tarea::datosTablero()` expone exactamente 15 claves públicas: `id`, `titulo`, `estado`, `version`, `claseServicio`, `fechaLimite`, `motivoBloqueo`, `creadorId`, `creador`, `movidaPor`, `creadaEn`, `comprometidaEn`, `finalizadaEn`, `actualizadaEn` y `leadTimeMinutos`. La carga inicial y los eventos comparten el mismo contrato y nunca incluyen correos, contraseñas ni tokens.

El navegador aplica solo versiones más recientes de una tarjeta ya dibujada y no reinserta identificadores retirados por `TareaEliminada` durante esa sesión de carga. Una recarga consulta `GET /api/tareas` desde PostgreSQL. La vista usa `textContent` para evitar XSS y mantiene el orden cronológico tras cada evento.

### 4.5 Rutas

**Vistas web (`routes/web.php`, sin datos privados):**
- `GET /`, `GET /login`, `GET /registro`, `GET /sala`

**API REST (`routes/api.php`, prefijo `/api`):**

| Método y ruta | Middleware | Acción |
|---|---|---|
| `POST /api/login` | `throttle:10,1` | Iniciar sesión y emitir token JWT |
| `POST /api/registro` | `throttle:10,1` | Registrar usuario y emitir token JWT |
| `GET /api/me` | `auth:api` | Perfil del usuario autenticado |
| `POST /api/logout` | `auth:api` | Invalidar el token JWT activo (lista negra) |
| `POST /api/refresh` | `auth:api` | Renovar token JWT |
| `GET /api/tareas` | `auth:api` | Listar todas las tarjetas activas (no archivadas) |
| `GET /api/tareas/archivadas` | `auth:api` | Listar las tarjetas archivadas, desde la más reciente |
| `GET /api/mis-tareas` | `auth:api` | Listar tarjetas activas creadas por el usuario del JWT |
| `POST /api/tareas` | `auth:api` | Crear tarjeta en `creado` |
| `PATCH /api/tareas/{tarea}` | `auth:api` | Editar título con control de versión optimista |
| `DELETE /api/tareas/{tarea}` | `auth:api` | Eliminar tarjeta en `creado` o `por_hacer` |
| `PATCH /api/tareas/{tarea}/mover` | `auth:api` | Mover tarjeta entre columnas válidas |
| `GET /api/tareas/{tarea}/movimientos` | `auth:api` | Consultar historial de movimientos de una tarjeta |
| `POST /api/broadcasting/auth` | `auth:api` | Autorizar suscripción al canal privado `tablero` |

### 4.6 Concurrencia y consistencia

- **Control de versión optimista:** `mover()` y `editar()` exigen la versión que el cliente conoce. Si no coincide con la de PostgreSQL, se lanza `VersionDesactualizadaException` (**HTTP 409**) sin modificar datos.
- **Bloqueo de fila y atomicidad:** `mover()`, `editar()` y `eliminar()` ejecutan dentro de `DB::transaction` con `lockForUpdate()` sobre la fila de `tareas`. En `mover()`, la actualización de la tarjeta y la creación del registro en `movimientos` forman una sola transacción ACID.
- **Bloqueo global del WIP:** para evitar condiciones de carrera entre dos tarjetas distintas compitiendo por el último cupo de `en_progreso`, `mover()` adquiere `pg_advisory_xact_lock(42001)` (cuando el destino es `en_progreso` en PostgreSQL) antes de bloquear la fila y contar las tarjetas en `en_progreso`. Mantener siempre el orden `advisory_lock → lockForUpdate` evita deadlocks.
- **Comandos Artisan:** `tareas:mover {tarea} {estado} {usuario} {motivo?}` y `tareas:archivar` reutilizan exactamente `TareaService` y sus bloqueos.

### 4.7 Flujo de mover una tarjeta

1. El usuario acciona el botón o arrastra la tarjeta y `tablero.js` envía `PATCH /api/tareas/{id}/mover` con `Authorization: Bearer <token>`, `estado`, `version` y (si aplica) `motivo`.
2. El middleware `auth:api` valida el JWT y `TareaController::mover` valida los tipos de entrada.
3. El controlador delega en `TareaService::mover`, sin contener reglas ni eventos.
4. Dentro de `DB::transaction`, si el destino es `en_progreso` adquiere `pg_advisory_xact_lock(42001)`; luego bloquea la tarjeta con `lockForUpdate()`, comprueba existencia, versión, transición, WIP y motivo, actualiza la tarjeta e inserta el registro en `movimientos`.
5. Al confirmar la transacción, registra en `storage/logs/tablero.log` y emite `TareaMovida` con `dontBroadcastToCurrentUser()` (usando la cabecera `X-Socket-ID` enviada por `sesion.js`).
6. La pestaña que ejecutó la acción actualiza con la respuesta HTTP, mientras Reverb difunde `TareaMovida` al resto de clientes autorizados en `private-tablero`.

### 4.8 Fallos de difusión y recuperación

PostgreSQL es la fuente de verdad. Una operación confirmada no se revierte si Reverb está caído. El servicio aísla los errores de negocio (`ReglaTableroException`) de las excepciones de difusión (`Throwable` al emitir el evento).

Si falla solo la difusión tras confirmar la escritura, la respuesta HTTP sigue siendo exitosa (`200`/`201`) e incluye un campo `aviso` indicando que el cambio quedó guardado pero no pudo difundirse. La interfaz muestra el aviso y ofrece recargar desde PostgreSQL, sin pedir repetir la escritura.

## 5. Módulos y backlog

| Módulo | Alcance | Estado |
|---|---|---|
| 1 | Base Docker y Reverb, JWT, tablero de 5 columnas, crear y eliminar tarjetas en vivo | **Implementado** |
| 2 | Mover `CREADO → POR HACER`, versión optimista (`409`), bloqueo de fila, historial ACID (`movimientos`) y `tareas:mover` | **Implementado** |
| 3 | `EN PROGRESO` con límite WIP (`pg_advisory_xact_lock`) y clases de servicio (`estandar`, `urgente`, `fecha_fija`) | **Implementado** |
| 4 | `SUSPENDIDO` con motivo obligatorio, estilos distintivos y reanudación sujeta a WIP | **Implementado** |
| 5 | `HECHO`, Lead Time, barra de métricas, archivado con `scheduler`, edición optimista (`TareaActualizada`), `mis-tareas` y `refresh` JWT | **Implementado** |

## 6. Detalle técnico de los módulos 3, 4 y 5

Los módulos 3, 4 y 5 conservaron la arquitectura en capas de los módulos 1 y 2: se amplió el esquema con una migración incremental (`2026_12_15_000002_agregar_campos_flujo_kanban_a_tareas`), se extendieron las reglas en `TareaService` con excepciones específicas (`LimiteWipAlcanzadoException`, `MotivoBloqueoRequeridoException`, `ClaseServicioInvalidaException`), se completó `datosTablero()` y se añadió el cuarto servicio Docker `scheduler`.

### 6.1 Módulo 3: `EN PROGRESO`, límite WIP y clases de servicio

- **Datos:** `clase_servicio` (`estandar`, `urgente`, `fecha_fija`), por defecto `estandar`, y `fecha_limite` (`date`, nullable), obligatoria solo en `fecha_fija`.
- **Reglas:** `por_hacer → en_progreso` verifica `Tarea::where('estado', 'en_progreso')->where('archivada', false)->count() >= config('kanban.limite_wip')` salvo si `clase_servicio === 'urgente'`. Al superar el límite lanza `LimiteWipAlcanzadoException` (HTTP 422).
- **Concurrencia:** `DB::select('select pg_advisory_xact_lock(?)', [self::BLOQUEO_WIP])` (clave `42001`) se toma antes del `lockForUpdate()` de la fila.
- **Vista:** selector de clase al crear, indicador visual por clase y contador `n/3` en la cabecera de `En progreso`.

### 6.2 Módulo 4: `SUSPENDIDO` y bloqueos

- **Datos:** `motivo_bloqueo` (`string(255)`, nullable).
- **Reglas:** `en_progreso → suspendido` recorta espacios y exige entre 1 y 255 caracteres (`MotivoBloqueoRequeridoException`, HTTP 422). `suspendido → en_progreso` valida nuevamente el límite WIP y limpia `motivo_bloqueo = null` solo cuando la transición se acepta.
- **Vista y terminal:** modal editorial para registrar el motivo al suspender; tarjeta con aviso visible del bloqueo; soporte del cuarto argumento opcional `{motivo?}` en `php artisan tareas:mover`.

### 6.3 Módulo 5: `HECHO`, Lead Time, métricas y archivado con `scheduler`

- **Datos:** `finalizada_en` (`datetime`, nullable) y `archivada` (`boolean`, default `false`). `datosTablero()` calcula `leadTimeMinutos` entre `comprometida_en` y `finalizada_en`, redondeado a dos decimales.
- **Métricas visibles:** barra superior con WIP actual (`n/limite`), total de entregas y Lead Time promedio. Ambos incluyen las tarjetas archivadas, por lo que archivar no reduce el contador.
- **Consulta de archivadas:** la vista `Tarjetas archivadas` usa `GET /api/tareas/archivadas` y es de solo lectura, con acceso al historial.
- **Archivado programado:** `tareas:archivar` llama a `TareaService::archivar()`, que busca tarjetas en `hecho` no archivadas con `finalizada_en <= now()->subMinutes(config('kanban.archivar_minutos'))`, marca `archivada = true` dentro de transacción con bloqueo de fila y emite `TareaEliminada`. `routes/console.php` programa `Schedule::command('tareas:archivar')->everyTenSeconds();` y el contenedor `scheduler` ejecuta `php artisan schedule:work`.

## 7. Mejoras futuras

- **Migrar la interfaz a un framework reactivo (Vue o Angular):** la API ya es REST stateless con JWT, los eventos entregan el contrato completo `Tarea::datosTablero()` y las reglas residen en los servicios; el cambio se concentraría únicamente en `kanban-board-app`.
- **Replicación y observabilidad avanzada:** métricas históricas persistentes sobre tarjetas archivadas y despliegue con múltiples réplicas detrás de balanceador.

## 8. Trazabilidad y verificación

### 8.1 Relación entre requisitos, diseño y componentes

Los identificadores corresponden exactamente a [RequisitosTableroKanban_CuzcoMorilloRaura.docx](../02-negocio/RequisitosTableroKanban_CuzcoMorilloRaura.docx) (Rev. 02) y [SRS_IEEE830_TableroKanban_CuzcoMorilloRaura.docx](../02-negocio/SRS_IEEE830_TableroKanban_CuzcoMorilloRaura.docx) (v2.0):

| Requisito | Módulo | Sección de diseño | Componente implementado |
|---|---|---|---|
| RF-01 | 1 | 2 y 4.5 | `AuthController::registrar`, `AuthService::registrar`, `auth/registro` |
| RF-02 | 1 y 5 | 2 y 4.5 | `AuthController`, `AuthService`, middleware `auth:api` (JWT) |
| RF-03 | 1 y 5 | 4.1 y 4.2 | `TareaService::listar`, `TableroController`, `tablero.blade.php` |
| RF-04 | 1 y 3 | 4.2 y 6.1 | `TareaService::crear`, `TituloInvalidoException`, `ClaseServicioInvalidaException` |
| RF-05 | 1 y 2 | 4.3 y 4.4 | `Tarea::datosTablero()` (`creador`, `movidaPor`) |
| RF-06 | 1 | 4.2 y 4.6 | `TareaService::eliminar`, `TareaNoEliminableException` |
| RF-07 | 1 | 4.4 | `TareaCreada`, `TareaEliminada`, `tablero.js` |
| RF-08 | 2, 3 y 5 | 4.1, 4.6 y 4.7 | `TareaService::mover`, comando `tareas:mover` |
| RF-09 | 2 a 5 | 4.2 | `TareaService::TRANSICIONES`, `TransicionNoPermitidaException` |
| RF-10 | 2 a 5 | 4.4 y 4.7 | `TareaMovida`, `tablero.js` |
| RF-11 | 2 | 4.6 | `TareaService::mover`, `VersionDesactualizadaException` (HTTP 409) |
| RF-12 | 3 | 4.6 y 6.1 | `pg_advisory_xact_lock(42001)`, `LimiteWipAlcanzadoException` |
| RF-13 | 3 | 6.1 | `clase_servicio`, selector de creación y estilos en `kanban.css` |
| RF-14 | 3 | 6.1 | Excepción `urgente` en `TareaService::mover`; `fecha_limite` obligatoria en `fecha_fija` |
| RF-15 | 1 y 3 | 6.1 | Contadores por columna y relación `n/limite` en `En progreso` |
| RF-16 | 4 | 6.2 | `MotivoBloqueoRequeridoException`, modal de suspensión |
| RF-17 | 4 | 6.2 | `TareaMovida`, tarjeta suspendida y motivo visible en `tablero.js` |
| RF-18 | 4 | 6.2 | Reanudación `suspendido → en_progreso` y limpieza de `motivo_bloqueo` |
| RF-19 | 4 | 4.2 y 6.2 | Conteo WIP exclusivo de `estado = 'en_progreso'` no archivadas |
| RF-20 | 5 | 6.3 | `finalizada_en`, `leadTimeMinutos`, barra de métricas, `tareas:archivar`, `scheduler` |
| RF-21 | 5 | 4.2 y 4.4 | `TareaService::editar`, `TareaNoEditableException`, `PATCH /api/tareas/{tarea}`, `TareaActualizada` |
| RF-22 | 2 y 5 | 4.3 y 4.6 | Modelo `Movimiento`, tabla `movimientos`, `GET /api/tareas/{tarea}/movimientos` |
| RF-23 | 5 | 4.5 | `TareaService::listarPorUsuario`, `GET /api/mis-tareas`, filtro `Todas / Mis tarjetas` |

| Requisito de calidad | Sección de diseño | Componente implementado |
|---|---|---|
| RNF-01 | 4.4 y 8.2 | `Reverb`, `Echo`, eventos `ShouldBroadcastNow` (< 5 s objetivo) |
| RNF-02 | 8.2 | `GET /api/tareas`, `tablero.js` (< 7 s con 200 tarjetas objetivo) |
| RNF-03 | 8.2 | `app` (4 workers) + `reverb` (>= 10 usuarios simultáneos objetivo) |
| RNF-04 | 2 y 4.5 | Middleware `auth:api` (JWT Bearer), `POST /api/broadcasting/auth` |
| RNF-05 | 2 | `User` cast `hashed` |
| RNF-06 | 2 y 4.5 | Identidad tomada exclusivamente de `auth('api')->user()->id` |
| RNF-07 | 4.4 | Renderizado seguro con `textContent` en `tablero.js` |
| RNF-08 | 4.2 y 4.6 | Validación centralizada en `TareaService` |
| RNF-09 | 2 y 4.5 | `POST /api/refresh`, `POST /api/logout` (blacklist JWT) |
| RNF-10 | 4.4 | Contrato público `Tarea::datosTablero()` sin correos ni secretos |
| RNF-11 | 2 y 4.8 | 4 contenedores separados en `docker-compose.yml` |
| RNF-12 | 4.8 | Persistencia independiente de Reverb y recuperación por recarga |
| RNF-13 | 2 | Volumen persistente `postgres_data` |
| RNF-14 | 2 y 8.2 | Arranque con `docker compose up -d` |
| RNF-15 | 2 | `TareaService`, `AuthService`, 11 excepciones de dominio, canal `tablero` (`tablero.log`) |
| RNF-16 | 2 | Controladores delgados (`AuthController`, `TareaController`, `TableroController`) |
| RNF-17 | 4.3 | Migraciones versionadas en `database/migrations/` |
| RNF-18 | 4.4 | Contrato único `Tarea::datosTablero()` |
| RNF-19 | 5 y 6 | Evolución modular sin reescribir módulos previos |
| RNF-20 | 2 y 8.2 | Docker con contenedores Linux y variables de entorno |
| RNF-21 | 8.2 | HTML/CSS/JS estándar en navegadores modernos sin compilación |
| RNF-22 | 2 y 6 | `config/kanban.php` y `.env` (`KANBAN_LIMITE_WIP`, `KANBAN_ARCHIVAR_MINUTOS`, `JWT_SECRET`) |

### 8.2 Condiciones de aceptación

Las pruebas automáticas se ejecutan sobre la base separada `kanban_testing` con `composer test -- --compact tests/Feature/TableroTest.php` (**41 pruebas aprobadas, 316 comprobaciones**). Verifican autenticación JWT, renovación e invalidación de token, autorización de canal privado, contrato `datosTablero()`, transiciones válidas e inválidas, conflictos de versión (`409`), límite WIP y excepción `urgente`, suspensión con motivo, edición optimista, historial ACID (`movimientos`), `mis-tareas`, archivado automático, logs dedicados y fallos simulados de difusión.

Para `RNF-01` (< 5 s), `RNF-02` (< 7 s con 200 tarjetas) y `RNF-03` (>= 10 usuarios simultáneos) siguen pendientes pruebas formales de carga con registro de hardware y red; esos objetivos no se declaran medidos únicamente por el funcionamiento en desarrollo.

### 8.3 Secuencia de implementación y documentación

Los cinco módulos se implementaron de forma incremental sobre este diseño y los requisitos de negocio. [02_implementacion_kanban.md](../04-desarrollo/02_implementacion_kanban.md) documenta la implementación final verificada, sus comandos, contratos HTTP/WebSocket, evidencia ejecutada y los elementos de rendimiento y compatibilidad pendientes de medición formal.
