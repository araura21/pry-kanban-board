@extends('layouts.app')
@section('titulo', 'Crear una cuenta')
@section('clase-pagina', 'pagina-acceso')
@section('contenido')
<main id="contenido" class="acceso">
    <div class="acceso-banner">
        <h1>Un lugar para el <em class="acento-serif">equipo</em></h1>
        <p class="acceso-subtitulo">Crea tu acceso y entra directamente al flujo compartido.</p>
    </div>
    <div class="acceso-cuerpo">
        <form method="post" data-ruta="/registro" class="formulario-acceso">
            <x-mensaje tipo="error" id="error-acceso" hidden></x-mensaje>
            <noscript><x-mensaje tipo="error">Activa JavaScript para entrar al tablero.</x-mensaje></noscript>
            <div class="campo-acceso">
                <label for="name">Nombre</label>
                <input id="name" name="name" maxlength="100" placeholder="Tu nombre" autocomplete="name" required autofocus>
            </div>
            <div class="campo-acceso">
                <label for="email">Correo electrónico</label>
                <input id="email" name="email" type="email" maxlength="255" placeholder="tu@correo.com" autocomplete="email" required>
            </div>
            <div class="campo-acceso">
                <label for="password">Contraseña <span class="opcional">· mínimo 6 caracteres</span></label>
                <input id="password" name="password" type="password" minlength="6" placeholder="Crea una contraseña" autocomplete="new-password" required>
            </div>
            <div class="campo-acceso">
                <label for="password_confirmation">Confirmar contraseña</label>
                <input id="password_confirmation" name="password_confirmation" type="password" minlength="6" placeholder="Repite tu contraseña" autocomplete="new-password" required>
            </div>
            <button class="boton-crear boton-ancho" type="submit">
                <span>Crear cuenta</span>
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M4.5 10h11M11 5.5l4.5 4.5-4.5 4.5"/>
                </svg>
            </button>
        </form>
        <p class="pie-acceso">¿Ya tienes cuenta? <a href="{{ route('login') }}">Iniciar sesión</a></p>
    </div>
</main>
@endsection
@push('scripts')
<script src="{{ asset('js/acceso.js') }}"></script>
@endpush
