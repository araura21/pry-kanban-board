# Contrato de la interfaz

## THESIS
Un tablero Kanban compartido en tiempo real que permite al equipo llevar ideas desde la creación hasta la entrega con límite WIP visible, bloqueos explícitos, historial auditable y sincronización en vivo.

## OWN-WORLD
Herramienta académica en español con estética editorial mate (azules serenos `#e9f0f7`/`#2d68bc`, marino `#102036`, cerámica blanca `#ffffff` y coral cálido `#f09d7a`), construida con Blade, CSS sin framework externo y JavaScript modular.

## STORY
La persona inicia sesión con JWT, visualiza el estado del flujo y las cinco columnas del tablero del equipo, crea tarjetas con su clase de servicio, las desplaza arrastrando o mediante acciones rápidas, registra bloqueos cuando hay impedimentos, edita títulos con control de versión, consulta el historial ACID de cada tarjeta y filtra sus propias tarjetas mientras todas las pantallas se mantienen sincronizadas por WebSocket.

## FIRST VIEWPORT
Rail lateral de navegación rápida, cabecera bento con estado de conexión en vivo, titular editorial, botón CTA coral y panel `Flujo actual` (activas, barra segmentada, WIP, Hecho y Lead Time), barra de creación con clase de servicio y fecha opcional, filtro `Todas / Mis tarjetas` y tablero horizontal de cinco columnas.

## FORM
Cinco columnas horizontales con desplazamiento controlado, tarjetas con jerarquía clara y fila de acciones adaptable (`flex-wrap`), arrastrar y soltar en columnas permitidas y tres modales mate accesibles (`modal-suspender`, `modal-editar` y `modal-historial`).

## QUALITY BAR
Cinco columnas reconocibles, textos seguros con `textContent`, acciones alineadas con las reglas de `TareaService`, feedback claro en rechazos (`401`, `404`, `409`, `422`), recuperación guiada ante caída de Reverb sin repetir escrituras y animaciones fluidas que respetan `prefers-reduced-motion`. La verificación visual se ha realizado en escritorio con navegador real; sigue pendiente la validación formal en dispositivo móvil físico.
