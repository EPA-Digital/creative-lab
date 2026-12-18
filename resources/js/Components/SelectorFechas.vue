<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { hoyCdmx } from '@/fechas';

// Selector de fechas único del dashboard (2026-12-17, pedido explícito:
// "que los calendarios sean así, interactivos", con la referencia de Google
// Ads: atajos a la izquierda, fechas escribibles y meses con scroll).
// Cada pantalla lo usa con sus restricciones:
// - modo "rango": desde/hasta con atajos (Hoy, Últimos 7 días, El mes pasado…).
// - modo "dia": un solo día (corte, "ver al día", fechas de formularios).
// - modo "mes": solo meses completos (v-model:desde = "YYYY-MM"); las pantallas
//   que solo existen por mes no muestran días.
// min / max acotan lo elegible (fuera de rango se ve apagado, como en Ads) y
// los atajos "Últimos N días" se cuentan hasta el último día permitido.
const desde = defineModel('desde', { type: String, default: '' });
const hasta = defineModel('hasta', { type: String, default: '' });
const props = defineProps({
    modo: { type: String, default: 'rango' }, // rango | dia | mes
    label: { type: String, default: '' },
    min: { type: String, default: null },
    max: { type: String, default: null },
    meses: { type: Array, default: null }, // modo mes: solo estos YYYY-MM
    extras: { type: Array, default: () => [] }, // modo mes: [{ key, label }] además de los meses (ej. "Todo")
    atajos: { type: Boolean, default: true },
    hastaOpcional: { type: Boolean, default: false }, // rango de un día → hasta = ''
    variante: { type: String, default: 'filtro' }, // filtro (barra de filtros) | campo (formularios)
    alinear: { type: String, default: 'izq' },
    disabled: { type: Boolean, default: false },
    error: { type: String, default: '' },
    placeholder: { type: String, default: '' },
});
const emit = defineEmits(['cambio']);

const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
const MES_CORTO = MESES.map((m) => m.slice(0, 3));
const DIAS = ['L', 'M', 'X', 'J', 'V', 'S', 'D'];
const pad = (n) => String(n).padStart(2, '0');
const iso = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const fecha = (s) => new Date(`${s}T12:00:00`);
const sumar = (s, n) => {
    const d = fecha(s);
    d.setDate(d.getDate() + n);
    return iso(d);
};
const sumarMeses = (ym, n) => {
    const [a, m] = ym.split('-').map(Number);
    const d = new Date(a, m - 1 + n, 1);
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}`;
};
const finDeMes = (ym) => {
    const [a, m] = ym.split('-').map(Number);
    return `${ym}-${pad(new Date(a, m, 0).getDate())}`;
};
const lunes = (s) => sumar(s, -((fecha(s).getDay() + 6) % 7));
const corto = (s) => {
    const d = fecha(s);
    return `${d.getDate()} ${MES_CORTO[d.getMonth()]} ${d.getFullYear()}`;
};
const etiquetaMes = (ym) => `${MESES[Number(ym.slice(5, 7)) - 1]} ${ym.slice(0, 4)}`;
const dmy = (s) => (s ? `${s.slice(8, 10)}/${s.slice(5, 7)}/${s.slice(0, 4)}` : '');

const hoy = hoyCdmx();
const ayer = sumar(hoy, -1);
// Límites normalizados a día (min/max pueden venir como YYYY-MM).
const minDia = computed(() => (props.min ? (props.min.length === 7 ? `${props.min}-01` : props.min) : null));
const maxDia = computed(() => (props.max ? (props.max.length === 7 ? finDeMes(props.max) : props.max) : null));
const permitido = (f) => (!minDia.value || f >= minDia.value) && (!maxDia.value || f <= maxDia.value);
// Último día al que llegan los atajos: hoy, o el máximo si es anterior (datos con atraso).
const tope = computed(() => (maxDia.value && maxDia.value < hoy ? maxDia.value : hoy));

// --- Estado del panel ---------------------------------------------------------------
const abierto = ref(false);
const pop = ref(null);
// Lado al que abre el panel: el pedido (alinear) o el que quepa en la
// pantalla; en celular sale como hoja desde abajo.
const lado = ref(props.alinear);
const hoja = ref(false);
function acomodar() {
    hoja.value = window.innerWidth <= 640;
    lado.value = props.alinear;
    if (hoja.value || !pop.value) return;
    const ancho = window.innerWidth;
    let r = pop.value.getBoundingClientRect();
    if (r.right > ancho - 8 && lado.value === 'izq') lado.value = 'der';
    else if (r.left < 8 && lado.value === 'der') lado.value = 'izq';
    nextTick(() => {
        r = pop.value?.getBoundingClientRect();
        if (r && (r.left < 8 || r.right > ancho - 8)) hoja.value = true;
    });
}
const raiz = ref(null);
const lista = ref(null);
const eligiendoFin = ref(false);
const sobre = ref(null);
const mesVisible = ref(hoy.slice(0, 7));
const anioVisible = ref(Number(hoy.slice(0, 4)));
const nHoy = ref(30);
const nAyer = ref(30);

const finEfectivo = computed(() => hasta.value || desde.value);

// --- Atajos -------------------------------------------------------------------------
function acotar([a, b]) {
    if (!a || !b) return null;
    const ini = minDia.value && a < minDia.value ? minDia.value : a;
    const fin = maxDia.value && b > maxDia.value ? maxDia.value : b;
    return ini <= fin ? [ini, fin] : null;
}
const ATAJOS_RANGO = computed(() => {
    const t = tope.value;
    const conDatos = t < hoy;
    const mesPasado = sumarMeses(hoy.slice(0, 7), -1);
    const lunesPasado = sumar(lunes(hoy), -7);
    const lista = [
        { key: 'hoy', label: 'Hoy', rango: [hoy, hoy] },
        { key: 'ayer', label: 'Ayer', rango: [ayer, ayer] },
        conDatos ? { key: 'ultimo', label: 'Último día con datos', rango: [t, t] } : null,
        { key: 'semana', label: 'Esta semana (lun a hoy)', rango: [lunes(hoy), hoy] },
        { key: '7', label: 'Últimos 7 días', rango: [sumar(t, -6), t] },
        { key: 'semana-pasada', label: 'Última semana (lun a dom)', rango: [lunesPasado, sumar(lunesPasado, 6)] },
        { key: '14', label: 'Últimos 14 días', rango: [sumar(t, -13), t] },
        { key: 'mes', label: 'Este mes', rango: [`${hoy.slice(0, 7)}-01`, t < `${hoy.slice(0, 7)}-01` ? hoy : t] },
        { key: '30', label: 'Últimos 30 días', rango: [sumar(t, -29), t] },
        { key: 'mes-pasado', label: 'El mes pasado', rango: [`${mesPasado}-01`, finDeMes(mesPasado)] },
        minDia.value ? { key: 'todo', label: 'Todo el período', rango: [minDia.value, t] } : null,
    ].filter(Boolean);
    return lista.map((a) => ({ ...a, rango: acotar(a.rango) })).filter((a) => a.rango);
});
const ATAJOS_DIA = computed(() => {
    const t = tope.value;
    return [
        { key: 'hoy', label: 'Hoy', rango: [hoy, hoy] },
        { key: 'ayer', label: 'Ayer', rango: [ayer, ayer] },
        t < ayer ? { key: 'ultimo', label: 'Último día con datos', rango: [t, t] } : null,
        { key: 'semana', label: 'Hace una semana', rango: [sumar(hoy, -7), sumar(hoy, -7)] },
    ]
        .filter(Boolean)
        .filter((a) => permitido(a.rango[0]));
});
const listaAtajos = computed(() => (props.modo === 'dia' ? ATAJOS_DIA.value : ATAJOS_RANGO.value));
const atajoActivo = computed(() => {
    if (!desde.value || props.modo === 'mes') return null;
    return listaAtajos.value.find((a) => a.rango[0] === desde.value && a.rango[1] === finEfectivo.value) ?? null;
});

function aplicar(a, b) {
    desde.value = a;
    hasta.value = props.modo === 'dia' ? '' : props.hastaOpcional && a === b ? '' : b;
    eligiendoFin.value = false;
    abierto.value = false;
    emit('cambio', { desde: a, hasta: props.modo === 'dia' ? a : b });
}
function aplicarN(n, hastaFin) {
    const cant = Math.max(1, Math.min(3650, Math.round(Number(n) || 0)));
    const r = acotar([sumar(hastaFin, -(cant - 1)), hastaFin]);
    if (r) aplicar(r[0], r[1]);
}

// --- Meses con scroll (rango / día) ------------------------------------------------
const mesesLista = computed(() => {
    const base = (desde.value || tope.value).slice(0, 7);
    let ini = minDia.value ? minDia.value.slice(0, 7) : sumarMeses(base, -24);
    let fin = maxDia.value ? maxDia.value.slice(0, 7) : sumarMeses(hoy.slice(0, 7) > base ? hoy.slice(0, 7) : base, 12);
    if (ini < sumarMeses(base, -60)) ini = sumarMeses(base, -60);
    if (fin > sumarMeses(base, 36)) fin = sumarMeses(base, 36);
    const out = [];
    for (let m = ini; m <= fin && out.length < 120; m = sumarMeses(m, 1)) out.push(m);
    return out;
});
function celdas(ym) {
    const [a, m] = ym.split('-').map(Number);
    const primero = new Date(a, m - 1, 1);
    const vacias = (primero.getDay() + 6) % 7;
    const total = new Date(a, m, 0).getDate();
    return [...Array.from({ length: vacias }, (_, i) => ({ vacia: true, key: `v${i}` })), ...Array.from({ length: total }, (_, i) => ({ fecha: `${ym}-${pad(i + 1)}`, dia: i + 1, key: i }))];
}

const finVisible = computed(() => (eligiendoFin.value && sobre.value ? sobre.value : finEfectivo.value));
const extremos = computed(() => (desde.value ? [desde.value, finVisible.value].sort() : [null, null]));
const enRango = (f) => !!desde.value && f >= extremos.value[0] && f <= extremos.value[1];

function elegir(f) {
    if (!permitido(f)) return;
    if (props.modo === 'dia') return aplicar(f, f);
    if (!eligiendoFin.value) {
        desde.value = f;
        hasta.value = props.hastaOpcional ? '' : f;
        eligiendoFin.value = true;
        return;
    }
    const [a, b] = [desde.value, f].sort();
    aplicar(a, b);
}

function irAMes(ym, suave = false) {
    const c = lista.value;
    const el = c?.querySelector(`[data-mes="${ym}"]`);
    if (!c || !el) return;
    c.scrollTo({ top: el.offsetTop - 4, behavior: suave ? 'smooth' : 'auto' });
    mesVisible.value = ym;
}
function pasoMes(n) {
    const i = mesesLista.value.indexOf(mesVisible.value);
    const destino = mesesLista.value[Math.max(0, Math.min(mesesLista.value.length - 1, i + n))];
    if (destino) irAMes(destino, true);
}
function alScroll() {
    const c = lista.value;
    if (!c) return;
    for (const el of c.querySelectorAll('[data-mes]')) {
        if (el.offsetTop + el.offsetHeight - 40 > c.scrollTop) {
            mesVisible.value = el.dataset.mes;
            return;
        }
    }
}

// Fechas escritas a mano (dd/mm/aaaa).
const textoDesde = ref('');
const textoHasta = ref('');
watch([desde, hasta, abierto], () => {
    textoDesde.value = dmy(desde.value);
    textoHasta.value = dmy(finEfectivo.value);
}, { immediate: true });
const errorTexto = ref('');
function leerTexto(t) {
    const m = String(t).trim().match(/^(\d{1,2})[/\-.](\d{1,2})[/\-.](\d{2,4})$/);
    if (!m) return null;
    const anio = m[3].length === 2 ? `20${m[3]}` : m[3];
    const s = `${anio}-${pad(m[2])}-${pad(m[1])}`;
    return iso(fecha(s)) === s ? s : null;
}
function confirmarTexto() {
    const a = leerTexto(textoDesde.value);
    const b = props.modo === 'dia' ? a : leerTexto(textoHasta.value);
    if (!a || !b) return (errorTexto.value = 'Escribe la fecha como dd/mm/aaaa.');
    const [x, y] = [a, b].sort();
    if (!permitido(x) || !permitido(y)) return (errorTexto.value = limiteTexto.value || 'Esa fecha no está disponible.');
    errorTexto.value = '';
    aplicar(x, y);
}
const limiteTexto = computed(() => {
    if (minDia.value && maxDia.value) return `Disponible del ${corto(minDia.value)} al ${corto(maxDia.value)}.`;
    if (minDia.value) return `Disponible desde el ${corto(minDia.value)}.`;
    if (maxDia.value) return `Disponible hasta el ${corto(maxDia.value)}.`;
    return '';
});

// --- Modo mes ----------------------------------------------------------------------
const mesPermitido = (ym) =>
    (!props.meses || props.meses.includes(ym)) && (!minDia.value || ym >= minDia.value.slice(0, 7)) && (!maxDia.value || ym <= maxDia.value.slice(0, 7));
const aniosMes = computed(() => {
    const todos = props.meses?.length ? props.meses.map((m) => Number(m.slice(0, 4))) : [];
    const lo = Math.min(...todos, minDia.value ? Number(minDia.value.slice(0, 4)) : Number(hoy.slice(0, 4)) - 5);
    const hi = Math.max(...todos, maxDia.value ? Number(maxDia.value.slice(0, 4)) : Number(hoy.slice(0, 4)) + 1);
    return [lo, hi];
});
const ATAJOS_MES = computed(() => {
    const este = hoy.slice(0, 7);
    const pasado = sumarMeses(este, -1);
    const ultimo = props.meses?.length ? [...props.meses].sort().at(-1) : null;
    return [
        { key: este, label: 'Este mes' },
        { key: pasado, label: 'El mes pasado' },
        ultimo && ultimo !== este && ultimo !== pasado ? { key: ultimo, label: 'Último mes con datos' } : null,
    ]
        .filter((a) => a && mesPermitido(a.key))
        .concat(props.extras);
});
function elegirMes(ym) {
    if (!props.extras.some((e) => e.key === ym) && !mesPermitido(ym)) return;
    desde.value = ym;
    abierto.value = false;
    emit('cambio', { desde: ym, hasta: ym });
}

// --- Botón -------------------------------------------------------------------------
const etiqueta = computed(() => {
    if (props.modo === 'mes') {
        const extra = props.extras.find((e) => e.key === desde.value);
        if (extra) return extra.label;
        return desde.value ? etiquetaMes(desde.value) : props.placeholder || 'Elegir mes';
    }
    if (!desde.value) return props.placeholder || (props.modo === 'dia' ? 'Elegir día' : 'Elegir fechas');
    const a = desde.value;
    const b = finEfectivo.value;
    if (a === b) return corto(a);
    const [da, db] = [fecha(a), fecha(b)];
    if (da.getFullYear() === db.getFullYear()) {
        if (da.getMonth() === db.getMonth()) return `${da.getDate()} – ${db.getDate()} ${MES_CORTO[db.getMonth()]} ${db.getFullYear()}`;
        return `${da.getDate()} ${MES_CORTO[da.getMonth()]} – ${db.getDate()} ${MES_CORTO[db.getMonth()]} ${db.getFullYear()}`;
    }
    return `${corto(a)} – ${corto(b)}`;
});
const duracion = computed(() => {
    if (props.modo !== 'rango' || !desde.value) return 0;
    return Math.round((fecha(finEfectivo.value) - fecha(desde.value)) / 86400000) + 1;
});

watch(abierto, async (a) => {
    if (!a) {
        eligiendoFin.value = false;
        sobre.value = null;
        errorTexto.value = '';
        return;
    }
    hoja.value = window.innerWidth <= 640;
    nextTick(acomodar);
    if (props.modo === 'mes') {
        anioVisible.value = Number((desde.value && /^\d{4}-\d{2}$/.test(desde.value) ? desde.value : hoy).slice(0, 4));
        return;
    }
    await nextTick();
    const objetivo = (desde.value || tope.value).slice(0, 7);
    // Que se vea el mes elegido y el anterior arriba, como en Ads.
    irAMes(mesesLista.value.includes(sumarMeses(objetivo, -1)) && !desde.value ? sumarMeses(objetivo, -1) : objetivo);
});

function alternar() {
    if (!props.disabled) abierto.value = !abierto.value;
}
const fuera = (e) => {
    if (abierto.value && raiz.value && !raiz.value.contains(e.target)) abierto.value = false;
};
const tecla = (e) => {
    if (e.key === 'Escape' && abierto.value) {
        e.stopPropagation();
        abierto.value = false;
    }
};
const alRedimensionar = () => abierto.value && acomodar();
onMounted(() => {
    document.addEventListener('mousedown', fuera);
    window.addEventListener('keydown', tecla, true);
    window.addEventListener('resize', alRedimensionar);
});
onBeforeUnmount(() => {
    document.removeEventListener('mousedown', fuera);
    window.removeEventListener('keydown', tecla, true);
    window.removeEventListener('resize', alRedimensionar);
});
</script>

<template>
    <div ref="raiz" class="sf" :class="[`sf-v-${variante}`]">
        <span v-if="label" class="sf-label">{{ label }}</span>
        <button
            type="button"
            class="sf-boton"
            :class="{ abierto, error: !!error }"
            :disabled="disabled"
            :aria-expanded="abierto"
            aria-haspopup="dialog"
            @click="alternar"
        >
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="3" y="5" width="18" height="16" rx="2" />
                <path d="M16 3v4M8 3v4M3 10h18" />
            </svg>
            <span class="sf-texto">
                <span v-if="atajoActivo && modo === 'rango'" class="sf-atajo">{{ atajoActivo.label }}</span>
                <span :class="{ 'sf-sub': atajoActivo && modo === 'rango' }">{{ etiqueta }}</span>
            </span>
            <span v-if="duracion > 1 && !atajoActivo" class="sf-dias mono">{{ duracion }} d</span>
            <svg width="11" height="7" viewBox="0 0 11 7" fill="none" class="sf-chevron" aria-hidden="true">
                <path d="M1 1l4.5 4.5L10 1" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
        </button>
        <p v-if="error" class="sf-error">{{ error }}</p>

        <div v-if="abierto && hoja" class="sf-fondo" @click="abierto = false" />
        <div v-if="abierto" class="sf-pop" ref="pop" :class="[`sf-modo-${modo}`, { 'sf-der': lado === 'der', 'sf-hoja': hoja, 'sin-atajos': !atajos }]" role="dialog" :aria-label="modo === 'mes' ? 'Elegir mes' : 'Elegir fechas'">
            <!-- Columna de atajos -->
            <div v-if="atajos" class="sf-atajos">
                <p class="sf-col-titulo mono">{{ atajoActivo || (modo === 'mes' && ATAJOS_MES.some((a) => a.key === desde)) ? 'Atajos' : 'Personalizado' }}</p>
                <template v-if="modo === 'mes'">
                    <button v-for="a in ATAJOS_MES" :key="a.key" type="button" class="sf-opcion" :class="{ activa: desde === a.key }" @click="elegirMes(a.key)">
                        {{ a.label }}
                    </button>
                </template>
                <template v-else>
                    <button v-for="a in listaAtajos" :key="a.key" type="button" class="sf-opcion" :class="{ activa: atajoActivo?.key === a.key }" @click="aplicar(a.rango[0], a.rango[1])">
                        {{ a.label }}
                    </button>
                    <template v-if="modo === 'rango'">
                        <div class="sf-sep" />
                        <form v-if="permitido(tope)" class="sf-n" @submit.prevent="aplicarN(nHoy, tope)">
                            <input v-model="nHoy" type="number" min="1" max="3650" aria-label="Número de días" />
                            <button type="submit" class="sf-n-btn">{{ tope < hoy ? 'días hasta el último con datos' : 'días hasta hoy' }}</button>
                        </form>
                        <form v-if="tope === hoy && permitido(ayer)" class="sf-n" @submit.prevent="aplicarN(nAyer, ayer)">
                            <input v-model="nAyer" type="number" min="1" max="3650" aria-label="Número de días" />
                            <button type="submit" class="sf-n-btn">días hasta ayer</button>
                        </form>
                    </template>
                </template>
                <p v-if="modo !== 'mes' && tope < hoy" class="sf-nota">Los atajos cuentan hasta el {{ corto(tope) }}, el último día con datos.</p>
            </div>

            <!-- Meses (solo meses completos) -->
            <div v-if="modo === 'mes'" class="sf-cal">
                <div class="sf-cabeza">
                    <span class="sf-titulo">{{ anioVisible }}</span>
                    <div class="sf-pasos">
                        <button type="button" class="sf-paso" aria-label="Año anterior" :disabled="anioVisible <= aniosMes[0]" @click="anioVisible--">‹</button>
                        <button type="button" class="sf-paso" aria-label="Año siguiente" :disabled="anioVisible >= aniosMes[1]" @click="anioVisible++">›</button>
                    </div>
                </div>
                <div class="sf-meses">
                    <button
                        v-for="(m, i) in MES_CORTO"
                        :key="m"
                        type="button"
                        class="sf-mes"
                        :class="{
                            activa: desde === `${anioVisible}-${pad(i + 1)}`,
                            hoy: hoy.slice(0, 7) === `${anioVisible}-${pad(i + 1)}`,
                        }"
                        :disabled="!mesPermitido(`${anioVisible}-${pad(i + 1)}`)"
                        @click="elegirMes(`${anioVisible}-${pad(i + 1)}`)"
                    >
                        {{ m }}
                    </button>
                </div>
                <p v-if="meses" class="sf-nota">Solo se pueden elegir los meses con datos.</p>
            </div>

            <!-- Días -->
            <div v-else class="sf-cal">
                <form class="sf-campos" @submit.prevent="confirmarTexto">
                    <label class="sf-campo">
                        <span>{{ modo === 'dia' ? 'Fecha' : 'Fecha de inicio' }}</span>
                        <input v-model="textoDesde" placeholder="dd/mm/aaaa" inputmode="numeric" @blur="modo === 'dia' && textoDesde !== dmy(desde) && confirmarTexto()" />
                    </label>
                    <template v-if="modo === 'rango'">
                        <span class="sf-guion">—</span>
                        <label class="sf-campo">
                            <span>Fecha de fin</span>
                            <input v-model="textoHasta" placeholder="dd/mm/aaaa" inputmode="numeric" />
                        </label>
                    </template>
                    <button type="submit" class="sf-ok" aria-label="Aplicar fechas escritas">OK</button>
                </form>
                <p v-if="errorTexto" class="sf-error">{{ errorTexto }}</p>
                <div class="sf-cabeza">
                    <span class="sf-titulo">{{ etiquetaMes(mesVisible) }}</span>
                    <div class="sf-pasos">
                        <button type="button" class="sf-paso" aria-label="Mes anterior" @click="pasoMes(-1)">‹</button>
                        <button type="button" class="sf-paso" aria-label="Mes siguiente" @click="pasoMes(1)">›</button>
                    </div>
                </div>
                <div class="sf-semana mono">
                    <span v-for="d in DIAS" :key="d">{{ d }}</span>
                </div>
                <div ref="lista" class="sf-lista" @scroll.passive="alScroll" @mouseleave="sobre = null">
                    <section v-for="ym in mesesLista" :key="ym" class="sf-mes-bloque" :data-mes="ym">
                        <p class="sf-mes-nombre mono">{{ MES_CORTO[Number(ym.slice(5, 7)) - 1] }} {{ ym.slice(0, 4) }}</p>
                        <div class="sf-grid">
                            <template v-for="c in celdas(ym)" :key="c.key">
                                <span v-if="c.vacia" />
                                <button
                                    v-else
                                    type="button"
                                    class="sf-dia"
                                    :class="{
                                        hoy: c.fecha === hoy,
                                        rango: enRango(c.fecha) && extremos[0] !== extremos[1],
                                        inicio: c.fecha === extremos[0],
                                        fin: c.fecha === extremos[1],
                                    }"
                                    :disabled="!permitido(c.fecha)"
                                    @mouseenter="sobre = c.fecha"
                                    @click="elegir(c.fecha)"
                                >
                                    {{ c.dia }}
                                </button>
                            </template>
                        </div>
                    </section>
                </div>
                <p class="sf-ayuda">
                    <template v-if="modo === 'dia'">Elige un día.</template>
                    <template v-else-if="eligiendoFin">Ahora elige el último día{{ hastaOpcional ? ', o el mismo para un solo día' : '' }}.</template>
                    <template v-else>Elige el primer día del rango.</template>
                    <span v-if="limiteTexto"> {{ limiteTexto }}</span>
                </p>
            </div>
        </div>
    </div>
</template>

<style scoped>
.sf {
    position: relative;
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.sf-label {
    font-family: 'JetBrains Mono', monospace;
    font-size: 10px;
    font-weight: 600;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: var(--text-muted);
}

/* Botón: en barras de filtro igual que FiltroDropdown; en formularios, como input. */
.sf-boton {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 190px;
    border: 1px solid var(--border);
    border-radius: 8px;
    color: var(--text);
    font: inherit;
    text-align: left;
    cursor: pointer;
    transition: border-color 0.15s ease;
}
.sf-v-filtro .sf-boton {
    background: var(--surface-2);
    padding: 10px 14px;
    font-size: 13px;
    font-weight: 600;
}
.sf-v-campo .sf-boton {
    width: 100%;
    background: var(--bg);
    padding: 9px 12px;
    font-size: 0.85rem;
}
.sf-boton > svg:first-child {
    flex: none;
    color: var(--text-muted);
}
.sf-boton:hover:not(:disabled),
.sf-boton.abierto {
    border-color: var(--amber);
}
.sf-boton.error {
    border-color: var(--coral);
}
.sf-boton:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
.sf-texto {
    display: flex;
    flex-direction: column;
    line-height: 1.25;
    white-space: nowrap;
}
.sf-atajo {
    font-size: 13px;
}
.sf-sub {
    font-size: 0.7rem;
    font-weight: 500;
    color: var(--text-muted);
}
.sf-dias {
    padding: 2px 7px;
    border-radius: 999px;
    background: color-mix(in srgb, var(--amber) 14%, transparent);
    font-size: 0.66rem;
    color: var(--text-muted);
}
.sf-chevron {
    flex: none;
    margin-left: auto;
    color: var(--text-muted);
    transition: transform 0.15s ease;
}
.sf-boton.abierto .sf-chevron {
    transform: rotate(180deg);
}
.sf-error {
    margin: 0;
    color: var(--coral);
    font-size: 0.78rem;
}

/* Panel flotante */
.sf-pop {
    position: absolute;
    top: calc(100% + 6px);
    left: 0;
    z-index: 40;
    display: flex;
    max-width: calc(100vw - 32px);
    border: 1px solid var(--border);
    border-radius: 14px;
    background: var(--surface);
    box-shadow: var(--shadow);
    overflow: hidden;
}
.sf-pop.sf-der {
    left: auto;
    right: 0;
}
.sf-atajos {
    width: 220px;
    flex: none;
    display: flex;
    flex-direction: column;
    padding: 10px 0;
    border-right: 1px solid var(--border);
    max-height: 470px;
    overflow-y: auto;
}
.sf-col-titulo {
    margin: 0 0 6px;
    padding: 4px 16px 10px;
    font-size: 0.66rem;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: var(--text-faint);
    border-bottom: 1px solid var(--border);
}
.sf-opcion {
    padding: 9px 16px;
    border: none;
    background: none;
    color: var(--text-muted);
    font: inherit;
    font-size: 0.84rem;
    text-align: left;
    cursor: pointer;
    transition: background 0.15s ease, color 0.15s ease;
}
.sf-opcion:hover {
    background: var(--surface-2);
    color: var(--text);
}
.sf-opcion.activa {
    background: color-mix(in srgb, var(--amber) 14%, transparent);
    color: var(--text);
    font-weight: 600;
    box-shadow: inset 3px 0 0 var(--amber);
}
.sf-sep {
    margin: 8px 0;
    border-top: 1px solid var(--border);
}
.sf-n {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 5px 16px;
}
.sf-n input {
    width: 54px;
    padding: 6px 8px;
    border: 1px solid var(--border);
    border-radius: 6px;
    background: var(--bg);
    color: var(--text);
    font: inherit;
    font-size: 0.82rem;
}
.sf-n input:focus {
    outline: none;
    border-color: var(--amber);
}
.sf-n-btn {
    border: none;
    background: none;
    padding: 0;
    color: var(--text-muted);
    font: inherit;
    font-size: 0.8rem;
    text-align: left;
    cursor: pointer;
}
.sf-n-btn:hover {
    color: var(--amber);
}
.sf-nota {
    margin: 10px 16px 0;
    font-size: 0.7rem;
    line-height: 1.4;
    color: var(--text-faint);
}
.sf-cal .sf-nota {
    margin: 10px 0 0;
}

.sf-cal {
    width: 300px;
    padding: 14px 14px 12px;
    display: flex;
    flex-direction: column;
}
.sf-campos {
    display: flex;
    align-items: flex-end;
    gap: 6px;
    margin-bottom: 10px;
}
.sf-campo {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 4px;
}
.sf-campo > span {
    font-size: 0.66rem;
    color: var(--text-faint);
}
.sf-campo input {
    width: 100%;
    padding: 7px 8px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: var(--bg);
    color: var(--text);
    font: inherit;
    font-size: 0.82rem;
}
.sf-campo input:focus {
    outline: none;
    border-color: var(--amber);
}
.sf-guion {
    padding-bottom: 8px;
    color: var(--text-faint);
}
.sf-ok {
    padding: 7px 9px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: none;
    color: var(--text-muted);
    font: inherit;
    font-size: 0.72rem;
    font-weight: 600;
    cursor: pointer;
}
.sf-ok:hover {
    border-color: var(--amber);
    color: var(--amber);
}
.sf-cabeza {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 6px;
}
.sf-titulo {
    font-family: 'Space Grotesk', sans-serif;
    font-weight: 600;
    font-size: 0.92rem;
    text-transform: capitalize;
}
.sf-pasos {
    display: flex;
    gap: 4px;
}
.sf-paso {
    width: 28px;
    height: 28px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: none;
    color: var(--text);
    font-size: 1rem;
    cursor: pointer;
    transition: border-color 0.15s ease;
}
.sf-paso:hover:not(:disabled) {
    border-color: var(--amber);
}
.sf-paso:disabled {
    opacity: 0.35;
    cursor: not-allowed;
}
.sf-semana,
.sf-grid {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
}
.sf-semana {
    padding-bottom: 6px;
    border-bottom: 1px solid var(--border);
    font-size: 0.66rem;
    color: var(--text-faint);
    text-align: center;
}
.sf-lista {
    position: relative;
    height: 290px;
    overflow-y: auto;
    overscroll-behavior: contain;
    scrollbar-width: thin;
}
.sf-mes-nombre {
    margin: 12px 0 6px 6px;
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: var(--text);
}
.sf-grid {
    row-gap: 2px;
}
.sf-dia {
    position: relative;
    height: 34px;
    border: none;
    background: none;
    color: var(--text);
    font: inherit;
    font-size: 0.8rem;
    cursor: pointer;
    transition: background 0.15s ease;
}
.sf-dia:hover:not(:disabled) {
    background: var(--surface-2);
    border-radius: 999px;
}
.sf-dia:disabled {
    color: var(--text-faint);
    opacity: 0.55;
    cursor: not-allowed;
}
.sf-dia.hoy {
    color: var(--amber);
    font-weight: 700;
}
.sf-dia.rango {
    background: color-mix(in srgb, var(--amber) 16%, transparent);
    border-radius: 0;
}
.sf-dia.rango.inicio {
    border-radius: 999px 0 0 999px;
}
.sf-dia.rango.fin {
    border-radius: 0 999px 999px 0;
}
.sf-dia.inicio,
.sf-dia.fin {
    color: var(--amber-ink);
    font-weight: 600;
    background-image: radial-gradient(circle closest-side, var(--amber) 0 15px, transparent 16px);
}
.sf-ayuda {
    margin: 8px 0 0;
    padding-top: 8px;
    border-top: 1px solid var(--border);
    font-size: 0.7rem;
    color: var(--text-muted);
}

/* Modo mes */
.sf-modo-mes .sf-cal {
    width: 280px;
}
.sf-meses {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 6px;
    margin-top: 6px;
}
.sf-mes {
    height: 40px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: none;
    color: var(--text);
    font: inherit;
    font-size: 0.82rem;
    text-transform: capitalize;
    cursor: pointer;
    transition: border-color 0.15s ease, background 0.15s ease;
}
.sf-mes:hover:not(:disabled) {
    border-color: var(--amber);
}
.sf-mes.hoy {
    color: var(--amber);
    font-weight: 700;
}
.sf-mes.activa {
    background: var(--amber);
    border-color: var(--amber);
    color: var(--amber-ink);
    font-weight: 600;
}
.sf-mes:disabled {
    opacity: 0.35;
    cursor: not-allowed;
}
.sf-modo-mes .sf-atajos {
    width: 180px;
}

button:focus-visible {
    outline: 2px solid var(--amber);
    outline-offset: 2px;
}

/* Hoja desde abajo (celular, o cuando el panel no cabe a ningún lado). */
.sf-fondo {
    position: fixed;
    inset: 0;
    z-index: 60;
    background: color-mix(in srgb, var(--bg) 60%, transparent);
}
.sf-pop.sf-hoja {
    position: fixed;
    z-index: 61;
    top: auto;
    left: 0;
    right: 0;
    bottom: 0;
    max-width: none;
    max-height: calc(100vh / var(--zoom-factor, 1) - 48px);
    flex-direction: column;
    border-radius: 18px 18px 0 0;
    overflow-y: auto;
}
.sf-hoja .sf-atajos {
    width: auto;
    max-height: none;
    flex-direction: row;
    flex-wrap: nowrap;
    gap: 6px;
    padding: 12px 16px;
    overflow-x: auto;
    border-right: none;
    border-bottom: 1px solid var(--border);
    scrollbar-width: none;
}
.sf-hoja .sf-col-titulo,
.sf-hoja .sf-sep,
.sf-hoja .sf-nota {
    display: none;
}
.sf-hoja .sf-opcion {
    flex: none;
    padding: 7px 12px;
    border: 1px solid var(--border);
    border-radius: 999px;
    white-space: nowrap;
    font-size: 0.8rem;
}
.sf-hoja .sf-opcion.activa {
    box-shadow: none;
    border-color: var(--amber);
}
.sf-hoja .sf-n {
    flex: none;
    padding: 0;
}
.sf-hoja .sf-n-btn {
    white-space: nowrap;
}
.sf-hoja .sf-cal {
    width: auto;
    padding: 14px 16px 20px;
}
.sf-hoja .sf-lista {
    height: min(320px, calc(100vh / var(--zoom-factor, 1) - 320px));
}
.sf-hoja .sf-dia {
    height: 40px;
}

@media (max-width: 640px) {
    .sf-boton {
        min-width: 0;
        width: 100%;
    }
    .sf-texto {
        min-width: 0;
        overflow: hidden;
    }
    .sf-texto > span {
        overflow: hidden;
        text-overflow: ellipsis;
    }
}
</style>
