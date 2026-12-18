<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';
import BotonAyuda from '@/Components/Tour/BotonAyuda.vue';
import FiltroDropdown from '@/Components/FiltroDropdown.vue';
import SelectorFechas from '@/Components/SelectorFechas.vue';
import { mensajeDeError, notificar } from '@/avisos';
import { nombrePais, urlPais } from '@/rutas';

// Timeline por país (2026-12-07, pedido explícito): los eventos que explican
// por qué se movieron los números (feriados, ley seca, promos, cambios de
// presupuesto…) sobre la inversión y los resultados Paid de cada día, los
// mismos de Weekly. Vistas Mes y Lista; Año y Semana llegan después.
// 2026-12-09: calendario interactivo (clic o arrastre para crear, arrastrar un
// evento para moverlo), Órdenes / NC / Installs y el % contra la media del
// mismo día, el día anterior o el plan.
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
const METRICAS = [
    { key: 'ordenes', label: 'Órdenes', corta: 'órd.' },
    { key: 'nc', label: 'NC', corta: 'NC' },
    { key: 'installs', label: 'Installs', corta: 'inst.' },
];
const COMPARAR = [
    { key: 'media', label: 'Media', leyenda: 'Media del mismo día de la semana (4 semanas previas)' },
    { key: 'anterior', label: 'Día anterior', leyenda: 'Día anterior' },
    { key: 'plan', label: 'Plan', leyenda: 'Inversión: plan diario del Daily · resultados: media del mismo día' },
];

const categoria = (k) => props.categorias.find((c) => c.key === k) ?? { key: k, label: k, color: 'text-muted' };
const impacto = (k) => props.impactos.find((i) => i.key === k)?.label ?? k;
const pad = (n) => String(n).padStart(2, '0');
const iso = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const fecha = (s) => new Date(`${s}T12:00:00`);
const sumarDias = (s, n) => {
    const d = fecha(s);
    d.setDate(d.getDate() + n);
    return iso(d);
};
const diasEntre = (a, b) => Math.round((fecha(b) - fecha(a)) / 86400000);
const dinero = (v) => `$${Math.round(v).toLocaleString('es-MX')}`;
const entero = (v) => Math.round(v).toLocaleString('es-MX');
const fechaCorta = (s) => {
    const d = fecha(s);
    return `${d.getDate()} ${MESES[d.getMonth()].slice(0, 3)}`;
};
const rango = (e) => (e.desde === e.hasta ? fechaCorta(e.desde) : `${fechaCorta(e.desde)} – ${fechaCorta(e.hasta)}`);
const hoy = iso(new Date());

// Preferencias de vista por usuario (solo comodidad: si no hay storage, se usan las de siempre).
const leer = (k, def, validos) => {
    try {
        const v = localStorage.getItem(`timeline.${k}`);
        return validos.includes(v) ? v : def;
    } catch {
        return def;
    }
};
const guardarPref = (k, v) => {
    try {
        localStorage.setItem(`timeline.${k}`, v);
    } catch {
        /* sin storage */
    }
};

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
const plan = ref({});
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
        plan.value = data.plan ?? {};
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

// ---------------------------------------------------------------- métrica y comparación
const metrica = ref(leer('metrica', 'ordenes', METRICAS.map((m) => m.key)));
const comparar = ref(leer('comparar', 'media', COMPARAR.map((c) => c.key)));
watch(metrica, (v) => guardarPref('metrica', v));
watch(comparar, (v) => guardarPref('comparar', v));
const metricaActual = computed(() => METRICAS.find((m) => m.key === metrica.value));
const comparacionActual = computed(() => COMPARAR.find((c) => c.key === comparar.value));

const valor = (f, k) => dias.value[f]?.[k] ?? null;
// La base contra la que se compara cada día. El plan solo existe para la inversión;
// para los resultados el modo "Plan" usa la media del mismo día de la semana.
function base(f, k) {
    if (comparar.value === 'plan' && k === 'inversion') return plan.value[f.slice(0, 7)] ?? null;
    if (comparar.value === 'anterior') return valor(sumarDias(f, -1), k);
    const previos = [7, 14, 21, 28].map((n) => valor(sumarDias(f, -n), k)).filter((v) => v != null);
    return previos.length ? previos.reduce((a, b) => a + b, 0) / previos.length : null;
}
const variacion = (v, b) => (v == null || !b ? null : (v - b) / b);
const fmtDelta = (d) => `${d >= 0 ? '▲' : '▼'} ${Math.abs(d * 100).toFixed(1)}%`;
// Resultados: subir es bueno. Inversión: lo que importa es qué tanto se desvía (±10%).
const tono = (k, d) => {
    if (k === 'inversion') return Math.abs(d) <= 0.1 ? 'neutro' : 'desvio';
    if (Math.abs(d) < 0.01) return 'neutro';
    return d > 0 ? 'sube' : 'baja';
};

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

// ---------------------------------------------------------------- vista Mes: días con sus cifras
const diasDelMes = computed(() => {
    const total = new Date(anio.value, mesNum.value, 0).getDate();
    const k = metrica.value;
    return Array.from({ length: total }, (_, i) => {
        const f = `${periodo.value}-${pad(i + 1)}`;
        const futuro = f > hoy;
        const inversion = futuro ? null : valor(f, 'inversion');
        const resultado = futuro ? null : valor(f, k);
        const baseInv = futuro ? null : base(f, 'inversion');
        const baseRes = futuro ? null : base(f, k);
        return {
            fecha: f,
            dia: i + 1,
            futuro,
            inversion,
            resultado,
            baseInv,
            baseRes,
            dInv: variacion(inversion, baseInv),
            dRes: variacion(resultado, baseRes),
        };
    });
});

// ---------------------------------------------------------------- gráfica
const G = { ancho: 1000, izq: 52, der: 12, altoInv: 120, altoOrd: 80, sep: 26, carril: 18 };
const anchoDia = computed(() => (G.ancho - G.izq - G.der) / diasDelMes.value.length);
const xDia = (n) => G.izq + (n - 1) * anchoDia.value;
const maxInv = computed(() => Math.max(1, ...diasDelMes.value.flatMap((d) => [d.inversion ?? 0, d.baseInv ?? 0])));
const maxRes = computed(() => Math.max(1, ...diasDelMes.value.flatMap((d) => [d.resultado ?? 0, d.baseRes ?? 0])));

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
const yRes = computed(() => yInv.value + G.altoInv + G.sep);
const altoGrafica = computed(() => yRes.value + G.altoOrd + 22);

// Línea punteada de la base (media, día anterior o plan), cortada donde no hay base.
function lineaBase(campo, y0, alto, max) {
    let d = '';
    let abierta = false;
    for (const x of diasDelMes.value) {
        const b = x[campo];
        if (b == null) {
            abierta = false;
            continue;
        }
        const px = xDia(x.dia) + anchoDia.value / 2;
        const py = y0 + alto - (b / max) * alto;
        d += `${abierta ? 'L' : 'M'}${px.toFixed(1)},${py.toFixed(1)} `;
        abierta = true;
    }
    return d;
}
const lineaInv = computed(() => lineaBase('baseInv', yInv.value, G.altoInv, maxInv.value));
const lineaRes = computed(() => lineaBase('baseRes', yRes.value, G.altoOrd, maxRes.value));

const sobre = ref(null); // día bajo el mouse
const eventosDelDia = (f) => visibles.value.filter((e) => e.desde <= f && e.hasta >= f);
const tooltip = computed(() => {
    if (!sobre.value) return null;
    const d = diasDelMes.value[sobre.value - 1];
    const fila = (k, label, fmt) => {
        const v = valor(d.fecha, k);
        return { k, label, texto: v == null ? '—' : fmt(v), d: variacion(v, base(d.fecha, k)) };
    };
    const inv = valor(d.fecha, 'inversion');
    const ord = valor(d.fecha, 'ordenes');
    const nc = valor(d.fecha, 'nc');
    return {
        ...d,
        filas: [fila('inversion', 'Inversión', dinero), fila('ordenes', 'Órdenes', entero), fila('nc', 'NC', entero), fila('installs', 'Installs', entero)],
        cpo: inv && ord ? inv / ord : null,
        cac: inv && nc ? inv / nc : null,
        eventos: eventosDelDia(d.fecha),
        izquierda: ((xDia(d.dia) + anchoDia.value / 2) / G.ancho) * 100,
    };
});

// ---------------------------------------------------------------- calendario
const semanas = computed(() => {
    const primero = new Date(anio.value, mesNum.value - 1, 1);
    const huecos = (primero.getDay() + 6) % 7; // lunes primero
    const celdas = [...Array(huecos).fill(null), ...diasDelMes.value];
    while (celdas.length % 7) celdas.push(null);
    return Array.from({ length: celdas.length / 7 }, (_, i) => celdas.slice(i * 7, i * 7 + 7));
});

// --- Crear arrastrando sobre los días (como Google Calendar) ---
const calWrap = ref(null);
const seleccion = ref(null); // { ini, fin } mientras se arrastra o con el popover abierto
const arrastrandoSel = ref(false);
const enSeleccion = (f) => {
    if (!seleccion.value) return false;
    const [a, b] = [seleccion.value.ini, seleccion.value.fin].sort();
    return f >= a && f <= b;
};
function bajarEnDia(c, ev) {
    if (!props.puedeEditar || !c || ev.button !== 0) return;
    ev.preventDefault();
    rapido.value = null;
    arrastrandoSel.value = true;
    seleccion.value = { ini: c.fecha, fin: c.fecha };
}
function entrarEnDia(c) {
    if (arrastrandoSel.value && c) seleccion.value = { ...seleccion.value, fin: c.fecha };
}
function soltarSeleccion() {
    if (!arrastrandoSel.value) return;
    arrastrandoSel.value = false;
    const [a, b] = [seleccion.value.ini, seleccion.value.fin].sort();
    abrirRapido(a, b);
}

// --- Popover de creación rápida ---
const rapido = ref(null); // { desde, hasta, x, y, derecha }
const rapidoEl = ref(null);
const rapidoInput = ref(null);
const rapidoForm = reactive({ titulo: '', categoria: 'feriado', impacto: 'sin' });
const rapidoError = ref('');
const guardandoRapido = ref(false);

function abrirRapido(desde, hasta) {
    const celda = calWrap.value?.querySelector(`[data-fecha="${desde}"]`);
    if (!celda) return;
    // offsetLeft/Top: coordenadas de layout, no les afecta el zoom del body.
    const columna = (fecha(desde).getDay() + 6) % 7;
    rapido.value = {
        desde,
        hasta,
        x: columna >= 4 ? celda.offsetLeft + celda.offsetWidth : celda.offsetLeft,
        y: celda.offsetTop + celda.offsetHeight + 6,
        derecha: columna >= 4,
    };
    seleccion.value = { ini: desde, fin: hasta };
    Object.assign(rapidoForm, { titulo: '', categoria: rapidoForm.categoria || 'feriado', impacto: 'sin' });
    rapidoError.value = '';
    nextTick(() => rapidoInput.value?.focus());
}
function cerrarRapido() {
    rapido.value = null;
    seleccion.value = null;
}
const datosEvento = (base) => ({
    titulo: base.titulo.trim(),
    desde: base.desde,
    hasta: base.hasta && base.hasta !== base.desde ? base.hasta : null,
    categoria: base.categoria,
    impacto: base.impacto,
    plataformas: base.plataformas ?? [],
    region: base.region ?? '',
    descripcion: base.descripcion ?? '',
    visible_cliente: base.visible_cliente ?? !categoria(base.categoria).interna,
});
async function guardarRapido() {
    if (!rapidoForm.titulo.trim()) {
        rapidoError.value = 'Ponle un título.';
        rapidoInput.value?.focus();
        return;
    }
    guardandoRapido.value = true;
    try {
        await axios.post(urlPais(props.pais, '/timeline/eventos'), datosEvento({ ...rapidoForm, desde: rapido.value.desde, hasta: rapido.value.hasta }));
        notificar({ tipo: 'exito', titulo: 'Evento agregado' });
        cerrarRapido();
        await cargar();
    } catch (e) {
        rapidoError.value = mensajeDeError(e, 'No se pudo guardar el evento.');
    } finally {
        guardandoRapido.value = false;
    }
}
function masOpciones() {
    const r = rapido.value;
    nuevo({ titulo: rapidoForm.titulo, categoria: rapidoForm.categoria, impacto: rapidoForm.impacto, desde: r.desde, hasta: r.hasta === r.desde ? '' : r.hasta });
    cerrarRapido();
}

// --- Mover un evento arrastrándolo a otro día ---
const moviendo = ref(null); // { e, offset }
const destino = ref(null); // fecha bajo el mouse mientras se mueve
function empezarMover(e, f, ev) {
    if (!props.puedeEditar) return;
    moviendo.value = { e, offset: diasEntre(e.desde, f) };
    ev.dataTransfer.effectAllowed = 'move';
    ev.dataTransfer.setData('text/plain', String(e.id));
}
const rangoDestino = computed(() => {
    if (!moviendo.value || !destino.value) return null;
    const desde = sumarDias(destino.value, -moviendo.value.offset);
    return { desde, hasta: sumarDias(desde, diasEntre(moviendo.value.e.desde, moviendo.value.e.hasta)) };
});
const enDestino = (f) => rangoDestino.value && f >= rangoDestino.value.desde && f <= rangoDestino.value.hasta;
function sobreDia(c, ev) {
    if (!moviendo.value || !c) return;
    ev.preventDefault();
    destino.value = c.fecha;
}
function terminarMover() {
    moviendo.value = null;
    destino.value = null;
}
async function soltarEnDia(c) {
    const m = moviendo.value;
    const r = rangoDestino.value;
    terminarMover();
    if (!m || !c || !r || r.desde === m.e.desde) return;
    const previo = { desde: m.e.desde, hasta: m.e.hasta };
    Object.assign(m.e, r); // se mueve al instante; si falla, regresa
    try {
        await axios.put(urlPais(props.pais, `/timeline/eventos/${m.e.id}`), datosEvento({ ...m.e, desde: r.desde, hasta: r.hasta }));
        notificar({ tipo: 'exito', titulo: 'Evento movido', texto: `${m.e.titulo}: ${rango(m.e)}` });
    } catch (e) {
        Object.assign(m.e, previo);
        notificar({ tipo: 'error', titulo: 'No se pudo mover', texto: mensajeDeError(e) });
    }
}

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

// ---------------------------------------------------------------- editor (panel lateral)
const modal = ref(false);
const guardando = ref(false);
const errores = ref({});
const form = reactive({});
const editandoId = ref(null);
const tituloInput = ref(null);

function nuevo(base = {}) {
    editandoId.value = null;
    Object.assign(form, { titulo: '', desde: hoy, hasta: '', categoria: 'feriado', impacto: 'sin', plataformas: [], region: '', descripcion: '', visible_cliente: true, ...base });
    if (base.visible_cliente === undefined) form.visible_cliente = !categoria(form.categoria).interna;
    errores.value = {};
    modal.value = true;
    nextTick(() => tituloInput.value?.focus());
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
function elegirCategoria(k) {
    form.categoria = k;
    if (!editandoId.value) form.visible_cliente = !categoria(k).interna;
}
function alternarPlataforma(p) {
    form.plataformas = form.plataformas.includes(p) ? form.plataformas.filter((x) => x !== p) : [...form.plataformas, p];
}

async function guardar() {
    const err = {};
    if (!form.titulo.trim()) err.titulo = 'Ponle un título al evento.';
    if (!form.desde) err.desde = 'Elige la fecha del evento.';
    errores.value = err;
    if (Object.keys(err).length) return;

    guardando.value = true;
    try {
        const datos = datosEvento(form);
        if (editandoId.value) await axios.put(urlPais(props.pais, `/timeline/eventos/${editandoId.value}`), datos);
        else await axios.post(urlPais(props.pais, '/timeline/eventos'), datos);
        modal.value = false;
        notificar({ tipo: 'exito', titulo: editandoId.value ? 'Evento actualizado' : 'Evento agregado' });
        // Si el evento cae fuera del periodo, se va a su mes.
        const hasta = datos.hasta ?? datos.desde;
        if (vista.value === 'mes' && !(datos.desde.slice(0, 7) <= periodo.value && hasta.slice(0, 7) >= periodo.value)) {
            periodo.value = datos.desde.slice(0, 7);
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
    if (rapido.value) cerrarRapido();
    else if (modal.value) modal.value = false;
    else if (abierto.value) abierto.value = null;
}
function alPresionar(e) {
    if (rapido.value && rapidoEl.value && !rapidoEl.value.contains(e.target) && !e.target.closest?.('.cal-dia')) cerrarRapido();
}
onMounted(() => {
    window.addEventListener('keydown', alTeclear);
    window.addEventListener('mouseup', soltarSeleccion);
    document.addEventListener('mousedown', alPresionar);
});
onBeforeUnmount(() => {
    window.removeEventListener('keydown', alTeclear);
    window.removeEventListener('mouseup', soltarSeleccion);
    document.removeEventListener('mousedown', alPresionar);
});
</script>

<template>
    <Head :title="`Timeline — ${nombrePais(pais)}`" />
    <DashboardLayout :pais="pais" vista-activa="timeline">
        <div class="page">
            <div class="page-inner">
                <header class="header">
                    <div>
                        <p class="eyebrow mono">{{ nombrePais(pais) }}</p>
                        <h1 class="title">Timeline <BotonAyuda /></h1>
                        <p class="subtitle">Lo que pasó afuera y adentro (feriados, ley seca, promos, cambios de presupuesto) sobre la inversión y los resultados de cada día, para entender por qué se movieron los números.</p>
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
                    <template v-if="vista === 'mes'">
                        <div class="periodo">
                            <span class="periodo-label mono">Resultado</span>
                            <div class="periodo-toggle" role="group" aria-label="Resultado">
                                <button v-for="m in METRICAS" :key="m.key" type="button" :class="{ activo: metrica === m.key }" @click="metrica = m.key">{{ m.label }}</button>
                            </div>
                        </div>
                        <div class="periodo">
                            <span class="periodo-label mono">Comparar con</span>
                            <div class="periodo-toggle" role="group" aria-label="Comparar con">
                                <button v-for="c in COMPARAR" :key="c.key" type="button" :class="{ activo: comparar === c.key }" @click="comparar = c.key">{{ c.label }}</button>
                            </div>
                        </div>
                    </template>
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
                            <h2>Inversión y {{ metricaActual.label }} Paid por día</h2>
                            <p class="hint">
                                Las mismas cifras de Weekly: inversión de Medios data (sin BRD) y resultados de AF data de la fuente Paid.
                                <template v-if="datosHasta"> Datos hasta el {{ fechaCorta(datosHasta) }}; los últimos días suben conforme AppsFlyer atribuye.</template>
                            </p>
                        </div>
                        <div class="grafica" @mouseleave="sobre = null">
                            <svg :viewBox="`0 0 ${G.ancho} ${altoGrafica}`" role="img" :aria-label="`Inversión y ${metricaActual.label} de ${etiquetaPeriodo}`">
                                <!-- franjas de eventos -->
                                <rect
                                    v-for="c in carriles"
                                    :key="`f${c.e.id}`"
                                    :x="xDia(c.ini)"
                                    :y="yInv"
                                    :width="(c.fin - c.ini + 1) * anchoDia"
                                    :height="yRes + G.altoOrd - yInv"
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
                                <path :d="lineaInv" class="linea-base" />
                                <!-- resultado -->
                                <text :x="G.izq - 8" :y="yRes + 10" class="eje" text-anchor="end">{{ entero(maxRes) }}</text>
                                <text :x="G.izq - 8" :y="yRes + G.altoOrd" class="eje" text-anchor="end">0</text>
                                <line :x1="G.izq" :x2="G.ancho - G.der" :y1="yRes + G.altoOrd" :y2="yRes + G.altoOrd" class="base" />
                                <text :x="G.izq" :y="yRes - 2" class="serie-nombre">{{ metricaActual.label }}</text>
                                <rect
                                    v-for="d in diasDelMes.filter((x) => x.resultado)"
                                    :key="`o${d.dia}`"
                                    :x="xDia(d.dia) + 1"
                                    :y="yRes + G.altoOrd - (d.resultado / maxRes) * G.altoOrd"
                                    :width="Math.max(1, anchoDia - 2)"
                                    :height="(d.resultado / maxRes) * G.altoOrd"
                                    rx="2"
                                    class="barra ord"
                                    :class="{ sobre: sobre === d.dia }"
                                />
                                <path :d="lineaRes" class="linea-base" />
                                <!-- días -->
                                <text
                                    v-for="d in diasDelMes.filter((x) => x.dia === 1 || x.dia % 5 === 0)"
                                    :key="`d${d.dia}`"
                                    :x="xDia(d.dia) + anchoDia / 2"
                                    :y="yRes + G.altoOrd + 15"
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
                                    :height="yRes + G.altoOrd - yInv"
                                    class="zona"
                                    @mouseenter="sobre = d.dia"
                                />
                            </svg>
                            <div v-if="tooltip" class="tooltip" :style="{ left: `${Math.min(88, Math.max(12, tooltip.izquierda))}%` }">
                                <b class="mono">{{ fechaCorta(tooltip.fecha) }}</b>
                                <template v-if="tooltip.futuro"><span class="tt-fila">Todavía no pasa.</span></template>
                                <template v-else>
                                    <span v-for="f in tooltip.filas" :key="f.k" class="tt-fila">
                                        {{ f.label }}
                                        <span class="tt-valor"><b>{{ f.texto }}</b><span v-if="f.d != null" class="delta" :class="tono(f.k, f.d)">{{ fmtDelta(f.d) }}</span></span>
                                    </span>
                                    <span v-if="tooltip.cpo" class="tt-fila tenue">CPO <b>${{ tooltip.cpo.toFixed(2) }}</b></span>
                                    <span v-if="tooltip.cac" class="tt-fila tenue">CAC <b>${{ tooltip.cac.toFixed(2) }}</b></span>
                                    <span class="tt-nota">vs {{ comparacionActual.label.toLowerCase() }}</span>
                                </template>
                                <span v-for="e in tooltip.eventos" :key="e.id" class="tt-evento"><i class="punto" :style="{ background: `var(--${categoria(e.categoria).color})` }" />{{ e.titulo }}</span>
                            </div>
                        </div>
                        <div class="leyenda">
                            <span><i class="cuadro" style="background: var(--mint)" />Ayudó</span>
                            <span><i class="cuadro" style="background: var(--coral)" />Afectó</span>
                            <span><i class="cuadro" style="background: var(--text-muted)" />Neutro o sin evaluar</span>
                            <span><i class="raya" />{{ comparacionActual.leyenda }}</span>
                        </div>
                    </section>

                    <section class="import-panel panel">
                        <div class="cal-cabecera">
                            <p class="hint">
                                <template v-if="puedeEditar">Haz clic en un día, o arrastra sobre varios, para agregar un evento. Arrastra un evento para moverlo de día.</template>
                                En cada día: inversión y {{ metricaActual.label }}, con el % vs {{ comparacionActual.label.toLowerCase() }}.
                            </p>
                            <div class="leyenda-deltas">
                                <span class="delta sube">▲ sube</span>
                                <span class="delta baja">▼ baja</span>
                                <span class="delta desvio">inversión ±10%+</span>
                            </div>
                        </div>
                        <div ref="calWrap" class="cal-wrap">
                            <div class="calendario" :class="{ editable: puedeEditar }" role="grid" :aria-label="`Calendario de ${etiquetaPeriodo}`">
                                <div v-for="d in DIAS" :key="d" class="cal-cabeza mono" role="columnheader">{{ d }}</div>
                                <template v-for="(s, i) in semanas" :key="i">
                                    <div
                                        v-for="(c, j) in s"
                                        :key="`${i}-${j}`"
                                        class="cal-dia"
                                        :class="{ vacio: !c, hoy: c?.fecha === hoy, futuro: c?.futuro, seleccionado: c && enSeleccion(c.fecha), destino: c && enDestino(c.fecha) }"
                                        :data-fecha="c?.fecha"
                                        role="gridcell"
                                        @mousedown="bajarEnDia(c, $event)"
                                        @mouseenter="entrarEnDia(c)"
                                        @dragover="sobreDia(c, $event)"
                                        @drop.prevent="soltarEnDia(c)"
                                    >
                                        <template v-if="c">
                                            <span class="cal-num mono">{{ c.dia }}</span>
                                            <span v-if="c.inversion != null" class="cal-fila">
                                                <span class="cal-dato">{{ dinero(c.inversion) }}</span>
                                                <span v-if="c.dInv != null" class="delta" :class="tono('inversion', c.dInv)" :title="`Inversión vs ${comparacionActual.label.toLowerCase()}: ${dinero(c.baseInv)}`">{{ fmtDelta(c.dInv) }}</span>
                                            </span>
                                            <span v-if="c.resultado != null" class="cal-fila">
                                                <span class="cal-dato tenue">{{ entero(c.resultado) }} {{ metricaActual.corta }}</span>
                                                <span v-if="c.dRes != null" class="delta" :class="tono(metrica, c.dRes)" :title="`${metricaActual.label} vs ${comparacionActual.label.toLowerCase()}: ${entero(c.baseRes)}`">{{ fmtDelta(c.dRes) }}</span>
                                            </span>
                                            <button
                                                v-for="e in eventosDelDia(c.fecha)"
                                                :key="e.id"
                                                type="button"
                                                class="cal-evento"
                                                :class="{ sugerido: e.estado === 'sugerido', moviendo: moviendo?.e.id === e.id }"
                                                :style="{ '--cat': `var(--${categoria(e.categoria).color})` }"
                                                :title="e.titulo"
                                                :draggable="puedeEditar"
                                                @mousedown.stop
                                                @click="abrir(e)"
                                                @dragstart="empezarMover(e, c.fecha, $event)"
                                                @dragend="terminarMover"
                                            >
                                                {{ e.titulo }}
                                            </button>
                                        </template>
                                    </div>
                                </template>
                            </div>

                            <!-- Creación rápida -->
                            <div
                                v-if="rapido"
                                ref="rapidoEl"
                                class="rapido"
                                :class="{ derecha: rapido.derecha }"
                                :style="{ left: `${rapido.x}px`, top: `${rapido.y}px` }"
                                role="dialog"
                                aria-label="Nuevo evento"
                            >
                                <p class="rapido-fecha mono">{{ rapido.desde === rapido.hasta ? fechaCorta(rapido.desde) : `${fechaCorta(rapido.desde)} – ${fechaCorta(rapido.hasta)}` }}</p>
                                <input ref="rapidoInput" v-model="rapidoForm.titulo" class="rapido-titulo" type="text" maxlength="160" placeholder="Título del evento" @keydown.enter.prevent="guardarRapido" />
                                <div class="rapido-cats">
                                    <button
                                        v-for="c in categorias"
                                        :key="c.key"
                                        type="button"
                                        class="cat-op"
                                        :class="{ activo: rapidoForm.categoria === c.key }"
                                        :style="{ '--cat': `var(--${c.color})` }"
                                        @click="rapidoForm.categoria = c.key"
                                    >
                                        <i class="punto" />{{ c.label }}
                                    </button>
                                </div>
                                <p v-if="rapidoError" class="error">{{ rapidoError }}</p>
                                <div class="rapido-botones">
                                    <button type="button" class="link" @click="masOpciones">Más opciones</button>
                                    <button type="button" class="btn-primary" :disabled="guardandoRapido" @click="guardarRapido">{{ guardandoRapido ? 'Guardando…' : 'Guardar' }}</button>
                                </div>
                            </div>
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

        <!-- Editor (panel lateral) -->
        <div v-if="modal" class="detalle-fondo" @click.self="modal = false">
            <aside class="detalle editor" role="dialog" aria-modal="true" :aria-label="editandoId ? 'Editar evento' : 'Nuevo evento'">
                <button type="button" class="modal-close" aria-label="Cerrar" @click="modal = false">✕</button>
                <p class="eyebrow mono">{{ editandoId ? 'Editar evento' : 'Nuevo evento' }}</p>
                <form class="editor-form" novalidate @submit.prevent="guardar">
                    <div class="campo">
                        <input ref="tituloInput" v-model="form.titulo" class="editor-titulo" :class="{ error: errores.titulo }" type="text" maxlength="160" placeholder="Título del evento" aria-label="Título" />
                        <span v-if="errores.titulo" class="error">{{ errores.titulo }}</span>
                    </div>

                    <div class="campo">
                        <span class="campo-label mono">Cuándo</span>
                        <SelectorFechas v-model:desde="form.desde" v-model:hasta="form.hasta" variante="campo" hasta-opcional :atajos="false" :error="errores.desde || errores.hasta || ''" />
                    </div>

                    <div class="campo">
                        <span class="campo-label mono">Categoría</span>
                        <div class="cats">
                            <button
                                v-for="c in categorias"
                                :key="c.key"
                                type="button"
                                class="cat-op"
                                :class="{ activo: form.categoria === c.key }"
                                :style="{ '--cat': `var(--${c.color})` }"
                                :aria-pressed="form.categoria === c.key"
                                @click="elegirCategoria(c.key)"
                            >
                                <i class="punto" />{{ c.label }}
                            </button>
                        </div>
                    </div>

                    <div class="campo">
                        <span class="campo-label mono">Impacto en los números</span>
                        <div class="impactos" role="group" aria-label="Impacto">
                            <button
                                v-for="i in impactos"
                                :key="i.key"
                                type="button"
                                :class="[`imp-${i.key}`, { activo: form.impacto === i.key }]"
                                :aria-pressed="form.impacto === i.key"
                                @click="form.impacto = i.key"
                            >
                                {{ i.label }}
                            </button>
                        </div>
                    </div>

                    <div class="campo-doble">
                        <div class="campo">
                            <span class="campo-label mono">Plataformas <em>opcional</em></span>
                            <div class="chips-form">
                                <button v-for="p in plataformas" :key="p" type="button" class="chip" :class="{ activo: form.plataformas.includes(p) }" @click="alternarPlataforma(p)">{{ p }}</button>
                            </div>
                        </div>
                        <label class="campo">
                            <span class="campo-label mono">Región <em>opcional</em></span>
                            <input v-model="form.region" class="entrada" type="text" maxlength="120" placeholder="Ej. Piura y Trujillo" />
                        </label>
                    </div>

                    <label class="campo">
                        <span class="campo-label mono">Qué pasó y qué hicimos <em>opcional</em></span>
                        <textarea v-model="form.descripcion" class="entrada" rows="4" placeholder="Ej. Se pausó toda la pauta del 27 al 29 y se encendió el 30." />
                    </label>

                    <label class="interruptor">
                        <input v-model="form.visible_cliente" type="checkbox" class="sr" />
                        <span class="pista" aria-hidden="true" />
                        <span>
                            Visible para el cliente
                            <small>{{ categoria(form.categoria).interna ? 'Esta categoría es interna: por omisión no la ve.' : 'Lo verá cuando la pestaña se abra a clientes.' }}</small>
                        </span>
                    </label>

                    <p v-if="errores.general" class="error">{{ errores.general }}</p>
                    <div class="editor-pie">
                        <button type="button" class="modal-copy-btn" @click="modal = false">Cancelar</button>
                        <button type="submit" class="btn-primary" :disabled="guardando">{{ guardando ? 'Guardando…' : editandoId ? 'Guardar cambios' : 'Agregar evento' }}</button>
                    </div>
                </form>
            </aside>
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
    min-height: 108px;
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

/* ---------- deltas (% vs base) ---------- */
.delta {
    flex: none;
    font-family: 'JetBrains Mono', monospace;
    font-size: 0.64rem;
    font-weight: 600;
    white-space: nowrap;
    color: var(--text-faint);
}
.delta.sube {
    color: var(--mint);
}
.delta.baja {
    color: var(--coral);
}
.delta.desvio {
    color: var(--yellow);
}
.leyenda-deltas {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
}
.raya {
    width: 16px;
    border-top: 2px dashed var(--text-muted);
}
.linea-base {
    fill: none;
    stroke: var(--text);
    stroke-opacity: 0.55;
    stroke-width: 1.5;
    stroke-dasharray: 4 4;
    pointer-events: none;
}
.tt-valor {
    display: inline-flex;
    align-items: baseline;
    gap: 6px;
}
.tt-nota {
    font-size: 0.66rem;
    color: var(--text-faint);
    text-align: right;
}

/* ---------- calendario interactivo ---------- */
.cal-cabecera {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 12px;
}
.cal-cabecera .hint {
    margin: 0;
    max-width: 640px;
}
.cal-wrap {
    position: relative;
}
.calendario.editable .cal-dia:not(.vacio) {
    cursor: cell;
    user-select: none;
}
.calendario.editable .cal-dia:not(.vacio):hover {
    background: color-mix(in srgb, var(--surface-2) 60%, var(--surface));
}
.cal-dia.seleccionado,
.calendario.editable .cal-dia.seleccionado:hover {
    background: color-mix(in srgb, var(--amber) 16%, var(--surface));
}
.cal-dia.destino,
.calendario.editable .cal-dia.destino:hover {
    background: color-mix(in srgb, var(--sky) 16%, var(--surface));
}
.cal-fila {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 4px;
    min-width: 0;
}
.cal-evento {
    border-left: 3px solid var(--cat, var(--text-muted));
}
.cal-evento[draggable='true'] {
    cursor: grab;
}
.cal-evento.moviendo {
    opacity: 0.4;
}

/* ---------- creación rápida ---------- */
.rapido {
    position: absolute;
    z-index: 10;
    width: 320px;
    padding: 14px;
    border: 1px solid var(--border);
    border-radius: 14px;
    background: var(--surface);
    box-shadow: var(--shadow);
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.rapido.derecha {
    transform: translateX(-100%);
}
.rapido-fecha {
    margin: 0;
    font-size: 0.7rem;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--amber);
}
.rapido-titulo,
.editor-titulo {
    width: 100%;
    border: none;
    border-bottom: 1px solid var(--border);
    background: none;
    color: var(--text);
    font-family: 'Space Grotesk', sans-serif;
    font-size: 1.05rem;
    font-weight: 600;
    padding: 4px 0 8px;
    transition: border-color 0.15s ease;
}
.editor-titulo {
    font-size: 1.35rem;
}
.rapido-titulo:focus,
.editor-titulo:focus {
    outline: none;
    border-color: var(--amber);
}
.editor-titulo.error {
    border-color: var(--coral);
}
.rapido-cats,
.cats {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}
.cat-op {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 10px;
    border: 1px solid var(--border);
    border-radius: 999px;
    background: none;
    color: var(--text-muted);
    font: inherit;
    font-size: 0.74rem;
    cursor: pointer;
    transition: border-color 0.15s ease, color 0.15s ease, background 0.15s ease;
}
.cat-op .punto {
    background: var(--cat);
}
.cat-op:hover {
    border-color: var(--cat);
    color: var(--text);
}
.cat-op.activo {
    border-color: var(--cat);
    color: var(--text);
    background: color-mix(in srgb, var(--cat) 16%, transparent);
}
.rapido-botones {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}
.link {
    border: none;
    background: none;
    padding: 0;
    color: var(--text-muted);
    font: inherit;
    font-size: 0.8rem;
    cursor: pointer;
}
.link:hover {
    color: var(--amber);
}

/* ---------- editor (panel lateral) ---------- */
.editor {
    width: min(460px, 100%);
    gap: 0;
}
.editor-form {
    display: flex;
    flex-direction: column;
    gap: 20px;
    margin-top: 6px;
    flex: 1;
}
.campo {
    display: flex;
    flex-direction: column;
    gap: 8px;
    min-width: 0;
}
.campo-doble {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
}
.campo-label {
    font-size: 0.66rem;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: var(--text-faint);
}
.campo-label em {
    font-style: normal;
    text-transform: none;
    letter-spacing: 0;
    color: var(--text-faint);
    opacity: 0.8;
}
.entrada {
    width: 100%;
    background: var(--bg);
    color: var(--text);
    border: 1px solid var(--border);
    border-radius: 8px;
    padding: 9px 12px;
    font: inherit;
    font-size: 0.85rem;
    resize: vertical;
    transition: border-color 0.15s ease;
}
.entrada:focus {
    outline: none;
    border-color: var(--amber);
}
.impactos {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    border: 1px solid var(--border);
    border-radius: 10px;
    overflow: hidden;
}
.impactos button {
    padding: 8px 4px;
    border: none;
    background: none;
    color: var(--text-muted);
    font: inherit;
    font-size: 0.78rem;
    cursor: pointer;
    transition: background 0.15s ease, color 0.15s ease;
}
.impactos button + button {
    border-left: 1px solid var(--border);
}
.impactos button:hover {
    color: var(--text);
}
.impactos .imp-positivo.activo {
    background: color-mix(in srgb, var(--mint) 20%, transparent);
    color: var(--mint);
}
.impactos .imp-negativo.activo {
    background: color-mix(in srgb, var(--coral) 20%, transparent);
    color: var(--coral);
}
.impactos .imp-neutro.activo,
.impactos .imp-sin.activo {
    background: var(--surface-2);
    color: var(--text);
}
.chips-form {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}
.interruptor {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    font-size: 0.85rem;
    cursor: pointer;
}
.interruptor small {
    display: block;
    margin-top: 2px;
    font-size: 0.72rem;
    color: var(--text-muted);
}
.sr {
    position: absolute;
    opacity: 0;
    width: 1px;
    height: 1px;
}
.pista {
    flex: none;
    position: relative;
    width: 34px;
    height: 20px;
    margin-top: 1px;
    border-radius: 999px;
    background: var(--surface-2);
    border: 1px solid var(--border);
    transition: background 0.15s ease;
}
.pista::after {
    content: '';
    position: absolute;
    top: 2px;
    left: 2px;
    width: 14px;
    height: 14px;
    border-radius: 999px;
    background: var(--text-muted);
    transition: transform 0.15s ease, background 0.15s ease;
}
.sr:checked + .pista {
    background: var(--amber);
    border-color: var(--amber);
}
.sr:checked + .pista::after {
    transform: translateX(14px);
    background: var(--amber-ink);
}
.sr:focus-visible + .pista {
    outline: 2px solid var(--amber);
    outline-offset: 2px;
}
.editor-pie {
    position: sticky;
    bottom: -24px;
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    margin: auto -24px -24px;
    padding: 14px 24px;
    border-top: 1px solid var(--border);
    background: var(--surface);
}

@media (max-width: 760px) {
    .page-inner {
        padding: 24px 16px 48px;
    }
    .header {
        flex-direction: column;
    }
    .campo-doble {
        grid-template-columns: 1fr;
    }
    .cal-dia {
        min-height: 72px;
        padding: 4px;
    }
    .cal-fila,
    .cal-dato {
        display: none;
    }
    .rapido {
        width: min(320px, calc(100vw - 32px));
    }
    .lista-item {
        flex-direction: column;
        gap: 4px;
    }
}

/* Celular (2026-12-17, sistema responsivo). */
@media (max-width: 640px) {
    .rapido {
        width: min(320px, calc(100vw / var(--zoom-factor, 1) - 32px));
    }
    .impactos {
        grid-template-columns: repeat(2, 1fr);
    }
}
</style>
