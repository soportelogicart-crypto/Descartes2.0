import { encolarImpresionPuesto, estadoTrabajoPuesto } from '@/api/colaImpresion'
import { getDescartesBridge } from '@/bridge/electron'
import { cargarPuesto, type PuestoDoc } from '@/composables/impresionDocumentoA4Shared'
import { ANCHO_TICKET, anchoTicketPuesto } from '@/composables/comprobanteTarjeta'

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
 * En Electron va por IPC. Sin Electron (móvil, navegador, nube) se deja en la cola del puesto
 * asignado y el Electron de ese puesto lo imprime en sus impresoras.
 */
/**
 * Columnas de la impresora que imprimirá un ticket del puesto. Con Electron sale por la impresora
 * del propio puesto. Sin Electron (móvil) la cola lo manda al puesto de «Imprimir en el puesto»:
 * su ancho es el que manda. Sin datos suficientes, 64.
 */
export async function anchoTicketParaPuesto(puestoCodigo: string, puesto?: PuestoDoc): Promise<number> {
  const codigo = puestoCodigo.trim()
  try {
    const doc = puesto ?? (await cargarPuesto(codigo))
    const propio = anchoTicketPuesto(doc.caracteresPorLinea)
    const destino = String(doc.puestoImpresion ?? '').trim()
    if (getDescartesBridge()?.printTicket || !destino || destino === codigo) return propio
    try {
      return anchoTicketPuesto((await cargarPuesto(destino)).caracteresPorLinea)
    } catch {
      return propio
    }
  } catch {
    return ANCHO_TICKET
  }
}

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
  /** Columnas de la impresora que imprimirá el ticket (letra pequeña). Sin valor: 64. */
  ancho?: number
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
  const bridge = getDescartesBridge()
  // Sin Electron la impresora la decide el servidor: la del puesto físico indicado en «Imprimir en el puesto».
  const puestoImpresion = String(puesto.puestoImpresion ?? '').trim()
  if (!impresora && (bridge?.printTicket || !puestoImpresion)) {
    throw new Error(
      'Configure la impresora de tickets del puesto (Puestos → Datos Generales → Tickets) ' +
        'o, en un móvil, el puesto en el que imprimir.'
    )
  }

  const emblemaDataUrl = await emblemaParaTermica(opciones.emblemaDataUrl)
  const payload = {
    texto,
    tipo: opciones.tipo ?? 'ticket',
    impresora,
    abrirCajon: Boolean(opciones.abrirCajon),
    cortar: true,
    ancho: anchoTicketPuesto(opciones.ancho ?? ANCHO_TICKET),
    emblemaDataUrl,
  }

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

  // Sin Electron (móvil, navegador, nube): el ticket se deja en la cola del puesto asignado y el
  // Electron de ese puesto lo imprime en sus impresoras. La marca del logo viaja en el texto y el
  // Electron pone el logo de su carpeta (el móvil no tiene esa imagen).
  const { emblemaDataUrl: _logo, ...paraCola } = payload
  void _logo
  const trabajo = await encolarImpresionPuesto(puestoCodigo, paraCola)
  // El trabajo puede haberse redirigido al puesto físico: se sigue en su cola.
  await esperarImpresion(trabajo.puesto, trabajo.id)
  return {
    message: `Ticket impreso en «${trabajo.impresora}» (puesto ${trabajo.puesto})`,
    stub: false,
    impresora: trabajo.impresora,
  }
}

/** El Electron consulta la cola cada pocos segundos: se espera a que confirme el resultado. */
const ESPERA_IMPRESION_MS = 20000
const SONDEO_IMPRESION_MS = 1000

async function esperarImpresion(puesto: string, id: number): Promise<void> {
  const limite = Date.now() + ESPERA_IMPRESION_MS
  let ultimoError = ''
  while (Date.now() < limite) {
    await new Promise((r) => setTimeout(r, SONDEO_IMPRESION_MS))
    const t = await estadoTrabajoPuesto(puesto, id)
    if (t.estado === 'impreso') return
    if (t.estado === 'error') throw new Error(t.error || 'No se pudo imprimir el ticket')
    if (t.estado === 'caducado') throw new Error('Nadie ha recogido el ticket a tiempo')
    ultimoError = t.error || ultimoError
  }
  if (ultimoError) throw new Error(`No se pudo imprimir el ticket en el puesto ${puesto}: ${ultimoError}`)
  throw new Error(
    `El puesto ${puesto} no ha recogido el ticket. Compruebe que la aplicación Electron de ese puesto ` +
      'está abierta. El ticket seguirá en cola unos minutos y saldrá si se abre.'
  )
}
