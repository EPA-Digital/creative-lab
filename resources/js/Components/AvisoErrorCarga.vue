<script setup>
import { computed } from 'vue';
import { horaCorta } from '@/errorCarga';

// Aviso de error de una carga: qué pasó, qué hacer y, si aplica, cuándo se
// puede reintentar (2026-12-02). `error` sale de explicarError().
const props = defineProps({
    error: { type: Object, required: true },
    // Date.now() que el padre actualiza -- para la cuenta regresiva.
    ahora: { type: Number, required: true },
    pausaHasta: { type: String, default: null },
    reintentando: { type: Boolean, default: false },
});
defineEmits(['reintentar', 'cerrar']);

const minutosRestantes = computed(() => {
    if (!props.pausaHasta) return 0;
    return Math.max(0, Math.ceil((Date.parse(props.pausaHasta) - props.ahora) / 60000));
});
</script>

<template>
    <div class="aviso-error" role="alert">
        <svg class="aviso-icono" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="12" cy="12" r="9" />
            <path d="M12 7.5v5.5" />
            <path d="M12 16.5h.01" />
        </svg>
        <div class="aviso-cuerpo">
            <p class="aviso-titulo">{{ error.titulo }}</p>
            <p class="aviso-texto">{{ error.mensaje }}</p>
            <p v-if="error.accion" class="aviso-texto"><strong>Qué hacer:</strong> {{ error.accion }}</p>

            <p v-if="minutosRestantes > 0" class="aviso-pausa mono">
                Podrás reintentar a las {{ horaCorta(pausaHasta) }} (en {{ minutosRestantes }} min)
            </p>

            <div class="aviso-acciones">
                <button
                    v-if="error.puedeReintentar"
                    type="button"
                    class="modal-copy-btn"
                    :disabled="minutosRestantes > 0 || reintentando"
                    @click="$emit('reintentar')"
                >
                    {{ reintentando ? 'Reintentando…' : 'Reintentar con el mismo archivo' }}
                </button>
                <button type="button" class="aviso-cerrar" @click="$emit('cerrar')">Cerrar</button>
            </div>

            <details v-if="error.detalle" class="aviso-detalle">
                <summary>Detalle técnico (para el equipo de desarrollo)</summary>
                <code class="mono">{{ error.detalle }}</code>
            </details>
        </div>
    </div>
</template>

<style scoped>
.aviso-error {
    display: flex;
    gap: 12px;
    margin-top: 14px;
    padding: 14px 16px;
    border: 1px solid color-mix(in srgb, var(--coral) 45%, transparent);
    border-radius: 14px;
    background: color-mix(in srgb, var(--coral) 8%, transparent);
    color: var(--text);
}
.aviso-icono {
    flex: none;
    margin-top: 1px;
    color: var(--coral);
}
.aviso-cuerpo {
    min-width: 0;
    flex: 1;
}
.aviso-titulo {
    margin: 0 0 4px;
    font-family: 'Space Grotesk', sans-serif;
    font-size: 15px;
    font-weight: 600;
}
.aviso-texto {
    margin: 0 0 4px;
    font-size: 0.85rem;
    line-height: 1.45;
    color: var(--text-muted);
}
.aviso-texto strong {
    color: var(--text);
    font-weight: 600;
}
.aviso-pausa {
    display: inline-block;
    margin: 6px 0 0;
    padding: 4px 10px;
    border-radius: 999px;
    font-size: 0.72rem;
    background: var(--surface-2);
    color: var(--text);
}
.aviso-acciones {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 10px;
}
.aviso-acciones button:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
.aviso-cerrar {
    border: none;
    background: none;
    padding: 0;
    font-size: 0.78rem;
    color: var(--text-muted);
    cursor: pointer;
}
.aviso-cerrar:hover {
    color: var(--text);
}
.aviso-cerrar:focus-visible,
.aviso-detalle summary:focus-visible {
    outline: 2px solid var(--amber);
    outline-offset: 2px;
}
.aviso-detalle {
    margin-top: 10px;
    font-size: 0.72rem;
    color: var(--text-faint);
}
.aviso-detalle summary {
    cursor: pointer;
}
.aviso-detalle code {
    display: block;
    margin-top: 6px;
    padding: 8px 10px;
    border-radius: 8px;
    background: var(--bg);
    color: var(--text-muted);
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}
</style>
