<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('titulo', 'Tablero') · Kanban</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=Instrument+Serif:ital@0;1&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link rel="preload" href="{{ asset('fonts/space-grotesk-regular.ttf') }}" as="font" type="font/ttf" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/kanban.css') }}">
    <link rel="stylesheet" href="{{ asset('css/notificaciones.css') }}">
</head>
<body class="@yield('clase-pagina')">
    <a class="saltar" href="#contenido">Ir al contenido</a>
    <header class="cabecera">
        <a class="marca" href="{{ route('tablero') }}" aria-label="Kanban, ir al tablero">
            <span class="marca-icono" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M8 5L5 19M14.5 5L11.5 19M19 5l-1.8 8"/>
                </svg>
            </span>
            <span class="marca-texto">Kanban</span>
        </a>
        {{-- Lo completa sesion.js con el usuario que inició sesión. --}}
        <div class="sesion" id="sesion" hidden>
            <div class="sesion-usuario">
                <span class="avatar" aria-hidden="true"></span>
                <span class="nombre-usuario"></span>
            </div>
            <button class="boton-salir-cabecera" type="button" id="cerrar-sesion">
                <span>Salir</span>
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M13 6l4 4-4 4M17 10H8M8 4H5a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h3"/>
                </svg>
            </button>
        </div>
    </header>
    @yield('contenido')
    <script src="{{ asset('js/sesion.js') }}"></script>
    <script src="{{ asset('js/notificaciones.js') }}"></script>
    @stack('scripts')
</body>
</html>
