'use strict';

const config = window.tableroConfig;
const tareas = new Map();
const archivadas = new Map();
const eliminadas = new Set();
const ocupadas = new Set();
const formulario = document.getElementById('crear-tarea');
const titulo = document.getElementById('titulo');
const claseServicio = document.getElementById('clase-servicio');
const campoFechaLimite = document.getElementById('campo-fecha-limite');
const fechaLimite = document.getElementById('fecha-limite');
const tableroScroll = document.getElementById('tablero-scroll');

const modalSuspender = document.getElementById('modal-suspender');
const formSuspender = document.getElementById('form-suspender');
const motivoInput = document.getElementById('motivo-bloqueo');
const suspenderNombre = document.getElementById('suspender-nombre-tarea');

const modalEditar = document.getElementById('modal-editar');
const formEditar = document.getElementById('form-editar');
const editarTituloInput = document.getElementById('editar-titulo');

const modalHistorial = document.getElementById('modal-historial');
const historialNombre = document.getElementById('historial-nombre-tarea');
const listaHistorial = document.getElementById('lista-historial');

let arrastre = null;
let fantasma = null;
let primeraCarga = true;
let filtroActual = 'todas';
let vistaActual = 'tablero';
const ARCHIVADAS_POR_PAGINA = 3;
const TARJETAS_VISIBLES = 2;
let paginaArchivadas = 1;
let tareaPendienteSuspender = null;
let tareaPendienteEditar = null;

const formatoFechaCorta = new Intl.DateTimeFormat('es-EC', {
    timeZone: 'America/Guayaquil',
    day: '2-digit', month: 'short',
    hour: '2-digit', minute: '2-digit', hour12: false,
});

const formatoDia = new Intl.DateTimeFormat('es-EC', { timeZone: 'America/Guayaquil', day: 'numeric', month: 'short' });
const formatoIso = new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Guayaquil', year: 'numeric', month: '2-digit', day: '2-digit' });

/** Día actual en Ecuador, como AAAA-MM-DD. */
const hoy = () => formatoIso.format(new Date());

const recargar = Notificaciones.recargar('Recargar tablero');

function textoElemento(etiqueta, clase, texto) {
    const elemento = document.createElement(etiqueta);
    elemento.className = clase;
    elemento.textContent = texto;
    return elemento;
}

/** Muestra los minutos en la unidad más fácil de leer: minutos, horas o días. */
function formatoDuracion(minutos) {
    if (minutos < 60) return minutos.toFixed(1) + ' min';
    if (minutos < 1440) return (minutos / 60).toFixed(1) + ' h';
    return (minutos / 1440).toFixed(1) + ' días';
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
    const wipEl = document.getElementById('metrica-wip');
    const celdaWip = document.getElementById('celda-wip');
    const hechoEl = document.getElementById('metrica-hecho');
    const leadEl = document.getElementById('metrica-leadtime');
    const barra = document.getElementById('barra-segmentos');
    if (!totalEl || !barra) return;

    const total = ordenadas.length;
    const enCreado = ordenadas.filter(t => t.estado === 'creado').length;
    const enPorHacer = ordenadas.filter(t => t.estado === 'por_hacer').length;
    const enProgreso = ordenadas.filter(t => t.estado === 'en_progreso').length;
    const enHecho = ordenadas.filter(t => t.estado === 'hecho');
    // Lo entregado incluye lo archivado: archivar no debe bajar el contador.
    const entregadas = [...enHecho, ...[...archivadas.values()].filter(esDelFiltro)];
    const conLead = entregadas.filter(t => typeof t.leadTimeMinutos === 'number');
    const promedioLead = conLead.length
        ? formatoDuracion(conLead.reduce((acc, t) => acc + t.leadTimeMinutos, 0) / conLead.length)
        : '—';

    totalEl.textContent = String(total).padStart(2, '0');
    if (wipEl) wipEl.textContent = `${enProgreso}/${config.limiteWip}`;
    if (celdaWip) celdaWip.classList.toggle('wip-excedido', enProgreso > config.limiteWip);
    if (hechoEl) hechoEl.textContent = String(entregadas.length).padStart(2, '0');
    if (leadEl) leadEl.textContent = promedioLead;

    const totalSegmentos = 22;
    const proporciones = [
        ['activo-hecho', enHecho.length],
        ['activo-progreso', enProgreso],
        ['activo-compromiso', enPorHacer],
        ['activo-creado', enCreado],
    ];

    barra.replaceChildren();
    const clases = [];
    if (total > 0) {
        for (const [clase, cantidad] of proporciones) {
            const n = Math.round((cantidad / total) * totalSegmentos);
            for (let i = 0; i < n && clases.length < totalSegmentos; i++) clases.push(clase);
        }
    }
    for (let i = 0; i < totalSegmentos; i++) {
        barra.append(textoElemento('span', 'segmento' + (clases[i] ? ' ' + clases[i] : ''), ''));
    }
}

function esDelFiltro(tarea) {
    const usuarioId = Sesion.usuario()?.id;
    return filtroActual !== 'mias' || !usuarioId || tarea.creadorId === usuarioId;
}

function crearBotonHistorial(tarea) {
    const boton = document.createElement('button');
    boton.className = 'accion-icono';
    boton.type = 'button';
    boton.dataset.accion = 'historial';
    boton.title = 'Ver historial de movimientos';
    boton.setAttribute('aria-label', 'Ver historial de la tarea ' + tarea.id);
    boton.append(crearSvg('0 0 20 20', ['M10 5v5l3 2', 'M10 17a7 7 0 1 0 0-14 7 7 0 0 0 0 14z'], 1.7));
    boton.addEventListener('click', () => abrirHistorial(tarea));
    return boton;
}

/** Botones Anterior, números y Siguiente. Muestra hasta cinco números alrededor de la página actual. */
function dibujarPaginacion(totalPaginas) {
    const contenedor = document.getElementById('paginacion-archivadas');
    const teniaFoco = contenedor.contains(document.activeElement);
    contenedor.hidden = totalPaginas <= 1;
    contenedor.replaceChildren();

    const agregar = (texto, pagina, etiqueta) => {
        const boton = textoElemento('button', 'pagina-btn', texto);
        boton.type = 'button';
        boton.setAttribute('aria-label', etiqueta);
        boton.disabled = pagina < 1 || pagina > totalPaginas;
        boton.addEventListener('click', () => {
            paginaArchivadas = pagina;
            dibujarArchivadas();
        });
        contenedor.append(boton);
        return boton;
    };

    agregar('‹ Anterior', paginaArchivadas - 1, 'Página anterior');
    const primera = Math.max(1, Math.min(paginaArchivadas - 2, totalPaginas - 4));
    for (let pagina = primera; pagina <= Math.min(totalPaginas, primera + 4); pagina++) {
        const boton = agregar(String(pagina), pagina, `Página ${pagina} de ${totalPaginas}`);
        if (pagina === paginaArchivadas) {
            boton.classList.add('activa');
            boton.setAttribute('aria-current', 'page');
            if (teniaFoco) boton.focus({ preventScroll: true });
        }
    }
    agregar('Siguiente ›', paginaArchivadas + 1, 'Página siguiente');
}

function dibujarArchivadas() {
    const lista = [...archivadas.values()].sort((a, b) =>
        b.finalizadaEn.localeCompare(a.finalizadaEn) || b.id - a.id
    );
    document.getElementById('cantidad-archivadas').textContent = lista.length;
    const totalPaginas = Math.max(1, Math.ceil(lista.length / ARCHIVADAS_POR_PAGINA));
    paginaArchivadas = Math.min(paginaArchivadas, totalPaginas);
    dibujarPaginacion(totalPaginas);
    const contenedor = document.getElementById('lista-archivadas');
    contenedor.replaceChildren();
    if (!lista.length) {
        contenedor.append(textoElemento('li', 'vacio', 'Todavía no hay tarjetas archivadas.'));
        return;
    }
    const inicio = (paginaArchivadas - 1) * ARCHIVADAS_POR_PAGINA;
    for (const tarea of lista.slice(inicio, inicio + ARCHIVADAS_POR_PAGINA)) {
        const fila = textoElemento('li', 'archivada', '');
        const datos = textoElemento('div', 'archivada-datos', '');
        datos.append(
            textoElemento('h3', '', tarea.titulo),
            textoElemento('p', 'archivada-meta', `Creada por ${tarea.creador} · Terminada ${formatoFechaCorta.format(new Date(tarea.finalizadaEn))}`)
        );
        if (typeof tarea.leadTimeMinutos === 'number') {
            datos.append(textoElemento('p', 'tarjeta-leadtime', 'Tiempo de entrega: ' + formatoDuracion(tarea.leadTimeMinutos)));
        }
        fila.append(datos);
        contenedor.append(fila);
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
    dibujarArchivadas();

    let indiceAnimacion = 0;
    for (const estado of Object.keys(config.columnas)) {
        const contenedor = document.getElementById('tarjetas-' + estado);
        const lista = ordenadas.filter(tarea => tarea.estado === estado);
        const desplazamiento = contenedor.scrollTop;
        contenedor.replaceChildren();
        const contador = document.getElementById('cantidad-' + estado);
        contador.textContent = estado === 'en_progreso'
            ? `${lista.length}/${config.limiteWip}`
            : String(lista.length);

        for (const tarea of lista) {
            const claseTarjeta = ['tarjeta'];
            if (tarea.claseServicio === 'urgente') claseTarjeta.push('clase-urgente');
            if (tarea.estado === 'suspendido') claseTarjeta.push('estado-suspendido');
            const tarjeta = textoElemento('article', claseTarjeta.join(' '), '');
            tarjeta.dataset.id = tarea.id;
            tarjeta.tabIndex = -1;
            if (primeraCarga) {
                tarjeta.classList.add('recien-dibujada');
                tarjeta.style.animationDelay = Math.min(indiceAnimacion * 40, 320) + 'ms';
                indiceAnimacion++;
            }

            const cabecera = textoElemento('div', 'cabecera-tarjeta', '');
            const codigo = '#' + String(tarea.id).padStart(2, '0') + (tarea.version > 1 ? ' · v' + tarea.version : '');
            const izqCab = textoElemento('div', 'tarjeta-acciones-izq', '');
            izqCab.append(textoElemento('span', 'tarjeta-codigo', codigo));
            if (tarea.claseServicio === 'urgente') {
                izqCab.append(textoElemento('span', 'tarjeta-clase-texto', '· Urgente'));
            } else if (tarea.claseServicio === 'fecha_fija') {
                izqCab.append(textoElemento('span', 'tarjeta-clase-texto fecha-fija', '· Fecha fija'));
            }
            cabecera.append(izqCab);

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

            if (tarea.fechaLimite) {
                const atrasada = tarea.estado !== 'hecho' && tarea.fechaLimite < hoy();
                const dia = tarea.fechaLimite === hoy() ? 'hoy' : formatoDia.format(new Date(tarea.fechaLimite + 'T12:00:00-05:00'));
                tarjeta.append(textoElemento('p', 'tarjeta-entrega' + (atrasada ? ' atrasada' : ''), 'Entrega: ' + dia + (atrasada ? ' · Atrasada' : '')));
            }
            if (tarea.estado === 'suspendido' && tarea.motivoBloqueo) {
                tarjeta.append(textoElemento('p', 'tarjeta-motivo', 'Bloqueo: ' + tarea.motivoBloqueo));
            }
            if (tarea.estado === 'hecho' && typeof tarea.leadTimeMinutos === 'number') {
                tarjeta.append(textoElemento('p', 'tarjeta-leadtime', 'Tiempo de entrega: ' + formatoDuracion(tarea.leadTimeMinutos)));
            }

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
            pieMeta.append(personas, fecha);
            tarjeta.append(pieMeta);

            const acciones = textoElemento('div', 'tarjeta-acciones', '');
            const izqAcc = textoElemento('div', 'tarjeta-acciones-izq', '');
            const derAcc = textoElemento('div', 'tarjeta-acciones-der', '');

            for (const destino of config.transiciones[tarea.estado] || []) {
                const boton = document.createElement('button');
                boton.className = 'accion-mover' + (destino === 'suspendido' ? ' accion-suspender' : '');
                boton.type = 'button';
                boton.dataset.accion = 'mover-' + destino;
                boton.disabled = ocupadas.has(tarea.id);
                boton.append(
                    document.createTextNode(config.columnas[destino]),
                    crearSvg('0 0 16 16', ['M3.5 8h9', 'M9 4.5L12.5 8 9 11.5'], 1.9)
                );
                boton.setAttribute('aria-label', 'Pasar a ' + config.columnas[destino]);
                boton.addEventListener('click', () => solicitarMovimiento(tarea, destino));
                izqAcc.append(boton);
            }

            if (config.editables.includes(tarea.estado)) {
                const btnEditar = document.createElement('button');
                btnEditar.className = 'accion-icono';
                btnEditar.type = 'button';
                btnEditar.dataset.accion = 'editar';
                btnEditar.disabled = ocupadas.has(tarea.id);
                btnEditar.title = 'Editar título';
                btnEditar.setAttribute('aria-label', 'Editar título de la tarea ' + tarea.id);
                btnEditar.append(crearSvg('0 0 20 20', ['M13.5 3.5l3 3-9 9H4.5v-3l9-9z'], 1.7));
                btnEditar.addEventListener('click', () => abrirEditar(tarea));
                derAcc.append(btnEditar);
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
                derAcc.append(boton);
            }

            if (izqAcc.childElementCount || derAcc.childElementCount) {
                acciones.append(izqAcc, derAcc);
                tarjeta.append(acciones);
            }
            contenedor.append(tarjeta);
        }

        if (lista.length === 0) {
            contenedor.append(textoElemento('p', 'vacio', estado === 'creado' ? 'Las nuevas ideas empiezan aquí.' : 'Sin tarjetas por ahora.'));
        }
        limitarAltura(contenedor);
        contenedor.scrollTop = desplazamiento;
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

/** Deja a la vista solo las primeras tarjetas de la columna; las demás se alcanzan con scroll. */
function limitarAltura(contenedor) {
    const tarjetas = contenedor.querySelectorAll('.tarjeta');
    contenedor.style.maxHeight = '';
    if (tarjetas.length <= TARJETAS_VISIBLES || !contenedor.offsetHeight) return;
    // Se mide con la barra de scroll ya puesta, porque angosta las tarjetas y puede hacerlas más altas.
    contenedor.style.maxHeight = '1px';
    const ultimaVisible = tarjetas[TARJETAS_VISIBLES - 1];
    const alto = ultimaVisible.offsetTop + ultimaVisible.offsetHeight - contenedor.offsetTop;
    contenedor.style.maxHeight = (alto + 8) + 'px';
}

/** Desplaza la columna para que se vea la tarjeta que el usuario acaba de crear o mover. */
function mostrarTarjeta(tareaId) {
    const tarjeta = document.querySelector('.tarjeta[data-id="' + tareaId + '"]');
    const contenedor = tarjeta?.closest('.tarjetas');
    if (!contenedor) return;
    const arriba = tarjeta.offsetTop - contenedor.offsetTop;
    const abajo = arriba + tarjeta.offsetHeight + 8;
    if (arriba < contenedor.scrollTop) contenedor.scrollTop = arriba;
    else if (abajo > contenedor.scrollTop + contenedor.clientHeight) contenedor.scrollTop = abajo - contenedor.clientHeight;
}

function recibirTarea(tarea) {
    const anterior = tareas.get(tarea.id);
    if (eliminadas.has(tarea.id) || (anterior && anterior.version >= tarea.version)) return false;
    if (!esDelFiltro(tarea)) return false;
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

function solicitarMovimiento(tarea, destino) {
    if (destino === 'suspendido') {
        abrirSuspender(tarea);
        return;
    }
    moverTarea(tarea, destino);
}

function moverTarea(tarea, destino, motivo = null) {
    const payload = { estado: destino, version: tarea.version };
    if (motivo !== null) payload.motivo = motivo;
    return operar(tarea, 'PATCH', '/tareas/' + tarea.id + '/mover', payload);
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
            // Se arrastra una copia fuera de la columna, para que el scroll no la recorte.
            const origen = tarjeta.getBoundingClientRect();
            fantasma = tarjeta.cloneNode(true);
            fantasma.classList.remove('recien-dibujada', 'actualizada');
            fantasma.classList.add('en-arrastre');
            fantasma.removeAttribute('data-id');
            fantasma.setAttribute('aria-hidden', 'true');
            Object.assign(fantasma.style, {
                left: origen.left + 'px', top: origen.top + 'px',
                width: origen.width + 'px', height: origen.height + 'px',
            });
            document.body.append(fantasma);
            tarjeta.classList.add('origen-arrastre');
            document.body.classList.add('arrastrando');
        }
        const deltaX = evento.clientX - ultimoX;
        ultimoX = evento.clientX;
        const objetivoInclinacion = Math.max(-3.5, Math.min(3.5, deltaX * 0.28));
        inclinacionSuave += (objetivoInclinacion - inclinacionSuave) * 0.35;
        fantasma.style.transform = `translate3d(${x}px, ${y}px, 0) scale(1.035) rotate(${inclinacionSuave.toFixed(2)}deg)`;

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
        const destino = document.elementFromPoint(evento.clientX, evento.clientY)?.closest('.columna')?.dataset.estado;
        const permitido = destinoPermitido(destino);
        const tareaArrastrada = arrastre;
        terminarArrastre();
        if (permitido) solicitarMovimiento(tareaArrastrada, destino);
    });

    function cancelar() {
        if (!inicio) return;
        inicio = null;
        terminarArrastre();
    }
    tarjeta.addEventListener('pointercancel', cancelar);
    tarjeta.addEventListener('lostpointercapture', cancelar);
}

// Modales (Suspender, Editar, Historial)
function cerrarModales() {
    modalSuspender.hidden = true;
    modalEditar.hidden = true;
    modalHistorial.hidden = true;
    tareaPendienteSuspender = null;
    tareaPendienteEditar = null;
}

function abrirSuspender(tarea) {
    tareaPendienteSuspender = tarea;
    suspenderNombre.textContent = `«${tarea.titulo}»`;
    motivoInput.value = '';
    modalSuspender.hidden = false;
    setTimeout(() => motivoInput.focus(), 60);
}

function abrirEditar(tarea) {
    tareaPendienteEditar = tarea;
    editarTituloInput.value = tarea.titulo;
    modalEditar.hidden = false;
    setTimeout(() => editarTituloInput.focus(), 60);
}

async function abrirHistorial(tarea) {
    historialNombre.textContent = `#${String(tarea.id).padStart(2, '0')} · ${tarea.titulo}`;
    listaHistorial.replaceChildren(textoElemento('li', 'hito-vacio', 'Cargando historial…'));
    modalHistorial.hidden = false;
    try {
        const datos = await Sesion.pedir('GET', `/tareas/${tarea.id}/movimientos`);
        listaHistorial.replaceChildren();
        if (!datos.movimientos.length) {
            listaHistorial.append(textoElemento('li', 'hito-vacio', 'Sin movimientos registrados todavía.'));
            return;
        }
        for (const mov of datos.movimientos) {
            const item = document.createElement('li');
            const texto = textoElemento('span', 'hito-texto', '');
            const nombreAnterior = config.columnas[mov.estadoAnterior] || mov.estadoAnterior;
            const nombreNuevo = config.columnas[mov.estadoNuevo] || mov.estadoNuevo;
            const autor = document.createElement('strong');
            autor.textContent = mov.usuario;
            texto.append(autor, document.createTextNode(` · ${nombreAnterior} → ${nombreNuevo}`));
            const fecha = textoElemento('span', 'hito-fecha', formatoFechaCorta.format(new Date(mov.creadoEn)));
            item.append(textoElemento('span', 'hito-punto', ''), texto, fecha);
            listaHistorial.append(item);
        }
    } catch (error) {
        cerrarModales();
        Notificaciones.error(error.message);
    }
}

document.querySelectorAll('[data-cerrar-modal]').forEach(btn => btn.addEventListener('click', cerrarModales));
[modalSuspender, modalEditar, modalHistorial].forEach(modal => {
    modal?.addEventListener('click', evento => {
        if (evento.target === modal) cerrarModales();
    });
});

formSuspender?.addEventListener('submit', async evento => {
    evento.preventDefault();
    if (!tareaPendienteSuspender) return;
    const tarea = tareaPendienteSuspender;
    const motivo = motivoInput.value.trim();
    if (!motivo) {
        Notificaciones.error('Escribe el motivo del bloqueo.');
        motivoInput.focus();
        return;
    }
    cerrarModales();
    await moverTarea(tarea, 'suspendido', motivo);
});

formEditar?.addEventListener('submit', async evento => {
    evento.preventDefault();
    if (!tareaPendienteEditar) return;
    const tarea = tareaPendienteEditar;
    const nuevoTitulo = editarTituloInput.value.trim();
    if (!nuevoTitulo) {
        Notificaciones.error('Escribe un título válido.');
        editarTituloInput.focus();
        return;
    }
    cerrarModales();
    await operar(tarea, 'PATCH', '/tareas/' + tarea.id, { titulo: nuevoTitulo, version: tarea.version });
});

document.addEventListener('keydown', evento => {
    if (evento.key === 'Escape') {
        terminarArrastre();
        cerrarModales();
    }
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
        else if (metodo === 'DELETE') Notificaciones.exito('Tarjeta eliminada.');
        else if (ruta.endsWith('/mover')) Notificaciones.exito('Tarjeta movida a ' + (config.columnas[datos.estado] || datos.estado) + '.');
        else Notificaciones.exito('Título actualizado.');
    } catch (error) {
        Notificaciones.error(error.message, { accion: recargar });
    } finally {
        ocupadas.delete(tarea.id);
        dibujarTablero();
        mostrarTarjeta(tarea.id);
    }
}

/** La fecha límite solo se pide en las tareas de Fecha fija, de hoy en adelante. */
function actualizarFechaLimite() {
    const esFechaFija = claseServicio.value === 'fecha_fija';
    campoFechaLimite.hidden = !esFechaFija;
    fechaLimite.required = esFechaFija;
    fechaLimite.min = hoy();
    if (!esFechaFija) fechaLimite.value = '';
}
claseServicio.addEventListener('change', actualizarFechaLimite);
actualizarFechaLimite();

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
        const datos = {
            titulo: titulo.value.trim(),
            claseServicio: claseServicio?.value || 'estandar',
        };
        if (datos.claseServicio === 'fecha_fija') datos.fechaLimite = fechaLimite.value;
        const resultado = await Sesion.pedir('POST', '/tareas', datos);
        titulo.value = '';
        if (claseServicio) claseServicio.value = 'estandar';
        actualizarFechaLimite();
        recibirTarea(resultado.tarea);
        mostrarTarjeta(resultado.tarea.id);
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

// Filtro Todas / Mis tarjetas (respaldado por GET /api/tareas y GET /api/mis-tareas)
document.querySelectorAll('.filtro-btn[data-filtro]').forEach(boton => {
    boton.addEventListener('click', async () => {
        const nuevoFiltro = boton.dataset.filtro;
        if (nuevoFiltro === filtroActual) return;
        filtroActual = nuevoFiltro;
        document.querySelectorAll('.filtro-btn').forEach(b => b.classList.toggle('activo', b === boton));
        await cargarTablero(true);
    });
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

/** Cambia entre las columnas del tablero y las tarjetas archivadas. */
function mostrarVista(vista) {
    vistaActual = vista;
    document.querySelectorAll('[data-vista]').forEach(zona => { zona.hidden = zona.dataset.vista !== vista; });
    document.querySelectorAll('.rail-item').forEach(el => {
        const activo = el.dataset.nav === vista;
        el.classList.toggle('activo', activo);
        if (activo) {
            el.setAttribute('aria-current', 'true');
            moverIndicadorRail(el);
        } else {
            el.removeAttribute('aria-current');
        }
    });
}

document.getElementById('ir-nueva-tarea')?.addEventListener('click', () => {
    mostrarVista('tablero');
    enfocarFormulario();
});

// Las flechas solo aparecen cuando las columnas no entran en la pantalla.
new ResizeObserver(() => {
    document.getElementById('controles-scroll').hidden = tableroScroll.scrollWidth <= tableroScroll.clientWidth + 1;
    document.querySelectorAll('.tarjetas').forEach(limitarAltura);
}).observe(tableroScroll);

document.getElementById('scroll-izq')?.addEventListener('click', () => tableroScroll?.scrollBy({ left: -300, behavior: 'smooth' }));
document.getElementById('scroll-der')?.addEventListener('click', () => tableroScroll?.scrollBy({ left: 300, behavior: 'smooth' }));

document.querySelectorAll('.rail-item[data-nav]').forEach(boton => {
    boton.addEventListener('click', async () => {
        const accion = boton.dataset.nav;
        if (accion === 'recargar') {
            boton.classList.add('girando');
            setTimeout(() => boton.classList.remove('girando'), 680);
            await cargarTablero(true);
            Notificaciones.exito('Tablero sincronizado.');
            return;
        }
        if (accion === vistaActual) return;
        mostrarVista(accion);
        if (accion === 'archivadas') {
            paginaArchivadas = 1;
            dibujarArchivadas();
            document.getElementById('titulo-archivadas').focus({ preventScroll: true });
            await cargarTablero(true);
        }
    });
});

mostrarVista('tablero');

let solicitudCargaId = 0;
async function cargarTablero(reemplazar = false) {
    const idActual = ++solicitudCargaId;
    try {
        const ruta = filtroActual === 'mias' ? '/mis-tareas' : '/tareas';
        const [resultado, resultadoArchivadas] = await Promise.all([
            Sesion.pedir('GET', ruta),
            Sesion.pedir('GET', '/tareas/archivadas'),
        ]);
        if (idActual !== solicitudCargaId) return;
        if (reemplazar) {
            tareas.clear();
            eliminadas.clear();
            archivadas.clear();
        }
        for (const tarea of resultadoArchivadas.tareas) archivadas.set(tarea.id, tarea);
        for (const tarea of resultado.tareas) {
            const actual = tareas.get(tarea.id);
            if (!eliminadas.has(tarea.id) && !archivadas.has(tarea.id) && (!actual || actual.version < tarea.version)) tareas.set(tarea.id, tarea);
        }
        dibujarTablero();
    } catch (error) {
        if (idActual === solicitudCargaId) Notificaciones.error(error.message, { accion: recargar });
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
    .listen('TareaActualizada', ({ tarea, editadaPor }) => {
        if (recibirTarea(tarea)) {
            Notificaciones.flotante(Notificaciones.accion(editadaPor, 'editó', tarea.titulo));
        }
    })
    .listen('TareaEliminada', ({ tareaId, eliminadaPor }) => {
        const tarea = tareas.get(tareaId);
        if (!tarea) return;
        // Desde Hecho no se puede eliminar: si sale de ahí es porque se archivó.
        const seArchivo = tarea.estado === 'hecho';
        if (seArchivo) archivadas.set(tareaId, tarea);
        quitarTarea(tareaId);
        Notificaciones.flotante(seArchivo
            ? `«${tarea.titulo}» se archivó. Puedes verla en Tarjetas archivadas.`
            : Notificaciones.accion(eliminadaPor, 'eliminó', tarea.titulo));
    });
