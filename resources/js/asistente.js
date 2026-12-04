// Asistente (chat con IA, 2026-12-04): envío de preguntas con respuesta en
// streaming (text/event-stream) y un render de Markdown mínimo y seguro.
import axios from 'axios';
import { urlPais } from '@/rutas';

function xsrf() {
    const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
}

/**
 * Manda una pregunta y llama `alEvento(evento, datos)` por cada evento del
 * servidor: conversacion, consulta, texto, fin.
 */
export async function preguntar({ pais, pregunta, conversacionId, vista, mes, alEvento, senal }) {
    const respuesta = await fetch(urlPais(pais, '/asistente/preguntar'), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            // JSON primero: si algo falla, Laravel responde el error en JSON
            // (con su mensaje) en vez de una página HTML.
            Accept: 'application/json, text/event-stream',
            'X-XSRF-TOKEN': xsrf(),
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({ pregunta, conversacion_id: conversacionId ?? null, vista: vista ?? null, mes: mes ?? null }),
        signal: senal,
    });

    if (!respuesta.ok) {
        let mensaje = `No se pudo enviar la pregunta (error ${respuesta.status}). Intenta de nuevo.`;
        if (respuesta.status === 419) mensaje = 'Tu sesión expiró. Recarga la página y vuelve a preguntar.';
        if (respuesta.status === 401) mensaje = 'Tu sesión terminó. Vuelve a iniciar sesión.';
        if (respuesta.status === 403) mensaje = 'No tienes acceso a este país o cuenta.';
        try {
            const data = await respuesta.json();
            if (respuesta.status !== 500) mensaje = Object.values(data.errors ?? {}).flat()[0] ?? data.message ?? mensaje;
        } catch { /* sin cuerpo JSON */ }
        throw new Error(mensaje);
    }

    const lector = respuesta.body.getReader();
    const decodificador = new TextDecoder();
    let pendiente = '';
    for (;;) {
        const { value, done } = await lector.read();
        if (done) break;
        pendiente += decodificador.decode(value, { stream: true });
        let corte;
        while ((corte = pendiente.indexOf('\n\n')) >= 0) {
            const bloque = pendiente.slice(0, corte);
            pendiente = pendiente.slice(corte + 2);
            const evento = bloque.match(/^event: (.+)$/m)?.[1];
            const datos = bloque.match(/^data: (.+)$/m)?.[1];
            if (evento && datos) alEvento(evento, JSON.parse(datos));
        }
    }
}

export const listarConversaciones = (pais) => axios.get(urlPais(pais, '/asistente/conversaciones')).then((r) => r.data.conversaciones);
export const cargarConversacion = (pais, id) => axios.get(urlPais(pais, `/asistente/conversaciones/${id}`)).then((r) => r.data);
export const eliminarConversacion = (pais, id) => axios.delete(urlPais(pais, `/asistente/conversaciones/${id}`));

// ------------------------------------------------------------ Markdown
// Solo lo que usa el Asistente: párrafos, **negritas**, _cursivas_, `código`,
// listas, encabezados y tablas. Todo el texto se escapa antes: nunca se
// inserta HTML que venga de la respuesta.

const escapar = (t) => t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

function enLinea(t) {
    return escapar(t)
        .replace(/`([^`]+)`/g, '<code>$1</code>')
        .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
        .replace(/(^|[\s(])_([^_]+)_(?=[\s).,;:!?]|$)/g, '$1<em>$2</em>')
        .replace(/(^|[\s(])\*([^*]+)\*(?=[\s).,;:!?]|$)/g, '$1<em>$2</em>');
}

const celdas = (linea) => linea.trim().replace(/^\||\|$/g, '').split('|').map((c) => c.trim());

export function markdown(texto) {
    const lineas = (texto ?? '').replace(/\r/g, '').split('\n');
    const html = [];
    let i = 0;
    while (i < lineas.length) {
        const l = lineas[i];
        if (!l.trim()) { i++; continue; }

        // Tabla: encabezado + separador |---|
        if (l.includes('|') && /^\s*\|?\s*:?-{2,}/.test(lineas[i + 1] ?? '')) {
            const cabeza = celdas(l);
            i += 2;
            const filas = [];
            while (i < lineas.length && lineas[i].includes('|') && lineas[i].trim()) filas.push(celdas(lineas[i++]));
            html.push(`<div class="md-tabla"><table><thead><tr>${cabeza.map((c) => `<th>${enLinea(c)}</th>`).join('')}</tr></thead><tbody>${filas.map((f) => `<tr>${f.map((c) => `<td>${enLinea(c)}</td>`).join('')}</tr>`).join('')}</tbody></table></div>`);
            continue;
        }
        const titulo = l.match(/^(#{1,4})\s+(.*)$/);
        if (titulo) { html.push(`<p class="md-titulo">${enLinea(titulo[2])}</p>`); i++; continue; }

        const esLista = (x) => /^\s*([-*•]|\d+[.)])\s+/.test(x);
        if (esLista(l)) {
            const ordenada = /^\s*\d+[.)]/.test(l);
            const items = [];
            while (i < lineas.length && esLista(lineas[i])) items.push(lineas[i++].replace(/^\s*([-*•]|\d+[.)])\s+/, ''));
            const tag = ordenada ? 'ol' : 'ul';
            html.push(`<${tag}>${items.map((it) => `<li>${enLinea(it)}</li>`).join('')}</${tag}>`);
            continue;
        }

        const parrafo = [];
        while (i < lineas.length && lineas[i].trim() && !esLista(lineas[i]) && !/^#{1,4}\s/.test(lineas[i]) && !(lineas[i].includes('|') && /^\s*\|?\s*:?-{2,}/.test(lineas[i + 1] ?? ''))) {
            parrafo.push(enLinea(lineas[i++]));
        }
        html.push(`<p>${parrafo.join('<br>')}</p>`);
    }
    return html.join('');
}
