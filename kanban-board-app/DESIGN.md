---
name: "Tablero Kanban del equipo"
description: "Sistema visual editorial mate de la interfaz académica compartida en español."
colors:
  lienzo: "#e9f0f7"
  lienzo-claro: "#f4f8fc"
  ceramica: "#ffffff"
  ceramica-suave: "#f9fbfe"
  hundido: "#eef4fa"
  marino: "#102036"
  marino-medio: "#172d4a"
  marino-suave: "#1f3c61"
  tinta: "#112238"
  tinta-2: "#5b708b"
  tinta-3: "#8c9eb4"
  azul: "#2d68bc"
  azul-suave: "#528ad6"
  azul-hielo: "#dcebfb"
  cielo-mate: "#a8d4fc"
  coral: "#f09d7a"
  coral-vivo: "#e88962"
  coral-suave: "#fdf1eb"
  col-creado: "#ec926e"
  col-por-hacer: "#3b76c8"
  col-progreso: "#348db8"
  col-suspendido: "#7c8fa6"
  col-hecho: "#3b9691"
  error: "#c74747"
  error-suave: "#fdf0f0"
typography:
  sans:
    fontFamily: "DM Sans, Space Grotesk, system-ui, -apple-system, sans-serif"
    fontSize: "15px"
    lineHeight: 1.55
  serif-accent:
    fontFamily: "Instrument Serif, Georgia, serif"
    fontStyle: "italic"
  mono:
    fontFamily: "JetBrains Mono, ui-monospace, SFMono-Regular, monospace"
motion:
  ease-seda: "cubic-bezier(0.22, 1, 0.36, 1)"
  ease-resorte: "cubic-bezier(0.34, 1.45, 0.64, 1)"
  t-rapido: "180ms"
  t-medio: "280ms"
  t-lento: "460ms"
---
# Design System: Tablero Kanban del equipo

## Overview

**Creative North Star: "Editorial mate en azules serenos"**

La interfaz aplica una estética editorial mate sobre el tablero de cinco columnas: lienzo azul hielo suave (`#e9f0f7`), superficies de cerámica blanca (`#ffffff`), bloques oscuros en azul marino profundo (`#102036`) para el rail de navegación y el panel hero, y acentos en azul cobalto (`#2d68bc`) y coral cálido (`#f09d7a`). Las pantallas de acceso, registro y tablero comparten la misma identidad visual.

**Características clave:**
- Rail lateral vertical en azul marino con indicador animado y tres opciones (`Tablero`, `Tarjetas archivadas`, `Sincronizar`).
- Cabecera bento compuesta por el hero editorial (`Tablero del equipo siempre en flujo` con acento en `Instrument Serif` cursiva y botón CTA coral) y el panel lateral `Flujo actual` (total de activas, barra segmentada por columna, WIP, Hecho y Lead Time promedio).
- Cinco columnas horizontales identificadas por un punto cromático por etapa, tarjetas con jerarquía clara, indicadores de clase de servicio (`urgente`, `fecha_fija`), motivos de bloqueo y acciones rápidas sin desbordamiento.
- Tres modales mate accesibles (`role="dialog"`, `aria-modal="true"`) para suspender con motivo, editar título y consultar la línea de tiempo de movimientos ACID.

La fuente visual reside en `public/css/kanban.css` y `public/css/notificaciones.css`, cargados desde `resources/views/layouts/app.blade.php`.

## Colors

### Superficies y base
- **Lienzo (`--lienzo`, `--lienzo-claro`):** `#e9f0f7` y `#f4f8fc` como fondo exterior suave.
- **Cerámica (`--ceramica`, `--ceramica-suave`, `--hundido`):** `#ffffff`, `#f9fbfe` y `#eef4fa` para columnas, tarjetas, barra de creación y modales.
- **Marino (`--marino`, `--marino-medio`, `--marino-suave`):** `#102036`, `#172d4a`, `#1f3c61` para el rail de navegación, hero y estados de contraste alto.

### Acentos y semántica
- **Azul de acción (`--azul`, `--azul-suave`, `--azul-hielo`, `--cielo-mate`):** interacción principal, foco, estado activo y acentos de arrastre.
- **Coral cálido (`--coral`, `--coral-vivo`, `--coral-suave`):** botón principal del hero (`Nueva tarea`) y destaques cálidos.
- **Indicadores de columna:** `Creado` (`#ec926e`), `Por hacer` (`#3b76c8`), `En progreso` (`#348db8`), `Suspendido` (`#7c8fa6`) y `Hecho` (`#3b9691`).
- **Error (`--error`, `--error-suave`):** `#c74747` y `#fdf0f0` para validaciones, desconexión y acciones destructivas.

**Regla de accesibilidad cromática:** ningún estado (conexión, clase de servicio, bloqueo o límite WIP) se comunica únicamente por color; siempre se acompaña de texto explícito.

## Typography

- **Interfaz principal (`--fuente-sans`):** `DM Sans` (Google Fonts) con respaldo local `Space Grotesk` (`public/fonts/space-grotesk-*.ttf`).
- **Acento editorial (`--fuente-serif`):** `Instrument Serif` cursiva en el titular principal del hero.
- **Datos técnicos y cifras (`--fuente-mono`):** `JetBrains Mono` para identificadores (`#id`), contadores WIP, métricas y marcas de tiempo en el historial.

## Layout & Elevation

- Espacio de trabajo de dos zonas (`shell-workspace`): rail lateral marino fijo y contenido principal fluido (`pagina-tablero`) con cabecera bento, barra de creación horizontal, barra de guía con filtro `Todas / Mis tarjetas` y controles de scroll, y tablero horizontal de cinco columnas.
- Profundidad mate construida con bordes hairline (`rgba(16, 32, 54, 0.065)`) y sombras difusas suaves (`--sombra-suave`, `--sombra-elevada`, `--sombra-marino`, `--sombra-arrastre` al arrastrar una tarjeta).

## Motion & Interaction

- Curvas suaves `--ease-seda` (`cubic-bezier(0.22, 1, 0.36, 1)`) y `--ease-resorte` (`cubic-bezier(0.34, 1.45, 0.64, 1)`) con duraciones `--t-rapido` (`180ms`), `--t-medio` (`280ms`) y `--t-lento` (`460ms`).
- Transiciones en el indicador del rail, hover de tarjetas y botones, retroalimentación de zonas destino durante drag & drop y entrada/salida de modales y avisos flotantes.
- Respeta `prefers-reduced-motion` y conserva foco de teclado en acciones y modales.

## Components

- **Barra de creación (`barra-creacion`):** campo de título (hasta 100 caracteres), selector de clase de servicio (`Estándar`, `Urgente`, `Fecha fija`), fecha límite (`type="date"`, visible solo en `Fecha fija`) y botón `Crear tarjeta`.
- **Tarjetas:** cabecera con `#id` y clase de servicio, título en texto plano (`textContent`), bloque de motivo visible en `Suspendido`, Lead Time en `Hecho`, autoría (`creador` / `movidaPor`) y fila de acciones (`flex-wrap: wrap` para evitar desbordes) con mover, historial, editar y eliminar según estado.
- **Modales:** `modal-suspender`, `modal-editar` y `modal-historial` (línea de tiempo ordenada cronológicamente desde `GET /api/tareas/{id}/movimientos`).
- **Notificaciones (`notificaciones.css` / `notificaciones.js`):** avisos flotantes no intrusivos para confirmaciones, eventos de difusión y errores del servidor.
