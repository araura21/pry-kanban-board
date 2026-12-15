@extends('layouts.app')
@section('titulo', 'Iniciar sesión')
@section('clase-pagina', 'pagina-acceso')
@section('contenido')
<main id="contenido" class="acceso">
    <div class="acceso-banner">
        <h1>Vuelve a tu <em class="acento-serif">tablero</em></h1>
        <p class="acceso-subtitulo">Colabora con tu equipo en un espacio compartido en tiempo real.</p>
    </div>
    <div class="acceso-cuerpo">
        <form method="post" data-ruta="/login" class="formulario-acceso">
            <x-mensaje tipo="error" id="error-acceso" hidden></x-mensaje>
            <noscript><x-mensaje tipo="error">Activa JavaScript para entrar al tablero.</x-mensaje></noscript>
            <div class="campo-acceso">
                <label for="email">Correo electrónico</label>
                <input id="email" name="email" type="email" placeholder="ana@kanban.test" autocomplete="email" required autofocus>
            </div>
            <div class="campo-acceso">
                <label for="password">Contraseña</label>
                <input id="password" name="password" type="password" placeholder="Ingresa tu contraseña" autocomplete="current-password" required>
            </div>
            <button class="boton-crear boton-ancho" type="submit">
                <span>Entrar al tablero</span>
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M4.5 10h11M11 5.5l4.5 4.5-4.5 4.5"/>
                </svg>
            </button>
        </form>
        <p class="pie-acceso">¿Primera vez aquí? <a href="{{ route('registro') }}">Crear una cuenta</a></p>
    </div>
</main>
@endsection
@push('scripts')
<script src="{{ asset('js/acceso.js') }}"></script>
@endpush
