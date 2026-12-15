import { api } from '@/api/client'

export type AlmacenItem = {
  codigo: number
  descripcion: string
}

export type MovimientoStockCabecera = {
  empresa: string
  albaran: number
  suAlbaran: string
  fechaAlbaran: string
  almacenOrigen: number
  almacenOrigenNombre: string
  almacenDestino: number
  almacenDestinoNombre: string
  origenExterno: boolean
  destinoExterno: boolean
  importeAlb: number
  actualizado: boolean
  observaciones: string
  numLineas: number | null
}

export type MovimientoStockLinea = {
  nroLin?: number
  articulo: string
  descripcion: string
  cantidad: number
  precio: number
  importe?: number
  lote?: string
}

export type MovimientoStockDetalle = {
  cabecera: MovimientoStockCabecera
  lineas: MovimientoStockLinea[]
  almacenes: AlmacenItem[]
  mensaje?: string
}

export type StockMinimoItem = {
  articulo: string
  descripcion: string
  familia: string
  stockActual: number
  minimo: number
  optimo: number
  bajoMinimo: boolean
  faltaOptimo: number
  precioCoste: number
}

export type AlertaStockMinimo = {
  articulo: string
  descripcion: string
  almacen: number
  almacenNombre?: string
  minimo: number
  optimo?: number
  stockActual: number
}

export async function listarMovimientosStock(params?: {
  empresa?: string
  almacen?: number
  actualizado?: '' | '0' | '1'
  desde?: string
  hasta?: string
  q?: string
}): Promise<{ items: MovimientoStockCabecera[]; almacenes: AlmacenItem[] }> {
  const { data } = await api.get('/api/stocks/movimientos', { params })
  return data
}

export async function obtenerMovimientoStock(
  empresa: string,
  albaran: number
): Promise<MovimientoStockDetalle> {
  const { data } = await api.get(`/api/stocks/movimientos/${encodeURIComponent(empresa)}/${albaran}`)
  return data
}

export async function crearMovimientoStock(payload: {
  empresa: string
  fechaAlbaran: string
  suAlbaran?: string
  origenExterno: boolean
  almacenOrigen: number
  destinoExterno: boolean
  almacenDestino: number
  observaciones?: string
  lineas: MovimientoStockLinea[]
}): Promise<MovimientoStockDetalle> {
  const { data } = await api.post('/api/stocks/movimientos', payload)
  return data
}

export async function editarMovimientoStock(
  empresa: string,
  albaran: number,
  payload: {
    fechaAlbaran: string
    suAlbaran?: string
    origenExterno: boolean
    almacenOrigen: number
    destinoExterno: boolean
    almacenDestino: number
    observaciones?: string
    lineas: MovimientoStockLinea[]
  }
): Promise<MovimientoStockDetalle> {
  const { data } = await api.put(
    `/api/stocks/movimientos/${encodeURIComponent(empresa)}/${albaran}`,
    payload
  )
  return data
}

export async function eliminarMovimientoStock(
  empresa: string,
  albaran: number
): Promise<{ ok: boolean; mensaje: string }> {
  const { data } = await api.delete(`/api/stocks/movimientos/${encodeURIComponent(empresa)}/${albaran}`)
  return data
}

export async function actualizarMovimientoStock(
  empresa: string,
  albaran: number
): Promise<MovimientoStockDetalle> {
  const { data } = await api.post(
    `/api/stocks/movimientos/${encodeURIComponent(empresa)}/${albaran}/actualizar`
  )
  return data
}

export async function generarRecargaOptimo(payload: {
  empresa: string
  almacenDestino: number
  origenExterno: boolean
  almacenOrigen?: number
  observaciones?: string
}): Promise<MovimientoStockDetalle> {
  const { data } = await api.post('/api/stocks/movimientos/generar-recarga', payload)
  return data
}

export async function listarMinimosStock(params?: {
  almacen?: number
  q?: string
  soloBajoMinimo?: boolean
  soloConfigurados?: boolean
}): Promise<{ almacen: number; almacenes: AlmacenItem[]; items: StockMinimoItem[] }> {
  const { data } = await api.get('/api/stocks/minimos', {
    params: {
      almacen: params?.almacen || undefined,
      q: params?.q || undefined,
      soloBajoMinimo: params?.soloBajoMinimo ? 1 : undefined,
      soloConfigurados: params?.soloConfigurados ? 1 : undefined,
    },
  })
  return data
}

export async function guardarMinimoStock(payload: {
  almacen: number
  articulo: string
  minimo: number
  optimo: number
}): Promise<{ ok: boolean; almacen: number; articulo: string; minimo: number; optimo: number }> {
  const { data } = await api.put('/api/stocks/minimos', payload)
  return data
}

export async function obtenerAlertasMinimos(
  almacen?: number
): Promise<{ total: number; items: AlertaStockMinimo[] }> {
  const { data } = await api.get('/api/stocks/alertas-minimos', {
    params: { almacen: almacen || undefined },
  })
  return data
}
