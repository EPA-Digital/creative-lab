<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import ChatAsistente from '@/Components/Asistente/ChatAsistente.vue';
import HistorialConversaciones from '@/Components/Asistente/HistorialConversaciones.vue';
import Monstruo from '@/Components/Asistente/Monstruo.vue';
import { usarMomento } from '@/Components/Asistente/monstruos';

// Asistente flotante (2026-12-04) en todas las pestañas de un país. El botón
// es un monstruito que cambia según la hora del día (diseño del equipo); el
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

// ---- el monstruo del momento y su globito
const momento = usarMomento();
const globo = ref(false);
const cambiando = ref(''); // '' | 'sale' | 'entra'
let timerGlobo = null;
const textoGlobo = computed(() => (esEpa.value ? momento.value.mensaje : momento.value.cliente));

function mostrarGlobo(segundos = 5) {
    globo.value = true;
    clearTimeout(timerGlobo);
    if (segundos) timerGlobo = setTimeout(() => (globo.value = false), segundos * 1000);
}

// El globito sale solo cuando cambia el momento, no en cada pestaña que se abre.
function avisarSiCambio() {
    if (leer(CLAVE_MOMENTO) === momento.value.id) return;
    guardar(CLAVE_MOMENTO, momento.value.id);
    if (modo.value === 'cerrado') mostrarGlobo();
}
onMounted(avisarSiCambio);
watch(() => momento.value.id, () => {
    cambiando.value = 'sale';
    setTimeout(() => {
        cambiando.value = 'entra';
        setTimeout(() => (cambiando.value = ''), 700);
    }, 350);
    avisarSiCambio();
});
onBeforeUnmount(() => clearTimeout(timerGlobo));

// ---- abrir / cerrar
async function abrir(nuevo = 'lateral') {
    modo.value = nuevo;
    globo.value = false;
    await nextTick();
    chat.value?.enfocar();
}
const cerrar = () => (modo.value = 'cerrado');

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
            :aria-label="`Abrir el asistente · ${momento.etiqueta}`"
            @click="abrir()"
            @mouseenter="mostrarGlobo(0)"
            @mouseleave="globo = false"
            @focus="mostrarGlobo(0)"
            @blur="globo = false"
        >
            <span class="lanzador-cuerpo" :class="cambiando">
                <Monstruo :nombre="momento.monstruo" :accesorio="momento.accesorio" :tam="74" animacion="flota" />
            </span>
            <span class="lanzador-sombra" />
        </button>
        <div class="globo" :class="{ visible: globo }" role="status">
            <b class="mono">{{ momento.etiqueta }}</b>{{ textoGlobo }}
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
.lanzador-cuerpo {
    display: block;
}
.lanzador:hover .lanzador-cuerpo :deep(svg) {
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
    .lanzador:hover .lanzador-cuerpo :deep(svg),
    .globo {
        animation: none !important;
        transition: none !important;
    }
}
</style>
