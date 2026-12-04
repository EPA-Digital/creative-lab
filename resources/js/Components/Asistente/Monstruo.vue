<script setup>
import { computed } from 'vue';
import { svgMonstruo, usarMomento } from '@/Components/Asistente/monstruos';

// Un monstruito del Asistente (2026-12-04). `animacion`: '' | 'flota' | 'brinca'.
const props = defineProps({
    nombre: { type: String, required: true },
    accesorio: { type: String, default: '' },
    tam: { type: Number, default: 32 },
    animacion: { type: String, default: '' },
});

// En festividades lleva gorro (Santa, sombrero, flor…).
const { temporada } = usarMomento();

// SVG propio de monstruos.js (nunca texto de usuarios): seguro para v-html.
const dibujo = computed(() => {
    void temporada.value; // se vuelve a dibujar si cambia la festividad
    return svgMonstruo(props.nombre, props.accesorio);
});
</script>

<template>
    <span class="monstruo" :class="animacion" :style="{ width: `${tam}px`, height: `${tam}px` }" aria-hidden="true">
        <svg viewBox="0 0 60 60" :width="tam" :height="tam" v-html="dibujo" />
    </span>
</template>

<!-- Sin scoped: las clases viven dentro del SVG que entra por v-html. -->
<style>
.monstruo {
    display: inline-block;
    flex: none;
    line-height: 0;
}
.monstruo svg {
    display: block;
    overflow: visible;
}
.monstruo.flota svg {
    animation: monstruo-flota 2.4s ease-in-out infinite;
    animation-delay: var(--retraso, 0s);
}
.monstruo.brinca svg {
    animation: monstruo-brinca 0.5s ease-out 2;
}
.monstruo .vapor {
    animation: monstruo-vapor 2s ease-in-out infinite;
}
.monstruo .vapor + .vapor {
    animation-delay: 0.7s;
}
.monstruo .zz {
    animation: monstruo-zz 2.4s ease-in-out infinite;
}
.monstruo .zz + .zz {
    animation-delay: 1.2s;
}
.monstruo .conf {
    animation: monstruo-confeti 1.2s ease-in-out infinite alternate;
    transform-box: fill-box;
    transform-origin: center;
}
.monstruo .latido {
    animation: monstruo-latido 0.8s ease-in-out infinite;
    transform-box: fill-box;
    transform-origin: center;
}
@keyframes monstruo-latido {
    30% { transform: scale(1.25); }
}
@keyframes monstruo-flota {
    50% { transform: translateY(-5px); }
}
@keyframes monstruo-brinca {
    40% { transform: translateY(-14px); }
}
@keyframes monstruo-vapor {
    0% { opacity: 0; transform: translateY(0); }
    50% { opacity: 0.9; }
    100% { opacity: 0; transform: translateY(-6px); }
}
@keyframes monstruo-zz {
    0% { opacity: 0; transform: translate(0, 0); }
    50% { opacity: 1; }
    100% { opacity: 0; transform: translate(4px, -8px); }
}
@keyframes monstruo-confeti {
    0% { transform: translateY(-4px) rotate(0); }
    100% { transform: translateY(6px) rotate(180deg); }
}
@media (prefers-reduced-motion: reduce) {
    .monstruo svg,
    .monstruo svg * {
        animation: none !important;
    }
}
</style>
