import { confirmarTrabajoPuesto, listarColaPuesto } from '@/api/colaImpresion'
import {
  confirmarTrabajoImpresion,
  confirmarTrabajoImpresionLocal,
  listarColaImpresion,
  listarColaImpresionLocal,
} from '@/api/restaurante'
import { getDescartesBridge, type DescartesBridge } from '@/bridge/electron'
import { ANCHO_TICKET } from '@/composables/comprobanteTarjeta'
import { cargarEmblemaEmpresa } from '@/composables/cargarEmblemaEmpresa'
import { modoLocal } from '@/offline/estadoConexion'
import { usePuestoContextoStore } from '@/stores/puestoContexto'

/**
 * Consumidor de las colas de impresión del puesto. Solo actúa dentro de Electron: cada puesto imprime
 * lo que se le envía a sus impresoras.
 *
 * - Tickets que dejan los móviles / la nube asignados a este puesto (`ColaImpresion`).
 * - Comandas y mensajes a cocina del restaurante (`RestColaImpresion`).
 */
const INTERVALO_MS = 3000
const ESPERA_SIN_CONFIG_MS = 5000
const ESPERA_ERROR_MS = 20000

let temporizador: ReturnType<typeof setTimeout> | null = null
let arrancado = false
let ejecutando = false
/** Si el restaurante no está activo (409) o falla, no se vuelve a preguntar hasta esta hora. */
let restauranteRetomarEn = 0

function programar(ms: number): void {
  if (!arrancado) return
  temporizador = setTimeout(() => void ciclo(), ms)
}

type Impresion = Pick<DescartesBridge, 'printTicket'>

/** Imprime un trabajo y devuelve el resultado para confirmarlo. */
async function imprimir(
  bridge: Impresion,
  payload: Parameters<Impresion['printTicket']>[0]
): Promise<{ ok: true } | { ok: false; error: string }> {
  try {
    const res = await bridge.printTicket(payload)
    return res.ok ? { ok: true } : { ok: false, error: res.message || 'Error de impresión' }
  } catch (e: unknown) {
    return { ok: false, error: e instanceof Error ? e.message : 'Error de impresión' }
  }
}

const MARCA_EMBLEMA = '@@EMBLEMA@@'

/**
 * Los tickets de móvil / nube llevan la marca del logo, pero el logo está en el PC del puesto:
 * se carga aquí (carpeta logos de Electron) y, si no existe, se quita la marca.
 */
async function prepararTextoTicket(
  texto: string,
  empresa: string
): Promise<{ texto: string; emblemaDataUrl?: string }> {
  if (!texto.includes(MARCA_EMBLEMA)) return { texto }
  const logo = empresa ? await cargarEmblemaEmpresa(empresa) : ''
  if (logo) return { texto, emblemaDataUrl: logo }
  return { texto: texto.replace(/@@EMBLEMA@@\n?/g, '') }
}

async function atenderTicketsPuesto(bridge: Impresion, empresa: string, codigoPuesto: string): Promise<void> {
  const trabajos = await listarColaPuesto(codigoPuesto)
  for (const trabajo of trabajos) {
    const { texto, emblemaDataUrl } = await prepararTextoTicket(trabajo.texto, empresa)
    const res = await imprimir(bridge, {
      texto,
      emblemaDataUrl,
      impresora: trabajo.impresora,
      cortar: trabajo.cortar,
      abrirCajon: trabajo.abrirCajon,
      ancho: trabajo.ancho || ANCHO_TICKET,
      tipo: trabajo.tipo,
    })
    await confirmarTrabajoPuesto(codigoPuesto, trabajo.id, res)
  }
}

async function atenderRestaurante(bridge: Impresion, empresa: string, codigoPuesto: string): Promise<void> {
  const trabajos = await listarColaImpresion(empresa, codigoPuesto)
  for (const trabajo of trabajos) {
    const res = await imprimir(bridge, {
      texto: trabajo.texto,
      impresora: trabajo.impresora,
      cortar: true,
      ancho: ANCHO_TICKET,
      tipo: trabajo.tipo,
    })
    await confirmarTrabajoImpresion(empresa, trabajo.id, res)
  }
}

/** Comandas hechas sin conexión (cola del equipo): se imprimen aunque no haya servidor. */
async function atenderRestauranteLocal(bridge: Impresion, empresa: string, codigoPuesto: string): Promise<void> {
  const trabajos = await listarColaImpresionLocal(empresa, codigoPuesto)
  for (const trabajo of trabajos) {
    const res = await imprimir(bridge, {
      texto: trabajo.texto,
      impresora: trabajo.impresora,
      cortar: true,
      ancho: ANCHO_TICKET,
      tipo: trabajo.tipo,
    })
    await confirmarTrabajoImpresionLocal(empresa, trabajo.id, res)
  }
}

async function ciclo(): Promise<void> {
  temporizador = null
  if (!arrancado || ejecutando) return
  ejecutando = true
  let espera = INTERVALO_MS
  try {
    const puesto = usePuestoContextoStore()
    const empresa = puesto.empresaCodigo?.trim() ?? ''
    const codigoPuesto = puesto.puestoCodigo?.trim() ?? ''
    const bridge = getDescartesBridge()
    if (!bridge?.printTicket || !codigoPuesto) {
      espera = ESPERA_SIN_CONFIG_MS
      return
    }

    // Sin conexión no hay tickets de móvil que atender, pero las comandas locales siguen su ritmo.
    if (!modoLocal()) {
      try {
        await atenderTicketsPuesto(bridge, empresa, codigoPuesto)
      } catch {
        // Red caída o API no disponible: se reintenta más despacio.
        espera = ESPERA_ERROR_MS
      }
    }

    if (empresa) {
      try {
        await atenderRestauranteLocal(bridge, empresa, codigoPuesto)
      } catch {
        // Sin cola local (navegador o servidor local no listo): no pasa nada.
      }
    }

    if (empresa && Date.now() >= restauranteRetomarEn) {
      try {
        await atenderRestaurante(bridge, empresa, codigoPuesto)
      } catch {
        // Restaurante desactivado en la tienda (409) o red caída: solo se retrasa esta cola.
        restauranteRetomarEn = Date.now() + ESPERA_ERROR_MS
      }
    }
    // Con la conexión cortada el servidor no sirve para nada: la cola local es lo único que cuenta.
    if (modoLocal()) espera = INTERVALO_MS
  } finally {
    ejecutando = false
    programar(espera)
  }
}

/** Arranca el consumidor. Idempotente. No hace nada fuera de Electron. */
export function arrancarColaImpresionRestaurante(): void {
  if (arrancado || !getDescartesBridge()) return
  arrancado = true
  restauranteRetomarEn = 0
  void ciclo()
}

export function pararColaImpresionRestaurante(): void {
  arrancado = false
  if (temporizador) {
    clearTimeout(temporizador)
    temporizador = null
  }
}
