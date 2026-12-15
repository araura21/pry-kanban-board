# Kanban Board · Aplicaciones Distribuidas

Tablero Kanban compartido en tiempo real construido con Laravel 13, PHP 8.4, PostgreSQL 17, Laravel Reverb y autenticación JWT (`tymon/jwt-auth`). Implementa los **módulos 1 a 5** completos: autenticación stateless con JWT, flujo completo de cinco columnas (`Creado`, `Por hacer`, `En progreso`, `Suspendido`, `Hecho`), límite WIP configurable con clases de servicio, bloqueos con motivo, edición con control optimista de versión, historial ACID de movimientos, métricas de Lead Time, archivado automático programado y filtro por usuario.

## Organización

```text
pry-kanban-board/
├── kanban-board-api/        Laravel 13, servicios SOLID, excepciones, eventos, BD y Docker
├── kanban-board-app/        Vistas Blade, JavaScript, CSS editorial mate y fuentes
└── docs/
    ├── 01-proyecto/         Presentación y alcance
    ├── 02-negocio/          RequisitosTableroKanban_CuzcoMorilloRaura.docx y SRS IEEE 830
    ├── 03-arquitectura/     01_teoria_kanban.md
    └── 04-desarrollo/       02_implementacion_kanban.md
```

La interfaz se renderiza con Blade desde Laravel y consume la API protegida con JWT (`/api/*`). Docker monta los archivos de `kanban-board-app` en las rutas de vistas y recursos públicos de Laravel. El entorno levanta cuatro servicios independientes: **`db`**, **`app`**, **`reverb`** y **`scheduler`**, compartiendo un único tablero.

## Requisitos del equipo

- Docker Desktop instalado e iniciado, con contenedores Linux.
- Git para clonar el repositorio; también puedes descargarlo como ZIP y extraerlo.
- Puertos `8000` y `8080` disponibles.
- Acceso a Internet para descargar imágenes, dependencias, fuentes tipográficas y las bibliotecas Echo/Pusher del navegador.

PHP, Composer y PostgreSQL se ejecutan en Docker. No hace falta instalar Node ni compilar el frontend.

## Abrir esta copia ya preparada

Con Docker Desktop iniciado, desde la raíz del repositorio:

```powershell
cd kanban-board-api
docker compose up -d
```

Abre **http://localhost:8000**. Puedes iniciar sesión con las cuentas de demostración o crear una cuenta nueva y abrir una ventana de incógnito para comprobar el tiempo real.

## Preparar una copia nueva

```powershell
git clone https://github.com/araura21/pry-kanban-board.git
cd pry-kanban-board/kanban-board-api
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

Cada copia tiene su propio `JWT_SECRET` en `.env`; Git no lo comparte. Las cuentas de demostración son `ana@kanban.test` y `luis@kanban.test`, ambas con la contraseña `secreto123`. El seeder también carga tarjetas iniciales de demostración si la tabla está vacía.

La copia local conserva su `.env` y sus dependencias. Git excluye esos archivos; los demás integrantes los preparan con la secuencia anterior. PostgreSQL conserva los datos en el volumen `kanban_postgres_data`.

Los comandos están escritos para PowerShell. En Linux o macOS, sustituye `Copy-Item .env.example .env` por `cp .env.example .env`; los comandos Docker son los mismos. Si descargaste un ZIP, entra a `pry-kanban-board/kanban-board-api` y continúa desde la copia de `.env.example`.

## Servicios y comandos útiles

| Servicio | Función | Puerto |
|---|---|---|
| `db` | PostgreSQL 17 (volumen persistente) | `5432` interno |
| `app` | Laravel HTTP (`--no-reload`, 4 workers) | `8000` |
| `reverb` | Servidor WebSocket Laravel Reverb | `8080` |
| `scheduler` | Planificador (`php artisan schedule:work`, ejecuta `tareas:archivar` cada 10 s) | Interno |

Comandos frecuentes desde `kanban-board-api`:

```powershell
docker compose ps
docker compose logs --tail 30 app reverb scheduler
docker compose exec app php artisan schedule:list
docker compose exec app php artisan tareas:mover 1 por_hacer 2
docker compose exec app php artisan tareas:archivar
```

## Pruebas

Desde `kanban-board-api`, crea la base de pruebas una sola vez y ejecuta la suite:

```powershell
docker compose up -d db
docker compose exec db psql -U kanban -d postgres -c "CREATE DATABASE kanban_testing;"
docker compose exec app composer test -- --compact tests/Feature/TableroTest.php
```

Si la base de pruebas ya existe, omite su creación. La suite utiliza `kanban_testing`, separada de la base de la aplicación. Resultado verificado: **39 pruebas aprobadas (298 comprobaciones)**.

## Documentos

- [Especificación de requisitos (resumen ejecutivo)](docs/02-negocio/RequisitosTableroKanban_CuzcoMorilloRaura.docx).
- [Especificación de Requisitos de Software — SRS IEEE 830](docs/02-negocio/SRS_IEEE830_TableroKanban_CuzcoMorilloRaura.docx).
- [Teoría y arquitectura](docs/03-arquitectura/01_teoria_kanban.md).
- [Implementación y comandos](docs/04-desarrollo/02_implementacion_kanban.md).
- [Backend](kanban-board-api/README.md) y [frontend](kanban-board-app/README.md).
