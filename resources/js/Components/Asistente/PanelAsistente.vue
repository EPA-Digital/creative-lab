<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import ChatAsistente from '@/Components/Asistente/ChatAsistente.vue';
import HistorialConversaciones from '@/Components/Asistente/HistorialConversaciones.vue';
import Escena from '@/Components/Asistente/Escena.vue';
import Monstruo from '@/Components/Asistente/Monstruo.vue';
import { ESCENAS, configurarMonstruos, usarMomento } from '@/Components/Asistente/monstruos';

// Asistente flotante (2026-12-04) en todas las pestañas de un país. El botón
// es un monstruito o una escena según la hora, el día y las festividades
// (diseño del equipo); el
// panel se abre al lado o en pantalla completa con el historial. La
// conversación abierta se recuerda mientras dure la pestaña del navegador.
const props = defineProps({
    pais: { type: String, required: true },
    vista: { type: String, default: null },
});

const CLAVE = 'tada-asistente-conversacion';
const CLAVE_MOMENTO = 'tada-asistente-momento';
const leer = (clave) => {
    try {
        return sessionStorage.getItem(clave);
    } catch {
        return null;
    }
};
const guardar = (clave, valor) => {
    try {
        valor ? sessionStorage.setItem(clave, valor) : sessionStorage.removeItem(clave);
    } catch { /* sessionStorage no disponible */ }
};

const modo = ref('cerrado'); // cerrado | lateral | completa
const conversacionId = ref(Number(leer(CLAVE)) || null);
const chat = ref(null);
const historial = ref(null);
const mes = computed(() => usePage().props.mes ?? null);
const esEpa = computed(() => usePage().props.auth?.user?.rol !== 'cliente');

watch(conversacionId, (id) => guardar(CLAVE, id ? String(id) : null));

// ---- el monstruo (o la escena) del momento y su globito
watch([esEpa, () => props.pais], ([epa, pais]) => configurarMonstruos({ esEpa: epa, pais }), { immediate: true });
const { momento, temporada, escena, monstruo, mensaje, sortear } = usarMomento();
const globo = ref(false);
const cambiando = ref(''); // '' | 'sale' | 'entra'
const encima = ref(false);
const fiesta = ref(false); // easter egg: 5 clics rápidos
let timerGlobo = null;
let timerFiesta = null;
let timerClic = null;

// Al pasar el mouse, algunas escenas cambian (el que se hacía menso se pone a trabajar).
const escenaVisible = computed(() => {
    if (fiesta.value) return 'twerk';
    const e = escena.value;
    return e && encima.value && ESCENAS[e]?.alHover ? ESCENAS[e].alHover : e;
});
const textoGlobo = computed(() => {
    if (fiesta.value) return { etiqueta: 'Modo fiesta', texto: '¡Cinco clics! Ya sabes dónde encontrarme.' };
    const e = escenaVisible.value;
    if (e !== escena.value && ESCENAS[e]?.mensaje) return { etiqueta: ESCENAS[e].etiqueta, texto: ESCENAS[e].mensaje };
    return mensaje.value;
});

function mostrarGlobo(segundos = 5) {
    globo.value = true;
    clearTimeout(timerGlobo);
    if (segundos) timerGlobo = setTimeout(() => (globo.value = false), segundos * 1000);
}

// El globito sale solo cuando cambia el momento o la festividad, no en cada pestaña que se abre.
const claveMomento = computed(() => `${momento.value.id}|${temporada.value?.id ?? ''}`);
function avisarSiCambio() {
    if (leer(CLAVE_MOMENTO) === claveMomento.value) return;
    guardar(CLAVE_MOMENTO, claveMomento.value);
    if (modo.value === 'cerrado') mostrarGlobo();
}
onMounted(avisarSiCambio);
watch(claveMomento, avisarSiCambio);
// Cambia el dibujo: el anterior se va hacia abajo y entra el nuevo.
watch([escena, () => momento.value.id], () => {
    cambiando.value = 'sale';
    setTimeout(() => {
        cambiando.value = 'entra';
        setTimeout(() => (cambiando.value = ''), 700);
    }, 350);
});
onBeforeUnmount(() => {
    clearTimeout(timerGlobo);
    clearTimeout(timerFiesta);
    clearTimeout(timerClic);
});

// ---- abrir / cerrar
async function abrir(nuevo = 'lateral') {
    modo.value = nuevo;
    globo.value = false;
    await nextTick();
    chat.value?.enfocar();
}
// Al cerrar el chat se vuelve a sortear la escena del momento.
function cerrar() {
    modo.value = 'cerrado';
    sortear();
}

// Un clic abre; cinco clics rápidos (equipo EPA) activan el modo fiesta.
let clics = 0;
function alClic() {
    // Un cliente abre al instante; el equipo EPA espera a ver si son varios clics.
    if (!esEpa.value) {
        abrir();
        return;
    }
    clics++;
    clearTimeout(timerClic);
    if (clics >= 5) {
        clics = 0;
        fiesta.value = true;
        mostrarGlobo(5);
        clearTimeout(timerFiesta);
        timerFiesta = setTimeout(() => (fiesta.value = false), 5000);
        return;
    }
    timerClic = setTimeout(() => {
        if (clics) {
            clics = 0;
            abrir();
        }
    }, 300);
}

function alTeclear(e) {
    if (e.key === 'Escape' && modo.value !== 'cerrado') cerrar();
}
onMounted(() => window.addEventListener('keydown', alTeclear));
onBeforeUnmount(() => window.removeEventListener('keydown', alTeclear));
</script>

<template>
    <!-- Del tamaño real de la ventana: el body tiene zoom (ver app.css). -->
    <div class="asistente-raiz">
    <template v-if="modo === 'cerrado'">
        <button
            type="button"
            class="lanzador"
            data-tour="asistente"
            :class="{ 'con-escena': escenaVisible }"
            :aria-label="`Abrir el asistente · ${textoGlobo.etiqueta}`"
            @click="alClic"
            @mouseenter="encima = true; mostrarGlobo(0)"
            @mouseleave="encima = false; globo = false"
            @focus="mostrarGlobo(0)"
            @blur="globo = false"
        >
            <span class="lanzador-cuerpo" :class="cambiando">
                <Escena v-if="escenaVisible" :nombre="escenaVisible" :ancho="150" class="lanzador-escena" />
                <Monstruo v-else :nombre="monstruo.nombre" :accesorio="monstruo.accesorio" :tam="74" animacion="flota" />
            </span>
            <span v-if="!escenaVisible" class="lanzador-sombra" />
        </button>
        <div class="globo" :class="{ visible: globo, 'con-escena': escenaVisible }" role="status">
            <b class="mono">{{ textoGlobo.etiqueta }}</b>{{ textoGlobo.texto }}
        </div>
    </template>

    <div v-else class="capa" :class="modo">
        <HistorialConversaciones v-if="modo === 'completa'" ref="historial" v-model="conversacionId" :pais="pais" class="capa-historial" />
        <aside class="asistente-panel" role="dialog" aria-label="Asistente">
            <header class="asistente-cabeza">
                <div>
                    <p class="eyebrow mono">IA</p>
                    <p class="asistente-titulo">Asistente</p>
                </div>
                <div class="asistente-acciones">
                    <button type="button" class="icono-btn" title="Nueva conversación" @click="conversacionId = null">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg>
                    </button>
                    <button
                        type="button"
                        class="icono-btn"
                        :title="modo === 'completa' ? 'Volver al panel' : 'Pantalla completa con historial'"
                        @click="abrir(modo === 'completa' ? 'lateral' : 'completa')"
                    >
                        <svg v-if="modo === 'completa'" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 14h6v6M20 10h-6V4M14 10l7-7M3 21l7-7" /></svg>
                        <svg v-else width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7" /></svg>
                    </button>
                    <button type="button" class="icono-btn" title="Cerrar" @click="cerrar">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12" /></svg>
                    </button>
                </div>
            </header>
            <ChatAsistente
                ref="chat"
                v-model:conversacion-id="conversacionId"
                :pais="pais"
                :vista="vista"
                :mes="mes"
                :compacto="modo === 'lateral'"
                @actualizada="historial?.refrescar()"
            />
        </aside>
    </div>
    </div>
</template>

<style scoped>
/* El body tiene zoom: un position:fixed con inset 0 no cubre la ventana.
   Esta raíz mide la ventana real y todo se posiciona dentro de ella. */
.asistente-raiz {
    position: fixed;
    left: 0;
    top: 0;
    z-index: 60;
    width: calc(100vw / var(--zoom-factor, 1));
    height: calc(100vh / var(--zoom-factor, 1));
    pointer-events: none;
}

/* ---------- botón: el monstruo del momento ---------- */
.lanzador {
    position: absolute;
    pointer-events: auto;
    right: 28px;
    bottom: 22px;
    z-index: 60;
    width: 78px;
    padding: 0;
    border: none;
    background: none;
    cursor: pointer;
}
.lanzador.con-escena {
    width: auto;
    bottom: 18px;
}
.lanzador-cuerpo {
    display: block;
}
.lanzador-escena :deep(svg) {
    border: 1px solid var(--border);
    box-shadow: var(--shadow);
}
.lanzador.con-escena:hover .lanzador-escena :deep(svg) {
    border-color: var(--amber);
}
.lanzador:not(.con-escena):hover .lanzador-cuerpo :deep(svg) {
    animation: lanzador-saludo 0.45s ease-in-out infinite alternate;
    transform-origin: 50% 90%;
}
.lanzador-cuerpo.entra {
    animation: lanzador-entra 0.6s cubic-bezier(0.3, 1.4, 0.5, 1) both;
}
.lanzador-cuerpo.sale {
    animation: lanzador-sale 0.35s ease-in both;
}
.lanzador-sombra {
    display: block;
    width: 48px;
    height: 8px;
    margin: 2px auto 0;
    border-radius: 50%;
    background: var(--amber);
    opacity: 0.5;
}
.lanzador:focus-visible {
    outline: 2px solid var(--amber);
    outline-offset: 4px;
    border-radius: 12px;
}
.globo {
    position: absolute;
    right: 112px;
    bottom: 66px;
    z-index: 60;
    max-width: 240px;
    padding: 8px 12px;
    border: 1px solid var(--border);
    border-radius: 12px 12px 2px 12px;
    background: var(--surface);
    box-shadow: var(--shadow);
    color: var(--text);
    font-size: 13px;
    line-height: 1.4;
    opacity: 0;
    transform: translateY(6px);
    transition: opacity 0.25s ease, transform 0.25s ease;
    pointer-events: none;
}
.globo b {
    display: block;
    margin-bottom: 2px;
    font-size: 11px;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: var(--amber);
}
.globo.con-escena {
    right: 190px;
    bottom: 60px;
}
.globo.visible {
    opacity: 1;
    transform: none;
}
@keyframes lanzador-saludo {
    from { transform: rotate(-9deg); }
    to { transform: rotate(9deg); }
}
@keyframes lanzador-entra {
    0% { transform: translateY(60px) scale(0.6); opacity: 0; }
    70% { transform: translateY(-8px) scale(1.05); opacity: 1; }
    100% { transform: none; }
}
@keyframes lanzador-sale {
    to { transform: translateY(60px) scale(0.6); opacity: 0; }
}

/* ---------- panel lateral / pantalla completa ---------- */
.capa {
    position: absolute;
    inset: 0;
    z-index: 60;
    pointer-events: none;
}
.capa.completa {
    display: grid;
    grid-template-columns: 216px 1fr;
    gap: 24px;
    padding: 24px;
    background: var(--bg);
    pointer-events: auto;
}
.capa-historial {
    pointer-events: auto;
}
.asistente-panel {
    pointer-events: auto;
    display: flex;
    flex-direction: column;
    min-height: 0;
    padding: 16px 16px 12px;
    border: 1px solid var(--border);
    border-radius: 18px;
    background: var(--surface);
    box-shadow: var(--shadow);
}
.capa.lateral .asistente-panel {
    position: absolute;
    top: 12px;
    right: 12px;
    bottom: 12px;
    width: min(440px, calc(100vw - 24px));
}
.capa.completa .asistente-panel :deep(.chat) {
    width: 100%;
    max-width: 820px;
    margin: 0 auto;
}
.asistente-cabeza {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    padding-bottom: 12px;
    border-bottom: 1px solid var(--border);
}
.eyebrow {
    margin: 0 0 2px;
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--amber);
}
.asistente-titulo {
    margin: 0;
    font-family: 'Space Grotesk', sans-serif;
    font-size: 16px;
    font-weight: 600;
}
.asistente-acciones {
    display: flex;
    gap: 6px;
}
.icono-btn {
    width: 32px;
    height: 32px;
    display: grid;
    place-items: center;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: none;
    color: var(--text-muted);
    cursor: pointer;
    transition: color 0.15s ease, border-color 0.15s ease;
}
.icono-btn:hover {
    color: var(--text);
    border-color: var(--amber);
}
.icono-btn:focus-visible {
    outline: 2px solid var(--amber);
    outline-offset: 2px;
}
@media (max-width: 800px) {
    .capa.completa {
        grid-template-columns: 1fr;
    }
    .capa-historial {
        display: none;
    }
}
@media (prefers-reduced-motion: reduce) {
    .lanzador-cuerpo,
    .lanzador:not(.con-escena):hover .lanzador-cuerpo :deep(svg),
    .globo {
        animation: none !important;
        transition: none !important;
    }
}
</style>
