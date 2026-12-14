@props(['tipo' => null])
{{--
    Mensaje dentro de la página, por ejemplo el error del login (lo completa acceso.js):
        <x-mensaje tipo="error" id="error-acceso" hidden></x-mensaje>
    Para los avisos del tablero usa Notificaciones (public/js/notificaciones.js),
    que los muestra como tarjetas arriba a la derecha.
--}}
<div {{ $attributes->class(['mensaje', $tipo]) }} role="{{ $tipo === 'error' ? 'alert' : 'status' }}">{{ $slot }}</div>
