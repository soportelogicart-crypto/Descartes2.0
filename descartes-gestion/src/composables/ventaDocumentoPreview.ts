import type {
  DocumentoPreviewDatos,
  DocumentoPreviewLinea,
} from '@/config/documentos-plantillas/preview-datos'
import type { VentaDetalle, VentaLinea } from '@/types/ventas'
import { idiomaDocumento } from '@/utils/paisIdioma'
import { esAbonoVenta } from '@/utils/abono'

function fmtFecha(iso: string | null | undefined): string {
  if (!iso) return ''
  const d = String(iso).slice(0, 10)
  const [y, m, day] = d.split('-')
  if (!y || !m || !day) return String(iso)
  return `${day}/${m}/${y}`
}

/** La API devuelve Fecha en ISO con hora ("2026-09-28T07:46:26+02:00"). */
function fmtHora(iso: string | null | undefined): string {
  const m = String(iso ?? '').match(/[T ](\d{2}):(\d{2})/)
  return m ? `${m[1]}:${m[2]}` : ''
}

function redondear2(n: number): number {
  return Math.round((Number(n) || 0) * 100) / 100
}

function eurosDoc(n: number): string {
  return `${(Number(n) || 0).toFixed(2).replace('.', ',')} €`
}

function formaDelPago(p: { formaPago?: string; formaPagoNombre?: string }): string {
  const nombre = String(p.formaPagoNombre ?? '').trim()
  if (nombre) return nombre
  return String(p.formaPago ?? '').trim()
}

/** Fecha de un pago a cuenta en dd/mm/aaaa, venga en ISO o ya en ese formato. */
export function fechaPagoACuenta(fecha: string | undefined): string {
  const texto = String(fecha ?? '').trim()
  if (!texto) return ''
  const iso = texto.match(/^(\d{4})-(\d{2})-(\d{2})/)
  if (iso) return `${iso[3]}/${iso[2]}/${iso[1]}`
  const es = texto.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})/)
  if (es) return `${es[1].padStart(2, '0')}/${es[2].padStart(2, '0')}/${es[3]}`
  return texto.slice(0, 10)
}

/**
 * Base, cuotas de IVA e importe de lo que se imprime, a partir de las líneas ya valoradas.
 * Lo usan la copia con PVP del albarán y la del pedido, para que ambas calculen igual.
 */
export function resumenIvaDesdeLineas(
  lineas: { articulo?: string; pjeIva?: number; importe?: number }[],
  ivaIncluido: boolean
): { ivas: { pje: number; base: number; cuota: number }[]; base: number; importe: number } {
  const importe = redondear2(lineas.reduce((s, l) => s + (Number(l.importe) || 0), 0))
  const porPje = new Map<number, number>()
  for (const l of lineas) {
    if (!l.articulo) continue
    const pje = Number(l.pjeIva) || 0
    const importeLinea = Number(l.importe) || 0
    const b = ivaIncluido || pje <= 0 ? importeLinea / (1 + pje / 100) : importeLinea
    porPje.set(pje, (porPje.get(pje) ?? 0) + b)
  }
  const ivas = [...porPje.entries()].map(([pje, b]) => ({
    pje,
    base: redondear2(b),
    cuota: redondear2((b * pje) / 100),
  }))
  return { ivas, base: ivas.reduce((s, i) => s + i.base, 0), importe }
}

/** Dirección en varias líneas (calle, CP y población, provincia y país). */
function textoDireccion(d: {
  direccion?: string | null
  cp?: string | null
  poblacion?: string | null
  provincia?: string | null
  pais?: string | null
}): string {
  const t = (v: string | null | undefined) => String(v ?? '').trim()
  return [
    t(d.direccion),
    [t(d.cp), t(d.poblacion)].filter(Boolean).join(' '),
    [t(d.provincia), t(d.pais)].filter(Boolean).join(' · '),
  ]
    .filter(Boolean)
    .join('\n')
}

/** Una línea por entrega, siempre con fecha, y el total debajo. */
export function textoPagosACuenta(
  total: number,
  items: { importe: number; formaPago?: string; formaPagoNombre?: string; fecha?: string }[] | undefined,
): string {
  const lineas = (items ?? []).filter((p) => Math.abs(Number(p.importe) || 0) > 0.004)
  if (!lineas.length) {
    return total > 0.004 ? `Total a cuenta: ${eurosDoc(total)}` : ''
  }
  const suma = lineas.reduce((s, p) => s + (Number(p.importe) || 0), 0)
  const totalLinea = total > 0.004 ? total : suma
  const partes = lineas.map((p) => {
    const forma = formaDelPago(p)
    const fecha = fechaPagoACuenta(p.fecha)
    const rotulo = fecha ? `Pago a cuenta ${fecha}` : 'Pago a cuenta'
    const cuerpo = forma ? `${eurosDoc(p.importe)} ${forma}` : eurosDoc(p.importe)
    return `${rotulo}: ${cuerpo}`
  })
  partes.push(`Total a cuenta: ${eurosDoc(totalLinea)}`)
  return partes.join('\n')
}

/** Artículos con Control fitosanitario (Articulos.PasaporteFitosanitario). */
export function lineaRequiereAsteriscoPasaporteFito(l: VentaLinea): boolean {
  return Boolean(l.pasaporteFitosanitario)
}

export const TEXTO_PIE_PASAPORTE_FITOSANITARIO_ALBARAN =
  'Los artículos con asterisco están amparados con el pasaporte Fitosanitario'

/** Pie de albarán cuando hay líneas con asterisco; número = Empresas.PasaporteFitosanitario. */
export function anotacionPiePasaporteFitosanitario(pasaporteEmpresa: string, hayLineasMarcadas: boolean): string {
  if (!hayLineasMarcadas) return ''
  const num = String(pasaporteEmpresa ?? '').trim()
  if (num) return `${TEXTO_PIE_PASAPORTE_FITOSANITARIO_ALBARAN} ${num}`
  return `${TEXTO_PIE_PASAPORTE_FITOSANITARIO_ALBARAN}.`
}

/** Oculta los 4 últimos dígitos. Si ya contiene XXXX, no la toca. */
export function cuentaBancariaEnmascarada(valor: string | null | undefined): string {
  const texto = String(valor ?? '').trim()
  if (!texto || texto.includes('XXXX')) return texto
  let pendientes = 4
  const chars = [...texto]
  for (let i = chars.length - 1; i >= 0 && pendientes > 0; i--) {
    if (/\d/.test(chars[i])) {
      chars[i] = 'X'
      pendientes--
    }
  }
  if (pendientes > 0) return texto
  return chars.join('')
}

/**
 * Datos bancarios del cliente en facturas.
 * Transferencia (FormasPago.Tipo = X): solo el texto de Clasificación → Nota, sin enmascarar.
 * Resto: el IBAN del cliente con los 4 últimos dígitos ocultos y el nombre de la entidad.
 */
export function datosBancariosCliente(datos: {
  formaPagoTipo?: string | null
  formaPagoNota?: string | null
  cuentaBancaria?: string | null
  iban?: string | null
  banco?: string | null
}): { cuentaBancaria: string; iban: string; banco: string } {
  const tipo = String(datos.formaPagoTipo ?? '').trim().toUpperCase()
  if (tipo === 'X') {
    return { cuentaBancaria: String(datos.formaPagoNota ?? '').trim(), iban: '', banco: '' }
  }
  const iban = String(datos.iban ?? '').trim() || String(datos.cuentaBancaria ?? '').trim()
  return {
    cuentaBancaria: cuentaBancariaEnmascarada(iban),
    iban: '',
    banco: String(datos.banco ?? '').trim(),
  }
}

/** Mapea una venta real a los datos de plantilla (preview / ticket / A4). */
export function ventaAPreviewDatos(
  venta: VentaDetalle,
  extras: {
    empresaNombre?: string
    empresaNif?: string
    empresaDireccion?: string
    empresaCp?: string
    empresaPoblacion?: string
    empresaProvincia?: string
    empresaTelefono?: string
    empresaEmail?: string
    literalesPuesto?: string[]
    literalTicket?: number
    literalFacturaDiferida?: string
    literalFacturaContado?: string
    literalPresupuesto?: string
    literalVale?: string
    /** Empresas.SW_IVA: los precios de línea ya llevan IVA. */
    preciosIvaIncluido?: boolean
    /** Data URL del logo de la carpeta `logos`. Vacío = no se imprime. */
    emblemaUrl?: string
    /** Nombre del cajero (Trabajadores); la venta solo guarda el código. */
    vendedorNombre?: string
    pasaporteFitosanitarioEmpresa?: string
    /** Asterisco en línea + pie fitosanitario (solo albarán A4). */
    plantillaTipo?: string
    /** Imprime PrecioTarifa. No cambia los importes guardados. */
    preciosVenta?: boolean
    /** Albarán para el transportista: solo artículos y unidades, sin importes. No cambia lo guardado. */
    sinValorar?: boolean
    /** Entregas a cuenta, cada una con su forma. En crédito puede haber varias. */
    pagosACuenta?: { importe: number; formaPago?: string; formaPagoNombre?: string; fecha?: string }[]
  } = {}
): DocumentoPreviewDatos {
  const ivas = (venta.importesIva ?? []).map((x) => ({
    pje: Number(x.pjeIva) || 0,
    base: redondear2(Number(x.base) || 0),
    cuota: redondear2(Number(x.iva) || 0),
  }))
  const base = ivas.reduce((s, i) => s + i.base, 0) || redondear2(Number(venta.bruto) || 0)

  const numeroOffline = String(venta.numeroOffline ?? '').trim()
  const numDoc = numeroOffline
    ? numeroOffline
    : Number(venta.factura) > 0
      ? String(venta.factura)
      : String(venta.albaran || '')
  // El albarán que viene de un pedido guarda la referencia del cliente en referencia1 y en suPedido:
  // se quitan los repetidos para que no salga dos veces en las observaciones.
  const refs = [
    ...new Set(
      [venta.referencia1, venta.referencia2, venta.suPedido]
        .map((x) => String(x ?? '').trim())
        .filter(Boolean)
    ),
  ]
  const sinValorar = Boolean(extras.sinValorar)
  const pagoACuenta = sinValorar ? 0 : Number(venta.pagoACuenta) || 0
  const pagosACuenta = sinValorar ? [] : extras.pagosACuenta
  const observaciones = [
    numeroOffline ? 'EMITIDO SIN CONEXIÓN' : '',
    String(venta.clienteFinal ?? '').trim() ? `Cliente final: ${String(venta.clienteFinal).trim()}` : '',
    refs.length ? `Ref. cliente: ${refs.join(' · ')}` : '',
    textoPagosACuenta(pagoACuenta, pagosACuenta),
    String(venta.observaciones ?? '').trim(),
  ]
    .filter(Boolean)
    .join('\n')

  const nLit = Math.max(0, Math.min(9, Number(extras.literalTicket ?? 3) || 0))
  const banco = datosBancariosCliente({
    formaPagoTipo: venta.formaPagoTipo,
    formaPagoNota: venta.formaPagoNota,
    cuentaBancaria: venta.clienteCuentaBancaria,
    iban: venta.clienteIban,
    banco: venta.clienteBanco,
  })
  const lits = (extras.literalesPuesto ?? []).slice(0, nLit)
  const tipoDoc = String(extras.plantillaTipo ?? '').trim()
  const anotacionFitoAlbaran = tipoDoc === 'albaran' || tipoDoc.startsWith('factura')
  let hayLineasFito = false
  const lineas: DocumentoPreviewLinea[] = []
  for (const l of venta.lineas ?? []) {
    const art = String(l.articulo ?? '').trim()
    if (art === '') continue
    if (art.toUpperCase() === 'NO') {
      // En una mesa del restaurante las líneas «NO» son apartados para cocina (ENTRANTES, PRIMEROS…):
      // no van al ticket del cliente.
      if (Number(venta.mesa) > 0) continue
      const nota = String(l.descripcion ?? '').trim()
      if (nota) {
        lineas.push({
          articulo: '',
          descripcion: '',
          unidades: 0,
          precio: 0,
          precioSinIva: 0,
          dto: 0,
          pjeIva: 0,
          importe: 0,
          pvp: 0,
          nota,
        })
      }
      continue
    }
    const marcaFito = anotacionFitoAlbaran && lineaRequiereAsteriscoPasaporteFito(l)
    if (marcaFito) hayLineasFito = true
    const precioTarifa = Number(l.precioTarifa) || Number(l.pvpVigente) || 0
    const precioLinea = Number(l.precio) || 0
    // Copia PVP: precio de tarifa y sin el descuento de la línea. Lo guardado no cambia.
    const copiaPvp = Boolean(extras.preciosVenta)
    const precio = copiaPvp ? (precioTarifa > 0 ? precioTarifa : precioLinea) : precioLinea
    const dto = copiaPvp ? 0 : Number(l.pjeDto) || 0
    const unidades = Number(l.cantidad) || 0
    const importe = copiaPvp
      ? redondear2(unidades * precio)
      : Number(l.importe) || 0
    const pje = Number(l.pjeIva) || 0
    const factor = 1 + pje / 100
    const conIva = extras.preciosIvaIncluido || pje <= 0
    // Sin valorar: solo artículo y unidades; ningún dato económico llega a la plantilla.
    lineas.push({
      articulo: art,
      descripcion: String(l.descripcion ?? ''),
      unidades,
      precio: sinValorar ? 0 : precio,
      precioSinIva: sinValorar ? 0 : conIva ? redondear2(precio / factor) : precio,
      dto: sinValorar ? 0 : dto,
      pjeIva: sinValorar ? 0 : pje,
      importe: sinValorar ? 0 : importe,
      pvp: sinValorar ? 0 : conIva ? precio : redondear2(precio * factor),
      marcaPasaporteFito: marcaFito || undefined,
    })
  }

  if (Number(venta.factura) > 0 && Number(venta.albaran) > 0 && lineas.length > 0) {
    lineas.unshift({
      articulo: '',
      descripcion: '',
      unidades: 0,
      precio: 0,
      precioSinIva: 0,
      dto: 0,
      pjeIva: 0,
      importe: 0,
      pvp: 0,
      albaranCabecera: `Albarán ${venta.empresa}-${venta.albaran} de Fecha ${fmtFecha(venta.fecha)}`,
    })
  }

  // Copia con PVP: base, IVA e importe salen de las mismas líneas que se imprimen.
  let importePvp = 0
  let baseDoc = sinValorar ? 0 : base
  let ivasDoc = sinValorar ? [] : ivas
  if (extras.preciosVenta && !sinValorar) {
    const resumen = resumenIvaDesdeLineas(lineas, Boolean(extras.preciosIvaIncluido))
    // Con precios sin IVA, el total de la copia PVP es base + cuotas (como el documento guardado).
    importePvp = extras.preciosIvaIncluido
      ? resumen.importe
      : redondear2(resumen.base + resumen.ivas.reduce((s, i) => s + i.cuota, 0))
    ivasDoc = resumen.ivas
    baseDoc = resumen.base
  }
  const copiaEconomica = Boolean(extras.preciosVenta) || sinValorar

  const anotacionPasaporteFitosanitario = anotacionFitoAlbaran
    ? anotacionPiePasaporteFitosanitario(extras.pasaporteFitosanitarioEmpresa ?? '', hayLineasFito)
    : ''

  // Albarán A4: el bloque de cliente lleva la dirección fiscal y la de entrega sale aparte, destacada.
  const direccionEnvio = {
    direccion: venta.direccionEnvio,
    cp: venta.codigoPostalEnvio,
    poblacion: venta.poblacionEnvio,
    provincia: venta.provinciaEnvio,
    pais: venta.paisEnvio,
  }
  const direccionFiscal = {
    direccion: venta.direccionFiscal,
    cp: venta.codigoPostalFiscal,
    poblacion: venta.poblacionFiscal,
    provincia: venta.provinciaFiscal,
    pais: venta.paisFiscal,
  }
  const hayFiscal = Object.values(direccionFiscal).some((v) => String(v ?? '').trim() !== '')
  const esAlbaranA4 = tipoDoc === 'albaran'
  const dirCliente = esAlbaranA4 && hayFiscal ? direccionFiscal : direccionEnvio
  const direccionEntrega = esAlbaranA4
    ? textoDireccion(direccionEnvio) || textoDireccion(direccionFiscal)
    : ''

  return {
    empresa: {
      nombre: extras.empresaNombre || String(venta.empresa || ''),
      razonSocial: extras.empresaNombre || String(venta.empresa || ''),
      nif: extras.empresaNif || '',
      direccion: extras.empresaDireccion || '',
      cp: extras.empresaCp || '',
      poblacion: extras.empresaPoblacion || '',
      provincia: extras.empresaProvincia || '',
      telefono: extras.empresaTelefono || '',
      fax: '',
      email: extras.empresaEmail || '',
      emblemaUrl: extras.emblemaUrl || '',
      banco: '',
      iban: '',
      swift: '',
    },
    cliente: {
      codigo: String(venta.cliente ?? ''),
      nombre: String(venta.razonSocial ?? ''),
      direccion: String(dirCliente.direccion ?? ''),
      cp: String(dirCliente.cp ?? ''),
      poblacion: String(dirCliente.poblacion ?? ''),
      provincia: String(dirCliente.provincia ?? ''),
      pais: String(dirCliente.pais ?? ''),
      cif: String(venta.nif ?? ''),
      telefono: String(venta.telefono ?? ''),
      cuentaBancaria: banco.cuentaBancaria,
      iban: banco.iban,
      swift: String(venta.clienteSwift ?? ''),
      banco: banco.banco,
    },
    documento: {
      numero: numDoc,
      serie: numeroOffline ? '' : String(venta.tipo ?? ''),
      fecha: fmtFecha(venta.fecha),
      hora: fmtHora(venta.fecha),
      // «Su pedido» = referencia del cliente heredada del pedido; sin ella, el número del pedido.
      suPedido: String(venta.suPedido ?? '').trim() || String(venta.pedido ?? ''),
      albaran: numeroOffline ? '' : String(venta.albaran ?? ''),
      terminalSesion: [venta.puesto, venta.sesion].filter((x) => x != null && String(x).trim()).join('-'),
      atendidoPor: extras.vendedorNombre?.trim() || String(venta.vendedor ?? ''),
      fechaEntrega: fmtFecha(venta.fechaEntrega),
      transportista: String(venta.transporte ?? ''),
      portes: String(venta.portes ?? ''),
      observaciones,
      formaPago: sinValorar
        ? ''
        : String(venta.formaPagoDescripcion ?? venta.formasPago?.[0]?.codigo ?? ''),
      pagos: sinValorar
        ? []
        : (venta.formasPago ?? [])
            .filter((f) => String(f.codigo ?? '').trim() && Math.abs(Number(f.importe) || 0) > 0.004)
            .map((f) => ({ codigo: String(f.codigo).trim(), importe: Number(f.importe) || 0 })),
      codigoBarras: numeroOffline ? `*${numeroOffline}*` : `*${venta.empresa || ''}${venta.albaran || ''}*`,
      pagina: '1/1',
      anotacionPasaporteFitosanitario,
      direccionEntrega,
      idioma: idiomaDocumento(venta.idioma),
      esAbono: esAbonoVenta(venta),
    },
    lineas,
    totales: {
      base: redondear2(baseDoc),
      ivas: ivasDoc,
      importe: copiaEconomica
        ? importePvp
        : redondear2(Number(venta.importeFactura ?? venta.importe) || 0),
      descuentoFidelizacion: copiaEconomica
        ? 0
        : redondear2(Number(venta.descuentoFidelizacion) || 0),
      pjeRetIrpf: sinValorar ? 0 : Number(venta.pjeRetIrpf) || 0,
      basRetIrpf: sinValorar ? 0 : redondear2(Number(venta.basRetIrpf) || 0),
      impRetIrpf: sinValorar ? 0 : redondear2(Number(venta.impRetIrpf) || 0),
      pagoACuenta: redondear2(pagoACuenta),
      pagosACuentaDetalle: (pagosACuenta ?? [])
        .filter((p) => Math.abs(Number(p.importe) || 0) > 0.004)
        .map((p) => ({
          fecha: fechaPagoACuenta(p.fecha),
          importe: redondear2(Number(p.importe) || 0),
          forma: formaDelPago(p),
        })),
      liquido: copiaEconomica
        ? importePvp
        : redondear2(
            venta.importeLiquido != null
              // Con factura, el servidor ya descuenta retención y pago a cuenta.
              ? Number(venta.importeLiquido) || 0
              : (Number(venta.importeFactura ?? venta.importe) || 0) - pagoACuenta
          ),
    },
    fidelizacion: venta.fidelizacionPuntos && !sinValorar
      ? {
          puntosCompra: redondear2(venta.fidelizacionPuntos.compra),
          puntosAcumulados: redondear2(venta.fidelizacionPuntos.acumulados),
        }
      : undefined,
    clubSaldo: venta.clubFidelizacion && !sinValorar
      ? {
          elegible: redondear2(venta.clubFidelizacion.elegible),
          generado: redondear2(venta.clubFidelizacion.generadoEuros),
          usado: redondear2(venta.clubFidelizacion.usadoEuros),
          disponible: redondear2(venta.clubFidelizacion.disponibleEuros),
          proximaCaducidad: venta.clubFidelizacion.proximaCaducidad ?? null,
        }
      : undefined,
    vencimientos: sinValorar
      ? []
      : (venta.vencimientos ?? []).map((v) => ({
          fecha: fmtFecha(v.fecha),
          importe: redondear2(v.importe),
        })),
    verifactu: { qrPayload: '', url: '' },
    tienda: {
      literalFacturaDiferida: extras.literalFacturaDiferida || '',
      literalFacturaContado: extras.literalFacturaContado || '',
      literalPresupuesto: extras.literalPresupuesto || '',
      literalVale: extras.literalVale || '',
      literalTicket: nLit,
    },
    puesto: {
      literales: lits,
    },
  }
}

/** Tipo de plantilla A4 / ticket según el documento tipificado. */
export function tipoPlantillaDesdeVenta(venta: VentaDetalle): {
  esTicket: boolean
  plantillaTipo: string
  /** Claves en ficha Puestos (Generales II). */
  formatoKey: string | null
  nombreKey: string | null
  indiceKey: string | null
  label: string
} {
  const ft = String(venta.facturaTipo ?? '').trim().toUpperCase()
  const fe = String(venta.facturaEstado ?? '').trim().toUpperCase()
  const factura = Number(venta.factura) || 0
  const numeroOffline = Boolean(String(venta.numeroOffline ?? '').trim())
  // Albarán de crédito cobrado sin conexión: aún no tiene número oficial.
  if (numeroOffline && ft !== 'T') {
    return {
      esTicket: false,
      plantillaTipo: 'albaran',
      formatoKey: 'formatoAlbaranes',
      nombreKey: 'impAlbaranes',
      indiceKey: 'impresoraAlbaranes',
      label: 'Albarán provisional',
    }
  }
  // Ticket sin conexión: el número OFF- se imprime en la térmica.
  if (numeroOffline || (ft === 'T' && factura > 0)) {
    return {
      esTicket: true,
      plantillaTipo: 'ticket',
      formatoKey: null,
      nombreKey: null,
      indiceKey: null,
      label: 'Ticket',
    }
  }
  if (ft === 'R') {
    return {
      esTicket: false,
      plantillaTipo: 'presupuesto',
      formatoKey: 'formatoPresupuestos',
      nombreKey: 'impPresupuestos',
      indiceKey: 'impresoraPresupuestos',
      label: 'Presupuesto',
    }
  }
  if (ft === 'F' && factura > 0) {
    if (fe === 'G' || venta.facturaContadoDiferida) {
      return {
        esTicket: false,
        plantillaTipo: 'factura-credito',
        formatoKey: 'formatoFacturas',
        nombreKey: 'impFacturas',
        indiceKey: 'impresoraFacturas',
        label: 'Factura',
      }
    }
    return {
      esTicket: false,
      plantillaTipo: 'factura-contado',
      formatoKey: 'formatoFacturasContado',
      nombreKey: 'impFacturasContado',
      indiceKey: 'impresoraFacturasContado',
      label: 'Factura contado',
    }
  }
  if (ft === 'A' && factura > 0) {
    return {
      esTicket: false,
      plantillaTipo: 'factura-rectificativa',
      formatoKey: 'formatoFacturas',
      nombreKey: 'impFacturas',
      indiceKey: 'impresoraFacturas',
      label: 'Factura rectificativa',
    }
  }
  // Albarán cerrado (finalizado sin tipificar T/F/R)
  return {
    esTicket: false,
    plantillaTipo: 'albaran',
    formatoKey: 'formatoAlbaranes',
    nombreKey: 'impAlbaranes',
    indiceKey: 'impresoraAlbaranes',
    label: 'Albarán',
  }
}

/** Segunda opción del diálogo al reimprimir un documento recuperado. */
export function etiquetaA4ImpresionRecuperado(venta: VentaDetalle): string {
  const ft = String(venta.facturaTipo ?? '').trim().toUpperCase()
  if (ft === 'F' || ft === 'A') return 'Factura'
  if (ft === 'R') return 'Presupuesto'
  return 'Albarán'
}
