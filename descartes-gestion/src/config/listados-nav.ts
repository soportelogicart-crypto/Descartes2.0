import type { NavPermisoNodo } from '@/config/mantenimiento-nav-permisos'
import {
  ABC_COMPRAS_MODULOS_PERMISO,
  ABC_VENTAS_MODULOS_PERMISO,
  STOCK_LISTADO_MODULOS_PERMISO,
  puedeAccederHubAbc,
  puedeAccederHubAbcCompras,
  puedeAccederHubStock,
} from '@/config/listados-permisos'

/**
 * Catálogo declarativo de listados (spec 009). Informes nuevos viven bajo `/listados/...`;
 * accesos reutilizan rutas ya existentes en Ventas, Compras o Facturación.
 */
export type ListadosCategoriaId = 'maestros' | 'ventas' | 'compras' | 'stock' | 'fiscal'

export type ListadoCatalogoItem = {
  id: string
  titulo: string
  descripcion: string
  categoria: ListadosCategoriaId
  palabrasClave: string[]
  /** `informe` = consulta con plantilla común; `acceso` = enlace a pantalla operativa. */
  kind: 'informe' | 'acceso'
  ruta: string
  /** Módulo de permiso (`ver`). Hub además exige `listados`. */
  modulo: string
  /** false = visible en el hub pero aún sin pantalla/API (Próximamente). */
  disponible: boolean
}

export const LISTADOS_CATEGORIAS: { id: ListadosCategoriaId; titulo: string }[] = [
  { id: 'maestros', titulo: 'Maestros' },
  { id: 'ventas', titulo: 'Ventas' },
  { id: 'compras', titulo: 'Compras' },
  { id: 'stock', titulo: 'Stock' },
  { id: 'fiscal', titulo: 'Fiscal y cobros' },
]

export const LISTADOS_CATALOGO: ListadoCatalogoItem[] = [
  {
    id: 'abc-ventas',
    titulo: 'ABC de ventas',
    descripcion: 'Análisis de ventas por periodo; elija la dimensión de agrupación.',
    categoria: 'ventas',
    palabrasClave: ['abc', 'ventas', 'margen', 'familia', 'articulo', 'cliente', 'vendedor'],
    kind: 'informe',
    ruta: '/listados/abc-ventas',
    modulo: 'ventas-abc',
    disponible: true,
  },
  {
    id: 'informe-tickets',
    titulo: 'Informe de tickets / diario de ventas',
    descripcion: 'Resumen de tickets y ventas de mostrador en un periodo.',
    categoria: 'ventas',
    palabrasClave: ['tickets', 'diario', 'ventas', 'mostrador', 'tpv'],
    kind: 'informe',
    ruta: '/listados/informe-tickets',
    modulo: 'listados-informe-tickets',
    disponible: true,
  },
  {
    id: 'detalle-ventas',
    titulo: 'Detalle de ventas',
    descripcion: 'Ventas de los artículos elegidos, por cliente: albaranes y tickets con precio, unidades e importe.',
    categoria: 'ventas',
    palabrasClave: ['detalle', 'ventas', 'articulo', 'cliente', 'albaran', 'ticket', 'quien compro'],
    kind: 'informe',
    ruta: '/listados/detalle-ventas',
    modulo: 'listados-detalle-ventas',
    disponible: true,
  },
  {
    id: 'comparativa-ventas',
    titulo: 'Comparativa de ventas',
    descripcion: 'Comparar ventas entre dos periodos (semana, mes, ejercicio o rango libre) en importe y porcentaje.',
    categoria: 'ventas',
    palabrasClave: ['comparativa', 'ventas', 'periodo', 'ejercicio', 'evolucion', 'tendencia'],
    kind: 'informe',
    ruta: '/listados/comparativa-ventas',
    modulo: 'listados-detalle-ventas',
    disponible: true,
  },
  {
    id: 'clientes-segmentacion',
    titulo: 'Segmentación e inactivos',
    descripcion: 'Segmentar clientes por volumen, frecuencia, importe y detectar clientes inactivos.',
    categoria: 'ventas',
    palabrasClave: ['segmentacion', 'inactivos', 'clientes', 'rfm', 'frecuencia', 'compras'],
    kind: 'informe',
    ruta: '/listados/clientes-segmentacion',
    modulo: 'listados-clientes',
    disponible: true,
  },
  {
    id: 'stock-analisis',
    titulo: 'Análisis de inventario',
    descripcion: 'Artículos sin ventas (90/180 días), exceso de stock por cobertura y anomalías de inventario.',
    categoria: 'stock',
    palabrasClave: ['stock', 'sin ventas', 'exceso', 'rotacion', 'anomalias', 'inventario'],
    kind: 'informe',
    ruta: '/listados/stock-analisis',
    modulo: 'listados-stock',
    disponible: true,
  },
  {
    id: 'cobros-pagos-forma-pago',
    titulo: 'Cobros por forma de pago',
    descripcion: 'Listado de cobros y facturas desglosado por forma de pago con resumen de importes.',
    categoria: 'fiscal',
    palabrasClave: ['cobros', 'pagos', 'forma pago', 'tesoreria', 'facturas'],
    kind: 'informe',
    ruta: '/listados/cobros-pagos-forma-pago',
    modulo: 'listados-informe-iva',
    disponible: true,
  },
  {
    id: 'comparativa-contable',
    titulo: 'Comparativa contable',
    descripcion: 'Comparar saldos contables entre dos periodos o ejercicios por grupo o cuenta.',
    categoria: 'fiscal',
    palabrasClave: ['contabilidad', 'comparativa', 'asientos', 'cuentas', 'saldos', 'ejercicio'],
    kind: 'informe',
    ruta: '/listados/comparativa-contable',
    modulo: 'listados-informe-iva',
    disponible: true,
  },
  {
    id: 'cuadro-mando-financiero',
    titulo: 'Cuadro de mando financiero',
    descripcion: 'KPIs de facturación, compras, margen estimado, evolución mensual, formas de pago y top clientes.',
    categoria: 'fiscal',
    palabrasClave: ['cuadro', 'mando', 'dashboard', 'financiero', 'margen', 'evolucion', 'kpi'],
    kind: 'informe',
    ruta: '/listados/cuadro-mando-financiero',
    modulo: 'listados-informe-iva',
    disponible: true,
  },
  {
    id: 'conciliacion-norma43',
    titulo: 'Conciliación bancaria (Norma 43)',
    descripcion: 'Importar extracto bancario CSB43 / Norma 43 y cruzar automáticamente abonos con facturas.',
    categoria: 'fiscal',
    palabrasClave: ['banco', 'conciliacion', 'norma 43', 'csb43', 'extracto', 'cobros'],
    kind: 'informe',
    ruta: '/listados/conciliacion-norma43',
    modulo: 'listados-informe-iva',
    disponible: true,
  },
  {
    id: 'amortizaciones',
    titulo: 'Amortizaciones y periodificaciones',
    descripcion: 'Cálculo de cuadros de amortización lineal (anual o mensual) y asientos sugeridos.',
    categoria: 'fiscal',
    palabrasClave: ['amortizacion', 'inmovilizado', 'periodificacion', 'cuadro', 'asiento', 'contabilidad'],
    kind: 'informe',
    ruta: '/listados/amortizaciones',
    modulo: 'listados-informe-iva',
    disponible: true,
  },
  {
    id: 'control-horario',
    titulo: 'Control horario',
    descripcion: 'Fichaje de entrada/salida de empleados y registro de jornadas trabajadas.',
    categoria: 'maestros',
    palabrasClave: ['horario', 'fichaje', 'jornada', 'empleados', 'entrada', 'salida'],
    kind: 'informe',
    ruta: '/listados/control-horario',
    modulo: 'listados',
    disponible: true,
  },
  {
    id: 'comisiones-proveedor',
    titulo: 'Comisiones de proveedor',
    descripcion: 'Un pedido por línea: proveedor, importe del pedido e importe de la comisión.',
    categoria: 'ventas',
    palabrasClave: ['comision', 'comisión', 'proveedor', 'pedido'],
    kind: 'informe',
    ruta: '/listados/comisiones-proveedor',
    modulo: 'listados-comisiones-proveedor',
    disponible: true,
  },
  {
    id: 'comisiones-trabajadores',
    titulo: 'Comisiones de trabajadores',
    descripcion: 'Pedidos con comisión de trabajador: porcentaje, importe del pedido e importe de la comisión.',
    categoria: 'ventas',
    palabrasClave: ['comision', 'comisión', 'trabajador', 'pedido', 'porcentaje'],
    kind: 'informe',
    ruta: '/listados/comisiones-trabajadores',
    modulo: 'listados-comisiones-trabajadores',
    disponible: true,
  },
  {
    id: 'comisiones-albaranes',
    titulo: 'Comisiones por albarán',
    descripcion:
      'Comisiones de proveedor y de comisionistas por albarán: importe del albarán, condición y comisión, listas para liquidar.',
    categoria: 'ventas',
    palabrasClave: ['comision', 'comisión', 'albaran', 'albarán', 'liquidar', 'comisionista', 'proveedor'],
    kind: 'informe',
    ruta: '/listados/comisiones-albaranes',
    modulo: 'listados-comisiones-albaranes',
    disponible: true,
  },
  {
    id: 'pedidos-pendientes-entrega',
    titulo: 'Pedidos pendientes de entrega',
    descripcion: 'Pedidos con mercancía por entregar (parcial o sin albarán): cantidades, importe pendiente y detalle por producto.',
    categoria: 'ventas',
    palabrasClave: ['pedido', 'pendiente', 'entrega', 'servir', 'parcial', 'referencia'],
    kind: 'informe',
    ruta: '/listados/pedidos-pendientes-entrega',
    modulo: 'listados-pendientes-entrega',
    disponible: true,
  },
  {
    id: 'clientes',
    titulo: 'Informe de clientes',
    descripcion:
      'Busque clientes por datos, zona, vendedor, compras y fidelización (con o sin tarjeta, puntos).',
    categoria: 'maestros',
    palabrasClave: ['clientes', 'informe', 'fidelizacion', 'tarjeta', 'puntos', 'poblacion', 'busqueda', 'listado'],
    kind: 'informe',
    ruta: '/listados/clientes',
    modulo: 'listados-clientes',
    disponible: true,
  },
  {
    id: 'extracto-clientes',
    titulo: 'Extracto de clientes',
    descripcion: 'Movimientos y saldo de clientes en un periodo.',
    categoria: 'ventas',
    palabrasClave: ['extracto', 'clientes', 'cobros', 'saldo', 'deuda'],
    kind: 'informe',
    ruta: '/listados/extracto-clientes',
    modulo: 'listados-extracto-clientes',
    disponible: true,
  },
  {
    id: 'ventas-situacion',
    titulo: 'Situación de ventas',
    descripcion: 'Totales de tickets, facturas y albaranes por sesión o por fechas.',
    categoria: 'ventas',
    palabrasClave: ['situacion', 'situación', 'tickets', 'facturas', 'sesion', 'efectivo'],
    kind: 'acceso',
    ruta: '/ventas/situacion',
    modulo: 'ventas-situacion',
    disponible: true,
  },
  {
    id: 'ventas-arqueo',
    titulo: 'Arqueo de caja',
    descripcion: 'Consulta de arqueos por puesto y fecha (Ventas).',
    categoria: 'ventas',
    palabrasClave: ['arqueo', 'caja', 'efectivo'],
    kind: 'acceso',
    ruta: '/ventas/arqueo',
    modulo: 'ventas-arqueo',
    disponible: true,
  },
  {
    id: 'ventas-anulaciones',
    titulo: 'Diario de anulaciones',
    descripcion: 'Registro de anulaciones de venta.',
    categoria: 'ventas',
    palabrasClave: ['anulaciones', 'anulacion', 'ventas'],
    kind: 'acceso',
    ruta: '/ventas/anulaciones',
    modulo: 'ventas-anulaciones',
    disponible: true,
  },
  {
    id: 'ventas-cobros-pagos',
    titulo: 'Cobros y pagos',
    descripcion: 'Movimientos de cobros y pagos en caja.',
    categoria: 'ventas',
    palabrasClave: ['cobros', 'pagos', 'caja'],
    kind: 'acceso',
    ruta: '/ventas/cobros-pagos',
    modulo: 'ventas-cobros-pagos',
    disponible: true,
  },
  {
    id: 'compras-pendientes-stock',
    titulo: 'Pendientes de stock (compras)',
    descripcion: 'Material pendiente de servir desde compras.',
    categoria: 'compras',
    palabrasClave: ['pendientes', 'stock', 'compras', 'servir'],
    kind: 'acceso',
    ruta: '/compras/pendientes-stock',
    modulo: 'compras',
    disponible: true,
  },
  {
    id: 'abc-compras',
    titulo: 'ABC de compras',
    descripcion: 'Análisis de compras por periodo; elija la dimensión de agrupación.',
    categoria: 'compras',
    palabrasClave: ['abc', 'compras', 'proveedor', 'familia', 'articulo', 'almacen'],
    kind: 'informe',
    ruta: '/listados/abc-compras',
    modulo: 'compras-abc',
    disponible: true,
  },
  {
    id: 'stock',
    titulo: 'Listado de stock',
    descripcion:
      'Existencias por almacén; macrofamilia, familia, artículo, agrupación, proveedor…',
    categoria: 'stock',
    palabrasClave: [
      'stock',
      'existencias',
      'almacen',
      'inventario',
      'macrofamilia',
      'familia',
      'articulo',
      'agrupacion',
      'proveedor',
    ],
    kind: 'informe',
    ruta: '/listados/stock',
    modulo: 'listados-stock',
    disponible: true,
  },
  {
    id: 'stock-minimos',
    titulo: 'Stock bajo mínimos',
    descripcion: 'Artículos por debajo del stock mínimo.',
    categoria: 'stock',
    palabrasClave: ['minimos', 'minimo', 'stock', 'reposicion'],
    kind: 'informe',
    ruta: '/listados/stock-minimos',
    modulo: 'listados-stock-minimos',
    disponible: true,
  },
  {
    id: 'informe-iva',
    titulo: 'Informe de IVA',
    descripcion: 'Ventas desglosadas por tipo de IVA en un periodo.',
    categoria: 'fiscal',
    palabrasClave: ['iva', 'impuesto', 'fiscal', 'bases'],
    kind: 'informe',
    ruta: '/listados/informe-iva',
    modulo: 'listados-informe-iva',
    disponible: true,
  },
  {
    id: 'facturacion-diario',
    titulo: 'Diario de facturación',
    descripcion: 'Facturas emitidas con filtros, Excel y PDF.',
    categoria: 'fiscal',
    palabrasClave: ['diario', 'facturacion', 'facturas'],
    kind: 'acceso',
    ruta: '/facturacion/diario',
    modulo: 'facturacion-diario',
    disponible: true,
  },
  {
    id: 'mantenimiento-clientes',
    titulo: 'Clientes (mantenimiento)',
    descripcion: 'Abrir el grid de clientes para consultar o exportar desde el mantenimiento.',
    categoria: 'maestros',
    palabrasClave: ['clientes', 'maestro'],
    kind: 'acceso',
    ruta: '/mantenimiento/clientes',
    modulo: 'clientes',
    disponible: true,
  },
  {
    id: 'mantenimiento-articulos',
    titulo: 'Artículos (mantenimiento)',
    descripcion: 'Abrir el grid de artículos.',
    categoria: 'maestros',
    palabrasClave: ['articulos', 'articulo', 'maestro'],
    kind: 'acceso',
    ruta: '/mantenimiento/articulos',
    modulo: 'articulos',
    disponible: true,
  },
  {
    id: 'mantenimiento-proveedores',
    titulo: 'Proveedores (mantenimiento)',
    descripcion: 'Abrir el grid de proveedores.',
    categoria: 'maestros',
    palabrasClave: ['proveedores', 'maestro'],
    kind: 'acceso',
    ruta: '/mantenimiento/proveedores',
    modulo: 'proveedores',
    disponible: true,
  },
]

export function listadoPorId(id: string): ListadoCatalogoItem | undefined {
  return LISTADOS_CATALOGO.find((i) => i.id === id)
}

/** Texto normalizado para buscador del hub (sin acentos, minúsculas). */
export function normalizarTextoBusqueda(texto: string): string {
  return texto
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
}

const INFORMES_SIN_SUBMENU = LISTADOS_CATALOGO.filter(
  (i) =>
    i.kind === 'informe' &&
    i.id !== 'stock' &&
    i.id !== 'abc-ventas' &&
    i.id !== 'abc-compras',
)

/** Matriz de permisos en Mantenimiento → Roles (sección Listados). */
export const listadosNavPermisos: NavPermisoNodo[] = [
  { tipo: 'item', id: 'listados-hub', titulo: 'Catálogo de listados (hub)', modulo: 'listados' },
  {
    tipo: 'grupo',
    id: 'listados-informes',
    titulo: 'Informes del catálogo',
    children: INFORMES_SIN_SUBMENU.map((i) => ({
      id: i.id,
      titulo: i.titulo,
      modulo: i.modulo,
    })),
  },
  {
    tipo: 'grupo',
    id: 'listados-stock-submenu',
    titulo: 'Listado de stock (agrupaciones)',
    children: [
      { id: 'listados-stock-padre', titulo: 'Acceso al submenú (general)', modulo: 'listados-stock' },
      ...STOCK_LISTADO_MODULOS_PERMISO.map((s) => ({
        id: s.id,
        titulo: s.titulo,
        modulo: s.modulo,
      })),
    ],
  },
  {
    tipo: 'grupo',
    id: 'listados-abc-submenu',
    titulo: 'ABC de ventas (dimensiones)',
    children: [
      { id: 'ventas-abc-padre', titulo: 'Acceso al submenú (general)', modulo: 'ventas-abc' },
      ...ABC_VENTAS_MODULOS_PERMISO.map((s) => ({
        id: s.id,
        titulo: s.titulo,
        modulo: s.modulo,
      })),
    ],
  },
  {
    tipo: 'grupo',
    id: 'listados-abc-compras-submenu',
    titulo: 'ABC de compras (dimensiones)',
    children: [
      { id: 'compras-abc-padre', titulo: 'Acceso al submenú (general)', modulo: 'compras-abc' },
      ...ABC_COMPRAS_MODULOS_PERMISO.map((s) => ({
        id: s.id,
        titulo: s.titulo,
        modulo: s.modulo,
      })),
    ],
  },
]

type PuedeFn = (modulo: string, accion: 'ver' | 'crear' | 'editar' | 'eliminar') => boolean

export function puedeVerListadoCatalogo(
  item: ListadoCatalogoItem,
  puede: PuedeFn,
): boolean {
  if (!item.disponible) return false
  return itemHabilitadoEnCatalogo(item, puede)
}

/** Si el usuario puede abrir la tarjeta / informe (submenús incluidos). */
export function itemHabilitadoEnCatalogo(item: ListadoCatalogoItem, puede: PuedeFn): boolean {
  if (!item.disponible) return false
  if (item.id === 'stock') return puedeAccederHubStock(puede)
  if (item.id === 'abc-ventas') return puedeAccederHubAbc(puede)
  if (item.id === 'abc-compras') return puedeAccederHubAbcCompras(puede)
  return puede(item.modulo, 'ver')
}

/** Informes visibles en el hub (se muestran aunque estén deshabilitados). */
export function informesEnCatalogoHub(): ListadoCatalogoItem[] {
  return LISTADOS_CATALOGO.filter((i) => i.kind === 'informe' && i.disponible)
}

/** Algún informe del hub visible (sin contar accesos a otros módulos). */
export function algunInformeListadoVisible(puede: PuedeFn): boolean {
  return informesEnCatalogoHub().some((i) => itemHabilitadoEnCatalogo(i, puede))
}

export function puedeAccederHubListados(puede: PuedeFn): boolean {
  return puede('listados', 'ver') || algunInformeListadoVisible(puede)
}

export function itemCoincideBusqueda(item: ListadoCatalogoItem, consulta: string): boolean {
  const q = normalizarTextoBusqueda(consulta.trim())
  if (!q) return true
  const blob = normalizarTextoBusqueda(
    [item.titulo, item.descripcion, ...item.palabrasClave].join(' ')
  )
  return blob.includes(q)
}
