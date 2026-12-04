<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { urlPais } from '@/rutas';
import ChatAsistente from '@/Components/Asistente/ChatAsistente.vue';

// Botón flotante + panel lateral del Asistente (2026-12-04), en todas las
// pestañas de un país. Sabe en qué pestaña y mes está la persona. La
// conversación abierta se recuerda mientras dure la pestaña del navegador.
const props = defineProps({
    pais: { type: String, required: true },
    vista: { type: String, default: null },
});

const CLAVE = 'tada-asistente-conversacion';
const leer = () => {
    try {
        return Number(sessionStorage.getItem(CLAVE)) || null;
    } catch {
        return null;
    }
};

const abierto = ref(false);
const conversacionId = ref(leer());
const chat = ref(null);
const mes = computed(() => usePage().props.mes ?? null);

watch(conversacionId, (id) => {
    try {
        id ? sessionStorage.setItem(CLAVE, String(id)) : sessionStorage.removeItem(CLAVE);
    } catch { /* sessionStorage no disponible */ }
});

async function abrir() {
    abierto.value = true;
    await nextTick();
    chat.value?.enfocar();
}

function alTeclear(e) {
    if (e.key === 'Escape') abierto.value = false;
}
</script>

<template>
    <button v-if="!abierto" type="button" class="asistente-fab" title="Asistente" aria-label="Abrir el asistente" @click="abrir">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12Z" />
            <path d="M8.5 11h.01M12 11h.01M15.5 11h.01" />
        </svg>
        <span>Asistente</span>
    </button>

    <aside v-else class="asistente-panel" role="dialog" aria-label="Asistente" @keydown="alTeclear">
        <header class="asistente-cabeza">
            <div>
                <p class="eyebrow mono">IA</p>
                <p class="asistente-titulo">Asistente</p>
            </div>
            <div class="asistente-acciones">
                <button type="button" class="icono-btn" title="Nueva conversación" @click="conversacionId = null">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg>
                </button>
                <Link :href="urlPais(pais, '/asistente') + (conversacionId ? `?c=${conversacionId}` : '')" class="icono-btn" title="Abrir con historial">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h6v6" /><path d="M10 14 21 3" /><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6" /></svg>
                </Link>
                <button type="button" class="icono-btn" title="Cerrar" @click="abierto = false">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12" /></svg>
                </button>
            </div>
        </header>
        <ChatAsistente ref="chat" v-model:conversacion-id="conversacionId" :pais="pais" :vista="vista" :mes="mes" compacto />
    </aside>
</template>

<style scoped>
.asistente-fab {
    position: fixed;
    right: 24px;
    bottom: 24px;
    z-index: 60;
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 11px 16px;
    border: 1px solid var(--amber);
    border-radius: 999px;
    background: var(--amber);
    color: var(--amber-ink);
    font: inherit;
    font-size: 0.85rem;
    font-weight: 600;
    box-shadow: var(--shadow);
    cursor: pointer;
    transition: transform 0.15s ease;
}
.asistente-fab:hover {
    transform: translateY(-2px);
}
.asistente-panel {
    position: fixed;
    top: 12px;
    right: 12px;
    bottom: 12px;
    z-index: 60;
    width: min(440px, calc(100vw - 24px));
    display: flex;
    flex-direction: column;
    padding: 16px 16px 12px;
    border: 1px solid var(--border);
    border-radius: 18px;
    background: var(--surface);
    box-shadow: var(--shadow);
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
.asistente-fab:focus-visible,
.icono-btn:focus-visible {
    outline: 2px solid var(--amber);
    outline-offset: 2px;
}
</style>
