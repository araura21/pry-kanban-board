# Kanban Board - Memoria del proyecto

Kanban Board es un proyecto para la asignatura de Aplicaciones Distribuidas que demuestra una arquitectura cliente-servidor en tiempo real usando WebSockets (Laravel Reverb), API REST protegida con JWT, transacciones ACID, excepciones de dominio y logs dedicados sobre un tablero Kanban de cinco columnas.

## Stack

- **Backend**: PHP 8.4, Laravel 13 (`kanban-board-api`), `tymon/jwt-auth` y Laravel Reverb.
- **Frontend**: vistas Blade, CSS editorial mate y JavaScript modular en `kanban-board-app`; Vue o Angular quedan como una posible evolución futura.
- **Base de datos**: PostgreSQL 17 (tablas `users`, `tareas` y `movimientos`).
- **Infraestructura**: Docker Compose con 4 servicios (`db`, `app`, `reverb` y `scheduler`).
