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
                    <p class="hero-subtitulo">De la idea al compromiso, una tarjeta a la vez. Cada cambio se refleja al instante.</p>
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
                        <span class="metrica-unidad">tarjetas</span>
                    </div>
                </div>
                <div class="barra-segmentos" id="barra-segmentos" aria-hidden="true"></div>
                <div class="pulso-desglose">
                    <div class="pulso-celda">
                        <span class="pulso-punto punto-coral" aria-hidden="true"></span>
                        <span class="pulso-valor" id="metrica-creado">00</span>
                        <span class="pulso-nombre">Creado</span>
                    </div>
                    <div class="pulso-celda">
                        <span class="pulso-punto punto-azul" aria-hidden="true"></span>
                        <span class="pulso-valor" id="metrica-por-hacer">00</span>
                        <span class="pulso-nombre">Por hacer</span>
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
                Arrastra tarjetas de <strong>Creado</strong> hacia <strong>Por hacer</strong> o usa el paso rápido en cada tarjeta.
            </p>
            <div class="controles-scroll" aria-label="Desplazar columnas">
                <button type="button" class="boton-scroll" id="scroll-izq" aria-label="Desplazar columnas a la izquierda">
                    <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12.5 5l-5 5 5 5"/></svg>
                </button>
                <button type="button" class="boton-scroll" id="scroll-der" aria-label="Desplazar columnas a la derecha">
                    <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7.5 5l5 5-5 5"/></svg>
                </button>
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
                        <span class="cantidad" id="cantidad-{{ $estado }}" aria-label="Cantidad de tareas">0</span>
                    </header>
                    <div class="tarjetas" id="tarjetas-{{ $estado }}"></div>
                </section>
            @endforeach
        </section>

        <p class="pie-tablero">Orden cronológico por fecha de creación.</p>
    </main>
</div>
@endsection
@push('scripts')
<script>
    window.tableroConfig = {{ Illuminate\Support\Js::from([
        'columnas' => $columnas,
        'transiciones' => $transiciones,
        'eliminables' => $eliminables,
        'key' => config('broadcasting.connections.reverb.key'),
        'host' => config('kanban.websocket_host') ?: request()->getHost(),
        'port' => config('kanban.websocket_port'),
    ]) }};
</script>
@include('partials.websocket')
<script src="{{ asset('js/tablero.js') }}"></script>
@endpush
