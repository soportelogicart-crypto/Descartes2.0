import { imprimirTermicaDispositivo } from '@/api/ventas'
import { getDescartesBridge } from '@/bridge/electron'
import { cargarPuesto, type PuestoDoc } from '@/composables/impresionDocumentoA4Shared'
import { ANCHO_TICKET } from '@/composables/comprobanteTarjeta'

/**
 * La térmica rasteriza el logo con nativeImage, que solo lee PNG y JPEG.
 * Un logo BMP/GIF/WebP (válido en A4) se convierte a PNG antes de enviarlo.
 */
async function emblemaParaTermica(dataUrl: string | undefined): Promise<string | undefined> {
  const url = String(dataUrl ?? '').trim()
  if (!url || /^data:image\/(png|jpe?g);/i.test(url)) return url || undefined
  try {
    const img = new Image()
    await new Promise<void>((resolve, reject) => {
      img.onload = () => resolve()
      img.onerror = () => reject(new Error('imagen no legible'))
      img.src = url
    })
    const canvas = document.createElement('canvas')
    canvas.width = img.naturalWidth
    canvas.height = img.naturalHeight
    const ctx = canvas.getContext('2d')
    if (!ctx) return undefined
    ctx.fillStyle = '#fff'
    ctx.fillRect(0, 0, canvas.width, canvas.height)
    ctx.drawImage(img, 0, 0)
    return canvas.toDataURL('image/png')
  } catch {
    return undefined
  }
}

function impresoraTicketsPuesto(puesto: PuestoDoc): string {
  const principal = String(puesto.impresoraTickets ?? '').trim()
  if (principal) return principal
  return String(puesto.impresoraTicketsF ?? '').trim()
}

/**
 * Ticket ESC/POS RAW (TICKETU/TICKETW son Epson TM, datatype RAW).
 * En Electron va por IPC; si no, la API reenvía al agente local.
 */
export async function imprimirTicketTermica(opciones: {
  puestoCodigo: string
  texto: string
  tipo?: string
  empresa?: string
  sesion?: number
  impresora?: string
  puesto?: PuestoDoc
  abrirCajon?: boolean
  /** Logo de tienda (data URL) para imprimir antes del texto si la plantilla incluye emblema. */
  emblemaDataUrl?: string
}): Promise<{ message: string; stub: boolean; impresora: string }> {
  const texto = opciones.texto.trim()
  if (!texto) {
    throw new Error('El ticket no tiene contenido para imprimir.')
  }

  const puestoCodigo = opciones.puestoCodigo.trim()
  if (!puestoCodigo) {
    throw new Error('Configure el puesto de este equipo para imprimir.')
  }

  const puesto = opciones.puesto ?? (await cargarPuesto(puestoCodigo))
  const impresora = String(opciones.impresora ?? '').trim() || impresoraTicketsPuesto(puesto)
  if (!impresora) {
    throw new Error(
      'Configure la impresora de tickets del puesto (Puestos → Datos Generales → Tickets).'
    )
  }

  const payload = {
    texto,
    tipo: opciones.tipo ?? 'ticket',
    impresora,
    abrirCajon: Boolean(opciones.abrirCajon),
    cortar: true,
    ancho: ANCHO_TICKET,
    emblemaDataUrl: await emblemaParaTermica(opciones.emblemaDataUrl),
  }

  const bridge = getDescartesBridge()
  if (bridge?.printTicket) {
    const res = await bridge.printTicket(payload)
    if (!res.ok) {
      throw new Error(res.message || 'No se pudo imprimir el ticket')
    }
    return {
      message: res.message || `Ticket enviado a «${impresora}»`,
      stub: Boolean(res.stub),
      impresora,
    }
  }

  const res = await imprimirTermicaDispositivo(puestoCodigo, {
    ...payload,
    empresa: opciones.empresa,
    sesion: opciones.sesion,
  })
  if (!res.agenteOnline) {
    throw new Error(res.message || 'Agente Electron no disponible para imprimir el ticket.')
  }
  if (!res.ok) {
    throw new Error(res.message || 'No se pudo imprimir el ticket')
  }
  return {
    message: res.stub ? `Stub: ${res.message}` : res.message || `Ticket enviado a «${impresora}»`,
    stub: Boolean(res.stub),
    impresora: String(res.impresora ?? impresora),
  }
}
