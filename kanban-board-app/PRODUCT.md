# Producto: tablero Kanban del equipo

<!-- impeccable:product-schema 1 -->

## Hechos confirmados

Aplicación web académica en español para que varios integrantes compartan un tablero Kanban de cinco columnas y vean los cambios al instante sin recargar. Plataforma web construida con Laravel 13, PHP 8.4, PostgreSQL 17, Laravel Reverb, autenticación JWT (`tymon/jwt-auth`) y Docker (4 servicios: `db`, `app`, `reverb` y `scheduler`), con vistas Blade, CSS editorial mate y JavaScript modular. La base documental está en `../docs/02-negocio/RequisitosTableroKanban_CuzcoMorilloRaura.docx`, `../docs/02-negocio/SRS_IEEE830_TableroKanban_CuzcoMorilloRaura.docx` y `../docs/03-arquitectura/01_teoria_kanban.md`.

El alcance implementado cubre los **módulos 1 a 5** completos:

- Autenticación stateless con JWT (`/api/registro`, `/api/login`, `/api/me`, `/api/refresh`, `/api/logout`) y canal privado WebSocket autorizado con Bearer token.
- Tablero compartido con cinco columnas (`Creado`, `Por hacer`, `En progreso`, `Suspendido`, `Hecho`) y orden cronológico estable.
- Creación con clase de servicio (`estandar`, `urgente`, `fecha_fija`) y fecha límite obligatoria en `fecha_fija`; edición de título con control optimista de versión (`409`); eliminación en estados no iniciados.
- Flujo completo con arrastrar y soltar o acciones rápidas, límite WIP configurable en `En progreso` (con excepción `urgente`), suspensión con motivo obligatorio, entrega con cálculo de Lead Time y archivado automático cada 10 segundos.
- Panel de métricas en vivo (`Flujo actual`: activas, WIP, Hecho y Lead Time promedio), modal de historial ACID de movimientos por tarjeta y filtro `Todas / Mis tarjetas`.

Todos los usuarios autenticados comparten el mismo tablero y los mismos permisos operativos. No existen tableros múltiples, asignación a terceros, comentarios ni reordenación manual dentro de una misma columna.

## Principios

- Mostrar siempre el estado real del flujo, las acciones permitidas y las métricas vigentes.
- Validar toda regla de negocio en el servidor (`TareaService` / `AuthService`) y presentar errores claros al usuario.
- Mantener una interfaz editorial mate en azules serenos, cerámica blanca y coral cálido que sea fluida, legible y fácil de explicar en clase.
- Ante un fallo de difusión, aclarar que la operación quedó guardada en PostgreSQL y recomendar recargar sin repetir la escritura.
