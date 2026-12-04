<script setup>
import { MINI_POR_VISTA } from '@/Components/Tour/pasos';

// "?" junto al título de cada página con mini-tour (2026-12-07): abre el
// recorrido corto de esa página. El motor vive en app.js.
const vista = window.location.pathname.match(/\/pais\/[^/]+\/([^/?#]+)/)?.[1] ?? null;
const tieneTour = !!MINI_POR_VISTA[vista];

const abrir = () => window.dispatchEvent(new CustomEvent('tada-tour-iniciar', { detail: { tour: 'mini' } }));
</script>

<template>
    <button v-if="tieneTour" type="button" class="boton-ayuda" aria-label="Ver cómo funciona esta página" title="Ver cómo funciona esta página" @click="abrir">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.6M12 17h.01" /></svg>
    </button>
</template>

<style scoped>
.boton-ayuda {
    display: inline-grid;
    place-items: center;
    width: 24px;
    height: 24px;
    margin-left: 10px;
    padding: 0;
    vertical-align: middle;
    border: 1px solid var(--border);
    border-radius: 999px;
    background: none;
    color: var(--text-muted);
    cursor: pointer;
    transition: color 0.15s ease, border-color 0.15s ease;
}
.boton-ayuda:hover {
    color: var(--amber);
    border-color: var(--amber);
}
.boton-ayuda:focus-visible {
    outline: 2px solid var(--amber);
    outline-offset: 2px;
}
</style>
