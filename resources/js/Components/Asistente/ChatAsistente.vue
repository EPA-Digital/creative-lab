<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { cargarConversacion, markdown, preguntar } from '@/asistente';
import CreativosAsistente from '@/Components/Asistente/CreativosAsistente.vue';
import Escena from '@/Components/Asistente/Escena.vue';
import Monstruo from '@/Components/Asistente/Monstruo.vue';
import { CREW, PAPEL, PREGUNTAS_CLIENTE, PREGUNTAS_EPA, configurarMonstruos, usarMomento } from '@/Components/Asistente/monstruos';

// Conversación con el Asistente (2026-12-04). La usan el panel flotante y la
// pestaña Asistente. `conversacionId` (v-model) es la conversación abierta;
// null = una nueva.
const props = defineProps({
    pais: { type: String, required: true },
    conversacionId: { type: Number, default: null },
    vista: { type: String, default: null },
    mes: { type: String, default: null },
    compacto: { type: Boolean, default: false },
});
const emit = defineEmits(['update:conversacionId', 'actualizada']);

const esEpa = computed(() => usePage().props.auth?.user?.rol !== 'cliente');
// Sin llave de Anthropic responde el modo básico (reglas, sin IA).
const conIa = computed(() => !!usePage().props.asistenteConIa);
// Monstruitos (2026-12-04): la escena del momento (la misma del botón) o el
// monstruo del momento encabezan la bienvenida; a un cliente solo se le
// sugieren preguntas de creativos.
configurarMonstruos({ esEpa: esEpa.value, pais: props.pais });
const { escena, monstruo, mensaje } = usarMomento();
const sugerencias = computed(() => (esEpa.value ? PREGUNTAS_EPA : PREGUNTAS_CLIENTE));
// El del momento va primero y más grande (el dormido de noche cuenta como el peludo).
const crew = computed(() => {
    const propio = monstruo.value;
    const actual = propio.nombre === 'peludoDormido' ? 'peludo' : propio.nombre;
    return [actual, ...CREW.filter((n) => n !== actual)].map((n) => ({
        nombre: n === actual ? propio.nombre : n,
        accesorio: n === actual ? propio.accesorio : '',
        actual: n === actual,
    }));
});
const escribiendo = ref(false);

const mensajes = ref([]);
const entrada = ref('');
const enviando = ref(false);
const cargandoHistorial = ref(false);
const error = ref('');
const lista = ref(null);
const campo = ref(null);
let actual = props.conversacionId;
let controlador = null;

async function bajar() {
    await nextTick();
    if (lista.value) lista.value.scrollTop = lista.value.scrollHeight;
}

async function abrir(id) {
    actual = id;
    error.value = '';
    mensajes.value = [];
    if (!id) return;
    cargandoHistorial.value = true;
    try {
        const data = await cargarConversacion(props.pais, id);
        if (actual !== id) return;
        mensajes.value = data.mensajes.map((m) => ({ rol: m.rol, texto: m.texto, creativos: m.creativos ?? [] }));
        bajar();
    } catch (e) {
        if (e.response?.status === 404) {
            // Ya no existe (se borró): se empieza una nueva sin aviso.
            actual = null;
            emit('update:conversacionId', null);
        } else {
            error.value = 'No se pudo abrir la conversación.';
        }
    } finally {
        cargandoHistorial.value = false;
    }
}

watch(() => props.conversacionId, (id) => {
    if (id !== actual) abrir(id);
}, { immediate: true });

async function enviar(texto = entrada.value) {
    const pregunta = texto.trim();
    if (!pregunta || enviando.value) return;
    entrada.value = '';
    error.value = '';
    enviando.value = true;
    mensajes.value.push({ rol: 'user', texto: pregunta });
    const respuesta = { rol: 'assistant', texto: '', pendiente: true, consulta: 'Pensando…' };
    mensajes.value.push(respuesta);
    const r = mensajes.value[mensajes.value.length - 1];
    bajar();

    controlador = new AbortController();
    try {
        await preguntar({
            pais: props.pais,
            pregunta,
            conversacionId: actual,
            vista: props.vista,
            mes: props.mes,
            senal: controlador.signal,
            alEvento: (evento, datos) => {
                if (evento === 'conversacion' && datos.id !== actual) {
                    actual = datos.id;
                    emit('update:conversacionId', datos.id);
                } else if (evento === 'consulta') {
                    r.consulta = `${datos.etiqueta}…`;
                } else if (evento === 'texto') {
                    r.texto += datos.texto;
                    r.consulta = null;
                } else if (evento === 'fin') {
                    r.texto = datos.texto;
                    r.creativos = datos.creativos ?? [];
                    r.pendiente = false;
                    r.nuevo = true;
                    emit('actualizada');
                }
                bajar();
            },
        });
    } catch (e) {
        if (e.name === 'AbortError') {
            r.texto = r.texto || '_(Detuviste la respuesta.)_';
        } else {
            mensajes.value.splice(mensajes.value.indexOf(r), 1);
            error.value = e.message;
            entrada.value = pregunta;
        }
    } finally {
        r.pendiente = false;
        r.consulta = null;
        enviando.value = false;
        controlador = null;
        nextTick(() => campo.value?.focus());
    }
}

function detener() {
    controlador?.abort();
}

function alTeclear(e) {
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
        e.preventDefault();
        enviar();
    }
}

defineExpose({ enfocar: () => campo.value?.focus() });
</script>

<template>
    <div class="chat" :class="{ compacto }">
        <div ref="lista" class="chat-lista" aria-live="polite">
            <p v-if="cargandoHistorial" class="chat-vacio">Cargando conversación…</p>

            <div v-else-if="!mensajes.length" class="chat-bienvenida">
                <Escena v-if="escena" :nombre="escena" :ancho="compacto ? 300 : 340" class="escena-bienvenida" />
                <div v-else class="crew">
                    <Monstruo
                        v-for="(m, k) in crew"
                        :key="m.nombre"
                        :nombre="m.nombre"
                        :accesorio="m.accesorio"
                        :tam="(compacto ? 48 : 64) * (m.actual ? 1.25 : 1)"
                        animacion="flota"
                        :style="{ '--retraso': `${k * 0.25}s` }"
                    />
                </div>
                <span class="momento mono">{{ mensaje.etiqueta }}</span>
                <p class="chat-bienvenida-titulo">¿Qué quieres saber?</p>
                <p class="chat-bienvenida-texto">
                    {{ mensaje.texto }}<br>
                    {{ esEpa ? 'Pregunta por creativos, cargas de datos, venta real, control de gasto o el historial de cambios.' : 'Pregunta por tus creativos: cuáles funcionan mejor, cómo van contra el mes anterior o cómo le fue a uno en particular.' }}
                </p>
                <div class="chat-sugerencias">
                    <button v-for="s in sugerencias" :key="s.texto" type="button" class="chat-sugerencia" @click="enviar(s.texto)">
                        <Monstruo :nombre="s.monstruo" :tam="26" />
                        <span>{{ s.texto }}</span>
                    </button>
                </div>
            </div>

            <template v-for="(m, i) in mensajes" :key="i">
                <div v-if="m.rol === 'user'" class="msg msg-usuario">{{ m.texto }}</div>
                <div v-else class="msg msg-asistente">
                    <!-- Pensando: el de los libros con su laptop. -->
                    <Monstruo v-if="m.pendiente && !m.texto" :nombre="PAPEL.pensando" accesorio="laptop" :tam="34" animacion="flota" class="msg-avatar" />
                    <Monstruo v-else :nombre="PAPEL.responde" :tam="32" :animacion="m.nuevo ? 'brinca' : ''" class="msg-avatar" />
                    <div class="msg-contenido">
                        <p v-if="m.consulta && !m.texto" class="msg-estado mono">
                            <span class="punto" />{{ m.consulta === 'Pensando…' ? 'Buscando en los datos del dashboard…' : m.consulta }}
                        </p>
                        <div v-if="m.texto" class="md" v-html="markdown(m.texto)" />
                        <CreativosAsistente v-if="m.creativos?.length" :creativos="m.creativos" />
                        <p v-if="m.pendiente && m.texto && m.consulta" class="msg-estado mono"><span class="punto" />{{ m.consulta }}</p>
                    </div>
                </div>
            </template>
        </div>

        <p v-if="error" class="chat-error" role="alert">{{ error }}</p>

        <div class="entrada-zona" :class="{ escribiendo }">
        <!-- El rojo se asoma por detrás de la caja mientras escribes. -->
        <Monstruo :nombre="PAPEL.escuchando" :tam="42" class="asoma" />
        <form class="chat-entrada" @submit.prevent="enviar()">
            <textarea
                ref="campo"
                v-model="entrada"
                rows="1"
                maxlength="2000"
                placeholder="Escribe tu pregunta…"
                aria-label="Pregunta para el asistente"
                @keydown="alTeclear"
                @focus="escribiendo = true"
                @blur="escribiendo = false"
            />
            <button v-if="enviando" type="button" class="chat-btn" title="Detener" @click="detener">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="7" y="7" width="10" height="10" rx="2" /></svg>
            </button>
            <button v-else type="submit" class="chat-btn primario" :disabled="!entrada.trim()" title="Enviar">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5" /><path d="m5 12 7-7 7 7" /></svg>
            </button>
        </form>
        </div>
        <p class="chat-nota">
            {{ conIa ? 'Responde con los datos del dashboard. Revisa las cifras importantes en su pestaña.' : 'Modo básico (sin IA): entiende preguntas sobre rankings, resúmenes del mes y creativos por nombre.' }}
        </p>
    </div>
</template>

<style scoped>
.chat {
    display: flex;
    flex-direction: column;
    min-height: 0;
    height: 100%;
}
.chat-lista {
    flex: 1;
    min-height: 0;
    overflow-y: auto;
    padding: 18px 4px 12px;
    display: flex;
    flex-direction: column;
    gap: 14px;
}
.chat-vacio {
    margin: auto;
    color: var(--text-muted);
    font-size: 0.85rem;
}
.chat-bienvenida {
    margin: auto 0;
    padding: 8px 4px;
}
.chat-bienvenida-titulo {
    margin: 0 0 6px;
    font-family: 'Space Grotesk', sans-serif;
    font-size: 20px;
    font-weight: 600;
}
.chat-bienvenida-texto {
    margin: 0 0 16px;
    font-size: 0.85rem;
    line-height: 1.5;
    color: var(--text-muted);
}
.chat-sugerencias {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.chat-sugerencia {
    text-align: left;
    padding: 10px 12px;
    border: 1px solid var(--border);
    border-radius: 10px;
    background: var(--surface-2);
    color: var(--text);
    font: inherit;
    font-size: 0.82rem;
    cursor: pointer;
    transition: border-color 0.15s ease;
}
.chat-sugerencia:hover {
    border-color: var(--amber);
}
.msg {
    font-size: 0.87rem;
    line-height: 1.55;
    overflow-wrap: anywhere;
}
.msg-usuario {
    align-self: flex-end;
    max-width: 85%;
    padding: 9px 13px;
    border-radius: 14px 14px 4px 14px;
    background: color-mix(in srgb, var(--amber) 16%, transparent);
    white-space: pre-wrap;
}
.msg-asistente {
    align-self: stretch;
}
.msg-estado {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0;
    font-size: 0.72rem;
    color: var(--text-muted);
}
.punto {
    width: 7px;
    height: 7px;
    border-radius: 999px;
    background: var(--amber);
    animation: latido 1.1s ease-in-out infinite;
}
@keyframes latido {
    50% { opacity: 0.25; }
}
.md :deep(p) {
    margin: 0 0 8px;
}
.md :deep(p:last-child) {
    margin-bottom: 0;
}
.md :deep(.md-titulo) {
    font-family: 'Space Grotesk', sans-serif;
    font-weight: 600;
    margin-top: 4px;
}
.md :deep(ul),
.md :deep(ol) {
    margin: 0 0 8px;
    padding-left: 20px;
}
.md :deep(li) {
    margin: 2px 0;
}
.md :deep(code) {
    font-family: 'JetBrains Mono', monospace;
    font-size: 0.8em;
    padding: 1px 5px;
    border-radius: 5px;
    background: var(--surface-2);
}
.md :deep(.md-tabla) {
    overflow-x: auto;
    margin: 4px 0 10px;
}
.md :deep(table) {
    border-collapse: collapse;
    font-size: 0.8rem;
    min-width: 100%;
}
.md :deep(th) {
    text-align: left;
    font-size: 0.66rem;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--text-faint);
    font-weight: 600;
    padding: 6px 10px 6px 0;
    border-bottom: 1px solid var(--border);
    white-space: nowrap;
}
/* Los montos no se parten en dos líneas ("$375.3 / 0"). */
.md :deep(td:not(:first-child)) {
    white-space: nowrap;
}
.md :deep(td) {
    padding: 7px 10px 7px 0;
    border-bottom: 1px solid var(--border);
    font-variant-numeric: tabular-nums;
}
.chat-error {
    margin: 0 0 8px;
    font-size: 0.8rem;
    color: var(--coral);
}
.chat-entrada {
    display: flex;
    align-items: flex-end;
    gap: 8px;
    padding: 8px;
    border: 1px solid var(--border);
    border-radius: 14px;
    background: var(--bg);
    transition: border-color 0.15s ease;
}
.chat-entrada:focus-within {
    border-color: var(--amber);
}
.chat-entrada textarea {
    flex: 1;
    resize: none;
    border: none;
    outline: none;
    background: transparent;
    color: var(--text);
    font: inherit;
    font-size: 0.87rem;
    line-height: 1.45;
    max-height: 140px;
    field-sizing: content;
    padding: 6px 4px;
}
.chat-entrada textarea::placeholder {
    color: var(--text-faint);
}
.chat-btn {
    flex: none;
    width: 34px;
    height: 34px;
    display: grid;
    place-items: center;
    border: 1px solid var(--border);
    border-radius: 10px;
    background: var(--surface-2);
    color: var(--text);
    cursor: pointer;
    transition: background 0.15s ease, border-color 0.15s ease;
}
.chat-btn.primario {
    border-color: var(--amber);
    background: var(--amber);
    color: var(--amber-ink);
}
.chat-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
.chat-btn:focus-visible,
.chat-sugerencia:focus-visible {
    outline: 2px solid var(--amber);
    outline-offset: 2px;
}
.chat-nota {
    margin: 6px 2px 0;
    font-size: 0.68rem;
    color: var(--text-faint);
}
.escena-bienvenida {
    max-width: 100%;
    margin-bottom: 16px;
}
.escena-bienvenida :deep(svg) {
    max-width: 100%;
    height: auto;
    border: 1px solid var(--border);
}
.crew {
    display: flex;
    align-items: flex-end;
    gap: 8px;
    margin-bottom: 16px;
}
.momento {
    display: inline-flex;
    margin-bottom: 10px;
    padding: 3px 10px;
    border-radius: 999px;
    font-size: 0.7rem;
    background: color-mix(in srgb, var(--amber) 16%, transparent);
    color: var(--amber);
}
.chat-sugerencia {
    display: flex;
    align-items: center;
    gap: 10px;
}
.msg-asistente {
    display: flex;
    gap: 10px;
    align-items: flex-start;
}
.msg-avatar {
    margin-top: 2px;
}
.msg-contenido {
    min-width: 0;
    flex: 1;
}
.entrada-zona {
    position: relative;
}
.entrada-zona .chat-entrada {
    position: relative;
    z-index: 1;
}
.asoma {
    position: absolute;
    right: 56px;
    top: -32px;
    z-index: 0;
    transform: translateY(28px);
    transition: transform 0.3s cubic-bezier(0.3, 1.5, 0.5, 1);
    pointer-events: none;
}
.entrada-zona.escribiendo .asoma {
    transform: none;
}
@media (prefers-reduced-motion: reduce) {
    .asoma {
        transition: none;
    }
}
</style>
