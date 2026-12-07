import { api } from '@/api/client'

export type StockAgruparPor =
  | 'articulo'
  | 'familia'
  | 'subfamilia'
  | 'macrofamilia'
  | 'agrupacion'
  | 'proveedor'

export type StockListadoFila = {
  grupoCodigo: string
  grupoNombre: string
  unidades: number
  numArticulos?: number
  articulo?: string
  descripcion?: string
  precioMedio?: number
  precioUltimo?: number
  unidad?: string
  unidadEmpaquetado?: string
  valorPm?: number
  valorPu?: number
}

export type StockListadoResult = {
  agruparPor: StockAgruparPor
  detalle?: boolean
  almacen: number
  almacenNombre?: string
  ano?: number | null
  items: StockListadoFila[]
  totales: { unidades: number; filas: number; valorPm?: number; valorPu?: number }
  truncado: boolean
  limite: number
}

export type StockListadoParams = {
  agruparPor: StockAgruparPor
  almacen?: number
  ocultarCero?: boolean
  stockFiltro?:
    | 'todos'
    | 'superior_0'
    | 'menor_0'
    | 'diferente_0'
    | 'igual_0'
    | 'bloqueo_venta'
  anoDesde?: number
  anoHasta?: number
  mesDesde?: number
  mesHasta?: number
  almacenDesde?: number
  almacenHasta?: number
  macrofamiliaDesde?: string
  macrofamiliaHasta?: string
  familiaDesde?: string
  familiaHasta?: string
  subfamiliaDesde?: string
  subfamiliaHasta?: string
  agrupacionDesde?: string
  agrupacionHasta?: string
  articuloDesde?: string
  articuloHasta?: string
  proveedorDesde?: string
  proveedorHasta?: string
  seccionDesde?: string
  seccionHasta?: string
  subseccionDesde?: string
  subseccionHasta?: string
  ultimaVentaDesde?: string
  ultimaVentaHasta?: string
  fechaAltaDesde?: string
  fechaAltaHasta?: string
  ultCompraDesde?: string
  ultCompraHasta?: string
  ubicacionDesde?: string
  ubicacionHasta?: string
  imArticulos?: string
}

export async function generarListadoStock(params: StockListadoParams): Promise<StockListadoResult> {
  const { data } = await api.get<StockListadoResult>('/api/listados/stock', { params })
  return data
}

export type StockMinimosFila = {
  articulo: string
  descripcion: string
  almacen: number
  almacenNombre: string
  minimo: number
  optimo: number
  stockActual: number
  faltan: number
  proveedorCodigo: string
}

export type StockMinimosResult = {
  almacen: number
  items: StockMinimosFila[]
  totales: { filas: number }
  truncado: boolean
  limite: number
}

export async function generarListadoStockMinimos(params: {
  almacen?: number
}): Promise<StockMinimosResult> {
  const { data } = await api.get<StockMinimosResult>('/api/listados/stock-minimos', { params })
  return data
}

export type InformeIvaDesgloseFila = {
  pjeIva: number
  baseImponible: number
  cuotaIva: number
}

export type InformeIvaFila = {
  empresa: string
  albaran: number
  fecha: string
  numeroTicket: number | null
  facturaTipo: string
  cliente: string
  razonSocial: string
  trasCtb?: boolean
  trasModem?: boolean
  desgloseIva: InformeIvaDesgloseFila[]
  baseImponible: number
  cuotaIva: number
  importeTotal: number
}

export type InformeIvaResumenFila = {
  pjeIva: number
  baseImponible: number
  cuotaIva: number
}

export type InformeIvaResult = {
  fechaDesde: string
  fechaHasta: string
  empresa: string
  tipoDocumento: 'facturas' | 'tickets'
  estado?: string
  formato?: string
  divisa?: string
  facturaDesde: number | null
  facturaHasta: number | null
  soloNumerados: boolean
  items: InformeIvaFila[]
  resumenPorIva: InformeIvaResumenFila[]
  totales: {
    tickets: number
    baseImponible: number
    cuotaIva: number
    importeTotal: number
  }
  truncado: boolean
  limite: number
}

export type InformeIvaParams = {
  fechaDesde: string
  fechaHasta: string
  estado?: string
  formato?: string
  empresaDesde?: string
  empresaHasta?: string
  clienteDesde?: string
  clienteHasta?: string
  origenDesde?: string
  origenHasta?: string
  cierreSesionDesde?: number
  cierreSesionHasta?: number
  puestoDesde?: string
  puestoHasta?: string
  sesionDesde?: number
  sesionHasta?: number
  facturaDesde?: number
  facturaHasta?: number
  tipoDocumento?: 'facturas' | 'tickets'
}

export async function generarInformeIva(params: InformeIvaParams): Promise<InformeIvaResult> {
  const { data } = await api.get<InformeIvaResult>('/api/listados/informe-iva', { params })
  return data
}

export async function descargarInformeIvaPdf(body: InformeIvaParams): Promise<Blob> {
  const { data } = await api.post('/api/listados/informe-iva/pdf', body, { responseType: 'blob' })
  return data as Blob
}

export type InformeTicketsFila = {
  empresa: string
  tiendaNombre?: string
  albaran: number
  fecha: string
  numeroTicket: number | null
  puesto: string
  vendedor: string
  cliente: string
  razonSocial: string
  importe: number
  sesion: number | null
  estado: string
  formaPago: string
  fpago1?: string
  fpago2?: string
  impFpago1?: number
  impFpago2?: number
  nif?: string
  base?: number
  iva?: number
  recargo?: number
  numeroArticulos?: number
  agente?: string
  representante?: string
  origen?: string
  esAbono?: boolean
  desgloseIva?: Array<{
    pjeIva: number
    base: number
    iva: number
    pjeRecargo: number
    recargo: number
    importe: number
  }>
}

export type InformeTicketsPerfilPago = {
  importe: number
  conteo: number
  pje: number
}

export type InformeTicketsResumen = {
  empresa: string
  tiendaNombre: string
  fecha: string | null
  tickets: number
  ticketsVenta?: number
  abonos: number
  numeroArticulos: number
  primerTicket: number | null
  ultimoTicket: number | null
  base: number
  iva: number
  recargo: number
  importe: number
  importeMinimo: number | null
  importeMaximo: number | null
  importeMedio: number
  desgloseIva: Array<{
    pjeIva: number
    pjeRecargo: number
    base: number
    iva: number
    recargo: number
    importe: number
  }>
  formasPago: Array<{ codigo: string; importe: number; conteo: number; agrupacion?: number }>
  perfilPago?: Record<string, InformeTicketsPerfilPago>
}

export type InformeTicketsResult = {
  fechaDesde: string | null
  fechaHasta: string | null
  empresa: string
  puesto: string
  vendedor: string
  divisa?: string
  formato?: string
  soloNumerados: boolean
  items: InformeTicketsFila[]
  resumenDiario?: InformeTicketsResumen[]
  resumenTiendas?: InformeTicketsResumen[]
  exportar?: Array<{
    empresa: string
    tiendaNombre: string
    fecha: string
    numeroTicket: number
    tipo: string
    cliente: string
    razonSocial: string
    nif: string
    pjeIva: number
    base: number
    iva: number
    pjeRecargo: number
    recargo: number
    importe: number
  }>
  totales: {
    tickets: number
    ticketsVenta?: number
    abonos?: number
    importe: number
    base?: number
    iva?: number
    recargo?: number
    numeroArticulos?: number
    importeMinimo?: number | null
    importeMaximo?: number | null
    importeMedio?: number
    primerTicket?: number | null
    ultimoTicket?: number | null
    desgloseIva?: InformeTicketsResumen['desgloseIva']
    formasPago?: InformeTicketsResumen['formasPago']
    perfilPago?: InformeTicketsResumen['perfilPago']
    empresa?: string
    tiendaNombre?: string
    fecha?: string | null
  }
  truncado: boolean
  limite: number
}

export async function generarInformeTickets(params: {
  fechaDesde?: string
  fechaHasta?: string
  formato?: string
  divisa?: string
  empresa?: string
  empresaDesde?: string
  empresaHasta?: string
  puesto?: string
  puestoDesde?: string
  puestoHasta?: string
  sesionDesde?: number
  sesionHasta?: number
  agenteDesde?: string
  agenteHasta?: string
  representanteDesde?: string
  representanteHasta?: string
  clienteDesde?: string
  clienteHasta?: string
  ticketDesde?: number
  ticketHasta?: number
  origenDesde?: string
  origenHasta?: string
  vendedor?: string
  vendedorDesde?: string
  vendedorHasta?: string
  soloNumerados?: boolean
}): Promise<InformeTicketsResult> {
  const { data } = await api.get<InformeTicketsResult>('/api/listados/informe-tickets', { params })
  return data
}

export type ExtractoClientesFila = {
  fecha: string
  tipo: 'factura' | 'albaran' | 'cobro'
  documento: string
  empresa: string
  concepto: string
  debe: number
  haber: number
  saldo: number
}

export type ExtractoClientesResult = {
  fechaDesde: string
  fechaHasta: string
  cliente: string
  razonSocial: string
  empresa: string
  saldoAnterior: number
  saldoFinal: number
  riesgoAcumulado: number
  items: ExtractoClientesFila[]
  totales: { movimientos: number; debe: number; haber: number; neto: number }
  truncado: boolean
  limite: number
}

export async function generarExtractoClientes(params: {
  fechaDesde: string
  fechaHasta: string
  cliente: string
  empresa?: string
}): Promise<ExtractoClientesResult> {
  const { data } = await api.get<ExtractoClientesResult>('/api/listados/extracto-clientes', { params })
  return data
}

export type ClienteListadoFila = {
  codigo: string
  nombre: string
  nif: string
  telefono: string
  email: string
  direccion: string
  codigoPostal: string
  poblacion: string
  provincia: string
  /** País de entrega (PaisEnvio; si está vacío, el país de la ficha). */
  pais: string
  empresa: string
  vendedor: string
  fechaAlta: string
  ultimaCompra: string
  baja: boolean
  propaganda: boolean
  tarjeta: string
  fidelizacion: boolean
  fidelAlta: string
  puntos: number
  acumuladoFidelizacion: number
}

export type ClientesListadoResult = {
  items: ClienteListadoFila[]
  totales: {
    clientes: number
    conFidelizacion: number
    puntos: number
    acumuladoFidelizacion: number
  }
  truncado: boolean
  limite: number
}

export async function generarClientesListado(
  params: Record<string, string | undefined>
): Promise<ClientesListadoResult> {
  const { data } = await api.get<ClientesListadoResult>('/api/listados/clientes', { params })
  return data
}

export type DetalleVentasLinea = {
  empresa: string
  clienteCodigo: string
  fecha: string
  albaran: number
  tipo: string
  esTicket: boolean
  factura: number | null
  articulo: string
  descripcion: string
  precio: number
  unidades: number
  pjeDto: number
  importe: number
}

export type DetalleVentasGrupo = {
  clienteCodigo: string
  clienteNombre: string
  lineas: DetalleVentasLinea[]
  totales: { lineas: number; unidades: number; importe: number }
}

export type DetalleVentasResult = {
  fechaDesde: string | null
  fechaHasta: string | null
  tipoVenta: 'todos' | 'albaranes' | 'tickets'
  grupos: DetalleVentasGrupo[]
  totales: { lineas: number; clientes: number; unidades: number; importe: number }
  truncado: boolean
  limite: number
}

/** Filtros con rango: `desde` / `hasta` (vacío = sin límite). */
export type DetalleVentasParams = Record<string, string | undefined>

export async function generarDetalleVentas(params: DetalleVentasParams): Promise<DetalleVentasResult> {
  const { data } = await api.get<DetalleVentasResult>('/api/listados/detalle-ventas', { params })
  return data
}

export type ComisionPedidoFiltros = {
  tienda?: string
  fechaDesde?: string
  fechaHasta?: string
  pedidoDesde?: string
  pedidoHasta?: string
  clienteDesde?: string
  clienteHasta?: string
  proveedorDesde?: string
  proveedorHasta?: string
  trabajadorDesde?: string
  trabajadorHasta?: string
}

export type ComisionProveedorFila = {
  empresa: string
  pedido: number
  fecha: string
  cliente: string
  clienteNombre: string
  proveedor: string
  proveedorNombre: string
  importePedido: number
  comision: number
}

export type ComisionTrabajadorFila = {
  empresa: string
  pedido: number
  fecha: string
  cliente: string
  clienteNombre: string
  trabajador: string
  trabajadorNombre: string
  importePedido: number
  pje: number
  comision: number
}

export type ComisionesPedidoResult<T> = {
  items: T[]
  totales: { lineas: number; importePedido?: number; comision: number }
  truncado: boolean
  limite: number
}

export async function generarComisionesProveedor(
  params: ComisionPedidoFiltros
): Promise<ComisionesPedidoResult<ComisionProveedorFila>> {
  const { data } = await api.get<ComisionesPedidoResult<ComisionProveedorFila>>(
    '/api/listados/comisiones-proveedor',
    { params }
  )
  return data
}

export async function generarComisionesTrabajadores(
  params: ComisionPedidoFiltros
): Promise<ComisionesPedidoResult<ComisionTrabajadorFila>> {
  const { data } = await api.get<ComisionesPedidoResult<ComisionTrabajadorFila>>(
    '/api/listados/comisiones-trabajadores',
    { params }
  )
  return data
}

export type ComisionAlbaranFiltros = {
  tienda?: string
  fechaDesde?: string
  fechaHasta?: string
  clienteDesde?: string
  clienteHasta?: string
  proveedorDesde?: string
  proveedorHasta?: string
  trabajadorDesde?: string
  trabajadorHasta?: string
  tipo?: 'proveedor' | 'trabajador'
}

export type ComisionAlbaranFila = {
  clave: string
  empresa: string
  tipoAlbaran: string
  albaran: number
  fecha: string
  cliente: string
  clienteNombre: string
  pedido: number
  empresaPedido: string
  importeAlbaran: number
  tipoComision: 'proveedor' | 'trabajador1' | 'trabajador2'
  beneficiario: string
  beneficiarioNombre: string
  condicion: 'fijo' | 'porcentaje'
  pje: number
  comision: number
}

export type ComisionesAlbaranResult = {
  items: ComisionAlbaranFila[]
  totales: {
    albaranes: number
    importeAlbaranes: number
    comisionProveedor: number
    comisionTrabajador1: number
    comisionTrabajador2: number
    comisionTotal: number
    lineas: number
  }
  truncado: boolean
  limite: number
}

export async function generarComisionesAlbaranes(
  params: ComisionAlbaranFiltros
): Promise<ComisionesAlbaranResult> {
  const { data } = await api.get<ComisionesAlbaranResult>('/api/listados/comisiones-albaranes', { params })
  return data
}

export type PedidoPendienteFiltros = {
  tienda?: string
  fechaDesde?: string
  fechaHasta?: string
  previstaDesde?: string
  previstaHasta?: string
  clienteDesde?: string
  clienteHasta?: string
  pedidoDesde?: string
  pedidoHasta?: string
  referencia?: string
  situacion?: 'parcial' | 'sinAlbaran'
}

export type PedidoPendienteFila = {
  empresa: string
  empresaNombre: string
  pedido: number
  fecha: string
  cliente: string
  clienteNombre: string
  referencia: string
  fechaPrevista: string
  importe: number
  cantidadPedida: number
  cantidadEntregada: number
  cantidadPendiente: number
  importePendiente: number
  albaranes: number
  situacion: 'parcial' | 'sinAlbaran'
}

export type PedidosPendientesResult = {
  items: PedidoPendienteFila[]
  totales: { pedidos: number; importe: number; importePendiente: number; cantidadPendiente: number }
  truncado: boolean
  limite: number
}

export type PedidoPendienteLinea = {
  nroLin: number
  articulo: string
  descripcion: string
  zona: string
  cantidadPedida: number
  cantidadEntregada: number
  cantidadPendiente: number
  importePendiente: number
}

export type PedidoPendienteDetalle = Omit<
  PedidoPendienteFila,
  'cantidadPedida' | 'cantidadEntregada' | 'cantidadPendiente' | 'importePendiente' | 'albaranes' | 'situacion'
> & {
  lineas: PedidoPendienteLinea[]
  totales: {
    cantidadPedida: number
    cantidadEntregada: number
    cantidadPendiente: number
    importePendiente: number
  }
}

export async function listarPedidosPendientesEntrega(
  params: PedidoPendienteFiltros
): Promise<PedidosPendientesResult> {
  const { data } = await api.get<PedidosPendientesResult>('/api/listados/pedidos-pendientes-entrega', { params })
  return data
}

export async function obtenerPedidoPendienteDetalle(
  empresa: string,
  pedido: number
): Promise<PedidoPendienteDetalle> {
  const { data } = await api.get<PedidoPendienteDetalle>(
    `/api/listados/pedidos-pendientes-entrega/${encodeURIComponent(empresa)}/${pedido}`
  )
  return data
}