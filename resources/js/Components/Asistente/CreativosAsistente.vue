<script setup>
import { onBeforeUnmount, ref, watch } from 'vue';

// Creativos que menciona una respuesta del Asistente, con su imagen
// (2026-12-04). Clic = la imagen en grande.
defineProps({
    creativos: { type: Array, required: true },
});

const abierto = ref(null);
const fallidas = ref(new Set());

const marcarFallida = (id) => {
    fallidas.value = new Set([...fallidas.value, id]);
};
// Métricas principales con que respondió la consulta (del periodo preguntado).
const METRICAS = [
    { clave: 'cac', label: 'CAC', tipo: 'dinero' },
    { clave: 'nc', label: 'NC', tipo: 'entero' },
    { clave: 'gasto', label: 'Gasto', tipo: 'dinero' },
    { clave: 'ordenes', label: 'Órdenes', tipo: 'entero' },
    { clave: 'cpo', label: 'CPO', tipo: 'dinero' },
    { clave: 'installs', label: 'Installs', tipo: 'entero' },
    { clave: 'cpi', label: 'CPI', tipo: 'dinero' },
    { clave: 'ctr', label: 'CTR', tipo: 'pct' },
];
const formato = (v, tipo) => {
    if (tipo === 'entero') return Math.round(v).toLocaleString('es-MX');
    if (tipo === 'pct') return `${v.toLocaleString('es-MX', { maximumFractionDigits: 2 })}%`;
    return `$${v.toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
};
const metricas = (c, maximo = Infinity) => METRICAS
    .filter((m) => typeof c.metricas?.[m.clave] === 'number')
    .slice(0, maximo)
    .map((m) => ({ ...m, valor: formato(c.metricas[m.clave], m.tipo) }));

const subtitulo = (c) => [c.plataforma ? c.plataforma.charAt(0).toUpperCase() + c.plataforma.slice(1) : null, c.funnel].filter(Boolean).join(' · ');

function alTeclear(e) {
    if (e.key === 'Escape') abierto.value = null;
}
watch(abierto, (c) => (c ? window.addEventListener('keydown', alTeclear) : window.removeEventListener('keydown', alTeclear)));
onBeforeUnmount(() => window.removeEventListener('keydown', alTeclear));
</script>

<template>
    <div class="adjuntos" role="list" aria-label="Creativos mencionados">
        <button v-for="c in creativos" :key="c.id" type="button" role="listitem" class="adjunto" :title="c.nombre || c.arte" @click="abierto = c">
            <span class="adjunto-imagen">
                <img v-if="c.imagen && !fallidas.has(c.id)" :src="c.imagen" :alt="c.arte" loading="lazy" @error="marcarFallida(c.id)" />
                <svg v-else width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2" /><circle cx="9" cy="10" r="2" /><path d="m21 16-5-5-9 9" /></svg>
                <span v-if="c.esVideo" class="adjunto-video mono">Video</span>
            </span>
            <span class="adjunto-arte">{{ c.arte }}</span>
            <span class="adjunto-sub mono">{{ subtitulo(c) }}</span>
            <span v-if="metricas(c).length" class="adjunto-metricas">
                <span v-for="m in metricas(c, 3)" :key="m.clave" class="adjunto-metrica">
                    <span class="mono">{{ m.label }}</span><b>{{ m.valor }}</b>
                </span>
            </span>
        </button>
    </div>

    <Teleport to="body">
        <div v-if="abierto" class="modal-overlay" @click.self="abierto = null">
            <div class="visor" role="dialog" :aria-label="abierto.arte">
                <button type="button" class="visor-cerrar" title="Cerrar" @click="abierto = null">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12" /></svg>
                </button>
                <div class="visor-imagen">
                    <img v-if="abierto.imagen && !fallidas.has(abierto.id)" :src="abierto.imagen" :alt="abierto.arte" />
                    <p v-else class="visor-sin">Este creativo no tiene imagen guardada.</p>
                </div>
                <div class="visor-pie">
                    <p class="visor-arte">{{ abierto.arte }}</p>
                    <p class="visor-sub mono">{{ [subtitulo(abierto), abierto.formato, abierto.esVideo ? 'Video (se muestra la miniatura)' : null].filter(Boolean).join(' · ') }}</p>
                    <p v-if="abierto.nombre && abierto.nombre !== abierto.arte" class="visor-nombre mono">{{ abierto.nombre }}</p>
                    <div v-if="metricas(abierto).length" class="visor-metricas">
                        <div v-for="m in metricas(abierto)" :key="m.clave" class="visor-metrica">
                            <span class="mono">{{ m.label }}</span>
                            <b>{{ m.valor }}</b>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>

<style scoped>
.adjuntos {
    display: flex;
    gap: 10px;
    margin-top: 12px;
    overflow-x: auto;
    padding-bottom: 4px;
}
.adjunto {
    flex: none;
    width: 128px;
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding: 6px;
    border: 1px solid var(--border);
    border-radius: 12px;
    background: var(--surface-2);
    color: var(--text);
    text-align: left;
    font: inherit;
    cursor: pointer;
    transition: border-color 0.15s ease, transform 0.15s ease;
}
.adjunto:hover {
    border-color: var(--amber);
    transform: translateY(-2px);
}
.adjunto:focus-visible,
.visor-cerrar:focus-visible {
    outline: 2px solid var(--amber);
    outline-offset: 2px;
}
.adjunto-imagen {
    position: relative;
    height: 96px;
    display: grid;
    place-items: center;
    overflow: hidden;
    border-radius: 8px;
    background: var(--bg);
    color: var(--text-faint);
}
.adjunto-imagen img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}
.adjunto-video {
    position: absolute;
    left: 6px;
    bottom: 6px;
    padding: 1px 6px;
    border-radius: 999px;
    font-size: 0.6rem;
    background: var(--surface);
    color: var(--text);
}
.adjunto-arte {
    font-size: 0.72rem;
    font-weight: 600;
    line-height: 1.3;
    overflow: hidden;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow-wrap: anywhere;
}
.adjunto-sub {
    font-size: 0.62rem;
    color: var(--text-muted);
}
.adjunto-metricas {
    display: flex;
    flex-direction: column;
    gap: 2px;
    margin-top: 2px;
    padding-top: 6px;
    border-top: 1px solid var(--border);
}
.adjunto-metrica {
    display: flex;
    justify-content: space-between;
    gap: 6px;
    font-size: 0.7rem;
}
.adjunto-metrica .mono {
    font-size: 0.6rem;
    color: var(--text-faint);
    text-transform: uppercase;
    letter-spacing: 0.05em;
}
.adjunto-metrica b {
    font-family: 'Space Grotesk', sans-serif;
    font-weight: 600;
}
.visor-metricas {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(104px, 1fr));
    gap: 8px;
    margin-top: 12px;
}
.visor-metrica {
    display: flex;
    flex-direction: column;
    gap: 2px;
    padding: 8px 10px;
    border-radius: 10px;
    background: var(--surface-2);
}
.visor-metrica .mono {
    font-size: 0.62rem;
    color: var(--text-faint);
    text-transform: uppercase;
    letter-spacing: 0.05em;
}
.visor-metrica b {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 1.05rem;
    font-weight: 600;
}
.visor {
    position: relative;
    width: min(720px, 100%);
    max-height: calc(88vh / var(--zoom-factor));
    display: flex;
    flex-direction: column;
    overflow: hidden;
    border: 1px solid var(--border);
    border-radius: 18px;
    background: var(--surface);
    box-shadow: var(--shadow);
}
.visor-cerrar {
    position: absolute;
    top: 12px;
    right: 12px;
    z-index: 2;
    width: 34px;
    height: 34px;
    display: grid;
    place-items: center;
    border: none;
    border-radius: 999px;
    background: var(--surface-2);
    color: var(--text);
    cursor: pointer;
}
.visor-imagen {
    flex: 1;
    min-height: 0;
    display: grid;
    place-items: center;
    background: var(--bg);
}
.visor-imagen img {
    max-width: 100%;
    max-height: calc(70vh / var(--zoom-factor));
    object-fit: contain;
}
.visor-sin {
    margin: 48px 0;
    font-size: 0.85rem;
    color: var(--text-muted);
}
.visor-pie {
    padding: 14px 18px 16px;
    border-top: 1px solid var(--border);
}
.visor-arte {
    margin: 0 0 4px;
    font-family: 'Space Grotesk', sans-serif;
    font-size: 16px;
    font-weight: 600;
    overflow-wrap: anywhere;
}
.visor-sub,
.visor-nombre {
    margin: 0;
    font-size: 0.72rem;
    color: var(--text-muted);
    overflow-wrap: anywhere;
}
.visor-nombre {
    margin-top: 4px;
    color: var(--text-faint);
}
</style>
