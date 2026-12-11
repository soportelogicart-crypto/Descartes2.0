import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import { api } from '@/api/client'
import { obtenerVendedorPuesto } from '@/api/ventas'
import { extractApiError } from '@/composables/useMantenimiento'
import { getDescartesBridge, isElectronShell } from '@/bridge/electron'
import { normalizarEmpresaWeb, recordarEmpresaWeb } from '@/api/vinculoInstalacion'

const KEY_EQUIPO = 'descartes.equipoId'
const KEY_PUESTO = 'descartes.puestoCodigo'
const KEY_EMPRESA = 'descartes.empresaCodigo'
const KEY_TIENDA_NOMBRE = 'descartes.tiendaNombre'
const KEY_TIENDA_ACTIVA = 'descartes.tiendaActiva'

export type TiendaPuesto = {
  tienda: string
  tiendaNombre: string
  restaurante?: boolean
  menuAbreviado?: boolean
}

function leer(key: string): string | null {
  const valor = localStorage.getItem(key)
  return valor?.trim() ? valor.trim() : null
}

function normalizarEquipoId(valor: string): string {
  return valor.trim().toUpperCase()
}

/**
 * Identificador del equipo en la dirección (`?equipo=MOVIL1`). Lo usa el icono de la pantalla de inicio
 * del móvil: iOS guarda aparte los datos de esa app, así que el identificador viaja en la propia dirección
 * y la configuración se vuelve a leer del servidor. Si el identificador cambia, se olvidan la empresa y el
 * puesto guardados en este navegador (eran de otro equipo). No actúa en Electron.
 */
export function recordarEquipoDeUrl(): void {
  if (typeof window === 'undefined' || isElectronShell()) return
  const params = new URLSearchParams(window.location.search)
  const limpio = normalizarEquipoId(params.get('equipo') ?? '')
  // Tienda y puesto en la dirección: si el equipo aún no está configurado, se registran solos al entrar.
  const tienda = (params.get('tienda') ?? '').trim()
  const puesto = (params.get('puesto') ?? '').trim()
  if (limpio && tienda && puesto) configuracionUrl = { equipo: limpio, tienda, puesto }
  if (!limpio || leer(KEY_EQUIPO) === limpio) return
  localStorage.setItem(KEY_EQUIPO, limpio)
  localStorage.removeItem(KEY_EMPRESA)
  localStorage.removeItem(KEY_PUESTO)
  localStorage.removeItem(KEY_TIENDA_NOMBRE)
  localStorage.removeItem(KEY_TIENDA_ACTIVA)
}

/** Equipo, tienda y puesto que trae la dirección (?equipo=&tienda=&puesto=). Se usa una vez. */
let configuracionUrl: { equipo: string; tienda: string; puesto: string } | null = null

/** Instalación de la dirección (?instalacion=loxarel) para el login web: no hace falta escribirla. */
export function recordarInstalacionDeUrl(): void {
  if (typeof window === 'undefined' || isElectronShell()) return
  const valor = new URLSearchParams(window.location.search).get('instalacion') ?? ''
  if (!valor.trim()) return
  try {
    recordarEmpresaWeb(normalizarEmpresaWeb(valor))
  } catch {
    // Identificador no válido: se ignora y se pide en el login.
  }
}

export const usePuestoContextoStore = defineStore('puestoContexto', () => {
  const equipoId = ref<string | null>(leer(KEY_EQUIPO))
  const puestoCodigo = ref<string | null>(leer(KEY_PUESTO))
  const empresaCodigo = ref<string | null>(leer(KEY_EMPRESA))
  const tiendaNombre = ref<string | null>(leer(KEY_TIENDA_NOMBRE))
  const tiendas = ref<TiendaPuesto[]>([])
  const vendedorCodigo = ref<string | null>(null)
  const vendedorNombre = ref<string | null>(null)
  const puestoExiste = ref<boolean | null>(null)
  const puestoAviso = ref<string | null>(null)
  /** Parámetro del puesto: en el TPV y el restaurante se oculta el menú lateral. */
  const ocultarMenuTpv = ref(false)
  const hydrating = ref(false)
  const hydrateError = ref<string | null>(null)
  const enElectron = computed(() => isElectronShell())

  const configurado = computed(() => {
    if (enElectron.value) {
      return !!empresaCodigo.value && !!puestoCodigo.value
    }
    return !!equipoId.value && !!empresaCodigo.value && !!puestoCodigo.value
  })

  function aplicarLocal(id: string, empresa: string, puesto: string) {
    equipoId.value = id
    empresaCodigo.value = empresa
    puestoCodigo.value = puesto
    localStorage.setItem(KEY_EQUIPO, id)
    localStorage.setItem(KEY_EMPRESA, empresa)
    localStorage.setItem(KEY_PUESTO, puesto)
    void cargarVendedorPuesto()
  }

  /** La tienda elegida en la cabecera manda sobre la de arqueo guardada en el equipo. */
  function conservarTiendaElegida() {
    const recordada = leer(KEY_TIENDA_ACTIVA)
    if (!recordada) return
    empresaCodigo.value = recordada
    localStorage.setItem(KEY_EMPRESA, recordada)
  }

  async function cargarVendedorPuesto() {
    const codigo = puestoCodigo.value?.trim() ?? ''
    if (!codigo) {
      vendedorCodigo.value = null
      vendedorNombre.value = null
      puestoExiste.value = null
      ocultarMenuTpv.value = false
      puestoAviso.value = 'No hay puesto configurado en este equipo.'
      return
    }
    try {
      const data = await obtenerVendedorPuesto(codigo)
      vendedorCodigo.value = data.vendedor?.trim() || null
      vendedorNombre.value = data.vendedorNombre?.trim() || null
      ocultarMenuTpv.value = data.ocultarMenuTpv === true
      const existe = data.existe !== false
      puestoExiste.value = existe
      puestoAviso.value = existe
        ? null
        : `El puesto ${codigo} no existe. Créelo en Mantenimiento → Puestos o reconfigure este equipo.`
    } catch {
      vendedorCodigo.value = null
      vendedorNombre.value = null
      puestoExiste.value = null
      ocultarMenuTpv.value = false
      puestoAviso.value = `No se pudo comprobar el puesto ${codigo}.`
    }
  }

  async function hydrateFromElectron(): Promise<boolean> {
    const bridge = getDescartesBridge()
    if (!bridge) return false
    hydrating.value = true
    try {
      const data = await bridge.getEquipoConfig()
      equipoId.value = data.equipoId
      empresaCodigo.value = data.empresaCodigo
      puestoCodigo.value = data.puestoCodigo
      if (data.configurado && data.empresaCodigo && data.puestoCodigo) {
        localStorage.setItem(KEY_EQUIPO, data.equipoId)
        localStorage.setItem(KEY_EMPRESA, data.empresaCodigo)
        localStorage.setItem(KEY_PUESTO, data.puestoCodigo)
      }
      conservarTiendaElegida()
      hydrateError.value = null
      return !!data.configurado
    } catch (e: unknown) {
      hydrateError.value = e instanceof Error ? e.message : 'No se pudo leer la config local del PC'
      return false
    } finally {
      hydrating.value = false
      void cargarVendedorPuesto()
      void cargarTiendasPuesto()
    }
  }

  async function obtenerDesdeServidor(
    id: string
  ): Promise<{ equipoId: string; empresaCodigo: string; puestoCodigo: string } | null> {
    const limpio = normalizarEquipoId(id)
    if (!limpio) return null
    try {
      const { data } = await api.get(`/api/mantenimiento/config-equipo/${encodeURIComponent(limpio)}`)
      return {
        equipoId: String(data.equipoId ?? limpio).trim(),
        empresaCodigo: String(data.empresaCodigo ?? '').trim(),
        puestoCodigo: String(data.puestoCodigo ?? '').trim(),
      }
    } catch (e: unknown) {
      const status = (e as { response?: { status?: number } }).response?.status
      if (status === 404) {
        hydrateError.value = null
        return null
      }
      hydrateError.value = extractApiError(e, 'No se pudo cargar la configuracion del equipo')
      return null
    }
  }

  async function cargarDesdeServidor(id: string): Promise<boolean> {
    const data = await obtenerDesdeServidor(id)
    if (!data) return false
    aplicarLocal(data.equipoId, data.empresaCodigo, data.puestoCodigo)
    conservarTiendaElegida()
    hydrateError.value = null
    return true
  }

  async function hydrateFromApi(): Promise<boolean> {
    if (isElectronShell()) {
      return hydrateFromElectron()
    }
    if (!equipoId.value) return false
    hydrating.value = true
    try {
      return await cargarDesdeServidor(equipoId.value)
    } finally {
      hydrating.value = false
      void cargarTiendasPuesto()
    }
  }

  /**
   * Registra el equipo con la tienda y el puesto de la dirección, si el equipo aún no está configurado.
   * Solo se intenta una vez; si falla, la pantalla pedirá los datos como siempre.
   */
  async function aplicarConfiguracionUrl(): Promise<boolean> {
    const c = configuracionUrl
    if (!c || configurado.value) return false
    configuracionUrl = null
    try {
      await setEquipo(c.equipo, c.tienda, c.puesto)
      return true
    } catch {
      return false
    }
  }

  async function setEquipo(id: string, empresa: string, puesto: string) {
    const empresaLimpia = empresa.trim()
    const puestoLimpio = puesto.trim()
    if (!empresaLimpia || !puestoLimpio) {
      throw new Error('Empresa y puesto son obligatorios')
    }

    const bridge = getDescartesBridge()
    if (bridge) {
      const hostname = (await bridge.getHostname()) || normalizarEquipoId(id) || 'EQUIPO'
      const data = await bridge.setEquipoConfig({
        equipoId: hostname,
        empresaCodigo: empresaLimpia,
        puestoCodigo: puestoLimpio,
      })
      aplicarLocal(data.equipoId, data.empresaCodigo!, data.puestoCodigo!)
      localStorage.setItem(KEY_TIENDA_ACTIVA, empresaLimpia)
      void cargarTiendasPuesto()
      // Espejo opcional en BD para administracion centralizada
      try {
        await api.put(`/api/mantenimiento/config-equipo/${encodeURIComponent(data.equipoId)}`, {
          empresaCodigo: empresaLimpia,
          puestoCodigo: puestoLimpio,
        })
      } catch {
        // La fuente de verdad en caja es el fichero local
      }
      return
    }

    const limpio = normalizarEquipoId(id)
    if (!limpio) {
      throw new Error('Identificador, empresa y puesto son obligatorios')
    }

    const { data } = await api.put(`/api/mantenimiento/config-equipo/${encodeURIComponent(limpio)}`, {
      empresaCodigo: empresaLimpia,
      puestoCodigo: puestoLimpio,
    })

    aplicarLocal(
      String(data.equipoId ?? limpio).trim(),
      String(data.empresaCodigo ?? empresaLimpia).trim(),
      String(data.puestoCodigo ?? puestoLimpio).trim()
    )
    localStorage.setItem(KEY_TIENDA_ACTIVA, empresaLimpia)
    void cargarTiendasPuesto()
  }

  function recordarTienda(nombre: string) {
    const limpio = nombre.trim()
    tiendaNombre.value = limpio || null
    if (limpio) localStorage.setItem(KEY_TIENDA_NOMBRE, limpio)
    else localStorage.removeItem(KEY_TIENDA_NOMBRE)
  }

  /** Tienda de arqueo del puesto y las otras marcadas en el usuario. No cambia el puesto del PC. */
  async function cargarTiendasPuesto() {
    const puesto = puestoCodigo.value?.trim() ?? ''
    if (!puesto) {
      tiendas.value = []
      if (empresaCodigo.value) await refrescarNombreTienda()
      return
    }
    try {
      const { data } = await api.get('/api/auth/tiendas-puesto', { params: { puesto } })
      const items = ((data.items ?? []) as TiendaPuesto[])
        .map((item) => ({
          tienda: String(item.tienda ?? '').trim(),
          tiendaNombre: String(item.tiendaNombre ?? '').trim(),
          restaurante: item.restaurante === true,
          menuAbreviado: item.menuAbreviado === true,
        }))
        .filter((item) => item.tienda !== '')
      tiendas.value = items
      const codigos = new Set(items.map((item) => item.tienda))
      const recordada = leer(KEY_TIENDA_ACTIVA)
      const actual = empresaCodigo.value?.trim() ?? ''
      const codigo =
        (recordada && codigos.has(recordada) ? recordada : '') ||
        (actual && codigos.has(actual) ? actual : '') ||
        items[0]?.tienda ||
        ''
      const elegida = items.find((item) => item.tienda === codigo)
      if (elegida) {
        elegirTienda(elegida.tienda, elegida.tiendaNombre || elegida.tienda)
      } else {
        await refrescarNombreTienda()
      }
    } catch {
      // Se queda la tienda recordada en este PC.
    }
  }

  /**
   * El puesto de este PC no devuelve tiendas en la base actual (p. ej. se cambió de cliente):
   * el nombre recordado puede ser de la base anterior. Se toma el de la tienda de esta base
   * o, si no existe, se olvida para no mostrar uno ajeno.
   */
  async function refrescarNombreTienda() {
    const codigo = empresaCodigo.value?.trim() ?? ''
    if (codigo) {
      try {
        const { data } = await api.get(`/api/mantenimiento/tiendas/${encodeURIComponent(codigo)}`)
        const nombre = String(data?.nombre ?? data?.nombreFiscal ?? '').trim()
        if (nombre) {
          recordarTienda(nombre)
          return
        }
      } catch (e: unknown) {
        const status = (e as { response?: { status?: number } }).response?.status
        if (status !== 404) return
      }
    }
    recordarTienda('')
    localStorage.removeItem(KEY_TIENDA_ACTIVA)
  }

  function elegirTienda(codigo: string, nombre: string) {
    const limpio = codigo.trim()
    if (!limpio || !puestoCodigo.value) return
    empresaCodigo.value = limpio
    localStorage.setItem(KEY_EMPRESA, limpio)
    localStorage.setItem(KEY_TIENDA_ACTIVA, limpio)
    recordarTienda(nombre || limpio)
  }

  function clearEquipo() {
    equipoId.value = null
    empresaCodigo.value = null
    puestoCodigo.value = null
    vendedorCodigo.value = null
    vendedorNombre.value = null
    puestoExiste.value = null
    puestoAviso.value = null
    ocultarMenuTpv.value = false
    tiendaNombre.value = null
    localStorage.removeItem(KEY_EQUIPO)
    localStorage.removeItem(KEY_EMPRESA)
    localStorage.removeItem(KEY_PUESTO)
    localStorage.removeItem(KEY_TIENDA_NOMBRE)
    localStorage.removeItem(KEY_TIENDA_ACTIVA)
    tiendas.value = []
    const bridge = getDescartesBridge()
    if (bridge) {
      void bridge.clearEquipoConfig()
    }
  }

  const tiendaActiva = computed(() => {
    const actual = empresaCodigo.value?.trim() ?? ''
    return tiendas.value.find((t) => t.tienda === actual) ?? null
  })
  /** Parámetro de la tienda activa: restaurante (mesas, cocinas y pedidos de sala). */
  const restauranteActivo = computed(() => tiendaActiva.value?.restaurante === true)
  /** Parámetro de la tienda activa: menú lateral abreviado (solo iconos). Por defecto false = expandido. */
  const menuAbreviado = computed(() => tiendaActiva.value?.menuAbreviado === true)

  return {
    equipoId,
    puestoCodigo,
    empresaCodigo,
    tiendaNombre,
    tiendas,
    restauranteActivo,
    menuAbreviado,
    vendedorCodigo,
    vendedorNombre,
    puestoExiste,
    puestoAviso,
    ocultarMenuTpv,
    configurado,
    hydrating,
    hydrateError,
    enElectron,
    hydrateFromApi,
    aplicarConfiguracionUrl,
    hydrateFromElectron,
    obtenerDesdeServidor,
    cargarDesdeServidor,
    cargarVendedorPuesto,
    setEquipo,
    recordarTienda,
    cargarTiendasPuesto,
    elegirTienda,
    clearEquipo,
  }
})
