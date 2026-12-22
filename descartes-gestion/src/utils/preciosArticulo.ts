/**
 * Precios que acompañan a un artículo en los buscadores (API con precios=1).
 * Los campos de compra y el margen solo llegan si el usuario tiene permiso para ver compras.
 */
export type PreciosArticulo = {
  pvpAnterior: number | null
  pvpFecha: string | null
  /** Deducido de ventas antiguas o de un cambio hecho fuera de la aplicación. */
  pvpAprox: boolean
  compraUltima?: number | null
  compraUltimaFecha?: string | null
  compraAnterior?: number | null
  compraAnteriorFecha?: string | null
  /** % de la última compra respecto a la anterior. */
  compraVariacion?: number | null
  /** (PVP - última compra) / PVP, sin descontar el IVA. */
  margen?: number | null
}

export const SIN_DATO = '—'

export function incluyeCompras(p: PreciosArticulo | undefined): boolean {
  return p !== undefined && 'compraUltima' in p
}

/** Dos decimales, o hasta cuatro si el precio los tiene (compras de céntimos). */
export function formatearPrecio(n: number | null | undefined): string {
  if (n == null) return SIN_DATO
  return n.toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 4 })
}

export function formatearPorcentaje(n: number | null | undefined, conSigno = false): string {
  if (n == null) return SIN_DATO
  const texto = n.toLocaleString('es-ES', { maximumFractionDigits: 1 })
  return `${conSigno && n > 0 ? '+' : ''}${texto} %`
}

/** AAAA-MM-DD a DD/MM/AA. */
export function formatearFechaCorta(f: string | null | undefined): string {
  const m = /^\d{2}(\d{2})-(\d{2})-(\d{2})/.exec(f ?? '')
  return m ? `${m[3]}/${m[2]}/${m[1]}` : ''
}
