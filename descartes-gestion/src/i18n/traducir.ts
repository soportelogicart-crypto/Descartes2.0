import { i18n } from './index'

/**
 * Traduce un texto escrito en castellano en el código.
 * La clave es el propio texto (los puntos se sustituyen por «․» para que vue-i18n no los
 * tome como niveles). Si el texto no está en el diccionario, se devuelve tal cual.
 */
export function traducir(
  texto: string | null | undefined,
  params?: Record<string, string | number | boolean | null | undefined>,
): string {
  if (texto == null) return ''
  const s = String(texto)
  if (!s) return s
  const clave = 'textos.' + s.replace(/\./g, '\u2024')
  const { t, te, locale } = i18n.global
  if (!te(clave)) return s
  if (locale.value === 'es' && !params) return s
  return t(clave, (params ?? {}) as Record<string, string | number>)
}

/** Equivalente a la antigua txMostrandoDe. */
export function mostrandoDe(datos: number, total: number): string {
  return traducir('Mostrando {datos} de {total}. Escriba en el filtro para acotar.', { datos, total })
}

/** Equivalente a la antigua txMostrandoPrimeros. */
export function mostrandoPrimeros(n: number): string {
  return traducir('Mostrando los {n} primeros. Escriba en el filtro para acotar.', { n })
}
