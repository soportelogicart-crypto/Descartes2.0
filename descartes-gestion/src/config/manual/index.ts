import type { IdiomaUi } from '@/i18n'
import type { CapituloManual, GuiaManual } from './types'
import { capituloPrimerosPasos as esPrimerosPasos } from './primeros-pasos'
import { capituloMantenimiento as esMantenimiento } from './mantenimiento'
import { capituloVentasTpv as esVentasTpv } from './ventas-tpv'
import { capituloRestaurante as esRestaurante } from './restaurante'
import { capituloComprasInventario as esComprasInventario } from './compras-inventario'
import { capituloFacturacion as esFacturacion } from './facturacion'
import { capituloListadosAnalitica as esListadosAnalitica } from './listados-analitica'
import { capituloConfiguracionUtilidades as esConfiguracionUtilidades } from './configuracion-utilidades'

import { capituloPrimerosPasos as caPrimerosPasos } from './ca/primeros-pasos'
import { capituloMantenimiento as caMantenimiento } from './ca/mantenimiento'
import { capituloVentasTpv as caVentasTpv } from './ca/ventas-tpv'
import { capituloRestaurante as caRestaurante } from './ca/restaurante'
import { capituloComprasInventario as caComprasInventario } from './ca/compras-inventario'
import { capituloFacturacion as caFacturacion } from './ca/facturacion'
import { capituloListadosAnalitica as caListadosAnalitica } from './ca/listados-analitica'
import { capituloConfiguracionUtilidades as caConfiguracionUtilidades } from './ca/configuracion-utilidades'

import { capituloPrimerosPasos as enPrimerosPasos } from './en/primeros-pasos'
import { capituloMantenimiento as enMantenimiento } from './en/mantenimiento'
import { capituloVentasTpv as enVentasTpv } from './en/ventas-tpv'
import { capituloRestaurante as enRestaurante } from './en/restaurante'
import { capituloComprasInventario as enComprasInventario } from './en/compras-inventario'
import { capituloFacturacion as enFacturacion } from './en/facturacion'
import { capituloListadosAnalitica as enListadosAnalitica } from './en/listados-analitica'
import { capituloConfiguracionUtilidades as enConfiguracionUtilidades } from './en/configuracion-utilidades'

export type { CapituloManual, GuiaManual, PasoManual, EjemploManual, CapturaManual } from './types'

const capitulosPorIdioma: Record<IdiomaUi, CapituloManual[]> = {
  es: [
    esPrimerosPasos,
    esMantenimiento,
    esVentasTpv,
    esRestaurante,
    esComprasInventario,
    esFacturacion,
    esListadosAnalitica,
    esConfiguracionUtilidades,
  ],
  ca: [
    caPrimerosPasos,
    caMantenimiento,
    caVentasTpv,
    caRestaurante,
    caComprasInventario,
    caFacturacion,
    caListadosAnalitica,
    caConfiguracionUtilidades,
  ],
  en: [
    enPrimerosPasos,
    enMantenimiento,
    enVentasTpv,
    enRestaurante,
    enComprasInventario,
    enFacturacion,
    enListadosAnalitica,
    enConfiguracionUtilidades,
  ],
}

export function normalizarIdiomaManual(idioma?: string): IdiomaUi {
  if (idioma === 'ca' || idioma === 'en' || idioma === 'es') return idioma
  return 'es'
}

export function obtenerCapitulosManual(idioma?: string): CapituloManual[] {
  return capitulosPorIdioma[normalizarIdiomaManual(idioma)]
}

export interface GuiaConCapitulo {
  capitulo: CapituloManual
  guia: GuiaManual
}

export function obtenerTodasLasGuias(idioma?: string): GuiaConCapitulo[] {
  return obtenerCapitulosManual(idioma).flatMap((capitulo) =>
    capitulo.guias.map((guia) => ({ capitulo, guia }))
  )
}

export const capitulosManual: CapituloManual[] = capitulosPorIdioma.es
export const todasLasGuias: GuiaConCapitulo[] = obtenerTodasLasGuias('es')

export function normalizarTextoBusqueda(texto: string): string {
  return texto
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .trim()
}

export function buscarGuiasManual(consulta: string, idioma?: string): GuiaConCapitulo[] {
  const todas = obtenerTodasLasGuias(idioma)
  const limpia = normalizarTextoBusqueda(consulta)
  if (!limpia) return todas
  const palabras = limpia.split(/\s+/).filter(Boolean)

  return todas.filter(({ capitulo, guia }) => {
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

export function guiaParaRuta(rutaActual: string, idioma?: string): GuiaConCapitulo | null {
  const path = rutaActual.split('?')[0].replace(/\/+$/, '') || '/'
  let mejor: { item: GuiaConCapitulo; largo: number } | null = null

  for (const item of obtenerTodasLasGuias(idioma)) {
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
