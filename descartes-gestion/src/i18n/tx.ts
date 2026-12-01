import { i18n, type IdiomaUi } from './index'
import { glosario } from './glosario'
import { glosarioVentas } from './glosario-ventas'
import { glosarioUi } from './glosario-ui'

function idioma(): IdiomaUi {
  return i18n.global.locale.value as IdiomaUi
}

/** Traduce un texto que en el código está escrito en castellano. Si no hay entrada, se deja igual. */
export function tx(texto: string | null | undefined): string {
  const s = texto == null ? '' : String(texto)
  if (!s) return s
  const loc = idioma()
  if (loc === 'es') return s
  return glosario[s]?.[loc] ?? glosarioVentas[s]?.[loc] ?? glosarioUi[s]?.[loc] ?? s
}

export function txMostrandoDe(datos: number, total: number): string {
  const loc = idioma()
  if (loc === 'ca') return `Se'n mostren ${datos} de ${total}. Escriviu al filtre per acotar.`
  if (loc === 'en') return `Showing ${datos} of ${total}. Type in the filter to narrow the list.`
  return `Mostrando ${datos} de ${total}. Escriba en el filtro para acotar.`
}

export function txMostrandoPrimeros(n: number): string {
  const loc = idioma()
  if (loc === 'ca') return `Es mostren els ${n} primers. Escriviu al filtre per acotar.`
  if (loc === 'en') return `Showing the first ${n}. Type in the filter to narrow the list.`
  return `Mostrando los ${n} primeros. Escriba en el filtro para acotar.`
}
