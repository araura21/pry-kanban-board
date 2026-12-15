'use strict';

const config = window.tableroConfig;
const tareas = new Map();
const eliminadas = new Set();
const ocupadas = new Set();
const formulario = document.getElementById('crear-tarea');
const titulo = document.getElementById('titulo');
const creadaEn = document.getElementById('creada-en');
const tableroScroll = document.getElementById('tablero-scroll');
let arrastre = null;
let fantasma = null;
let primeraCarga = true;

const formatoFechaCorta = new Intl.DateTimeFormat('es-EC', {
    timeZone: 'America/Guayaquil',
    day: '2-digit', month: 'short',
    hour: '2-digit', minute: '2-digit', hour12: false,
});

const recargar = Notificaciones.recargar('Recargar tablero');

function textoElemento(etiqueta, clase, texto) {
    const elemento = document.createElement(etiqueta);
    elemento.className = clase;
    elemento.textContent = texto;
    return elemento;
}

function crearSvg(viewBox, trazos, anchoTrazo = 1.9) {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', viewBox);
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', String(anchoTrazo));
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');
    for (const d of trazos) {
        const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        path.setAttribute('d', d);
        svg.append(path);
    }
    return svg;
}

function actualizarMetricas(ordenadas) {
    const totalEl = document.getElementById('metrica-total');
    const creadoEl = document.getElementById('metrica-creado');
    const porHacerEl = document.getElementById('metrica-por-hacer');
    const barra = document.getElementById('barra-segmentos');
    if (!totalEl || !barra) return;

    const total = ordenadas.length;
    const enCreado = ordenadas.filter(t => t.estado === 'creado').length;
    const comprometidas = total - enCreado;

    totalEl.textContent = String(total).padStart(2, '0');
    if (creadoEl) creadoEl.textContent = String(enCreado).padStart(2, '0');
    if (porHacerEl) porHacerEl.textContent = String(comprometidas).padStart(2, '0');

    const totalSegmentos = 22;
    const segCreado = total ? Math.round((enCreado / total) * totalSegmentos) : 0;
    const segCompromiso = total ? Math.max(0, totalSegmentos - segCreado) : 0;

    barra.replaceChildren();
    for (let i = 0; i < totalSegmentos; i++) {
        let clase = 'segmento';
        if (total > 0) {
            if (i < segCompromiso) clase += ' activo-compromiso';
            else if (i < segCompromiso + segCreado) clase += ' activo-creado';
        }
        barra.append(textoElemento('span', clase, ''));
    }
}

function dibujarTablero() {
    if (arrastre) return;
    const tarjetaConFoco = document.activeElement?.closest('.tarjeta');
    const idConFoco = tarjetaConFoco?.dataset.id;
    const accionConFoco = document.activeElement?.dataset.accion;
    const ordenadas = [...tareas.values()].sort((a, b) =>
        a.creadaEn.localeCompare(b.creadaEn) || a.id - b.id
    );

    actualizarMetricas(ordenadas);

    let indiceAnimacion = 0;
    for (const estado of Object.keys(config.columnas)) {
        const contenedor = document.getElementById('tarjetas-' + estado);
        const lista = ordenadas.filter(tarea => tarea.estado === estado);
        contenedor.replaceChildren();
        document.getElementById('cantidad-' + estado).textContent = lista.length;

        for (const tarea of lista) {
            const tarjeta = textoElemento('article', 'tarjeta', '');
            tarjeta.dataset.id = tarea.id;
            tarjeta.tabIndex = -1;
            if (primeraCarga) {
                tarjeta.classList.add('recien-dibujada');
                tarjeta.style.animationDelay = Math.min(indiceAnimacion * 42, 340) + 'ms';
                indiceAnimacion++;
            }

            const cabecera = textoElemento('div', 'cabecera-tarjeta', '');
            const codigo = '#' + String(tarea.id).padStart(2, '0') + (tarea.version > 1 ? ' · v' + tarea.version : '');
            cabecera.append(textoElemento('span', 'tarjeta-codigo', codigo));

            if ((config.transiciones[tarea.estado] || []).length && !ocupadas.has(tarea.id)) {
                prepararArrastre(tarjeta, tarea);
                const agarre = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                agarre.setAttribute('viewBox', '0 0 16 18');
                agarre.setAttribute('aria-hidden', 'true');
                agarre.classList.add('agarre');
                for (const x of [5, 11]) {
                    for (const y of [4, 9, 14]) {
                        const punto = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
                        punto.setAttribute('cx', x);
                        punto.setAttribute('cy', y);
                        punto.setAttribute('r', '1.25');
                        punto.setAttribute('fill', 'currentColor');
                        agarre.append(punto);
                    }
                }
                cabecera.append(agarre);
            }
            tarjeta.append(cabecera);

            tarjeta.append(textoElemento('h3', '', tarea.titulo));

            const pieMeta = textoElemento('div', 'tarjeta-pie-meta', '');
            const personas = textoElemento('div', 'tarjeta-personas', '');
            const responsable = tarea.movidaPor || tarea.creador || '?';
            const inicial = textoElemento('span', 'autor-inicial', [...responsable][0].toUpperCase());
            inicial.setAttribute('aria-hidden', 'true');
            const etiquetaPersonas = tarea.movidaPor && tarea.movidaPor !== tarea.creador
                ? `${tarea.creador} → ${tarea.movidaPor}`
                : responsable;
            personas.append(inicial, document.createTextNode(etiquetaPersonas));
            personas.title = tarea.movidaPor
                ? `Creada por ${tarea.creador} · Movida por ${tarea.movidaPor}`
                : `Creada por ${tarea.creador}`;

            const fechaReferencia = tarea.version > 1 ? tarea.actualizadaEn : tarea.creadaEn;
            const fecha = textoElemento('time', 'tarjeta-fecha', formatoFechaCorta.format(new Date(fechaReferencia)));
            fecha.dateTime = fechaReferencia;
            fecha.title = tarea.version > 1
                ? 'Actualizada: ' + formatoFechaCorta.format(new Date(tarea.actualizadaEn))
                : 'Creada: ' + formatoFechaCorta.format(new Date(tarea.creadaEn));

            pieMeta.append(personas, fecha);
            tarjeta.append(pieMeta);

            const acciones = textoElemento('div', 'tarjeta-acciones', '');
            for (const destino of config.transiciones[tarea.estado] || []) {
                const boton = document.createElement('button');
                boton.className = 'accion-mover';
                boton.type = 'button';
                boton.dataset.accion = 'mover-' + destino;
                boton.disabled = ocupadas.has(tarea.id);
                boton.append(
                    document.createTextNode(config.columnas[destino]),
                    crearSvg('0 0 16 16', ['M3.5 8h9', 'M9 4.5L12.5 8 9 11.5'], 1.9)
                );
                boton.setAttribute('aria-label', 'Pasar a ' + config.columnas[destino]);
                boton.addEventListener('click', () => moverTarea(tarea, destino));
                acciones.append(boton);
            }
            if (config.eliminables.includes(tarea.estado)) {
                const boton = document.createElement('button');
                boton.className = 'accion-eliminar';
                boton.type = 'button';
                boton.dataset.accion = 'eliminar';
                boton.disabled = ocupadas.has(tarea.id);
                boton.setAttribute('aria-label', 'Eliminar tarea ' + tarea.id + ': ' + tarea.titulo);
                boton.title = 'Eliminar';
                boton.append(crearSvg('0 0 20 20', ['M4.5 6h11', 'M8 6V4.5a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1V6', 'M6.5 6l.7 9.2a1.2 1.2 0 0 0 1.2 1.1h3.2a1.2 1.2 0 0 0 1.2-1.1L13.5 6'], 1.7));
                boton.addEventListener('click', () => operar(tarea, 'DELETE', '/tareas/' + tarea.id));
                acciones.append(boton);
            }
            if (acciones.childElementCount) tarjeta.append(acciones);
            contenedor.append(tarjeta);
        }

        if (lista.length === 0) {
            contenedor.append(textoElemento('p', 'vacio', estado === 'creado' ? 'Las nuevas ideas empiezan aquí.' : 'Sin tarjetas por ahora.'));
        }
    }
    primeraCarga = false;

    if (idConFoco) {
        const tarjetaNueva = document.querySelector('.tarjeta[data-id="' + idConFoco + '"]');
        const accionNueva = accionConFoco ? tarjetaNueva?.querySelector('[data-accion="' + accionConFoco + '"]') : null;
        if (accionNueva && !accionNueva.disabled) {
            accionNueva.focus({ preventScroll: true });
        } else if (tarjetaNueva) {
            tarjetaNueva.focus();
        } else {
            titulo.focus();
        }
    }
}

function recibirTarea(tarea) {
    const anterior = tareas.get(tarea.id);
    if (eliminadas.has(tarea.id) || (anterior && anterior.version >= tarea.version)) return false;
    tareas.set(tarea.id, tarea);
    dibujarTablero();
    if (!arrastre) document.querySelector('.tarjeta[data-id="' + tarea.id + '"]')?.classList.add('actualizada');
    return true;
}

function quitarTarea(tareaId) {
    eliminadas.add(tareaId);
    tareas.delete(tareaId);
    dibujarTablero();
}

function moverTarea(tarea, destino) {
    return operar(tarea, 'PATCH', '/tareas/' + tarea.id + '/mover', { estado: destino, version: tarea.version });
}

function destinoPermitido(destino) {
    return arrastre && (config.transiciones[arrastre.estado] || []).includes(destino);
}

function limpiarFantasma() {
    if (fantasma) {
        fantasma.remove();
        fantasma = null;
    }
}

function terminarArrastre() {
    if (!arrastre) return;
    arrastre = null;
    limpiarFantasma();
    document.body.classList.remove('arrastrando');
    document.querySelectorAll('.columna').forEach(columna => {
        columna.classList.remove('destino-permitido', 'destino-activo');
    });
    dibujarTablero();
}

function prepararArrastre(tarjeta, tarea) {
    tarjeta.draggable = false;
    tarjeta.classList.add('arrastrable');
    tarjeta.setAttribute('aria-describedby', 'ayuda-arrastre');
    let inicio = null;
    let ultimoX = 0;
    let inclinacionSuave = 0;

    tarjeta.addEventListener('pointerdown', evento => {
        if (!evento.isPrimary || arrastre) return;
        if (evento.button !== 0 || evento.target.closest('button, a, input') || ocupadas.has(tarea.id)) return;
        if (evento.pointerType === 'touch' && !evento.target.closest('.agarre')) return;
        inicio = { x: evento.clientX, y: evento.clientY, puntero: evento.pointerId };
        ultimoX = evento.clientX;
        inclinacionSuave = 0;
        tarjeta.setPointerCapture(evento.pointerId);
    });

    tarjeta.addEventListener('pointermove', evento => {
        if (!inicio) return;
        const x = evento.clientX - inicio.x;
        const y = evento.clientY - inicio.y;
        if (!arrastre && Math.hypot(x, y) < 6) return;
        evento.preventDefault();
        if (!arrastre) {
            arrastre = { ...tarea };
            fantasma = textoElemento('div', 'tarjeta-fantasma', '');
            fantasma.style.height = tarjeta.offsetHeight + 'px';
            tarjeta.after(fantasma);
            tarjeta.classList.add('en-arrastre');
            document.body.classList.add('arrastrando');
        }
        const deltaX = evento.clientX - ultimoX;
        ultimoX = evento.clientX;
        const objetivoInclinacion = Math.max(-3.5, Math.min(3.5, deltaX * 0.28));
        inclinacionSuave += (objetivoInclinacion - inclinacionSuave) * 0.35;
        tarjeta.style.transform = `translate3d(${x}px, ${y}px, 0) scale(1.035) rotate(${inclinacionSuave.toFixed(2)}deg)`;

        if (tableroScroll) {
            const rect = tableroScroll.getBoundingClientRect();
            const margen = 74;
            if (evento.clientX > rect.right - margen) tableroScroll.scrollLeft += 14;
            else if (evento.clientX < rect.left + margen) tableroScroll.scrollLeft -= 14;
        }

        const destino = document.elementFromPoint(evento.clientX, evento.clientY)?.closest('.columna');
        document.querySelectorAll('.columna').forEach(columna => {
            const permitido = Boolean(destinoPermitido(columna.dataset.estado));
            columna.classList.toggle('destino-permitido', permitido);
            columna.classList.toggle('destino-activo', permitido && columna === destino);
        });
    });

    tarjeta.addEventListener('pointerup', evento => {
        if (!inicio) return;
        inicio = null;
        tarjeta.releasePointerCapture(evento.pointerId);
        tarjeta.style.transform = '';
        const destino = document.elementFromPoint(evento.clientX, evento.clientY)?.closest('.columna')?.dataset.estado;
        const permitido = destinoPermitido(destino);
        const tareaArrastrada = arrastre;
        terminarArrastre();
        if (permitido) moverTarea(tareaArrastrada, destino);
    });

    function cancelar() {
        if (!inicio) return;
        inicio = null;
        tarjeta.style.transform = '';
        terminarArrastre();
    }
    tarjeta.addEventListener('pointercancel', cancelar);
    tarjeta.addEventListener('lostpointercapture', cancelar);
}

document.addEventListener('keydown', evento => {
    if (evento.key === 'Escape') terminarArrastre();
});

async function operar(tarea, metodo, ruta, datos = {}) {
    if (ocupadas.has(tarea.id)) return;
    ocupadas.add(tarea.id);
    dibujarTablero();
    try {
        const resultado = await Sesion.pedir(metodo, ruta, datos);
        if (metodo === 'DELETE') quitarTarea(tarea.id);
        else recibirTarea(resultado.tarea);
        if (resultado.aviso) Notificaciones.aviso(resultado.aviso, { accion: recargar });
        else Notificaciones.exito(metodo === 'DELETE' ? 'Tarjeta eliminada.' : 'Tarjeta comprometida: ahora está en Por hacer.');
    } catch (error) {
        Notificaciones.error(error.message, { accion: recargar });
    } finally {
        ocupadas.delete(tarea.id);
        dibujarTablero();
    }
}

formulario.addEventListener('submit', async evento => {
    evento.preventDefault();
    const boton = formulario.querySelector('button[type="submit"]');
    const etiqueta = boton.querySelector('span');
    if (boton.disabled) return;
    if (!titulo.value.trim()) {
        Notificaciones.error('Escribe un título para la tarea.');
        titulo.focus();
        return;
    }
    boton.disabled = true;
    if (etiqueta) etiqueta.textContent = 'Guardando…';
    try {
        const datos = { titulo: titulo.value.trim() };
        if (creadaEn.value) {
            datos.creadaEn = creadaEn.value + 'T00:00:00-05:00';
        }
        const resultado = await Sesion.pedir('POST', '/tareas', datos);
        titulo.value = '';
        creadaEn.value = '';
        recibirTarea(resultado.tarea);
        if (resultado.aviso) Notificaciones.aviso(resultado.aviso, { accion: recargar });
        else Notificaciones.exito('Tarjeta creada.');
        titulo.focus();
    } catch (error) {
        Notificaciones.error(error.message, { accion: recargar });
    } finally {
        boton.disabled = false;
        if (etiqueta) etiqueta.textContent = 'Crear tarjeta';
    }
});

// Indicador deslizante fluido del rail lateral
const railIndicador = document.getElementById('rail-indicador');
function moverIndicadorRail(boton) {
    if (!railIndicador || !boton) return;
    railIndicador.style.setProperty('--rail-y', boton.offsetTop + 'px');
}

function enfocarFormulario() {
    formulario.scrollIntoView({ behavior: 'smooth', block: 'center' });
    formulario.classList.add('resaltada');
    setTimeout(() => formulario.classList.remove('resaltada'), 1200);
    setTimeout(() => titulo.focus({ preventScroll: true }), 260);
}

document.getElementById('ir-nueva-tarea')?.addEventListener('click', () => {
    const botonNueva = document.querySelector('.rail-item[data-nav="nueva"]');
    if (botonNueva) {
        document.querySelectorAll('.rail-item').forEach(el => el.classList.remove('activo'));
        botonNueva.classList.add('activo');
        moverIndicadorRail(botonNueva);
    }
    enfocarFormulario();
});

document.getElementById('scroll-izq')?.addEventListener('click', () => tableroScroll?.scrollBy({ left: -300, behavior: 'smooth' }));
document.getElementById('scroll-der')?.addEventListener('click', () => tableroScroll?.scrollBy({ left: 300, behavior: 'smooth' }));

document.querySelectorAll('.rail-item[data-nav]').forEach(boton => {
    boton.addEventListener('click', async () => {
        const accion = boton.dataset.nav;
        if (accion === 'salir') {
            Sesion.salir();
            return;
        }
        if (accion === 'recargar') {
            boton.classList.add('girando');
            setTimeout(() => boton.classList.remove('girando'), 680);
            await cargarTablero();
            Notificaciones.exito('Tablero sincronizado.');
            return;
        }
        document.querySelectorAll('.rail-item').forEach(el => el.classList.remove('activo'));
        boton.classList.add('activo');
        moverIndicadorRail(boton);
        if (accion === 'nueva') {
            enfocarFormulario();
        } else if (accion === 'metricas') {
            const panel = document.getElementById('panel-metricas');
            panel?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            panel?.classList.add('resaltada');
            setTimeout(() => panel?.classList.remove('resaltada'), 1200);
        } else if (accion === 'tablero') {
            tableroScroll?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });
});

// Posicionar indicador inicial del rail
moverIndicadorRail(document.querySelector('.rail-item.activo'));

async function cargarTablero() {
    try {
        const resultado = await Sesion.pedir('GET', '/tareas');
        for (const tarea of resultado.tareas) {
            const actual = tareas.get(tarea.id);
            if (!eliminadas.has(tarea.id) && (!actual || actual.version < tarea.version)) tareas.set(tarea.id, tarea);
        }
        dibujarTablero();
    } catch (error) {
        Notificaciones.error(error.message, { accion: recargar });
    }
}

cargarTablero();
const canal = iniciarConexion(() => Notificaciones.aviso('La conexión volvió. Recarga el tablero para recuperar los cambios que pudiste perder.', { accion: recargar }));
canal?.listen('TareaCreada', ({ tarea }) => {
    if (recibirTarea(tarea)) Notificaciones.flotante(Notificaciones.accion(tarea.creador, 'creó', tarea.titulo));
})
    .listen('TareaMovida', ({ tarea }) => {
        if (recibirTarea(tarea)) {
            Notificaciones.flotante(Notificaciones.accion(tarea.movidaPor, 'movió', tarea.titulo, 'a ' + config.columnas[tarea.estado]));
        }
    })
    .listen('TareaEliminada', ({ tareaId, eliminadaPor }) => {
        const tarea = tareas.get(tareaId);
        if (!tarea) return;
        quitarTarea(tareaId);
        Notificaciones.flotante(Notificaciones.accion(eliminadaPor, 'eliminó', tarea.titulo));
    });
