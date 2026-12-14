@extends('layouts.app')
@section('titulo', 'Iniciar sesión')
@section('clase-pagina', 'pagina-acceso')
@section('contenido')
<main id="contenido" class="acceso">
    <h1>Vuelve a tu tablero</h1>
    <p class="texto-suave">Inicia sesión para trabajar con tu equipo.</p>
    <form method="post" data-ruta="/login" class="formulario-acceso">
        <x-mensaje tipo="error" id="error-acceso" hidden></x-mensaje>
        <noscript><x-mensaje tipo="error">Activa JavaScript para entrar al tablero.</x-mensaje></noscript>
        <label for="email">Correo</label>
        <input id="email" name="email" type="email" autocomplete="email" required autofocus>
        <label for="password">Contraseña</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>
        <button class="boton-principal" type="submit">Iniciar sesión</button>
    </form>
    <p class="pie-acceso">¿Primera vez aquí? <a href="{{ route('registro') }}">Crear una cuenta</a></p>
</main>
@endsection
@push('scripts')
<script src="{{ asset('js/acceso.js') }}"></script>
@endpush
