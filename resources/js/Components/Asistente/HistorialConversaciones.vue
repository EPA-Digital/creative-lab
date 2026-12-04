<script setup>
import { nextTick, onMounted, ref } from 'vue';
import Monstruo from '@/Components/Asistente/Monstruo.vue';
import { PAPEL } from '@/Components/Asistente/monstruos';
import { eliminarConversacion, listarConversaciones } from '@/asistente';

// Historial de conversaciones del Asistente (2026-12-04): la pestaña
// Asistente y el panel en pantalla completa. v-model = la conversación abierta.
const props = defineProps({
    pais: { type: String, required: true },
    modelValue: { type: Number, default: null },
    iniciales: { type: Array, default: null },
});
const emit = defineEmits(['update:modelValue']);

const lista = ref(props.iniciales ?? []);
const borrando = ref(null);
const error = ref('');

async function refrescar() {
    try {
        lista.value = await listarConversaciones(props.pais);
    } catch { /* la lista se actualiza en la próxima respuesta */ }
}
onMounted(() => {
    if (!props.iniciales) refrescar();
});

async function borrar(c) {
    if (borrando.value !== c.id) {
        borrando.value = c.id;
        return;
    }
    error.value = '';
    try {
        await eliminarConversacion(props.pais, c.id);
        lista.value = lista.value.filter((x) => x.id !== c.id);
        if (props.modelValue === c.id) emit('update:modelValue', null);
    } catch {
        error.value = 'No se pudo borrar la conversación.';
    } finally {
        borrando.value = null;
    }
}

// Elegir la que ya está abierta la vuelve a cargar (antes no hacía nada).
async function elegir(c) {
    borrando.value = null;
    if (c.id === props.modelValue) {
        emit('update:modelValue', null);
        await nextTick();
    }
    emit('update:modelValue', c.id);
}

const fecha = (iso) => (iso ? new Date(iso).toLocaleDateString('es-MX', { day: 'numeric', month: 'short' }) : '');

defineExpose({ refrescar, tiene: (id) => lista.value.some((c) => c.id === id) });
</script>

<template>
    <section class="historial">
        <button type="button" class="btn-primary nueva" @click="emit('update:modelValue', null)">Nueva conversación</button>
        <div v-if="!lista.length" class="historial-vacio">
            <Monstruo :nombre="PAPEL.historialVacio" accesorio="luna" :tam="70" animacion="flota" />
            <p>Tus conversaciones aparecerán aquí.</p>
        </div>
        <ul class="historial-lista">
            <li v-for="c in lista" :key="c.id" class="historial-item" :class="{ activo: c.id === modelValue }">
                <button type="button" class="historial-abrir" @click="elegir(c)">
                    <span class="historial-titulo">{{ c.titulo }}</span>
                    <span class="historial-fecha mono">{{ fecha(c.actualizada) }}</span>
                </button>
                <button
                    type="button"
                    class="historial-borrar"
                    :class="{ confirmar: borrando === c.id }"
                    :title="borrando === c.id ? 'Confirmar' : 'Borrar'"
                    @click="borrar(c)"
                >
                    <template v-if="borrando === c.id">¿Borrar?</template>
                    <svg v-else width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3" /></svg>
                </button>
            </li>
        </ul>
        <p v-if="error" class="historial-error">{{ error }}</p>
    </section>
</template>

<style scoped>
.historial {
    display: flex;
    flex-direction: column;
    min-height: 0;
}
.nueva {
    width: 100%;
    margin-bottom: 14px;
}
.historial-lista {
    list-style: none;
    margin: 0;
    padding: 0;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 4px;
}
.historial-item {
    display: flex;
    align-items: center;
    border: 1px solid transparent;
    border-radius: 10px;
    transition: border-color 0.15s ease, background 0.15s ease;
}
.historial-item:hover {
    background: var(--surface);
}
.historial-item.activo {
    border-color: var(--amber);
    background: var(--surface);
}
.historial-abrir {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
    padding: 9px 10px;
    border: none;
    background: none;
    color: var(--text);
    text-align: left;
    font: inherit;
    cursor: pointer;
}
.historial-titulo {
    font-size: 0.82rem;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.historial-fecha {
    font-size: 0.66rem;
    color: var(--text-faint);
}
.historial-borrar {
    flex: none;
    margin-right: 6px;
    padding: 4px 6px;
    border: 1px solid transparent;
    border-radius: 6px;
    background: none;
    color: var(--text-faint);
    font: inherit;
    font-size: 0.7rem;
    cursor: pointer;
    opacity: 0;
    transition: opacity 0.15s ease, color 0.15s ease;
}
.historial-item:hover .historial-borrar,
.historial-item.activo .historial-borrar,
.historial-borrar:focus-visible,
.historial-borrar.confirmar {
    opacity: 1;
}
.historial-borrar:hover,
.historial-borrar.confirmar {
    color: var(--coral);
    border-color: var(--coral);
}
.historial-abrir:focus-visible,
.historial-borrar:focus-visible {
    outline: 2px solid var(--amber);
    outline-offset: 2px;
}
.historial-error {
    margin: 8px 0 0;
    font-size: 0.78rem;
    color: var(--coral);
}
.historial-vacio {
    margin-top: 48px;
    text-align: center;
    color: var(--text-muted);
    font-size: 0.82rem;
}
.historial-vacio p {
    margin: 10px 0 0;
}
</style>
