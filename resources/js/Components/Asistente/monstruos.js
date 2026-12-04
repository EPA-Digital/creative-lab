import { computed, reactive } from 'vue';
import { ACCESORIOS, ESCENAS, MONSTRUOS, TEMPORADAS, filtrarTemporadas, gorro, svgEscena, temporadaActual } from '@/Components/Asistente/escenas';

// Monstruitos del Asistente (2026-12-04, diseño del equipo:
// asistente-epa-completo.html). El botón muestra un monstruo o una escena
// según la hora del día, el día de la semana y las festividades; dentro del
// chat cada monstruo tiene un papel (escucha, piensa, responde).
//
// Quién ve qué:
// - Festividades solo de México (Grito, Revolución, Buen Fin…): el equipo
//   EPA, o quien esté viendo México. Las universales (Navidad, Año Nuevo,
//   San Valentín, Halloween…) las ve todo el mundo.
// - Un cliente lee textos sobre sus creativos (nada de pacing ni budget) y
//   no ve las escenas internas (chisme con RH, el easter egg).

export { ESCENAS, svgEscena };

export const svgMonstruo = (nombre, accesorio = '') => (MONSTRUOS[nombre] ?? MONSTRUOS.gotita) + (accesorio ? ACCESORIOS[accesorio] ?? '' : '') + gorro(nombre);

// ---------------------------------------------------------------- momentos

// El primero que coincide gana. dias: 0 = domingo … 6 = sábado.
// escena: una escena o una lista (null en la lista = monstruo + accesorio).
export const MOMENTOS = [
    {
        id: 'domingo-f1', dias: [0], desde: '06:00', hasta: '16:00', escena: 'viendoF1', etiqueta: 'Domingo de carrera',
        mensaje: 'Domingo de F1. ¿Seguro que quieres ver el pacing hoy?',
        cliente: 'Domingo de carrera. Si quieres, te cuento cómo van tus creativos.',
    },
    {
        id: 'sabado', dias: [6], desde: '07:00', hasta: '20:00', escena: ['nadando', 'bici', 'corriendo', 'yoga'], etiqueta: 'Sábado',
        mensaje: 'Es sábado: los monstruos están entrenando. Las campañas siguen corriendo.',
        cliente: 'Es sábado: los monstruos están entrenando, tus creativos siguen corriendo.',
    },
    {
        id: 'viernes', dias: [5], desde: '16:00', hasta: '23:59', escena: ['antro', 'dj', 'karaoke'], etiqueta: 'Viernes',
        mensaje: '¡Ya es viernes! Revisa el pacing y vámonos.',
        cliente: '¡Ya es viernes! ¿Vemos qué creativos funcionaron mejor esta semana?',
    },
    {
        id: 'manana', desde: '06:00', hasta: '10:00', monstruo: 'rojo', accesorio: 'cafe', etiqueta: 'Buenos días',
        mensaje: '¡Buenos días! ¿Vemos cómo amaneció el gasto?',
        cliente: '¡Buenos días! ¿Vemos cómo van tus creativos?',
    },
    {
        id: 'foco', desde: '10:00', hasta: '13:30', monstruo: 'verde', accesorio: 'laptop', escena: ['menso', 'tiktok', null], etiqueta: 'Modo foco',
        mensaje: 'Modo foco: pregúntame por alertas u optimizaciones.',
        cliente: 'Modo foco: pregúntame por el mejor creativo o compara dos meses.',
    },
    {
        id: 'lunch', desde: '13:30', hasta: '15:30', monstruo: 'peludo', accesorio: 'taco', etiqueta: 'Hora del lunch',
        mensaje: '¡Hora del lunch! Pregunta rápido y a comer.',
        cliente: '¡Hora del lunch! Pregunta rápido y a comer.',
    },
    {
        id: 'sobremesa', desde: '15:30', hasta: '16:30', escena: ['panzon', 'tiktok'], etiqueta: 'Sobremesa',
        mensaje: 'Modo panzón: el taco pegó duro. Pregúntame algo para despertar.',
        cliente: 'Modo panzón: el taco pegó duro. Pregúntame algo de tus creativos para despertar.',
    },
    {
        id: 'tarde', desde: '16:30', hasta: '18:00', monstruo: 'libros', accesorio: 'grafica', escena: ['chisme', null], etiqueta: 'Revisión de la tarde',
        mensaje: '¿Revisamos cómo va el día vs el ideal?',
        cliente: '¿Revisamos cómo van tus creativos contra el mes pasado?',
    },
    {
        id: 'cierre', desde: '18:00', hasta: '20:00', escena: ['corriendo', 'bici', 'nadando', 'yoga'], etiqueta: 'Hora de moverse',
        mensaje: 'Ya casi acaba el día. Los monstruos ya se fueron a entrenar.',
        cliente: 'Ya casi acaba el día. Los monstruos se fueron a entrenar, pero aquí sigo para tus creativos.',
    },
    {
        id: 'noche', desde: '20:00', hasta: '06:00', monstruo: 'peludoDormido', accesorio: 'luna', escena: ['videojuego', 'jugandoF1', 'dormido'], etiqueta: 'Fuera de horario',
        mensaje: 'Modo noche: aquí sigo, pero ve a descansar.',
        cliente: 'Modo noche: aquí sigo, pero ve a descansar.',
    },
];

// ---------------------------------------------------------------- festividades

// Universales: las ve todo el mundo. El resto son de México.
const UNIVERSALES = ['inocentes', 'nochebuena', 'anio-nuevo', 'reyes', 'navidad', 'san-valentin', 'amor', 'semana-santa', 'trabajo', 'padre', 'halloween'];

// Lo que lee un cliente en cada festividad (sin pacing ni budget).
const TEMPORADA_CLIENTE = {
    inocentes: 'Inocente palomita: tus creativos siguen ahí. Ya que estás, ¿vemos cómo van?',
    nochebuena: '¡Feliz Navidad! Hoy los monstruos descansan (más o menos).',
    'anio-nuevo': '¡Feliz año nuevo! Que vengan muchos creativos ganadores.',
    reyes: 'Día de Reyes: al que le salga el muñeco, paga los tamales.',
    'guadalupe-reyes': 'Arrancó el maratón Guadalupe-Reyes. Hidrátate (con ponche).',
    posadas: '¡Ya es posada! Tus creativos pueden esperar a que rompan la piñata.',
    navidad: 'Jo jo jo. ¿Vemos tus mejores creativos antes de las vacaciones?',
    'cuesta-enero': 'Último tramo del Guadalupe-Reyes. Ya casi llega la rosca.',
    candelaria: 'Día de la Candelaria: hoy se pagan los tamales.',
    constitucion: 'Fin de semana largo por la Constitución. ¿Vemos tus creativos antes de irte?',
    'san-valentin': 'Feliz día del amor y la amistad. ¿Cuál de tus creativos es el más querido?',
    amor: 'Mes del amor y la amistad. ¿Vemos qué creativos enamoran más?',
    bandera: 'Día de la Bandera. ¡Saludos!',
    juarez: 'Fin de semana largo por Benito Juárez. ¿Vemos tus creativos antes de irte?',
    nino: '¡Feliz Día del Niño! Hoy se vale romper la piñata.',
    'semana-santa': 'Vacaciones de Semana Santa. Tus creativos no se van a la playa, tú sí.',
    trabajo: 'Día del Trabajo: hoy se descansa (los creativos no).',
    madres: '¡Feliz 10 de mayo! Ya le hablaste a tu mamá, ¿verdad?',
    maestro: 'Feliz Día del Maestro.',
    padre: 'Día del Padre: carne asada y, si quieres, un vistazo a tus creativos.',
    verano: 'Vacaciones de verano. Aquí sigo si quieres ver tus creativos.',
    grito: '¡Viva México! Hoy toca pozole y grito.',
    patrias: '¡Viva México! ¿Vemos tus creativos del mes patrio?',
    halloween: '¡Dulce o truco! ¿Cuál de tus creativos da más miedo?',
    muertos: 'Día de Muertos: ponle su ofrenda a tu mejor creativo.',
    revolucion: 'Día de la Revolución: tierra, libertad y fin de semana largo.',
    'buen-fin': 'Buen Fin: es buen momento para ver qué creativos están vendiendo más.',
};

// Escenas con su propio texto: lo que lee un cliente.
const ESCENA_CLIENTE = {
    panzon: 'Modo panzón: el taco pegó duro. Pregúntame algo de tus creativos para despertar.',
    tuki: 'Ahorita puro tuki tuki. Pero si quieres, vemos tus creativos.',
    karaoke: '¿Una más y luego vemos tus creativos?',
    menso: 'Modo foco… más o menos.',
    concentrado: '¡Ah! Sí, aquí, súper concentrado. ¿En qué te ayudo?',
    tiktok: 'Nomás un video más y te ayudo con tus creativos.',
};

// Escenas que un cliente no ve (bromas internas del equipo).
const SOLO_EPA = ['chisme', 'twerk'];

// ---------------------------------------------------------------- estado compartido

const parametro = (k) => {
    try {
        return new URLSearchParams(window.location.search).get(k);
    } catch {
        return null;
    }
};

const aMin = (s) => {
    const [h, m] = s.split(':').map(Number);
    return h * 60 + m;
};
const enRango = (min, desde, hasta) => {
    const a = aMin(desde);
    const b = aMin(hasta);
    return a <= b ? min >= a && min < b : min >= a || min < b;
};

// Hora local del navegador (Ecuador y Perú van una hora adelante de CDMX).
// Para probar: ?momento=lunch, ?fecha=2026-09-15, ?temporada=grito, ?escena=antro.
export function momentoActual(fecha = new Date()) {
    const porId = MOMENTOS.find((m) => m.id === parametro('momento'));
    if (porId) return porId;
    const min = fecha.getHours() * 60 + fecha.getMinutes();
    const dia = fecha.getDay();
    return MOMENTOS.find((m) => (!m.dias || m.dias.includes(dia)) && enRango(min, m.desde, m.hasta)) ?? MOMENTOS.at(-1);
}

// Un solo estado para el botón y el chat: así muestran la misma escena.
const estado = reactive({ momento: momentoActual(), temporada: null, escena: null, deTemporada: false, esEpa: true, pais: null, dia: '' });

const permitida = (nombre) => nombre === null || (ESCENAS[nombre] && (estado.esEpa || !SOLO_EPA.includes(nombre)));

/** Vuelve a elegir la escena (al cambiar el momento o al cerrar el chat). */
export function sortear() {
    estado.momento = momentoActual();
    estado.temporada = temporadaActual();
    const forzada = parametro('escena');
    if (forzada && ESCENAS[forzada]) {
        estado.escena = forzada;
        estado.deTemporada = false;

        return;
    }
    const t = estado.temporada;
    estado.deTemporada = !!(t?.escenas && Math.random() < (t.probabilidad ?? 0.5));
    const m = estado.momento;
    const lista = (estado.deTemporada ? t.escenas : Array.isArray(m.escena) ? m.escena : m.escena ? [m.escena] : []).filter(permitida);
    estado.escena = lista.length ? lista[Math.floor(Math.random() * lista.length)] : null;
}

/** Quién está viendo: cambia las festividades y los textos. */
export function configurarMonstruos({ esEpa, pais }) {
    if (estado.esEpa === esEpa && estado.pais === pais && estado.dia) return;
    estado.esEpa = esEpa;
    estado.pais = pais;
    filtrarTemporadas((t) => esEpa || pais === 'mexico' || UNIVERSALES.includes(t.id));
    estado.dia = new Date().toDateString();
    sortear();
}

// Revisa cada minuto si cambió el momento o el día (una sola vez para toda la app).
let reloj = null;
function iniciarReloj() {
    if (reloj || typeof window === 'undefined') return;
    reloj = setInterval(() => {
        const hoy = new Date().toDateString();
        if (momentoActual().id !== estado.momento.id || hoy !== estado.dia) {
            estado.dia = hoy;
            sortear();
        }
    }, 60 * 1000);
}

/** El momento, la escena y el texto que toca, compartidos por el botón y el chat. */
export function usarMomento() {
    iniciarReloj();

    const mensaje = computed(() => {
        const m = estado.momento;
        const t = estado.temporada;
        const e = estado.escena;
        const esc = e ? ESCENAS[e] : null;
        if (esc?.mensaje) {
            return { etiqueta: esc.etiqueta || m.etiqueta, texto: estado.esEpa ? esc.mensaje : (ESCENA_CLIENTE[e] ?? m.cliente) };
        }
        if (t && (estado.deTemporada || (e && t.escenas?.includes(e)))) {
            return { etiqueta: t.etiqueta, texto: estado.esEpa ? t.mensaje : (TEMPORADA_CLIENTE[t.id] ?? m.cliente) };
        }

        return { etiqueta: m.etiqueta, texto: estado.esEpa ? m.mensaje : m.cliente };
    });

    return {
        momento: computed(() => estado.momento),
        temporada: computed(() => estado.temporada),
        escena: computed(() => estado.escena),
        // Cuando el momento no tiene monstruo propio (sábado, viernes…) y no salió escena.
        monstruo: computed(() => ({ nombre: estado.momento.monstruo ?? 'gotita', accesorio: estado.momento.accesorio ?? '' })),
        mensaje,
        sortear,
    };
}

// ---------------------------------------------------------------- dentro del chat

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
