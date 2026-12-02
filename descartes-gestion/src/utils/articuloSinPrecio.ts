import { guardarPrecioTarifaTpv } from '@/api/tpv'
import { extractApiError } from '@/composables/extractApiError'
import { preguntarPrecioArticulo } from '@/composables/preguntaPrecioArticulo'
import type { TpvArticuloPrecio } from '@/types/tpv'

export type PrecioResuelto = {
  precio: number
  /** El precio se aplicó pero no se pudo guardar en la tarifa (el cajero debe saberlo). */
  aviso?: string
}

/** El artículo no tiene precio propio en la tarifa pedida: hay que preguntar al cajero. */
export function necesitaPreguntarPrecio(articulo: TpvArticuloPrecio): boolean {
  const origen = articulo.origenPrecio ?? (articulo.precio > 0 ? 'tarifa' : 'ninguno')
  return !(origen === 'tarifa' && articulo.precio > 0)
}

/**
 * Decide el precio con el que entra un artículo en el ticket.
 *
 * - Tiene precio en la tarifa de la caja o la sala: se usa sin preguntar.
 * - No lo tiene pero sí la tarifa 1: se enseña y se pregunta si aplicar la tarifa 1 o teclear otro
 *   precio, que se guarda en la tarifa de la sala.
 * - No tiene precio en ninguna: se pide, y se pregunta si guardarlo en la tarifa de la sala.
 *
 * Devuelve null si el cajero cancela (el artículo no se añade).
 */
export async function resolverPrecioArticulo(
  articulo: TpvArticuloPrecio,
  tarifa: number
): Promise<PrecioResuelto | null> {
  const n = tarifa >= 1 && tarifa <= 9 ? Math.round(tarifa) : 1
  const origen = articulo.origenPrecio ?? (articulo.precio > 0 ? 'tarifa' : 'ninguno')
  if (origen === 'tarifa' && articulo.precio > 0) return { precio: articulo.precio }

  const respuesta = await preguntarPrecioArticulo({
    codigo: articulo.codigo,
    descripcion: String(articulo.descripcion ?? '').trim(),
    tarifa: n,
    precioTarifa1: origen === 'tarifa1' ? Number(articulo.precioBase ?? articulo.precio) || 0 : 0,
  })
  if (!respuesta) return null
  if (!respuesta.guardar) return { precio: respuesta.precio }

  try {
    await guardarPrecioTarifaTpv(articulo.codigo, n, respuesta.precio)
    return { precio: respuesta.precio }
  } catch (e) {
    return {
      precio: respuesta.precio,
      aviso: extractApiError(e, `No se pudo guardar el precio en la tarifa ${n}`),
    }
  }
}

/** La tarifa pedida y la 1 están a cero: se pregunta si el artículo se añade igual. */
export function confirmarArticuloSinPrecio(
  articulo: { codigo: string; descripcion?: string },
  tarifa: number
): boolean {
  const nombre = String(articulo.descripcion ?? '').trim() || articulo.codigo
  const n = tarifa >= 1 && tarifa <= 9 ? Math.round(tarifa) : 1
  const donde =
    n === 1
      ? 'no tiene precio en la tarifa 1'
      : `no tiene precio en la tarifa ${n} ni en la tarifa 1`
  return window.confirm(
    `${nombre} ${donde}.\n\n¿Continuar con el artículo? Se añadirá a precio 0.`
  )
}
