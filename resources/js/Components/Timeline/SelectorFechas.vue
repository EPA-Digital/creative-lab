<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

// Selector de fechas del dashboard (2026-12-09, pedido explícito: el
// calendario nativo del navegador no combina con el resto). Un clic elige el
// día; un segundo clic, el último día del rango. "hasta" vacío = un solo día.
const desde = defineModel('desde', { type: String, default: '' });
const hasta = defineModel('hasta', { type: String, default: '' });
const props = defineProps({
    error: { type: String, default: '' },
});

const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
const DIAS = ['L', 'M', 'X', 'J', 'V', 'S', 'D'];
const pad = (n) => String(n).padStart(2, '0');
const iso = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const hoy = iso(new Date());
const legible = (s) => {
    const d = new Date(`${s}T12:00:00`);
    return `${d.getDate()} ${MESES[d.getMonth()].slice(0, 3)} ${d.getFullYear()}`;
};
const diasEntre = (a, b) => Math.round((new Date(`${b}T12:00:00`) - new Date(`${a}T12:00:00`)) / 86400000) + 1;

const abierto = ref(false);
const raiz = ref(null);
const mes = ref((desde.value || hoy).slice(0, 7));
const eligiendoFin = ref(false);
const sobre = ref(null);

watch(abierto, (a) => {
    if (a) {
        mes.value = (desde.value || hoy).slice(0, 7);
        eligiendoFin.value = false;
    }
});

const etiqueta = computed(() => {
    if (!desde.value) return 'Elegir fecha';
    if (!hasta.value || hasta.value === desde.value) return legible(desde.value);
    return `${legible(desde.value)} → ${legible(hasta.value)}`;
});
const duracion = computed(() => (desde.value && hasta.value && hasta.value > desde.value ? diasEntre(desde.value, hasta.value) : 1));

const celdas = computed(() => {
    const [a, m] = mes.value.split('-').map(Number);
    const primero = new Date(a, m - 1, 1);
    const inicio = new Date(a, m - 1, 1 - ((primero.getDay() + 6) % 7));
    return Array.from({ length: 42 }, (_, i) => {
        const d = new Date(inicio.getFullYear(), inicio.getMonth(), inicio.getDate() + i);
        return { fecha: iso(d), dia: d.getDate(), fuera: d.getMonth() !== m - 1 };
    });
});
const titulo = computed(() => {
    const [a, m] = mes.value.split('-').map(Number);
    return `${MESES[m - 1]} ${a}`;
});

function mover(paso) {
    const [a, m] = mes.value.split('-').map(Number);
    const d = new Date(a, m - 1 + paso, 1);
    mes.value = `${d.getFullYear()}-${pad(d.getMonth() + 1)}`;
}

// Rango que se pinta: el elegido o, mientras se elige el fin, hasta donde está el mouse.
const finVisible = computed(() => (eligiendoFin.value && sobre.value ? sobre.value : hasta.value || desde.value));
const enRango = (f) => {
    if (!desde.value) return false;
    const [a, b] = [desde.value, finVisible.value].sort();
    return f >= a && f <= b;
};

function elegir(f) {
    if (!eligiendoFin.value) {
        desde.value = f;
        hasta.value = '';
        eligiendoFin.value = true;
        return;
    }
    const [a, b] = [desde.value, f].sort();
    desde.value = a;
    hasta.value = a === b ? '' : b;
    eligiendoFin.value = false;
    abierto.value = false;
}
function soloUnDia() {
    hasta.value = '';
    eligiendoFin.value = false;
    abierto.value = false;
}
function irAHoy() {
    desde.value = hoy;
    hasta.value = '';
    abierto.value = false;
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
onMounted(() => {
    document.addEventListener('mousedown', fuera);
    window.addEventListener('keydown', tecla, true);
});
onBeforeUnmount(() => {
    document.removeEventListener('mousedown', fuera);
    window.removeEventListener('keydown', tecla, true);
});
</script>

<template>
    <div ref="raiz" class="sf">
        <button type="button" class="sf-boton" :class="{ abierto, error: props.error }" :aria-expanded="abierto" @click="abierto = !abierto">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="3" y="5" width="18" height="16" rx="2" />
                <path d="M16 3v4M8 3v4M3 10h18" />
            </svg>
            <span>{{ etiqueta }}</span>
            <span v-if="duracion > 1" class="sf-dias mono">{{ duracion }} días</span>
        </button>
        <p v-if="props.error" class="sf-error">{{ props.error }}</p>

        <div v-if="abierto" class="sf-pop" role="dialog" aria-label="Elegir fechas">
            <div class="sf-cabeza">
                <button type="button" class="sf-paso" aria-label="Mes anterior" @click="mover(-1)">‹</button>
                <span class="sf-titulo">{{ titulo }}</span>
                <button type="button" class="sf-paso" aria-label="Mes siguiente" @click="mover(1)">›</button>
            </div>
            <p class="sf-ayuda">{{ eligiendoFin ? 'Elige el último día, o el mismo para un solo día.' : 'Elige el primer día.' }}</p>
            <div class="sf-grid" @mouseleave="sobre = null">
                <span v-for="d in DIAS" :key="d" class="sf-dia-nombre mono">{{ d }}</span>
                <button
                    v-for="c in celdas"
                    :key="c.fecha"
                    type="button"
                    class="sf-dia"
                    :class="{
                        fuera: c.fuera,
                        hoy: c.fecha === hoy,
                        rango: enRango(c.fecha),
                        extremo: c.fecha === desde || c.fecha === finVisible,
                    }"
                    @mouseenter="sobre = c.fecha"
                    @click="elegir(c.fecha)"
                >
                    {{ c.dia }}
                </button>
            </div>
            <div class="sf-pie">
                <button type="button" class="sf-link" @click="irAHoy">Hoy</button>
                <button v-if="eligiendoFin" type="button" class="sf-link" @click="soloUnDia">Solo ese día</button>
            </div>
        </div>
    </div>
</template>

<style scoped>
.sf {
    position: relative;
}
.sf-boton {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 9px 12px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: var(--bg);
    color: var(--text);
    font: inherit;
    font-size: 0.85rem;
    text-align: left;
    cursor: pointer;
    transition: border-color 0.15s ease;
}
.sf-boton svg {
    color: var(--text-muted);
    flex: none;
}
.sf-boton:hover,
.sf-boton.abierto {
    border-color: var(--amber);
}
.sf-boton.error {
    border-color: var(--coral);
}
.sf-dias {
    margin-left: auto;
    padding: 2px 8px;
    border-radius: 999px;
    background: var(--surface-2);
    font-size: 0.68rem;
    color: var(--text-muted);
}
.sf-error {
    margin: 4px 0 0;
    color: var(--coral);
    font-size: 0.78rem;
}
.sf-pop {
    position: absolute;
    top: calc(100% + 6px);
    left: 0;
    z-index: 20;
    width: 280px;
    padding: 12px;
    border: 1px solid var(--border);
    border-radius: 14px;
    background: var(--surface);
    box-shadow: var(--shadow);
}
.sf-cabeza {
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.sf-titulo {
    font-family: 'Space Grotesk', sans-serif;
    font-weight: 600;
    font-size: 0.92rem;
    text-transform: capitalize;
}
.sf-paso {
    width: 28px;
    height: 28px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: none;
    color: var(--text);
    cursor: pointer;
    transition: border-color 0.15s ease;
}
.sf-paso:hover {
    border-color: var(--amber);
}
.sf-ayuda {
    margin: 6px 0 8px;
    font-size: 0.72rem;
    color: var(--text-muted);
}
.sf-grid {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    gap: 2px 0;
}
.sf-dia-nombre {
    text-align: center;
    font-size: 0.66rem;
    color: var(--text-faint);
    padding-bottom: 4px;
}
.sf-dia {
    height: 32px;
    border: none;
    background: none;
    color: var(--text);
    font: inherit;
    font-size: 0.8rem;
    cursor: pointer;
    border-radius: 0;
    transition: background 0.15s ease;
}
.sf-dia:hover {
    background: var(--surface-2);
    border-radius: 8px;
}
.sf-dia.fuera {
    color: var(--text-faint);
}
.sf-dia.hoy {
    font-weight: 700;
    color: var(--amber);
}
.sf-dia.rango {
    background: color-mix(in srgb, var(--amber) 18%, transparent);
}
.sf-dia.extremo {
    background: var(--amber);
    color: var(--amber-ink);
    border-radius: 8px;
    font-weight: 600;
}
.sf-pie {
    display: flex;
    justify-content: space-between;
    margin-top: 8px;
    padding-top: 8px;
    border-top: 1px solid var(--border);
}
.sf-link {
    border: none;
    background: none;
    color: var(--amber);
    font: inherit;
    font-size: 0.78rem;
    cursor: pointer;
    padding: 2px 0;
}
.sf-link:hover {
    text-decoration: underline;
}
button:focus-visible {
    outline: 2px solid var(--amber);
    outline-offset: 2px;
}
</style>
