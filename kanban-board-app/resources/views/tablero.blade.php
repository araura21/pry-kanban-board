@extends('layouts.app')
@section('titulo', 'Tablero del equipo')
@section('clase-pagina', 'pagina-con-rail')
@section('contenido')
<div class="shell-workspace">
    <nav class="rail-nav" aria-label="Navegación rápida">
        <a class="rail-marca" href="{{ route('tablero') }}" aria-label="Inicio del tablero">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true">
                <path d="M8.5 5L5.5 19M15 5l-3 14"/>
            </svg>
        </a>

        <div class="rail-grupo" id="rail-grupo">
            <span class="rail-indicador-activo" id="rail-indicador" aria-hidden="true"></span>
            <button class="rail-item activo" type="button" data-nav="tablero" aria-label="Ver tablero" data-tooltip="Tablero">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3.5" y="4.5" width="4.5" height="15" rx="1.4"/>
                    <rect x="9.75" y="4.5" width="4.5" height="10.5" rx="1.4"/>
                    <rect x="16" y="4.5" width="4.5" height="13" rx="1.4"/>
                </svg>
            </button>
            <button class="rail-item" type="button" data-nav="nueva" aria-label="Crear nueva tarea" data-tooltip="Nueva tarea">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true">
                    <path d="M12 5v14M5 12h14"/>
                </svg>
            </button>
            <button class="rail-item" type="button" data-nav="metricas" aria-label="Pulso del flujo" data-tooltip="Pulso">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M4 18h16M7 14v-3M12 14V7M17 14v-5"/>
                </svg>
            </button>
            <button class="rail-item" type="button" data-nav="recargar" aria-label="Sincronizar tablero" data-tooltip="Sincronizar">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M20.5 12a8.5 8.5 0 1 1-2.5-6"/>
                    <path d="M20.5 4v5.5H15"/>
                </svg>
            </button>
        </div>

        <div class="rail-pie">
            <button class="rail-item rail-salir" type="button" data-nav="salir" aria-label="Cerrar sesión" data-tooltip="Salir">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M9 20H5.5A1.5 1.5 0 0 1 4 18.5v-13A1.5 1.5 0 0 1 5.5 4H9"/>
                    <path d="M15.5 16l4-4-4-4M19.5 12H9"/>
                </svg>
            </button>
        </div>
    </nav>

    <main id="contenido" class="pagina-tablero">
        <section class="bento-cabecera" aria-label="Resumen y métricas del espacio">
            <div class="hero-tablero">
                <div class="hero-contenido">
                    <div class="hero-meta-superior">
                        <p class="conexion" id="conexion" role="status" data-estado="esperando">
                            <span class="punto" aria-hidden="true"></span>
                            <span id="conexion-texto">Conectando…</span>
                        </p>
                    </div>
                    <h1>Tablero del equipo <em class="acento-serif">siempre en flujo</em></h1>
                    <p class="hero-subtitulo">De la idea al compromiso y la entrega. Límite WIP, historial auditable y sincronización en vivo.</p>
                </div>
                <div class="hero-accion-wrap">
                    <button class="boton-coral" type="button" id="ir-nueva-tarea">
                        <span class="boton-icono-circulo" aria-hidden="true">
                            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">
                                <path d="M8 3.5v9M3.5 8h9"/>
                            </svg>
                        </span>
                        <span>Nueva tarea</span>
                    </button>
                </div>
            </div>

            <aside class="bento-pulso" id="panel-metricas" aria-label="Resumen del flujo">
                <div class="pulso-top">
                    <span class="pulso-eyebrow">Flujo actual</span>
                    <div class="pulso-cifra-wrap">
                        <span class="metrica-numero" id="metrica-total">00</span>
                        <span class="metrica-unidad">activas</span>
                    </div>
                </div>
                <div class="barra-segmentos" id="barra-segmentos" aria-hidden="true"></div>
                <div class="pulso-desglose pulso-desglose-3">
                    <div class="pulso-celda" id="celda-wip">
                        <span class="pulso-valor" id="metrica-wip">0/{{ $limiteWip }}</span>
                        <span class="pulso-nombre">WIP</span>
                    </div>
                    <div class="pulso-celda">
                        <span class="pulso-valor" id="metrica-hecho">00</span>
                        <span class="pulso-nombre">Hecho</span>
                    </div>
                    <div class="pulso-celda">
                        <span class="pulso-valor" id="metrica-leadtime">—</span>
                        <span class="pulso-nombre">Lead Time</span>
                    </div>
                </div>
            </aside>
        </section>

        <form id="crear-tarea" class="barra-creacion" aria-label="Crear nueva tarjeta">
            <div class="creacion-campo-principal">
                <span class="creacion-icono" aria-hidden="true">
                    <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12.5 4.5l3 3-8.5 8.5H4v-3l8.5-8.5z"/>
                    </svg>
                </span>
                <label for="titulo" class="sr-only">Título de la nueva tarea</label>
                <input id="titulo" name="titulo" maxlength="100" required placeholder="Escribe una nueva tarea para el equipo…" autocomplete="off" aria-describedby="ayuda-arrastre">
            </div>
            <div class="creacion-separador" aria-hidden="true"></div>
            <div class="creacion-clase-wrap">
                <label for="clase-servicio" class="sr-only">Clase de servicio</label>
                <select id="clase-servicio" name="claseServicio" title="Clase de servicio">
                    @foreach ($clasesServicio as $clave => $etiqueta)
                        <option value="{{ $clave }}">{{ $etiqueta }}</option>
                    @endforeach
                </select>
            </div>
            <div class="creacion-fecha-wrap">
                <label for="creada-en" class="sr-only">Fecha de creación opcional</label>
                <input id="creada-en" name="creadaEn" type="date" title="Fecha de creación opcional (si la dejas vacía se usa hoy)">
            </div>
            <button class="boton-crear" type="submit">
                <span>Crear tarjeta</span>
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M4.5 10h11M11 5.5l4.5 4.5-4.5 4.5"/>
                </svg>
            </button>
        </form>

        <noscript><p class="mensaje error">Activa JavaScript para ver y usar el tablero.</p></noscript>

        <div class="barra-guia">
            <p class="politica" id="ayuda-arrastre">
                Arrastra tarjetas entre columnas permitidas o usa las acciones rápidas. Límite WIP en <strong>En progreso</strong>: {{ $limiteWip }} (salvo <strong>Urgente</strong>).
            </p>
            <div class="controles-tablero-der">
                <div class="filtro-vista" role="group" aria-label="Filtrar tarjetas">
                    <button type="button" class="filtro-btn activo" data-filtro="todas">Todas</button>
                    <button type="button" class="filtro-btn" data-filtro="mias">Mis tarjetas</button>
                </div>
                <div class="controles-scroll" aria-label="Desplazar columnas">
                    <button type="button" class="boton-scroll" id="scroll-izq" aria-label="Desplazar columnas a la izquierda">
                        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12.5 5l-5 5 5 5"/></svg>
                    </button>
                    <button type="button" class="boton-scroll" id="scroll-der" aria-label="Desplazar columnas a la derecha">
                        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7.5 5l5 5-5 5"/></svg>
                    </button>
                </div>
            </div>
        </div>

        <section class="tablero" id="tablero-scroll" aria-label="Columnas del tablero" tabindex="0">
            @foreach ($columnas as $estado => $nombre)
                <section class="columna" data-estado="{{ $estado }}" aria-labelledby="columna-{{ $estado }}">
                    <header class="columna-cabecera">
                        <div class="columna-titulo-wrap">
                            <span class="columna-indicador" aria-hidden="true"></span>
                            <h2 id="columna-{{ $estado }}">{{ $nombre }}</h2>
                        </div>
                        <span class="cantidad" id="cantidad-{{ $estado }}" aria-label="Cantidad de tareas">{{ $estado === 'en_progreso' ? '0/' . $limiteWip : '0' }}</span>
                    </header>
                    <div class="tarjetas" id="tarjetas-{{ $estado }}"></div>
                </section>
            @endforeach
        </section>

        <p class="pie-tablero">Orden cronológico por fecha de creación · Las tareas en Hecho se archivan automáticamente tras el tiempo configurado.</p>
    </main>
</div>

{{-- Modales minimalistas (Suspender, Editar e Historial ACID) --}}
<div class="modal-fondo" id="modal-suspender" hidden role="dialog" aria-modal="true" aria-labelledby="titulo-modal-suspender">
    <div class="modal-caja">
        <div class="modal-cabecera">
            <h2 id="titulo-modal-suspender">Suspender tarjeta</h2>
            <button type="button" class="modal-cerrar" data-cerrar-modal aria-label="Cerrar">×</button>
        </div>
        <p class="modal-subtitulo" id="suspender-nombre-tarea"></p>
        <form id="form-suspender" class="modal-form">
            <label for="motivo-bloqueo" class="sr-only">Motivo del bloqueo</label>
            <textarea id="motivo-bloqueo" rows="3" maxlength="255" required placeholder="Describe brevemente el impedimento o bloqueo…"></textarea>
            <div class="modal-acciones">
                <button type="button" class="boton-secundario" data-cerrar-modal>Cancelar</button>
                <button type="submit" class="boton-crear"><span>Confirmar suspensión</span></button>
            </div>
        </form>
    </div>
</div>

<div class="modal-fondo" id="modal-editar" hidden role="dialog" aria-modal="true" aria-labelledby="titulo-modal-editar">
    <div class="modal-caja">
        <div class="modal-cabecera">
            <h2 id="titulo-modal-editar">Editar título</h2>
            <button type="button" class="modal-cerrar" data-cerrar-modal aria-label="Cerrar">×</button>
        </div>
        <form id="form-editar" class="modal-form">
            <label for="editar-titulo" class="sr-only">Nuevo título</label>
            <input id="editar-titulo" type="text" maxlength="100" required autocomplete="off">
            <div class="modal-acciones">
                <button type="button" class="boton-secundario" data-cerrar-modal>Cancelar</button>
                <button type="submit" class="boton-crear"><span>Guardar cambios</span></button>
            </div>
        </form>
    </div>
</div>

<div class="modal-fondo" id="modal-historial" hidden role="dialog" aria-modal="true" aria-labelledby="titulo-modal-historial">
    <div class="modal-caja modal-historial-caja">
        <div class="modal-cabecera">
            <div>
                <h2 id="titulo-modal-historial">Historial de movimientos</h2>
                <p class="modal-subtitulo" id="historial-nombre-tarea"></p>
            </div>
            <button type="button" class="modal-cerrar" data-cerrar-modal aria-label="Cerrar">×</button>
        </div>
        <ol class="linea-tiempo" id="lista-historial"></ol>
    </div>
</div>
@endsection
@push('scripts')
<script>
    window.tableroConfig = {{ Illuminate\Support\Js::from([
        'columnas' => $columnas,
        'transiciones' => $transiciones,
        'eliminables' => $eliminables,
        'clasesServicio' => $clasesServicio,
        'limiteWip' => $limiteWip,
        'key' => config('broadcasting.connections.reverb.key'),
        'host' => config('kanban.websocket_host') ?: request()->getHost(),
        'port' => config('kanban.websocket_port'),
    ]) }};
</script>
@include('partials.websocket')
<script src="{{ asset('js/tablero.js') }}"></script>
@endpush
