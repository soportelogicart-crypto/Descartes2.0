import { api } from '@/api/client'
import { getDescartesBridge } from '@/bridge/electron'
import { cargarEmblemaEmpresa } from '@/composables/cargarEmblemaEmpresa'
import {
  documentosPlantillas,
  type DocumentoPlantilla,
} from '@/config/documentos-plantillas'
import { CATALOGO_BLOQUES_TICKET } from '@/config/documentos-plantillas/bloques-catalogo'
import type { DocumentoPreviewDatos } from '@/config/documentos-plantillas/preview-datos'

/** Cómo se valora el documento al imprimirlo. Lo guardado en BD no cambia en ningún caso. */
export type ModoImpresionPrecios = 'cliente' | 'pvp' | 'ambas' | 'sin-valorar'

/**
 * ¿Algún precio del documento se aparta del PVP (precio con tarifa, precio cambiado o
 * descuento de línea)? Si no, imprimir «con tarifa» y «sin tarifa» daría lo mismo y no se pregunta.
 */
export function preciosAfectadosPorTarifa(lineas: ReadonlyArray<object> | null | undefined): boolean {
  for (const item of lineas ?? []) {
    const l = item as Record<string, unknown>
    const articulo = String(l.articulo ?? '').trim()
    if (!articulo || articulo.toUpperCase() === 'NO') continue
    if ((Number(l.pjeDto) || 0) > 0) return true
    const pvp = Number(l.precioTarifa) || Number(l.pvpVigente) || 0
    const precio = Number(l.precio) || 0
    if (pvp > 0 && Math.abs(precio - pvp) > 0.0001) return true
  }
  return false
}

export type PrepImpresionA4 = {
  plantilla: DocumentoPlantilla
  datos: DocumentoPreviewDatos
  /** «Ambas versiones»: segunda página con la misma plantilla (PVP tras la de la tarifa del cliente). */
  datosSegundos?: DocumentoPreviewDatos
  impresoraNombre: string
  impresoraId: number | null
  titulo: string
}

/** Claves Generales II del puesto para un documento A4. */
export type MetaImpresionA4Puesto = {
  plantillaTipo: string
  formatoKey: string
  nombreKey: string
  indiceKey: string
  label: string
}

export type PuestoDoc = Record<string, unknown>

export function clonePlantilla(p: DocumentoPlantilla): DocumentoPlantilla {
  return JSON.parse(JSON.stringify(p)) as DocumentoPlantilla
}

export function esqueletoPorTipo(tipo: string, plantillaId?: string): DocumentoPlantilla | null {
  if (plantillaId) {
    const byId = documentosPlantillas.find((p) => p.id === plantillaId)
    if (byId) return clonePlantilla(byId)
  }
  const base = documentosPlantillas.find((p) => p.tipo === tipo)
  return base ? clonePlantilla(base) : null
}

function es404(e: unknown): boolean {
  return (e as { response?: { status?: number } })?.response?.status === 404
}

export async function cargarPuesto(codigo: string): Promise<PuestoDoc> {
  try {
    const { data } = await api.get(
      `/api/mantenimiento/puestos-trabajo/${encodeURIComponent(codigo)}`
    )
    return (data ?? {}) as PuestoDoc
  } catch (e: unknown) {
    // El puesto sale de la config del PC: si la base no lo tiene, "Registro no
    // encontrado" no dice dónde está el problema.
    if (es404(e)) {
      throw new Error(
        `No existe el puesto ${codigo} en esta base de datos. Reconfigure este equipo.`
      )
    }
    throw e
  }
}

export async function cargarTienda(codigo: string): Promise<Record<string, unknown>> {
  try {
    const { data } = await api.get(`/api/mantenimiento/tiendas/${encodeURIComponent(codigo)}`)
    return (data ?? {}) as Record<string, unknown>
  } catch (e: unknown) {
    if (es404(e)) {
      throw new Error(
        `No existe la tienda ${codigo} en esta base de datos. Reconfigure este equipo.`
      )
    }
    throw e
  }
}

export async function cargarPlantillasEmpresa(empresa: string): Promise<
  {
    id: number
    tipo: string
    nombre: string
    version: number
    activa: boolean
    definicion: DocumentoPlantilla
  }[]
> {
  const { data } = await api.get('/api/mantenimiento/documento-plantillas', {
    params: { empresa: empresa.trim().toUpperCase() },
  })
  return ((data?.items ?? []) as Record<string, unknown>[]).map((raw) => ({
    id: Number(raw.id),
    tipo: String(raw.tipo ?? ''),
    nombre: String(raw.nombre ?? ''),
    version: Number(raw.version ?? 0),
    activa: Boolean(raw.activa),
    definicion:
      raw.definicion && typeof raw.definicion === 'object'
        ? clonePlantilla(raw.definicion as DocumentoPlantilla)
        : esqueletoPorTipo(String(raw.tipo ?? 'albaran'))!,
  }))
}

export function literalesDesdePuesto(puesto: PuestoDoc): string[] {
  const out: string[] = []
  for (let i = 1; i <= 9; i++) {
    out.push(String(puesto[`literal${i}`] ?? '').trim())
  }
  return out
}

/** Añade bloques únicos nuevos (logo, comprobante tarjeta…) sin tocar el diseño existente. */
function complementarPlantillaTicket(
  guardada: DocumentoPlantilla,
  skeleton: DocumentoPlantilla
): DocumentoPlantilla {
  if (guardada.tipo !== 'ticket') return guardada
  const presentes = new Set(guardada.blocks.map((b) => b.type))
  const faltantes = skeleton.blocks.filter((b) => {
    const meta = CATALOGO_BLOQUES_TICKET.find((c) => c.type === b.type)
    return meta?.unico && !presentes.has(b.type)
  })
  if (!faltantes.length) return guardada
  const maxY = guardada.blocks.reduce((m, b) => Math.max(m, b.y + b.h), 0)
  let y = maxY + 2
  const blocks = [...guardada.blocks]
  for (const b of faltantes) {
    blocks.push({ ...(JSON.parse(JSON.stringify(b)) as typeof b), y })
    y += b.h + 2
  }
  return { ...guardada, blocks }
}

function plantillaTienePieFito(blocks: DocumentoPlantilla['blocks']): boolean {
  return blocks.some(
    (b) =>
      b.id === 'fito-pie' ||
      (b.bind ?? []).some((p) => p === 'documento.anotacionPasaporteFitosanitario')
  )
}

/** Añade el pie fitosanitario si la plantilla de albarán guardada no lo trae. */
function complementarPlantillaAlbaran(
  guardada: DocumentoPlantilla,
  skeleton: DocumentoPlantilla
): DocumentoPlantilla {
  if (guardada.tipo !== 'albaran') return guardada
  if (plantillaTienePieFito(guardada.blocks)) return guardada
  const bloqueSkeleton = skeleton.blocks.find((b) => b.id === 'fito-pie')
  if (!bloqueSkeleton) return guardada

  const bloque = JSON.parse(JSON.stringify(bloqueSkeleton)) as (typeof guardada.blocks)[number]
  const pie = guardada.blocks.find((b) => b.type === 'pie')
  bloque.h = Math.max(bloque.h, 8)
  if (pie) {
    bloque.y = Math.max(0, pie.y - bloque.h - 2)
    bloque.x = pie.x
    bloque.w = pie.w
  } else {
    const maxY = guardada.blocks.reduce((m, b) => Math.max(m, b.y + b.h), 0)
    bloque.y = maxY + 2
  }
  return { ...guardada, blocks: [...guardada.blocks, bloque] }
}

/** El pedido imprime la zona como primera columna, aunque la plantilla guardada no la tenga. */
function asegurarZonaPrimeraColumna(plantilla: DocumentoPlantilla): DocumentoPlantilla {
  let cambio = false
  const blocks = plantilla.blocks.map((b) => {
    if (b.type !== 'tabla-lineas' || !b.columns?.length) return b
    if (b.columns[0]?.key === 'zona') return b
    cambio = true
    const cols = b.columns.map((c) => ({ ...c }))
    const idx = cols.findIndex((c) => c.key === 'zona')
    const zona =
      idx >= 0 ? cols.splice(idx, 1)[0]! : { key: 'zona', label: 'Zona', width: 8 }
    if (idx < 0) {
      const desc = cols.find((c) => c.key === 'descripcion')
      if (desc && desc.width >= 16) desc.width -= 8
    }
    return { ...b, columns: [zona, ...cols] }
  })
  return cambio ? { ...plantilla, blocks } : plantilla
}

/**
 * El albarán imprime la dirección de entrega en un recuadro propio, junto a las
 * observaciones. Solo se añade a las plantillas guardadas con el diseño estándar
 * (observaciones a ancho completo); un diseño personalizado se respeta tal cual.
 */
function asegurarBloqueEntrega(plantilla: DocumentoPlantilla): DocumentoPlantilla {
  if (plantilla.tipo !== 'albaran') return plantilla
  if (plantilla.blocks.some((b) => (b.bind ?? []).includes('documento.direccionEntrega'))) {
    return plantilla
  }
  const obs = plantilla.blocks.find(
    (b) => b.type === 'campo' && (b.bind ?? []).includes('documento.observaciones')
  )
  if (!obs || obs.w < 150) return plantilla
  const hueco = 2
  const anchoEntrega = Math.floor((obs.w - hueco) / 2)
  const anchoObs = obs.w - hueco - anchoEntrega
  const blocks = plantilla.blocks.map((b) => (b === obs ? { ...b, w: anchoObs } : b))
  blocks.push({
    id: 'entrega',
    type: 'campo',
    x: obs.x + anchoObs + hueco,
    y: obs.y,
    w: anchoEntrega,
    h: Math.max(obs.h, 18),
    label: 'ENTREGAR EN',
    bind: ['documento.direccionEntrega'],
    props: { entregaDestacada: true, fontSizeMm: 3.2 },
  })
  return { ...plantilla, blocks }
}

/** Columnas de la tabla de líneas que no llevan ningún importe. */
const COLUMNAS_SIN_IMPORTES = new Set(['zona', 'articulo', 'descripcion', 'unidades', 'lote', 'loteVenta', 'loteFito'])

/** Bloques o datos de la plantilla que enseñan dinero, IVA, cobros o vencimientos. */
function bindEconomico(path: string): boolean {
  return /^(totales\.|vencimientos|verifactu|fidelizacion|clubSaldo|documento\.(formaPago|pagos))/.test(path)
}

/**
 * Albarán «sin valorar» (transportista): solo artículos y unidades.
 * Trabaja sobre una copia de la plantilla; la guardada en BD no cambia.
 */
export function plantillaSinValorar(plantilla: DocumentoPlantilla): DocumentoPlantilla {
  const blocks = plantilla.blocks
    .filter((b) => {
      if (['totales-iva', 'vencimientos', 'qr-verifactu', 'datos-bancarios'].includes(b.type)) return false
      return !(b.bind ?? []).some((p) => bindEconomico(p))
    })
    .map((b) => {
      let bloque = b
      if (b.type === 'tabla-lineas' && b.columns?.length) {
        const total = b.columns.reduce((s, c) => s + (Number(c.width) || 0), 0)
        const conservadas = b.columns.filter((c) => COLUMNAS_SIN_IMPORTES.has(c.key))
        const suma = conservadas.reduce((s, c) => s + (Number(c.width) || 0), 0)
        if (conservadas.length && suma > 0) {
          const factor = total / suma
          bloque = {
            ...b,
            columns: conservadas.map((c) => ({
              ...c,
              width: Math.round((Number(c.width) || 0) * factor * 10) / 10,
            })),
          }
        }
      }
      if ((b.type === 'campo' || b.type === 'titulo-documento') && /^albar/i.test(String(b.label ?? ''))) {
        bloque = { ...bloque, label: `${String(b.label).trim()} SIN VALORAR` }
      }
      return bloque
    })
  return { ...plantilla, blocks }
}

/**
 * Plantilla a imprimir a partir de la guardada en BD.
 * Tickets: puede completar bloques nuevos del esqueleto.
 * A4 (albarán, factura…): no sustituir por el esqueleto del código al imprimir;
 * eso ignoraba la plantilla elegida en el puesto si el repo subía de versión.
 */
function plantillaVigente(
  guardada: DocumentoPlantilla,
  tipo: string,
  versionRegistro = 0
): DocumentoPlantilla {
  const skeleton = esqueletoPorTipo(tipo, guardada.id) ?? esqueletoPorTipo(tipo)
  if (!skeleton) return guardada
  if (tipo === 'albaran') {
    return asegurarBloqueEntrega(complementarPlantillaAlbaran(guardada, skeleton))
  }
  if (tipo === 'pedido-cliente') {
    return asegurarZonaPrimeraColumna(guardada)
  }
  if (tipo !== 'ticket') return guardada

  const mismaBase = !guardada.id || guardada.id === skeleton.id
  const vGuardada = Number(guardada.version || 0)
  const vBase = Number(skeleton.version || 0)
  const personalizada = versionRegistro > vGuardada
  if (mismaBase && vGuardada < vBase && !personalizada) {
    return complementarPlantillaTicket(skeleton, skeleton)
  }
  return complementarPlantillaTicket(guardada, skeleton)
}

export function resolverPlantilla(
  lista: {
    tipo: string
    nombre: string
    version?: number
    activa: boolean
    definicion: DocumentoPlantilla
  }[],
  nombrePreferido: string,
  tipoPreferido: string
): DocumentoPlantilla {
  const aplicar = (item: {
    nombre: string
    version?: number
    definicion: DocumentoPlantilla
  }) => {
    return plantillaVigente(item.definicion, tipoPreferido, Number(item.version ?? 0))
  }
  const nombre = nombrePreferido.trim()
  if (nombre) {
    const nombreNorm = nombre.toLowerCase()
    const byName = lista.find(
      (p) =>
        p.tipo === tipoPreferido && p.nombre.trim().toLowerCase() === nombreNorm
    )
    if (byName) return aplicar(byName)
    const byId = lista.find(
      (p) =>
        p.tipo === tipoPreferido &&
        String(p.definicion?.id ?? '')
          .trim()
          .toLowerCase() === nombreNorm
    )
    if (byId) return aplicar(byId)
  }
  const activa = lista.find((p) => p.tipo === tipoPreferido && p.activa)
  if (activa) return aplicar(activa)
  const anyTipo = lista.find((p) => p.tipo === tipoPreferido)
  if (anyTipo) return aplicar(anyTipo)
  const fallback = esqueletoPorTipo(tipoPreferido) || esqueletoPorTipo('albaran')!
  if (tipoPreferido === 'albaran') {
    return complementarPlantillaAlbaran(fallback, fallback)
  }
  return fallback
}

export async function resolverNombreImpresoraDoc(
  puesto: PuestoDoc,
  nombreKey: string | null,
  indiceKey: string | null
): Promise<{ nombre: string; id: number | null }> {
  const id = indiceKey != null ? Number(puesto[indiceKey]) || null : null
  const corto = nombreKey != null ? String(puesto[nombreKey] ?? '').trim() : ''
  const bridge = getDescartesBridge()
  if (bridge) {
    try {
      const listed = await bridge.listPrinters()
      const printers = listed.printers || []
      // Primero el nombre guardado: el id de Electron es la posición en la lista de Windows
      // y cambia cuando se añade o reordena una impresora (un albarán acababa en «Fax»).
      if (corto) {
        const w = corto.toLowerCase()
        const exacta = printers.find(
          (p) => p.name.toLowerCase() === w || String(p.displayName || '').toLowerCase() === w
        )
        if (exacta) return { nombre: exacta.name, id: exacta.id }
        const hit = printers.find((p) => {
          const n = p.name.toLowerCase()
          const d = String(p.displayName || '').toLowerCase()
          return n.startsWith(w) || d.startsWith(w) || n.includes(w)
        })
        if (hit) return { nombre: hit.name, id: hit.id }
      }
      if (id != null && id > 0) {
        const byId = printers.find((p) => p.id === id)
        if (byId) return { nombre: byId.name, id }
      }
    } catch {
      /* ignore */
    }
  }
  return { nombre: corto, id }
}

/** Empresa/tienda → bloque común de preview A4. */
export function extrasEmpresaDesdeTienda(
  tienda: Record<string, unknown>,
  puesto: PuestoDoc
): {
  empresaNombre: string
  empresaNif: string
  empresaDireccion: string
  empresaCp: string
  empresaPoblacion: string
  empresaProvincia: string
  empresaTelefono: string
  empresaEmail: string
  literalesPuesto: string[]
  literalTicket: number
  literalFacturaDiferida: string
  literalFacturaContado: string
  literalPresupuesto: string
  literalVale: string
  literalPedidoCompra: string
  preciosIvaIncluido: boolean
  emblemaUrl: string
  /** Empresas_Ges.PasaporteFitosanitario (tienda). */
  pasaporteFitosanitarioEmpresa: string
  /** Empresas_Ges.RegistroMercantil (tienda). */
  registroMercantil: string
} {
  return {
    empresaNombre: String(tienda.nombre ?? tienda.nombreFiscal ?? ''),
    empresaNif: String(tienda.nif ?? ''),
    empresaDireccion: String(tienda.direccion ?? ''),
    empresaCp: String(tienda.codigoPostal ?? ''),
    empresaPoblacion: String(tienda.poblacion ?? ''),
    empresaProvincia: String(tienda.provincia ?? ''),
    empresaTelefono: String(tienda.telefono1 ?? ''),
    empresaEmail: String(tienda.email ?? ''),
    literalesPuesto: literalesDesdePuesto(puesto),
    literalTicket: Number(tienda.literalTicket ?? 3) || 3,
    literalFacturaDiferida: String(tienda.literalFacturaDiferida ?? ''),
    literalFacturaContado: String(tienda.literalFacturaContado ?? ''),
    literalPresupuesto: String(tienda.literalPresupuesto ?? ''),
    literalVale: String(tienda.literalVale ?? ''),
    literalPedidoCompra: String(tienda.litPiePedidoCompra ?? tienda.literalPedidoCompra ?? ''),
    // Empresas.SW_IVA: precios de línea con IVA incluido.
    preciosIvaIncluido: Boolean(tienda.swIva),
    emblemaUrl: '',
    pasaporteFitosanitarioEmpresa: String(tienda.pasaporteFitosanitario ?? '').trim(),
    registroMercantil: String(tienda.registroMercantil ?? '').trim(),
  }
}

/** Datos de tienda/puesto más el logo de la carpeta `logos`, si existe. */
export async function extrasEmpresaParaDocumento(
  tienda: Record<string, unknown>,
  puesto: PuestoDoc,
  empresaCodigo: string
): Promise<ReturnType<typeof extrasEmpresaDesdeTienda> & { emblemaUrl: string }> {
  const extras = extrasEmpresaDesdeTienda(tienda, puesto)
  return {
    ...extras,
    emblemaUrl: await cargarEmblemaEmpresa(empresaCodigo || String(tienda.codigo ?? '')),
  }
}

/**
 * Prepara preview A4: plantilla del diseñador + impresora Generales II del puesto.
 */
export async function prepararImpresionA4Puesto(opciones: {
  empresa: string
  puestoCodigo: string
  meta: MetaImpresionA4Puesto
  datos: DocumentoPreviewDatos
  titulo: string
}): Promise<PrepImpresionA4> {
  const puestoCodigo = opciones.puestoCodigo.trim()
  if (!puestoCodigo) {
    throw new Error('Configure el puesto de este equipo para imprimir.')
  }
  const empresa = opciones.empresa.trim()
  if (!empresa) {
    throw new Error('Empresa (tienda) obligatoria para imprimir.')
  }

  const [puesto, plantillas] = await Promise.all([
    cargarPuesto(puestoCodigo),
    cargarPlantillasEmpresa(empresa),
  ])

  const formatoNombre = String(puesto[opciones.meta.formatoKey] ?? '').trim()
  const plantilla = resolverPlantilla(
    plantillas,
    formatoNombre,
    opciones.meta.plantillaTipo
  )
  const imp = await resolverNombreImpresoraDoc(
    puesto,
    opciones.meta.nombreKey,
    opciones.meta.indiceKey
  )

  return {
    plantilla,
    datos: opciones.datos,
    impresoraNombre: imp.nombre,
    impresoraId: imp.id,
    titulo: opciones.titulo,
  }
}

/** Imprime HTML A4 vía bridge Electron o diálogo del navegador (sin marcar documento). */
export async function imprimirA4Html(
  prep: Pick<PrepImpresionA4, 'impresoraNombre' | 'impresoraId'>,
  html: string
): Promise<string> {
  if (!html.trim()) {
    throw new Error('No se pudo generar el documento A4')
  }
  const bridge = getDescartesBridge()
  if (bridge?.printHtml) {
    const res = await bridge.printHtml({
      html,
      impresora: prep.impresoraNombre || undefined,
      impresoraId: prep.impresoraId ?? undefined,
      silent: Boolean(prep.impresoraNombre || prep.impresoraId),
    })
    if (!res.ok) {
      throw new Error(res.message || 'Error al imprimir A4')
    }
    return res.message || `Enviado a ${res.impresora || prep.impresoraNombre}`
  }

  await imprimirHtmlEnMarcoOculto(html)
  return prep.impresoraNombre
    ? `Diálogo de impresión abierto (preferida: ${prep.impresoraNombre})`
    : 'Diálogo de impresión abierto'
}

/**
 * Imprime en el propio navegador sin abrir ventanas: el HTML se carga en un
 * marco oculto de la página y se manda a su diálogo de impresión.
 */
function imprimirHtmlEnMarcoOculto(html: string): Promise<void> {
  return new Promise((resolve, reject) => {
    const marco = document.createElement('iframe')
    marco.setAttribute('aria-hidden', 'true')
    marco.style.cssText =
      'position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden;'
    document.body.appendChild(marco)
    const limpiar = () => {
      setTimeout(() => marco.remove(), 1000)
    }
    let escrito = false
    marco.onload = () => {
      // La carga inicial de about:blank no cuenta: esperamos al HTML escrito.
      if (!escrito) return
      marco.onload = null
      try {
        const win = marco.contentWindow
        if (!win) throw new Error('No se pudo preparar la impresión')
        win.focus()
        win.print()
        resolve()
      } catch (e) {
        reject(e)
      } finally {
        limpiar()
      }
    }
    const doc = marco.contentDocument
    if (!doc) {
      limpiar()
      reject(new Error('No se pudo preparar la impresión'))
      return
    }
    escrito = true
    doc.open()
    doc.write(html)
    doc.close()
  })
}
