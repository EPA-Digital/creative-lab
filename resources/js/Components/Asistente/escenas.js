// Escenas, gorros y festividades del Asistente (2026-12-04, diseño del
// equipo: asistente-epa-completo.html). Datos de dibujo tal cual del diseño:
// SVG propio, sin texto de usuarios (seguro para v-html). Los textos para
// clientes y qué festividades ve cada quien viven en monstruos.js.
/* eslint-disable */
const ojo = (x,y,r=6,p='#111') => `<circle cx="${x}" cy="${y}" r="${r}" fill="#fff"/><circle cx="${x+1}" cy="${y}" r="${r*.45}" fill="${p}"/>`;
export const MONSTRUOS = {
  rojo: `<path d="M11 30a19 19 0 0 1 38 0" fill="none" stroke="#222" stroke-width="3.5"/><rect x="14" y="20" width="32" height="32" rx="7" fill="#e8432e"/><rect x="8" y="26" width="8" height="13" rx="3" fill="#222"/><rect x="44" y="26" width="8" height="13" rx="3" fill="#222"/><circle cx="30" cy="32" r="8" fill="#fff"/><circle cx="30" cy="32" r="4" fill="#1aa3a3"/><circle cx="30" cy="32" r="1.8" fill="#111"/><path d="M22 42q8 7 16 0z" fill="#7a1a10"/>`,
  peludo: `<path d="M15 24q-6-10 0-16q0 8 6 12z" fill="#f08a24"/><path d="M45 24q6-10 0-16q0 8-6 12z" fill="#f08a24"/><circle cx="30" cy="35" r="17" fill="#3aa8d8" stroke="#3aa8d8" stroke-width="5" stroke-dasharray="2 2.5"/>${ojo(24,30,5.5)}${ojo(36,30,5.5)}<path d="M21 40q9 10 18 0z" fill="#8a1d2c"/>`,
  peludoDormido: `<path d="M15 24q-6-10 0-16q0 8 6 12z" fill="#f08a24"/><path d="M45 24q6-10 0-16q0 8-6 12z" fill="#f08a24"/><circle cx="30" cy="35" r="17" fill="#3aa8d8" stroke="#3aa8d8" stroke-width="5" stroke-dasharray="2 2.5"/><path d="M20 31q4 3 8 0M32 31q4 3 8 0" stroke="#111" stroke-width="2" fill="none"/><ellipse cx="30" cy="42" rx="3" ry="2" fill="#8a1d2c"/>`,
  verde: `<path d="M17 30L2 18 6 29 0 35 17 40z" fill="#2f8a64"/><path d="M43 30L58 18 54 29 60 35 43 40z" fill="#2f8a64"/><rect x="15" y="19" width="30" height="32" rx="7" fill="#4fc79a"/><circle cx="24" cy="31" r="5.5" fill="none" stroke="#111" stroke-width="2"/><circle cx="36" cy="31" r="5.5" fill="none" stroke="#111" stroke-width="2"/><path d="M21 31q3-3 6 0M33 31q3-3 6 0" stroke="#111" stroke-width="1.6" fill="none"/><path d="M23 41q7 7 14 0z" fill="#8a1d2c"/><circle cx="19" cy="38" r="2" fill="#f28b9b"/><circle cx="41" cy="38" r="2" fill="#f28b9b"/>`,
  gotita: `<path d="M30 14q-3-8 4-10" stroke="#f0a020" stroke-width="2" fill="none"/><circle cx="35" cy="4" r="2.8" fill="#e8432e"/><path d="M30 14C42 26 46 34 46 40a16 16 0 0 1-32 0C14 34 18 26 30 14z" fill="#f5c542"/><circle cx="25" cy="36" r="2.4" fill="#111"/><circle cx="35" cy="36" r="2.4" fill="#111"/><circle cx="21" cy="41" r="2.2" fill="#f28b9b"/><circle cx="39" cy="41" r="2.2" fill="#f28b9b"/><path d="M25 42q5 5 10 0z" fill="#8a1d2c"/><path d="M30 47l1.2 2.5 2.7.3-2 1.8.6 2.7-2.5-1.4-2.5 1.4.6-2.7-2-1.8 2.7-.3z" fill="#fff"/>`,
  libros: `<rect x="18" y="4" width="6" height="22" rx="1" fill="#2f6fd6"/><rect x="24" y="2" width="6" height="24" rx="1" fill="#6b8a6e"/><rect x="30" y="5" width="6" height="21" rx="1" fill="#3f84e8"/><rect x="36" y="7" width="6" height="19" rx="1" fill="#2559b0"/><circle cx="30" cy="38" r="15" fill="#2f6fd6" stroke="#2f6fd6" stroke-width="5" stroke-dasharray="2 2.5"/>${ojo(24,35,6,'#1a5fb4')}${ojo(37,35,6,'#1a5fb4')}<circle cx="24" cy="35" r="6.5" fill="none" stroke="#111" stroke-width="1.6"/><circle cx="37" cy="35" r="6.5" fill="none" stroke="#111" stroke-width="1.6"/><path d="M24 44q6 6 12 0z" fill="#8a1d2c"/>`
};

/* Accesorios que se dibujan encima del monstruo */
export const ACCESORIOS = {
  cafe: `<rect x="44" y="40" width="11" height="12" rx="2" fill="#fff"/><path d="M55 43q4 0 4 3t-4 3" fill="none" stroke="#fff" stroke-width="1.8"/><rect x="44" y="40" width="11" height="3" fill="#7b4a2a"/><path class="vapor" d="M47 37q-2-3 0-5" stroke="#bbb" stroke-width="1.4" fill="none"/><path class="vapor" d="M52 37q-2-3 0-5" stroke="#bbb" stroke-width="1.4" fill="none"/>`,
  taco: `<path d="M40 54a10 10 0 0 1 20 0z" fill="#f2c14e"/><path d="M42 50q2-3 4 0t4 0 4 0 4 0" stroke="#4caf50" stroke-width="2.2" fill="none"/><circle cx="47" cy="48" r="1.6" fill="#e8432e"/><circle cx="53" cy="48" r="1.6" fill="#e8432e"/>`,
  laptop: `<rect x="38" y="40" width="20" height="13" rx="1.5" fill="#2a2a2a" stroke="#666" stroke-width="1.2"/><rect x="41" y="44" width="10" height="1.6" fill="#4fc79a"/><rect x="41" y="47.5" width="13" height="1.6" fill="#3f63ff"/><rect x="35" y="53" width="26" height="2.5" rx="1" fill="#666"/>`,
  luna: `<path d="M50 2a8 8 0 1 0 8 11a6.5 6.5 0 1 1-8-11z" fill="#f5e08a"/><text class="zz" x="44" y="20" font-size="7" fill="#9fb3ff" font-family="sans-serif">z</text><text class="zz" x="48" y="14" font-size="9" fill="#9fb3ff" font-family="sans-serif">z</text>`,
  confeti: `<rect class="conf" x="6" y="6" width="3" height="5" fill="#e8432e"/><rect class="conf" x="50" y="4" width="3" height="5" fill="#4fc79a"/><rect class="conf" x="2" y="22" width="3" height="5" fill="#f5c542"/><rect class="conf" x="55" y="20" width="3" height="5" fill="#3f84e8"/><rect class="conf" x="12" y="0" width="3" height="5" fill="#f08a24"/>`,
  grafica: `<rect x="44" y="38" width="15" height="15" rx="2" fill="#fff"/><rect x="46.5" y="46" width="2.5" height="5" fill="#3f63ff"/><rect x="50.5" y="43" width="2.5" height="8" fill="#4fc79a"/><rect x="54.5" y="40.5" width="2.5" height="10.5" fill="#e8432e"/>`
};


/* ===== Gorros de temporada: se dibujan solos sobre cada monstruo ===== */
const CABEZA = { rojo:[30,13], peludo:[30,17], peludoDormido:[30,17], verde:[30,19], gotita:[29,17], libros:[30,4] };
const GORROS = {
  santa: `<path d="M-11 0C-8-10-2-17 8-16C5-12 4-6 11 0z" fill="#d62828"/><circle cx="8" cy="-16" r="2.8" fill="#fff"/><rect x="-12.5" y="-2.5" width="25" height="5" rx="2.5" fill="#fff"/>`,
  corazon: `<path class="latido" d="M0-3C-6-8-8-13-4-15C-2-16 0-14 0-13C0-14 2-16 4-15C8-13 6-8 0-3z" fill="#ff4d8d"/>`,
  sombrero: `<ellipse cx="0" cy="0" rx="16" ry="3.5" fill="#d9a441"/><path d="M-7 0C-7-9-4-12 0-12S7-9 7 0z" fill="#d9a441"/><path d="M-6.5-3h13" stroke="#1f8a3b" stroke-width="1.6"/><path d="M-6-5.5h12" stroke="#fff" stroke-width="1"/><path d="M-6-1h12" stroke="#c62828" stroke-width="1"/>`,
  fiesta: `<path d="M-8 0L0-18L8 0z" fill="#ff4d8d"/><path d="M-5.3-6h10.6M-2.6-12h5.2" stroke="#f5c542" stroke-width="2"/><circle cx="0" cy="-18" r="2.2" fill="#f5c542"/>`,
  corona: `<path d="M-10 0V-10L-5-5L0-13L5-5L10-10V0z" fill="#f5c542" stroke="#c9961a" stroke-width=".8"/><circle cx="0" cy="-5" r="1.6" fill="#e8432e"/>`,
  bruja: `<path d="M-15 0h30L5-4L-1-21L-6-4z" fill="#3a1f5c"/><rect x="-6.5" y="-6" width="13" height="2.2" fill="#ff9f1c"/>`,
  flor: `<circle cx="-9" cy="-1" r="4.2" fill="#ff9f1c"/><circle cx="-9" cy="-1" r="1.6" fill="#d96c00"/><circle cx="-2" cy="-4" r="3.2" fill="#ffb627"/><circle cx="-2" cy="-4" r="1.2" fill="#d96c00"/><circle cx="5" cy="-2" r="2.6" fill="#ff9f1c"/>`
};
let gorroEscena = null;
export function gorro(n){
  const t = temporadaActual();
  const g = gorroEscena || (t && t.gorro);
  if (!g || g === 'ninguno' || !CABEZA[n]) return '';
  const [x, y] = CABEZA[n];
  return `<g transform="translate(${x} ${y}) rotate(-10)">${GORROS[g]}</g>`;
}

/* ===== Calendario de festividades =====
   cuando: regla de fecha. Las fechas que se mueven (Semana Santa, puentes, Buen Fin, Día del Padre) se calculan solas cada año.
   Se revisan en orden: la primera que coincide gana, por eso los días específicos van antes que las temporadas largas.
   probabilidad: qué tan seguido sale la escena de la festividad en vez de la del día (1 = siempre). */
const DIA = 864e5;
const utc = (a, m, d) => Date.UTC(a, m - 1, d);
function nEsimo(anio, mes, diaSemana, n){          // ej. tercer lunes de noviembre: nEsimo(a, 11, 1, 3)
  const primero = new Date(utc(anio, mes, 1)).getUTCDay();
  return utc(anio, mes, 1 + ((diaSemana - primero + 7) % 7) + (n - 1) * 7);
}
function pascua(anio){                               // Domingo de Pascua (algoritmo gregoriano anónimo)
  const a=anio%19, b=Math.floor(anio/100), c=anio%100, d=Math.floor(b/4), e=b%4, f=Math.floor((b+8)/25), g=Math.floor((b-f+1)/3),
        h=(19*a+b-d-g+15)%30, i=Math.floor(c/4), k=c%4, l=(32+2*e+2*i-h-k)%7, m=Math.floor((a+11*h+22*l)/451);
  return utc(anio, Math.floor((h+l-7*m+114)/31), ((h+l-7*m+114)%31)+1);
}
const CUANDO = {
  dia:   md => f => f.mmdd === md,
  rango: (a, b) => f => a <= b ? (f.mmdd >= a && f.mmdd <= b) : (f.mmdd >= a || f.mmdd <= b),
  entre: (desde, hasta) => f => { const t = utc(f.anio, f.mes, f.dia); return t >= desde(f.anio) && t <= hasta(f.anio); }
};
export const TEMPORADAS = [
  { id:'inocentes', cuando:CUANDO.dia('12-28'), etiqueta:'Día de los Santos Inocentes', escenas:['inocentes'], probabilidad:1,
    mensaje:'Inocente palomita: el budget sigue ahí. Pero ya que estás, revisa el pacing.' },
  { id:'nochebuena', cuando:CUANDO.rango('12-24','12-25'), etiqueta:'Navidad', gorro:'santa', escenas:['nochebuena'], probabilidad:1,
    mensaje:'¡Feliz Navidad! Hoy el pacing también descansa (más o menos).' },
  { id:'anio-nuevo', cuando:CUANDO.rango('12-31','01-01'), etiqueta:'Año Nuevo', escenas:['anioNuevo'], probabilidad:1,
    mensaje:'¡Feliz año nuevo! Metas: 12 uvas y un ROAS más alto.' },
  { id:'reyes', cuando:CUANDO.dia('01-06'), etiqueta:'Día de Reyes', escenas:['reyes'], probabilidad:1,
    mensaje:'Día de Reyes: al que le salga el muñeco, paga los tamales.' },
  { id:'guadalupe-reyes', cuando:CUANDO.dia('12-12'), etiqueta:'Arranca el Guadalupe-Reyes', gorro:'santa', escenas:['maraton'], probabilidad:1,
    mensaje:'Arrancó el maratón Guadalupe-Reyes. Hidrátate (con ponche).' },
  { id:'posadas', cuando:CUANDO.rango('12-16','12-23'), etiqueta:'Posadas', gorro:'santa', escenas:['posada','karaoke','tuki'], probabilidad:.7,
    mensaje:'¡Ya es posada! El pacing puede esperar a que rompan la piñata.' },
  { id:'navidad', cuando:CUANDO.rango('12-01','12-31'), etiqueta:'Temporada navideña', gorro:'santa', escenas:['navidad','karaoke','maraton','tuki'], probabilidad:.5,
    mensaje:'Jo jo jo. ¿Ya revisaste el pacing antes de las vacaciones?' },
  { id:'cuesta-enero', cuando:CUANDO.rango('01-02','01-05'), etiqueta:'Guadalupe-Reyes', escenas:['maraton'], probabilidad:.5,
    mensaje:'Último tramo del Guadalupe-Reyes. Ya casi llega la rosca.' },
  { id:'candelaria', cuando:CUANDO.dia('02-02'), etiqueta:'Día de la Candelaria', escenas:['candelaria'], probabilidad:1,
    mensaje:'Día de la Candelaria: hoy se pagan los tamales.' },
  { id:'constitucion', cuando:CUANDO.entre(a => nEsimo(a,2,1,1) - 3*DIA, a => nEsimo(a,2,1,1)), etiqueta:'Día de la Constitución', escenas:['constitucion'], probabilidad:1,
    mensaje:'Puente por la Constitución. Deja el pacing listo antes de irte.' },
  { id:'san-valentin', cuando:CUANDO.dia('02-14'), etiqueta:'Amor y amistad', gorro:'corazon', escenas:['amor'], probabilidad:1,
    mensaje:'Feliz día del amor y la amistad. Tu budget también te quiere.' },
  { id:'amor', cuando:CUANDO.rango('02-01','02-13'), etiqueta:'Mes del amor', gorro:'corazon', escenas:['amor'], probabilidad:.4,
    mensaje:'Mes del amor y la amistad. Tu budget también te quiere.' },
  { id:'bandera', cuando:CUANDO.dia('02-24'), etiqueta:'Día de la Bandera', escenas:['bandera'], probabilidad:1,
    mensaje:'Día de la Bandera. Saludito al pacing.' },
  { id:'juarez', cuando:CUANDO.entre(a => nEsimo(a,3,1,3) - 3*DIA, a => nEsimo(a,3,1,3)), etiqueta:'Natalicio de Benito Juárez', escenas:['juarez'], probabilidad:1,
    mensaje:'Puente por Benito Juárez. El respeto al budget ajeno es la paz.' },
  { id:'nino', cuando:CUANDO.dia('04-30'), etiqueta:'Día del Niño', escenas:['pinata'], probabilidad:1,
    mensaje:'¡Feliz Día del Niño! Hoy se vale romper la piñata.' },
  { id:'semana-santa', cuando:CUANDO.entre(a => pascua(a) - 7*DIA, a => pascua(a) + 6*DIA), etiqueta:'Vacaciones de Semana Santa', escenas:['playa'], probabilidad:.6,
    mensaje:'Vacaciones de Semana Santa. Las campañas no se van a la playa, tú sí.' },
  { id:'trabajo', cuando:CUANDO.dia('05-01'), etiqueta:'Día del Trabajo', escenas:['trabajo'], probabilidad:1,
    mensaje:'Día del Trabajo: hoy no se trabaja (las campañas sí).' },
  { id:'madres', cuando:CUANDO.dia('05-10'), etiqueta:'Día de las Madres', escenas:['madres'], probabilidad:1,
    mensaje:'¡Feliz 10 de mayo! Ya le hablaste a tu mamá, ¿verdad?' },
  { id:'maestro', cuando:CUANDO.dia('05-15'), etiqueta:'Día del Maestro', escenas:['maestro'], probabilidad:1,
    mensaje:'Feliz Día del Maestro, sobre todo a quien te enseñó a leer un CPA.' },
  { id:'padre', cuando:CUANDO.entre(a => nEsimo(a,6,0,3) - 2*DIA, a => nEsimo(a,6,0,3)), etiqueta:'Día del Padre', escenas:['padre'], probabilidad:1,
    mensaje:'Día del Padre: carne asada y reporte semanal.' },
  { id:'verano', cuando:CUANDO.rango('07-15','08-15'), etiqueta:'Vacaciones de verano', escenas:['verano'], probabilidad:.4,
    mensaje:'Vacaciones de verano. Fuera de la oficina, dentro del budget.' },
  { id:'grito', cuando:CUANDO.rango('09-15','09-16'), etiqueta:'Noche del Grito', gorro:'sombrero', escenas:['grito'], probabilidad:1,
    mensaje:'¡Viva México! Hoy toca pozole y grito.' },
  { id:'patrias', cuando:CUANDO.rango('09-01','09-14'), etiqueta:'Mes patrio', gorro:'sombrero', escenas:['patrias'], probabilidad:.5,
    mensaje:'¡Viva México! Y que viva el ROAS.' },
  { id:'halloween', cuando:CUANDO.dia('10-31'), etiqueta:'Halloween', escenas:['halloween'], probabilidad:1,
    mensaje:'¡Dulce o truco! El truco es no pasarse del budget.' },
  { id:'muertos', cuando:CUANDO.rango('10-28','11-02'), etiqueta:'Día de Muertos', gorro:'flor', escenas:['altar'], probabilidad:.7,
    mensaje:'Ponle su ofrenda al pacing para que no se nos muera.' },
  { id:'revolucion', cuando:CUANDO.entre(a => nEsimo(a,11,1,3), a => nEsimo(a,11,1,3)), etiqueta:'Día de la Revolución', gorro:'sombrero', escenas:['revolucion'], probabilidad:1,
    mensaje:'Día de la Revolución: tierra, libertad y puente.' },
  { id:'buen-fin', cuando:CUANDO.entre(a => nEsimo(a,11,1,3) - 4*DIA, a => nEsimo(a,11,1,3) - DIA), etiqueta:'Buen Fin', escenas:['buenfin'], probabilidad:.8,
    mensaje:'Buen Fin: los CPM van a volar. Ojo con el pacing.' }
];
// Fecha local del navegador. Para probar: ?fecha=2026-09-15 o ?temporada=grito (o "ninguna").
const parametro = (k) => { try { return new URLSearchParams(window.location.search).get(k); } catch { return null; } };
export function hoyFecha(){
  const forzada = parametro('fecha');
  const d = forzada && /^\d{4}-\d{2}-\d{2}$/.test(forzada) ? new Date(forzada + 'T12:00:00') : new Date();
  const dos = n => String(n).padStart(2, '0');
  return { anio: d.getFullYear(), mes: d.getMonth() + 1, dia: d.getDate(), mmdd: dos(d.getMonth() + 1) + '-' + dos(d.getDate()) };
}
export function temporadaActual(){
  const forzada = parametro('temporada');
  if (forzada === 'ninguna') return null;
  if (forzada) return TEMPORADAS.find(t => t.id === forzada) || null;
  const f = hoyFecha();
  return TEMPORADAS.find(t => filtroTemporada(t) && t.cuando(f)) || null;
}
// Qué festividades aplican a quien está viendo (lo fija monstruos.js).
let filtroTemporada = () => true;
export function filtrarTemporadas(fn){ filtroTemporada = fn; }

/* Accesorios extra para escenas */
ACCESORIOS.goggles = `<rect x="19" y="32" width="22" height="8" rx="4" fill="#1d3fd8" opacity=".9"/><circle cx="25" cy="36" r="3" fill="#bfe6ff"/><circle cx="35" cy="36" r="3" fill="#bfe6ff"/>`;
ACCESORIOS.banda = `<rect x="15" y="21" width="30" height="4" fill="#e8432e"/><path d="M45 23l6-3-1 6z" fill="#e8432e"/>`;

ACCESORIOS.serio = `<path d="M18 23l9 2.5M42 23l-9 2.5" stroke="#111" stroke-width="2.2" stroke-linecap="round"/>`;

ACCESORIOS.lentesSol = `<rect x="17" y="26" width="11" height="7" rx="2.5" fill="#111"/><rect x="32" y="26" width="11" height="7" rx="2.5" fill="#111"/><path d="M28 29h4" stroke="#111" stroke-width="1.5"/>`;
ACCESORIOS.revolucionario = `<path d="M16 38L44 52M44 38L16 52" stroke="#7a5a2a" stroke-width="3"/><path d="M16 38L44 52M44 38L16 52" stroke="#d9a441" stroke-width="1" stroke-dasharray="1.5 2"/><path d="M21 41q4-5 9-1q5-4 9 1q-4 2-9 0q-5 2-9 0z" fill="#2a1a10"/>`;
ACCESORIOS.dorsal = `<rect x="22" y="44" width="16" height="8" fill="#fff"/><text x="30" y="50.2" text-anchor="middle" font-size="5.5" font-weight="700" fill="#e8432e" font-family="sans-serif">G-R</text>`;

/* Globo de texto dentro de una escena */
const BUR = (txt, x, y, w, c = '#111') => `<rect x="${x}" y="${y}" width="${w}" height="14" rx="6" fill="#fff"/><text x="${x+w/2}" y="${y+9.6}" text-anchor="middle" font-size="5.6" font-weight="700" fill="${c}" font-family="sans-serif">${txt}</text>`;
const FUEGOS = l => l.map(([x,y,c],i) => `<circle class="fuego" style="animation-delay:${i*.6}s" cx="${x}" cy="${y}" r="10" fill="none" stroke="${c}" stroke-width="1.5" stroke-dasharray="2 2"/>`).join('');
const VAPOR = l => l.map(([x,y]) => `<path class="vapor" d="M${x} ${y}q-3-5 0-9" stroke="#ddd" stroke-width="1.4" fill="none"/>`).join('');
const CORAZONES = xs => xs.map((x,i) => `<path class="sube" style="animation-delay:${i*-.7}s" d="M${x} 78c-3-2-4-5-2-6c1-.5 2 .3 2 .8c0-.5 1-1.3 2-.8c2 1 1 4-2 6z" fill="#ff7ab0"/>`).join('');
const ESTRELLA = (cx, cy, k = 1, c = '#ff4d8d') => `<g transform="translate(${cx} ${cy}) scale(${k})"><path d="M0-16L4-6L16-4L6 3L10 14L0 8L-10 14L-6 3L-16-4L-4-6z" fill="${c}"/><circle r="6" fill="#f5c542"/><path d="M-3 12v6M3 12v6M14 2l4 3M-14 2l-4 3" stroke="#3fe0ff" stroke-width="1"/></g>`;

/* Pone un monstruo dentro de una escena: P(nombre, x, y, escala, animación, retraso, accesorio) */
const P = (n, x, y, s = .6, anim = '', delay = 0, acc = '') =>
  `<g transform="translate(${x} ${y}) scale(${s})"><g class="m ${anim}" style="animation-delay:${delay}s">${MONSTRUOS[n]}${acc ? ACCESORIOS[acc] : ''}${gorro(n)}</g></g>`;
const LUCES = (a, b) => `<polygon class="luz" opacity=".3" points="${a}" fill="#ff3fa4"/><polygon class="luz" opacity=".3" style="animation-delay:.5s" points="${b}" fill="#3fe0ff"/>`;
const NOTAS = (x1, y1, x2, y2) => `<text class="nota" x="${x1}" y="${y1}" font-size="9" fill="#fff">♪</text><text class="nota" style="animation-delay:1s" x="${x2}" y="${y2}" font-size="9" fill="#fff">♫</text>`;
const PISTA_F1 = 'M18 33 C30 8 50 30 60 18 S90 8 102 30';

/* Escenas animadas (viewBox 120 x 80). Agrega las que quieras aquí. */
export const ESCENAS = {
  antro: { nombre: 'En el antro', svg: () => `
    <rect width="120" height="80" fill="#140b2e"/>
    ${LUCES('60,4 14,80 34,80', '60,4 86,80 106,80')}
    <polygon class="luz" opacity=".3" style="animation-delay:.9s" points="60,4 50,80 70,80" fill="#f5c542"/>
    <rect y="70" width="120" height="10" fill="#22134a"/>
    <line x1="60" y1="0" x2="60" y2="7" stroke="#888" stroke-width=".8"/>
    <g class="gira"><circle cx="60" cy="12" r="5.5" fill="#d7deef"/><path d="M54.5 12h11M60 6.5v11M55.5 9h9M55.5 15h9" stroke="#8a93a8" stroke-width=".6"/></g>
    ${P('rojo',2,36,.6,'baila',0)}${P('peludo',30,34,.6,'baila',.15)}${P('verde',58,36,.6,'baila',.3)}${P('gotita',86,34,.6,'baila',.45)}
    ${NOTAS(12,24,100,22)}` },

  dj: { nombre: 'Modo DJ', svg: () => `
    <rect width="120" height="80" fill="#0c1030"/>
    ${LUCES('20,0 0,60 14,60', '100,0 106,60 120,60')}
    ${P('rojo',40,12,.66,'cabeceo')}
    <rect x="26" y="48" width="68" height="26" rx="3" fill="#1e1e1e" stroke="#1d3fd8" stroke-width="1.2"/>
    <g class="gira"><circle cx="42" cy="55" r="5" fill="#0b0b0b" stroke="#555"/><line x1="42" y1="50.5" x2="42" y2="55" stroke="#fff" stroke-width=".8"/></g>
    <g class="gira" style="animation-duration:.9s"><circle cx="78" cy="55" r="5" fill="#0b0b0b" stroke="#555"/><line x1="78" y1="50.5" x2="78" y2="55" stroke="#fff" stroke-width=".8"/></g>
    <rect x="54" y="52" width="12" height="2" fill="#4fc79a"/><rect x="54" y="56" width="8" height="2" fill="#f5c542"/>
    <text x="60" y="69" text-anchor="middle" font-size="7" font-weight="700" fill="#6f8bff" font-family="sans-serif">DJ EPA</text>
    ${P('gotita',0,46,.45,'baila')}${P('peludo',94,46,.45,'baila',.2)}
    ${NOTAS(28,20,88,18)}` },

  nadando: { nombre: 'Nadando', svg: () => `
    <rect width="120" height="80" fill="#8fd3f4"/>
    <circle cx="104" cy="13" r="7" fill="#ffd54a"/>
    <path class="brazo" d="M40 38q-10-6-8-16" stroke="#f5c542" stroke-width="3.5" fill="none" stroke-linecap="round"/>
    <path class="brazo b" d="M80 38q10-6 8-16" stroke="#f5c542" stroke-width="3.5" fill="none" stroke-linecap="round"/>
    ${P('gotita',38,8,.72,'flota',0,'goggles')}
    <rect y="42" width="120" height="38" fill="#1f7fd1" opacity=".9"/>
    <g class="olas"><path d="M0 42q5-4 10 0t10 0 10 0 10 0 10 0 10 0 10 0 10 0 10 0 10 0 10 0 10 0 10 0 10 0" fill="none" stroke="#fff" stroke-width="1.5" opacity=".85"/></g>
    <circle class="burbuja" cx="40" cy="58" r="1.6" fill="#fff"/><circle class="burbuja" style="animation-delay:.7s" cx="82" cy="62" r="1.4" fill="#fff"/><circle class="burbuja" style="animation-delay:1.3s" cx="60" cy="66" r="1.2" fill="#fff"/>` },

  corriendo: { nombre: 'Corriendo', svg: () => `
    <rect width="120" height="80" fill="#1c3b2c"/>
    <line class="suelo" x1="0" y1="73" x2="120" y2="73" stroke="#6fbf8f" stroke-width="2" stroke-dasharray="8 6"/>
    <g class="vel"><line x1="8" y1="28" x2="24" y2="28" stroke="#6fbf8f" stroke-width="1.5"/><line x1="4" y1="38" x2="22" y2="38" stroke="#6fbf8f" stroke-width="1.5"/></g>
    <g class="pierna"><line x1="54" y1="44" x2="54" y2="68" stroke="#2f8a64" stroke-width="3.5" stroke-linecap="round"/></g>
    <g class="pierna b"><line x1="66" y1="44" x2="66" y2="68" stroke="#2f8a64" stroke-width="3.5" stroke-linecap="round"/></g>
    ${P('verde',39,8,.7,'trota',0,'banda')}
    <circle class="burbuja" cx="82" cy="20" r="1.8" fill="#bfe6ff"/>` },

  bici: { nombre: 'En bici', svg: () => `
    <rect width="120" height="80" fill="#1b2a3a"/>
    <line class="suelo" x1="0" y1="76" x2="120" y2="76" stroke="#4a6a8a" stroke-width="2" stroke-dasharray="8 6"/>
    <g class="gira"><circle cx="34" cy="62" r="12" fill="none" stroke="#ddd" stroke-width="2"/><path d="M22 62h24M34 50v24M25.5 53.5l17 17M42.5 53.5l-17 17" stroke="#888" stroke-width=".7"/></g>
    <g class="gira"><circle cx="86" cy="62" r="12" fill="none" stroke="#ddd" stroke-width="2"/><path d="M74 62h24M86 50v24M77.5 53.5l17 17M94.5 53.5l-17 17" stroke="#888" stroke-width=".7"/></g>
    <path d="M34 62L56 62L74 44L86 62M56 62L48 44L74 44M74 44l3-7" stroke="#e8432e" stroke-width="2.5" fill="none" stroke-linejoin="round" stroke-linecap="round"/>
    <g class="gira" style="animation-duration:.6s"><line x1="51" y1="62" x2="61" y2="62" stroke="#ddd" stroke-width="2"/></g>
    ${P('libros',26,5,.66,'trota')}
    <path d="M58 30L77 37" stroke="#2f6fd6" stroke-width="2.5" stroke-linecap="round"/>` },

  yoga: { nombre: 'Haciendo yoga', svg: () => `
    <rect width="120" height="80" fill="#2a1f3d"/>
    <rect x="22" y="68" width="76" height="5" rx="2.5" fill="#8a5cf5"/>
    <g class="m respira">
      <path d="M47 42L60 5L73 42" fill="none" stroke="#3aa8d8" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>
      <ellipse cx="60" cy="66" rx="18" ry="5" fill="#3aa8d8"/>
      <g transform="translate(37 20) scale(.77)">${MONSTRUOS.peludoDormido}</g>
    </g>
    <text class="nota" x="90" y="32" font-size="8" fill="#cbb6ff" font-family="sans-serif">om</text>
    <text class="nota" style="animation-delay:1s" x="18" y="28" font-size="7" fill="#cbb6ff" font-family="sans-serif">om</text>` },

  videojuego: { nombre: 'Jugando videojuegos', svg: () => `
    <rect width="120" height="80" fill="#121212"/>
    <rect x="6" y="6" width="68" height="44" rx="3" fill="#000" stroke="#444" stroke-width="1.5"/>
    <svg x="9" y="9" width="62" height="38" viewBox="0 0 62 38">
      <rect width="62" height="38" fill="#2b1b4a"/>
      <path d="M0 27V15h6V9h5v18h4V11h6v16h5V17h6v10h5V9h7v18h4V19h5v8h4v-14h6v14z" fill="#151030"/>
      <rect y="27" width="62" height="11" fill="#333"/>
      <line class="suelo" x1="0" y1="32.5" x2="62" y2="32.5" stroke="#f5c542" stroke-dasharray="4 3" stroke-width=".8"/>
      <g class="auto"><rect x="0" y="28" width="9" height="4" rx="1" fill="#4fc79a"/></g>
      <g class="auto" style="animation-delay:.35s"><rect x="0" y="33" width="9" height="4" rx="1" fill="#eee"/><circle class="sirena" cx="4.5" cy="32.5" r="1.3" fill="#e8432e"/></g>
      <text x="60" y="7" text-anchor="end" font-size="6" fill="#f5c542" font-family="sans-serif">★★★★</text>
    </svg>
    <rect x="30" y="50" width="20" height="3" fill="#333"/>
    <ellipse cx="96" cy="73" rx="22" ry="8" fill="#5a3a8a"/>
    ${P('rojo',74,24,.72,'cabeceo')}
    <g class="control"><rect x="86" y="62" width="18" height="8" rx="3.5" fill="#333"/><circle cx="90" cy="66" r="1.2" fill="#888"/><circle cx="99" cy="65" r="1" fill="#e8432e"/><circle cx="101" cy="67" r="1" fill="#3f63ff"/></g>` },

  jugandoF1: { nombre: 'Jugando F1', svg: () => `
    <rect width="120" height="80" fill="#0e0e0e"/>
    <rect x="8" y="4" width="104" height="38" rx="3" fill="#000" stroke="#444" stroke-width="1.5"/>
    <rect x="11" y="7" width="98" height="32" fill="#1c5a2a"/>
    <path d="${PISTA_F1}" stroke="#555" stroke-width="6" fill="none" stroke-linecap="round"/>
    <path d="${PISTA_F1}" stroke="#fff" stroke-width=".5" stroke-dasharray="2 3" fill="none"/>
    <g><rect x="-4" y="-1.8" width="8" height="3.6" rx="1" fill="#e8432e"/><animateMotion dur="2.4s" repeatCount="indefinite" rotate="auto" path="${PISTA_F1}"/></g>
    <g><rect x="-4" y="-1.8" width="8" height="3.6" rx="1" fill="#3f84e8"/><animateMotion dur="2.4s" begin="-0.35s" repeatCount="indefinite" rotate="auto" path="${PISTA_F1}"/></g>
    <path d="M98 10h3v3h-3zM104 10h3v3h-3zM101 13h3v3h-3z" fill="#fff"/>
    <rect x="34" y="48" width="52" height="32" rx="8" fill="#2a2a2a"/>
    ${P('verde',40,30,.66,'volante')}
    <g class="gira-vol"><circle cx="60" cy="67" r="9" fill="none" stroke="#111" stroke-width="3.5"/><rect x="51" y="65.5" width="18" height="3" fill="#111"/><circle cx="60" cy="67" r="2" fill="#e8432e"/></g>` },

  viendoF1: { nombre: 'Viendo la F1', svg: () => `
    <rect width="120" height="80" fill="#15151f"/>
    <rect x="22" y="3" width="76" height="38" rx="3" fill="#000" stroke="#444" stroke-width="1.5"/>
    <svg x="25" y="6" width="70" height="32" viewBox="0 0 70 32">
      <rect width="70" height="32" fill="#2c6b3a"/><rect y="14" width="70" height="10" fill="#555"/>
      <line class="suelo" x1="0" y1="19" x2="70" y2="19" stroke="#fff" stroke-dasharray="4 3" stroke-width=".6"/>
      <rect class="zoom" x="0" y="16.5" width="12" height="5" rx="1.5" fill="#e8432e"/>
      <rect class="zoom" style="animation-delay:.4s" x="0" y="16.5" width="12" height="5" rx="1.5" fill="#3f84e8"/>
      <text x="3" y="7" font-size="5" fill="#fff" font-family="sans-serif">LAP 52/57</text>
    </svg>
    <rect x="6" y="50" width="108" height="14" rx="5" fill="#4a2f78"/>
    ${P('peludo',10,30,.55,'emocion')}${P('gotita',44,28,.55,'emocion',.3)}${P('libros',78,30,.55,'emocion',.6)}
    <rect x="4" y="62" width="112" height="14" rx="5" fill="#5a3a8a"/>
    <path d="M52 64l2 10h8l2-10z" fill="#fff"/><path d="M55.5 64l1 10M60.5 64l-1 10" stroke="#e8432e" stroke-width="1.5"/>
    <circle cx="55" cy="63" r="2" fill="#ffe08a"/><circle cx="59" cy="62" r="2" fill="#ffe08a"/><circle cx="62" cy="63.5" r="1.8" fill="#ffe08a"/>` },

  dormido: { nombre: 'Dormido', svg: () => `
    <rect width="120" height="80" fill="#101425"/>
    <circle cx="14" cy="12" r=".8" fill="#fff"/><circle cx="30" cy="22" r=".6" fill="#fff"/><circle cx="96" cy="40" r=".7" fill="#fff"/><circle cx="20" cy="50" r=".6" fill="#fff"/>
    ${P('peludoDormido',35,14,.8,'respira',0,'luna')}` },

  panzon: { nombre: 'Modo panzón', etiqueta:'Sobremesa', mensaje:'Modo panzón: el taco pegó duro. Pregúntame algo para despertar.', svg: () => `
    <rect width="120" height="80" fill="#2a2030"/>
    <rect x="84" y="8" width="26" height="22" rx="2" fill="#f5b25a" opacity=".35"/><path d="M97 8v22M84 19h26" stroke="#2a2030" stroke-width="1.5"/>
    ${P('peludoDormido',35,12,.75,'respira')}
    <ellipse class="panza" cx="58" cy="50" rx="15" ry="10" fill="#4cbbe6"/><circle cx="58" cy="54" r="1" fill="#2a7fa8"/>
    <circle class="suenio" cx="66" cy="42" r="4" fill="#bfe6ff" opacity=".75"/>
    <text class="zz" x="70" y="24" font-size="8" fill="#9fb3ff" font-family="sans-serif">z</text><text class="zz" x="76" y="16" font-size="10" fill="#9fb3ff" font-family="sans-serif">Z</text>
    <rect y="60" width="120" height="20" fill="#3a2a1e"/>
    <ellipse cx="94" cy="60" rx="12" ry="2.8" fill="#eee"/><circle cx="90" cy="59" r="1" fill="#f2c14e"/><circle cx="96" cy="59.5" r=".9" fill="#4caf50"/><circle cx="99" cy="59" r=".8" fill="#e8432e"/>
    <path d="M14 60l3-10M16 60l3-10" stroke="#ccc" stroke-width="1.2"/>` },

  tuki: { nombre: 'Tuki tuki', etiqueta:'Tuki tuki', mensaje:'Ahorita puro tuki tuki tuki, nada de pacing.', svg: () => `
    <rect width="120" height="80" fill="#08081a"/>
    <rect class="strobe" width="120" height="80" fill="#2b0f4a" opacity=".6"/>
    <g class="laser" style="transform-origin:0 0"><line x1="0" y1="0" x2="120" y2="70" stroke="#3fe0ff" stroke-width=".8"/><line x1="0" y1="0" x2="90" y2="80" stroke="#ff3fa4" stroke-width=".8"/></g>
    <g class="laser" style="transform-origin:120px 0;animation-direction:alternate-reverse"><line x1="120" y1="0" x2="0" y2="70" stroke="#4fc79a" stroke-width=".8"/><line x1="120" y1="0" x2="30" y2="80" stroke="#f5c542" stroke-width=".8"/></g>
    <rect y="72" width="120" height="8" fill="#1d1240"/>
    <path class="brazo" d="M20 50l-6-10" stroke="#4fff8f" stroke-width="2.5" stroke-linecap="round"/><path class="brazo b" d="M100 50l6-10" stroke="#ff4fd8" stroke-width="2.5" stroke-linecap="round"/>
    ${P('verde',4,38,.55,'tuki')}${P('gotita',40,34,.6,'tuki',.1)}${P('peludo',84,38,.55,'tuki',.05)}
    <rect x="18" y="2" width="84" height="21" rx="7" fill="#fff"/><path d="M58 23l4 5 2-5z" fill="#fff"/>
    <text x="60" y="11" text-anchor="middle" font-size="5.6" font-weight="700" fill="#111" font-family="sans-serif">Ahorita puro tuki tuki tuki,</text>
    <text x="60" y="18.5" text-anchor="middle" font-size="5.6" font-weight="700" fill="#e8432e" font-family="sans-serif">nada de pacing</text>` },

  karaoke: { nombre: 'Karaoke', etiqueta:'Karaoke', mensaje:'¿Una más y luego revisamos el pacing?', svg: () => `
    <rect width="120" height="80" fill="#1a1030"/>
    <rect x="22" y="3" width="76" height="22" rx="2" fill="#000" stroke="#444"/>
    <text x="60" y="12" text-anchor="middle" font-size="5.5" fill="#888" font-family="sans-serif">♪ la la la la la ♪</text>
    <svg x="30" y="6" width="60" height="8"><rect class="sweep" x="0" y="0" height="8" fill="#1d3fd8" opacity=".55"/></svg>
    <text x="60" y="21" text-anchor="middle" font-size="5.5" fill="#666" font-family="sans-serif">na na na na na</text>
    <ellipse cx="60" cy="76" rx="30" ry="5" fill="#2b1f50"/>
    ${P('rojo',2,40,.5,'balanceo')}${P('libros',90,38,.5,'balanceo',.6)}
    <path class="llama" d="M10 42q2-4 0-7q-2 3 0 7z" fill="#ffb627"/><path class="llama" d="M110 40q2-4 0-7q-2 3 0 7z" fill="#ffb627"/>
    ${P('gotita',41,30,.65,'canta')}
    <g transform="rotate(25 66 56)"><rect x="64.5" y="53" width="3" height="11" rx="1" fill="#333"/><circle cx="66" cy="52" r="3.4" fill="#999"/></g>
    ${NOTAS(30,40,86,36)}` },

  menso: { nombre: 'Haciéndose menso', etiqueta:'Modo foco (más o menos)', mensaje:'Modo foco… más o menos.', alHover: 'concentrado', svg: () => `
    <rect width="120" height="80" fill="#1f2328"/>
    <rect y="58" width="120" height="22" fill="#3b3128"/><rect x="74" y="54" width="22" height="4" rx="1" fill="#555"/>
    <g class="mecer"><rect x="38" y="30" width="34" height="30" rx="6" fill="#2a2a2a"/>
      ${P('verde',36,12,.7,'')}
      <circle class="chicle" cx="62" cy="45" r="5" fill="#ff8ac2" opacity=".9"/>
    </g>
    <path d="M58 52L86 52M60 56L88 56" stroke="#2f8a64" stroke-width="3.2" stroke-linecap="round"/>
    <ellipse cx="90" cy="51.5" rx="4" ry="2.4" fill="#fff"/><ellipse cx="92" cy="55.5" rx="4" ry="2.4" fill="#fff"/>
    <g class="avion"><path d="M0 0l12 4-12 4 3-4z" fill="#e8e8e8"/></g>` },

  concentrado: { nombre: 'Concentradísimo', oculta:true, etiqueta:'Modo foco', mensaje:'¡Ah! Sí, aquí, súper concentrado. ¿En qué te ayudo?', svg: () => `
    <rect width="120" height="80" fill="#1f2328"/>
    <rect y="58" width="120" height="22" fill="#3b3128"/>
    ${P('verde',38,10,.72,'teclea',0,'serio')}
    <rect x="40" y="40" width="40" height="18" rx="2" fill="#2a2a2a" stroke="#666"/>
    <rect x="44" y="44" width="20" height="2" fill="#4fc79a"/><rect x="44" y="48.5" width="28" height="2" fill="#3f63ff"/><rect x="44" y="53" width="14" height="2" fill="#f5c542"/>
    <rect x="34" y="58" width="52" height="3" rx="1" fill="#666"/>
    <circle class="burbuja" cx="82" cy="20" r="2" fill="#bfe6ff"/>
    <text x="88" y="16" font-size="12" font-weight="700" fill="#f5c542" font-family="sans-serif">!</text>` },

  tiktok: { nombre: 'Viendo videitos', etiqueta:'Pausa activa', mensaje:'Nomás un video más y me pongo a trabajar.', alHover:'concentrado', svg: () => `
    <rect width="120" height="80" fill="#1c1626"/>
    <rect x="6" y="52" width="108" height="24" rx="8" fill="#4a2f78"/><rect x="2" y="44" width="20" height="30" rx="6" fill="#5a3a8a"/>
    ${P('peludo',22,18,.72,'balanceo')}
    <path d="M60 46q8 0 10-6" stroke="#3aa8d8" stroke-width="4" fill="none" stroke-linecap="round"/>
    <rect x="66" y="14" width="18" height="32" rx="3" fill="#111" stroke="#444"/>
    <svg x="68" y="17" width="14" height="26" viewBox="0 0 14 26"><g class="scrollv">
      ${['#ff3fa4','#3fe0ff','#f5c542','#ff3fa4'].map((c,i)=>`<rect y="${i*26}" width="14" height="26" fill="${c}"/><path d="M5 ${i*26+10}l5 3-5 3z" fill="#fff"/><circle cx="11.5" cy="${i*26+20}" r="1.3" fill="#fff"/>`).join('')}
    </g></svg>
    <path class="sube" d="M92 40c-3-2-4-5-2-6c1-.5 2 .3 2 .8c0-.5 1-1.3 2-.8c2 1 1 4-2 6z" fill="#ff4d8d"/>
    <text class="nota" x="8" y="20" font-size="7" fill="#f5c542" font-family="sans-serif">jajaja</text>
    <text class="nota" style="animation-delay:1s" x="94" y="14" font-size="6" fill="#f5c542" font-family="sans-serif">jaja</text>` },

  chisme: { nombre: 'Chisme con RH', etiqueta:'Hora del chisme', mensaje:'Hora de chismear con RH. El pacing puede esperar 5 minutos.', svg: () => `
    <rect width="120" height="80" fill="#262019"/>
    <rect y="66" width="120" height="14" fill="#3b3128"/>
    <rect x="4" y="30" width="14" height="22" rx="2" fill="#555"/><rect x="7" y="34" width="8" height="5" fill="#222"/><rect x="8" y="44" width="6" height="6" fill="#fff"/>
    ${P('libros',86,30,.55,'espia')}
    <rect x="98" y="0" width="22" height="66" fill="#3a332b"/><rect x="98" y="0" width="2" height="66" fill="#4a4238"/>
    ${P('rojo',18,30,.65,'ch-izq')}${P('gotita',54,28,.65,'ch-der')}
    <rect x="70" y="52" width="10" height="6" rx="1" fill="#fff"/><text x="75" y="56.8" text-anchor="middle" font-size="4.2" font-weight="700" fill="#1d3fd8" font-family="sans-serif">RH</text>
    <path d="M28 58h6v6h-6zM34 60q3 0 3 2t-3 2" fill="#fff" stroke="#fff" stroke-width=".6"/>
    <rect x="30" y="3" width="56" height="14" rx="6" fill="#fff"/><path d="M66 17l2 5 4-5z" fill="#fff"/>
    <text x="58" y="12.5" text-anchor="middle" font-size="6" font-weight="700" fill="#111" font-family="sans-serif">¿Ya supiste…?</text>
    <text class="nota" x="104" y="26" font-size="9" font-weight="700" fill="#f5c542" font-family="sans-serif">!?</text>` },

  navidad: { nombre: 'Navidad', gorro:'santa', svg: () => `
    <rect width="120" height="80" fill="#0f2340"/>
    ${[8,24,40,58,76,92,108].map((x,i)=>`<circle class="nieve" style="animation-delay:${i*-.45}s" cx="${x}" cy="0" r="1.2" fill="#fff"/>`).join('')}
    <rect y="70" width="120" height="10" fill="#e8eef7"/>
    <path d="M22 12L8 34h8L4 52h12L2 68h40L28 52h12L28 34h8z" fill="#1f8a4c"/>
    <path d="M22 6l1.5 3.5 3.8.3-2.9 2.4.9 3.7-3.3-2-3.3 2 .9-3.7-2.9-2.4 3.8-.3z" fill="#f5c542"/>
    ${[[18,28,'#e8432e'],[26,40,'#f5c542'],[14,46,'#3f84e8'],[30,58,'#ff4d8d'],[12,62,'#f5c542'],[22,52,'#e8432e']].map(([x,y,c],i)=>`<circle class="foco" style="animation-delay:${i*.2}s" cx="${x}" cy="${y}" r="1.8" fill="${c}"/>`).join('')}
    <rect x="8" y="64" width="10" height="8" fill="#e8432e"/><path d="M13 64v8M8 68h10" stroke="#f5c542" stroke-width="1.2"/>
    <rect x="28" y="62" width="12" height="10" fill="#3f84e8"/><path d="M34 62v10M28 67h12" stroke="#fff" stroke-width="1.2"/>
    ${P('rojo',42,36,.55,'baila')}${P('gotita',66,34,.55,'baila',.2)}${P('peludo',90,37,.5,'baila',.4)}` },

  amor: { nombre: 'Amor y amistad', gorro:'corazon', svg: () => `
    <rect width="120" height="80" fill="#3a1030"/>
    ${[12,34,58,84,104].map((x,i)=>`<path class="sube" style="animation-delay:${i*-.6}s" d="M${x} 78c-3-2-4-5-2-6c1-.5 2 .3 2 .8c0-.5 1-1.3 2-.8c2 1 1 4-2 6z" fill="#ff7ab0"/>`).join('')}
    ${P('peludo',14,32,.62,'balanceo')}${P('gotita',70,30,.62,'emocion')}
    <path class="latido" d="M60 50c-7-5-9-10-5-12.5c2-1.2 4 .3 5 1.5c1-1.2 3-2.7 5-1.5c4 2.5 2 7.5-5 12.5z" fill="#ff4d8d"/>
    <rect x="22" y="3" width="76" height="14" rx="6" fill="#fff"/>
    <text x="60" y="12.5" text-anchor="middle" font-size="5.8" font-weight="700" fill="#c2185b" font-family="sans-serif">¿Quieres ser mi budget?</text>` },

  patrias: { nombre: 'Fiestas patrias', gorro:'sombrero', svg: () => `
    <rect width="120" height="80" fill="#10261a"/>
    <circle class="fuego" cx="24" cy="20" r="10" fill="none" stroke="#3fd07a" stroke-width="1.5" stroke-dasharray="2 2"/>
    <circle class="fuego" style="animation-delay:.6s" cx="96" cy="16" r="10" fill="none" stroke="#ff4d4d" stroke-width="1.5" stroke-dasharray="2 2"/>
    <circle class="fuego" style="animation-delay:1.2s" cx="62" cy="10" r="8" fill="none" stroke="#fff" stroke-width="1.5" stroke-dasharray="2 2"/>
    <line x1="0" y1="2" x2="120" y2="2" stroke="#888" stroke-width=".6"/>
    ${[0,1,2,3,4,5,6,7,8,9].map(i=>`<rect class="picado" style="animation-delay:${i*.15}s" x="${2+i*12}" y="2" width="9" height="9" fill="${['#1f8a3b','#fff','#c62828'][i%3]}"/>`).join('')}
    <text x="60" y="34" text-anchor="middle" font-size="8" font-weight="700" fill="#fff" font-family="sans-serif">¡VIVA MÉXICO!</text>
    ${P('rojo',6,40,.58,'baila')}${P('verde',44,40,.58,'baila',.2)}${P('libros',82,38,.58,'baila',.4)}` },

  altar: { nombre: 'Día de Muertos', gorro:'flor', svg: () => `
    <rect width="120" height="80" fill="#1d0f24"/>
    <line x1="0" y1="2" x2="120" y2="2" stroke="#777" stroke-width=".6"/>
    ${[0,1,2,3,4,5,6,7,8,9].map(i=>`<rect class="picado" style="animation-delay:${i*.15}s" x="${2+i*12}" y="2" width="9" height="9" fill="${['#ff9f1c','#b14ce0','#ff4d8d'][i%3]}"/>`).join('')}
    <rect x="42" y="18" width="30" height="30" rx="1" fill="#6b3f1e"/><rect x="45" y="21" width="24" height="24" fill="#e8dccb"/>
    ${P('rojo',45,21,.4,'')}
    <rect x="10" y="50" width="100" height="10" fill="#7a4a24"/><rect x="2" y="60" width="116" height="20" fill="#5e3a1c"/>
    ${[[16,'#ff9f1c'],[26,'#ffb627'],[90,'#ff9f1c'],[100,'#ffb627']].map(([x,c])=>`<circle cx="${x}" cy="48" r="4" fill="${c}"/><circle cx="${x}" cy="48" r="1.5" fill="#d96c00"/>`).join('')}
    ${[30,52,74,96].map(x=>`<rect x="${x}" y="64" width="5" height="9" fill="#f3ead7"/><path class="llama" d="M${x+2.5} 64q2-3 0-6q-2 3 0 6z" fill="#ffb627"/>`).join('')}
    <ellipse cx="62" cy="58" rx="8" ry="4" fill="#d9a45a"/><path d="M57 56.5l10 3M67 56.5l-10 3" stroke="#b07a35" stroke-width="1.2"/>
    ${P('peludo',84,14,.5,'flota')}` },

  /* ===== Festividades ===== */
  anioNuevo: { nombre: 'Año Nuevo', gorro:'fiesta', svg: () => { const f = hoyFecha(); const base = (f.anio >= 2000 && f.anio <= 2100) ? f.anio : new Date().getFullYear(); const anio = f.mes === 12 ? base + 1 : base; return `
    <rect width="120" height="80" fill="#0b0f2a"/>
    ${FUEGOS([[18,16,'#f5c542'],[100,14,'#ff4d8d'],[60,8,'#3fe0ff']])}
    <text x="60" y="40" text-anchor="middle" font-size="18" font-weight="800" fill="#f5c542" font-family="sans-serif">${anio}</text>
    ${P('rojo',4,42,.55,'baila')}${P('gotita',86,40,.55,'baila',.3)}
    <path d="M48 52h7l-1.5 9h-4z" fill="#ffe9a8" opacity=".9"/><path d="M51.5 61v6M48.5 67h6" stroke="#ddd" stroke-width="1"/>
    <path d="M64 52h7l-1.5 9h-4z" fill="#ffe9a8" opacity=".9"/><path d="M67.5 61v6M64.5 67h6" stroke="#ddd" stroke-width="1"/>
    <circle class="burbuja" cx="51" cy="54" r=".9" fill="#fff"/><circle class="burbuja" style="animation-delay:.6s" cx="68" cy="54" r=".9" fill="#fff"/>
    ${[[58,72],[61,72],[64,72],[59.5,75],[62.5,75],[61,78]].map(([x,y]) => `<circle cx="${x}" cy="${y}" r="1.7" fill="#7b3fa0"/>`).join('')}`; } },

  reyes: { nombre: 'Día de Reyes', gorro:'corona', svg: () => `
    <rect width="120" height="80" fill="#2a1a10"/>
    ${P('peludo',4,28,.55,'emocion',.4)}${P('libros',88,26,.55,'emocion',.8)}${P('gotita',42,18,.6,'emocion')}
    <g transform="translate(79 40)"><circle r="2" fill="#fff"/><rect x="-1.8" y="2" width="3.6" height="5" rx="1" fill="#fff"/></g>
    <rect y="58" width="120" height="22" fill="#5a3a1e"/>
    <ellipse cx="60" cy="63" rx="32" ry="9" fill="#d9a45a"/><ellipse cx="60" cy="63" rx="17" ry="4" fill="#5a3a1e"/>
    ${[[34,61,'#e8432e'],[46,57,'#4caf50'],[60,56,'#f5c542'],[74,57,'#e8432e'],[86,61,'#4caf50'],[72,69,'#f5c542'],[48,69,'#e8432e']].map(([x,y,c]) => `<rect x="${x-3}" y="${y-1.5}" width="6" height="3" rx="1" fill="${c}"/>`).join('')}
    ${BUR('¡Me salió el muñeco!',30,2,60)}` },

  candelaria: { nombre: 'Candelaria', gorro:'', svg: () => `
    <rect width="120" height="80" fill="#22301c"/>
    ${P('gotita',44,24,.55,'balanceo')}${P('rojo',86,28,.55,'cabeceo')}
    <rect x="72" y="44" width="10" height="5" fill="#7bc47f"/><text x="77" y="48" text-anchor="middle" font-size="4" fill="#1f5a22" font-family="sans-serif">$</text>
    <rect y="62" width="120" height="18" fill="#4a3a26"/>
    <rect x="8" y="34" width="34" height="30" rx="4" fill="#9aa3ad"/><rect x="5" y="32" width="40" height="5" rx="2" fill="#b8c0c8"/>
    ${VAPOR([[16,30],[26,30],[36,30]])}
    <ellipse cx="62" cy="65" rx="15" ry="3" fill="#eee"/>
    <ellipse cx="56" cy="62" rx="6.5" ry="2.8" fill="#c8b25a"/><ellipse cx="67" cy="61.5" rx="6.5" ry="2.8" fill="#b8a24a"/>
    <path d="M51 62h10M62 61.5h10" stroke="#8a7a2a" stroke-width=".6"/>
    ${BUR('Me tocan los tamales…',28,3,66)}` },

  constitucion: { nombre: 'Día de la Constitución', gorro:'', svg: () => `
    <rect width="120" height="80" fill="#1d2530"/>
    <rect x="44" y="10" width="66" height="56" fill="#f3e2b8"/><ellipse cx="77" cy="10" rx="34" ry="3" fill="#e2cc96"/><ellipse cx="77" cy="66" rx="34" ry="3" fill="#e2cc96"/>
    <text x="77" y="23" text-anchor="middle" font-size="7" font-weight="700" fill="#5a3a1e" font-family="serif">Constitución</text>
    <text x="77" y="31" text-anchor="middle" font-size="5" fill="#5a3a1e" font-family="serif">1917</text>
    ${[37,42,47].map(y => `<rect x="52" y="${y}" width="50" height="1.6" fill="#b89a6a"/>`).join('')}
    <text x="77" y="58" text-anchor="middle" font-size="5.2" font-weight="700" fill="#c62828" font-family="sans-serif">+ lunes de puente</text>
    ${P('libros',2,30,.62,'balanceo')}` },

  bandera: { nombre: 'Día de la Bandera', gorro:'', svg: () => `
    <rect width="120" height="80" fill="#8fd3f4"/><rect y="66" width="120" height="14" fill="#5aa84a"/>
    <line x1="30" y1="6" x2="30" y2="70" stroke="#777" stroke-width="2"/>
    <g class="ondea"><rect x="31" y="8" width="13" height="24" fill="#1f8a3b"/><rect x="44" y="8" width="13" height="24" fill="#fff"/><rect x="57" y="8" width="13" height="24" fill="#c62828"/><circle cx="50.5" cy="20" r="3.5" fill="#8a5a2a"/></g>
    ${P('rojo',60,38,.55,'')}${P('verde',88,40,.5,'')}
    <path d="M69 60l5-8" stroke="#e8432e" stroke-width="3" stroke-linecap="round"/>
    ${BUR('24 de febrero',74,6,44)}` },

  juarez: { nombre: 'Benito Juárez', gorro:'', svg: () => `
    <rect width="120" height="80" fill="#2c2418"/>
    <rect x="6" y="6" width="108" height="26" rx="3" fill="#f7f1e3"/>
    <text x="60" y="17" text-anchor="middle" font-size="6.4" font-weight="700" fill="#3a2a18" font-family="serif">El respeto al derecho ajeno</text>
    <text x="60" y="26" text-anchor="middle" font-size="6.4" font-weight="700" fill="#3a2a18" font-family="serif">es la paz.</text>
    <line x1="14" y1="32" x2="14" y2="46" stroke="#8a6a3a" stroke-width="1.5"/><line x1="106" y1="32" x2="106" y2="46" stroke="#8a6a3a" stroke-width="1.5"/>
    ${P('rojo',4,40,.55,'balanceo')}${P('peludo',42,38,.6,'balanceo',.3)}${P('libros',84,38,.55,'balanceo',.6)}` },

  playa: { nombre: 'Vacaciones en la playa', gorro:'', svg: () => `
    <rect width="120" height="80" fill="#8fd3f4"/><circle cx="104" cy="12" r="7" fill="#ffd54a"/>
    <rect y="34" width="120" height="22" fill="#1f7fd1"/>
    <g class="olas"><path d="M0 34q5-3 10 0t10 0 10 0 10 0 10 0 10 0 10 0 10 0 10 0 10 0 10 0 10 0 10 0 10 0" stroke="#fff" fill="none" stroke-width="1.2"/></g>
    ${P('gotita',74,16,.5,'flota')}
    <ellipse cx="89" cy="42" rx="11" ry="3.5" fill="none" stroke="#e8432e" stroke-width="3" stroke-dasharray="4 3"/>
    <rect y="54" width="120" height="26" fill="#f2d49b"/>
    <line x1="27" y1="22" x2="30" y2="72" stroke="#888" stroke-width="1.5"/>
    <path d="M6 30Q24 8 48 24z" fill="#e8432e"/><path d="M14 25Q20 16 26 14M30 14Q38 16 40 22" stroke="#fff" stroke-width="2.5" fill="none"/>
    <rect x="8" y="66" width="34" height="8" rx="1" fill="#3f84e8"/>
    ${P('peludo',12,40,.5,'respira',0,'lentesSol')}
    <path d="M82 74v-8h3v-3h3v3h3v-3h3v3h3v8z" fill="#d9a45a"/>
    ${P('rojo',98,52,.38,'cabeceo')}` },

  pinata: { nombre: 'Día del Niño', gorro:'', svg: () => `
    <rect width="120" height="80" fill="#2b1a3d"/>
    ${[[12,'#ff4d8d'],[104,'#3fe0ff'],[94,'#f5c542']].map(([x,c],i) => `<g class="sube" style="animation-delay:${i*-1.4}s;animation-duration:5s"><ellipse cx="${x}" cy="60" rx="5" ry="6" fill="${c}"/><path d="M${x} 66v8" stroke="#ccc" stroke-width=".5"/></g>`).join('')}
    <line x1="60" y1="0" x2="60" y2="6" stroke="#ccc"/>
    <g class="picado">${ESTRELLA(60,20,1)}</g>
    ${P('gotita',40,36,.6,'balanceo')}
    <rect x="49" y="56" width="22" height="3.5" fill="#111"/>
    <line x1="68" y1="64" x2="86" y2="42" stroke="#8a5a2a" stroke-width="2.5" stroke-linecap="round"/>
    ${P('rojo',2,46,.45,'emocion')}${P('verde',92,48,.42,'emocion',.3)}
    ${[[30,76,'#e8432e'],[40,77,'#3fe0ff'],[78,76,'#f5c542'],[88,77,'#4caf50']].map(([x,y,c]) => `<circle cx="${x}" cy="${y}" r="1.6" fill="${c}"/>`).join('')}
    ${BUR('¡Dale, dale, dale!',2,2,46)}` },

  trabajo: { nombre: 'Día del Trabajo', gorro:'', svg: () => `
    <rect width="120" height="80" fill="#24402a"/><circle cx="100" cy="12" r="6" fill="#ffd54a"/>
    <line x1="12" y1="20" x2="12" y2="80" stroke="#7a5a3a" stroke-width="4"/><line x1="108" y1="20" x2="108" y2="80" stroke="#7a5a3a" stroke-width="4"/>
    ${P('peludoDormido',40,18,.65,'respira')}
    <path d="M12 30Q60 72 108 30Q60 56 12 30z" fill="#e8432e"/><path d="M20 36Q60 66 100 36" stroke="#f5c542" stroke-width="1" fill="none"/>
    <text class="zz" x="70" y="20" font-size="8" fill="#cfe9d4" font-family="sans-serif">z</text><text class="zz" x="76" y="12" font-size="10" fill="#cfe9d4" font-family="sans-serif">Z</text>
    <line x1="84" y1="66" x2="84" y2="80" stroke="#7a5a3a" stroke-width="1.5"/>
    <rect x="62" y="56" width="44" height="14" rx="1" fill="#f7f1e3"/>
    <text x="84" y="62" text-anchor="middle" font-size="4.6" fill="#3a2a18" font-family="sans-serif">Cerrado por</text>
    <text x="84" y="67.5" text-anchor="middle" font-size="4.6" font-weight="700" fill="#c62828" font-family="sans-serif">Día del Trabajo</text>` },

  madres: { nombre: 'Día de las Madres', gorro:'', svg: () => `
    <rect width="120" height="80" fill="#3a1f2e"/>
    ${CORAZONES([20,50,96,110])}
    ${P('peludo',54,16,.85,'emocion')}
    <circle cx="86" cy="31" r="4" fill="#ff7ab0"/><circle cx="86" cy="31" r="1.5" fill="#f5c542"/>
    ${P('gotita',8,36,.6,'balanceo')}
    <path d="M40 66L44 48M40 66L38 47M40 66L48 50" stroke="#4caf50" stroke-width="1.2"/>
    <circle cx="44" cy="47" r="3" fill="#e8432e"/><circle cx="38" cy="46" r="3" fill="#ff7ab0"/><circle cx="48" cy="49" r="2.6" fill="#f5c542"/>
    <path d="M35 58L45 58L41 70z" fill="#f7f1e3"/>
    ${BUR('¡Feliz día, mamá!',4,4,54,'#c2185b')}` },

  maestro: { nombre: 'Día del Maestro', gorro:'', svg: () => `
    <rect width="120" height="80" fill="#2a2a2a"/>
    <rect x="6" y="6" width="76" height="42" fill="#24543a" stroke="#7a5a3a" stroke-width="2.5"/>
    <text x="12" y="19" font-size="6" fill="#fff" font-family="sans-serif">CPA = costo / clientes</text>
    <text x="12" y="30" font-size="6" fill="#fff" font-family="sans-serif">ROAS &gt; 3 ✓</text>
    <text x="12" y="42" font-size="5" fill="#f5c542" font-family="sans-serif">¡Feliz Día del Maestro!</text>
    <rect y="62" width="120" height="18" fill="#5a3a1e"/>
    <circle cx="22" cy="58" r="4" fill="#e8432e"/><path d="M22 54q1-3 3-3" stroke="#4caf50" stroke-width="1.2" fill="none"/>
    ${P('libros',80,24,.65,'balanceo')}
    <line x1="88" y1="46" x2="70" y2="26" stroke="#c9a46a" stroke-width="1.5"/>` },

  padre: { nombre: 'Día del Padre', gorro:'', svg: () => `
    <rect width="120" height="80" fill="#203a5a"/><rect y="64" width="120" height="16" fill="#3a5a2a"/>
    ${VAPOR([[30,38],[44,38]])}
    <rect x="22" y="40" width="12" height="5" rx="2" fill="#8a3a1e"/><rect x="38" y="40" width="14" height="5" rx="2" fill="#7a2e16"/>
    <rect x="16" y="44" width="44" height="12" rx="4" fill="#222"/><path d="M22 56l-4 14M54 56l4 14" stroke="#222" stroke-width="2"/>
    ${P('rojo',58,22,.65,'cabeceo')}
    <path d="M64 50L52 40" stroke="#bbb" stroke-width="2"/><rect x="47" y="35" width="7" height="4" fill="#bbb" transform="rotate(-40 50 37)"/>
    ${P('gotita',92,42,.45,'emocion')}
    <rect x="90" y="64" width="12" height="9" fill="#3f84e8"/><path d="M96 64v9" stroke="#f5c542" stroke-width="1.5"/>
    ${BUR('¡Carne asada con papá!',4,3,70)}` },

  verano: { nombre: 'Vacaciones de verano', gorro:'', svg: () => `
    <rect width="120" height="80" fill="#f3d79a"/><circle cx="106" cy="10" r="6" fill="#ffb627"/>
    <rect x="6" y="30" width="108" height="46" rx="6" fill="#3fc1e8"/>
    <svg x="6" y="30" width="108" height="46"><g class="olas"><path d="M0 10q5-3 10 0t10 0 10 0 10 0 10 0 10 0 10 0 10 0 10 0 10 0 10 0 10 0 10 0 10 0M0 28q5-3 10 0t10 0 10 0 10 0 10 0 10 0 10 0 10 0 10 0 10 0 10 0 10 0 10 0 10 0" stroke="#bff0ff" fill="none" stroke-width="1"/></g></svg>
    ${P('gotita',32,22,.55,'flota')}
    <ellipse cx="48" cy="52" rx="14" ry="5" fill="none" stroke="#ff8ac2" stroke-width="4.5"/>
    ${[[38,50,'#f5c542'],[46,48,'#3f84e8'],[56,50,'#4caf50'],[52,56,'#f5c542']].map(([x,y,c]) => `<rect x="${x}" y="${y}" width="2.4" height="1" fill="${c}"/>`).join('')}
    ${P('verde',78,0,.5,'emocion')}
    <circle class="burbuja" cx="92" cy="36" r="2" fill="#fff"/><circle class="burbuja" style="animation-delay:.5s" cx="98" cy="38" r="1.5" fill="#fff"/>
    <rect x="10" y="10" width="7" height="12" rx="3" fill="#ff4d8d"/><rect x="12.5" y="22" width="2" height="5" fill="#d9a45a"/>` },

  grito: { nombre: 'Noche del Grito', gorro:'sombrero', svg: () => `
    <rect width="120" height="80" fill="#0e1a2e"/>
    ${FUEGOS([[14,24,'#3fd07a'],[106,22,'#ff4d4d'],[96,44,'#fff']])}
    <rect x="30" y="46" width="60" height="34" fill="#6b4a2a"/><rect x="26" y="44" width="68" height="4" fill="#8a6a3a"/>
    <g class="picado"><line x1="60" y1="20" x2="60" y2="24" stroke="#aaa"/><path d="M52 36q0-12 8-12t8 12h3v3H49v-3z" fill="#d9a441"/><circle cx="60" cy="40" r="1.8" fill="#a07a22"/></g>
    ${P('rojo',28,20,.48,'baila')}${P('libros',72,18,.48,'baila',.3)}
    <path d="M48 62q12 12 24 0z" fill="#8a2a1a"/><ellipse cx="60" cy="62" rx="12" ry="3.5" fill="#c62828"/>
    ${VAPOR([[56,58],[64,58]])}
    ${BUR('¡VIVA MÉXICO!',36,3,48,'#1f8a3b')}` },

  halloween: { nombre: 'Halloween', gorro:'bruja', svg: () => `
    <rect width="120" height="80" fill="#1a1020"/><circle cx="100" cy="14" r="8" fill="#f5e08a"/>
    <path class="murc" d="M70 14q3-3 5 0q2-3 5 0q-2 0-5 3q-3-3-5-3z" fill="#000"/><path class="murc" style="animation-delay:.25s" d="M84 26q3-3 5 0q2-3 5 0q-2 0-5 3q-3-3-5-3z" fill="#000"/>
    <rect y="68" width="120" height="12" fill="#2a1a10"/>
    <ellipse cx="24" cy="62" rx="12" ry="9" fill="#ff8a1c"/><path d="M24 53v-4" stroke="#4caf50" stroke-width="2"/>
    <path d="M18 60l3-3 3 3zM26 60l3-3 3 3z" fill="#2a1a10"/><path d="M17 65q7 5 14 0q-7 2-14 0z" fill="#2a1a10"/>
    <path d="M62 24q-2-6 3-7" stroke="#f0a020" stroke-width="1.5" fill="none"/><circle cx="66" cy="17" r="1.8" fill="#e8432e"/>
    <g class="m flota"><path d="M50 62V38q0-14 12-14t12 14v24l-4-4-4 4-4-4-4 4-4-4z" fill="#f4f4f4"/><circle cx="58" cy="40" r="2" fill="#111"/><circle cx="66" cy="40" r="2" fill="#111"/></g>
    ${P('peludo',84,34,.52,'balanceo')}
    <ellipse cx="104" cy="70" rx="6" ry="5" fill="#ff8a1c"/><path d="M98 66q6-6 12 0" stroke="#333" fill="none"/>
    ${BUR('¡Dulce o truco!',4,4,46,'#d96c00')}` },

  revolucion: { nombre: 'Día de la Revolución', gorro:'sombrero', svg: () => `
    <rect width="120" height="80" fill="#3a2a18"/><rect y="68" width="120" height="12" fill="#5a4026"/>
    ${P('verde',2,40,.48,'balanceo')}${P('rojo',36,22,.8,'',0,'revolucionario')}${P('libros',90,40,.46,'balanceo',.4)}
    ${BUR('¡Tierra, libertad y puente!',18,3,84,'#7a2e16')}` },

  buenfin: { nombre: 'Buen Fin', gorro:'', svg: () => `
    <rect width="120" height="80" fill="#121a2e"/>
    ${BUR('Buen Fin: los CPM van a volar',4,3,92,'#c62828')}
    <g class="balanceo" style="transform-box:fill-box;transform-origin:50% 0"><rect x="98" y="4" width="20" height="11" rx="2" fill="#f5c542"/><text x="108" y="11.8" text-anchor="middle" font-size="6" font-weight="800" fill="#111" font-family="sans-serif">-50%</text></g>
    ${P('gotita',10,22,.58,'emocion')}${P('peludo',44,24,.56,'emocion',.4)}
    <rect x="6" y="58" width="14" height="16" fill="#ff4d8d"/><path d="M9 58q4-7 8 0" stroke="#ff4d8d" fill="none" stroke-width="1.4"/>
    <rect x="26" y="60" width="12" height="14" fill="#3f84e8"/><path d="M29 60q3-6 6 0" stroke="#3f84e8" fill="none" stroke-width="1.4"/>
    <rect x="80" y="44" width="36" height="28" rx="2" fill="#fff"/>
    <text x="84" y="51" font-size="5" font-weight="700" fill="#111" font-family="sans-serif">CPM</text>
    <polyline points="84,68 92,64 100,57 112,48" fill="none" stroke="#e8432e" stroke-width="2"/><path d="M107 48h5v5" stroke="#e8432e" stroke-width="2" fill="none"/>` },

  maraton: { nombre: 'Maratón Guadalupe-Reyes', svg: () => `
    <rect width="120" height="80" fill="#1c2a3a"/>
    <line class="suelo" x1="0" y1="73" x2="120" y2="73" stroke="#6f8bff" stroke-dasharray="8 6" stroke-width="2"/>
    ${BUR('Maratón Guadalupe-Reyes',20,2,80)}
    <g class="pierna"><line x1="30" y1="47" x2="30" y2="70" stroke="#2f8a64" stroke-width="3" stroke-linecap="round"/></g><g class="pierna b"><line x1="39" y1="47" x2="39" y2="70" stroke="#2f8a64" stroke-width="3" stroke-linecap="round"/></g>
    ${P('verde',18,20,.55,'trota',0,'dorsal')}
    <g class="pierna b"><line x1="73" y1="48" x2="73" y2="71" stroke="#c9341f" stroke-width="3" stroke-linecap="round"/></g><g class="pierna"><line x1="82" y1="48" x2="82" y2="71" stroke="#c9341f" stroke-width="3" stroke-linecap="round"/></g>
    ${P('rojo',61,20,.55,'trota',.1,'dorsal')}
    <rect x="108" y="20" width="3" height="54" fill="#ccc"/><rect x="100" y="20" width="18" height="8" fill="#f5c542"/>
    <text x="109" y="25.6" text-anchor="middle" font-size="3.6" font-weight="700" fill="#111" font-family="sans-serif">6 ENE</text>
    <ellipse cx="8" cy="30" rx="5" ry="2.4" fill="#c8b25a"/><path d="M4 66h8l-1 7H5z" fill="#b0451e"/>` },

  posada: { nombre: 'Posada', gorro:'santa', svg: () => `
    <rect width="120" height="80" fill="#14122a"/>
    <path d="M0 6q30 6 60 0t60 0" stroke="#888" stroke-width=".6" fill="none"/>
    ${[[10,'#ff4d8d'],[30,'#f5c542'],[90,'#3fe0ff'],[110,'#4caf50']].map(([x,c],i) => `<rect class="foco" style="animation-delay:${i*.25}s" x="${x-4}" y="7" width="8" height="10" rx="2" fill="${c}"/>`).join('')}
    <line x1="60" y1="4" x2="60" y2="12" stroke="#ccc"/>
    <g class="picado">${ESTRELLA(60,26,.8,'#3fe0ff')}</g>
    ${P('rojo',4,38,.55,'balanceo')}${P('peludo',36,40,.55,'balanceo',.4)}
    <rect x="31" y="54" width="2" height="9" fill="#fff"/><path class="llama" d="M32 54q2-3 0-5q-2 2 0 5z" fill="#ffb627"/>
    <rect x="67" y="56" width="2" height="9" fill="#fff"/><path class="llama" d="M68 56q2-3 0-5q-2 2 0 5z" fill="#ffb627"/>
    <path d="M80 62h26l-3 14H83z" fill="#7a4a2a"/><ellipse cx="93" cy="62" rx="13" ry="3" fill="#b0451e"/>
    ${VAPOR([[88,58],[98,58]])}
    ${BUR('¡Ya es posada!',72,36,44,'#c62828')}` },

  nochebuena: { nombre: 'Nochebuena', gorro:'santa', svg: () => `
    <rect width="120" height="80" fill="#1a1414"/>
    <path d="M0 4q30 8 60 0t60 0" stroke="#1f8a4c" stroke-width="3" fill="none"/>
    ${[12,30,48,72,90,108].map((x,i) => `<circle class="foco" style="animation-delay:${i*.2}s" cx="${x}" cy="7" r="1.6" fill="${['#e8432e','#f5c542','#3f84e8'][i%3]}"/>`).join('')}
    ${P('rojo',4,30,.55,'emocion')}${P('gotita',36,24,.55,'emocion',.3)}${P('libros',86,28,.55,'emocion',.6)}
    <rect y="54" width="120" height="26" fill="#a31f1f"/><rect y="54" width="120" height="3" fill="#7a1616"/>
    <ellipse cx="64" cy="60" rx="18" ry="4" fill="#eee"/>
    <ellipse cx="64" cy="55" rx="14" ry="8" fill="#b5651d"/><path d="M52 53l-6-6M76 53l6-6" stroke="#b5651d" stroke-width="3" stroke-linecap="round"/><circle cx="46" cy="47" r="2" fill="#fff"/><circle cx="82" cy="47" r="2" fill="#fff"/>
    <rect x="20" y="60" width="3" height="10" fill="#fff"/><path class="llama" d="M21.5 60q2-3 0-5q-2 2 0 5z" fill="#ffb627"/>
    ${BUR('¡Feliz Navidad!',70,14,46,'#c62828')}` },

  inocentes: { nombre: 'Santos Inocentes', gorro:'', svg: () => `
    <g class="fase1">
      <rect width="120" height="80" fill="#2a0a0a"/><rect class="strobe" width="120" height="80" fill="#5a0a0a"/>
      <rect x="10" y="12" width="100" height="40" rx="6" fill="#e8432e"/>
      <text x="60" y="29" text-anchor="middle" font-size="10" font-weight="800" fill="#fff" font-family="sans-serif">¡ALERTA!</text>
      <text x="60" y="42" text-anchor="middle" font-size="6.5" fill="#fff" font-family="sans-serif">Se acabó todo el budget</text>
      ${P('libros',46,50,.45,'')}
    </g>
    <g class="fase2">
      <rect width="120" height="80" fill="#1f2a44"/>
      ${P('rojo',8,32,.6,'emocion')}${P('gotita',78,30,.6,'emocion',.3)}
      <g class="avion"><path d="M0 6q6-7 13 0q-3 0-5 3l-2-2-2 2q-1-3-4-3z" fill="#fff"/></g>
      ${BUR('¡Inocente palomita!',28,6,64,'#1d3fd8')}
    </g>` },

  twerk: { nombre: 'Easter egg', oculta: true, svg: () => `
    <rect width="120" height="80" fill="#1a0d24"/>
    ${LUCES('96,0 70,80 90,80', '70,0 96,80 116,80')}
    <g transform="translate(14 10) scale(.85)"><g class="m rebote">
      <path d="M44 28a22 22 0 0 1 44 0" fill="none" stroke="#222" stroke-width="3.5"/>
      <rect x="42" y="22" width="8" height="12" rx="3" fill="#222"/><rect x="82" y="22" width="8" height="12" rx="3" fill="#222"/>
      <rect x="48" y="14" width="36" height="34" rx="8" fill="#e8432e"/>
      <circle cx="81" cy="27" r="4.5" fill="#fff"/><circle cx="82.5" cy="27" r="2.2" fill="#1aa3a3"/>
      <line x1="58" y1="58" x2="58" y2="72" stroke="#c9341f" stroke-width="3.5" stroke-linecap="round"/><line x1="74" y1="58" x2="74" y2="72" stroke="#c9341f" stroke-width="3.5" stroke-linecap="round"/>
      <ellipse cx="56" cy="74" rx="5" ry="2.5" fill="#fff"/><ellipse cx="76" cy="74" rx="5" ry="2.5" fill="#fff"/>
      <g class="perreo"><circle cx="59" cy="50" r="9.5" fill="#d23a24"/><circle cx="73" cy="50" r="9.5" fill="#d23a24"/><path d="M66 44v12" stroke="#9e2a18" stroke-width="1.2"/></g>
    </g></g>
    <rect x="2" y="1" width="64" height="14" rx="6" fill="#fff"/><path d="M50 15l6 5 1-5z" fill="#fff"/>
    <text x="34" y="10.5" text-anchor="middle" font-size="5.2" font-weight="700" fill="#111" font-family="sans-serif">¡Modo fiesta!</text>
    ${NOTAS(8,40,108,30)}` }
};
export function svgEscena(nombre){
  if (!ESCENAS[nombre]) return '';
  gorroEscena = 'gorro' in ESCENAS[nombre] ? (ESCENAS[nombre].gorro || 'ninguno') : null;   // gorro:'' = sin gorro de temporada
  const dibujo = ESCENAS[nombre].svg();
  gorroEscena = null;
  return dibujo;
}

