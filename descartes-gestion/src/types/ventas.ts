import type { AbcVentasDimensionId } from '@/config/abc-ventas-dimensiones'

export type VentaResumen = {
  empresa: string
  tipo: string
  albaran: number
  fecha: string | null
  cliente: string | null
  razonSocial: string | null
  puesto: string | null
  vendedor: string | null
  estado: string | null
  importe: number
  facturada: boolean
  bloqueado?: boolean
  /** Ticket tipificado (FacturaTipo=T y Factura>0): no editable, puede pasar a factura. */
  esTicket?: boolean
  factura: number | null
  facturaTipo: string | null
  sesion: number | null
  mesa?: number | null
  impreso?: boolean
  /** Si > 0, este albarán es abono del albarán indicado. */
  albaranOrigenAbono?: number | null
  /** País de entrega (PaisEnvio) del albarán. */
  paisEnvio?: string | null
  /** Pedido de origen y empresa que lo creó (la del albarán si no consta otra). */
  pedido?: number | null
  empresaPedido?: string | null
  /** Ticket provisional sin conexión (OFF-07-000001) guardado al sincronizar. */
  referencia1?: string | null
  /** Estado en tabla Facturas (F=contado, G=crédito/diferida). */
  facturaEstado?: string | null
  facturaContadoDiferida?: boolean
  /** API: admite abono parcial por líneas (albarán cerrado, ticket o factura contado). */
  permiteAbonoParcial?: boolean
  /** Si es abono: datos del documento origen (albarán / ticket / factura). */
  origenDocumento?: {
    albaran: number
    tipo?: string | null
    facturaTipo?: string | null
    factura?: number | null
    etiqueta: string
  } | null
  /** Abonos ya generados desde este documento. */
  abonosExistentes?: { albaran: number; fecha: string | null; importe: number }[]
  /** NroLin del documento origen ya abonados por completo. */
  nroLinsAbonados?: number[]
  /** Estado del encargo (sobres de revelado) del albarán: pendiente_revelar | pendiente_entrega | entregado. */
  encargoEstado?: string | null
}

/** Encargo que la venta crea o actualiza al guardarse (respuesta de crear/actualizar). */
export type EncargoDeVenta = {
  numero: number
  albaran: number
  albaranEmpresa: string
  estado: string
  modalidad: string
  etiquetasPedidas: number
  etiquetasImpresas: number
  [k: string]: unknown
}

/** Albaranes de venta incluidos en la misma factura/ticket (consulta «Otra venta»). */
export type VentaAlbaranFacturaResumen = {
  empresa: string
  tipo: string
  albaran: number
  fecha: string | null
  cliente?: string | null
  importe?: number
}

export type VentaLinea = {
  /** Clave solo de pantalla, para no reutilizar la fila al reordenar. */
  clave?: string
  nroLin?: number
  /** Restaurante: la línea ya se envió a cocina (no se reenvía al guardar). */
  impresaCocina?: boolean
  articulo: string | null
  descripcion: string | null
  loteVenta?: string | null
  /** Lote / pasaporte fitosanitario asignado a la línea (AlbaranesVentasLin.LoteFito). */
  loteFito?: string | null
  /** Metadatos del artículo (consulta / impresión). */
  pasaporteFitosanitario?: boolean
  lotePasaporte?: boolean
  registroSanitario?: string | null
  cantidad: number
  precio: number
  /** Precio de tarifa de venta, para imprimir el albarán del jardinero sin guardar otro importe. */
  precioTarifa?: number
  /** PVP actual del artículo, solo si la línea no guardó PrecioTarifa (albaranes antiguos). */
  pvpVigente?: number
  anotacion?: string | null
  /** Zona de la línea (copiada de la del pedido o de la ubicación del artículo); solo sirve para ordenar. */
  zona?: string | null
  /** Restaurante: comensal que pidió la línea (null si la tienda no pide comensal). */
  comensal?: number | null
  pjeDto: number
  importe: number
  pjeIva?: number
  /** Línea regalada por una oferta: la oferta no le recalcula el descuento. */
  regalo?: boolean
  /** El artículo lleva sobre: solo en la ficha abierta, para elegir la entrega antes de grabar. */
  llevaSobre?: boolean
}

export type VentaDetalle = VentaResumen & {
  /** Restaurante: comensales de la mesa (cabecera). */
  cubiertos?: number
  /** Ticket emitido sin conexión (base local), pendiente de enviar al servidor. */
  offline?: boolean
  /** Número provisional de la serie del puesto (OFF-P01-000123). */
  numeroOffline?: string | null
  /**
   * Huella de las líneas y del cliente tal como están en el servidor. Se devuelve al guardar como
   * `huellaBase`: si otro terminal cambió la cuenta mientras tanto, el servidor rechaza el guardado.
   */
  huellaLineas?: string
  razonSocial2?: string | null
  nif?: string | null
  representante?: string | null
  transporte?: string | null
  direccionEnvio?: string | null
  poblacionEnvio?: string | null
  codigoPostalEnvio?: string | null
  provinciaEnvio?: string | null
  paisEnvio?: string | null
  /** Dirección fiscal de la ficha de Clientes (solo impresión; distinta de la de envío). */
  direccionFiscal?: string | null
  codigoPostalFiscal?: string | null
  poblacionFiscal?: string | null
  provinciaFiscal?: string | null
  paisFiscal?: string | null
  telefono?: string | null
  telefono2?: string | null
  fax?: string | null
  email?: string | null
  almacen?: number | null
  pedido?: number | null
  referencia1?: string | null
  referencia2?: string | null
  numeroDeSerie?: string | null
  observaciones?: string | null
  pagoACuenta?: number
  /** Encargo generado por líneas con sobre; null si ya no hay sobres. */
  encargo?: EncargoDeVenta | null
  /** Motivo si la venta se guardó pero el encargo no se pudo crear/actualizar. */
  encargoAviso?: string | null
  idioma?: number
  /** Aseguradora del documento (guardada en el propio albarán; no se recalcula). */
  aseguradoraCodigo?: string | null
  aseguradoraNombre?: string | null
  suPedido?: string | null
  clienteFinal?: string | null
  comisionista?: string | null
  pjeComision?: number
  /** Comisiones del documento (copiadas del pedido; editables sin afectar a pedido ni a otros documentos). */
  proveedorComision?: string | null
  importeComisionProveedor?: number
  trabajadorComision1?: string | null
  pjeComision1?: number
  trabajadorComision2?: string | null
  pjeComision2?: number
  sujetoPasivo?: boolean
  portes?: string | null
  fechaEntrega?: string | null
  tarifa?: number | null
  bruto?: number
  descuento?: number
  descuentoFidelizacion?: number
  iva?: number
  pjeIva1?: number
  pjeDto?: number
  pjeRetIrpf?: number
  basRetIrpf?: number
  impRetIrpf?: number
  importeFactura?: number | null
  importeLiquido?: number | null
  /** Datos de impresión de factura diferida. */
  clienteCuentaBancaria?: string | null
  clienteIban?: string | null
  clienteSwift?: string | null
  /** Agencia bancaria del cliente, o Banco si la agencia está vacía. */
  clienteBanco?: string | null
  formaPagoDescripcion?: string | null
  /** FormasPago.Tipo de la factura (X = transferencia). */
  formaPagoTipo?: string | null
  /** FormasPago.Nota de la factura (IBAN de la empresa en transferencias). */
  formaPagoNota?: string | null
  vencimientos?: { fecha: string | null; importe: number }[]
  formasPago: { codigo: string; importe: number }[]
  importesIva: { pjeIva: number; base: number; iva: number }[]
  lineas: VentaLinea[]
  /** Factura creada al compensar este ticket. Si tiene valor, no se puede volver a convertir. */
  facturaConversion?: number | null
  /** Número del ticket negativo creado en la conversión. */
  ticketNegativo?: number | null
  /** Albarán interno de ese ticket negativo. */
  albaranTicketNegativo?: number | null
  /** Si el documento está facturado: resto de albaranes de la misma factura. */
  albaranesFactura?: VentaAlbaranFacturaResumen[]
  valeFidelizacion?: {
    aplicado: number
    saldoRestante: number
    consumos: { vale: number; importe: number; saldo: number }[]
  }
  /** Vale nuevo emitido al devolver con forma de pago Vales. */
  valeEmitido?: { empresa?: string; codigo: number; importe: number; cliente?: string | null } | null
  /** Vale de devolución aplicado en esta compra, y el resto si no se agotó. */
  valeAplicado?: {
    aplicado: number
    codigo: number
    valeResto?: { empresa?: string; codigo: number; importe: number; cliente?: string | null } | null
  } | null
  puntosCanje?: {
    puntos: number
    puntosUsables: number
    euros: number
  }
  fidelizacionPuntos?: {
    compra: number
    acumulados: number
    fechaInicio?: string
    fechaFin?: string
  }
  clubFidelizacion?: {
    elegible: number
    generadoEuros: number
    usadoEuros: number
    disponibleEuros: number
    proximaCaducidad?: string | null
    modoIncompatible?: boolean
    bienvenidaEuros?: number | null
  }
  clubSaldoCobro?: {
    canjeCentimos?: number
    incompatible?: boolean
    motivo?: string | null
  }
}

export type VentaPayload = {
  /** Comisiones del documento: solo se envían si el usuario las ha tocado. */
  proveedorComision?: string
  importeComisionProveedor?: number
  trabajadorComision1?: string
  pjeComision1?: number
  trabajadorComision2?: string
  pjeComision2?: number
  empresa: string
  tipo?: string
  albaran?: number
  /** Control de concurrencia (restaurante): `huellaLineas` con la que se cargó la cuenta. */
  huellaBase?: string
  puesto?: string | null
  cliente?: string | null
  razonSocial?: string | null
  razonSocial2?: string | null
  nif?: string | null
  fecha?: string
  vendedor?: string | null
  vendedorApertura?: string | null
  representante?: string | null
  agente?: string | null
  transporte?: string | null
  direccionEnvio?: string | null
  poblacionEnvio?: string | null
  codigoPostalEnvio?: string | null
  provinciaEnvio?: string | null
  paisEnvio?: string | null
  telefono?: string | null
  telefono2?: string | null
  fax?: string | null
  email?: string | null
  almacen?: number | null
  pedido?: number | null
  referencia1?: string | null
  referencia2?: string | null
  numeroDeSerie?: string | null
  observaciones?: string | null
  pagoACuenta?: number
  idioma?: number
  /** Ausente = automática al crear (cliente, tienda); null = sin aseguradora. */
  aseguradoraCodigo?: string | null
  clienteFinal?: string | null
  comisionista?: string | null
  pjeComision?: number
  sujetoPasivo?: boolean
  portes?: string | null
  fpago1?: string | null
  fpago2?: string | null
  formaPagoPrevista?: string | null
  impFpago1?: number | null
  impFpago2?: number | null
  actividad?: number | null
  tarifa?: number | null
  facturaTipo?: string | null
  empresaFacturacion?: string | null
  vendedorApertura?: string | null
  puestoApertura?: string | null
  pjeIva1?: number
  preciosIvaIncluido?: boolean
  /** Recogida o mensajero, solo mientras el encargo todavía no existe. */
  modalidadEncargo?: 'recogida' | 'envio'
  lineas: VentaLinea[]
}

export type Paged<T> = {
  items: T[]
  total: number
  page: number
  pageSize: number
}

export type SituacionVentasDetalle = {
  empresa: string
  puesto: string
  sesion: number
  fechaInicio: string | null
  fechaFin: string | null
  tickets: number
  importeTickets: number
  facturas: number
  importeFacturas: number
  albaranes: number
  importeAlbaranes: number
}

export type SituacionVentasResponse = {
  modo: 'sesion' | 'fechas' | string
  puesto: string | null
  sesion: number | null
  fechaDesde: string | null
  fechaHasta: string | null
  sesiones: number
  tickets: number
  importeTickets: number
  facturas: number
  importeFacturas: number
  albaranes: number
  importeAlbaranes: number
  totalNumero: number
  totalImporte: number
  totalConAlbaranesNumero: number
  totalConAlbaranesImporte: number
  efectivo: number
  detalle: SituacionVentasDetalle[]
  truncado: boolean
}

export type ArqueoLinea = {
  formaPago: string
  descripcion: string | null
  cuentaParaArqueo: boolean
  acumulado: number
  entrado: number
  diferencia?: number
  agrupacion?: number
  cantidad?: number
  abrirCajon?: boolean
  cajonElectronico?: boolean
}

export type ArqueoAcciones = {
  situacion: boolean
  introducir: boolean
  repetir: boolean
  cerrar: boolean
  entrada: boolean
  salida: boolean
  leerCajon?: boolean
  imprimirTermica?: boolean
}

export type ArqueoDispositivo = {
  cajonElectronico?: boolean
  tipoCajon?: string | null
}

export type ArqueoResponse = {
  empresa: string
  puesto: string
  sesion: number
  totalArqueo: number
  totalAcumulado?: number
  totalEntrado?: number
  totalDiferencia?: number
  estado?: 'abierta' | 'abierta_arqueada' | 'cerrada' | string
  cerrada?: boolean
  arqueada?: boolean
  fechaInicio?: string | null
  fechaFin?: string | null
  cajeroArqueo?: string | null
  cajeroCierre?: string | null
  contadores?: Record<string, number>
  accionesPermitidas?: ArqueoAcciones
  dispositivo?: ArqueoDispositivo
  lineas: ArqueoLinea[]
  formaPagoEfectivoSugerida?: string | null
  ultimoMovimiento?: {
    tipo?: 'entrada' | 'salida' | string
    subtipo?: string
    formaPago?: string
    importe?: number
    deltaAcumulado?: number
    acumuladoAntes?: number
    acumuladoDespues?: number
    concepto?: string
    valeCodigo?: number | null
  }
}

export type DesgloseArqueoLinea = {
  empresa: string
  tipo: string
  albaran: number
  fecha: string
  fechaCorta: string
  puesto: string
  sesion: number
  vendedor: string
  cliente: string
  razonSocial: string | null
  docTipo: string
  factura: number
  fpago1: string | null
  fpago2: string | null
  impFpago1: number
  impFpago2: number
  importe: number
  importeContado: number
  importeCredito: number
}

export type DesgloseArqueoGrupo = {
  clave: string
  etiqueta: string
  contado: number
  credito: number
  total: number
  lineas: DesgloseArqueoLinea[]
}

export type DesgloseArqueoVentasResponse = {
  formato: 'desglosado' | 'resumido' | string
  subtotal: string
  reservas: string
  albaranes: string
  filtros: Record<string, string | number>
  grupos: DesgloseArqueoGrupo[]
  lineas: DesgloseArqueoLinea[]
  totales: { contado: number; credito: number; total: number; documentos: number }
  porAgrupacion: {
    efectivo: number
    cheques: number
    tarjetas: number
    credito: number
    vales: number
    otros: number
  }
}

export type DesgloseArqueoVentasFiltros = {
  formato?: string
  subtotal?: string
  reservas?: string
  albaranes?: string
  empresaDesde?: string
  empresaHasta?: string
  puestoDesde?: string
  puestoHasta?: string
  sesionDesde?: number | string
  sesionHasta?: number | string
  fechaDesde?: string
  fechaHasta?: string
  vendedorDesde?: string
  vendedorHasta?: string
  clienteDesde?: string
  clienteHasta?: string
  albaranDesde?: number | string
  albaranHasta?: number | string
  fpagoDesde?: string
  fpagoHasta?: string
}

/** @deprecated Usar DesgloseArqueoVentasResponse (informe ventas). */
export type ArqueoDesgloseResponse = DesgloseArqueoVentasResponse

export type Anulacion = {
  fecha: string | null
  articulo: string | null
  cantidad: number
  importeLin: number
  motivo: string | null
  cajero: string | null
  puesto: string | null
  mesa: number | null
  sesion: number | null
  empresa: string | null
}

export type CobroPago = {
  tipo: 'cobro' | 'pago'
  formaPago: string
  importe: number
  fecha: string | null
  puesto: string | null
  empresa: string
  tipoAlbaran: string
  albaran: number
}

export type Vale = {
  empresa: string
  codigo: number
  cliente: string | null
  importe: number
  importeOriginal?: number
  saldoPendiente?: number
  /** Legacy Vales.Tipo (I/R/P/S/V/M). */
  tipo?: string
  tipoLabel?: string
  tipoVale?: 'REGALO' | 'FIDELIZACION' | string
  fecha: string | null
  fechaCaducidad: string | null
  liquidado: boolean
  fechaLiquidacion: string | null
  tipoLiquidacion: string | null
  formaPago?: string | null
  motivoOperador?: string | null
  factura?: number
  facturaTipo?: string | null
  albaran?: number
  caducado: boolean
}

export type PedidoResumen = {
  empresa: string
  pedido: number
  cliente: string | null
  razonSocial: string | null
  nif?: string | null
  fecha: string | null
  estado: string | null
  situacion: string | null
  situacionLabel?: string | null
  impreso: boolean
  importe: number
  actualizado?: boolean
  puesto?: string | null
  vendedor?: string | null
  suPedido?: string | null
  codigoPostalEnvio?: string | null
}

export type PedidoLinea = {
  /** Clave solo de pantalla, para no reutilizar la fila al reordenar. */
  clave?: string
  nroLin: number
  articulo: string | null
  descripcion: string | null
  cantidadPedida: number
  cantidadServida?: number
  cantidadAServir?: number
  pendiente?: number
  precio: number
  /** PVP vigente del artículo (Articulos.PrecioVen1), solo lectura: sirve para imprimir con Tarifa 1. */
  precioTarifa?: number
  pjeDto?: number
  importe: number
  pjeIva?: number
  pjeRec?: number
  zona?: string | null
  loteVenta?: string | null
  anotacion?: string | null
  transportista?: string | null
}

export type PedidoDetalle = PedidoResumen & {
  transporte?: string | null
  direccionEnvio?: string | null
  poblacionEnvio?: string | null
  codigoPostalEnvio?: string | null
  provinciaEnvio?: string | null
  paisEnvio?: string | null
  email?: string | null
  observaciones?: string | null
  /** Marca que se pone en la etiqueta del pedido (no es la marca comercial del producto). */
  marcaEtiqueta?: string | null
  proveedorComision?: string | null
  importeComisionProveedor?: number
  trabajadorComision1?: string | null
  pjeComision1?: number
  trabajadorComision2?: string | null
  pjeComision2?: number
  fechaPrevista?: string | null
  importeBase1?: number
  importeIva1?: number
  pjeIva1?: number
  importePreparacion?: number
  pedidosWeb?: boolean
  lineas: PedidoLinea[]
  editable?: boolean
  convertible?: boolean
  pagoACuenta?: number
  pendienteCobro?: number
  ventaAsociada?: { empresa?: string; tipo: string; albaran: number } | null
  /** Aseguradora del pedido (guardada en el propio pedido; no se recalcula). */
  aseguradoraCodigo?: string | null
  aseguradoraNombre?: string | null
}

export type AbcVentasFiltros = {
  dimension: AbcVentasDimensionId
  orden: 'margen' | 'importe' | 'cantidad' | 'coste' | 'vendedor' | 'horas'
  divisa?: string
  iva: 'incluido' | 'desglosado' | 'excluido'
  imArticulos: boolean
  valor: 'precioMedio' | 'precioMedioActual' | 'ultimoPrecio' | 'sinValorTarifa' | 'precioUltimo'
  tipoVenta:
    | 'todos'
    | 'ticket'
    | 'facturas'
    | 'ticketFacturas'
    | 'albaranes'
    | 'ticketsFacturasContado'
    | string
  fechaDesde: string
  fechaHasta: string
  fechaFacturacionDesde?: string
  fechaFacturacionHasta?: string
  macroFamiliaDesde?: string
  macroFamiliaHasta?: string
  familiaDesde?: string
  familiaHasta?: string
  subfamiliaDesde?: string
  subfamiliaHasta?: string
  agrupacionDesde?: string
  agrupacionHasta?: string
  articuloDesde?: string
  articuloHasta?: string
  tiendaDesde?: string
  tiendaHasta?: string
  agenteDesde?: string
  agenteHasta?: string
  representanteDesde?: string
  representanteHasta?: string
  vendedorDesde?: string
  vendedorHasta?: string
  clienteDesde?: string
  clienteHasta?: string
  proveedorDesde?: string
  proveedorHasta?: string
  puestoDesde?: string
  puestoHasta?: string
  sesionDesde?: string
  sesionHasta?: string
  perfilDesde?: string
  perfilHasta?: string
  seccionDesde?: string
  seccionHasta?: string
  subSeccionDesde?: string
  subSeccionHasta?: string
  actividadDesde?: string
  actividadHasta?: string
  tipoDescuentoDesde?: string
  tipoDescuentoHasta?: string
  tarifa?: number | string
  tarifaDesde?: string
  tarifaHasta?: string
  importeDesde?: string
  importeHasta?: string
  facturaDesde?: string
  facturaHasta?: string
  /** Solo ABC proveedores (legacy «Imprimir»). */
  imprimir?: 'codigo' | 'descripcion'
  /** Solo ABC clientes (VentasABCCli). */
  agrupacionClientes?:
    | 'normal'
    | 'provincia'
    | 'codigoPostal'
    | 'normalSaltoCliente'
    | 'codigoPostalSaltoCliente'
  formato?: 'abcVentas'
  /** Solo ABC artículos (VentasABC Art). */
  agrupacionArticulos?:
    | 'sinAgrupacion'
    | 'familia'
    | 'macrofamilia'
    | 'subfamilia'
    | 'agrupacionArticulo'
  formatoArticulos?: 'normal' | 'comisiones' | 'detalleComision' | 'extendido'
  /** VentasABC Semanal. */
  diaSemanaAbc?:
    | 'todos'
    | 'lunes'
    | 'martes'
    | 'miercoles'
    | 'jueves'
    | 'viernes'
    | 'sabado'
    | 'domingo'
  desgloseSemanal?: 'importe' | 'unidades' | 'coste'
  semanaDesde?: string
  semanaHasta?: string
  /** VentasABC Horas. */
  intervaloHoras?: 'hora' | 'mediaHora' | 'cuartoHora' | 'cincoMinutos'
  graficoPor?: 'importe' | 'unidades'
  tipoGestionHoras?: 'abcVentasHoras' | 'ventaHoraria'
  agrupacionHoras?:
    | 'familia'
    | 'subfamilia'
    | 'agrupaciones'
    | 'macrofamilias'
    | 'clientes'
    | 'proveedores'
    | 'vendedores'
    | 'diaSemana'
  /** Solo VentasABC Familias (combo Formato). */
  formatoJerarquia?:
    | 'normal'
    | 'pesoKilogramos'
    | 'mediaImporte'
    | 'agrSinTotales'
    | 'agrConTotales'
}

export type AbcVentasArticulo = {
  codigo: string
  descripcion: string
  unidades: number
  dto: number
  importe: number
  coste: number
  margen: number
  pjeMargen: number
  pjeSobreTotal: number
  mAgr: number
  comision?: number
  familia?: string
  familiaNombre?: string
  proveedor?: string
  proveedorNombre?: string
}

export type AbcVentasTotales = {
  unidades: number
  dto: number
  importe: number
  coste: number
  margen: number
  pjeMargen?: number
  pjeSobreTotal?: number
  comision?: number
  /** VentasABC Horas plano: tickets / albaranes distintos. */
  tickets?: number
}

export type AbcVentasGrupo = {
  codigo: string
  nombre: string
  totales: AbcVentasTotales
  articulos: AbcVentasArticulo[]
  /** Salto de página antes del bloque cliente (impresión). */
  saltoPagina?: boolean
  provincia?: string
  codigoPostal?: string
}

export type AbcVentasBloque = {
  codigo: string
  nombre: string
  totales: AbcVentasTotales
  grupos: AbcVentasGrupo[]
}

export type AbcVentasMatrizCrosstab = {
  metrica: 'importe' | 'unidades' | 'coste'
  columnas: { id: string; nombre: string }[]
  filas: {
    codigo: string
    nombre: string
    celdas: Record<string, number>
    total: number
  }[]
  totalesColumna: Record<string, number>
  totalGeneral: number
}

export type AbcVentasMatrizVentaHoraria = AbcVentasMatrizCrosstab

export type AbcVentasResponse = {
  dimension: string
  orden: string
  valor: string
  iva: string
  imArticulos: boolean
  tipoVenta: string
  divisa?: string
  imprimir?: string
  agrupacionClientes?: string
  formato?: string
  agrupacionArticulos?: string
  formatoArticulos?: string
  formatoJerarquia?: string
  /** Si false, no imprimir TOTAL FAMILIA / TOTAL MACROFAMILIA (formato agr. sin totales). */
  mostrarTotalGrupo?: boolean
  intervaloHoras?: string
  graficoPor?: string
  tipoGestionHoras?: string
  agrupacionHoras?: string
  fechaDesde: string
  fechaHasta: string
  totales: AbcVentasTotales
  grupos: AbcVentasGrupo[]
  bloques?: AbcVentasBloque[] | null
  matrizVentaHoraria?: AbcVentasMatrizVentaHoraria
  matrizSemanal?: AbcVentasMatrizCrosstab
  diaSemanaAbc?: string
  desgloseSemanal?: string
  /** Listado plano legacy (franja + tickets + gráfico). */
  informePlanoHorasAbc?: boolean
  /** Días de la semana — tabla plana + gráfico. */
  informePlanoDiasSemanaAbc?: boolean
}
