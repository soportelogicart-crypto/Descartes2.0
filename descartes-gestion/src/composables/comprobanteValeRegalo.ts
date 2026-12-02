import { cargarEmblemaEmpresa } from '@/composables/cargarEmblemaEmpresa'
import { ANCHO_TICKET, anchoGrandeTicket, centrarTicket } from '@/composables/comprobanteTarjeta'
import { anchoTicketParaPuesto, imprimirTicketTermica } from '@/composables/impresionTicketTermica'
import { TICKET_MARCA_BARRAS, TICKET_MARCA_DOBLE } from '@/config/documentos-plantillas/ticket-texto'
import type { ArqueoResponse } from '@/types/ventas'

function lineaTicket(izq: string, der: string, ancho = ANCHO_TICKET): string {
  const derecha = der.trim()
  const izquierda = izq.trim()
  if (!derecha) return izquierda.slice(0, ancho)
  const hueco = Math.max(0, ancho - derecha.length - 1)
  return `${izquierda.slice(0, hueco).padEnd(hueco)} ${derecha}`.slice(0, ancho)
}

function eurosTicket(n: number): string {
  return `${n.toFixed(2).replace('.', ',')} EUR`
}

export function cabeceraComprobanteMovimientoCaja(
  res: ArqueoResponse,
  cajeroLabel: string,
  ancho = ANCHO_TICKET
): string[] {
  const ahora = new Date()
  const fecha = ahora.toLocaleString('es-ES', {
    day: '2-digit',
    month: '2-digit',
    year: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
  })
  const cajero = cajeroLabel.trim() || '-'
  return [
    lineaTicket('Empresa', res.empresa, ancho),
    lineaTicket('Puesto', res.puesto, ancho),
    lineaTicket('Sesion', String(res.sesion), ancho),
    lineaTicket('Fecha', fecha, ancho),
    lineaTicket('Cajero', cajero, ancho),
  ]
}

/** Ticket de emisión de vale regalo (entrada de caja subtipo R). */
export function textoComprobanteValeRegalo(
  res: ArqueoResponse,
  cajeroLabel: string,
  ancho = ANCHO_TICKET
): string {
  const mov = res.ultimoMovimiento
  const forma = String(mov?.formaPago ?? '').trim()
  const linea = res.lineas.find((l) => l.formaPago === forma)
  const desc = String(linea?.descripcion ?? '').trim()
  const sep = ''.padEnd(ancho, '-')
  const importe = Number(mov?.importe) || 0
  const codVale = mov?.valeCodigo != null ? Number(mov.valeCodigo) : 0

  const lines = [
    TICKET_MARCA_DOBLE + centrarTicket('VALE REGALO', anchoGrandeTicket(ancho)),
    '',
    centrarTicket('Comprobante de emision', ancho),
    '',
    ...cabeceraComprobanteMovimientoCaja(res, cajeroLabel, ancho),
    sep,
    lineaTicket('Documento', 'Vale regalo (Tipo R)', ancho),
  ]
  if (codVale > 0) lines.push(lineaTicket('No. vale', String(codVale), ancho))
  lines.push(lineaTicket('Importe', eurosTicket(importe), ancho))
  if (desc || forma) lines.push(lineaTicket('Forma pago', desc ? `${forma} ${desc}` : forma, ancho))
  const concepto = String(mov?.concepto ?? '').trim()
  if (concepto) lines.push(lineaTicket('Concepto', concepto, ancho))
  lines.push(sep)
  lines.push(centrarTicket('Pendiente de liquidacion', ancho))
  if (codVale > 0) {
    lines.push('')
    lines.push(TICKET_MARCA_BARRAS + String(codVale))
  }
  lines.push(sep)
  return lines.join('\n')
}

export async function imprimirComprobanteValeRegalo(opts: {
  puestoCodigo: string
  res: ArqueoResponse
  cajeroLabel: string
  abrirCajon?: boolean
}): Promise<{ stub?: boolean; message?: string; impresora?: string }> {
  const emblemaDataUrl = (await cargarEmblemaEmpresa(opts.res.empresa)) || undefined
  const ancho = await anchoTicketParaPuesto(opts.puestoCodigo)
  return imprimirTicketTermica({
    puestoCodigo: opts.puestoCodigo,
    texto: textoComprobanteValeRegalo(opts.res, opts.cajeroLabel, ancho),
    tipo: 'vale-regalo',
    empresa: opts.res.empresa,
    sesion: opts.res.sesion,
    abrirCajon: Boolean(opts.abrirCajon),
    emblemaDataUrl,
    ancho,
  })
}
