# Kanban App

Carpeta dedicada al frontend del tablero: vistas Blade, CSS editorial mate en tonos azules suaves y coral, JavaScript modular y fuentes locales.

| Ruta | Contenido |
|---|---|
| `resources/views/layouts/app.blade.php` | Layout compartido, fuentes (`DM Sans`, `Instrument Serif`, `JetBrains Mono`, `Space Grotesk`) y cabecera de sesión |
| `resources/views/tablero.blade.php` | Rail lateral, hero y panel de métricas (`Flujo actual`), barra de creación con clase de servicio, filtro `Todas / Mis tarjetas`, cinco columnas y modales (suspender, editar, historial) |
| `resources/views/auth/` | Vistas de inicio de sesión (`login.blade.php`) y registro (`registro.blade.php`) |
| `resources/views/sala.blade.php` | Página de diagnóstico de conexión privada Reverb + JWT |
| `public/js/sesion.js` | Gestión de JWT en `localStorage`, `Authorization: Bearer`, `X-Socket-ID`, `refrescar()` y cierre sincronizado entre pestañas |
| `public/js/acceso.js` | Envío de formularios de login y registro contra `/api/login` y `/api/registro` |
| `public/js/conexion.js` | Inicialización de Laravel Echo con Reverb y autorización JWT en `/api/broadcasting/auth` |
| `public/js/tablero.js` | Renderizado seguro (`textContent`), arrastrar y soltar en 5 columnas, acciones rápidas, modales, métricas WIP/Lead Time, filtro por usuario y eventos en vivo |
| `public/js/notificaciones.js` | Avisos flotantes de éxito, información y error |
| `public/css/kanban.css` | Sistema visual editorial mate (azules serenos, cerámica blanca, marino y coral), animaciones y diseño responsivo |
| `public/css/notificaciones.css` | Estilos de avisos flotantes |
| `public/fonts/` | Tipografía local `Space Grotesk` y su licencia OFL |

Para ejecutarlo, inicia los servicios desde `../kanban-board-api`:

```powershell
cd ../kanban-board-api
docker compose up -d
```

Docker monta estas vistas y recursos dentro del contenedor `app` de Laravel. Los cambios se realizan en esta carpeta y se reflejan en **http://localhost:8000** sin necesidad de un servidor frontend adicional ni paso de compilación.

Consulta [PRODUCT.md](PRODUCT.md) y [DESIGN.md](DESIGN.md) para el alcance de producto y el sistema visual actual.
