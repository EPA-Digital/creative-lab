import { onBeforeUnmount, onMounted, ref } from 'vue';

// Monstruitos del Asistente (2026-12-04, diseño del equipo: asistente-epa.html).
// El monstruo del botón cambia según la hora del día; dentro del chat cada
// uno tiene un papel (escucha, piensa, responde).
//
// Son SVG propios (constantes de este archivo): se insertan con v-html sin
// riesgo porque nunca llevan texto de nadie.

const ojo = (x, y, r = 6, p = '#111') => `<circle cx="${x}" cy="${y}" r="${r}" fill="#fff"/><circle cx="${x + 1}" cy="${y}" r="${r * 0.45}" fill="${p}"/>`;

export const MONSTRUOS = {
    rojo: '<path d="M11 30a19 19 0 0 1 38 0" fill="none" stroke="#444" stroke-width="3.5"/><rect x="14" y="20" width="32" height="32" rx="7" fill="#e8432e"/><rect x="8" y="26" width="8" height="13" rx="3" fill="#333"/><rect x="44" y="26" width="8" height="13" rx="3" fill="#333"/><circle cx="30" cy="32" r="8" fill="#fff"/><circle cx="30" cy="32" r="4" fill="#1aa3a3"/><circle cx="30" cy="32" r="1.8" fill="#111"/><path d="M22 42q8 7 16 0z" fill="#7a1a10"/>',
    peludo: `<path d="M15 24q-6-10 0-16q0 8 6 12z" fill="#f08a24"/><path d="M45 24q6-10 0-16q0 8-6 12z" fill="#f08a24"/><circle cx="30" cy="35" r="17" fill="#3aa8d8" stroke="#3aa8d8" stroke-width="5" stroke-dasharray="2 2.5"/>${ojo(24, 30, 5.5)}${ojo(36, 30, 5.5)}<path d="M21 40q9 10 18 0z" fill="#8a1d2c"/>`,
    peludoDormido: '<path d="M15 24q-6-10 0-16q0 8 6 12z" fill="#f08a24"/><path d="M45 24q6-10 0-16q0 8-6 12z" fill="#f08a24"/><circle cx="30" cy="35" r="17" fill="#3aa8d8" stroke="#3aa8d8" stroke-width="5" stroke-dasharray="2 2.5"/><path d="M20 31q4 3 8 0M32 31q4 3 8 0" stroke="#111" stroke-width="2" fill="none"/><ellipse cx="30" cy="42" rx="3" ry="2" fill="#8a1d2c"/>',
    verde: '<path d="M17 30L2 18 6 29 0 35 17 40z" fill="#2f8a64"/><path d="M43 30L58 18 54 29 60 35 43 40z" fill="#2f8a64"/><rect x="15" y="19" width="30" height="32" rx="7" fill="#4fc79a"/><circle cx="24" cy="31" r="5.5" fill="none" stroke="#111" stroke-width="2"/><circle cx="36" cy="31" r="5.5" fill="none" stroke="#111" stroke-width="2"/><path d="M21 31q3-3 6 0M33 31q3-3 6 0" stroke="#111" stroke-width="1.6" fill="none"/><path d="M23 41q7 7 14 0z" fill="#8a1d2c"/><circle cx="19" cy="38" r="2" fill="#f28b9b"/><circle cx="41" cy="38" r="2" fill="#f28b9b"/>',
    gotita: '<path d="M30 14q-3-8 4-10" stroke="#f0a020" stroke-width="2" fill="none"/><circle cx="35" cy="4" r="2.8" fill="#e8432e"/><path d="M30 14C42 26 46 34 46 40a16 16 0 0 1-32 0C14 34 18 26 30 14z" fill="#f5c542"/><circle cx="25" cy="36" r="2.4" fill="#111"/><circle cx="35" cy="36" r="2.4" fill="#111"/><circle cx="21" cy="41" r="2.2" fill="#f28b9b"/><circle cx="39" cy="41" r="2.2" fill="#f28b9b"/><path d="M25 42q5 5 10 0z" fill="#8a1d2c"/><path d="M30 47l1.2 2.5 2.7.3-2 1.8.6 2.7-2.5-1.4-2.5 1.4.6-2.7-2-1.8 2.7-.3z" fill="#fff"/>',
    libros: `<rect x="18" y="4" width="6" height="22" rx="1" fill="#2f6fd6"/><rect x="24" y="2" width="6" height="24" rx="1" fill="#6b8a6e"/><rect x="30" y="5" width="6" height="21" rx="1" fill="#3f84e8"/><rect x="36" y="7" width="6" height="19" rx="1" fill="#2559b0"/><circle cx="30" cy="38" r="15" fill="#2f6fd6" stroke="#2f6fd6" stroke-width="5" stroke-dasharray="2 2.5"/>${ojo(24, 35, 6, '#1a5fb4')}${ojo(37, 35, 6, '#1a5fb4')}<circle cx="24" cy="35" r="6.5" fill="none" stroke="#111" stroke-width="1.6"/><circle cx="37" cy="35" r="6.5" fill="none" stroke="#111" stroke-width="1.6"/><path d="M24 44q6 6 12 0z" fill="#8a1d2c"/>`,
};

// Accesorios que se dibujan encima del monstruo.
export const ACCESORIOS = {
    cafe: '<rect x="44" y="40" width="11" height="12" rx="2" fill="#fff"/><path d="M55 43q4 0 4 3t-4 3" fill="none" stroke="#fff" stroke-width="1.8"/><rect x="44" y="40" width="11" height="3" fill="#7b4a2a"/><path class="vapor" d="M47 37q-2-3 0-5" stroke="#bbb" stroke-width="1.4" fill="none"/><path class="vapor" d="M52 37q-2-3 0-5" stroke="#bbb" stroke-width="1.4" fill="none"/>',
    taco: '<path d="M40 54a10 10 0 0 1 20 0z" fill="#f2c14e"/><path d="M42 50q2-3 4 0t4 0 4 0 4 0" stroke="#4caf50" stroke-width="2.2" fill="none"/><circle cx="47" cy="48" r="1.6" fill="#e8432e"/><circle cx="53" cy="48" r="1.6" fill="#e8432e"/>',
    laptop: '<rect x="38" y="40" width="20" height="13" rx="1.5" fill="#2a2a2a" stroke="#666" stroke-width="1.2"/><rect x="41" y="44" width="10" height="1.6" fill="#4fc79a"/><rect x="41" y="47.5" width="13" height="1.6" fill="#3f63ff"/><rect x="35" y="53" width="26" height="2.5" rx="1" fill="#666"/>',
    luna: '<path d="M50 2a8 8 0 1 0 8 11a6.5 6.5 0 1 1-8-11z" fill="#f5e08a"/><text class="zz" x="44" y="20" font-size="7" fill="#9fb3ff" font-family="sans-serif">z</text><text class="zz" x="48" y="14" font-size="9" fill="#9fb3ff" font-family="sans-serif">z</text>',
    confeti: '<rect class="conf" x="6" y="6" width="3" height="5" fill="#e8432e"/><rect class="conf" x="50" y="4" width="3" height="5" fill="#4fc79a"/><rect class="conf" x="2" y="22" width="3" height="5" fill="#f5c542"/><rect class="conf" x="55" y="20" width="3" height="5" fill="#3f84e8"/><rect class="conf" x="12" y="0" width="3" height="5" fill="#f08a24"/>',
    grafica: '<rect x="44" y="38" width="15" height="15" rx="2" fill="#fff"/><rect x="46.5" y="46" width="2.5" height="5" fill="#3f63ff"/><rect x="50.5" y="43" width="2.5" height="8" fill="#4fc79a"/><rect x="54.5" y="40.5" width="2.5" height="10.5" fill="#e8432e"/>',
};

export const svgMonstruo = (nombre, accesorio = '') => (MONSTRUOS[nombre] ?? MONSTRUOS.gotita) + (accesorio ? ACCESORIOS[accesorio] ?? '' : '');

// Momentos del día: el primero que coincide gana. dias: 0 = domingo … 6 = sábado.
// `mensaje` es para EPA; `cliente` para clientes (solo hablan de creativos).
export const MOMENTOS = [
    {
        id: 'viernes', dias: [5], desde: '16:00', hasta: '20:00', monstruo: 'gotita', accesorio: 'confeti', etiqueta: 'Viernes',
        mensaje: '¡Ya es viernes! Revisemos el pacing antes del fin de semana.',
        cliente: '¡Ya es viernes! ¿Vemos qué creativos funcionaron mejor esta semana?',
    },
    {
        id: 'manana', desde: '06:00', hasta: '10:00', monstruo: 'rojo', accesorio: 'cafe', etiqueta: 'Buenos días',
        mensaje: '¡Buenos días! ¿Vemos cómo amaneció el gasto?',
        cliente: '¡Buenos días! ¿Vemos cómo van tus creativos?',
    },
    {
        id: 'foco', desde: '10:00', hasta: '13:30', monstruo: 'verde', accesorio: 'laptop', etiqueta: 'Modo foco',
        mensaje: 'Modo foco: pregúntame por alertas u optimizaciones.',
        cliente: 'Modo foco: pregúntame por el mejor creativo o compara dos meses.',
    },
    {
        id: 'lunch', desde: '13:30', hasta: '15:30', monstruo: 'peludo', accesorio: 'taco', etiqueta: 'Hora del lunch',
        mensaje: '¡Hora del lunch! Pregunta rápido y a comer.',
        cliente: '¡Hora del lunch! Pregunta rápido y a comer.',
    },
    {
        id: 'tarde', desde: '15:30', hasta: '18:00', monstruo: 'libros', accesorio: 'grafica', etiqueta: 'Revisión de la tarde',
        mensaje: '¿Revisamos cómo va el día vs el ideal?',
        cliente: '¿Revisamos cómo van tus creativos contra el mes pasado?',
    },
    {
        id: 'cierre', desde: '18:00', hasta: '20:00', monstruo: 'gotita', accesorio: '', etiqueta: 'Cierre del día',
        mensaje: 'Cierre del día: te armo el resumen si quieres.',
        cliente: 'Cierre del día: te armo el resumen de tus creativos si quieres.',
    },
    {
        id: 'noche', desde: '20:00', hasta: '06:00', monstruo: 'peludoDormido', accesorio: 'luna', etiqueta: 'Fuera de horario',
        mensaje: 'Ya es tarde. Aquí sigo si necesitas algo, pero ve a descansar.',
        cliente: 'Ya es tarde. Aquí sigo si necesitas algo, pero ve a descansar.',
    },
];

// Sugerencias del estado vacío, cada una con su "experto".
export const PREGUNTAS_EPA = [
    { monstruo: 'verde', texto: '¿Qué alertas de control de gasto hay hoy?' },
    { monstruo: 'libros', texto: '¿Cómo quedaron las últimas cargas de datos?' },
    { monstruo: 'gotita', texto: 'Resumen del último mes por plataforma y funnel' },
];
export const PREGUNTAS_CLIENTE = [
    { monstruo: 'verde', texto: '¿Cuál fue el mejor creativo del último mes por CAC?' },
    { monstruo: 'libros', texto: 'Compara el CAC y los NC de este mes contra el mes anterior' },
    { monstruo: 'gotita', texto: '¿Qué creativos de Conversion tienen el CAC más alto?' },
];

// Papeles fijos dentro del chat.
export const PAPEL = { escuchando: 'rojo', pensando: 'libros', responde: 'gotita', historialVacio: 'peludoDormido' };
export const CREW = ['rojo', 'peludo', 'verde', 'gotita', 'libros'];

const aMin = (s) => {
    const [h, m] = s.split(':').map(Number);
    return h * 60 + m;
};
const enRango = (min, desde, hasta) => {
    const a = aMin(desde);
    const b = aMin(hasta);
    return a <= b ? min >= a && min < b : min >= a || min < b;
};

// Hora local del navegador: cada quien ve el monstruo de SU hora (Ecuador y
// Perú van una hora adelante de CDMX). `?momento=lunch` lo fuerza, para probar.
export function momentoActual(fecha = new Date()) {
    let forzado = null;
    try {
        forzado = new URLSearchParams(window.location.search).get('momento');
    } catch { /* sin window */ }
    const porId = MOMENTOS.find((m) => m.id === forzado);
    if (porId) return porId;

    const min = fecha.getHours() * 60 + fecha.getMinutes();
    const dia = fecha.getDay();
    return MOMENTOS.find((m) => (!m.dias || m.dias.includes(dia)) && enRango(min, m.desde, m.hasta)) ?? MOMENTOS.at(-1);
}

// El momento del día, revisado cada minuto (el monstruo cambia solo).
export function usarMomento() {
    const momento = ref(momentoActual());
    let reloj = null;
    onMounted(() => {
        reloj = setInterval(() => {
            const nuevo = momentoActual();
            if (nuevo.id !== momento.value.id) momento.value = nuevo;
        }, 60 * 1000);
    });
    onBeforeUnmount(() => clearInterval(reloj));

    return momento;
}
