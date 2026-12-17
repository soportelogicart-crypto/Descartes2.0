import type { CapituloManual, GuiaManual } from './types'
import { capituloPrimerosPasos } from './primeros-pasos'
import { capituloMantenimiento } from './mantenimiento'
import { capituloVentasTpv } from './ventas-tpv'
import { capituloRestaurante } from './restaurante'
import { capituloComprasInventario } from './compras-inventario'
import { capituloFacturacion } from './facturacion'
import { capituloListadosAnalitica } from './listados-analitica'
import { capituloConfiguracionUtilidades } from './configuracion-utilidades'

export type { CapituloManual, GuiaManual, PasoManual, EjemploManual, CapturaManual } from './types'

export const capitulosManual: CapituloManual[] = [
  capituloPrimerosPasos,
  capituloMantenimiento,
  capituloVentasTpv,
  capituloRestaurante,
  capituloComprasInventario,
  capituloFacturacion,
  capituloListadosAnalitica,
  capituloConfiguracionUtilidades,
]

export interface GuiaConCapitulo {
  capitulo: CapituloManual
  guia: GuiaManual
}

export const todasLasGuias: GuiaConCapitulo[] = capitulosManual.flatMap((capitulo) =>
  capitulo.guias.map((guia) => ({ capitulo, guia }))
)

export function normalizarTextoBusqueda(texto: string): string {
  return texto
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .trim()
}

export function buscarGuiasManual(consulta: string): GuiaConCapitulo[] {
  const limpia = normalizarTextoBusqueda(consulta)
  if (!limpia) return todasLasGuias
  const palabras = limpia.split(/\s+/).filter(Boolean)

  return todasLasGuias.filter(({ capitulo, guia }) => {
    const bloque = normalizarTextoBusqueda(
      [
        capitulo.titulo,
        guia.titulo,
        guia.resumen,
        ...guia.etiquetas,
        ...guia.pasos.map((p) => `${p.titulo} ${p.detalle}`),
        ...(guia.ejemplos ?? []).map((e) => `${e.titulo} ${e.escenario} ${e.resultado}`),
        ...(guia.consejos ?? []),
      ].join(' ')
    )
    return palabras.every((p) => bloque.includes(p))
  })
}

export function guiaParaRuta(rutaActual: string): GuiaConCapitulo | null {
  const path = rutaActual.split('?')[0].replace(/\/+$/, '') || '/'
  let mejor: { item: GuiaConCapitulo; largo: number } | null = null

  for (const item of todasLasGuias) {
    for (const prefijo of item.guia.rutas) {
      const p = prefijo.replace(/\/+$/, '') || '/'
      const coincide = p === '/' ? path === '/' : path === p || path.startsWith(`${p}/`)
      if (coincide && (!mejor || p.length > mejor.largo)) {
        mejor = { item, largo: p.length }
      }
    }
  }
  return mejor?.item ?? null
}
