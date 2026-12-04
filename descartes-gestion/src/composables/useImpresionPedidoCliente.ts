import { listarPagosPedido, type PagoACuentaItem } from '@/api/ventas'
import type { DocumentoPreviewDatos } from '@/config/documentos-plantillas/preview-datos'
import {
  fechaPagoACuenta,
  resumenIvaDesdeLineas,
  textoPagosACuenta,
} from '@/composables/ventaDocumentoPreview'
import {
  cargarPuesto,
  cargarTienda,
  extrasEmpresaParaDocumento,
  imprimirA4Html,
  prepararImpresionA4Puesto,
  type MetaImpresionA4Puesto,
  type ModoImpresionPrecios,
  type PrepImpresionA4,
} from '@/composables/impresionDocumentoA4Shared'
import type { PedidoDetalle } from '@/types/ventas'

function fmtFecha(iso: string | null | undefined): string {
  if (!iso) return ''
  const d = String(iso).slice(0, 10)
  const [y, m, day] = d.split('-')
  if (!y || !m || !day) return String(iso)
  return `${day}/${m}/${y}`
}

function redondear2(n: number): number {
  return Math.round((Number(n) || 0) * 100) / 100
}

export function metaImpresionPedidoCliente(): MetaImpresionA4Puesto {
  return {
    plantillaTipo: 'pedido-cliente',
    formatoKey: 'formatoPedidos',
    nombreKey: 'impPedidos',
    indiceKey: 'impresoraPedidos',
    label: 'Pedido',
  }
}

export function pedidoClienteAPreviewDatos(
  ped: PedidoDetalle,
  extras: {
    empresaNombre?: string
    empresaNif?: string
    empresaDireccion?: string
    empresaCp?: string
    empresaPoblacion?: string
    empresaProvincia?: string
    empresaTelefono?: string
    empresaEmail?: string
    emblemaUrl?: string
    pagosACuenta?: PagoACuentaItem[]
    /** Imprime el PVP vigente del artículo (Tarifa 1). No cambia lo guardado. */
    preciosVenta?: boolean
  } = {}
): DocumentoPreviewDatos {
  const copiaPvp = Boolean(extras.preciosVenta)
  const lineas: DocumentoPreviewDatos['lineas'] = []
  for (const l of ped.lineas ?? []) {
    const art = String(l.articulo ?? '').trim()
    if (art === '') continue
    if (art.toUpperCase() === 'NO') {
      const nota = String(l.descripcion ?? '').trim()
      if (nota) {
        lineas.push({
          zona: '',
          articulo: '',
          descripcion: '',
          unidades: 0,
          precio: 0,
          dto: 0,
          pjeIva: 0,
          importe: 0,
          nota,
        })
      }
      continue
    }
    const unidades = Number(l.cantidadPedida) || 0
    const precioLinea = Number(l.precio) || 0
    const tarifa = Number(l.precioTarifa) || 0
    // Copia PVP: precio de tarifa y sin el descuento de la línea (igual que en el albarán).
    const precio = copiaPvp ? (tarifa > 0 ? tarifa : precioLinea) : precioLinea
    lineas.push({
      zona: String(l.zona ?? '').trim(),
      articulo: art,
      descripcion: String(l.descripcion ?? ''),
      unidades,
      precio,
      dto: copiaPvp ? 0 : Number(l.pjeDto) || 0,
      pjeIva: Number(l.pjeIva) || 0,
      importe: copiaPvp ? redondear2(unidades * precio) : redondear2(Number(l.importe) || 0),
    })
  }

  let base = redondear2(Number(ped.importeBase1) || Number(ped.importe) || 0)
  let cuota = redondear2(Number(ped.importeIva1) || 0)
  let importeDoc = redondear2(Number(ped.importe) || 0)
  if (copiaPvp) {
    // El pedido no guarda desglose por línea: la base sale de las líneas (precios sin IVA),
    // la cuota se reescala con la misma proporción y el total es base + cuota.
    const neto = resumenIvaDesdeLineas(lineas, false).importe
    const factor = base > 0 ? neto / base : 1
    base = redondear2(neto)
    cuota = redondear2(cuota * factor)
    importeDoc = redondear2(base + cuota)
  }
  const pje = Number(ped.pjeIva1) || 0
  const pagoACuenta = redondear2(Number(ped.pagoACuenta) || 0)
  const pagos = extras.pagosACuenta ?? []
  const textoPagos = textoPagosACuenta(pagoACuenta, pagos)
  const observaciones = [String(ped.observaciones ?? '').trim(), textoPagos].filter(Boolean).join('\n')

  return {
    empresa: {
      nombre: extras.empresaNombre || ped.empresa,
      razonSocial: extras.empresaNombre || ped.empresa,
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
      codigo: String(ped.cliente ?? ''),
      nombre: String(ped.razonSocial ?? ''),
      direccion: String(ped.direccionEnvio ?? ''),
      cp: String(ped.codigoPostalEnvio ?? ''),
      poblacion: String(ped.poblacionEnvio ?? ''),
      provincia: String(ped.provinciaEnvio ?? ''),
      pais: String(ped.paisEnvio ?? ''),
      cif: String(ped.nif ?? ''),
      telefono: '',
      cuentaBancaria: '',
      iban: '',
      swift: '',
    },
    documento: {
      numero: String(ped.pedido),
      serie: '',
      fecha: fmtFecha(ped.fecha),
      suPedido: String(ped.suPedido ?? ''),
      albaran: '',
      terminalSesion: '',
      atendidoPor: String(ped.vendedor ?? ''),
      fechaEntrega: fmtFecha(ped.fechaPrevista),
      transportista: String(ped.transporte ?? ''),
      portes: '',
      observaciones,
      formaPago: '',
      codigoBarras: '',
      pagina: '1/1',
    },
    lineas,
    totales: {
      base,
      ivas: cuota || pje ? [{ pje, base, cuota }] : [],
      importe: importeDoc,
      pagoACuenta,
      liquido: redondear2(importeDoc - pagoACuenta),
      pagosACuentaDetalle: pagos
        .filter((p) => Math.abs(Number(p.importe) || 0) > 0.004)
        .map((p) => ({
          fecha: fechaPagoACuenta(p.fecha),
          importe: redondear2(Number(p.importe) || 0),
          forma: String(p.formaPagoNombre || p.formaPago || '').trim(),
        })),
    },
    vencimientos: [],
    verifactu: { qrPayload: '', url: '' },
    tienda: {
      literalFacturaDiferida: '',
      literalFacturaContado: '',
      literalPresupuesto: '',
      literalVale: '',
      literalTicket: 0,
    },
    puesto: { literales: [] },
  }
}

export async function prepararImpresionPedidoCliente(
  ped: PedidoDetalle,
  opciones: { puestoCodigo: string; modoPrecios?: ModoImpresionPrecios }
): Promise<PrepImpresionA4> {
  // «Sin valorar» solo existe en albaranes: en el pedido se imprime con la tarifa del cliente.
  const modo: ModoImpresionPrecios =
    opciones.modoPrecios === 'sin-valorar' ? 'cliente' : (opciones.modoPrecios ?? 'cliente')
  const puestoCodigo = String(opciones.puestoCodigo || '').trim()
  if (!puestoCodigo) {
    throw new Error('Configure el puesto de este equipo para imprimir.')
  }
  const empresa = String(ped.empresa || '').trim()
  const [puesto, tienda, pagos] = await Promise.all([
    cargarPuesto(puestoCodigo),
    cargarTienda(empresa),
    listarPagosPedido(empresa, ped.pedido).catch(() => null),
  ])
  const extras = await extrasEmpresaParaDocumento(tienda, puesto, empresa)
  const meta = metaImpresionPedidoCliente()
  const extrasDatos = { ...extras, pagosACuenta: pagos?.items ?? [] }
  const prep = await prepararImpresionA4Puesto({
    empresa,
    puestoCodigo,
    meta,
    datos: pedidoClienteAPreviewDatos(ped, { ...extrasDatos, preciosVenta: modo === 'pvp' }),
    titulo: `${meta.label} · ${empresa}-${ped.pedido}`,
  })
  // Ambas versiones: primero la tarifa del cliente y después el PVP.
  if (modo === 'ambas') {
    prep.datosSegundos = pedidoClienteAPreviewDatos(ped, { ...extrasDatos, preciosVenta: true })
  }
  return prep
}

export async function imprimirA4PedidoCliente(
  prep: PrepImpresionA4,
  html: string
): Promise<string> {
  return imprimirA4Html(prep, html)
}
