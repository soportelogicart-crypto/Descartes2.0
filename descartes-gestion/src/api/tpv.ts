import { api } from '@/api/client'
import { useSkinTiendaStore } from '@/stores/skinTienda'
import type {
  TpvArticuloPrecio,
  TpvArticuloResuelto,
  TpvBotonAsignacion,
  TpvCliente,
  TpvClasificacion,
  TpvContexto,
  TpvNivel,
  TpvTecladoPlantilla,
  TpvTicketEspera,
} from '@/types/tpv'
import type { ArqueoResponse } from '@/types/ventas'
import type { VentaDetalle, VentaResumen } from '@/types/ventas'

export async function pingTpv(): Promise<{ ok: boolean; modulo: string }> {
  const { data } = await api.get<{ ok: boolean; modulo: string }>('/api/tpv/ping')
  return data
}

export async function obtenerContextoTpv(empresa: string, puesto: string): Promise<TpvContexto> {
  const { data } = await api.get<TpvContexto>('/api/tpv/contexto', {
    params: { empresa, puesto },
  })
  // Aspecto de la tienda: la barra superior de las pantallas TPV se tiñe con su skin.
  useSkinTiendaStore().fijar(data.empresa || empresa, data.restSkin)
  return {
    ...data,
    formasPago: Array.isArray(data.formasPago) ? data.formasPago : [],
  }
}

export async function listarTecladosTpv(): Promise<TpvTecladoPlantilla[]> {
  const { data } = await api.get<{ items: TpvTecladoPlantilla[] }>('/api/tpv/teclados')
  return Array.isArray(data.items) ? data.items : []
}

/** Crea un teclado vacío. Sin código, la API usa el primer código libre de 3 cifras. */
export async function crearTecladoTpv(
  datos: { codigo?: string; nombre?: string } = {}
): Promise<TpvTecladoPlantilla> {
  const { data } = await api.post<TpvTecladoPlantilla>('/api/tpv/teclados', datos)
  return data
}

export async function obtenerNivelTeclado(general: string, nivel: string): Promise<TpvNivel> {
  const { data } = await api.get<TpvNivel>(`/api/tpv/teclados/${encodeURIComponent(general)}/niveles/${encodeURIComponent(nivel)}`)
  return data
}

/** Imagen de un botón/artículo leída por la API (para navegadores que no ven el disco del PC de caja). */
export async function obtenerImagenBoton(ruta: string): Promise<{ ok: boolean; dataUrl: string }> {
  const { data } = await api.get<{ ok: boolean; dataUrl: string }>('/api/tpv/imagen-boton', { params: { ruta } })
  return data
}

function rutaNivel(general: string, nivel: string): string {
  return `/api/tpv/teclados/${encodeURIComponent(general)}/niveles/${encodeURIComponent(nivel)}`
}

/** Guarda el botón de una posición fija (0..7 grupos en nivel 000, 0..13 resto). */
export async function guardarBotonTeclado(
  general: string,
  nivel: string,
  posicion: number,
  asignacion: TpvBotonAsignacion
): Promise<string | null> {
  const { data } = await api.put<{ nivelDestino: string | null }>(
    `${rutaNivel(general, nivel)}/posiciones/${posicion}`,
    asignacion
  )
  return data?.nivelDestino ?? null
}

/** Botones que se perderían al borrar un grupo. */
export async function contarSubnivelesTeclado(
  general: string,
  nivel: string,
  posicion: number
): Promise<number> {
  const { data } = await api.get<{ botones: number }>(
    `${rutaNivel(general, nivel)}/posiciones/${posicion}/subniveles`
  )
  return Number(data?.botones) || 0
}

/** Borra el botón; si es un grupo, también los botones de dentro. */
export async function borrarBotonTeclado(
  general: string,
  nivel: string,
  posicion: number
): Promise<void> {
  await api.delete(`${rutaNivel(general, nivel)}/posiciones/${posicion}`)
}

/** Intercambia dos posiciones del nivel (los grupos se llevan su contenido). */
export async function intercambiarBotonesTeclado(
  general: string,
  nivel: string,
  origen: number,
  destino: number
): Promise<void> {
  await api.post(`${rutaNivel(general, nivel)}/intercambio`, { origen, destino })
}

/** Familias o subfamilias para asignar a una tecla (permiso tpv.editar). */
export async function buscarClasificacionTpv(
  tipo: 'familia' | 'subfamilia',
  texto: string,
  limite = 30
): Promise<TpvClasificacion[]> {
  const { data } = await api.get<{ items: TpvClasificacion[] }>('/api/tpv/clasificacion', {
    params: { tipo, q: texto, limite },
  })
  return Array.isArray(data.items) ? data.items : []
}

/** Clientes por código, NIF, nombre o teléfono (permiso tpv.ver). */
export async function buscarClientesTpv(query: string, limite = 30): Promise<TpvCliente[]> {
  const { data } = await api.get<{ items: TpvCliente[] }>('/api/tpv/clientes', {
    params: { q: query, limite },
  })
  return Array.isArray(data.items) ? data.items : []
}

/** Código, Alternativo o EAN (tecleado o pistola) → artículo con precio de tarifa. */
export async function resolverArticuloTpv(
  query: string,
  params: { tarifa?: number } = {}
): Promise<TpvArticuloResuelto> {
  const { data } = await api.get<TpvArticuloResuelto>('/api/tpv/articulos/resolver', {
    params: { q: query, ...params },
  })
  return {
    ...data,
    unidadesPaquete: Number(data.unidadesPaquete) > 0 ? Number(data.unidadesPaquete) : 1,
  }
}

export type TpvFiltroOpcion = {
  codigo: string
  nombre: string
  padre?: string
}

export type TpvArticulosFiltros = {
  proveedores: TpvFiltroOpcion[]
  macrofamilias: TpvFiltroOpcion[]
  familias: TpvFiltroOpcion[]
  subfamilias: TpvFiltroOpcion[]
}

/** Listas ligeras de filtros para el buscador de artículos del TPV. */
export async function obtenerFiltrosArticulosTpv(): Promise<TpvArticulosFiltros> {
  const { data } = await api.get<TpvArticulosFiltros>('/api/tpv/articulos/filtros')
  return {
    proveedores: Array.isArray(data?.proveedores) ? data.proveedores : [],
    macrofamilias: Array.isArray(data?.macrofamilias) ? data.macrofamilias : [],
    familias: Array.isArray(data?.familias) ? data.familias : [],
    subfamilias: Array.isArray(data?.subfamilias) ? data.subfamilias : [],
  }
}

/** Búsqueda de artículos y de su clasificación para configurar teclas rápidas y caja. */
export async function buscarArticulosTpv(
  query: string,
  params: {
    tarifa?: number
    limite?: number
    ambito?: 'todos' | 'articulo' | 'macrofamilia' | 'familia' | 'subfamilia' | 'agrupacion'
    proveedor?: string
    macrofamilia?: string
    familia?: string
    subfamilia?: string
    soloConStock?: boolean
    /** Pide también compras y PVP anteriores de cada artículo. */
    precios?: boolean
    signal?: AbortSignal
  } = {}
): Promise<TpvArticuloPrecio[]> {
  const { soloConStock, precios, signal, ...rest } = params
  const { data } = await api.get<{ items: TpvArticuloPrecio[] }>('/api/tpv/articulos', {
    params: {
      q: query,
      ...rest,
      ...(soloConStock ? { soloConStock: 1 } : {}),
      ...(precios ? { precios: 1 } : {}),
    },
    signal,
  })
  return Array.isArray(data.items) ? data.items : []
}

export async function obtenerPrecioArticuloTpv(
  codigo: string,
  params: { tarifa?: number; empresa?: string } = {}
): Promise<TpvArticuloPrecio> {
  const { data } = await api.get<TpvArticuloPrecio>(
    `/api/tpv/articulos/${encodeURIComponent(codigo)}/precio`,
    { params }
  )
  return data
}

/** Guarda en el artículo el precio de venta de una tarifa (1 a 9). */
export async function guardarPrecioTarifaTpv(
  codigo: string,
  tarifa: number,
  precio: number
): Promise<TpvArticuloPrecio> {
  const { data } = await api.put<TpvArticuloPrecio>(
    `/api/tpv/articulos/${encodeURIComponent(codigo)}/precio-tarifa`,
    { tarifa, precio }
  )
  return data
}

/** Anula un ticket abierto con el permiso propio `tpv.eliminar`. */
export async function anularVentaTpv(empresa: string, tipo: string, albaran: number): Promise<void> {
  await api.delete(
    `/api/tpv/ventas/${encodeURIComponent(empresa)}/${encodeURIComponent(tipo)}/${albaran}`
  )
}

export async function listarVentasTpv(params: Record<string, string | number | undefined>) {
  const { data } = await api.get<{ items: VentaResumen[]; total: number }>('/api/tpv/ventas', {
    params,
  })
  return data
}

export async function obtenerVentaTpv(empresa: string, tipo: string, albaran: number) {
  const { data } = await api.get<VentaDetalle>(
    `/api/tpv/ventas/${encodeURIComponent(empresa)}/${encodeURIComponent(tipo)}/${albaran}`
  )
  return data
}

export async function obtenerTicketsEsperaTpv(
  empresa: string,
  puesto: string
): Promise<TpvTicketEspera[]> {
  const { data } = await api.get<{ items: TpvTicketEspera[] }>('/api/tpv/tickets-en-espera', {
    params: { empresa, puesto },
  })
  return Array.isArray(data.items) ? data.items : []
}

export async function ponerTicketEnEsperaTpv(
  empresa: string,
  tipo: string,
  albaran: number,
  puesto: string
): Promise<VentaDetalle> {
  const { data } = await api.post<VentaDetalle>(
    `/api/tpv/ventas/${encodeURIComponent(empresa)}/${encodeURIComponent(tipo)}/${albaran}/en-espera`,
    { puesto }
  )
  return data
}

export type EmitirValeRegaloTpvPayload = {
  formaPago: string
  importe: number
  /** Entrada de caja tipo vale regalo (legacy R). */
  subtipo: 'R'
  concepto?: string
  fechaCaducidad?: string
  cliente?: string
}

export async function emitirValeRegaloTpv(
  empresa: string,
  puesto: string,
  sesion: number,
  payload: EmitirValeRegaloTpvPayload
): Promise<ArqueoResponse> {
  const { data } = await api.post<ArqueoResponse>(
    `/api/tpv/sesiones/${encodeURIComponent(empresa)}/${encodeURIComponent(puesto)}/${sesion}/vale-regalo`,
    payload
  )
  return data
}

export async function recuperarTicketEsperaTpv(
  empresa: string,
  tipo: string,
  albaran: number,
  puesto: string
): Promise<VentaDetalle> {
  const { data } = await api.post<VentaDetalle>(
    `/api/tpv/ventas/${encodeURIComponent(empresa)}/${encodeURIComponent(tipo)}/${albaran}/recuperar`,
    { puesto }
  )
  return data
}
