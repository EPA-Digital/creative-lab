import '../css/app.css';
import './bootstrap';

import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import CargandoOverlay from './Components/CargandoOverlay.vue';
import { iniciarSeguimientoCarga } from './loadingState';
import Avisos from './Components/Avisos.vue';
import { iniciarSeguimientoMedios } from './seguimientoMedios';
import { crearTour } from './Components/Tour/motorTour';
import { TOURS, elegirTour, MINI_POR_VISTA } from './Components/Tour/pasos';
import { dibujarMonstruo } from './Components/Tour/monstruosTour';

// Nombre en la pestaña del navegador (2026-12-17, pedido explícito: que no diga "Laravel").
const appName = 'EPA';

// Overlay de carga (2026-09-24) -- mini-app Vue aparte, montada en su
// propio nodo al final de <body>, fuera del árbol de Inertia. Así
// sobrevive a que cada navegación destruya y vuelva a montar la página
// entera (incluido el layout) -- si viviera dentro de una página, el
// listener de router.on('start') se perdería justo en la transición que
// más importa mostrar (ej. Landing -> País).
iniciarSeguimientoCarga();
const overlayHost = document.createElement('div');
document.body.appendChild(overlayHost);
createApp(CargandoOverlay).mount(overlayHost);

// Avisos globales (2026-10-07, estilo SweetAlert) + seguimiento de
// imágenes/videos en background -- mismo criterio que el overlay: su propia
// mini-app fuera del árbol de Inertia, para que un aviso de "ya están las
// imágenes" llegue aunque se haya cambiado de página.
const avisosHost = document.createElement('div');
document.body.appendChild(avisosHost);
createApp(Avisos).mount(avisosHost);
iniciarSeguimientoMedios();

createInertiaApp({
    title: (title) => (title ? `${title} | ${appName}` : appName),
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        return createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .mount(el);
    },
    progress: {
        color: '#4B5563',
    },
});

// Tour guiado con los monstruitos (2026-12-07). Igual que el overlay y los
// avisos, vive fuera del árbol de Inertia para sobrevivir a la navegación;
// el paso en curso se guarda en sessionStorage. Se ofrece solo una vez por
// navegador a partir del lunes 7 de diciembre de 2026 (antes solo se abre a
// mano: "Repetir tour" o el "?" de cada página).
const TOUR_DESDE = new Date(2026, 11, 7);
let paginaActual = (() => {
    try {
        const nodo = document.getElementById('app');
        return JSON.parse(nodo?.dataset.page || document.querySelector('script[data-page]')?.textContent || 'null');
    } catch {
        return null;
    }
})();
// 'daily', 'control-gasto', 'analisis'… o null fuera de un país.
const vistaActual = () => window.location.pathname.match(/\/pais\/[^/]+\/([^/?#]+)/)?.[1] ?? null;

const tour = crearTour({
    tours: TOURS,
    elegirTour,
    dibujarMonstruo,
    contexto: () => {
        const p = paginaActual?.props ?? {};
        return { usuario: p.auth?.user, pais: p.pais, cuenta: p.cuentaActual, props: p };
    },
    vistaActual,
    miniPorVista: MINI_POR_VISTA,
    // Cambia solo la pestaña: /tada/pais/ecuador/daily → /tada/pais/ecuador/importar
    navegar: (vista) => router.visit(window.location.pathname.replace(/(\/pais\/[^/]+)(\/.*)?$/, `$1/${vista}`)),
    // El globito del asistente se esconde; el monstruo sigue (un paso lo resalta).
    ocultarDurante: ['.asistente-raiz .globo'],
    // Encima de modales, asistente y progreso de importación (9000); debajo
    // de Avisos y el overlay de carga (9400+).
    zIndex: 9200,
    autoIniciar: new Date() >= TOUR_DESDE,
});

// Arranca cuando ya se pintó la primera página.
let tourArrancado = false;
const arrancarTour = () => {
    if (tourArrancado) return;
    tourArrancado = true;
    requestAnimationFrame(() => tour.arrancar());
};
router.on('navigate', (e) => {
    paginaActual = e.detail.page;
    arrancarTour();
});
router.on('finish', () => tour.alTerminarNavegacion());
setTimeout(arrancarTour, 1500);

