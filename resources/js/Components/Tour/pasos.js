/**
 * Pasos de los tours. Cada paso:
 *   id               identificador
 *   vista            página donde vive ('daily', 'control-gasto', 'analisis', 'importar', 'af-data'…), o función (ctx) => vista. Sin vista = cualquier página.
 *   objetivo         selector o lista de selectores a resaltar (se resalta el área que los cubre a todos). Sin objetivo = tarjeta centrada.
 *   alternativa      selector a resaltar si el objetivo no existe (ej. Daily sin plan)
 *   requiere         selector que debe existir; si no está, se usa la alternativa aunque haya otros objetivos
 *   siNoExiste       'saltar' para brincar el paso si no hay nada que resaltar (por defecto se muestra centrado)
 *   monstruo         'rojo' | 'peludo' | 'verde' | 'gotita' | 'libros'
 *   titulo, texto    texto o función (ctx) => texto
 *   textoAlternativo texto cuando se usa la alternativa o no hay objetivo
 *   acciones         eventos que se mandan a la UI antes de mostrar el paso: 'expandir-menu', 'abrir-rama:resumen'
 *   claseHtml        clase que se pone en <html> mientras dura el paso (ej. para mostrar el lápiz sin hover)
 *   posicion         lado preferido de la tarjeta: 'derecha' | 'izquierda' | 'abajo' | 'arriba'
 *   permitirEsquina  deja poner la tarjeta en la esquina del asistente
 *   condicion        (ctx) => boolean para incluir el paso
 *   botones          { siguiente, atras, saltar } para cambiar textos (null para ocultar)
 *   alSaltar         'posponer' para que "Saltar" lo vuelva a ofrecer en unos días
 *   confeti          true en el paso final
 */

const nombre = ctx => (ctx?.usuario?.name || '').trim().split(/\s+/)[0] || '';
const T = sel => `[data-tour="${sel}"]`;

const bienvenida = texto => ({
  id: 'bienvenida',
  monstruo: 'peludo',
  titulo: ctx => (nombre(ctx) ? `¡Hola, ${nombre(ctx)}!` : '¡Hola!'),
  texto,
  botones: { siguiente: '¡Vamos!', saltar: 'Ahora no', atras: null },
  alSaltar: 'posponer',
});

const final = texto => ({
  id: 'fin',
  monstruo: 'gotita',
  confeti: true,
  titulo: '¡Listo!',
  texto,
  botones: { siguiente: 'Terminar', saltar: null },
});

const asistente = texto => ({
  id: 'asistente',
  objetivo: T('asistente'),
  siNoExiste: 'saltar',
  posicion: 'izquierda',
  permitirEsquina: true,
  monstruo: 'gotita',
  titulo: 'El asistente',
  texto,
});

/* ============ Tour principal EPA ============ */
const rolAlto = ctx => ['gerente', 'director', 'superadmin'].includes(ctx?.usuario?.rol);
const tieneFuentes = ctx => {
  const lista = ctx?.props?.paisesConFuentes;
  return !lista || !ctx?.pais || [].concat(lista).includes(ctx.pais);
};

const epa = [
  bienvenida('Somos los monstruos de EPA. En 3 minutos te enseñamos dónde está el plan del mes, cómo se controla el gasto, de dónde salen los datos y cómo se leen los creativos.'),
  {
    id: 'cuenta-pais',
    objetivo: [T('cuenta'), T('paises')],
    acciones: ['expandir-menu'],
    posicion: 'derecha',
    monstruo: 'rojo',
    titulo: 'Cliente y país',
    texto: 'Aquí cambias de cliente y de país. Todo lo que ves en el dashboard es del país que tengas elegido.',
  },
  {
    id: 'menu',
    objetivo: T('menu'),
    acciones: ['expandir-menu'],
    posicion: 'derecha',
    monstruo: 'verde',
    titulo: 'El menú',
    texto: 'Resumen es el día a día: plan, gasto, en vivo y semana. Análisis son los creativos. Datos es lo que alimenta todo, y Fuentes compara AppsFlyer contra la venta real.',
  },
  {
    id: 'daily',
    vista: 'daily',
    objetivo: [T('daily-mes'), T('daily-kpis')],
    requiere: T('daily-kpis'),
    alternativa: T('daily-sin-plan'),
    monstruo: 'libros',
    titulo: 'Daily: el plan del mes',
    texto: 'Eliges el mes y aquí ves Presupuesto, Invertido, Remanente y Pacing. Si el pacing va en positivo, estás gastando más rápido que el ideal a la fecha.',
    textoAlternativo: 'Este mes todavía no tiene plan. Con "Copiar del mes anterior" arrancas en un clic, o con "Empezar" lo armas desde cero.',
  },
  {
    id: 'daily-campanias',
    vista: 'daily',
    objetivo: [T('daily-campanias')],
    siNoExiste: 'saltar',
    claseHtml: 'tour-forzar-lapiz',
    monstruo: 'verde',
    titulo: 'Cada campaña',
    texto: 'Budget, daily, KPIs y responsable por campaña. Pasa el mouse por una celda y toca el lápiz para editarla. Con "Agregar campaña" sumas una nueva.',
  },
  {
    id: 'control-gasto',
    vista: 'control-gasto',
    objetivo: [T('cg-pestanas'), T('cg-alertas-cuenta')],
    monstruo: 'verde',
    titulo: 'Control de gasto',
    texto: 'Qué cambió el último día con datos: alertas por campaña contra el día, la semana y el mes anteriores. Cuando ya revisaste una, la marcas como revisada.',
    textoAlternativo: 'Qué cambió el último día con datos, medio por medio. Cuando algo se sale del umbral, aquí aparecen las alertas.',
  },
  {
    id: 'en-vivo',
    vista: 'en-vivo',
    objetivo: [T('vivo-kpis'), T('vivo-graficas')],
    monstruo: 'rojo',
    titulo: 'En vivo',
    texto: 'El gasto de hoy directo de Meta, TikTok y Google, actualizado cada hora. Con "Actualizar ahora" lo traes al momento.',
  },
  {
    id: 'creativos',
    vista: 'analisis',
    objetivo: [T('cr-filtros'), T('cr-top3')],
    monstruo: 'gotita',
    titulo: 'Creativos',
    texto: 'Los mejores del mes y los que hay que mejorar, comparados contra su grupo. Filtra por plataforma, formato o tipo de campaña.',
  },
  {
    id: 'inteligencia',
    vista: 'inteligencia',
    objetivo: [T('intel-filtros'), T('intel-seleccion')],
    siNoExiste: 'saltar',
    monstruo: 'verde',
    titulo: 'Pon a competir tus creativos',
    texto: 'Elige de 2 a 4 creativos, o grupos de creativos, y compáralos lado a lado con su tendencia.',
  },
  {
    id: 'cargar',
    vista: 'importar',
    objetivo: [T('carga-tabs'), T('carga-venta-real')],
    monstruo: 'libros',
    titulo: 'Datos 1 de 3: los creativos',
    texto: 'Cargar datos alimenta la sección de Creativos: AppsFlyer por creativo (por API o CSV) más la venta real de Meta y TikTok, que se reparte entre los creativos.',
  },
  {
    id: 'af-data',
    vista: 'af-data',
    objetivo: [T('af-filtros'), T('af-por-canal')],
    monstruo: 'libros',
    titulo: 'Datos 2 de 3: la atribución',
    texto: 'AF data es la atribución de AppsFlyer por canal: installs, nuevos clientes, órdenes y su % de participación. Paid y orgánico, como en el Excel, pero limpio.',
  },
  {
    id: 'medios-data',
    vista: 'medios-data',
    objetivo: [T('medios-api'), T('medios-manual')],
    monstruo: 'rojo',
    titulo: 'Datos 3 de 3: el gasto',
    texto: 'Medios data guarda el gasto por medio y campaña. Meta, TikTok y Google llegan solos por API cada hora; lo que todavía no tiene conexión se agrega a mano aquí.',
  },
  {
    id: 'fuentes',
    vista: 'fuentes',
    condicion: tieneFuentes,
    objetivo: [T('fuentes-venta-real'), T('fuentes-kpis')],
    siNoExiste: 'saltar',
    monstruo: 'gotita',
    titulo: 'Fuentes: lo que de verdad vendimos',
    texto: 'La venta real del mes contra lo que reporta AppsFlyer, canal por canal. De aquí salen el CAC y el costo por orden reales. Funnel, Channel y SO profundizan en lo mismo.',
  },
  asistente('Cuando tengas dudas, pregúntame. Respondo con los datos del dashboard y estoy en todas las pestañas del país.'),
  {
    id: 'admin',
    objetivo: T('admin'),
    siNoExiste: 'saltar',
    acciones: ['expandir-menu'],
    posicion: 'derecha',
    monstruo: 'libros',
    titulo: 'Administración',
    texto: ctx => rolAlto(ctx)
      ? 'Aquí das de alta cuentas, invitas usuarios y configuras las cuentas publicitarias de AppsFlyer de cada país.'
      : 'Aquí están las cuentas del equipo y los ajustes de las cuentas publicitarias de cada país.',
  },
  {
    id: 'perfil',
    objetivo: T('perfil'),
    acciones: ['expandir-menu'],
    posicion: 'derecha',
    monstruo: 'peludo',
    titulo: 'Tu perfil',
    texto: 'Ponle tu foto y tu puesto: así te reconocen en el Historial de cambios y en el equipo. Aquí también cambias entre tema claro y oscuro y puedes repetir este tour.',
  },
  final('Ya conoces lo básico. Cada página tiene su "?" con un mini-tour, y si algo no cuadra, pregúntale al asistente.'),
];

/* ============ Tour cliente ============ */
const cliente = [
  bienvenida('Somos los monstruos de EPA. En un minuto te enseñamos dónde ver cómo van tus creativos.'),
  {
    id: 'paises',
    objetivo: T('paises'),
    siNoExiste: 'saltar',
    acciones: ['expandir-menu'],
    posicion: 'derecha',
    monstruo: 'rojo',
    titulo: 'Tu país',
    texto: 'Aquí eliges el país. Todo lo que ves es del país seleccionado.',
  },
  {
    id: 'cr-filtros',
    vista: 'analisis',
    objetivo: [T('cr-filtros'), T('cr-ranking')],
    monstruo: 'verde',
    titulo: 'Elige qué ver',
    texto: 'Filtra el mes, la plataforma, el formato o el tipo de campaña, y decide si el ranking va por volumen o por costo.',
  },
  {
    id: 'cr-top3',
    vista: 'analisis',
    objetivo: T('cr-top3'),
    siNoExiste: 'saltar',
    monstruo: 'gotita',
    titulo: 'El podio del mes',
    texto: 'Los mejores creativos y los que hay que mejorar. Con las flechas cambias entre los dos.',
  },
  {
    id: 'cr-card',
    vista: 'analisis',
    objetivo: T('cr-card'),
    siNoExiste: 'saltar',
    monstruo: 'libros',
    titulo: 'Cada creativo',
    texto: 'Gasto, nuevos clientes, órdenes y costo por cliente. "Sobre la media" o "bajo la media" lo compara contra creativos parecidos. Haz clic en la tarjeta para ver el detalle.',
  },
  asistente('Pregúntame por tus creativos: cuál funcionó mejor, qué formato conviene o cómo van contra el mes pasado.'),
  final('Ya sabes dónde ver tus creativos. Si tienes una duda, el asistente está en la esquina.'),
];

/* ============ Mini-tours (botón "?" de cada página) ============ */
const miniDaily = [
  { id: 'd-mes', vista: 'daily', objetivo: T('daily-mes'), alternativa: T('daily-sin-plan'), monstruo: 'libros',
    titulo: 'El mes', texto: 'Cada mes tiene su plan. Aquí cambias de mes.',
    textoAlternativo: 'Este mes no tiene plan todavía: cópialo del mes anterior o empieza desde cero.' },
  { id: 'd-kpis', vista: 'daily', objetivo: T('daily-kpis'), siNoExiste: 'saltar', monstruo: 'libros',
    titulo: 'Cómo va el mes', texto: 'Presupuesto es la suma de los budgets, Invertido lo gastado, Remanente lo que falta y Pacing qué tan adelantado o atrasado vas contra el ideal.' },
  { id: 'd-metas', vista: 'daily', objetivo: T('daily-metas'), siNoExiste: 'saltar', monstruo: 'gotita',
    titulo: 'Metas', texto: 'Installs, nuevos clientes y órdenes del mes. Toca "Agregar" para ponerle meta a cada una.' },
  { id: 'd-control', vista: 'daily', objetivo: T('daily-control'), siNoExiste: 'saltar', monstruo: 'verde',
    titulo: 'Control de presupuesto', texto: 'Costo contra budget por funnel y por medio. La marca vertical es el % ideal a la fecha. Con las flechas ves más vistas.' },
  { id: 'd-campanias', vista: 'daily', objetivo: T('daily-campanias'), siNoExiste: 'saltar', claseHtml: 'tour-forzar-lapiz', monstruo: 'verde',
    titulo: 'Campañas', texto: 'Filtra por status o funnel. Pasa el mouse por una celda y toca el lápiz para editar presupuesto, daily o nombre.' },
  { id: 'd-agregar', vista: 'daily', objetivo: T('daily-agregar'), siNoExiste: 'saltar', monstruo: 'rojo',
    titulo: 'Agregar campaña', texto: 'Para sumar una campaña nueva al plan del mes.', botones: { siguiente: 'Terminar' } },
];

const miniCarga = [
  { id: 'c-tabs', vista: 'importar', objetivo: T('carga-tabs'), monstruo: 'libros',
    titulo: 'API o CSV', texto: 'Por API se jala directo de AppsFlyer. Por CSV subes el export a mano.' },
  { id: 'c-rango', vista: 'importar', objetivo: T('carga-rango'), siNoExiste: 'saltar', monstruo: 'libros',
    titulo: 'El periodo', texto: 'El mes (API) o el rango de fechas (CSV) que vas a cargar.' },
  { id: 'c-venta', vista: 'importar', objetivo: T('carga-venta-real'), siNoExiste: 'saltar', monstruo: 'gotita',
    titulo: 'Venta real', texto: 'Nuevos clientes y órdenes reales de Meta y TikTok. Se reparten entre los creativos según lo que reporta AppsFlyer.' },
  { id: 'c-archivo', vista: 'importar', objetivo: T('carga-archivo'), siNoExiste: 'saltar', monstruo: 'rojo',
    titulo: 'El archivo', texto: 'Elige el CSV exportado de AppsFlyer.' },
  { id: 'c-importar', vista: 'importar', objetivo: T('carga-importar'), siNoExiste: 'saltar', monstruo: 'verde',
    titulo: 'Importar', texto: 'Cuando todo esté listo, importas. Si algo falla te aparece el detalle del error.' },
  { id: 'c-mensual', vista: 'importar', objetivo: T('carga-mensual'), siNoExiste: 'saltar', monstruo: 'libros',
    titulo: 'Datos por mes', texto: 'Lo que ya está cargado, mes por mes. Desde aquí lo exportas o lo eliminas.', botones: { siguiente: 'Terminar' } },
];

const miniControl = [
  { id: 'g-corte', vista: 'control-gasto', objetivo: T('cg-corte'), siNoExiste: 'saltar', monstruo: 'verde',
    titulo: 'Umbral y corte', texto: 'El % de cambio que dispara una alerta y el último día con datos que se está revisando.' },
  { id: 'g-pestanas', vista: 'control-gasto', objetivo: T('cg-pestanas'), siNoExiste: 'saltar', monstruo: 'verde',
    titulo: 'Por medio', texto: 'General o un medio en específico: Meta, TikTok, Google…' },
  { id: 'g-cuenta', vista: 'control-gasto', objetivo: T('cg-alertas-cuenta'), siNoExiste: 'saltar', monstruo: 'rojo',
    titulo: 'Alertas de la cuenta', texto: 'Cambios grandes a nivel cuenta contra el día, la semana y el mes anteriores.' },
  { id: 'g-alertas', vista: 'control-gasto', objetivo: T('cg-alertas'), siNoExiste: 'saltar', monstruo: 'rojo',
    titulo: 'Revisar en plataforma', texto: 'Campañas que se salieron del umbral. Revísalas directo en Meta o TikTok.' },
  { id: 'g-campanias', vista: 'control-gasto', objetivo: T('cg-campanias'), siNoExiste: 'saltar', monstruo: 'libros',
    titulo: 'Campañas y metas', texto: 'El detalle por campaña con su histórico y metas.', botones: { siguiente: 'Terminar' } },
];

const miniCreativos = [
  { id: 'r-periodo', vista: 'analisis', objetivo: T('cr-periodo'), siNoExiste: 'saltar', monstruo: 'gotita',
    titulo: 'Por mes o por día', texto: 'Por día solo aparece en los países que tienen datos diarios.' },
  { id: 'r-filtros', vista: 'analisis', objetivo: T('cr-filtros'), siNoExiste: 'saltar', monstruo: 'verde',
    titulo: 'Filtros', texto: 'Mes, tipo de campaña, plataforma, tipo de cuenta y formato.' },
  { id: 'r-ranking', vista: 'analisis', objetivo: T('cr-ranking'), siNoExiste: 'saltar', monstruo: 'verde',
    titulo: 'Cómo se rankea', texto: 'Por volumen o por costo, con qué métrica y en qué etapa del funnel.' },
  { id: 'r-buscar', vista: 'analisis', objetivo: '#buscadorCreativos', siNoExiste: 'saltar', monstruo: 'libros',
    titulo: 'Buscador', texto: 'Encuentra un creativo por su nombre.' },
  { id: 'r-top3', vista: 'analisis', objetivo: T('cr-top3'), siNoExiste: 'saltar', monstruo: 'gotita',
    titulo: 'El podio', texto: 'Los 3 mejores y los 3 a mejorar del mes.' },
  { id: 'r-card', vista: 'analisis', objetivo: T('cr-card'), siNoExiste: 'saltar', monstruo: 'libros',
    titulo: 'La tarjeta', texto: 'Gasto, nuevos clientes, órdenes y CAC, y cómo va contra la media de su grupo. Haz clic para ver el detalle.', botones: { siguiente: 'Terminar' } },
];

const miniWeekly = [
  { id: 'w-filtros', vista: 'weekly', objetivo: T('weekly-filtros'), siNoExiste: 'saltar', monstruo: 'libros',
    titulo: 'La semana', texto: 'Elige mes y semana. Todo se compara contra la semana y el mes anteriores.' },
  { id: 'w-kpis', vista: 'weekly', objetivo: T('weekly-kpis'), siNoExiste: 'saltar', monstruo: 'gotita',
    titulo: 'KPIs del mes', texto: 'Gasto, nuevos clientes, órdenes, CAC, CPO, tasa de conversión, installs y CPI, con su cambio contra el periodo anterior.' },
  { id: 'w-funnel', vista: 'weekly', objetivo: T('weekly-funnel'), siNoExiste: 'saltar', monstruo: 'verde',
    titulo: 'Por funnel', texto: 'Awareness, Consideration, Conversion y Loyalty, con qué tipo de campaña explica cada cambio.', botones: { siguiente: 'Terminar' } },
];

const miniOpti = [
  { id: 'o-sync', vista: 'optimizaciones', objetivo: T('opti-sync'), siNoExiste: 'saltar', monstruo: 'libros',
    titulo: 'Se llena solo', texto: 'Los cambios hechos en Meta y TikTok se sincronizan solos. También puedes importarlos de la hoja.' },
  { id: 'o-nueva', vista: 'optimizaciones', objetivo: T('opti-nueva'), siNoExiste: 'saltar', monstruo: 'verde',
    titulo: 'Nueva optimización', texto: 'Para registrar a mano un cambio: subida de presupuesto, pausa, anuncio nuevo.' },
  { id: 'o-filtros', vista: 'optimizaciones', objetivo: T('opti-filtros'), siNoExiste: 'saltar', monstruo: 'gotita',
    titulo: 'Filtros', texto: 'Por mes, medio, tipo de cambio y responsable.', botones: { siguiente: 'Terminar' } },
];

const miniHistorial = [
  { id: 'h-filtros', vista: 'historial', objetivo: T('hist-filtros'), siNoExiste: 'saltar', monstruo: 'libros',
    titulo: 'Área y persona', texto: 'Filtra por área (Daily, Control de gasto, cargas…) o por quién hizo el cambio.' },
  { id: 'h-eventos', vista: 'historial', objetivo: T('hist-eventos'), siNoExiste: 'saltar', monstruo: 'peludo',
    titulo: 'Quién cambió qué', texto: 'Cada cambio con su hora, quién lo hizo y el detalle. Lo más reciente va primero.', botones: { siguiente: 'Terminar' } },
];

const miniIntel = [
  { id: 'i-filtros', vista: 'inteligencia', objetivo: T('intel-filtros'), siNoExiste: 'saltar', monstruo: 'verde',
    titulo: 'Creativos o grupos', texto: 'Compara creativos uno a uno o grupos de creativos. Filtra por mes, plataforma, tipo de cuenta y etapa.' },
  { id: 'i-seleccion', vista: 'inteligencia', objetivo: T('intel-seleccion'), siNoExiste: 'saltar', monstruo: 'gotita',
    titulo: 'Elige a los competidores', texto: 'Toca de 2 a 4 tarjetas. Abajo aparece la barra para compararlos.', botones: { siguiente: 'Terminar' } },
];

const miniAf = [
  { id: 'a-subir', vista: 'af-data', objetivo: T('af-subir'), siNoExiste: 'saltar', monstruo: 'libros',
    titulo: 'Importar CSV de AppsFlyer', texto: 'Subes el export de AppsFlyer y se limpia y clasifica por canal solo.' },
  { id: 'a-filtros', vista: 'af-data', objetivo: T('af-filtros'), siNoExiste: 'saltar', monstruo: 'verde',
    titulo: 'Filtros', texto: 'Mes, fuente final, canal y app.' },
  { id: 'a-canal', vista: 'af-data', objetivo: T('af-por-canal'), siNoExiste: 'saltar', monstruo: 'gotita',
    titulo: 'Por canal', texto: 'Installs, nuevos clientes y órdenes de cada canal, paid y orgánico, con su % de participación.' },
  { id: 'a-detalle', vista: 'af-data', objetivo: T('af-detalle'), siNoExiste: 'saltar', monstruo: 'libros',
    titulo: 'Detalle', texto: 'Fila por fila: fecha, app, media source y campaña. Se puede descargar en CSV.', botones: { siguiente: 'Terminar' } },
];

const miniMedios = [
  { id: 'm-api', vista: 'medios-data', objetivo: T('medios-api'), siNoExiste: 'saltar', monstruo: 'rojo',
    titulo: 'Llega solo', texto: 'Meta, TikTok y Google se actualizan por API cada hora. Aquí ves cuándo fue la última y cuándo es la próxima.' },
  { id: 'm-manual', vista: 'medios-data', objetivo: T('medios-manual'), siNoExiste: 'saltar', monstruo: 'verde',
    titulo: 'Agregar gasto a mano', texto: 'Para medios que todavía no tienen conexión: elige medio, fecha, gasto y campaña.' },
  { id: 'm-medio', vista: 'medios-data', objetivo: T('medios-por-medio'), siNoExiste: 'saltar', monstruo: 'libros',
    titulo: 'Por medio', texto: 'El total del mes por medio y de dónde salió: API o manual.' },
  { id: 'm-campania', vista: 'medios-data', objetivo: T('medios-por-campania'), siNoExiste: 'saltar', monstruo: 'gotita',
    titulo: 'Por campaña', texto: 'Gasto, impresiones, clicks e installs de cada campaña. Se puede descargar en CSV.', botones: { siguiente: 'Terminar' } },
];

const miniDiario = [
  { id: 'di-mes', vista: ctx => ctx?.vista, objetivo: [T('diario-mes'), T('diario-medios')], siNoExiste: 'saltar', monstruo: 'libros',
    titulo: 'El día a día', texto: 'Inversión y resultados de AppsFlyer día por día. Elige el mes y el medio.' },
  { id: 'di-tabla', vista: ctx => ctx?.vista, objetivo: T('diario-tabla'), siNoExiste: 'saltar', monstruo: 'gotita',
    titulo: 'La tabla', texto: 'Por medio ves cada día; por campaña, toca una campaña para ver su detalle por día.', botones: { siguiente: 'Terminar' } },
];

const miniFuentes = [
  { id: 'f-periodo', vista: 'fuentes', objetivo: T('fuentes-periodo'), siNoExiste: 'saltar', monstruo: 'libros',
    titulo: 'Mensual o semanal', texto: 'Cambia entre vista mensual y semanal, y muévete entre periodos con las flechas.' },
  { id: 'f-venta', vista: 'fuentes', objetivo: T('fuentes-venta-real'), siNoExiste: 'saltar', monstruo: 'gotita',
    titulo: 'Venta real', texto: 'Órdenes y nuevos clientes reales del negocio, capturados a mano cada mes. Abajo de cada uno ves lo que dice AppsFlyer.' },
  { id: 'f-kpis', vista: 'fuentes', objetivo: T('fuentes-kpis'), siNoExiste: 'saltar', monstruo: 'verde',
    titulo: 'KPIs', texto: 'Los que dicen AUTO salen solos; los CALCULADO se arman con la venta real. Así ves el CAC y el CPO de verdad.' },
  { id: 'f-resumen', vista: 'fuentes', objetivo: T('fuentes-resumen'), siNoExiste: 'saltar', monstruo: 'libros',
    titulo: 'Por canal', texto: 'El detalle por canal del periodo.', botones: { siguiente: 'Terminar' } },
];

const miniFunnel = [
  { id: 'fu-filtros', vista: 'funnel', objetivo: T('funnel-filtros'), siNoExiste: 'saltar', monstruo: 'verde',
    titulo: 'Segmento y periodo', texto: 'Total del negocio o solo paid, por mes, semana o día.' },
  { id: 'fu-kpis', vista: 'funnel', objetivo: T('funnel-kpis'), siNoExiste: 'saltar', monstruo: 'gotita',
    titulo: 'Las tasas', texto: 'Órdenes, primeras órdenes y las tasas de conversión entre etapas, con su tendencia.' },
  { id: 'fu-tabla', vista: 'funnel', objetivo: T('funnel-tabla'), siNoExiste: 'saltar', monstruo: 'libros',
    titulo: 'Eventos de la app', texto: 'De install a orden, etapa por etapa y mes contra mes.', botones: { siguiente: 'Terminar' } },
];

const miniChannel = [
  { id: 'ch-filtros', vista: 'channel', objetivo: T('channel-filtros'), siNoExiste: 'saltar', monstruo: 'verde',
    titulo: 'Por mes, semana o día', texto: 'Elige cómo agrupar los resultados.' },
  { id: 'ch-tabla', vista: 'channel', objetivo: T('channel-tabla'), siNoExiste: 'saltar', monstruo: 'libros',
    titulo: 'Canal contra canal', texto: 'Installs, nuevos clientes, órdenes y CR de cada medio contra el año anterior.', botones: { siguiente: 'Terminar' } },
];

const miniSo = [
  { id: 'so-filtros', vista: 'so', objetivo: T('so-filtros'), siNoExiste: 'saltar', monstruo: 'verde',
    titulo: 'Total o paid', texto: 'Todo el negocio o solo paid, por mes o por semana.' },
  { id: 'so-tabla', vista: 'so', objetivo: T('so-tabla'), siNoExiste: 'saltar', monstruo: 'rojo',
    titulo: 'Android contra iOS', texto: 'Installs, nuevos clientes, órdenes y registros de cada sistema, con su % del total.', botones: { siguiente: 'Terminar' } },
];

const miniTimeline = [
  { id: 't-vistas', vista: 'timeline', objetivo: T('timeline-vistas'), siNoExiste: 'saltar', monstruo: 'libros',
    titulo: 'Mes o lista', texto: 'Calendario del mes o lista por fecha: los mismos eventos, dos formas de verlos.' },
  { id: 't-grafica', vista: 'timeline', objetivo: T('timeline-grafica'), siNoExiste: 'saltar', monstruo: 'gotita',
    titulo: 'Las franjas', texto: 'Las franjas son los eventos: verde si ayudaron, rojo si afectaron.' },
  { id: 't-alertas', vista: 'timeline', objetivo: T('timeline-alertas'), siNoExiste: 'saltar', monstruo: 'rojo',
    titulo: 'Pausas sin motivo', texto: 'Cuando una campaña se apaga sin motivo, aparece aquí. Explícala o márcala como error.' },
  { id: 't-sugeridos', vista: 'timeline', objetivo: T('timeline-sugeridos'), siNoExiste: 'saltar', monstruo: 'verde',
    titulo: 'Sugeridos', texto: 'Feriados que llegan solos. Nada se publica hasta que alguien lo confirma.', botones: { siguiente: 'Terminar' } },
];

export const TOURS = {
  epa,
  cliente,
  'mini-daily': miniDaily,
  'mini-carga': miniCarga,
  'mini-control': miniControl,
  'mini-creativos': miniCreativos,
  'mini-weekly': miniWeekly,
  'mini-optimizaciones': miniOpti,
  'mini-historial': miniHistorial,
  'mini-inteligencia': miniIntel,
  'mini-af': miniAf,
  'mini-medios': miniMedios,
  'mini-diario': miniDiario,
  'mini-fuentes': miniFuentes,
  'mini-funnel': miniFunnel,
  'mini-channel': miniChannel,
  'mini-so': miniSo,
  'mini-timeline': miniTimeline,
};

/* Qué mini-tour abre el "?" de cada página (el motor lo usa con tada-tour-iniciar { tour: 'mini' }). */
export const MINI_POR_VISTA = {
  daily: 'mini-daily',
  'control-gasto': 'mini-control',
  weekly: 'mini-weekly',
  optimizaciones: 'mini-optimizaciones',
  historial: 'mini-historial',
  analisis: 'mini-creativos',
  inteligencia: 'mini-inteligencia',
  importar: 'mini-carga',
  'af-data': 'mini-af',
  'medios-data': 'mini-medios',
  'diario-medio': 'mini-diario',
  'diario-campania': 'mini-diario',
  fuentes: 'mini-fuentes',
  funnel: 'mini-funnel',
  channel: 'mini-channel',
  so: 'mini-so',
  timeline: 'mini-timeline',
};

/* Tour principal según el rol. */
export const elegirTour = ctx => (ctx?.usuario?.rol === 'cliente' ? 'cliente' : 'epa');
