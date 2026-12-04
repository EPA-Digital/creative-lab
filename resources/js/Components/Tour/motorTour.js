/**
 * Tour guiado con los monstruitos de EPA.
 *
 * Motor sin dependencias. Dibuja su propio overlay como hijo de <html>, fuera del
 * <body> que tiene zoom: 0.85, y calibra las medidas para que el resaltado no
 * quede desfasado en Chrome ni en Safari.
 *
 * Se monta una sola vez en app.js (como Avisos y CargandoOverlay) y sobrevive a la
 * navegación de Inertia: el paso actual vive en sessionStorage y el tour sigue en la
 * página nueva cuando app.js llama a alTerminarNavegacion().
 *
 * Comunicación con el resto de la app:
 *   - Escucha  window 'tada-tour-iniciar'  { detail: { tour?: 'mini-daily' | 'mini' } }  para arrancar un tour
 *     ('mini' abre el mini-tour de la página actual; sin tour, el principal según el rol).
 *   - Emite    window 'tada-tour'          { detail: { accion, valor } }        para pedir cosas a la UI
 *     (ej. accion 'expandir-menu', 'abrir-rama' con valor 'resumen', 'terminado' al acabar).
 */

const CLAVE_LOCAL = 'tada-tour-v1';        // vistos y pospuesto (por navegador)
const CLAVE_SESION = 'tada-tour-activo';   // tour y paso en curso (sobrevive a la navegación y a F5)

const leer = (st, k) => { try { return JSON.parse(st.getItem(k)); } catch { return null; } };
const escribir = (st, k, v) => { try { v == null ? st.removeItem(k) : st.setItem(k, JSON.stringify(v)); } catch { /* modo privado */ } };
const pausa = ms => new Promise(r => setTimeout(r, ms));
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const valor = (v, ctx) => (typeof v === 'function' ? v(ctx) : v);
const sinMovimiento = () => !!window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
const visible = el => !!el && el.isConnected && el.getClientRects().length > 0;
const choca = (a, b) => !!b && a.left < b.right && a.right > b.left && a.top < b.bottom && a.bottom > b.top;

export function crearTour(opciones = {}) {
  const cfg = {
    tours: {},                       // { epa: [pasos], cliente: [...], 'mini-daily': [...] }
    elegirTour: () => 'epa',         // ctx => id del tour principal para este usuario
    dibujarMonstruo: () => '',       // (nombre, tamañoPx) => '<svg …>'
    contexto: () => ({}),            // () => { usuario, pais, cuenta }
    vistaActual: () => null,         // () => 'daily' | 'control-gasto' | … | null (fuera de un país)
    navegar: () => {},               // (vista, ctx) => router.visit(...)
    miniPorVista: {},                // { daily: 'mini-daily', … } para el "?" genérico (tour: 'mini')
    guardarRemoto: null,             // opcional: estado => guardar en el servidor (fase 2)
    estadoRemoto: null,              // opcional: () => estado guardado en el servidor
    ocultarDurante: [],              // selectores que se esconden mientras corre (ej. el globo del asistente)
    zIndex: 9200,                    // entre modales/asistente (≤ 9000) y Avisos/Cargando (≥ 9400)
    anchoMinimo: 1100,               // debajo de este ancho no se ofrece solo
    diasPosponer: 3,                 // "Ahora no" lo vuelve a ofrecer en N días
    autoIniciar: true,
    ...opciones,
  };

  let raiz, bloqueo, foco, tarjeta, pildora;
  let activo = null;          // { tour, indice }
  let pasos = [];
  let navegandoPorTour = false;
  let pasoMostrado = null;     // { paso, elementos, alternativa }
  let limpieza = [];
  let raf = 0;
  let generacion = 0;          // invalida mostrar() anteriores si el usuario avanza rápido
  let ultimaPos = null;
  const ocultos = new Map();
  // La vista de un paso puede ser texto o función (ctx) => vista.
  const vistaDe = paso => valor(paso?.vista, { ...cfg.contexto(), vista: cfg.vistaActual() }) || null;

  /* ---------------- Estado ---------------- */
  const estadoLocal = () => leer(localStorage, CLAVE_LOCAL) || { vistos: {} };
  const guardarLocal = e => { escribir(localStorage, CLAVE_LOCAL, e); try { cfg.guardarRemoto?.(e); } catch { /* no bloquear el tour */ } };
  const visto = id => !!(estadoLocal().vistos?.[id] || cfg.estadoRemoto?.()?.vistos?.[id]);
  const pospuesto = () => (estadoLocal().pospuestoHasta || 0) > Date.now();
  const guardarSesion = () => escribir(sessionStorage, CLAVE_SESION, activo);

  function marcarVisto(id) {
    const e = estadoLocal();
    e.vistos = { ...(e.vistos || {}), [id]: new Date().toISOString() };
    delete e.pospuestoHasta;
    guardarLocal(e);
  }
  function posponer() {
    const e = estadoLocal();
    e.pospuestoHasta = Date.now() + cfg.diasPosponer * 864e5;
    guardarLocal(e);
  }

  /* ---------------- DOM ---------------- */
  function montar() {
    if (raiz) return;
    inyectarEstilos();
    raiz = document.createElement('div');
    raiz.className = 'tt-raiz';
    raiz.dataset.estado = 'oculto';
    raiz.style.zIndex = cfg.zIndex;
    raiz.innerHTML = '<div class="tt-bloqueo"></div><div class="tt-foco"></div>'
      + '<div class="tt-tarjeta" role="dialog" aria-modal="true" aria-live="polite"></div>'
      + '<div class="tt-pildora" hidden></div>';
    // Hijo de <html>, no de <body>: así no hereda el zoom 0.85.
    document.documentElement.appendChild(raiz);
    [bloqueo, foco, tarjeta, pildora] = raiz.children;

    tarjeta.addEventListener('click', e => {
      const a = e.target.closest('[data-tt]')?.dataset.tt;
      if (a === 'sig') siguiente();
      else if (a === 'atras') anterior();
      else if (a === 'saltar') {
        const p = pasos[activo?.indice];
        terminar(false, { posponerOferta: p?.alSaltar === 'posponer' });
      }
    });
    pildora.addEventListener('click', e => {
      const a = e.target.closest('[data-tt]')?.dataset.tt;
      if (a === 'continuar') reanudar();
      else if (a === 'descartar') terminar(false);
    });
    bloqueo.addEventListener('click', () => {
      tarjeta.classList.remove('tt-sacude'); void tarjeta.offsetWidth; tarjeta.classList.add('tt-sacude');
    });
  }

  function inyectarEstilos() {
    if (document.getElementById('tt-estilos')) return;
    const st = document.createElement('style');
    st.id = 'tt-estilos';
    st.textContent = CSS;
    document.head.appendChild(st);
  }

  /* El body tiene zoom. Medimos un elemento de 100px para saber si getBoundingClientRect
     ya devuelve coordenadas visuales (Chrome reciente) o sin zoom (otros navegadores). */
  function escala() {
    const z = parseFloat(getComputedStyle(document.body).zoom) || 1;
    if (Math.abs(z - 1) < 0.001) return 1;
    const p = document.createElement('div');
    p.style.cssText = 'position:fixed;left:0;top:0;width:100px;height:1px;visibility:hidden;pointer-events:none';
    document.body.appendChild(p);
    const w = p.getBoundingClientRect().width;
    p.remove();
    return w ? (100 * z) / w : 1;
  }

  function rectDe(els, s) {
    let l = Infinity, t = Infinity, r = -Infinity, b = -Infinity;
    els.forEach(el => {
      const x = el.getBoundingClientRect();
      l = Math.min(l, x.left); t = Math.min(t, x.top); r = Math.max(r, x.right); b = Math.max(b, x.bottom);
    });
    // Recortado a la ventana para objetivos más grandes que la pantalla (tablas largas).
    const W = innerWidth, H = innerHeight, m = 6;
    const left = Math.max(m, l * s), top = Math.max(m, t * s);
    const right = Math.min(W - m, r * s), bottom = Math.min(H - m, b * s);
    return { left, top, right, bottom, width: Math.max(0, right - left), height: Math.max(0, bottom - top) };
  }

  async function buscar(selectores, max) {
    const sels = [].concat(selectores || []);
    if (!sels.length) return [];
    const inicio = performance.now();
    for (;;) {
      const els = sels.map(q => document.querySelector(q)).filter(visible);
      const t = performance.now() - inicio;
      if (els.length === sels.length || (els.length && t > 600) || t > max) return els;
      await pausa(100);
    }
  }

  function emitir(accion) {
    const [nombre, val] = String(accion).split(':');
    window.dispatchEvent(new CustomEvent('tada-tour', { detail: { accion: nombre, valor: val } }));
  }

  function ocultarElementos() {
    cfg.ocultarDurante.forEach(sel => document.querySelectorAll(sel).forEach(el => {
      if (!ocultos.has(el)) { ocultos.set(el, el.style.visibility); el.style.visibility = 'hidden'; }
    }));
  }
  function restaurarElementos() {
    ocultos.forEach((v, el) => { el.style.visibility = v; });
    ocultos.clear();
  }

  function limpiarPaso() {
    limpieza.forEach(f => f());
    limpieza = [];
    restaurarElementos();
    pasoMostrado = null;
  }

  /* ---------------- Posición ---------------- */
  function programar() {
    cancelAnimationFrame(raf);
    raf = requestAnimationFrame(posicionar);
  }

  function posicionar() {
    if (!pasoMostrado || raiz?.dataset.estado !== 'activo') return;
    const vivos = pasoMostrado.elementos.filter(visible);
    const r = vivos.length ? rectDe(vivos, escala()) : null;
    const pad = 8;
    if (r && r.width > 0 && r.height > 0) {
      const f = { left: r.left - pad, top: r.top - pad, width: r.width + pad * 2, height: r.height + pad * 2 };
      foco.style.transform = `translate(${f.left}px, ${f.top}px)`;
      foco.style.width = f.width + 'px';
      foco.style.height = f.height + 'px';
      foco.classList.add('visible');
      bloqueo.classList.remove('oscuro');
      colocarTarjeta({ ...f, right: f.left + f.width, bottom: f.top + f.height });
    } else {
      foco.classList.remove('visible');
      bloqueo.classList.add('oscuro');
      colocarTarjeta(null);
    }
  }

  function colocarTarjeta(r) {
    const W = innerWidth, H = innerHeight, m = 16, alto = 58; // alto = espacio del monstruo arriba de la tarjeta
    const tw = tarjeta.offsetWidth, th = tarjeta.offsetHeight;
    const paso = pasoMostrado.paso;
    let p;
    if (!r) {
      p = [(W - tw) / 2, (H - th) / 2 + alto / 2];
    } else {
      const cand = {
        derecha: [r.right + m, r.top + r.height / 2 - th / 2],
        izquierda: [r.left - m - tw, r.top + r.height / 2 - th / 2],
        abajo: [r.left + r.width / 2 - tw / 2, r.bottom + m + alto],
        arriba: [r.left + r.width / 2 - tw / 2, r.top - m - th],
      };
      const esquina = { left: W - 300, top: H - 230, right: W, bottom: H }; // donde vive el asistente
      // Cada lado se mete primero dentro de la ventana y luego se revisa que no tape el objetivo.
      const ajustar = ([x, y]) => [Math.min(Math.max(m, x), W - tw - m), Math.min(Math.max(m + alto, y), H - th - m)];
      const caja = ([x, y]) => ({ left: x, top: y - alto, right: x + tw, bottom: y + th });
      const libre = q => { const b = caja(q); return !choca(b, r) && (paso.permitirEsquina || !choca(b, esquina)); };
      const orden = [paso.posicion, 'derecha', 'abajo', 'izquierda', 'arriba'].filter(k => cand[k]);
      p = orden.map(k => ajustar(cand[k])).find(libre);
      if (!p) p = [m, H - th - m]; // objetivo enorme: abajo a la izquierda, lejos del asistente
    }
    const x = Math.round(Math.min(Math.max(m, p[0]), W - tw - m));
    const y = Math.round(Math.min(Math.max(m + alto, p[1]), H - th - m));
    if (ultimaPos && (Math.abs(ultimaPos[0] - x) > 40 || Math.abs(ultimaPos[1] - y) > 40) && !sinMovimiento()) {
      tarjeta.classList.add('tt-camina');
      clearTimeout(colocarTarjeta.t);
      colocarTarjeta.t = setTimeout(() => tarjeta.classList.remove('tt-camina'), 460);
    }
    ultimaPos = [x, y];
    tarjeta.style.transform = `translate(${x}px, ${y}px)`;
  }

  /* ---------------- Pintar ---------------- */
  function pintarTarjeta(paso, i, total, alternativa, ctx) {
    const centro = !pasoMostrado.elementos.length;
    const titulo = valor(paso.titulo, ctx);
    const texto = valor(alternativa && paso.textoAlternativo ? paso.textoAlternativo : paso.texto, ctx);
    const b = { siguiente: i === total - 1 ? 'Terminar' : 'Siguiente', atras: 'Atrás', saltar: 'Saltar tour', ...paso.botones };
    const puntos = total > 1
      ? `<div class="tt-puntos" aria-hidden="true">${Array.from({ length: total }, (_, k) => `<i class="${k === i ? 'on' : k < i ? 'ya' : ''}"></i>`).join('')}</div>`
      : '';
    const confeti = paso.confeti && !sinMovimiento()
      ? `<div class="tt-confeti" aria-hidden="true">${Array.from({ length: 14 }, (_, k) =>
          `<i style="left:${6 + k * 6.6}%;background:${['#ff4d8d', '#f5c542', '#4fc79a', '#3f84e8', '#e8432e'][k % 5]};animation-delay:${(k % 5) * 0.12}s"></i>`).join('')}</div>`
      : '';
    tarjeta.className = 'tt-tarjeta visible' + (centro ? ' tt-centro' : '');
    tarjeta.setAttribute('aria-labelledby', 'tt-titulo');
    tarjeta.innerHTML = `
      <div class="tt-monstruo">${cfg.dibujarMonstruo(paso.monstruo || 'rojo', centro ? 96 : 64)}</div>
      ${confeti}
      <div class="tt-progreso">${total > 1 ? `${i + 1} de ${total}` : ''}</div>
      <h3 id="tt-titulo">${esc(titulo)}</h3>
      <p>${esc(texto)}</p>
      ${puntos}
      <div class="tt-acciones">
        ${b.saltar ? `<button type="button" class="tt-btn tt-fantasma" data-tt="saltar">${esc(b.saltar)}</button>` : ''}
        <span class="tt-espacio"></span>
        ${i > 0 && b.atras ? `<button type="button" class="tt-btn" data-tt="atras">${esc(b.atras)}</button>` : ''}
        <button type="button" class="tt-btn tt-primario" data-tt="sig">${esc(b.siguiente)}</button>
      </div>`;
    if (!sinMovimiento()) { tarjeta.classList.remove('tt-brinca'); void tarjeta.offsetWidth; tarjeta.classList.add('tt-brinca'); }
  }

  /* ---------------- Flujo ---------------- */
  async function mostrar(i, dir = 1) {
    const gen = ++generacion;
    if (!activo) return;
    if (i < 0) i = 0;
    if (i >= pasos.length) return terminar(true);
    const paso = pasos[i];
    activo.indice = i;
    guardarSesion();
    const ctx = cfg.contexto();

    // Paso en otra página: navegar y seguir cuando app.js avise que terminó.
    const destino = vistaDe(paso);
    if (destino && cfg.vistaActual() !== destino) {
      limpiarPaso();
      raiz.dataset.estado = 'navegando';
      navegandoPorTour = true;
      cfg.navegar(destino, ctx);
      return;
    }

    limpiarPaso();
    raiz.dataset.estado = 'activo';
    pildora.hidden = true;
    document.documentElement.classList.add('tt-activo');
    ocultarElementos();
    (paso.acciones || []).forEach(emitir);
    if (paso.claseHtml) {
      document.documentElement.classList.add(paso.claseHtml);
      limpieza.push(() => document.documentElement.classList.remove(paso.claseHtml));
    }

    tarjeta.classList.add('tt-buscando');
    foco.classList.remove('visible');
    let elementos = await buscar(paso.objetivo, paso.esperaMax ?? 1500);
    if (gen !== generacion) return;
    // requiere: si ese elemento no está, el paso usa la alternativa aunque haya otros objetivos.
    if (paso.requiere && !visible(document.querySelector(paso.requiere))) elementos = [];
    let alternativa = false;
    if (!elementos.length && paso.alternativa) {
      elementos = await buscar(paso.alternativa, 400);
      if (gen !== generacion) return;
      alternativa = true;
    }
    if (!elementos.length && paso.objetivo) {
      if (paso.siNoExiste === 'saltar') return mostrar(i + dir, dir);
      alternativa = true; // se muestra centrado, con textoAlternativo si lo hay
    }

    if (elementos[0]) {
      elementos[0].scrollIntoView({ block: 'center', inline: 'nearest', behavior: sinMovimiento() ? 'auto' : 'smooth' });
      await pausa(sinMovimiento() ? 30 : 420);
      if (gen !== generacion) return;
    }

    pasoMostrado = { paso, elementos, alternativa };
    pintarTarjeta(paso, i, pasos.length, alternativa, ctx);
    posicionar();
    tarjeta.querySelector('[data-tt="sig"]')?.focus({ preventScroll: true });
  }

  function iniciar(id, { indice = 0 } = {}) {
    const ctx = cfg.contexto();
    id = id || cfg.elegirTour(ctx);
    if (id === 'mini') id = cfg.miniPorVista?.[cfg.vistaActual()];
    const lista = cfg.tours[id];
    if (!lista) { console.warn('[tour] No existe el tour', id); return; }
    montar();
    pasos = lista.filter(p => !p.condicion || p.condicion(ctx));
    activo = { tour: id, indice };
    ultimaPos = null;
    mostrar(indice, 1);
  }

  const siguiente = () => activo && mostrar(activo.indice + 1, 1);
  const anterior = () => activo && mostrar(activo.indice - 1, -1);

  function pausar() {
    if (!activo || !raiz) return;
    generacion++;
    limpiarPaso();
    raiz.dataset.estado = 'pausado';
    document.documentElement.classList.remove('tt-activo');
    const p = pasos[activo.indice];
    pildora.innerHTML = `<span class="tt-mini">${cfg.dibujarMonstruo(p?.monstruo || 'rojo', 30)}</span>`
      + '<button type="button" data-tt="continuar">Continuar tour</button>'
      + '<button type="button" class="tt-x" data-tt="descartar" aria-label="Cerrar tour">×</button>';
    pildora.hidden = false;
  }

  function reanudar() {
    if (!activo) return;
    pildora.hidden = true;
    mostrar(activo.indice, 1);
  }

  function terminar(completo, { posponerOferta = false } = {}) {
    if (!activo) return;
    generacion++;
    limpiarPaso();
    const id = activo.tour;
    posponerOferta ? posponer() : marcarVisto(id);
    activo = null;
    pasos = [];
    navegandoPorTour = false;
    escribir(sessionStorage, CLAVE_SESION, null);
    if (raiz) { raiz.dataset.estado = 'oculto'; pildora.hidden = true; }
    document.documentElement.classList.remove('tt-activo');
    window.dispatchEvent(new CustomEvent('tada-tour', { detail: { accion: 'terminado', valor: id, completo } }));
  }

  /* app.js lo llama cada vez que Inertia termina de navegar (router.on('finish')). */
  async function alTerminarNavegacion() {
    if (!activo) return;
    const paso = pasos[activo.indice];
    if (navegandoPorTour) {
      navegandoPorTour = false;
      await pausa(150);
      if (!activo) return;
      // Si no se pudo llegar (sin permiso, redirección), se salta ese paso en vez de quedarse en un ciclo.
      if (vistaDe(paso) && cfg.vistaActual() !== vistaDe(paso)) return mostrar(activo.indice + 1, 1);
      return mostrar(activo.indice, 1);
    }
    if (raiz?.dataset.estado === 'pausado') return;
    if (!vistaDe(paso) || vistaDe(paso) === cfg.vistaActual()) return mostrar(activo.indice, 1);
    pausar(); // el usuario se fue a otra página: queda la píldora "Continuar tour"
  }

  /* app.js lo llama una vez, cuando ya cargó la primera página. */
  function arrancar() {
    montar();
    const guardado = leer(sessionStorage, CLAVE_SESION);
    if (guardado?.tour && cfg.tours[guardado.tour]) {
      const ctx = cfg.contexto();
      pasos = cfg.tours[guardado.tour].filter(p => !p.condicion || p.condicion(ctx));
      activo = { tour: guardado.tour, indice: Math.min(guardado.indice || 0, Math.max(0, pasos.length - 1)) };
      const paso = pasos[activo.indice];
      if (!vistaDe(paso) || vistaDe(paso) === cfg.vistaActual()) return mostrar(activo.indice, 1);
      return pausar();
    }
    if (!cfg.autoIniciar || !cfg.vistaActual()) return;
    const id = cfg.elegirTour(cfg.contexto());
    if (!id || visto(id) || pospuesto() || innerWidth < cfg.anchoMinimo) return;
    setTimeout(() => { if (!activo) iniciar(id); }, 900);
  }

  function reiniciar() {
    escribir(localStorage, CLAVE_LOCAL, { vistos: {} });
    try { cfg.guardarRemoto?.({ vistos: {} }); } catch { /* nada */ }
  }

  /* ---------------- Eventos globales ---------------- */
  window.addEventListener('tada-tour-iniciar', e => iniciar(e.detail?.tour));
  window.addEventListener('resize', programar);
  window.addEventListener('scroll', programar, true);
  document.addEventListener('keydown', e => {
    if (raiz?.dataset.estado !== 'activo') return;
    if (e.target.closest?.('input, textarea, select, [contenteditable="true"]')) return;
    if (e.key === 'Escape') { e.preventDefault(); pausar(); }
    else if (e.key === 'ArrowRight') { e.preventDefault(); siguiente(); }
    else if (e.key === 'ArrowLeft') { e.preventDefault(); anterior(); }
  });

  return {
    arrancar, iniciar, siguiente, anterior, pausar, reanudar, terminar, reiniciar,
    alTerminarNavegacion, estaActivo: () => !!activo, visto,
  };
}

const CSS = `
.tt-raiz{position:fixed;inset:0;pointer-events:none;font-family:inherit;font-size:14px;line-height:1.4}
.tt-raiz *{box-sizing:border-box}
.tt-raiz[data-estado="oculto"],.tt-raiz[data-estado="navegando"] .tt-tarjeta,.tt-raiz[data-estado="navegando"] .tt-foco{display:none}
.tt-raiz[data-estado="pausado"] .tt-bloqueo,.tt-raiz[data-estado="pausado"] .tt-foco,.tt-raiz[data-estado="pausado"] .tt-tarjeta{display:none}
.tt-bloqueo{position:fixed;inset:0;pointer-events:auto;background:transparent;transition:background .3s}
.tt-bloqueo.oscuro,.tt-raiz[data-estado="navegando"] .tt-bloqueo{background:rgba(5,6,12,.62)}
.tt-foco{position:fixed;left:0;top:0;width:0;height:0;border-radius:12px;opacity:0;pointer-events:none;
  box-shadow:0 0 0 9999px rgba(5,6,12,.62),0 0 0 2px #3f63ff,0 0 24px 4px rgba(63,99,255,.35);
  transition:transform .45s cubic-bezier(.3,1.2,.4,1),width .45s cubic-bezier(.3,1.2,.4,1),height .45s cubic-bezier(.3,1.2,.4,1),opacity .25s}
.tt-foco.visible{opacity:1}
.tt-tarjeta{position:fixed;left:0;top:0;width:350px;max-width:calc(100vw - 32px);pointer-events:auto;
  background:#161616;color:#e8e8e8;border:1px solid #2c2c2c;border-radius:16px;padding:16px 18px 14px;
  box-shadow:0 22px 50px rgba(0,0,0,.45);opacity:0;transition:transform .45s cubic-bezier(.3,1.2,.4,1),opacity .2s}
.tt-tarjeta.visible{opacity:1}
.tt-tarjeta.tt-buscando{opacity:.35;pointer-events:none}
.tt-tarjeta.tt-centro{width:400px;text-align:center}
.tt-tarjeta.tt-centro .tt-acciones{justify-content:center}
.tt-tarjeta.tt-centro .tt-puntos{justify-content:center}
.tt-monstruo{position:absolute;top:-54px;left:18px;width:64px;height:64px;line-height:0}
.tt-centro .tt-monstruo{top:-84px;left:50%;margin-left:-48px;width:96px;height:96px}
.tt-monstruo svg{width:100%;height:100%;overflow:visible;display:block}
.tt-tarjeta.tt-brinca .tt-monstruo{animation:tt-brinca .6s cubic-bezier(.3,1.6,.5,1)}
.tt-tarjeta.tt-camina .tt-monstruo{animation:tt-camina .15s ease-in-out infinite alternate}
.tt-tarjeta.tt-sacude{animation:tt-sacude .35s}
@keyframes tt-brinca{0%{transform:translateY(16px) scale(.85)}60%{transform:translateY(-8px) scale(1.05)}100%{transform:none}}
@keyframes tt-camina{from{transform:rotate(-8deg) translateY(0)}to{transform:rotate(8deg) translateY(-4px)}}
@keyframes tt-sacude{25%{margin-left:-6px}75%{margin-left:6px}}
.tt-progreso{min-height:14px;font-size:11px;color:#8d9bff;font-family:ui-monospace,Menlo,monospace;letter-spacing:.04em;margin:2px 0 4px}
.tt-tarjeta h3{margin:0 0 6px;font-size:16px;font-weight:600;color:#fff}
.tt-tarjeta p{margin:0 0 12px;font-size:13.5px;line-height:1.55;color:#c9c9c9}
.tt-puntos{display:flex;gap:4px;margin:0 0 12px}
.tt-puntos i{width:6px;height:6px;border-radius:3px;background:#333;transition:width .25s}
.tt-puntos i.ya{background:#3a4a99}
.tt-puntos i.on{width:16px;background:#3f63ff}
.tt-acciones{display:flex;gap:8px;align-items:center}
.tt-espacio{flex:1}
.tt-btn{font:inherit;font-size:13px;line-height:1;border-radius:9px;padding:9px 13px;border:1px solid #333;background:#1f1f1f;color:#ddd;cursor:pointer}
.tt-btn:hover{border-color:#4a4a4a}
.tt-btn:focus-visible{outline:2px solid #6f8bff;outline-offset:2px}
.tt-primario{background:#1d3fd8;border-color:#1d3fd8;color:#fff}
.tt-primario:hover{background:#2a4cf0;border-color:#2a4cf0}
.tt-fantasma{background:none;border-color:transparent;color:#8a8a8a;padding-left:2px}
.tt-fantasma:hover{color:#ccc;border-color:transparent}
.tt-centro .tt-fantasma{order:3}
.tt-confeti{position:absolute;inset:0;overflow:hidden;border-radius:16px;pointer-events:none}
.tt-confeti i{position:absolute;top:-10px;width:6px;height:9px;border-radius:1px;animation:tt-cae 1.8s ease-in forwards}
@keyframes tt-cae{to{transform:translateY(240px) rotate(540deg);opacity:0}}
.tt-pildora{position:fixed;left:16px;bottom:16px;pointer-events:auto;display:flex;align-items:center;gap:6px;
  background:#1d3fd8;color:#fff;border-radius:999px;padding:5px 6px 5px 6px;box-shadow:0 10px 30px rgba(0,0,0,.35)}
.tt-pildora[hidden]{display:none}
.tt-pildora .tt-mini{width:30px;height:30px;line-height:0}
.tt-pildora .tt-mini svg{width:100%;height:100%;overflow:visible}
.tt-pildora button{font:inherit;font-size:13px;background:none;border:none;color:#fff;cursor:pointer;padding:6px 6px}
.tt-pildora .tt-x{width:26px;height:26px;border-radius:50%;padding:0;font-size:16px;line-height:1;opacity:.8}
.tt-pildora .tt-x:hover{background:rgba(255,255,255,.15);opacity:1}
:root[data-theme='light'] .tt-tarjeta{background:#fff;color:#222;border-color:#e2e2e2;box-shadow:0 22px 50px rgba(0,0,0,.18)}
:root[data-theme='light'] .tt-tarjeta h3{color:#111}
:root[data-theme='light'] .tt-tarjeta p{color:#4a4a4a}
:root[data-theme='light'] .tt-btn:not(.tt-primario):not(.tt-fantasma){background:#f4f4f4;border-color:#ddd;color:#222}
:root[data-theme='light'] .tt-puntos i{background:#ddd}
:root[data-theme='light'] .tt-puntos i.ya{background:#aab8ff}
@media (prefers-reduced-motion: reduce){.tt-raiz *,.tt-foco,.tt-tarjeta{animation:none!important;transition:none!important}}
`;
