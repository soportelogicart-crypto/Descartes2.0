<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import MantenimientoListadoButton from '@/components/mantenimiento/MantenimientoListadoButton.vue'
import { computed, nextTick, onActivated, onDeactivated, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { storeToRefs } from 'pinia'
import { api } from '@/api/client'
import {
  clonarFilaGrid,
  filaVaciaDesdeColumnas,
  getGridColumns,
  payloadFilaGrid,
  validarFilaGrid,
  type GridFila,
} from '@/config/entidad-grid-columns'
import {
  aplicarFiltrosColumnas,
  filtrosIniciales,
  type ColumnFilter,
} from '@/composables/useGridColumnFilters'
import {
  CLIENTE_CAMPOS_OBLIGATORIOS,
  camposClienteObligatoriosVacios,
  clienteTabs,
  clienteVacio,
  fechaParaInput,
  normalizarIbanCliente,
  tabDeCampoCliente,
  validarClienteObligatorios,
  validarUsoCliente,
} from '@/config/clientes-tabs'
import { extractApiError, useMantenimiento } from '@/composables/useMantenimiento'
import { validarNifNieCif } from '@/utils/validarNif'
import { usePermisos } from '@/composables/usePermisos'
import { useEliminarFilaGrid } from '@/composables/useEliminarFilaGrid'
import ConfirmDialog from '@/components/common/ConfirmDialog.vue'
import EsperaModal from '@/components/common/EsperaModal.vue'
import EntidadGrid, { type GridOptionsMap } from '@/components/mantenimiento/EntidadGrid.vue'
import ClienteToolbar from '@/components/clientes/ClienteToolbar.vue'
import ClienteTabForm from '@/components/clientes/ClienteTabForm.vue'
import ClienteHistorialPanel from '@/components/clientes/ClienteHistorialPanel.vue'
import ClienteInteresesModal from '@/components/clientes/ClienteInteresesModal.vue'
import ClienteDireccionModal from '@/components/clientes/ClienteDireccionModal.vue'
import ClienteContactosModal from '@/components/clientes/ClienteContactosModal.vue'
import ClienteEstadisticaModal from '@/components/clientes/ClienteEstadisticaModal.vue'
import ClienteConsumoModal from '@/components/clientes/ClienteConsumoModal.vue'
import { usePuestoContextoStore } from '@/stores/puestoContexto'
import { useClienteFichaStore } from '@/stores/clienteFicha'
import { useCarpetaCompartidaStore } from '@/stores/carpetaCompartida'
import { getDescartesBridge } from '@/bridge/electron'
import CarpetaCompartidaModal from '@/components/carpeta/CarpetaCompartidaModal.vue'
import { onEnterSiguienteCampo } from '@/composables/useEnterFieldNav'

const MODULO = 'clientes'
const FILTER_KEYS = ['codigo', 'tiendaCodigo', 'nombre', 'nif', 'telefono1', 'codigoPostal']
const columns = getGridColumns('clientes')
/** Texto enviado a GET …/clientes?q= : busca en toda la tabla, no solo en los 200 cargados. */
const FILTRO_SERVIDOR_KEYS = ['codigo', 'nombre', 'nif', 'telefono1', 'codigoPostal'] as const
const FILTRO_SERVIDOR_MS = 350
let filtroServidorTimer: ReturnType<typeof setTimeout> | null = null

const route = useRoute()
const router = useRouter()
const { puede } = usePermisos()
const desdeEncargo = computed(() => route.query.desde === 'encargos')
const puestoContexto = usePuestoContextoStore()
const fichaStore = useClienteFichaStore()
const {
  vista,
  ficha,
  esNuevo,
  modoEdicion,
  tabActiva,
  codigoAutomatico,
  indiceFicha,
  mensaje,
  camposInvalidos,
} = storeToRefs(fichaStore)
const {
  items,
  total,
  page,
  pageSize,
  loading,
  error,
  listar,
  cancelarListado,
  obtener,
  crear,
  actualizar,
  eliminar,
} = useMantenimiento(() => MODULO)

const puedeCrear = computed(() => puede(MODULO, 'crear'))
const puedeEditar = computed(() => puede(MODULO, 'editar'))
const puedeEliminar = computed(() => puede(MODULO, 'eliminar'))
const puedeVer = computed(() => puede(MODULO, 'ver'))
const soloLecturaGrid = computed(() => !puedeCrear.value && !puedeEditar.value)

const filasTodas = ref<GridFila[]>([])
const filtros = ref<Record<string, ColumnFilter>>(filtrosIniciales(FILTER_KEYS))
const indiceSeleccionado = ref(0)
const optionsMap = ref<GridOptionsMap>({})
const formasPagoOptions = ref<{ value: string; label: string }[]>([])

const mostrarIntereses = ref(false)
const mostrarDireccion = ref(false)
const mostrarContactos = ref(false)
const mostrarEstadistica = ref(false)
const mostrarConsumo = ref(false)
const motorFidelizacion = ref<'NINGUNO' | 'EUROS' | 'PUNTOS' | 'VALE_SEMESTRAL'>('NINGUNO')
const avisoModalOpen = ref(false)
const avisoModalTitulo = ref('Campo obligatorio')
const avisoModalMensaje = ref('')
const campoAvisoActual = ref<string | null>(null)
const codigoInput = ref<HTMLInputElement | null>(null)
const fichaCamposRoot = ref<HTMLElement | null>(null)

function onFichaCamposEnterNav(e: KeyboardEvent) {
  onEnterSiguienteCampo(e, fichaCamposRoot.value, {
    onUltimo: () => {
      if (!soloLecturaFicha.value && (puedeCrear.value || puedeEditar.value)) {
        void onGuardarFicha()
      }
    },
  })
}
const guardando = ref(false)

function mostrarAvisoModal(titulo: string, message: string, campo?: string | null) {
  campoAvisoActual.value = campo ?? null
  if (campo) camposInvalidos.value = [campo]
  avisoModalTitulo.value = titulo
  avisoModalMensaje.value = message
  avisoModalOpen.value = true
}

async function cerrarAvisoModal() {
  const key = campoAvisoActual.value
  avisoModalOpen.value = false
  avisoModalMensaje.value = ''
  campoAvisoActual.value = null
  if (!key) return
  await nextTick()
  await nextTick()
  if (key === 'codigo') {
    codigoInput.value?.focus()
    codigoInput.value?.select()
    return
  }
  tabActiva.value = tabDeCampoCliente(key)
  await nextTick()
  await nextTick()
  if (key === 'nombre') {
    document.querySelector<HTMLInputElement>('[data-field-key="nombre"]')?.focus()
    return
  }
  document.querySelector<HTMLElement>(`[data-field-key="${key}"]`)?.focus()
}

watch(
  ficha,
  () => {
    if (camposInvalidos.value.length === 0) return
    const pendientes = camposClienteObligatoriosVacios(ficha.value)
    camposInvalidos.value = camposInvalidos.value.filter((k) => pendientes.includes(k))
  },
  { deep: true }
)

function actualizarFicha(next: Record<string, unknown>) {
  ficha.value = next
}

let motorFidelizacionSeq = 0

async function resolverMotorFidelizacion() {
  const seq = ++motorFidelizacionSeq
  const tienda = String(
    ficha.value.tiendaCodigo || puestoContexto.empresaCodigo || ''
  ).trim()
  if (!tienda) {
    motorFidelizacion.value = 'NINGUNO'
    return
  }
  try {
    const { data } = await api.get(
      `/api/mantenimiento/tiendas/${encodeURIComponent(tienda)}`
    )
    if (seq !== motorFidelizacionSeq) return
    const motor = String(data.motorFidelizacion ?? 'NINGUNO').trim().toUpperCase()
    motorFidelizacion.value =
      motor === 'EUROS' || motor === 'PUNTOS' || motor === 'VALE_SEMESTRAL'
        ? motor
        : 'NINGUNO'
  } catch {
    if (seq === motorFidelizacionSeq) motorFidelizacion.value = 'NINGUNO'
  }
}

watch(
  () => String(ficha.value.tiendaCodigo ?? ''),
  () => {
    void resolverMotorFidelizacion()
  }
)

let nifCheckSeq = 0
const avisoNif = computed(() => validarNifNieCif(ficha.value.nif))
let ultimoNifAvisado = ''

async function onBlurCampo(key: string, value: string) {
  if (key !== 'nif' || soloLecturaFicha.value) return
  const nif = String(value ?? '').trim()
  if (!nif) {
    ultimoNifAvisado = ''
    return
  }
  // Evitar reavisar el mismo NIF tras cerrar el modal (refocus).
  if (nif === ultimoNifAvisado) return

  const excluir = esNuevo.value ? '' : String(ficha.value.codigo ?? '').trim()
  const seq = ++nifCheckSeq
  try {
    const { data } = await api.get('/api/mantenimiento/clientes/check-nif', {
      params: { nif, ...(excluir ? { excluir } : {}) },
    })
    if (seq !== nifCheckSeq) return
    if (!data?.duplicado) {
      ultimoNifAvisado = ''
      return
    }
    const codigoOtro = data.codigo ? String(data.codigo).trim() : ''
    const msg = codigoOtro
      ? `Ya existe un cliente activo con ese NIF (codigo ${codigoOtro}).`
      : 'Ya existe un cliente activo con ese NIF.'
    ultimoNifAvisado = nif
    mensaje.value = msg
    tabActiva.value = 'generales'
    await nextTick()
    mostrarAvisoModal('NIF duplicado', msg, 'nif')
  } catch {
    // Silencioso en blur; al guardar la API vuelve a validar.
  }
}

const filas = computed<GridFila[]>(() => {
  const datos = filasTodas.value.filter((f) => !f._nuevo)
  const filtradas = aplicarFiltrosColumnas(datos, filtros.value)
  if (!puedeCrear.value) return filtradas
  return [...filtradas, filaVaciaDesdeColumnas(columns)]
})

watch(filas, (lista) => {
  if (indiceSeleccionado.value >= lista.length) {
    indiceSeleccionado.value = Math.max(0, lista.length - 1)
  }
})

const filaSeleccionada = computed(() => filas.value[indiceSeleccionado.value] ?? null)
const puedeMostrarGuardar = computed(() => puedeCrear.value || puedeEditar.value)
const puedeGuardarGrid = computed(() => {
  const fila = filaSeleccionada.value
  if (!fila || fila._nuevo) return false
  return puedeEditar.value
})
const puedeMostrarEliminar = computed(
  () => puedeEliminar.value && filaSeleccionada.value && !filaSeleccionada.value._nuevo
)

const tabSeleccionada = computed(() => clienteTabs.find((t) => t.id === tabActiva.value) ?? clienteTabs[0])
const soloLecturaFicha = computed(() => !modoEdicion.value && !esNuevo.value)
const codigoReadOnlyFicha = computed(() => !esNuevo.value || codigoAutomatico.value)
/** La ficha recorre lo que se ve en la rejilla: si la busqueda deja 3 filas, el contador es x/3. */
const filasNavegacion = computed(() => filas.value.filter((f) => !f._nuevo))
const totalFicha = computed(() => filasNavegacion.value.length)
const hayCliente = computed(() => Boolean(ficha.value.codigo) || esNuevo.value)

/** Cuenta contable: la API crea la 430xxxxxx y la enlaza en CuentaCtb2. */
const creandoCuentaCtb = ref(false)
const sincronizandoCuentaCtb = ref(false)
const tieneCuentaCtb = computed(() => {
  const valor = ficha.value.cuentaCtb2
  if (valor == null || String(valor).trim() === '') return false
  return Number(valor) !== 0
})
const carpetaStore = useCarpetaCompartidaStore()
const modalCarpetaCliente = ref(false)
const rutaCarpetaCliente = ref('')
const tituloCarpetaCliente = ref('Carpeta del cliente')
const mostrarCarpetaCliente = computed(
  () => !esNuevo.value && Boolean(String(ficha.value.codigo ?? '').trim())
)
const mostrarCrearCuentaCtb = computed(
  () => !esNuevo.value && Boolean(String(ficha.value.codigo ?? '').trim()) && puedeEditar.value
)
const puedeCrearCuentaCtb = computed(
  () => mostrarCrearCuentaCtb.value && !tieneCuentaCtb.value && !creandoCuentaCtb.value && !sincronizandoCuentaCtb.value
)
const puedeSincronizarCuentaCtb = computed(
  () => mostrarCrearCuentaCtb.value && tieneCuentaCtb.value && !sincronizandoCuentaCtb.value && !creandoCuentaCtb.value
)

async function onCrearCuentaCtb() {
  const codigo = String(ficha.value.codigo ?? '').trim()
  if (!codigo || !puedeCrearCuentaCtb.value) return
  creandoCuentaCtb.value = true
  mensaje.value = 'Creando cuenta contable...'
  try {
    const { data } = await api.post(
      `/api/mantenimiento/clientes/${encodeURIComponent(codigo)}/cuenta-contable`
    )
    ficha.value = { ...ficha.value, cuentaCtb2: String(data.cuenta) }
    mensaje.value = data.creada
      ? `Cuenta contable ${data.cuenta} creada`
      : `Cuenta contable ${data.cuenta} enlazada (ya existia en el plan)`
  } catch (e: unknown) {
    mensaje.value = extractApiError(e, 'No se pudo crear la cuenta contable')
  } finally {
    creandoCuentaCtb.value = false
  }
}

async function onSincronizarCuentaCtb() {
  const codigo = String(ficha.value.codigo ?? '').trim()
  if (!codigo || !puedeSincronizarCuentaCtb.value) return
  sincronizandoCuentaCtb.value = true
  mensaje.value = 'Sincronizando cuenta contable...'
  try {
    const { data } = await api.post(
      `/api/mantenimiento/clientes/${encodeURIComponent(codigo)}/sincronizar-cuenta`
    )
    if (data.sincronizado) {
      mensaje.value = `Cuenta contable ${data.cuenta} sincronizada con la ficha`
    } else {
      mensaje.value = data.motivo || 'No se pudo sincronizar la cuenta contable'
    }
  } catch (e: unknown) {
    mensaje.value = extractApiError(e, 'No se pudo sincronizar la cuenta contable')
  } finally {
    sincronizandoCuentaCtb.value = false
  }
}

function quitarFilaNueva() {
  indiceSeleccionado.value = Math.min(indiceSeleccionado.value, Math.max(0, filas.value.length - 1))
}

const {
  confirmOpen,
  confirmMessage,
  solicitarEliminar,
  confirmarEliminar,
  cancelarEliminar,
} = useEliminarFilaGrid({
  puedeEliminar,
  filaSeleccionada: () => {
    const f = filaSeleccionada.value
    if (!f) return null
    return {
      codigo: f.codigo == null ? undefined : String(f.codigo),
      descripcion: String(f.nombre ?? ''),
      _nuevo: f._nuevo,
    }
  },
  eliminarApi: eliminar,
  recargar: cargar,
  quitarFilaNueva,
  setMensaje: (msg) => {
    mensaje.value = msg
  },
  etiquetaEntidad: 'el cliente',
  mensajeExito: 'Cliente eliminado',
})

onMounted(async () => {
  if (!puedeVer.value) return
  await Promise.all([cargarTiendas(), cargarFormasPago()])
  if (route.query.nuevo === '1' && route.query.desde === 'encargos') {
    await prepararAltaDesdeEncargo()
    return
  }
  if (String(route.query.ficha ?? '').trim()) {
    await abrirFichaDesdeRuta()
    return
  }
  // No saturar la API con el listado si ya hay un alta/ficha abierta.
  if (vista.value === 'grid') {
    void cargar()
  }
})

watch(
  () => [route.query.nuevo, route.query.desde],
  () => {
    void prepararAltaDesdeEncargo()
  }
)

// «Abrir ficha» desde la venta: /mantenimiento/clientes?ficha=CODIGO. La vista sigue viva
// (KeepAlive), así que se vigila la query además de comprobarla al montar.
watch(
  () => route.query.ficha,
  () => {
    void abrirFichaDesdeRuta()
  }
)

/** KeepAlive deja la vista viva al ir a Ventas; cancelar listados colgados al salir/entrar. */
onDeactivated(() => {
  cancelarListado()
})

onActivated(() => {
  cancelarListado()
})

watch(vista, (v) => {
  if (v === 'grid' && filasTodas.value.length === 0) {
    void cargar()
  }
})

async function cargarTiendas() {
  try {
    const { data } = await api.get('/api/mantenimiento/tiendas', { params: { activo: true, pageSize: 200 } })
    const tiendas = (data.items ?? []).map((t: { codigo: string; nombre: string }) => ({
      value: String(t.codigo).trim(),
      label: `${String(t.codigo).trim()} - ${t.nombre}`,
    }))
    optionsMap.value = { tiendas }
  } catch {
    optionsMap.value = { tiendas: [] }
  }
}

async function cargarFormasPago() {
  try {
    const { data } = await api.get('/api/mantenimiento/formas-pago', {
      params: { activo: true, pageSize: 500 },
    })
    formasPagoOptions.value = (data.items ?? []).map(
      (f: { codigo: string; descripcion: string }) => ({
        value: String(f.codigo).trim(),
        label: `${String(f.codigo).trim()} - ${f.descripcion}`,
      })
    )
  } catch {
    formasPagoOptions.value = []
  }
}

function qBusquedaServidor(): string {
  for (const key of FILTRO_SERVIDOR_KEYS) {
    const f = filtros.value[key]
    if (!f || f.operador === 'sin_filtro') continue
    const v = String(f.valor ?? '').trim()
    if (v) return v
  }
  return ''
}

async function cargar() {
  mensaje.value = null
  const q = qBusquedaServidor()
  await listar(q ? { q } : {})
  filasTodas.value = items.value.map((item) => clonarFilaGrid(item, columns))
  indiceSeleccionado.value = Math.min(indiceSeleccionado.value, Math.max(0, filas.value.length - 1))
}

function programarRecargaPorFiltros() {
  if (vista.value !== 'grid') return
  if (filtroServidorTimer !== null) clearTimeout(filtroServidorTimer)
  filtroServidorTimer = setTimeout(() => {
    filtroServidorTimer = null
    void cargar()
  }, FILTRO_SERVIDOR_MS)
}

function cancelarRecargaPorFiltros() {
  if (filtroServidorTimer === null) return
  clearTimeout(filtroServidorTimer)
  filtroServidorTimer = null
}

watch(filtros, () => programarRecargaPorFiltros(), { deep: true })

onUnmounted(() => cancelarRecargaPorFiltros())

function onFiltroSearch() {
  cancelarRecargaPorFiltros()
  void cargar()
}

function seleccionar(index: number) {
  indiceSeleccionado.value = index
}

function actualizarFila(_index: number, fila: GridFila) {
  const codigo = String(fila.codigo ?? '')
  filasTodas.value = filasTodas.value.map((f) =>
    String(f.codigo) === codigo ? { ...fila, _nuevo: false } : f
  )
}


async function onGuardarGrid() {
  const fila = filaSeleccionada.value
  if (!fila || fila._nuevo) return
  const errorValidacion = validarFilaGrid(fila, columns)
  if (errorValidacion) {
    mensaje.value = errorValidacion
    return
  }
  try {
    await actualizar(String(fila.codigo), payloadFilaGrid(fila, columns))
    mensaje.value = 'Cliente actualizado'
    await cargar()
  } catch (e: unknown) {
    mensaje.value = extractApiError(e, 'No se pudo guardar el cliente')
  }
}

function aplicarDatosCliente(data: Record<string, unknown>) {
  if (data.tiendaCodigo != null) {
    data.tiendaCodigo = String(data.tiendaCodigo).trim()
  }
  // Legacy Mid("NIEP"): Canarias = P. Corregir valores antiguos guardados como C.
  if (String(data.tratamientoFiscal ?? '').trim().toUpperCase() === 'C') {
    data.tratamientoFiscal = 'P'
  }
  if (data.formaPago != null) {
    data.formaPago = String(data.formaPago).trim()
  }
  ficha.value = data
  const codigo = String(data.codigo ?? '').trim()
  if (codigo) {
    const copia = clonarFilaGrid(data, columns)
    const idx = filasTodas.value.findIndex((f) => String(f.codigo) === codigo)
    if (idx >= 0) filasTodas.value[idx] = copia
    else filasTodas.value = [...filasTodas.value, copia]
    indiceFicha.value = filasNavegacion.value.findIndex((f) => String(f.codigo) === codigo)
  }
}

async function abrirFichaPorCodigo(codigo: string) {
  try {
    const data = await obtener(codigo)
    aplicarDatosCliente(data)
    modoEdicion.value = false
    esNuevo.value = false
    tabActiva.value = 'generales'
    vista.value = 'ficha'
    mensaje.value = null
    camposInvalidos.value = []
    codigoAutomatico.value = false
    ultimoNifAvisado = ''
  } catch (e: unknown) {
    mensaje.value = extractApiError(e, 'No se pudo cargar la ficha')
  }
}

async function abrirFicha(index?: number) {
  const idx = index ?? indiceSeleccionado.value
  const fila = filas.value[idx]
  if (!fila || fila._nuevo || fila.codigo == null || fila.codigo === '') {
    mensaje.value = 'Seleccione un cliente existente'
    return
  }
  await abrirFichaPorCodigo(String(fila.codigo))
}

async function onNuevo() {
  if (!puedeCrear.value) return
  cancelarListado()
  const base = {
    ...clienteVacio(),
    tiendaCodigo: puestoContexto.empresaCodigo || '',
  }
  codigoAutomatico.value = false
  ficha.value = base
  esNuevo.value = true
  modoEdicion.value = true
  indiceFicha.value = -1
  tabActiva.value = 'generales'
  vista.value = 'ficha'
  mensaje.value = null
  camposInvalidos.value = []
  ultimoNifAvisado = ''
  await nextTick()
  codigoInput.value?.focus()
  codigoInput.value?.select()

  // Si la tienda tiene GenClientes, Prefijo + UltCliente+1 (ej. 001012100).
  try {
    const { data } = await api.get('/api/mantenimiento/clientes/siguiente-codigo', {
      params: { empresa: puestoContexto.empresaCodigo || undefined },
    })
    if (!esNuevo.value) return
    if (data.automatico && data.codigo) {
      ficha.value = { ...ficha.value, codigo: String(data.codigo) }
      codigoAutomatico.value = true
      await nextTick()
      document.querySelector<HTMLElement>('[data-field-key="nombre"]')?.focus()
    }
  } catch (e: unknown) {
    if (esNuevo.value) {
      mensaje.value = extractApiError(e, 'No se pudo obtener el siguiente codigo')
    }
  }
}

let abriendoFichaDesdeRuta = false

async function abrirFichaDesdeRuta() {
  const codigo = String(route.query.ficha ?? '').trim()
  if (!codigo || abriendoFichaDesdeRuta || !puedeVer.value) return
  abriendoFichaDesdeRuta = true
  try {
    if (vista.value === 'ficha' && (modoEdicion.value || esNuevo.value)) {
      mensaje.value = 'Guarde o cancele la ficha que tiene abierta antes de abrir otra.'
    } else {
      cancelarListado()
      await abrirFichaPorCodigo(codigo)
    }
    const query = { ...route.query }
    delete query.ficha
    await router.replace({ query })
  } finally {
    abriendoFichaDesdeRuta = false
  }
}

let preparandoAltaEncargo = false

async function prepararAltaDesdeEncargo() {
  if (preparandoAltaEncargo || route.query.nuevo !== '1' || route.query.desde !== 'encargos') return
  preparandoAltaEncargo = true
  try {
    const nombre = String(route.query.nombre ?? '').trim()
    const telefono = String(route.query.telefono ?? '').trim()
    await onNuevo()
    if (nombre || telefono) {
      ficha.value = {
        ...ficha.value,
        ...(nombre ? { nombre } : {}),
        ...(telefono ? { telefono1: telefono } : {}),
      }
    }
    const query = { ...route.query }
    delete query.nuevo
    delete query.nombre
    delete query.telefono
    await router.replace({ query })
  } finally {
    preparandoAltaEncargo = false
  }
}

async function volverAlEncargo() {
  if (esNuevo.value || modoEdicion.value) await onGuardarFicha()
  if (esNuevo.value || modoEdicion.value) return
  const codigo = String(ficha.value.codigo ?? '').trim()
  if (!codigo) {
    mensaje.value = 'Guarde el cliente antes de volver al encargo'
    return
  }
  sessionStorage.setItem('descartes.encargoCliente', codigo)
  await router.push({ name: 'ventas-encargos' })
}

function onModificar() {
  if (!puedeEditar.value || !ficha.value.codigo) return
  modoEdicion.value = true
}

function normalizarFechasFicha(data: Record<string, unknown>): Record<string, unknown> {
  const dateKeys = [
    'fechaAlta',
    'ultimaCompra',
    'fechaNacimiento',
    'fechaAltaFidelizacion',
    'fechaFirmaMandato',
    'fechaCaducidadCarnet',
  ]
  const next = { ...data }
  for (const key of dateKeys) {
    if (!(key in next)) continue
    const normalized = fechaParaInput(next[key])
    next[key] = normalized === '' ? null : normalized
  }
  return next
}

async function onGuardarFicha() {
  try {
    await ejecutarGuardarFicha()
  } catch (e: unknown) {
    guardando.value = false
    const msg = extractApiError(e, 'No se pudo guardar el cliente')
    mensaje.value = msg
    mostrarAvisoModal('Error al guardar', msg)
  }
}

async function ejecutarGuardarFicha() {
  if (guardando.value) {
    mensaje.value = 'Guardando… espere a que termine.'
    return
  }
  cancelarListado()
  const vacios = camposClienteObligatoriosVacios(ficha.value)
  if (vacios.length > 0) {
    const key = vacios[0]
    const msg =
      validarClienteObligatorios(ficha.value) ??
      CLIENTE_CAMPOS_OBLIGATORIOS.find((c) => c.key === key)?.mensaje ??
      `El campo "${key}" es obligatorio.`
    mensaje.value = msg
    tabActiva.value = tabDeCampoCliente(key)
    await nextTick()
    mostrarAvisoModal('Campo obligatorio', msg, key)
    return
  }

  const validacionUso = validarUsoCliente(ficha.value)
  if (validacionUso) {
    mensaje.value = validacionUso.mensaje
    tabActiva.value = tabDeCampoCliente(validacionUso.campo)
    await nextTick()
    mostrarAvisoModal(validacionUso.titulo, validacionUso.mensaje, validacionUso.campo)
    return
  }

  camposInvalidos.value = []
  // Asegurar copia fiscal → envio al guardar (por si envio quedo vacio).
  const payload = normalizarFechasFicha({
    ...ficha.value,
    iban: normalizarIbanCliente(ficha.value.iban),
    direccionEnvio:
      String(ficha.value.direccionEnvio ?? '').trim() || String(ficha.value.direccion ?? '').trim(),
    codigoPostalEnvio:
      String(ficha.value.codigoPostalEnvio ?? '').trim() ||
      String(ficha.value.codigoPostal ?? '').trim(),
    poblacionEnvio:
      String(ficha.value.poblacionEnvio ?? '').trim() || String(ficha.value.poblacion ?? '').trim(),
    provinciaEnvio:
      String(ficha.value.provinciaEnvio ?? '').trim() || String(ficha.value.provincia ?? '').trim(),
    paisEnvio:
      String(ficha.value.paisEnvio ?? '').trim() || String(ficha.value.pais ?? '').trim() || 'España',
  })
  guardando.value = true
  mensaje.value = 'Guardando…'
  try {
    if (esNuevo.value) {
      const creado = await crear(payload)
      aplicarDatosCliente(creado && typeof creado === 'object' ? creado : payload)
      mensaje.value = desdeEncargo.value
        ? 'Cliente creado. Ya puede volver al encargo.'
        : 'Cliente creado correctamente'
    } else {
      const codigo = String(payload.codigo ?? '').trim()
      const actualizado = await actualizar(codigo, { ...payload, codigo })
      aplicarDatosCliente(
        actualizado && typeof actualizado === 'object' ? actualizado : { ...payload, codigo }
      )
      mensaje.value = 'Cliente actualizado'
    }
    modoEdicion.value = false
    esNuevo.value = false
    codigoAutomatico.value = false
    ultimoNifAvisado = ''
  } catch (e: unknown) {
    const msg = extractApiError(e, 'No se pudo guardar el cliente')
    mensaje.value = msg
    if (/ya existe un cliente activo con ese nif|nif duplicad/i.test(msg)) {
      tabActiva.value = 'generales'
      await nextTick()
      mostrarAvisoModal('NIF duplicado', msg, 'nif')
    } else if (/nif es obligatorio/i.test(msg)) {
      tabActiva.value = 'generales'
      await nextTick()
      mostrarAvisoModal('Campo obligatorio', msg, 'nif')
    } else if (/razon social/i.test(msg)) {
      tabActiva.value = 'generales'
      await nextTick()
      mostrarAvisoModal('Campo obligatorio', msg, 'nombre')
    } else if (/forma de pago/i.test(msg)) {
      tabActiva.value = 'facturacion'
      await nextTick()
      mostrarAvisoModal('Campo obligatorio', msg, 'formaPago')
    } else if (/ya existe|duplicad|codigo/i.test(msg)) {
      mostrarAvisoModal('Codigo duplicado', msg, 'codigo')
    } else {
      mostrarAvisoModal('Error al guardar', msg)
    }
  } finally {
    guardando.value = false
  }
}

function onCancelarFicha() {
  if (esNuevo.value) {
    volverAlGrid()
    return
  }
  modoEdicion.value = false
  if (ficha.value.codigo) abrirFichaPorCodigo(String(ficha.value.codigo))
}

async function onBorrarFicha() {
  if (!puedeEliminar.value || esNuevo.value || !ficha.value.codigo) return
  if (!confirm('Dar de baja este cliente?')) return
  try {
    await eliminar(String(ficha.value.codigo))
    mensaje.value = 'Cliente dado de baja'
    await cargar()
    volverAlGrid()
  } catch (e: unknown) {
    mensaje.value = extractApiError(e, 'No se pudo dar de baja')
  }
}

function volverAlGrid() {
  modalCarpetaCliente.value = false
  mostrarIntereses.value = false
  mostrarEstadistica.value = false
  mostrarConsumo.value = false
  mostrarDireccion.value = false
  mostrarContactos.value = false
  fichaStore.limpiarFicha()
}

async function onCarpetaCliente() {
  const codigo = String(ficha.value.codigo ?? '').trim()
  const carpeta = getDescartesBridge()?.carpetaCompartida
  if (!codigo || !carpeta?.cliente) {
    mensaje.value = 'La carpeta del cliente solo está disponible en Descartes Electron.'
    return
  }
  if (!carpetaStore.ruta) {
    mensaje.value = 'Configure primero la carpeta compartida. Ahí se crea una carpeta para cada cliente.'
    return
  }
  const res = await carpeta.cliente(carpetaStore.ruta, codigo)
  if (!res.ok || !res.ruta) {
    mensaje.value = res.message ?? 'No se pudo abrir la carpeta del cliente'
    return
  }
  rutaCarpetaCliente.value = res.ruta
  const nombre = String(ficha.value.nombre ?? '').trim()
  tituloCarpetaCliente.value = nombre ? `Carpeta de ${nombre}` : `Carpeta de ${codigo}`
  modalCarpetaCliente.value = true
}

function onEstadistica() {
  if (!String(ficha.value.codigo ?? '').trim()) {
    mensaje.value = 'Guarde el cliente antes de consultar la estadistica'
    return
  }
  mostrarEstadistica.value = true
}

function onConsumo() {
  if (!String(ficha.value.codigo ?? '').trim()) {
    mensaje.value = 'Guarde el cliente antes de consultar el consumo'
    return
  }
  mostrarConsumo.value = true
}

function onIntereses() {
  if (!hayCliente.value) return
  mostrarIntereses.value = true
}

function onDireccion() {
  if (!String(ficha.value.codigo ?? '').trim()) {
    mensaje.value = 'Guarde el cliente antes de gestionar direcciones'
    return
  }
  mostrarDireccion.value = true
}

function onContactos() {
  if (!String(ficha.value.codigo ?? '').trim()) {
    mensaje.value = 'Guarde el cliente antes de gestionar contactos'
    return
  }
  mostrarContactos.value = true
}

function onInteresesUpdate(value: string) {
  ficha.value = { ...ficha.value, interesesComerciales: value }
  if (!modoEdicion.value && !esNuevo.value && ficha.value.codigo && puedeEditar.value) {
    actualizar(String(ficha.value.codigo), { interesesComerciales: value })
      .then(() => {
        mensaje.value = 'Intereses actualizados'
      })
      .catch((e: unknown) => {
        mensaje.value = extractApiError(e, 'No se pudieron guardar los intereses')
      })
  }
}

async function onPrimero() {
  if (totalFicha.value === 0) return
  const fila = filasNavegacion.value[0]
  if (fila?.codigo != null) await abrirFichaPorCodigo(String(fila.codigo))
}
async function onAnterior() {
  if (indiceFicha.value <= 0) return
  const fila = filasNavegacion.value[indiceFicha.value - 1]
  if (fila?.codigo != null) await abrirFichaPorCodigo(String(fila.codigo))
}
async function onSiguiente() {
  const max = totalFicha.value - 1
  if (indiceFicha.value < 0 || indiceFicha.value >= max) return
  const fila = filasNavegacion.value[indiceFicha.value + 1]
  if (fila?.codigo != null) await abrirFichaPorCodigo(String(fila.codigo))
}
async function onUltimo() {
  const max = totalFicha.value - 1
  if (max < 0) return
  const fila = filasNavegacion.value[max]
  if (fila?.codigo != null) await abrirFichaPorCodigo(String(fila.codigo))
}
</script>

<template>
  <section class="clientes-view">
    <h2>{{ traducir('Clientes') }}</h2>

    <p v-if="!puedeVer" class="error">No tiene permiso para ver clientes.</p>

    <template v-else>
      <p
        v-if="mensaje"
        :class="guardando || /guardand/i.test(mensaje) ? 'msg msg-wait' : /obligatorio|duplicad|incorrect|no se pudo|error/i.test(mensaje) ? 'error' : 'msg'"
      >
        {{ mensaje }}
      </p>
      <p v-if="error" class="error">{{ error }}</p>

      <template v-if="vista === 'grid'">
        <div class="mantenimiento-listado">
        <div class="toolbar">
          <MantenimientoListadoButton
            titulo="Clientes"
            :columnas="columns"
            :filas="filas"
            :options-map="optionsMap"
            @aviso="mensaje = $event"
          />
          <button v-if="puedeCrear" type="button" class="tool-btn" @click="onNuevo">
            {{ traducir('Nuevo') }}
          </button>
          <button
            type="button"
            class="tool-btn"
            :disabled="!filaSeleccionada || filaSeleccionada._nuevo"
            @click="abrirFicha()"
          >
            {{ traducir('Ficha') }}
          </button>
          <div class="toolbar-spacer"></div>
          <button
            v-if="puedeMostrarGuardar"
            type="button"
            class="tool-btn primary"
            :disabled="loading || !puedeGuardarGrid"
            @click="onGuardarGrid"
          >
            {{ traducir('Guardar') }}
          </button>
          <button
            v-if="puedeMostrarEliminar"
            type="button"
            class="tool-btn danger"
            :disabled="loading"
            @click="solicitarEliminar"
          >
            {{ traducir('Eliminar') }}
          </button>
        </div>

        <EntidadGrid
          :columns="columns"
          :filas="filas"
          :indice-seleccionado="indiceSeleccionado"
          :options-map="optionsMap"
          :filterable-keys="FILTER_KEYS"
          v-model:filters="filtros"
          :readonly="soloLecturaGrid"
          :loading="loading"
          :total-servidor="total"
          @seleccionar="seleccionar"
          @actualizar="actualizarFila"
          @abrir="abrirFicha"
          @nuevo="onNuevo"
          @search="onFiltroSearch"
        />

        <p class="hint">
          Al escribir en <strong>{{ traducir('Codigo') }}</strong>, <strong>{{ traducir('Razon social') }}</strong>, <strong>{{ traducir('NIF') }}</strong> o
          <strong>{{ traducir('Telefono') }}</strong> se busca en <strong>toda la base</strong> (hasta 200 coincidencias; Intro recarga).
          <strong>{{ traducir('Tienda') }}</strong> filtra en pantalla. Doble clic o <strong>{{ traducir('Ficha') }}</strong> abre el detalle.
        </p>
        </div>
      </template>

      <template v-else>
        <div class="sticky-chrome">
          <button type="button" class="btn-volver" @click="volverAlGrid">{{ traducir('← Volver a la rejilla') }}</button>
          <button v-if="desdeEncargo" type="button" class="btn-volver" @click="volverAlEncargo">{{ traducir('Volver al encargo') }}</button>

          <ClienteToolbar
            :puede-crear="puedeCrear"
            :puede-editar="puedeEditar"
            :puede-eliminar="puedeEliminar"
            :puede-guardar="puedeCrear || puedeEditar"
            :modo-edicion="modoEdicion || esNuevo"
            :modo-alta="esNuevo"
            :indice="indiceFicha < 0 ? undefined : indiceFicha"
            :total="totalFicha"
            :loading="guardando"
            :hay-cliente="hayCliente"
            :mostrar-carpeta="mostrarCarpetaCliente"
            @nuevo="onNuevo"
            @modificar="onModificar"
            @borrar="onBorrarFicha"
            @buscar="volverAlGrid"
            @guardar="onGuardarFicha"
            @cancelar="onCancelarFicha"
            @primero="onPrimero"
            @anterior="onAnterior"
            @siguiente="onSiguiente"
            @ultimo="onUltimo"
            @estadistica="onEstadistica"
            @consumo="onConsumo"
            @contactos="onContactos"
            @intereses="onIntereses"
            @direccion="onDireccion"
            @carpeta="onCarpetaCliente"
          />

          <div ref="fichaCamposRoot" class="ficha-campos" @keydown="onFichaCamposEnterNav">
          <div class="ficha-header">
            <label :class="{ 'campo-invalido': camposInvalidos.includes('codigo') }">
              {{ traducir('Codigo *') }}
              <input
                ref="codigoInput"
                v-model="ficha.codigo"
                data-field-key="codigo"
                :readonly="codigoReadOnlyFicha"
                maxlength="9"
                class="codigo-input"
              />
            </label>
            <label
              class="nombre-input"
              :class="{ 'campo-invalido': camposInvalidos.includes('nombre') }"
            >
              {{ traducir('Razon social *') }}
              <input
                v-model="ficha.nombre"
                data-field-key="nombre"
                :readonly="soloLecturaFicha"
                maxlength="50"
              />
            </label>
            <label :class="{ 'campo-invalido': camposInvalidos.includes('nif') }">
              N.I.F. *
              <input
                v-model="ficha.nif"
                data-field-key="nif"
                :readonly="soloLecturaFicha"
                maxlength="16"
                @blur="onBlurCampo('nif', String(ficha.nif ?? ''))"
              />
            </label>
            <label :class="{ 'campo-invalido': camposInvalidos.includes('formaPago') }">
              {{ traducir('Forma pago *') }}
              <select
                v-model="ficha.formaPago"
                data-field-key="formaPago"
                :disabled="soloLecturaFicha"
              >
                <option value="">--</option>
                <option v-for="opt in formasPagoOptions" :key="opt.value" :value="opt.value">
                  {{ opt.label }}
                </option>
              </select>
            </label>
          </div>

          <p v-if="!avisoNif.valido" class="aviso-nif" role="status">
            ⚠ {{ avisoNif.aviso }}
          </p>

          <div class="tabs">
            <button
              v-for="tab in clienteTabs"
              :key="tab.id"
              type="button"
              class="tab"
              :class="{ active: tabActiva === tab.id }"
              @click="tabActiva = tab.id"
            >
              {{ traducir(tab.label) }}
            </button>
            <button
              v-if="ficha.codigo"
              type="button"
              class="tab"
              :class="{ active: tabActiva === 'historial' }"
              @click="tabActiva = 'historial'"
            >
              {{ traducir('Historial') }}
            </button>
          </div>

        <ClienteHistorialPanel
          v-if="tabActiva === 'historial'"
          :codigo-cliente="String(ficha.codigo ?? '')"
        />
        <ClienteTabForm
          v-else
          :sections="tabSeleccionada.sections"
          :model-value="ficha"
          :motor-fidelizacion="motorFidelizacion"
          :readonly="soloLecturaFicha"
          :codigo-read-only="codigoReadOnlyFicha"
          :ocultar-cabecera="true"
          :campos-invalidos="camposInvalidos"
          :mostrar-crear-cuenta-ctb="mostrarCrearCuentaCtb"
          :puede-crear-cuenta-ctb="puedeCrearCuentaCtb"
          :creando-cuenta-ctb="creandoCuentaCtb"
          :puede-sincronizar-cuenta-ctb="puedeSincronizarCuentaCtb"
          :sincronizando-cuenta-ctb="sincronizandoCuentaCtb"
          @update:model-value="actualizarFicha"
          @blur-field="onBlurCampo"
          @crear-cuenta-ctb="onCrearCuentaCtb"
          @sincronizar-cuenta-ctb="onSincronizarCuentaCtb"
        />
          </div>
        </div>
      </template>

      <ClienteInteresesModal
        :open="mostrarIntereses"
        :model-value="String(ficha.interesesComerciales ?? '')"
        :readonly="soloLecturaFicha"
        @update:model-value="onInteresesUpdate"
        @cerrar="mostrarIntereses = false"
      />

      <ClienteDireccionModal
        :open="mostrarDireccion"
        :cliente-codigo="String(ficha.codigo ?? '')"
        :puede-editar="puedeEditar || puedeCrear"
        @cerrar="mostrarDireccion = false"
      />

      <ClienteContactosModal
        :open="mostrarContactos"
        :cliente-codigo="String(ficha.codigo ?? '')"
        :puede-editar="puedeEditar || puedeCrear"
        @cerrar="mostrarContactos = false"
      />

      <ClienteEstadisticaModal
        :open="mostrarEstadistica"
        :cliente-codigo="String(ficha.codigo ?? '')"
        :cliente-nombre="String(ficha.nombre ?? '')"
        :puede-editar="puedeEditar"
        @cerrar="mostrarEstadistica = false"
      />

      <CarpetaCompartidaModal
        :open="modalCarpetaCliente"
        :ruta="rutaCarpetaCliente"
        :titulo="tituloCarpetaCliente"
        :solo-archivos="false"
        @cerrar="modalCarpetaCliente = false"
      />

      <ClienteConsumoModal
        :open="mostrarConsumo"
        :cliente-codigo="String(ficha.codigo ?? '')"
        :cliente-nombre="String(ficha.nombre ?? '')"
        @cerrar="mostrarConsumo = false"
      />

      <ConfirmDialog
        :open="confirmOpen"
        title="Eliminar cliente"
        :message="confirmMessage"
        @confirm="confirmarEliminar"
        @cancel="cancelarEliminar"
      />
      <ConfirmDialog
        :open="avisoModalOpen"
        :title="avisoModalTitulo"
        :message="avisoModalMensaje"
        confirm-label="Aceptar"
        :danger="false"
        hide-cancel
        @confirm="cerrarAvisoModal"
        @cancel="cerrarAvisoModal"
      />

      <EsperaModal
        :open="guardando"
        titulo="Guardando cliente"
        mensaje="Enviando datos al servidor…"
      />
    </template>
  </section>
</template>

<style scoped>
.clientes-view h2 {
  margin: 0 0 0.75rem;
}

.toolbar {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
  align-items: center;
  padding: 0.5rem;
  background: linear-gradient(180deg, #f8fafc 0%, #e5e7eb 100%);
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  margin-bottom: 0.5rem;
}

.toolbar-spacer {
  flex: 1;
}

.tool-btn {
  padding: 0.35rem 0.75rem;
  border: 1px solid #94a3b8;
  border-radius: 8px;
  background: #fff;
  font-size: 0.8rem;
  cursor: pointer;
}

.tool-btn.primary {
  background: #2563eb;
  border-color: #1d4ed8;
  color: #fff;
}

.tool-btn.danger {
  color: #b91c1c;
  border-color: #fecaca;
}

.tool-btn:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}

.btn-volver {
  margin-bottom: 0.5rem;
  padding: 0.3rem 0.65rem;
  border: 1px solid #94a3b8;
  border-radius: 6px;
  background: #fff;
  cursor: pointer;
  font-size: 0.8rem;
}

.ficha-header {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem 0.75rem;
  align-items: end;
  padding: 0.45rem 0.65rem;
  background: #fff;
  border: 1px solid #c5cdd8;
  border-bottom: none;
  border-radius: 8px 8px 0 0;
  max-width: 1100px;
}

.ficha-header label {
  display: grid;
  gap: 0.15rem;
  font-size: 0.78rem;
}

.codigo-input {
  width: 8rem;
}

.nombre-input {
  flex: 1;
  min-width: 220px;
}
.ficha-header select {
  min-width: 11rem;
}

.ficha-header input,
.ficha-header select {
  padding: 0.2rem 0.35rem;
  border: 1px solid #94a3b8;
  border-radius: 3px;
  font-size: 0.8rem;
}

.campo-invalido {
  color: #b91c1c;
  font-weight: 600;
}

.campo-invalido input {
  border-color: #ef4444;
  background: #fef2f2;
}

.tabs {
  display: flex;
  flex-wrap: wrap;
  gap: 0.15rem;
  padding: 0.25rem 0.35rem 0;
  background: #fff;
  border-left: 1px solid #c5cdd8;
  border-right: 1px solid #c5cdd8;
  max-width: 1100px;
}

.tab {
  border: 1px solid #94a3b8;
  border-bottom: none;
  border-radius: 4px 4px 0 0;
  background: #e8edf2;
  padding: 0.3rem 0.6rem;
  font-size: 0.78rem;
  cursor: pointer;
}

.tab.active {
  background: #f8fafc;
  font-weight: 600;
}

.msg {
  color: #047857;
}

.msg-wait {
  color: #b45309;
  font-weight: 600;
}

.error {
  color: #b91c1c;
  font-weight: 600;
}

.hint {
  margin: 0.5rem 0 0;
  font-size: 0.8rem;
  color: #64748b;
}

@media print {
  .toolbar,
  .hint,
  .btn-volver,
  h2 {
    display: none;
  }
}
.aviso-nif {
  margin: 0.35rem 0 0.5rem;
  padding: 0.45rem 0.75rem;
  border-radius: 6px;
  border: 1px solid #f59e0b;
  background: #fffbeb;
  color: #92400e;
  font-size: 0.85rem;
  line-height: 1.35;
}
</style>
