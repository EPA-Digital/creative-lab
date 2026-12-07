<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';
import BotonAyuda from '@/Components/Tour/BotonAyuda.vue';
import FiltroDropdown from '@/Components/FiltroDropdown.vue';
import { mensajeDeError, notificar } from '@/avisos';
import { nombrePais, urlPais } from '@/rutas';

// Timeline por país (2026-12-07, pedido explícito): los eventos que explican
// por qué se movieron los números (feriados, ley seca, promos, cambios de
// presupuesto…) sobre la inversión y las órdenes Paid de cada día, las mismas
// de Weekly. Vistas Mes y Lista; Año y Semana llegan después.
const props = defineProps({
    pais: { type: String, required: true },
    mes: { type: String, required: true },
    categorias: { type: Array, required: true },
    impactos: { type: Array, required: true },
    plataformas: { type: Array, required: true },
    puedeEditar: { type: Boolean, default: false },
});

const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
const DIAS = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
const COLOR_IMPACTO = { positivo: 'mint', negativo: 'coral', neutro: 'text-muted', sin: 'text-faint' };

const categoria = (k) => props.categorias.find((c) => c.key === k) ?? { key: k, label: k, color: 'text-muted' };
const impacto = (k) => props.impactos.find((i) => i.key === k)?.label ?? k;
const pad = (n) => String(n).padStart(2, '0');
const iso = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const fecha = (s) => new Date(`${s}T12:00:00`);
const dinero = (v) => `$${Math.round(v).toLocaleString('es-MX')}`;
const entero = (v) => Math.round(v).toLocaleString('es-MX');
const fechaCorta = (s) => {
    const d = fecha(s);
    return `${d.getDate()} ${MESES[d.getMonth()].slice(0, 3)}`;
};
const rango = (e) => (e.desde === e.hasta ? fechaCorta(e.desde) : `${fechaCorta(e.desde)} – ${fechaCorta(e.hasta)}`);
const hoy = iso(new Date());

// ---------------------------------------------------------------- periodo y vista
const vista = ref('mes'); // mes | lista
const periodo = ref(props.mes); // YYYY-MM
const anio = computed(() => Number(periodo.value.slice(0, 4)));
const mesNum = computed(() => Number(periodo.value.slice(5, 7)));
const etiquetaPeriodo = computed(() => (vista.value === 'mes' ? `${MESES[mesNum.value - 1]} ${anio.value}` : String(anio.value)));
const rangoActual = computed(() => {
    if (vista.value === 'lista') return { desde: `${anio.value}-01-01`, hasta: `${anio.value}-12-31` };
    const fin = new Date(anio.value, mesNum.value, 0);
    return { desde: `${periodo.value}-01`, hasta: iso(fin) };
});

function mover(paso) {
    const d = vista.value === 'mes' ? new Date(anio.value, mesNum.value - 1 + paso, 1) : new Date(anio.value + paso, mesNum.value - 1, 1);
    periodo.value = `${d.getFullYear()}-${pad(d.getMonth() + 1)}`;
}
const irAHoy = () => (periodo.value = hoy.slice(0, 7));

// ---------------------------------------------------------------- datos
const eventos = ref([]);
const dias = ref({});
const datosHasta = ref(null);
const cargando = ref(false);
const errorCarga = ref('');
let pedido = 0;

async function cargar() {
    const n = ++pedido;
    cargando.value = true;
    errorCarga.value = '';
    try {
        const { data } = await axios.get(urlPais(props.pais, '/timeline/datos'), { params: rangoActual.value });
        if (n !== pedido) return;
        eventos.value = data.eventos;
        dias.value = data.dias ?? {};
        datosHasta.value = data.datosHasta;
    } catch (e) {
        if (n === pedido) errorCarga.value = mensajeDeError(e, 'No se pudo cargar el Timeline.');
    } finally {
        if (n === pedido) cargando.value = false;
    }
}
watch(rangoActual, cargar, { immediate: true });
watch(periodo, (p) => {
    const url = new URL(window.location.href);
    url.searchParams.set('mes', p);
    window.history.replaceState(window.history.state, '', url);
});

// ---------------------------------------------------------------- filtros
const filtroImpacto = ref('todos');
const filtroPlataforma = ref('todas');
const categoriasActivas = ref([]);
const comoCliente = ref(false);
const soloSugeridos = ref(false);

const OPCIONES_IMPACTO = computed(() => [{ key: 'todos', label: 'Todos' }, ...props.impactos]);
const OPCIONES_PLATAFORMA = computed(() => [{ key: 'todas', label: 'Todas' }, ...props.plataformas.map((p) => ({ key: p, label: p }))]);

function alternarCategoria(k) {
    categoriasActivas.value = categoriasActivas.value.includes(k) ? categoriasActivas.value.filter((c) => c !== k) : [...categoriasActivas.value, k];
}

const visibles = computed(() =>
    eventos.value.filter((e) => {
        if (comoCliente.value && (e.estado !== 'confirmado' || !e.visible_cliente)) return false;
        if (soloSugeridos.value && e.estado !== 'sugerido') return false;
        if (filtroImpacto.value !== 'todos' && e.impacto !== filtroImpacto.value) return false;
        if (filtroPlataforma.value !== 'todas' && !(e.plataformas ?? []).includes(filtroPlataforma.value)) return false;
        if (categoriasActivas.value.length && !categoriasActivas.value.includes(e.categoria)) return false;
        return true;
    }),
);
const sugeridos = computed(() => eventos.value.filter((e) => e.estado === 'sugerido').length);
function verSugeridos() {
    soloSugeridos.value = true;
    vista.value = 'lista';
}

// ---------------------------------------------------------------- vista Mes: gráfica
const diasDelMes = computed(() => {
    const total = new Date(anio.value, mesNum.value, 0).getDate();
    return Array.from({ length: total }, (_, i) => {
        const f = `${periodo.value}-${pad(i + 1)}`;
        const d = dias.value[f];
        return { fecha: f, dia: i + 1, inversion: d?.inversion ?? null, ordenes: d?.ordenes ?? null, futuro: f > hoy };
    });
});

const G = { ancho: 1000, izq: 52, der: 12, altoInv: 120, altoOrd: 80, sep: 26, carril: 18 };
const anchoDia = computed(() => (G.ancho - G.izq - G.der) / diasDelMes.value.length);
const xDia = (n) => G.izq + (n - 1) * anchoDia.value;
const maxInv = computed(() => Math.max(1, ...diasDelMes.value.map((d) => d.inversion ?? 0)));
const maxOrd = computed(() => Math.max(1, ...diasDelMes.value.map((d) => d.ordenes ?? 0)));

// Banderitas: cada evento en el primer carril donde no choca con otro.
const carriles = computed(() => {
    const ocupados = [];
    const primero = `${periodo.value}-01`;
    const ultimo = diasDelMes.value.at(-1)?.fecha ?? primero;
    return visibles.value.map((e) => {
        const ini = Number((e.desde < primero ? primero : e.desde).slice(8, 10));
        const fin = Number((e.hasta > ultimo ? ultimo : e.hasta).slice(8, 10));
        // El texto ocupa más que la franja: reserva al menos 5 días.
        const finTexto = Math.max(fin, ini + 4);
        let carril = ocupados.findIndex((hasta) => hasta < ini);
        if (carril === -1) carril = ocupados.push(0) - 1;
        ocupados[carril] = finTexto;
        return { e, ini, fin, carril };
    });
});
const numCarriles = computed(() => Math.max(1, ...carriles.value.map((c) => c.carril + 1)));
const yInv = computed(() => numCarriles.value * G.carril + 22);
const yOrd = computed(() => yInv.value + G.altoInv + G.sep);
const altoGrafica = computed(() => yOrd.value + G.altoOrd + 22);

const sobre = ref(null); // día bajo el mouse
const eventosDelDia = (f) => visibles.value.filter((e) => e.desde <= f && e.hasta >= f);
const tooltip = computed(() => {
    if (!sobre.value) return null;
    const d = diasDelMes.value[sobre.value - 1];
    return { ...d, eventos: eventosDelDia(d.fecha), izquierda: ((xDia(d.dia) + anchoDia.value / 2) / G.ancho) * 100 };
});

// ---------------------------------------------------------------- vista Mes: calendario
const semanas = computed(() => {
    const primero = new Date(anio.value, mesNum.value - 1, 1);
    const huecos = (primero.getDay() + 6) % 7; // lunes primero
    const celdas = [...Array(huecos).fill(null), ...diasDelMes.value];
    while (celdas.length % 7) celdas.push(null);
    return Array.from({ length: celdas.length / 7 }, (_, i) => celdas.slice(i * 7, i * 7 + 7));
});

// ---------------------------------------------------------------- vista Lista
const porMes = computed(() => {
    const grupos = {};
    for (const e of visibles.value) (grupos[e.desde.slice(0, 7)] ??= []).push(e);
    return Object.entries(grupos)
        .sort(([a], [b]) => a.localeCompare(b))
        .map(([m, lista]) => ({ mes: m, etiqueta: `${MESES[Number(m.slice(5, 7)) - 1]} ${m.slice(0, 4)}`, lista }));
});
function verMes(m) {
    periodo.value = m;
    vista.value = 'mes';
}

// ---------------------------------------------------------------- panel de detalle
const abierto = ref(null);
const borrando = ref(false);
const trabajando = ref(false);
function abrir(e) {
    abierto.value = e;
    borrando.value = false;
}

async function accion(tipo) {
    const e = abierto.value;
    if (!e || trabajando.value) return;
    if (tipo === 'eliminar' && !borrando.value) {
        borrando.value = true;
        return;
    }
    trabajando.value = true;
    try {
        if (tipo === 'eliminar') await axios.delete(urlPais(props.pais, `/timeline/eventos/${e.id}`));
        else await axios.post(urlPais(props.pais, `/timeline/eventos/${e.id}/${tipo}`));
        notificar({ tipo: 'exito', titulo: { eliminar: 'Evento eliminado', confirmar: 'Evento confirmado', descartar: 'Sugerencia descartada' }[tipo] });
        abierto.value = null;
        await cargar();
    } catch (err) {
        notificar({ tipo: 'error', titulo: 'No se pudo', texto: mensajeDeError(err) });
    } finally {
        trabajando.value = false;
    }
}

// ---------------------------------------------------------------- formulario
const modal = ref(false);
const guardando = ref(false);
const errores = ref({});
const form = reactive({});
const editandoId = ref(null);

function nuevo(base = {}) {
    editandoId.value = null;
    Object.assign(form, { titulo: '', desde: hoy, hasta: '', categoria: 'feriado', impacto: 'sin', plataformas: [], region: '', descripcion: '', visible_cliente: true, ...base });
    errores.value = {};
    modal.value = true;
}
function editar(e) {
    editandoId.value = e.id;
    Object.assign(form, {
        titulo: e.titulo, desde: e.desde, hasta: e.hasta === e.desde ? '' : e.hasta, categoria: e.categoria, impacto: e.impacto,
        plataformas: [...(e.plataformas ?? [])], region: e.region ?? '', descripcion: e.descripcion ?? '', visible_cliente: e.visible_cliente,
    });
    errores.value = {};
    abierto.value = null;
    modal.value = true;
}
// En un evento nuevo, lo interno (presupuesto, estrategia, plataforma) nace oculto para el cliente.
watch(() => form.categoria, (c) => {
    if (modal.value && !editandoId.value && c) form.visible_cliente = !categoria(c).interna;
});
function alternarPlataforma(p) {
    form.plataformas = form.plataformas.includes(p) ? form.plataformas.filter((x) => x !== p) : [...form.plataformas, p];
}

async function guardar() {
    const err = {};
    if (!form.titulo.trim()) err.titulo = 'Ponle un título al evento.';
    if (!form.desde) err.desde = 'Elige la fecha del evento.';
    if (form.hasta && form.desde && form.hasta < form.desde) err.hasta = 'La fecha final no puede ser antes de la inicial.';
    errores.value = err;
    if (Object.keys(err).length) return;

    guardando.value = true;
    try {
        const datos = { ...form, titulo: form.titulo.trim(), hasta: form.hasta || null };
        if (editandoId.value) await axios.put(urlPais(props.pais, `/timeline/eventos/${editandoId.value}`), datos);
        else await axios.post(urlPais(props.pais, '/timeline/eventos'), datos);
        modal.value = false;
        notificar({ tipo: 'exito', titulo: editandoId.value ? 'Evento actualizado' : 'Evento agregado' });
        // Si el evento cae fuera del periodo, se va a su mes.
        if (vista.value === 'mes' && form.desde.slice(0, 7) !== periodo.value && !(form.hasta && form.hasta.slice(0, 7) >= periodo.value && form.desde.slice(0, 7) <= periodo.value)) {
            periodo.value = form.desde.slice(0, 7);
        } else {
            await cargar();
        }
    } catch (e) {
        const campos = e.response?.data?.errors;
        if (campos) errores.value = Object.fromEntries(Object.entries(campos).map(([k, v]) => [k.split('.')[0], v[0]]));
        else errores.value = { general: mensajeDeError(e, 'No se pudo guardar el evento.') };
    } finally {
        guardando.value = false;
    }
}

// ---------------------------------------------------------------- feriados
const trayendo = ref(false);
async function traerFeriados() {
    trayendo.value = true;
    try {
        const { data } = await axios.post(urlPais(props.pais, '/timeline/feriados'), { anio: anio.value });
        notificar({
            tipo: 'exito',
            titulo: data.nuevos ? `${data.nuevos} feriados de ${anio.value} por revisar` : `Ya estaban todos los feriados de ${anio.value}`,
            texto: data.nuevos ? 'Llegan como sugeridos: confírmalos o descártalos.' : '',
        });
        await cargar();
    } catch (e) {
        notificar({ tipo: 'error', titulo: 'No se pudieron traer los feriados', texto: mensajeDeError(e) });
    } finally {
        trayendo.value = false;
    }
}

function alTeclear(e) {
    if (e.key !== 'Escape') return;
    if (modal.value) modal.value = false;
    else if (abierto.value) abierto.value = null;
}
onMounted(() => window.addEventListener('keydown', alTeclear));
onBeforeUnmount(() => window.removeEventListener('keydown', alTeclear));
</script>

<template>
    <Head title="Timeline" />
    <DashboardLayout :pais="pais" vista-activa="timeline">
        <div class="page">
            <div class="page-inner">
                <header class="header">
                    <div>
                        <p class="eyebrow mono">{{ nombrePais(pais) }}</p>
                        <h1 class="title">Timeline <BotonAyuda /></h1>
                        <p class="subtitle">Lo que pasó afuera y adentro (feriados, ley seca, promos, cambios de presupuesto) sobre la inversión y las órdenes de cada día, para entender por qué se movieron los números.</p>
                    </div>
                    <div v-if="puedeEditar" class="header-acciones">
                        <button v-if="sugeridos" type="button" class="pill sugeridos" data-tour="timeline-sugeridos" @click="verSugeridos">
                            <span class="dot" />{{ sugeridos }} sugerido{{ sugeridos === 1 ? '' : 's' }} por revisar
                        </button>
                        <button type="button" class="modal-copy-btn" :disabled="trayendo" @click="traerFeriados">{{ trayendo ? 'Trayendo…' : `Traer feriados de ${anio}` }}</button>
                        <button type="button" class="btn-primary" @click="nuevo()">+ Agregar evento</button>
                    </div>
                </header>

                <!-- Controles -->
                <div class="resumen-filtros controles">
                    <div class="periodo" data-tour="timeline-vistas">
                        <span class="periodo-label mono">Vista</span>
                        <div class="periodo-toggle" role="group" aria-label="Vista">
                            <button type="button" :class="{ activo: vista === 'mes' }" @click="vista = 'mes'">Mes</button>
                            <button type="button" :class="{ activo: vista === 'lista' }" @click="vista = 'lista'">Lista</button>
                        </div>
                    </div>
                    <div class="periodo">
                        <span class="periodo-label mono">Periodo</span>
                        <div class="navegador">
                            <button type="button" class="paso" :aria-label="vista === 'mes' ? 'Mes anterior' : 'Año anterior'" @click="mover(-1)">‹</button>
                            <span class="periodo-texto">{{ etiquetaPeriodo }}</span>
                            <button type="button" class="paso" :aria-label="vista === 'mes' ? 'Mes siguiente' : 'Año siguiente'" @click="mover(1)">›</button>
                            <button type="button" class="chip" :class="{ activo: periodo === hoy.slice(0, 7) }" @click="irAHoy">Hoy</button>
                        </div>
                    </div>
                    <FiltroDropdown v-model="filtroImpacto" label="Impacto" :options="OPCIONES_IMPACTO" />
                    <FiltroDropdown v-model="filtroPlataforma" label="Plataforma" :options="OPCIONES_PLATAFORMA" />
                    <label v-if="puedeEditar" class="como-cliente">
                        <input v-model="comoCliente" type="checkbox" /> Ver como cliente
                    </label>
                </div>

                <div class="chips-categoria">
                    <button
                        v-for="c in categorias"
                        :key="c.key"
                        type="button"
                        class="chip-cat"
                        :class="{ activo: categoriasActivas.includes(c.key) }"
                        :aria-pressed="categoriasActivas.includes(c.key)"
                        @click="alternarCategoria(c.key)"
                    >
                        <i class="punto" :style="{ background: `var(--${c.color})` }" />{{ c.label }}
                    </button>
                    <button v-if="soloSugeridos" type="button" class="chip-cat activo" @click="soloSugeridos = false">Solo sugeridos ✕</button>
                </div>

                <p v-if="errorCarga" class="error">{{ errorCarga }}</p>

                <!-- ================= Mes ================= -->
                <template v-if="vista === 'mes'">
                    <section class="import-panel panel grafica-panel" data-tour="timeline-grafica">
                        <div class="panel-cabeza">
                            <h2>Inversión y órdenes Paid por día</h2>
                            <p class="hint">
                                Las mismas cifras de Weekly: inversión de Medios data (sin BRD) y órdenes de AF data de la fuente Paid.
                                <template v-if="datosHasta"> Datos hasta el {{ fechaCorta(datosHasta) }}; los últimos días suben conforme AppsFlyer atribuye.</template>
                            </p>
                        </div>
                        <div class="grafica" @mouseleave="sobre = null">
                            <svg :viewBox="`0 0 ${G.ancho} ${altoGrafica}`" role="img" :aria-label="`Inversión y órdenes de ${etiquetaPeriodo}`">
                                <!-- franjas de eventos -->
                                <rect
                                    v-for="c in carriles"
                                    :key="`f${c.e.id}`"
                                    :x="xDia(c.ini)"
                                    :y="yInv"
                                    :width="(c.fin - c.ini + 1) * anchoDia"
                                    :height="yOrd + G.altoOrd - yInv"
                                    class="franja"
                                    :style="{ fill: `var(--${COLOR_IMPACTO[c.e.impacto]})` }"
                                />
                                <!-- banderitas -->
                                <g v-for="c in carriles" :key="`b${c.e.id}`" class="bandera" @click="abrir(c.e)">
                                    <rect :x="xDia(c.ini)" :y="c.carril * G.carril + 3" width="3" :height="G.carril - 4" rx="1" :style="{ fill: `var(--${categoria(c.e.categoria).color})` }" />
                                    <text :x="xDia(c.ini) + 7" :y="c.carril * G.carril + 14">{{ c.e.titulo.length > 34 ? `${c.e.titulo.slice(0, 33)}…` : c.e.titulo }}</text>
                                </g>
                                <!-- inversión -->
                                <text :x="G.izq - 8" :y="yInv + 10" class="eje" text-anchor="end">{{ dinero(maxInv) }}</text>
                                <text :x="G.izq - 8" :y="yInv + G.altoInv" class="eje" text-anchor="end">$0</text>
                                <line :x1="G.izq" :x2="G.ancho - G.der" :y1="yInv + G.altoInv" :y2="yInv + G.altoInv" class="base" />
                                <text :x="G.izq" :y="yInv - 2" class="serie-nombre">Inversión</text>
                                <rect
                                    v-for="d in diasDelMes.filter((x) => x.inversion)"
                                    :key="`i${d.dia}`"
                                    :x="xDia(d.dia) + 1"
                                    :y="yInv + G.altoInv - (d.inversion / maxInv) * G.altoInv"
                                    :width="Math.max(1, anchoDia - 2)"
                                    :height="(d.inversion / maxInv) * G.altoInv"
                                    rx="2"
                                    class="barra inv"
                                    :class="{ sobre: sobre === d.dia }"
                                />
                                <!-- órdenes -->
                                <text :x="G.izq - 8" :y="yOrd + 10" class="eje" text-anchor="end">{{ entero(maxOrd) }}</text>
                                <text :x="G.izq - 8" :y="yOrd + G.altoOrd" class="eje" text-anchor="end">0</text>
                                <line :x1="G.izq" :x2="G.ancho - G.der" :y1="yOrd + G.altoOrd" :y2="yOrd + G.altoOrd" class="base" />
                                <text :x="G.izq" :y="yOrd - 2" class="serie-nombre">Órdenes</text>
                                <rect
                                    v-for="d in diasDelMes.filter((x) => x.ordenes)"
                                    :key="`o${d.dia}`"
                                    :x="xDia(d.dia) + 1"
                                    :y="yOrd + G.altoOrd - (d.ordenes / maxOrd) * G.altoOrd"
                                    :width="Math.max(1, anchoDia - 2)"
                                    :height="(d.ordenes / maxOrd) * G.altoOrd"
                                    rx="2"
                                    class="barra ord"
                                    :class="{ sobre: sobre === d.dia }"
                                />
                                <!-- días -->
                                <text
                                    v-for="d in diasDelMes.filter((x) => x.dia === 1 || x.dia % 5 === 0)"
                                    :key="`d${d.dia}`"
                                    :x="xDia(d.dia) + anchoDia / 2"
                                    :y="yOrd + G.altoOrd + 15"
                                    class="eje"
                                    text-anchor="middle"
                                >{{ d.dia }}</text>
                                <!-- zonas para el tooltip -->
                                <rect
                                    v-for="d in diasDelMes"
                                    :key="`h${d.dia}`"
                                    :x="xDia(d.dia)"
                                    :y="yInv"
                                    :width="anchoDia"
                                    :height="yOrd + G.altoOrd - yInv"
                                    class="zona"
                                    @mouseenter="sobre = d.dia"
                                />
                            </svg>
                            <div v-if="tooltip" class="tooltip" :style="{ left: `${tooltip.izquierda}%` }">
                                <b class="mono">{{ fechaCorta(tooltip.fecha) }}</b>
                                <template v-if="tooltip.futuro"><span class="tt-fila">Todavía no pasa.</span></template>
                                <template v-else>
                                    <span class="tt-fila">Inversión <b>{{ tooltip.inversion == null ? '—' : dinero(tooltip.inversion) }}</b></span>
                                    <span class="tt-fila">Órdenes <b>{{ tooltip.ordenes == null ? '—' : entero(tooltip.ordenes) }}</b></span>
                                </template>
                                <span v-for="e in tooltip.eventos" :key="e.id" class="tt-evento"><i class="punto" :style="{ background: `var(--${categoria(e.categoria).color})` }" />{{ e.titulo }}</span>
                            </div>
                        </div>
                        <div class="leyenda">
                            <span><i class="cuadro" style="background: var(--mint)" />Ayudó</span>
                            <span><i class="cuadro" style="background: var(--coral)" />Afectó</span>
                            <span><i class="cuadro" style="background: var(--text-muted)" />Neutro o sin evaluar</span>
                        </div>
                    </section>

                    <section class="import-panel panel">
                        <div class="calendario" role="grid" :aria-label="`Calendario de ${etiquetaPeriodo}`">
                            <div v-for="d in DIAS" :key="d" class="cal-cabeza mono" role="columnheader">{{ d }}</div>
                            <template v-for="(s, i) in semanas" :key="i">
                                <div v-for="(c, j) in s" :key="`${i}-${j}`" class="cal-dia" :class="{ vacio: !c, hoy: c?.fecha === hoy, futuro: c?.futuro }" role="gridcell">
                                    <template v-if="c">
                                        <span class="cal-num mono">{{ c.dia }}</span>
                                        <span v-if="c.inversion != null" class="cal-dato">{{ dinero(c.inversion) }}</span>
                                        <span v-if="c.ordenes != null" class="cal-dato tenue">{{ entero(c.ordenes) }} órd.</span>
                                        <button
                                            v-for="e in eventosDelDia(c.fecha)"
                                            :key="e.id"
                                            type="button"
                                            class="cal-evento"
                                            :class="{ sugerido: e.estado === 'sugerido' }"
                                            :title="e.titulo"
                                            @click="abrir(e)"
                                        >
                                            <i class="punto" :style="{ background: `var(--${categoria(e.categoria).color})` }" />{{ e.titulo }}
                                        </button>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </section>
                    <p v-if="!cargando && !visibles.length" class="empty-note">No hay eventos en {{ etiquetaPeriodo }} con estos filtros.</p>
                </template>

                <!-- ================= Lista ================= -->
                <template v-else>
                    <p v-if="cargando && !eventos.length" class="empty-note">Cargando…</p>
                    <p v-else-if="!visibles.length" class="empty-note">No hay eventos en {{ anio }} con estos filtros.</p>
                    <section v-for="g in porMes" :key="g.mes" class="lista-mes">
                        <button type="button" class="lista-titulo" @click="verMes(g.mes)">{{ g.etiqueta }}</button>
                        <ul class="lista">
                            <li v-for="e in g.lista" :key="e.id">
                                <button type="button" class="lista-item" @click="abrir(e)">
                                    <span class="lista-fecha mono">{{ rango(e) }}</span>
                                    <span class="lista-cuerpo">
                                        <span class="lista-titulo-evento">{{ e.titulo }}</span>
                                        <span class="etiquetas">
                                            <span class="etiqueta"><i class="punto" :style="{ background: `var(--${categoria(e.categoria).color})` }" />{{ categoria(e.categoria).label }}</span>
                                            <span class="etiqueta" :class="`imp-${e.impacto}`">{{ impacto(e.impacto) }}</span>
                                            <span v-for="p in e.plataformas" :key="p" class="etiqueta">{{ p }}</span>
                                            <span v-if="e.region" class="etiqueta">{{ e.region }}</span>
                                            <span v-if="e.estado === 'sugerido'" class="etiqueta aviso">Sin confirmar</span>
                                            <span v-if="puedeEditar && e.visible_cliente === false" class="etiqueta">Interno</span>
                                            <span v-if="e.origen && e.origen !== 'manual'" class="etiqueta tenue">{{ e.origen === 'feriados' ? 'Feriado oficial' : e.origen }}</span>
                                        </span>
                                    </span>
                                </button>
                            </li>
                        </ul>
                    </section>
                </template>
            </div>
        </div>

        <!-- Panel de detalle -->
        <div v-if="abierto" class="detalle-fondo" @click.self="abierto = null">
            <aside class="detalle" role="dialog" aria-modal="true" :aria-label="abierto.titulo">
                <button type="button" class="modal-close" aria-label="Cerrar" @click="abierto = null">✕</button>
                <p class="eyebrow mono">{{ categoria(abierto.categoria).label }}</p>
                <h2 class="detalle-titulo">{{ abierto.titulo }}</h2>
                <p class="detalle-fecha mono">{{ rango(abierto) }}{{ abierto.region ? ` · ${abierto.region}` : '' }}</p>
                <div class="etiquetas">
                    <span class="etiqueta" :class="`imp-${abierto.impacto}`">{{ impacto(abierto.impacto) }}</span>
                    <span v-for="p in abierto.plataformas" :key="p" class="etiqueta">{{ p }}</span>
                    <span v-if="abierto.estado === 'sugerido'" class="etiqueta aviso">Sin confirmar</span>
                    <span v-if="puedeEditar" class="etiqueta">{{ abierto.visible_cliente ? 'Lo ve el cliente' : 'Interno' }}</span>
                </div>
                <p v-if="abierto.descripcion" class="detalle-texto">{{ abierto.descripcion }}</p>
                <p v-else class="detalle-texto tenue">Sin descripción de qué pasó ni qué se hizo.</p>
                <p v-if="puedeEditar && (abierto.autor || abierto.origen === 'feriados')" class="hint">
                    {{ abierto.origen === 'feriados' ? 'Feriado oficial (date.nager.at).' : `Lo agregó ${abierto.autor}.` }}
                </p>
                <a v-if="abierto.fuente_url" :href="abierto.fuente_url" target="_blank" rel="noopener noreferrer" class="hint">Ver fuente</a>
                <div v-if="puedeEditar" class="detalle-acciones">
                    <template v-if="abierto.estado === 'sugerido'">
                        <button type="button" class="btn-primary" :disabled="trabajando" @click="accion('confirmar')">Confirmar</button>
                        <button type="button" class="modal-copy-btn" :disabled="trabajando" @click="accion('descartar')">Descartar</button>
                    </template>
                    <button type="button" class="modal-copy-btn" @click="editar(abierto)">Editar</button>
                    <button type="button" class="modal-copy-btn peligro" :disabled="trabajando" @click="accion('eliminar')">{{ borrando ? '¿Seguro? Eliminar' : 'Eliminar' }}</button>
                </div>
            </aside>
        </div>

        <!-- Formulario -->
        <div v-if="modal" class="modal-overlay" @click.self="modal = false">
            <div class="modal modal-evento" role="dialog" aria-modal="true" :aria-label="editandoId ? 'Editar evento' : 'Agregar evento'">
                <button type="button" class="modal-close" aria-label="Cerrar" @click="modal = false">✕</button>
                <h2>{{ editandoId ? 'Editar evento' : 'Agregar evento' }}</h2>
                <form class="form" novalidate @submit.prevent="guardar">
                    <label class="ancho">
                        <span class="periodo-label mono">Título</span>
                        <input v-model="form.titulo" type="text" maxlength="160" placeholder="Ej. Ley seca por elecciones" />
                        <span v-if="errores.titulo" class="error">{{ errores.titulo }}</span>
                    </label>
                    <label>
                        <span class="periodo-label mono">Desde</span>
                        <input v-model="form.desde" type="date" />
                        <span v-if="errores.desde" class="error">{{ errores.desde }}</span>
                    </label>
                    <label>
                        <span class="periodo-label mono">Hasta (opcional)</span>
                        <input v-model="form.hasta" type="date" :min="form.desde" />
                        <span v-if="errores.hasta" class="error">{{ errores.hasta }}</span>
                    </label>
                    <label>
                        <span class="periodo-label mono">Categoría</span>
                        <select v-model="form.categoria">
                            <option v-for="c in categorias" :key="c.key" :value="c.key">{{ c.label }}</option>
                        </select>
                    </label>
                    <label>
                        <span class="periodo-label mono">Impacto</span>
                        <select v-model="form.impacto">
                            <option v-for="i in impactos" :key="i.key" :value="i.key">{{ i.label }}</option>
                        </select>
                    </label>
                    <div class="ancho">
                        <span class="periodo-label mono">Plataformas (opcional)</span>
                        <div class="chips-form">
                            <button v-for="p in plataformas" :key="p" type="button" class="chip" :class="{ activo: form.plataformas.includes(p) }" @click="alternarPlataforma(p)">{{ p }}</button>
                        </div>
                    </div>
                    <label>
                        <span class="periodo-label mono">Región (opcional)</span>
                        <input v-model="form.region" type="text" maxlength="120" placeholder="Ej. Piura y Trujillo" />
                    </label>
                    <label class="interruptor">
                        <input v-model="form.visible_cliente" type="checkbox" />
                        <span>Visible para el cliente</span>
                    </label>
                    <label class="ancho">
                        <span class="periodo-label mono">Qué pasó y qué hicimos (opcional)</span>
                        <textarea v-model="form.descripcion" rows="3" placeholder="Ej. Se pausó toda la pauta del 27 al 29 y se encendió el 30." />
                    </label>
                    <p v-if="errores.general" class="error ancho">{{ errores.general }}</p>
                    <div class="botones ancho">
                        <button type="button" class="modal-copy-btn" @click="modal = false">Cancelar</button>
                        <button type="submit" class="btn-primary" :disabled="guardando">{{ guardando ? 'Guardando…' : 'Guardar' }}</button>
                    </div>
                </form>
            </div>
        </div>
    </DashboardLayout>
</template>

<style scoped>
.page {
    min-height: 100vh;
    background: var(--bg);
    color: var(--text);
}
.page-inner {
    max-width: 1200px;
    margin: 0 auto;
    padding: 32px 32px 64px;
}
.header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 24px;
}
.header-acciones {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 8px;
}
.eyebrow {
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--amber);
    margin: 0 0 4px;
}
.title {
    font-family: 'Space Grotesk', 'Inter', sans-serif;
    font-weight: 700;
    font-size: 28px;
    margin: 0 0 4px;
}
.subtitle {
    font-size: 13px;
    color: var(--text-muted);
    margin: 0;
    max-width: 640px;
}
.empty-note {
    color: var(--text-muted);
    text-align: center;
    padding: 24px 0;
}
.error {
    color: var(--coral);
    font-size: 0.78rem;
}
.hint {
    margin: 4px 0 0;
    font-size: 0.75rem;
    color: var(--text-muted);
}
.tenue {
    color: var(--text-faint);
}
.punto {
    display: inline-block;
    flex: none;
    width: 8px;
    height: 8px;
    border-radius: 999px;
}

/* ---------- controles ---------- */
.pill.sugeridos {
    cursor: pointer;
    font: inherit;
    font-size: 0.78rem;
}
.pill.sugeridos .dot {
    background: var(--yellow);
}
.controles {
    align-items: flex-end;
    margin-bottom: 12px;
}
.periodo {
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.periodo-label {
    font-size: 0.68rem;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    color: var(--text-faint);
}
.periodo-toggle {
    display: inline-flex;
    border: 1px solid var(--border);
    border-radius: 8px;
    overflow: hidden;
}
.periodo-toggle button {
    padding: 7px 14px;
    border: none;
    background: none;
    color: var(--text-muted);
    font: inherit;
    font-size: 0.82rem;
    cursor: pointer;
    transition: background 0.15s ease, color 0.15s ease;
}
.periodo-toggle button.activo {
    background: var(--amber);
    color: var(--amber-ink);
}
.navegador {
    display: flex;
    align-items: center;
    gap: 6px;
}
.paso {
    width: 30px;
    height: 32px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: none;
    color: var(--text);
    cursor: pointer;
    transition: border-color 0.15s ease;
}
.paso:hover {
    border-color: var(--amber);
}
.periodo-texto {
    min-width: 128px;
    text-align: center;
    font-size: 0.88rem;
    font-weight: 600;
    text-transform: capitalize;
}
.chip,
.chip-cat {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    border: 1px solid var(--border);
    border-radius: 999px;
    background: none;
    color: var(--text-muted);
    font: inherit;
    font-size: 0.78rem;
    cursor: pointer;
    transition: border-color 0.15s ease, color 0.15s ease, background 0.15s ease;
}
.chip:hover,
.chip-cat:hover {
    border-color: var(--amber);
    color: var(--text);
}
.chip.activo {
    background: var(--amber);
    border-color: var(--amber);
    color: var(--amber-ink);
}
.chip-cat.activo {
    border-color: var(--amber);
    color: var(--text);
    background: color-mix(in srgb, var(--amber) 12%, transparent);
}
.chips-categoria {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-bottom: 20px;
}
.como-cliente {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding-bottom: 8px;
    font-size: 0.82rem;
    color: var(--text-muted);
    cursor: pointer;
}
button:focus-visible,
.como-cliente:focus-within {
    outline: 2px solid var(--amber);
    outline-offset: 2px;
}

/* ---------- gráfica ---------- */
.panel {
    margin-bottom: 20px;
}
.panel-cabeza h2 {
    margin: 0;
    font-family: 'Space Grotesk', sans-serif;
    font-size: 16px;
    font-weight: 600;
}
.grafica {
    position: relative;
    margin-top: 14px;
}
.grafica svg {
    display: block;
    width: 100%;
    height: auto;
    overflow: visible;
}
.franja {
    opacity: 0.12;
}
.bandera {
    cursor: pointer;
}
.bandera text {
    font-size: 11px;
    fill: var(--text-muted);
}
.bandera:hover text {
    fill: var(--text);
}
.eje {
    font-size: 10px;
    fill: var(--text-faint);
    font-family: 'JetBrains Mono', monospace;
}
.serie-nombre {
    font-size: 10px;
    fill: var(--text-muted);
    text-transform: uppercase;
    letter-spacing: 0.05em;
}
.base {
    stroke: var(--border);
}
.barra.inv {
    fill: var(--serie-1);
}
.barra.ord {
    fill: var(--serie-6);
}
.barra.sobre {
    opacity: 0.75;
}
.zona {
    fill: transparent;
}
.tooltip {
    position: absolute;
    top: 0;
    transform: translateX(-50%);
    min-width: 150px;
    max-width: 240px;
    padding: 8px 10px;
    border: 1px solid var(--border);
    border-radius: 10px;
    background: var(--surface);
    box-shadow: var(--shadow);
    font-size: 0.75rem;
    display: flex;
    flex-direction: column;
    gap: 3px;
    pointer-events: none;
    z-index: 2;
}
.tt-fila {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    color: var(--text-muted);
}
.tt-fila b {
    color: var(--text);
}
.tt-evento {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-top: 2px;
}
.leyenda {
    display: flex;
    flex-wrap: wrap;
    gap: 14px;
    margin-top: 8px;
    font-size: 0.72rem;
    color: var(--text-muted);
}
.leyenda span {
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.cuadro {
    width: 10px;
    height: 10px;
    border-radius: 3px;
    opacity: 0.5;
}

/* ---------- calendario ---------- */
.calendario {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    gap: 1px;
    background: var(--border);
    border: 1px solid var(--border);
    border-radius: 12px;
    overflow: hidden;
}
.cal-cabeza {
    padding: 8px;
    background: var(--surface);
    font-size: 0.68rem;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--text-faint);
}
.cal-dia {
    min-height: 96px;
    padding: 6px 8px;
    background: var(--surface);
    display: flex;
    flex-direction: column;
    gap: 2px;
    min-width: 0;
}
.cal-dia.vacio {
    background: var(--bg);
}
.cal-dia.hoy {
    box-shadow: inset 0 0 0 1px var(--amber);
}
.cal-dia.futuro .cal-num {
    color: var(--text-faint);
}
.cal-num {
    font-size: 0.72rem;
    color: var(--text-muted);
}
.cal-dato {
    font-size: 0.74rem;
}
.cal-evento {
    display: flex;
    align-items: center;
    gap: 5px;
    margin-top: 2px;
    padding: 2px 6px;
    border: 1px solid transparent;
    border-radius: 6px;
    background: var(--surface-2);
    color: var(--text);
    font: inherit;
    font-size: 0.7rem;
    text-align: left;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    cursor: pointer;
}
.cal-evento:hover {
    border-color: var(--amber);
}
.cal-evento.sugerido {
    border-style: dashed;
    border-color: var(--border);
    color: var(--text-muted);
}

/* ---------- lista ---------- */
.lista-mes {
    margin-bottom: 22px;
}
.lista-titulo {
    margin: 0 0 8px;
    padding: 0;
    border: none;
    background: none;
    color: var(--text);
    font-family: 'Space Grotesk', sans-serif;
    font-size: 16px;
    font-weight: 600;
    text-transform: capitalize;
    cursor: pointer;
}
.lista-titulo:hover {
    color: var(--amber);
}
.lista {
    list-style: none;
    margin: 0;
    padding: 0;
    border: 1px solid var(--border);
    border-radius: 14px;
    overflow: hidden;
}
.lista li + li {
    border-top: 1px solid var(--border);
}
.lista-item {
    width: 100%;
    display: flex;
    gap: 16px;
    padding: 12px 16px;
    border: none;
    background: var(--surface);
    color: var(--text);
    font: inherit;
    text-align: left;
    cursor: pointer;
    transition: background 0.15s ease;
}
.lista-item:hover {
    background: var(--surface-2);
}
.lista-fecha {
    flex: none;
    width: 120px;
    font-size: 0.75rem;
    color: var(--text-muted);
    padding-top: 2px;
}
.lista-cuerpo {
    display: flex;
    flex-direction: column;
    gap: 6px;
    min-width: 0;
}
.lista-titulo-evento {
    font-size: 0.88rem;
    font-weight: 600;
}
.etiquetas {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}
.etiqueta {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 2px 8px;
    border-radius: 999px;
    background: var(--surface-2);
    font-size: 0.68rem;
    color: var(--text-muted);
}
.etiqueta.imp-positivo {
    background: color-mix(in srgb, var(--mint) 20%, transparent);
    color: var(--mint);
}
.etiqueta.imp-negativo {
    background: color-mix(in srgb, var(--coral) 20%, transparent);
    color: var(--coral);
}
.etiqueta.aviso {
    background: color-mix(in srgb, var(--yellow) 20%, transparent);
    color: var(--yellow);
}

/* ---------- panel de detalle ---------- */
/* El body tiene zoom: un fixed con inset 0 no cubre la ventana. Como el
   asistente, el fondo mide la ventana real. */
.detalle-fondo {
    position: fixed;
    left: 0;
    top: 0;
    width: calc(100vw / var(--zoom-factor, 1));
    height: calc(100vh / var(--zoom-factor, 1));
    z-index: 100;
    background: color-mix(in srgb, var(--bg) 40%, transparent);
}
.detalle {
    position: absolute;
    top: 0;
    right: 0;
    width: min(400px, 100%);
    height: 100%;
    overflow-y: auto;
    padding: 24px;
    border-left: 1px solid var(--border);
    background: var(--surface);
    box-shadow: var(--shadow);
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.detalle-titulo {
    margin: 0;
    font-family: 'Space Grotesk', sans-serif;
    font-size: 20px;
    font-weight: 600;
    padding-right: 28px;
}
.detalle-fecha {
    margin: 0;
    font-size: 0.78rem;
    color: var(--text-muted);
}
.detalle-texto {
    margin: 6px 0 0;
    font-size: 0.85rem;
    line-height: 1.5;
    white-space: pre-line;
}
.detalle-acciones {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 12px;
    padding-top: 14px;
    border-top: 1px solid var(--border);
}
.peligro {
    color: var(--coral);
    border-color: var(--coral);
}

/* ---------- formulario ---------- */
.modal-evento {
    width: min(560px, 100%);
}
.modal-evento h2 {
    margin: 0 0 14px;
}
.form {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}
.form label,
.form > div {
    display: flex;
    flex-direction: column;
    gap: 6px;
    min-width: 0;
}
.form .ancho {
    grid-column: 1 / -1;
}
.form input[type='text'],
.form input[type='date'],
.form select,
.form textarea {
    background: var(--bg);
    color: var(--text);
    border: 1px solid var(--border);
    border-radius: 8px;
    padding: 9px 12px;
    font: inherit;
    font-size: 0.85rem;
    color-scheme: dark light;
}
.form input:focus,
.form select:focus,
.form textarea:focus {
    outline: none;
    border-color: var(--amber);
}
.form .interruptor {
    flex-direction: row;
    align-items: center;
    gap: 8px;
    padding-top: 22px;
    font-size: 0.85rem;
    cursor: pointer;
}
.chips-form {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}
.botones {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    flex-direction: row !important;
}

@media (max-width: 760px) {
    .page-inner {
        padding: 24px 16px 48px;
    }
    .header {
        flex-direction: column;
    }
    .form {
        grid-template-columns: 1fr;
    }
    .cal-dia {
        min-height: 72px;
        padding: 4px;
    }
    .cal-dato {
        display: none;
    }
    .lista-item {
        flex-direction: column;
        gap: 4px;
    }
}
</style>
