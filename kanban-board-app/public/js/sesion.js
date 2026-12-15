'use strict';

/**
 * Sesión con JWT, compartida por todas las páginas (se carga en el layout).
 * Guarda el token al entrar y lo envía en cada petición: Authorization: Bearer <token>.
 *
 *   await Sesion.pedir('POST', '/tareas', { titulo: 'Tarea X' });
 *
 * Ocultar una página sin token es solo comodidad: quien protege los datos es
 * el servidor, que responde 401 en /api si el token falta o no es válido.
 */
window.Sesion = (() => {
    const CLAVE_TOKEN = 'jwt_token';
    const CLAVE_USUARIO = 'jwt_usuario';
    const esPaginaDeAcceso = document.body.classList.contains('pagina-acceso');

    const token = () => localStorage.getItem(CLAVE_TOKEN);

    function usuario() {
        try {
            return JSON.parse(localStorage.getItem(CLAVE_USUARIO));
        } catch {
            return null;
        }
    }

    function guardar({ access_token: nuevoToken, usuario: datos }) {
        // El token va al final: su cambio avisa a las otras pestañas.
        localStorage.setItem(CLAVE_USUARIO, JSON.stringify(datos));
        localStorage.setItem(CLAVE_TOKEN, nuevoToken);
    }

    function olvidar() {
        localStorage.removeItem(CLAVE_USUARIO);
        localStorage.removeItem(CLAVE_TOKEN);
    }

    function cabeceras() {
        return token() ? { 'Authorization': 'Bearer ' + token() } : {};
    }

    /** Llama a /api con el token y devuelve el JSON, o lanza un Error con un mensaje para el usuario. */
    async function pedir(metodo, ruta, datos = {}) {
        const tokenEnviado = token();
        const esCambio = tokenEnviado && metodo !== 'GET';
        const socket = window.echoTablero?.socketId();
        let respuesta;
        try {
            respuesta = await fetch('/api' + ruta, {
                method: metodo,
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    ...cabeceras(),
                    // Con este ID el servidor no reenvía el evento a esta misma pestaña.
                    ...(socket ? { 'X-Socket-ID': socket } : {}),
                },
                body: metodo === 'GET' ? undefined : JSON.stringify(datos),
            });
        } catch {
            throw new Error(esCambio
                ? 'No se pudo confirmar el resultado. Recarga el tablero para comprobar si el cambio se guardó.'
                : 'No se pudo conectar con el servidor. Inténtalo de nuevo.');
        }
        if (respuesta.status === 401 && tokenEnviado) {
            if (token() === tokenEnviado) olvidar();
            window.location.assign('/login');
            throw new Error('Tu sesión terminó. Inicia sesión otra vez.');
        }
        if (respuesta.status === 429) throw new Error('Demasiados intentos. Espera un minuto y vuelve a probar.');
        if (respuesta.status >= 500) {
            throw new Error(esCambio
                ? 'No se pudo confirmar el cambio. Recarga el tablero para comprobar su estado.'
                : 'El servidor no pudo responder. Inténtalo de nuevo.');
        }
        const resultado = await respuesta.json();
        if (!respuesta.ok) {
            const validacion = resultado.errors ? Object.values(resultado.errors).flat()[0] : null;
            throw new Error(resultado.error || validacion || 'No se pudo realizar la operación.');
        }
        return resultado;
    }

    async function refrescar() {
        const respuesta = await fetch('/api/refresh', {
            method: 'POST',
            headers: { 'Accept': 'application/json', ...cabeceras() },
        });
        if (!respuesta.ok) throw new Error('No se pudo renovar el token.');
        const datos = await respuesta.json();
        guardar(datos);
        return datos;
    }

    async function salir() {
        window.echoTablero?.disconnect();
        try {
            // El servidor invalida el token. Si no responde, igual se borra de este navegador.
            await fetch('/api/logout', { method: 'POST', headers: { 'Accept': 'application/json', ...cabeceras() } });
        } catch { /* Sin conexión: se continúa con el cierre local. */ }
        olvidar();
        window.location.assign('/login');
    }

    function mostrarUsuario() {
        const datos = usuario();
        const zona = document.getElementById('sesion');
        if (!datos || !zona) return;
        zona.querySelector('.avatar').textContent = [...datos.name][0].toUpperCase();
        zona.querySelector('.nombre-usuario').textContent = datos.name;
        zona.hidden = false;
        document.getElementById('cerrar-sesion').addEventListener('click', salir);
    }

    if (esPaginaDeAcceso && token()) window.location.replace('/');
    if (!esPaginaDeAcceso && !token()) window.location.replace('/login');
    if (!esPaginaDeAcceso) mostrarUsuario();

    // Si otra pestaña entra o sale, esta se pone al día (null: se borró todo el almacenamiento).
    window.addEventListener('storage', ({ key }) => {
        if (key === CLAVE_TOKEN || key === null) window.location.reload();
    });
    // Al volver con el botón Atrás, el navegador puede mostrar una copia antigua de la página.
    window.addEventListener('pageshow', ({ persisted }) => {
        if (persisted) window.location.reload();
    });

    return { token, usuario, guardar, cabeceras, pedir, refrescar, salir };
})();
