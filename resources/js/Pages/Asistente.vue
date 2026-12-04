<script setup>
import { nombrePais } from '@/rutas';
import { ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';
import ChatAsistente from '@/Components/Asistente/ChatAsistente.vue';
import { eliminarConversacion, listarConversaciones } from '@/asistente';

// Pestaña Asistente (2026-12-04): el chat a pantalla completa con el
// historial de conversaciones de la persona.
const props = defineProps({
    pais: { type: String, required: true },
    conversaciones: { type: Array, default: () => [] },
});

const lista = ref(props.conversaciones);
const inicial = Number(new URLSearchParams(window.location.search).get('c')) || null;
const actual = ref(lista.value.some((c) => c.id === inicial) ? inicial : null);
const borrando = ref(null);
const error = ref('');

async function refrescar() {
    try {
        lista.value = await listarConversaciones(props.pais);
    } catch { /* la lista se actualiza en la próxima respuesta */ }
}

async function borrar(c) {
    if (borrando.value !== c.id) {
        borrando.value = c.id;
        return;
    }
    error.value = '';
    try {
        await eliminarConversacion(props.pais, c.id);
        lista.value = lista.value.filter((x) => x.id !== c.id);
        if (actual.value === c.id) actual.value = null;
    } catch {
        error.value = 'No se pudo borrar la conversación.';
    } finally {
        borrando.value = null;
    }
}

const fecha = (iso) => (iso ? new Date(iso).toLocaleDateString('es-MX', { day: 'numeric', month: 'short' }) : '');
</script>

<template>
    <Head title="Asistente" />
    <DashboardLayout :pais="pais" vista-activa="asistente">
        <div class="page">
            <div class="page-inner">
                <header class="header">
                    <div>
                        <p class="eyebrow mono">{{ nombrePais(pais) }}</p>
                        <h1 class="title">Asistente</h1>
                        <p class="subtitle">Pregunta en lenguaje natural; responde con los datos del dashboard.</p>
                    </div>
                </header>

                <div class="asistente-grid">
                    <section class="historial">
                        <button type="button" class="btn-primary nueva" @click="actual = null">Nueva conversación</button>
                        <p v-if="!lista.length" class="cols-hint">Tus conversaciones aparecerán aquí.</p>
                        <ul class="historial-lista">
                            <li v-for="c in lista" :key="c.id" class="historial-item" :class="{ activo: c.id === actual }">
                                <button type="button" class="historial-abrir" @click="actual = c.id; borrando = null">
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

                    <section class="import-panel conversacion">
                        <ChatAsistente v-model:conversacion-id="actual" :pais="pais" vista="asistente" @actualizada="refrescar" />
                    </section>
                </div>
            </div>
        </div>
    </DashboardLayout>
</template>

<style scoped>
.page {
    padding: 32px 32px 32px;
}
.page-inner {
    max-width: 1200px;
    margin: 0 auto;
}
.header {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    margin-bottom: 24px;
}
.eyebrow {
    margin: 0 0 6px;
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--amber);
}
.title {
    margin: 0;
    font-family: 'Space Grotesk', sans-serif;
    font-size: 28px;
    font-weight: 700;
}
.subtitle {
    margin: 6px 0 0;
    font-size: 0.85rem;
    color: var(--text-muted);
}
.asistente-grid {
    display: grid;
    grid-template-columns: 260px 1fr;
    gap: 18px;
    height: calc(100vh / var(--zoom-factor) - 190px);
    min-height: 420px;
}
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
.conversacion {
    display: flex;
    flex-direction: column;
    min-height: 0;
    margin: 0;
    padding: 4px 20px 14px;
}
.conversacion :deep(.chat) {
    max-width: 820px;
    width: 100%;
    margin: 0 auto;
}
@media (max-width: 800px) {
    .asistente-grid {
        grid-template-columns: 1fr;
        height: auto;
    }
    .conversacion {
        height: calc(100vh / var(--zoom-factor) - 160px);
    }
}
</style>
