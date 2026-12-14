<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('titulo', 'Tablero') · Kanban</title>
    <link rel="preload" href="{{ asset('fonts/space-grotesk-regular.ttf') }}" as="font" type="font/ttf" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/kanban.css') }}">
    <link rel="stylesheet" href="{{ asset('css/notificaciones.css') }}">
</head>
<body class="@yield('clase-pagina')">
    <a class="saltar" href="#contenido">Ir al contenido</a>
    <header class="cabecera">
        <a class="marca" href="{{ route('tablero') }}" aria-label="Kanban, ir al tablero">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <rect x="3" y="3" width="18" height="18" rx="3"/><path d="M9 3v18M15 3v18M5.5 7h1M11.5 11h1M17.5 7h1"/>
            </svg>
            Kanban
        </a>
        {{-- Lo completa sesion.js con el usuario que inició sesión. --}}
        <div class="sesion" id="sesion" hidden>
            <span class="avatar" aria-hidden="true"></span>
            <span class="nombre-usuario"></span>
            <button class="boton-texto" type="button" id="cerrar-sesion">Cerrar sesión</button>
        </div>
    </header>
    @yield('contenido')
    <script src="{{ asset('js/sesion.js') }}"></script>
    <script src="{{ asset('js/notificaciones.js') }}"></script>
    @stack('scripts')
</body>
</html>
