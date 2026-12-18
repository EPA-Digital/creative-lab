<script setup>
import { nombrePais } from '@/rutas';
import { ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';
import ChatAsistente from '@/Components/Asistente/ChatAsistente.vue';
import HistorialConversaciones from '@/Components/Asistente/HistorialConversaciones.vue';

// Pestaña Asistente (2026-12-04): el chat a pantalla completa con el
// historial de conversaciones de la persona.
const props = defineProps({
    pais: { type: String, required: true },
    conversaciones: { type: Array, default: () => [] },
});

const inicial = Number(new URLSearchParams(window.location.search).get('c')) || null;
const actual = ref(props.conversaciones.some((c) => c.id === inicial) ? inicial : null);
const historial = ref(null);
</script>

<template>
    <Head :title="`Asistente — ${nombrePais(pais)}`" />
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
                    <HistorialConversaciones ref="historial" v-model="actual" :pais="pais" :iniciales="conversaciones" />

                    <section class="import-panel conversacion">
                        <ChatAsistente v-model:conversacion-id="actual" :pais="pais" vista="asistente" @actualizada="historial?.refrescar()" />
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
