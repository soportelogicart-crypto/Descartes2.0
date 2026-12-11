import { api } from '@/api/client'

export type InventarioLinea = {
  articulo: string
  descripcion: string
  congelado: number
  contado: number
  diferencia: number
  /** Para la hoja impresa del recuento. */
  familia?: string
  familiaDescripcion?: string
  ean?: string
  unidad?: string
}

export type InventarioEstado = {
  empresa: string
  almacen: number
  almacenes: { codigo: number; descripcion: string }[]
  lineas: InventarioLinea[]
  resumen: { filas: number; sinContar: number; conDiferencia: number }
  mensaje?: string
  articulo?: string
  contado?: number
  insertadas?: number
}

export type InventarioActualizacion = {
  empresa: string
  almacen: number
  albaran: number | null
  lineas: number
  importe: number
  mensaje: string
}

export async function obtenerRecuento(empresa: string, almacen: number): Promise<InventarioEstado> {
  const { data } = await api.get<InventarioEstado>('/api/inventario/recuento', {
    params: { empresa, almacen: almacen > 0 ? almacen : undefined },
  })
  return data
}

/** Vista previa de la actualización: lo que cambiará, sin tocar el stock. */
export type InventarioPreviaLinea = {
  articulo: string
  descripcion: string
  congelado: number
  stockReal: number
  contado: number
  diferencia: number
  precioMedio: number
  importe: number
}

export type InventarioPrevia = {
  empresa: string
  almacen: number
  lineas: InventarioPreviaLinea[]
  resumen: { filas: number; conDiferencia: number; unidades: number; importe: number }
}

export async function obtenerPreviaRecuento(empresa: string, almacen: number): Promise<InventarioPrevia> {
  const { data } = await api.get<InventarioPrevia>('/api/inventario/recuento/previa', {
    params: { empresa, almacen },
  })
  return data
}

/** Hoja de recuento: todos los artículos activos del almacén (no depende del recuento abierto). */
export type InventarioHojaLinea = {
  articulo: string
  descripcion: string
  familia: string
  familiaDescripcion: string
  ean: string
  unidad: string
  stockTeorico: number
}

export type InventarioHoja = {
  empresa: string
  almacen: number
  lineas: InventarioHojaLinea[]
}

export async function obtenerHojaRecuento(empresa: string, almacen: number): Promise<InventarioHoja> {
  const { data } = await api.get<InventarioHoja>('/api/inventario/recuento/hoja', {
    params: { empresa, almacen },
  })
  return data
}

export type FiltroCongelacion = {
  familiaDesde: string
  familiaHasta: string
  subfamiliaDesde: string
  subfamiliaHasta: string
  agrupacionDesde: string
  agrupacionHasta: string
  articuloDesde: string
  articuloHasta: string
  proveedorDesde: string
  proveedorHasta: string
  excluirBajas: boolean
  reservas: 'no' | 'inventariadas'
}

export async function congelarRecuento(
  empresa: string,
  almacen: number,
  reemplazar: boolean,
  filtros: FiltroCongelacion
): Promise<InventarioEstado> {
  const { data } = await api.post<InventarioEstado>('/api/inventario/recuento/congelar', {
    empresa,
    almacen,
    reemplazar,
    ...filtros,
  })
  return data
}

export async function anotarRecuento(
  empresa: string,
  almacen: number,
  articulo: string,
  cantidad: string
): Promise<InventarioEstado> {
  const { data } = await api.post<InventarioEstado>('/api/inventario/recuento/linea', {
    empresa,
    almacen,
    articulo,
    cantidad,
  })
  return data
}

/** Fija la cantidad contada de un artículo (vacía o 0 = sin contar). No cambia el stock. */
export async function corregirRecuento(
  empresa: string,
  almacen: number,
  articulo: string,
  cantidad: string
): Promise<InventarioEstado> {
  const { data } = await api.post<InventarioEstado>('/api/inventario/recuento/corregir', {
    empresa,
    almacen,
    articulo,
    cantidad,
  })
  return data
}

export async function descartarRecuento(empresa: string, almacen: number): Promise<InventarioEstado> {
  const { data } = await api.post<InventarioEstado>('/api/inventario/recuento/descartar', {
    empresa,
    almacen,
  })
  return data
}

export async function actualizarRecuento(
  empresa: string,
  almacen: number
): Promise<InventarioActualizacion> {
  const { data } = await api.post<InventarioActualizacion>('/api/inventario/recuento/actualizar', {
    empresa,
    almacen,
  })
  return data
}

export type InventarioOcrLinea = {
  pagina: number
  articulo: string
  codigoLeido: string
  eanLeido: string
  descripcionLeida: string
  descripcionCatalogo: string
  existe: boolean
  contadoActual: number | null
  cantidad: number | null
  confianza: 'alta' | 'media' | 'baja'
  nota: string
}

export type InventarioOcrResultado = {
  empresa: string
  almacen: number
  modelo: string
  paginas: number
  lineas: InventarioOcrLinea[]
}

export async function interpretarHojaRecuento(
  empresa: string,
  almacen: number,
  paginas: string[]
): Promise<InventarioOcrResultado> {
  const { data } = await api.post<InventarioOcrResultado>(
    '/api/inventario/recuento/interpretar-hoja',
    { empresa, almacen, paginas },
    { timeout: 180000 }
  )
  return data
}

export async function aplicarLoteRecuento(
  empresa: string,
  almacen: number,
  modo: 'fijar' | 'sumar',
  lineas: { articulo: string; cantidad: number }[]
): Promise<InventarioEstado> {
  const { data } = await api.post<InventarioEstado>('/api/inventario/recuento/aplicar-lote', {
    empresa,
    almacen,
    modo,
    lineas,
  })
  return data
}
