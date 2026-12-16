import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { stockListadoPorAgrupar } from '@/config/stock-listado-config'
import { traducir } from '@/i18n/traducir'

export type AppTab = {
  /** fullPath de vue-router (incluye query) */
  id: string
  title: string
  fullPath: string
  /** Título de ruta con el que se abrió; permite recalcular la cabecera al cambiar de idioma. */
  meta?: string
}

const MAX_TABS = 8

function normalizarPathRuta(path: string): string {
  return (path.split('?')[0] || '/').replace(/\/+$/, '') || '/'
}

function esRutaListadoStock(path: string): boolean {
  const p = normalizarPathRuta(path)
  return p === '/listados/stock' || /^\/listados\/stock\/[^/]+$/.test(p)
}

/**
 * Listado y ficha de venta (/ventas, /ventas/nuevo, /ventas/{emp}/{tipo}/{n})
 * comparten pestaña, igual que albaranes de compra.
 * Pedidos de cliente: alta y ficha juntas (el listado sigue aparte).
 * Compras: listado y ficha de albarán / pedido / factura comparten pestaña.
 */
function tabIdFromPath(fullPath: string): string {
  const path = normalizarPathRuta(fullPath)
  if (/^\/ventas\/pedidos\/[^/]+\/\d+$/.test(path)) {
    return '/ventas/pedidos/ficha'
  }
  if (path === '/ventas/pedidos/nuevo') {
    return '/ventas/pedidos/ficha'
  }
  if (path === '/ventas' || path === '/ventas/nuevo') {
    return '/ventas'
  }
  // Ficha venta: /ventas/{empresa}/{tipo}/{albaran} — excluye /ventas/pedidos/...
  if (/^\/ventas\/(?!pedidos(?:\/|$))[^/]+\/[^/]+\/\d+$/.test(path)) {
    return '/ventas'
  }
  if (path === '/compras/pendientes-stock' || path.startsWith('/compras/pendientes-stock/')) {
    return '/compras/pendientes-stock'
  }
  if (path === '/compras/albaranes' || path.startsWith('/compras/albaranes/')) {
    return '/compras/albaranes'
  }
  if (path === '/compras/pedidos' || path.startsWith('/compras/pedidos/')) {
    return '/compras/pedidos'
  }
  if (path === '/compras/facturas' || /^\/compras\/facturas\/\d+$/.test(path)) {
    return '/compras/facturas'
  }
  if (/^\/mantenimiento\/articulos$/.test(path)) {
    return '/mantenimiento/articulos'
  }
  // Una sola pestaña de clientes: «Abrir ficha» desde la venta añade ?ficha= y luego lo quita.
  if (/^\/mantenimiento\/clientes$/.test(path)) {
    return '/mantenimiento/clientes'
  }
  // Una sola pestaña para el mapa de mesas y una sola pestaña para las cuentas de mesa.
  if (path === '/restaurante') {
    return '/restaurante'
  }
  if (/^\/restaurante\/mesa\/[^/]+$/.test(path)) {
    return '/restaurante/mesa'
  }
  if (path === '/stocks/movimientos' || path.startsWith('/stocks/movimientos/')) {
    return '/stocks/movimientos'
  }
  /** Hub y variantes comparten pestaña; la ruta concreta va en fullPath. */
  if (esRutaListadoStock(path)) {
    return '/listados/stock'
  }
  // Cualquier otra ruta se identifica por su path sin query para no duplicar pestañas al reabrir desde el menú.
  return path
}

/** Cabecera de pestaña. Todo texto fijo pasa por `traducir()` para salir en el idioma de la sesión. */
function tituloDesdeRuta(fullPathOrPath: string, metaTitulo?: string): string {
  const pathOnly = (fullPathOrPath.split('?')[0] || '/').replace(/\/+$/, '') || '/'
  const partes = pathOnly.split('/').filter(Boolean)
  // Ficha compra: preferir nº de documento frente al meta genérico.
  if (partes[0] === 'compras' && partes[1] === 'pendientes-stock') {
    if (partes.length >= 4 && /^\d+$/.test(partes[3])) {
      return `${traducir('Pend. stock')} ${partes[2]}-${partes[3]}`
    }
    return traducir('Pendientes de stock')
  }
  if (partes[0] === 'compras' && partes[1] === 'albaranes') {
    if (partes[2] === 'nuevo') return traducir('Nuevo alb. compra')
    if (partes.length >= 4 && /^\d+$/.test(partes[3])) {
      return `${traducir('Alb. compra')} ${partes[2]}-${partes[3]}`
    }
  }
  if (partes[0] === 'compras' && partes[1] === 'pedidos') {
    if (partes[2] === 'nuevo') return traducir('Nuevo ped. proveedor')
    if (partes.length >= 4 && /^\d+$/.test(partes[3])) {
      return `${traducir('Ped. proveedor')} ${partes[2]}-${partes[3]}`
    }
  }
  if (partes[0] === 'compras' && partes[1] === 'facturas') {
    if (partes.length >= 3 && /^\d+$/.test(partes[2])) {
      return `${traducir('Fact. proveedor')} ${partes[2]}`
    }
  }
  if (partes[0] === 'listados' && partes[1] === 'stock') {
    if (partes[2]) {
      const d = stockListadoPorAgrupar(partes[2])
      if (d) return traducir(d.titulo)
    }
    return traducir('Listado de stock')
  }
  if (partes[0] === 'mantenimiento' && partes[1] === 'articulos') {
    const q = fullPathOrPath.includes('?')
      ? new URLSearchParams(fullPathOrPath.split('?')[1] ?? '')
      : null
    const codigo = q?.get('codigo')?.trim()
    if (codigo) return `${traducir('Artículo')} ${codigo}`
    if (q?.get('nuevo') === '1') return traducir('Nuevo artículo')
    return traducir(metaTitulo?.trim() || 'Artículos')
  }
  if (metaTitulo && metaTitulo.trim()) return traducir(metaTitulo.trim())
  if (pathOnly === '/' || pathOnly === '') return traducir('Inicio')
  if (partes[0] === 'compras') {
    if (partes[1] === 'albaranes') return traducir('Albaranes de compra')
    if (partes[1] === 'pendientes-stock') return traducir('Pendientes de stock')
    if (partes[1] === 'pedidos') return traducir('Pedidos a proveedor')
    if (partes[1] === 'facturas') return traducir('Facturas de proveedor')
    return traducir('Compras')
  }
  if (partes[0] === 'listados' && partes[1] === 'abc-ventas') {
    if (partes.length >= 3 && partes[2]) {
      const dim = decodeURIComponent(partes[2])
      return `${traducir('ABC')} ${dim}`
    }
    return traducir('ABC de ventas')
  }
  if (partes[0] === 'ventas') {
    if (partes.length === 1) return traducir('Ventas')
    if (partes[1] === 'nuevo') return traducir('Nueva venta')
    if (partes[1] === 'pedidos') {
      if (partes[2] === 'nuevo') return traducir('Nuevo pedido')
      if (partes.length >= 4 && /^\d+$/.test(partes[3])) return `${traducir('Pedido')} ${partes[3]}`
      return traducir('Pedidos')
    }
    if (partes[1] === 'arqueo' && partes[2] === 'desglose') return traducir('Desglose arqueo')
    if (partes[1] === 'arqueo') return traducir('Arqueo')
    if (partes.length >= 4 && /^\d+$/.test(partes[3])) return `${traducir('Venta')} ${partes[2]}-${partes[3]}`
    return traducir('Ventas')
  }
  if (partes[0] === 'facturacion') {
    if (partes[1] === 'manual') return traducir('Facturas Manual')
    if (partes[1] === 'contabilidad') return traducir('Traspaso contable')
    if (partes[1] === 'generacion') return traducir('Generación facturas')
    if (partes[1] === 'impresion') return traducir('Impresión facturas')
    if (partes[1] === 'diario') return traducir('Diario facturación')
    if (partes[1] === 'albaranes-pendientes') return traducir('Alb. pendientes')
    if (partes[1] === 'retroceso') return traducir('Retroceso facturas')
    return traducir('Facturación')
  }
  if (partes[0] === 'mantenimiento') {
    return traducir(metaTitulo || partes[1] || 'Mantenimiento')
  }
  return traducir(metaTitulo || partes[partes.length - 1] || 'Pestaña')
}

export const useTabsStore = defineStore('tabs', () => {
  const tabs = ref<AppTab[]>([])
  const activeId = ref<string | null>(null)

  const activas = computed(() => tabs.value)
  const activa = computed(() => tabs.value.find((t) => t.id === activeId.value) ?? null)

  function openOrActivate(fullPath: string, metaTitulo?: string) {
    const id = tabIdFromPath(fullPath)
    const existing = tabs.value.find((t) => t.id === id)
    if (existing) {
      existing.fullPath = fullPath || '/'
      existing.meta = metaTitulo
      existing.title = tituloDesdeRuta(fullPath, metaTitulo)
      activeId.value = existing.id
      return
    }

    if (tabs.value.length >= MAX_TABS) {
      // Cierra la pestaña más antigua que no sea la activa.
      const idx = tabs.value.findIndex((t) => t.id !== activeId.value)
      if (idx >= 0) tabs.value.splice(idx, 1)
      else tabs.value.shift()
    }

    tabs.value.push({
      id,
      fullPath: fullPath || '/',
      title: tituloDesdeRuta(fullPath, metaTitulo),
      meta: metaTitulo,
    })
    activeId.value = id
  }

  /** Recalcula todas las cabeceras abiertas (al cambiar de idioma). */
  function retitular() {
    for (const t of tabs.value) {
      t.title = tituloDesdeRuta(t.fullPath, t.meta)
    }
  }

  /** @returns fullPath a navegar tras cerrar, o null */
  function close(id: string): string | null {
    const i = tabs.value.findIndex((t) => t.id === id)
    if (i < 0) return null
    const wasActive = activeId.value === id
    tabs.value.splice(i, 1)
    if (!wasActive) return null
    if (tabs.value.length === 0) {
      activeId.value = null
      return '/'
    }
    const next = tabs.value[Math.min(i, tabs.value.length - 1)]
    activeId.value = next.id
    return next.fullPath
  }

  function closeOthers(id: string) {
    tabs.value = tabs.value.filter((t) => t.id === id)
    activeId.value = id
  }

  function clear() {
    tabs.value = []
    activeId.value = null
  }

  return {
    tabs,
    activeId,
    activas,
    activa,
    openOrActivate,
    retitular,
    close,
    closeOthers,
    clear,
    MAX_TABS,
  }
})
