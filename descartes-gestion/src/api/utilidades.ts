import { api } from '@/api/client'

export type CatalogoExcelError = { fila: number | null; codigo: string; mensaje: string }

export type CatalogoExcelHoja = {
  entidad: string
  hoja: string
  /** false si el libro no trae esa hoja (no se toca nada de esa tabla). */
  presente: boolean
  filas: number
  creados: number
  actualizados: number
  errores: number
  detalle: CatalogoExcelError[]
}

export type CatalogoExcelResultado = {
  simulado: boolean
  aplicado: boolean
  errores: number
  hojas: CatalogoExcelHoja[]
}

export type TecladoExcelHoja = CatalogoExcelHoja & { borrados: number }

export type TecladoExcelResultado = {
  simulado: boolean
  aplicado: boolean
  errores: number
  hojas: TecladoExcelHoja[]
}

/** Descarga el libro con macrofamilias, familias, subfamilias y todos los artículos. */
export async function descargarCatalogoExcel(): Promise<Blob> {
  return descargarLibro('/api/utilidades/catalogo-excel')
}

/** Descarga el diseño del teclado táctil. Sin `general` salen todos los teclados. */
export async function descargarTecladoExcel(general?: string): Promise<Blob> {
  return descargarLibro('/api/utilidades/teclado-excel', general ? { general } : undefined)
}

/** Sube el libro del teclado. Con `simular` solo comprueba y devuelve el informe sin guardar nada. */
export async function importarTecladoExcel(archivo: File, simular: boolean): Promise<TecladoExcelResultado> {
  const cuerpo = new FormData()
  cuerpo.append('archivo', archivo)
  cuerpo.append('simular', simular ? '1' : '0')
  const { data } = await api.post<TecladoExcelResultado>('/api/utilidades/teclado-excel/importar', cuerpo, {
    headers: { 'Content-Type': 'multipart/form-data' },
    timeout: 5 * 60 * 1000,
  })
  return data
}

async function pedirLibro(url: string, params?: Record<string, string>) {
  try {
    return await api.get<Blob>(url, { responseType: 'blob', params })
  } catch (e) {
    // Con responseType blob el cuerpo del error también llega como Blob: se vuelve a leer como JSON.
    const err = e as { response?: { data?: unknown } }
    const cuerpo = err.response?.data
    if (cuerpo instanceof Blob) {
      try {
        err.response!.data = JSON.parse(await cuerpo.text())
      } catch {
        // se deja el error original
      }
    }
    throw e
  }
}

async function descargarLibro(url: string, params?: Record<string, string>): Promise<Blob> {
  return (await pedirLibro(url, params)).data
}

export type FactusolModo = 'nuevas' | 'todas' | 'lote'

export type FactusolVentasParams = {
  /** nuevas (por defecto en el servidor), todas, o lote para regenerar uno anterior. */
  modo?: FactusolModo
  /** AAAA-MM-DD, opcional. */
  desde?: string
  hasta?: string
  lote?: number
}

export type FactusolResumen = {
  desde: string | null
  hasta: string | null
  total: number
  exportadas: number
  pendientes: number
  importePendiente: number
}

export type FactusolLote = {
  lote: number
  fecha: string
  usuario: string
  /** nuevas, todas o regenerar (regenerado a partir de loteOrigen). */
  modo: string
  desde: string | null
  hasta: string | null
  loteOrigen: number | null
  documentos: number
  lineas: number
  importe: number
}

/** Descarga el Excel de ventas para Factusol. El nombre lo pone el servidor (incluye el número de lote). */
export async function descargarFactusolVentas(params: FactusolVentasParams): Promise<{ blob: Blob; nombre: string }> {
  const q: Record<string, string> = {}
  if (params.modo) q.modo = params.modo
  if (params.desde) q.desde = params.desde
  if (params.hasta) q.hasta = params.hasta
  if (params.lote !== undefined) q.lote = String(params.lote)
  const r = await pedirLibro('/api/utilidades/factusol-ventas', q)
  const cabecera = String(r.headers['content-disposition'] ?? '')
  const nombre = /filename="([^"]+)"/.exec(cabecera)?.[1] ?? 'factusol-ventas.xlsx'
  return { blob: r.data, nombre }
}

export async function resumenFactusolVentas(desde?: string, hasta?: string): Promise<FactusolResumen> {
  const { data } = await api.get<FactusolResumen>('/api/utilidades/factusol-ventas/resumen', {
    params: { ...(desde ? { desde } : {}), ...(hasta ? { hasta } : {}) },
  })
  return data
}

export async function lotesFactusolVentas(): Promise<FactusolLote[]> {
  const { data } = await api.get<{ items: FactusolLote[] }>('/api/utilidades/factusol-ventas/lotes')
  return data.items
}

/** Sube el .xlsx. Con `simular` solo comprueba y devuelve el informe sin guardar nada. */
export async function importarCatalogoExcel(archivo: File, simular: boolean): Promise<CatalogoExcelResultado> {
  const cuerpo = new FormData()
  cuerpo.append('archivo', archivo)
  cuerpo.append('simular', simular ? '1' : '0')
  const { data } = await api.post<CatalogoExcelResultado>('/api/utilidades/catalogo-excel/importar', cuerpo, {
    headers: { 'Content-Type': 'multipart/form-data' },
    timeout: 10 * 60 * 1000,
  })
  return data
}
