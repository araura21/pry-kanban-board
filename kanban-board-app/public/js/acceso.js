'use strict';

// Formularios de inicio de sesión y registro: envían los datos a /api y guardan el token recibido.
const formularioAcceso = document.querySelector('.formulario-acceso');
const errorAcceso = document.getElementById('error-acceso');

formularioAcceso.addEventListener('submit', async evento => {
    evento.preventDefault();
    const boton = formularioAcceso.querySelector('button');
    if (boton.disabled) return;
    boton.disabled = true;
    errorAcceso.hidden = true;
    try {
        const datos = Object.fromEntries(new FormData(formularioAcceso));
        Sesion.guardar(await Sesion.pedir('POST', formularioAcceso.dataset.ruta, datos));
        window.location.assign('/');
    } catch (error) {
        errorAcceso.textContent = error.message;
        errorAcceso.hidden = false;
        boton.disabled = false;
    }
});
