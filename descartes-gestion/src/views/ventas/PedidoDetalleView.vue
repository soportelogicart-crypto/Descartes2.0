<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed, nextTick, onActivated, onDeactivated, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { api } from '@/api/client'
import {
  actualizarPagoPedido,
  actualizarPedido,
  convertirPedidoAVenta,
  crearPagoPedido,
  crearPedido,
  eliminarPagoPedido,
  listarPagosPedido,
  marcarPedidoImpreso,
  obtenerPedido,
  reservarPedido,
  type PagosACuentaRespuesta,
} from '@/api/ventas'
import { resolverArticulo } from '@/api/articulos'
import { createBarcodeScanWatcher } from '@/composables/useBarcodeScanWatcher'
import type { PedidoDetalle, PedidoLinea, PedidoResumen } from '@/types/ventas'
import { lookupCodigoPostal } from '@/composables/useCodigoPostalLookup'
import { extractApiError } from '@/composables/useMantenimiento'
import { usePermisos } from '@/composables/usePermisos'
import { usePuestoContextoStore } from '@/stores/puestoContexto'
import { usePedidosBusquedaStore } from '@/stores/pedidosBusqueda'
import {
  preciosAfectadosPorTarifa,
  type ModoImpresionPrecios,
  type PrepImpresionA4,
} from '@/composables/impresionDocumentoA4Shared'
import {
  imprimirA4PedidoCliente,
  prepararImpresionPedidoCliente,
} from '@/composables/useImpresionPedidoCliente'
import VentaToolbar from '@/components/ventas/VentaToolbar.vue'
import VentaImpresionA4Modal from '@/components/ventas/VentaImpresionA4Modal.vue'
import VentaVistaPreviewHtml from '@/components/ventas/VentaVistaPreviewHtml.vue'
import EntidadBuscarModal from '@/components/common/EntidadBuscarModal.vue'
import EntidadLookupField from '@/components/common/EntidadLookupField.vue'
import ConfirmDialog from '@/components/common/ConfirmDialog.vue'
import OpcionesImpresionModal from '@/components/common/OpcionesImpresionModal.vue'
import DecimalInput from '@/components/common/DecimalInput.vue'
import PagosACuentaPanel from '@/components/ventas/PagosACuentaPanel.vue'
import ClienteCreditoPanel from '@/components/ventas/ClienteCreditoPanel.vue'
import AseguradoraSelect from '@/components/common/AseguradoraSelect.vue'
import { useClienteContextoDocumento } from '@/composables/useClienteContextoDocumento'
import { confirmarArticuloSinPrecio } from '@/utils/articuloSinPrecio'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const { puede } = usePermisos()
const puedeCrear = computed(() => puede('ventas-pedidos', 'crear'))
const puedeEditar = computed(() => puede('ventas-pedidos', 'editar'))
const puestoContexto = usePuestoContextoStore()
const a4Open = ref(false)
const a4Prep = ref<PrepImpresionA4 | null>(null)
const a4Imprimiendo = ref(false)
const previewAbierta = ref(false)
const previewHtml = ref('')
const previewError = ref('')
const opcionesImpresionOpen = ref(false)
let resolverModoImpresion: ((modo: ModoImpresionPrecios | null) => void) | null = null
const a4ModalRef = ref<{ capturarHtmlFolio: () => Promise<string> } | null>(null)
const busqueda = usePedidosBusquedaStore()

/**
 * KeepAlive cachea esta vista por fullPath. Al ir al listado, useRoute() sigue
 * actualizándose en la instancia cacheada; hay que ignorar esos cambios o se
 * pinta "Pedido no válido" y al volver a Nuevo/ficha queda roto.
 */
const pathInstancia = route.fullPath

const loading = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)
const msg = ref<string | null>(null)
const detalle = ref<PedidoDetalle | null>(null)
const editando = ref(false)
/** Como en ventas: flag local, no solo route.name (más fiable al montar). */
const esNuevo = ref(false)
/** Flujo legacy: tienda → reservar nº → buscar cliente → líneas */
const pasoAlta = ref<'tienda' | 'cliente' | 'listo'>('listo')
const buscarClienteOpen = ref(false)
const clienteBusquedaInicial = ref('')
const omitirProximaCarga = ref(false)
const buscarArticuloOpen = ref(false)
const buscarVendedorOpen = ref(false)
const confirmConvertirOpen = ref(false)
const confirmConvertirPendiente = ref(false)
/** Empresa que emite el albarán: por defecto la del pedido; puede ser otra. */
const empresaEmisora = ref('')
const ventaCreadaOpen = ref(false)
const ventaCreadaRef = ref<{ empresa: string; tipo: string; albaran: number } | null>(null)
const pagosACuenta = ref<PagosACuentaRespuesta | null>(null)
const pagosError = ref<string | null>(null)
const pagosOcupado = ref(false)
const lineaArticuloIdx = ref(0)
const articuloBusquedaInicial = ref('')
const articuloInputRefs = ref<HTMLInputElement[]>([])
const tiendas = ref<{ value: string; label: string }[]>([])
const tiendaSelect = ref<HTMLSelectElement | null>(null)
const clienteInput = ref<HTMLInputElement | null>(null)
const lineasEl = ref<HTMLElement | null>(null)
const cabeceraExpandida = ref(false)
const pestanaCabecera = ref<'datos' | 'comisiones'>('datos')
const pedidoNum = ref<number | null>(null)
const nifVista = ref('')
const razonVista = ref('')
const vendedorNombre = ref('')
const proveedorComisionNombre = ref('')
const trabajadorComisionNombre1 = ref('')
const trabajadorComisionNombre2 = ref('')
let hidratandoComisiones = false
let trabajadorComisionPrev1 = ''
let trabajadorComisionPrev2 = ''

function esEstaInstanciaActiva(): boolean {
  return route.fullPath === pathInstancia
}

const editForm = ref({
  empresa: '',
  cliente: '',
  aseguradoraCodigo: null as string | null,
  puesto: '',
  vendedor: '',
  suPedido: '',
  marcaEtiqueta: '',
  email: '',
  transporte: '',
  direccionEnvio: '',
  codigoPostalEnvio: '',
  poblacionEnvio: '',
  provinciaEnvio: '',
  paisEnvio: '',
  observaciones: '',
  proveedorComision: '',
  importeComisionProveedor: null as number | null,
  trabajadorComision1: '',
  pjeComision1: null as number | null,
  trabajadorComision2: '',
  pjeComision2: null as number | null,
  lineas: [] as PedidoLinea[],
})

/** Crédito del cliente elegido; se actualiza al cambiar de cliente. La aseguradora ya guardada no se toca. */
const { contexto: contextoCliente, cargando: cargandoContexto } = useClienteContextoDocumento(
  computed(() => editForm.value.empresa),
  computed(() => editForm.value.cliente)
)

const indice = computed(() => {
  if (!detalle.value || esNuevo.value) return -1
  return busqueda.indiceDe(detalle.value)
})

const totalNav = computed(() => busqueda.items.length)

function esRutaNuevoPedido(): boolean {
  if (route.name === 'ventas-pedidos-nuevo') return true
  const path = (route.path || '').replace(/\/+$/, '')
  return path.endsWith('/ventas/pedidos/nuevo')
}

let lineaClaveSeq = 1
function claveLinea() {
  return `pl${lineaClaveSeq++}`
}

function lineaVacia(): PedidoLinea {
  return {
    clave: claveLinea(),
    nroLin: 0,
    articulo: '',
    descripcion: null,
    cantidadPedida: 1,
    cantidadServida: 0,
    cantidadAServir: 0,
    pendiente: 1,
    precio: 0,
    pjeDto: 0,
    importe: 0,
    zona: null,
    loteVenta: null,
    anotacion: '',
    transportista: '',
  }
}

function esLineaComentario(l: PedidoLinea | null | undefined): boolean {
  return String(l?.articulo ?? '').trim().toUpperCase() === 'NO'
}

function marcarLineaComentario(l: PedidoLinea) {
  l.articulo = 'NO'
  l.cantidadPedida = 0
  l.cantidadServida = 0
  l.cantidadAServir = 0
  l.pendiente = 0
  l.precio = 0
  l.pjeDto = 0
  l.importe = 0
}

function tieneLineasArticulo() {
  return editForm.value.lineas.some(
    (l) => String(l.articulo ?? '').trim() !== '' && !esLineaComentario(l)
  )
}

const puedeModificarPedido = computed(
  () => !!detalle.value?.editable && (puedeEditar.value || puedeCrear.value)
)

async function cargarTiendas() {
  try {
    const { data } = await api.get('/api/mantenimiento/tiendas', {
      params: { activo: true, pageSize: 200 },
    })
    tiendas.value = (data.items ?? []).map((t: { codigo: string; nombre: string }) => ({
      value: String(t.codigo).trim(),
      label: `${String(t.codigo).trim()} - ${t.nombre}`,
    }))
  } catch {
    tiendas.value = []
  }
}

function cargarEnForm(d: PedidoDetalle) {
  pedidoNum.value = d.pedido
  nifVista.value = d.nif ?? ''
  razonVista.value = d.razonSocial ?? ''
  hidratandoComisiones = true
  editForm.value = {
    empresa: d.empresa,
    cliente: d.cliente ?? '',
    aseguradoraCodigo: d.aseguradoraCodigo ?? null,
    puesto: d.puesto ?? '',
    vendedor: d.vendedor ?? '',
    suPedido: d.suPedido ?? '',
    marcaEtiqueta: d.marcaEtiqueta ?? '',
    email: d.email ?? '',
    transporte: d.transporte ?? '',
    direccionEnvio: d.direccionEnvio ?? '',
    codigoPostalEnvio: d.codigoPostalEnvio ?? '',
    poblacionEnvio: d.poblacionEnvio ?? '',
    provinciaEnvio: d.provinciaEnvio ?? '',
    paisEnvio: d.paisEnvio ?? '',
    observaciones: d.observaciones ?? '',
    proveedorComision: d.proveedorComision ?? '',
    importeComisionProveedor: Number(d.importeComisionProveedor) > 0 ? Number(d.importeComisionProveedor) : null,
    trabajadorComision1: d.trabajadorComision1 ?? '',
    pjeComision1: Number(d.pjeComision1) > 0 ? Number(d.pjeComision1) : null,
    trabajadorComision2: d.trabajadorComision2 ?? '',
    pjeComision2: Number(d.pjeComision2) > 0 ? Number(d.pjeComision2) : null,
    lineas: (d.lineas.length ? d.lineas : [lineaVacia()]).map((l) => ({
      ...l,
      clave: l.clave || claveLinea(),
      cantidadServida: Number(l.cantidadServida) || 0,
      cantidadAServir: Number(l.cantidadAServir) || 0,
      pendiente: Number(l.pendiente) || 0,
      pjeDto: Number(l.pjeDto) || 0,
    })),
  }
  void resolverNombreVendedor(editForm.value.vendedor)
  trabajadorComisionPrev1 = editForm.value.trabajadorComision1.trim()
  trabajadorComisionPrev2 = editForm.value.trabajadorComision2.trim()
  void resolverNombreComision('proveedores', editForm.value.proveedorComision, proveedorComisionNombre)
  void resolverNombreComision('trabajadores', editForm.value.trabajadorComision1, trabajadorComisionNombre1)
  void resolverNombreComision('trabajadores', editForm.value.trabajadorComision2, trabajadorComisionNombre2)
  void nextTick(() => {
    hidratandoComisiones = false
  })
}

function onProveedorComision(codigo: string) {
  if (!hidratandoComisiones && !codigo.trim()) editForm.value.importeComisionProveedor = null
  void resolverNombreComision('proveedores', codigo, proveedorComisionNombre)
}

async function resolverNombreComision(
  entidad: 'proveedores' | 'trabajadores',
  codigo: string,
  destino: { value: string }
) {
  const c = String(codigo ?? '').trim()
  if (!c) {
    destino.value = ''
    return
  }
  try {
    const { data } = await api.get(`/api/mantenimiento/${entidad}/${encodeURIComponent(c)}`)
    destino.value = String(data.nombre ?? data.razonSocial ?? data.descripcion ?? '').trim()
  } catch {
    destino.value = ''
  }
}

async function alElegirTrabajador(slot: 1 | 2, codigo: string) {
  if (hidratandoComisiones) return
  const pjeKey = slot === 1 ? 'pjeComision1' : 'pjeComision2'
  const nombre = slot === 1 ? trabajadorComisionNombre1 : trabajadorComisionNombre2
  const previo = slot === 1 ? trabajadorComisionPrev1 : trabajadorComisionPrev2
  const c = String(codigo ?? '').trim()
  if (c === previo) return
  if (slot === 1) trabajadorComisionPrev1 = c
  else trabajadorComisionPrev2 = c
  if (!c) {
    editForm.value[pjeKey] = null
    nombre.value = ''
    return
  }
  try {
    const { data } = await api.get(`/api/mantenimiento/trabajadores/${encodeURIComponent(c)}`)
    nombre.value = String(data.nombre ?? data.descripcion ?? '').trim()
    const defecto = Number(data.comision) || 0
    if (defecto > 0) editForm.value[pjeKey] = defecto
    else if (!(Number(editForm.value[pjeKey]) > 0)) editForm.value[pjeKey] = null
  } catch {
    nombre.value = ''
  }
}

function importeComisionTrabajador(pje: number | null): number | null {
  const porcentaje = Number(pje) || 0
  const total = importe.value
  if (porcentaje <= 0 || total <= 0) return porcentaje > 0 ? 0 : null
  return Math.round(total * porcentaje) / 100
}

function fijarImporteComisionTrabajador(slot: 1 | 2, valor: number | null) {
  const pjeKey = slot === 1 ? 'pjeComision1' : 'pjeComision2'
  const total = importe.value
  const cantidad = Number(valor) || 0
  if (total <= 0 || cantidad <= 0) {
    if (cantidad <= 0) editForm.value[pjeKey] = null
    return
  }
  editForm.value[pjeKey] = Math.round((cantidad / total) * 100 * 10000) / 10000
}

async function resolverNombreVendedor(codigo: string) {
  const c = String(codigo ?? '').trim()
  if (!c) {
    vendedorNombre.value = ''
    return
  }
  try {
    const { data } = await api.get(`/api/mantenimiento/trabajadores/${encodeURIComponent(c)}`)
    vendedorNombre.value = String(data.nombre ?? data.descripcion ?? '').trim()
  } catch {
    vendedorNombre.value = ''
  }
}

async function focusTienda() {
  await nextTick()
  tiendaSelect.value?.focus()
}

function prepararNuevo() {
  error.value = null
  detalle.value = null
  esNuevo.value = true
  editando.value = true
  pasoAlta.value = 'tienda'
  buscarClienteOpen.value = false
  buscarArticuloOpen.value = false
  omitirProximaCarga.value = false
  pedidoNum.value = null
  nifVista.value = ''
  razonVista.value = ''
  vendedorNombre.value = puestoContexto.vendedorNombre || ''
  proveedorComisionNombre.value = ''
  trabajadorComisionNombre1.value = ''
  trabajadorComisionNombre2.value = ''
  buscarVendedorOpen.value = false
  editForm.value = {
    empresa: String(puestoContexto.empresaCodigo || '').trim(),
    cliente: '',
    aseguradoraCodigo: null,
    puesto: puestoContexto.puestoCodigo || '',
    vendedor: puestoContexto.vendedorCodigo || '',
    suPedido: '',
    marcaEtiqueta: '',
    email: '',
    transporte: '',
    direccionEnvio: '',
    codigoPostalEnvio: '',
    poblacionEnvio: '',
    provinciaEnvio: '',
    paisEnvio: 'España',
    observaciones: '',
    proveedorComision: '',
    importeComisionProveedor: null,
    trabajadorComision1: '',
    pjeComision1: null,
    trabajadorComision2: '',
    pjeComision2: null,
    lineas: [lineaVacia()],
  }
  msg.value = 'Elija la tienda y pulse Intro para reservar el número de pedido'
  void cargarTiendas().then(() => focusTienda())
  void puestoContexto.cargarVendedorPuesto().then(() => {
    if (puestoContexto.puestoAviso) {
      error.value = puestoContexto.puestoAviso
    }
    if (editForm.value.vendedor) {
      if (!vendedorNombre.value) void resolverNombreVendedor(editForm.value.vendedor)
      return
    }
    const v = (puestoContexto.vendedorCodigo || '').trim()
    if (!v) return
    editForm.value.vendedor = v
    vendedorNombre.value = puestoContexto.vendedorNombre || ''
  })
}

async function cargar() {
  // No tocar estado si esta instancia está cacheada (KeepAlive) y la ruta ya no es suya.
  if (!esEstaInstanciaActiva()) return

  if (esRutaNuevoPedido()) {
    // Reentrada KeepAlive: no borrar el borrador si ya estamos en alta.
    if (!esNuevo.value) {
      prepararNuevo()
    } else {
      error.value = null
    }
    return
  }

  if (omitirProximaCarga.value) {
    omitirProximaCarga.value = false
    esNuevo.value = false
    editando.value = true
    pasoAlta.value = 'listo'
    if (!editForm.value.lineas.length) editForm.value.lineas = [lineaVacia()]
    msg.value = 'Introduzca artículos y pulse Grabar'
    return
  }

  const empresa = String(route.params.empresa ?? '').trim()
  const pedido = Number(route.params.pedido)
  if (!empresa || !Number.isFinite(pedido) || pedido <= 0) {
    if (String(route.params.empresa ?? '') === 'nuevo' || route.path.includes('/pedidos/nuevo')) {
      if (!esNuevo.value) prepararNuevo()
      return
    }
    error.value = 'Pedido no válido'
    detalle.value = null
    esNuevo.value = false
    return
  }

  loading.value = true
  error.value = null
  msg.value = null
  editando.value = false
  esNuevo.value = false
  pasoAlta.value = 'listo'
  try {
    detalle.value = await obtenerPedido(empresa, pedido)
    void cargarPagosPedido(detalle.value)
    cargarEnForm(detalle.value)
    const forzarEdicion = busqueda.consumirAbrirEnEdicion({
      empresa: detalle.value.empresa,
      pedido: detalle.value.pedido,
    })
    // Tras alta de cabecera el layout remonta la vista (:key=path) y hay que reentrar en edicion.
    editando.value = forzarEdicion && !!detalle.value.editable
    if (editando.value) {
      if (!editForm.value.lineas.length) editForm.value.lineas = [lineaVacia()]
      msg.value = 'Introduzca artículos y pulse Grabar'
      await focusArticuloLinea(0)
    } else if (
      detalle.value.editable &&
      !(puedeEditar.value || puedeCrear.value)
    ) {
      msg.value = null
    } else if (detalle.value.editable && !tieneLineasArticulo()) {
      msg.value = 'Pedido sin líneas. Pulse Modificar para añadir artículos'
    }
  } catch (e: unknown) {
    error.value = extractApiError(e, 'No se pudo cargar el pedido')
    detalle.value = null
  } finally {
    loading.value = false
  }
}

function irA(p: PedidoResumen) {
  router.replace(`/ventas/pedidos/${encodeURIComponent(p.empresa)}/${p.pedido}`)
}

function onNuevo() {
  if (esRutaNuevoPedido()) {
    prepararNuevo()
    return
  }
  void router.push('/ventas/pedidos/nuevo')
}

async function onIntroCabecera() {
  if (!esNuevo.value || loading.value || saving.value) return
  error.value = null

  if (pasoAlta.value === 'tienda') {
    if (!editForm.value.empresa.trim()) {
      error.value = 'Seleccione la tienda'
      return
    }
    if (!puedeCrear.value) {
      error.value = 'No tiene permiso para crear pedidos'
      return
    }
    loading.value = true
    try {
      const reserva = await reservarPedido({
        empresa: editForm.value.empresa.trim(),
        puesto: editForm.value.puesto || puestoContexto.puestoCodigo || undefined,
      })
      pedidoNum.value = reserva.pedido
      editForm.value.puesto = reserva.puesto || editForm.value.puesto
      editForm.value.vendedor = reserva.vendedor || editForm.value.vendedor
      void resolverNombreVendedor(editForm.value.vendedor)
      pasoAlta.value = 'cliente'
      msg.value = `Pedido ${reserva.pedido} reservado. Pulse Intro o Buscar para elegir cliente`
      await nextTick()
      clienteInput.value?.focus()
      clienteInput.value?.select()
    } catch (e: unknown) {
      error.value = extractApiError(e, 'No se pudo reservar el número de pedido')
    } finally {
      loading.value = false
    }
    return
  }

  if (pasoAlta.value === 'cliente') {
    abrirBuscarCliente(editForm.value.cliente)
  }
}

function abrirBuscarCliente(texto = '') {
  clienteBusquedaInicial.value = texto.trim()
  buscarClienteOpen.value = true
}

function onClienteKeydown(e: KeyboardEvent) {
  if (!clienteEditable.value) return
  if (e.key === 'F4') {
    e.preventDefault()
    e.stopPropagation()
    abrirBuscarCliente(editForm.value.cliente)
    return
  }
  if (e.key !== 'Enter' && e.key !== 'NumpadEnter') return
  e.preventDefault()
  e.stopPropagation()
  void resolverClienteEscrito()
}

async function resolverClienteEscrito() {
  const texto = editForm.value.cliente.trim()
  if (!texto) {
    abrirBuscarCliente('')
    return
  }
  try {
    const { data: cli } = await api.get(
      `/api/mantenimiento/clientes/${encodeURIComponent(texto)}`
    )
    await onClienteSeleccionado({
      codigo: String(cli.codigo ?? texto).trim(),
      etiqueta: String(cli.nombre ?? cli.razonSocial ?? '').trim(),
    })
    return
  } catch {
    /* el texto no es un código exacto: buscar por nombre o número */
  }
  try {
    const { data } = await api.get('/api/mantenimiento/clientes', {
      params: { q: texto, page: 1, pageSize: 20 },
    })
    const items = (data.items ?? []) as { codigo?: string; nombre?: string; razonSocial?: string }[]
    if (items.length === 1) {
      const codigo = String(items[0].codigo ?? '').trim()
      if (codigo) {
        await onClienteSeleccionado({
          codigo,
          etiqueta: String(items[0].nombre ?? items[0].razonSocial ?? '').trim(),
        })
        return
      }
    }
    abrirBuscarCliente(texto)
  } catch (e: unknown) {
    error.value = extractApiError(e, 'No se pudo buscar el cliente')
  }
}

function onKeyEnter(e: KeyboardEvent) {
  if (!esNuevo.value || pasoAlta.value === 'listo') return
  if (buscarClienteOpen.value || buscarArticuloOpen.value || buscarVendedorOpen.value) return
  const t = e.target
  if (t instanceof HTMLTextAreaElement) return
  if (t instanceof HTMLElement && (t.closest('.lineas') || t.closest('.cliente-field'))) return
  e.preventDefault()
  void onIntroCabecera()
}

function setArticuloInputRef(el: unknown, index: number) {
  if (el instanceof HTMLInputElement) {
    articuloInputRefs.value[index] = el
  }
}

async function focusArticuloLinea(index = 0) {
  await nextTick()
  const el = articuloInputRefs.value[index]
  if (el) {
    el.focus()
    el.select()
  }
}

type PedidoLineaCampo =
  | 'articulo'
  | 'descripcion'
  | 'anotacion'
  | 'transportista'
  | 'zona'
  | 'lote'
  | 'cantidadPedida'
  | 'cantidadAServir'
  | 'precio'
  | 'pjeDto'
const PEDIDO_INTRO_CAMPOS: PedidoLineaCampo[] = ['descripcion', 'cantidadPedida', 'precio', 'pjeDto']
const PEDIDO_CAMPOS: PedidoLineaCampo[] = [
  'articulo',
  'descripcion',
  'anotacion',
  'transportista',
  'zona',
  'lote',
  'cantidadPedida',
  'cantidadAServir',
  'precio',
  'pjeDto',
]

function campoLineaDesdeTarget(target: HTMLElement): PedidoLineaCampo | null {
  if (target.closest('.celda-articulo')) return 'articulo'
  const field = target.closest('td[data-linea-field]')?.getAttribute('data-linea-field')
  if (!field || !PEDIDO_CAMPOS.includes(field as PedidoLineaCampo)) return null
  return field as PedidoLineaCampo
}

function focusLineaCampo(idx: number, field: PedidoLineaCampo) {
  void nextTick(() => {
    const row = (lineasEl.value ?? document).querySelector(`tr[data-linea-idx="${idx}"]`)
    if (!row) return
    if (field === 'articulo') {
      const el = row.querySelector<HTMLInputElement>('.celda-articulo input')
      if (el && !el.disabled) {
        el.focus()
        el.select()
      }
      return
    }
    const td = row.querySelector(`td[data-linea-field="${field}"]`)
    const el = td?.querySelector('input')
    if (el && !el.disabled && !el.readOnly) {
      el.focus()
      el.select()
    }
  })
}

function enfocarTrasArticulo(index: number) {
  const linea = editForm.value.lineas[index]
  if (!linea) return
  if (!String(linea.descripcion ?? '').trim()) {
    focusLineaCampo(index, 'descripcion')
  } else {
    focusLineaCampo(index, 'cantidadPedida')
  }
}

async function avanzarSiguienteLinea(idx: number) {
  if (idx >= editForm.value.lineas.length - 1) {
    editForm.value.lineas.push(lineaVacia())
  }
  await nextTick()
  focusLineaCampo(idx + 1, 'articulo')
}

function onLineasKeydown(e: KeyboardEvent) {
  if (!editando.value) return
  const target = e.target
  if (!(target instanceof HTMLInputElement) || target.disabled || target.readOnly) return
  const row = target.closest('tr[data-linea-idx]')
  if (!row) return
  const idx = Number(row.getAttribute('data-linea-idx'))
  if (!Number.isFinite(idx)) return
  const field = campoLineaDesdeTarget(target)
  if (!field) return

  if (e.key === 'ArrowUp' || e.key === 'ArrowDown') {
    const destino = e.key === 'ArrowUp' ? idx - 1 : idx + 1
    if (destino < 0 || destino >= editForm.value.lineas.length) return
    e.preventDefault()
    e.stopPropagation()
    focusLineaCampo(destino, field)
    return
  }

  if (e.key !== 'Enter' && e.key !== 'NumpadEnter') return
  if (field === 'articulo' || !PEDIDO_INTRO_CAMPOS.includes(field)) return
  e.preventDefault()
  e.stopPropagation()
  const pos = PEDIDO_INTRO_CAMPOS.indexOf(field)
  if (pos < PEDIDO_INTRO_CAMPOS.length - 1) {
    focusLineaCampo(idx, PEDIDO_INTRO_CAMPOS[pos + 1])
    return
  }
  void avanzarSiguienteLinea(idx)
}

function precioSegunTarifa(art: Record<string, unknown>): number {
  const raw = art.precioVen1 ?? art.precioVenta ?? art.pvp ?? art.precio ?? 0
  return Number(raw) || 0
}

function abrirBuscarArticulo(index: number) {
  if (!editando.value) {
    if (!puedeModificarPedido.value) return
    empezarEditar()
  }
  if (!editando.value) return
  lineaArticuloIdx.value = index
  articuloBusquedaInicial.value = String(editForm.value.lineas[index]?.articulo ?? '').trim()
  buscarArticuloOpen.value = true
}

async function aplicarArticuloEnLinea(
  index: number,
  art: Record<string, unknown>,
  fallbackCodigo: string
) {
  const linea = editForm.value.lineas[index]
  if (!linea) return
  const codigo = String(art.codigo ?? fallbackCodigo).trim()
  const precio = precioSegunTarifa(art)
  if (!(precio > 0) && !confirmarArticuloSinPrecio({ codigo, descripcion: String(art.descripcion ?? '') }, 1)) {
    return
  }
  linea.articulo = codigo
  linea.descripcion = String(art.descripcion ?? '').trim()
  linea.precio = precio
  if (!linea.cantidadPedida) linea.cantidadPedida = 1
  let pjeIva = Number(linea.pjeIva) > 0 ? Number(linea.pjeIva) : 0
  const impuestoCodigo = String(art.impuestoCodigo ?? '').trim()
  if (impuestoCodigo) {
    try {
      const { data: imp } = await api.get(
        `/api/mantenimiento/impuestos/${encodeURIComponent(impuestoCodigo)}`
      )
      const pct = Number(imp.porcentajeIVA ?? imp.pjeIva ?? 0)
      if (pct > 0) pjeIva = pct
    } catch {
      /* mantener */
    }
  }
  if (pjeIva > 0) linea.pjeIva = pjeIva
  if (index === editForm.value.lineas.length - 1) {
    editForm.value.lineas.push(lineaVacia())
  }
  enfocarTrasArticulo(index)
}

async function onArticuloSeleccionado(sel: { codigo: string; etiqueta: string }) {
  buscarArticuloOpen.value = false
  const idx = lineaArticuloIdx.value
  try {
    const { data: art } = await api.get(
      `/api/mantenimiento/articulos/${encodeURIComponent(sel.codigo)}`
    )
    await aplicarArticuloEnLinea(idx, art as Record<string, unknown>, sel.codigo)
  } catch {
    const linea = editForm.value.lineas[idx]
    if (!linea) return
    linea.articulo = sel.codigo
    linea.descripcion = sel.etiqueta
    if (idx === editForm.value.lineas.length - 1) {
      editForm.value.lineas.push(lineaVacia())
    }
    enfocarTrasArticulo(idx)
  }
}

async function onArticuloKeydown(e: KeyboardEvent, index: number) {
  if (!editando.value) {
    if (!puedeModificarPedido.value) return
    empezarEditar()
  }
  if (!editando.value) return
  if (e.key === 'F4') {
    e.preventDefault()
    e.stopPropagation()
    barcodeWatcher.cancel()
    abrirBuscarArticulo(index)
    return
  }
  if (e.key !== 'Enter' && e.key !== 'NumpadEnter') return
  e.preventDefault()
  e.stopPropagation()
  barcodeWatcher.cancel()
  const linea = editForm.value.lineas[index]
  const codigo = String(linea?.articulo ?? '').trim()
  if (linea && codigo.toUpperCase() === 'NO') {
    marcarLineaComentario(linea)
    focusLineaCampo(index, 'descripcion')
    return
  }
  if (codigo && String(linea?.descripcion ?? '').trim()) {
    focusLineaCampo(index, 'cantidadPedida')
    return
  }
  await resolverArticuloEnLinea(index, codigo)
}

let barcodeLineaIdx = 0
const barcodeWatcher = createBarcodeScanWatcher(async (codigo) => {
  if (!editando.value) return
  await resolverArticuloEnLinea(barcodeLineaIdx, codigo)
})

async function resolverArticuloEnLinea(index: number, codigo: string) {
  const q = String(codigo ?? '').trim()
  const linea = editForm.value.lineas[index]
  if (linea && q.toUpperCase() === 'NO') {
    marcarLineaComentario(linea)
    focusLineaCampo(index, 'descripcion')
    return
  }
  if (!q) {
    abrirBuscarArticulo(index)
    return
  }
  try {
    const art = await resolverArticulo(q)
    await aplicarArticuloEnLinea(index, art, art.codigo)
    const linea = editForm.value.lineas[index]
    if (linea && art.unidadesPaquete > 1 && (!linea.cantidadPedida || linea.cantidadPedida === 1)) {
      linea.cantidadPedida = art.unidadesPaquete
    }
  } catch {
    abrirBuscarArticulo(index)
  }
}

function onArticuloInput(index: number) {
  if (!editando.value) return
  barcodeLineaIdx = index
  barcodeWatcher.onInput(String(editForm.value.lineas[index]?.articulo ?? ''))
}

function abrirBuscarVendedor() {
  if (!editando.value) return
  buscarVendedorOpen.value = true
}

function onVendedorSeleccionado(sel: { codigo: string; etiqueta: string }) {
  buscarVendedorOpen.value = false
  editForm.value.vendedor = sel.codigo
  vendedorNombre.value = sel.etiqueta
}

async function onVendedorKeydown(e: KeyboardEvent) {
  if (!editando.value) return
  if (e.key === 'F4') {
    e.preventDefault()
    abrirBuscarVendedor()
    return
  }
  if (e.key !== 'Enter') return
  e.preventDefault()
  const codigo = editForm.value.vendedor.trim()
  if (!codigo) {
    abrirBuscarVendedor()
    return
  }
  await resolverNombreVendedor(codigo)
  if (!vendedorNombre.value) {
    abrirBuscarVendedor()
  }
}

function aplicarClienteEnForm(cli: Record<string, unknown>, sel: { codigo: string; etiqueta: string }) {
  const codigo = String(cli.codigo ?? sel.codigo).trim()
  const razon = String(cli.nombre ?? cli.razonSocial ?? sel.etiqueta ?? '').trim()
  editForm.value.cliente = codigo
  nifVista.value = cli.nif != null ? String(cli.nif) : ''
  razonVista.value = razon
  editForm.value.direccionEnvio = String(cli.direccionEnvio || cli.direccion || '')
  editForm.value.poblacionEnvio = String(cli.poblacionEnvio || cli.poblacion || '')
  editForm.value.codigoPostalEnvio = String(cli.codigoPostalEnvio || cli.codigoPostal || '')
  editForm.value.provinciaEnvio = String(cli.provinciaEnvio || cli.provincia || '')
  editForm.value.paisEnvio = String(cli.paisEnvio || cli.pais || 'España')
  editForm.value.email = cli.email != null ? String(cli.email) : ''
  editForm.value.transporte = String(cli.transportista ?? cli.transporte ?? '').trim()
  return { codigo, razon }
}

async function onClienteSeleccionado(sel: { codigo: string; etiqueta: string }) {
  buscarClienteOpen.value = false
  if (esNuevo.value && !puedeCrear.value) {
    error.value = 'No tiene permiso para crear pedidos'
    return
  }
  if (!editForm.value.empresa.trim() || !pedidoNum.value) {
    error.value = 'Reserve primero el número de pedido (tienda + Intro)'
    pasoAlta.value = 'tienda'
    return
  }

  loading.value = true
  error.value = null
  try {
    const { data: cli } = await api.get(
      `/api/mantenimiento/clientes/${encodeURIComponent(sel.codigo)}`
    )
    const { codigo, razon } = aplicarClienteEnForm(cli as Record<string, unknown>, sel)
    if (!esNuevo.value) {
      msg.value = `Cliente ${codigo} — ${razon}. Pulse Grabar para guardarlo.`
      return
    }

    const created = await crearPedido({
      empresa: editForm.value.empresa.trim(),
      pedido: pedidoNum.value,
      cliente: codigo,
      razonSocial: razon,
      nif: nifVista.value,
      puesto: editForm.value.puesto || undefined,
      vendedor: editForm.value.vendedor || undefined,
      email: editForm.value.email || undefined,
      transporte: editForm.value.transporte || undefined,
      direccionEnvio: editForm.value.direccionEnvio || undefined,
      codigoPostalEnvio: editForm.value.codigoPostalEnvio || undefined,
      poblacionEnvio: editForm.value.poblacionEnvio || undefined,
      provinciaEnvio: editForm.value.provinciaEnvio || undefined,
      paisEnvio: editForm.value.paisEnvio || undefined,
      lineas: [],
    })

    detalle.value = created
    busqueda.upsertResumen(created)
    cargarEnForm(created)
    if (!editForm.value.lineas.length) editForm.value.lineas = [lineaVacia()]
    esNuevo.value = false
    editando.value = true
    pasoAlta.value = 'listo'
    void cargarPagosPedido(created)
    omitirProximaCarga.value = true
    busqueda.marcarAbrirEnEdicion({
      empresa: created.empresa,
      pedido: created.pedido,
    })
    msg.value = `Pedido ${created.pedido} creado. Introduzca artículos y pulse Grabar`
    const mismaRuta =
      route.name === 'ventas-pedidos-detalle' &&
      String(route.params.empresa) === String(created.empresa).trim() &&
      Number(route.params.pedido) === created.pedido
    if (mismaRuta) {
      omitirProximaCarga.value = false
      busqueda.consumirAbrirEnEdicion({
        empresa: created.empresa,
        pedido: created.pedido,
      })
      await focusArticuloLinea(0)
    } else {
      await router.replace(
        `/ventas/pedidos/${encodeURIComponent(String(created.empresa).trim())}/${created.pedido}`
      )
    }
  } catch (e: unknown) {
    error.value = extractApiError(e, 'No se pudo crear el pedido')
  } finally {
    loading.value = false
  }
}

function primero() {
  const v = busqueda.items[0]
  if (v) irA(v)
}
function anterior() {
  if (indice.value <= 0) return
  const v = busqueda.items[indice.value - 1]
  if (v) irA(v)
}
function siguiente() {
  if (indice.value < 0 || indice.value >= busqueda.items.length - 1) return
  const v = busqueda.items[indice.value + 1]
  if (v) irA(v)
}
function ultimo() {
  const v = busqueda.items[busqueda.items.length - 1]
  if (v) irA(v)
}

let cpLookupSeq = 0

async function onCodigoPostalEnvio(raw: string) {
  editForm.value.codigoPostalEnvio = raw
  if (!editando.value || (esNuevo.value && pasoAlta.value !== 'listo')) return
  const cp = raw.trim()
  if (cp.length < 4) return
  const seq = ++cpLookupSeq
  try {
    const data = await lookupCodigoPostal(cp)
    if (seq !== cpLookupSeq || !data) return
    if (data.poblacion) editForm.value.poblacionEnvio = data.poblacion
    if (data.provincia) editForm.value.provinciaEnvio = data.provincia
  } catch {
    // Sin tabla o CP desconocido: el usuario puede rellenar a mano
  }
}

function empezarEditar() {
  if (!detalle.value?.editable || !(puedeEditar.value || puedeCrear.value)) return
  cargarEnForm(detalle.value)
  if (!editForm.value.lineas.length) editForm.value.lineas = [lineaVacia()]
  editando.value = true
  error.value = null
  msg.value = 'Introduzca artículos y pulse Grabar'
  void focusArticuloLinea(0)
}

function cancelarEditar() {
  if (esNuevo.value) {
    void router.push({ name: 'ventas-pedidos' })
    return
  }
  editando.value = false
  if (detalle.value) cargarEnForm(detalle.value)
}

const PIES_STORAGE_KEY = 'descartes:pies-presupuesto'
type PiePresupuesto = { id: string; titulo: string; texto: string }
const piesPresupuesto = ref<PiePresupuesto[]>((() => {
  try {
    const raw = localStorage.getItem(PIES_STORAGE_KEY)
    return raw ? (JSON.parse(raw) as PiePresupuesto[]) : []
  } catch {
    return []
  }
})())
const pieSeleccionado = ref('')
const guardandoPieNombre = ref(false)
const nuevoPieNombre = ref('')
const avisoPie = ref('')

function persistirPies() {
  try {
    localStorage.setItem(PIES_STORAGE_KEY, JSON.stringify(piesPresupuesto.value))
  } catch {
    // ignore
  }
}

function insertarPieSeleccionado() {
  const pie = piesPresupuesto.value.find((p) => p.id === pieSeleccionado.value)
  if (!pie) return
  const actual = editForm.value.observaciones.trim()
  editForm.value.observaciones = actual ? `${actual}\n${pie.texto}` : pie.texto
  avisoPie.value = ''
}

function abrirGuardarPie() {
  const texto = editForm.value.observaciones.trim()
  if (!texto) {
    avisoPie.value = 'Escribe primero el texto en Observaciones antes de guardarlo como pie.'
    return
  }
  avisoPie.value = ''
  const existente = piesPresupuesto.value.find((p) => p.id === pieSeleccionado.value)
  nuevoPieNombre.value = existente?.titulo ?? ''
  guardandoPieNombre.value = true
}

function confirmarGuardarPie() {
  const texto = editForm.value.observaciones.trim()
  const titulo = nuevoPieNombre.value.trim()
  if (!texto || !titulo) {
    avisoPie.value = 'Indica un nombre para el pie.'
    return
  }
  const existente = piesPresupuesto.value.find((p) => p.id === pieSeleccionado.value)
  if (existente) {
    existente.titulo = titulo
    existente.texto = texto
  } else {
    const nuevo = { id: String(Date.now()), titulo, texto }
    piesPresupuesto.value.push(nuevo)
    pieSeleccionado.value = nuevo.id
  }
  persistirPies()
  guardandoPieNombre.value = false
  nuevoPieNombre.value = ''
  avisoPie.value = `Pie "${titulo}" guardado.`
}

function cancelarGuardarPie() {
  guardandoPieNombre.value = false
  nuevoPieNombre.value = ''
  avisoPie.value = ''
}

function eliminarPieSeleccionado() {
  if (!pieSeleccionado.value) return
  piesPresupuesto.value = piesPresupuesto.value.filter((p) => p.id !== pieSeleccionado.value)
  pieSeleccionado.value = ''
  persistirPies()
  avisoPie.value = 'Pie eliminado.'
}

function addLinea() {
  editForm.value.lineas.push(lineaVacia())
}

function esLineaProducto(l: PedidoLinea): boolean {
  return String(l.articulo ?? '').trim() !== '' && !esLineaComentario(l)
}

function ordenarLineasPorZona() {
  type Bloque = { zona: string; lineas: PedidoLinea[]; suelto: boolean }
  const bloques: Bloque[] = []
  for (const linea of editForm.value.lineas) {
    if (esLineaComentario(linea)) {
      let producto: Bloque | undefined
      for (let i = bloques.length - 1; i >= 0; i--) {
        const bloque = bloques[i]
        if (bloque && bloque.lineas.some(esLineaProducto)) {
          producto = bloque
          break
        }
      }
      if (producto) {
        producto.lineas.push(linea)
        continue
      }
      const suelto = bloques[bloques.length - 1]
      if (suelto?.suelto) suelto.lineas.push(linea)
      else bloques.push({ zona: '', lineas: [linea], suelto: true })
      continue
    }
    bloques.push({
      zona: esLineaProducto(linea) ? String(linea.zona ?? '').trim() : '',
      lineas: [linea],
      suelto: false,
    })
  }
  bloques.sort((a, b) => {
    if (a.suelto !== b.suelto) return a.suelto ? -1 : 1
    if (a.zona === '' && b.zona === '') return 0
    if (a.zona === '') return 1
    if (b.zona === '') return -1
    return a.zona.localeCompare(b.zona, 'es', { numeric: true, sensitivity: 'base' })
  })
  editForm.value.lineas = bloques.flatMap((b) => b.lineas)
  msg.value = 'Líneas ordenadas por zona. Pulse Grabar para conservarlo.'
}

function insertarLinea(i: number) {
  editForm.value.lineas.splice(i + 1, 0, lineaVacia())
  void nextTick(() => focusArticuloLinea(i + 1))
}

function moverLinea(i: number, dir: -1 | 1) {
  const j = i + dir
  const filas = editForm.value.lineas
  if (j < 0 || j >= filas.length) return
  const [fila] = filas.splice(i, 1)
  if (fila) filas.splice(j, 0, fila)
}

function removeLinea(i: number) {
  editForm.value.lineas.splice(i, 1)
  if (!editForm.value.lineas.length) addLinea()
}

function pendienteDe(l: PedidoLinea) {
  const pedida = Number(l.cantidadPedida) || 0
  const servida = Number(l.cantidadServida) || 0
  const p = Number(l.pendiente)
  if (Number.isFinite(p) && p >= 0) return Math.max(0, p)
  return Math.max(0, pedida - servida)
}

function servirTodoPendiente() {
  for (const l of editForm.value.lineas) {
    if (!String(l.articulo ?? '').trim() || esLineaComentario(l)) continue
    l.cantidadAServir = pendienteDe(l)
  }
  msg.value = 'Cantidades a servir rellenadas con el pendiente'
}

function resumentLineasAServir(usarPendiente: boolean) {
  let lineas = 0
  let unidades = 0
  for (const l of editForm.value.lineas) {
    if (!String(l.articulo ?? '').trim() || esLineaComentario(l)) continue
    const qty = usarPendiente ? pendienteDe(l) : Number(l.cantidadAServir) || 0
    if (qty <= 0.00001) continue
    lineas += 1
    unidades += qty
  }
  return { lineas, unidades }
}

const totalPendiente = computed(() =>
  editForm.value.lineas.reduce((acc, l) => {
    if (!String(l.articulo ?? '').trim() || esLineaComentario(l)) return acc
    return acc + pendienteDe(l)
  }, 0)
)

const totalAServir = computed(() =>
  editForm.value.lineas.reduce((acc, l) => {
    if (!String(l.articulo ?? '').trim() || esLineaComentario(l)) return acc
    return acc + (Number(l.cantidadAServir) || 0)
  }, 0)
)

const puedeConvertirBase = computed(
  () =>
    !esNuevo.value &&
    !!detalle.value?.editable &&
    (puedeEditar.value || puedeCrear.value) &&
    String(detalle.value?.cliente ?? editForm.value.cliente ?? '').trim() !== '' &&
    tieneLineasArticulo() &&
    totalPendiente.value > 0.00001
)

/** Tras guardar el pedido (no en edición): pasar a albarán de venta al cliente. */
const puedeGenerarAlbaranCliente = computed(
  () => puedeConvertirBase.value && !editando.value
)

const puedeConvertir = computed(() => puedeGenerarAlbaranCliente.value)

const totalACuenta = computed(() => pagosACuenta.value?.total ?? Number(detalle.value?.pagoACuenta ?? 0))
const pendienteCobro = computed(() => Math.max(0, Math.round((importe.value - totalACuenta.value) * 100) / 100))

const mensajeConfirmConvertir = computed(() => {
  const r = resumentLineasAServir(confirmConvertirPendiente.value)
  const base = confirmConvertirPendiente.value
    ? `Se generará un albarán con todo el pendiente: ${r.lineas} línea(s), ${r.unidades.toFixed(2)} uds.`
    : `Se generará un albarán con las cantidades a servir: ${r.lineas} línea(s), ${r.unidades.toFixed(2)} uds.`
  if (totalACuenta.value <= 0.004) return `${base} ¿Continuar?`
  return `${base} Los pagos a cuenta (${totalACuenta.value.toFixed(2)} €) pasan al albarán hasta cubrir su importe. Si sobra, sigue en el pedido. ¿Continuar?`
})

const mensajeVentaCreada = computed(() => {
  const v = ventaCreadaRef.value
  if (!v) return 'Albarán generado.'
  return `Venta ${v.tipo}-${v.albaran} creada. ¿Abrirla ahora?`
})

function puestoDelPago() {
  return String(detalle.value?.puesto || editForm.value.puesto || puestoContexto.puestoCodigo || '').trim()
}

async function cargarPagosPedido(ped: PedidoDetalle | null) {
  if (!ped || esNuevo.value) {
    pagosACuenta.value = null
    return
  }
  try {
    const lista = await listarPagosPedido(ped.empresa, ped.pedido)
    if (detalle.value?.empresa === ped.empresa && detalle.value?.pedido === ped.pedido) {
      pagosACuenta.value = lista
      detalle.value = { ...detalle.value, pagoACuenta: lista.total, pendienteCobro: Math.max(0, detalle.value.importe - lista.total) }
    }
  } catch (e: unknown) {
    pagosError.value = extractApiError(e, 'No se pudieron cargar los pagos a cuenta')
  }
}

async function guardarPagoPedido(payload: { nro: number | null; importe: number; formaPago: string }): Promise<boolean> {
  const ped = detalle.value
  if (!ped || esNuevo.value || pagosOcupado.value) return false
  pagosOcupado.value = true
  pagosError.value = null
  try {
    const cuerpo = { importe: payload.importe, formaPago: payload.formaPago, puesto: puestoDelPago() }
    const lista = payload.nro
      ? await actualizarPagoPedido(ped.empresa, ped.pedido, payload.nro, cuerpo)
      : await crearPagoPedido(ped.empresa, ped.pedido, cuerpo)
    pagosACuenta.value = lista
    detalle.value = { ...ped, pagoACuenta: lista.total }
    return true
  } catch (e: unknown) {
    pagosError.value = extractApiError(e, 'No se pudo guardar el pago a cuenta')
    return false
  } finally {
    pagosOcupado.value = false
  }
}

async function borrarPagoPedido(nro: number) {
  const ped = detalle.value
  if (!ped || pagosOcupado.value) return
  pagosOcupado.value = true
  pagosError.value = null
  try {
    const lista = await eliminarPagoPedido(ped.empresa, ped.pedido, nro, puestoDelPago())
    pagosACuenta.value = lista
    detalle.value = { ...ped, pagoACuenta: lista.total }
  } catch (e: unknown) {
    pagosError.value = extractApiError(e, 'No se pudo borrar el pago a cuenta')
  } finally {
    pagosOcupado.value = false
  }
}

function pedirConvertir(servirPendiente: boolean) {
  if (!puedeConvertir.value || !detalle.value) return
  error.value = null
  msg.value = null

  if (servirPendiente) {
    if (totalPendiente.value <= 0.00001) {
      error.value = 'No hay cantidad pendiente para servir'
      return
    }
  } else {
    if (totalAServir.value <= 0.00001) {
      if (!editando.value && puedeModificarPedido.value) {
        empezarEditar()
      }
      servirTodoPendiente()
      if (totalAServir.value <= 0.00001) {
        error.value = 'No hay cantidad pendiente para servir'
        return
      }
      msg.value = 'Cantidades a servir rellenadas con el pendiente'
    }
    for (const l of editForm.value.lineas) {
      if (!String(l.articulo ?? '').trim() || esLineaComentario(l)) continue
      const aServir = Number(l.cantidadAServir) || 0
      const pend = pendienteDe(l)
      if (aServir > pend + 0.0001) {
        error.value = `«${l.articulo}»: a servir (${aServir}) supera el pendiente (${pend})`
        return
      }
    }
  }

  confirmConvertirPendiente.value = servirPendiente
  empresaEmisora.value = String(detalle.value?.empresa ?? '').trim()
  if (!tiendas.value.length) void cargarTiendas()
  confirmConvertirOpen.value = true
}

async function confirmarConvertir() {
  confirmConvertirOpen.value = false
  await ejecutarConvertir(confirmConvertirPendiente.value)
}

async function ejecutarConvertir(servirPendiente: boolean) {
  if (!detalle.value || !(puedeEditar.value || puedeCrear.value) || !detalle.value.editable) return

  saving.value = true
  error.value = null
  msg.value = null
  try {
    if (editando.value) {
      const lineas = payloadLineas()
      detalle.value = await actualizarPedido(detalle.value.empresa, detalle.value.pedido, {
        ...payloadCab(),
        lineas,
      })
      editando.value = false
      cargarEnForm(detalle.value)
    }
    const res = await convertirPedidoAVenta(detalle.value.empresa, detalle.value.pedido, {
      puesto: detalle.value.puesto || editForm.value.puesto || undefined,
      vendedor: detalle.value.vendedor || editForm.value.vendedor || undefined,
      servirPendiente,
      empresaEmisora:
        empresaEmisora.value && empresaEmisora.value !== String(detalle.value.empresa).trim()
          ? empresaEmisora.value
          : undefined,
    })
    detalle.value = res.pedido
    busqueda.upsertResumen(res.pedido)
    cargarEnForm(res.pedido)
    await cargarPagosPedido(res.pedido)
    const v = res.venta
    const todos = res.ventas?.length ? res.ventas : [v]
    msg.value =
      todos.length > 1
        ? `Albaranes generados, uno por transportista: ${todos.map((x) => `${x.tipo}-${x.albaran}`).join(', ')}`
        : `Albarán ${v.tipo}-${v.albaran} generado`
    if ((pagosACuenta.value?.total ?? 0) > 0.004) {
      msg.value += `. Quedan ${pagosACuenta.value!.total.toFixed(2)} € a cuenta en el pedido`
    }
    ventaCreadaRef.value = {
      empresa: String(v.empresa).trim(),
      tipo: String(v.tipo).trim(),
      albaran: Number(v.albaran),
    }
    ventaCreadaOpen.value = true
  } catch (e: unknown) {
    error.value = extractApiError(e, 'No se pudo generar el albarán')
  } finally {
    saving.value = false
  }
}

function abrirVentaCreada() {
  const v = ventaCreadaRef.value
  ventaCreadaOpen.value = false
  if (!v) return
  void router.push(
    `/ventas/${encodeURIComponent(v.empresa)}/${encodeURIComponent(v.tipo)}/${v.albaran}`
  )
}

function cerrarVentaCreada() {
  ventaCreadaOpen.value = false
}

function descargarExcel() {
  const filas = [
    ['Artículo', 'Descripción', 'Anotación', 'Transportista', 'Pedida', 'Entregada', 'Pendiente', 'Precio', 'Dto', 'Importe'],
    ...editForm.value.lineas
      .filter((l) => String(l.articulo ?? '').trim())
      .map((l) => [
        String(l.articulo ?? ''),
        String(l.descripcion ?? ''),
        String(l.anotacion ?? ''),
        String(l.transportista ?? ''),
        Number(l.cantidadPedida || 0).toFixed(2),
        Number(l.cantidadServida || 0).toFixed(2),
        pendienteDe(l).toFixed(2),
        Number(l.precio || 0).toFixed(4),
        Number(l.pjeDto || 0).toFixed(2),
        (
          (Number(l.cantidadPedida) || 0) *
          (Number(l.precio) || 0) *
          (1 - (Number(l.pjeDto) || 0) / 100)
        ).toFixed(2),
      ]),
  ]
  const texto = filas
    .map((fila) => fila.map((c) => `"${String(c).replace(/"/g, '""')}"`).join(';'))
    .join('\r\n')
  const blob = new Blob(['\uFEFF' + texto], { type: 'text/csv;charset=utf-8' })
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = `pedido-${pedidoNum.value || 'nuevo'}.csv`
  a.click()
  URL.revokeObjectURL(url)
}

function payloadLineas() {
  return editForm.value.lineas
    .filter((l) => String(l.articulo ?? '').trim())
    .map((l) => esLineaComentario(l)
      ? {
          articulo: 'NO',
          descripcion: l.descripcion ?? '',
          cantidadPedida: 0,
          cantidadServida: 0,
          cantidadAServir: 0,
          precio: 0,
          pjeDto: 0,
        }
      : ({
      articulo: String(l.articulo).trim(),
      descripcion: l.descripcion ?? undefined,
      cantidadPedida: Number(l.cantidadPedida) || 0,
      cantidadServida: Number(l.cantidadServida) || 0,
      cantidadAServir: Number(l.cantidadAServir) || 0,
      precio: Number(l.precio) || 0,
      pjeDto: Number(l.pjeDto) || 0,
      zona: l.zona || undefined,
      loteVenta: l.loteVenta || undefined,
      anotacion: l.anotacion || undefined,
      transportista: l.transportista || undefined,
    }))
}

function payloadCab() {
  return {
    cliente: editForm.value.cliente.trim(),
    // Siempre se envía el valor de pantalla: guardar no recalcula la aseguradora.
    aseguradoraCodigo: editForm.value.aseguradoraCodigo ?? null,
    puesto: editForm.value.puesto.trim() || undefined,
    vendedor: editForm.value.vendedor.trim() || undefined,
    suPedido: editForm.value.suPedido,
    marcaEtiqueta: editForm.value.marcaEtiqueta,
    email: editForm.value.email.trim() || undefined,
    transporte: editForm.value.transporte.trim() || undefined,
    direccionEnvio: editForm.value.direccionEnvio.trim() || undefined,
    codigoPostalEnvio: editForm.value.codigoPostalEnvio.trim() || undefined,
    poblacionEnvio: editForm.value.poblacionEnvio.trim() || undefined,
    provinciaEnvio: editForm.value.provinciaEnvio.trim() || undefined,
    paisEnvio: editForm.value.paisEnvio.trim() || undefined,
    observaciones: editForm.value.observaciones,
    proveedorComision: editForm.value.proveedorComision.trim(),
    importeComisionProveedor: Number(editForm.value.importeComisionProveedor) || 0,
    trabajadorComision1: editForm.value.trabajadorComision1.trim(),
    pjeComision1: Number(editForm.value.pjeComision1) || 0,
    trabajadorComision2: editForm.value.trabajadorComision2.trim(),
    pjeComision2: Number(editForm.value.pjeComision2) || 0,
  }
}

async function onGuardar() {
  if (esNuevo.value) {
    error.value = 'Complete tienda y cliente (Intro) antes de grabar líneas'
    return
  }
  if (!(puedeEditar.value || puedeCrear.value) || !detalle.value) return
  const lineas = payloadLineas()
  saving.value = true
  error.value = null
  msg.value = null
  try {
    detalle.value = await actualizarPedido(detalle.value.empresa, detalle.value.pedido, {
      ...payloadCab(),
      lineas,
    })
    busqueda.upsertResumen({
      ...detalle.value,
      vendedor: editForm.value.vendedor.trim() || detalle.value.vendedor,
      puesto: editForm.value.puesto.trim() || detalle.value.puesto,
      cliente: editForm.value.cliente.trim() || detalle.value.cliente,
      suPedido: editForm.value.suPedido || detalle.value.suPedido,
      importe: detalle.value.importe,
    })
    cargarEnForm(detalle.value)
    editando.value = false
    msg.value = `Pedido ${detalle.value.pedido} guardado. Use Albarán para generar venta al cliente.`
  } catch (e: unknown) {
    error.value = extractApiError(e, 'No se pudo guardar el pedido')
  } finally {
    saving.value = false
  }
}

function cerrarPreviewPedido() {
  previewAbierta.value = false
  previewHtml.value = ''
  previewError.value = ''
}

async function mostrarPreviewPedido(prep: PrepImpresionA4) {
  a4Prep.value = prep
  a4Open.value = true
  await nextTick()
  const html = (await a4ModalRef.value?.capturarHtmlFolio()) || ''
  a4Open.value = false
  if (!html) {
    throw new Error('No hay plantilla configurada para este documento en el puesto')
  }
  previewHtml.value = html
  previewError.value = ''
  previewAbierta.value = true
}

function resolverOpcionesImpresion(modo: ModoImpresionPrecios | null) {
  opcionesImpresionOpen.value = false
  const resolver = resolverModoImpresion
  resolverModoImpresion = null
  resolver?.(modo)
}

/** Tarifa del cliente (lo guardado), PVP o ambas versiones. Null si se cancela. */
function elegirModoImpresion(): Promise<ModoImpresionPrecios | null> {
  // Sin precios de tarifa las versiones serían iguales: se imprime directamente.
  if (!preciosAfectadosPorTarifa(detalle.value?.lineas)) return Promise.resolve('cliente')
  opcionesImpresionOpen.value = true
  return new Promise((resolve) => {
    resolverModoImpresion = resolve
  })
}

async function onImpreso() {
  if (!detalle.value || !(puedeEditar.value || puedeCrear.value)) return
  error.value = ''
  const modoPrecios = await elegirModoImpresion()
  if (!modoPrecios || !detalle.value) return
  try {
    await mostrarPreviewPedido(
      await prepararImpresionPedidoCliente(detalle.value, {
        puestoCodigo: String(puestoContexto.puestoCodigo || ''),
        modoPrecios,
      })
    )
  } catch (e: unknown) {
    error.value = extractApiError(e, 'No se pudo preparar la impresión A4')
  }
}

/** Imprime lo que se ve en la vista previa; solo marca el pedido si la impresión sale. */
async function confirmarImpresionPedido() {
  if (!a4Prep.value || !detalle.value || !previewHtml.value) return
  a4Imprimiendo.value = true
  error.value = ''
  previewError.value = ''
  try {
    msg.value = await imprimirA4PedidoCliente(a4Prep.value, previewHtml.value)
    detalle.value = await marcarPedidoImpreso(detalle.value.empresa, detalle.value.pedido)
    busqueda.upsertResumen(detalle.value)
    cerrarPreviewPedido()
  } catch (e: unknown) {
    previewError.value = extractApiError(e, 'No se pudo imprimir el pedido')
  } finally {
    a4Imprimiendo.value = false
  }
}

function irVenta() {
  const v = detalle.value?.ventaAsociada
  if (!detalle.value || !v) return
  router.push(`/ventas/${v.empresa || detalle.value.empresa}/${v.tipo}/${v.albaran}`)
}

function irListado() {
  void router.push({ name: 'ventas-pedidos' })
}

const importeEdit = computed(() =>
  editForm.value.lineas.reduce((acc, l) => {
    const cant = Number(l.cantidadPedida) || 0
    const precio = Number(l.precio) || 0
    const dto = Number(l.pjeDto) || 0
    return acc + cant * precio * (1 - dto / 100)
  }, 0)
)
const bruto = computed(() =>
  editando.value ? importeEdit.value : Number(detalle.value?.importeBase1 ?? detalle.value?.importe ?? 0)
)
const iva = computed(() => (editando.value ? 0 : Number(detalle.value?.importeIva1 ?? 0)))
const importe = computed(() =>
  editando.value ? importeEdit.value : Number(detalle.value?.importe ?? 0)
)

const tiendaEditable = computed(() => esNuevo.value && pasoAlta.value === 'tienda' && editando.value)
const clienteEditable = computed(
  () =>
    (esNuevo.value && pasoAlta.value === 'cliente' && editando.value) ||
    (editando.value && !esNuevo.value)
)
const cabeceraRecogida = computed(() => pasoAlta.value === 'listo')
const textoResumenCabecera = computed(() => {
  const num = pedidoNum.value ?? detalle.value?.pedido
  const cli = editForm.value.cliente.trim() || '—'
  const razon = (razonVista.value || detalle.value?.razonSocial || '').trim()
  const parts: string[] = []
  if (num) parts.push(`Pedido ${num}`)
  parts.push(`Cliente ${cli}`)
  if (razon) parts.push(razon)
  return parts.join(' · ')
})
watch(pasoAlta, (paso) => {
  if (paso === 'listo') cabeceraExpandida.value = false
})
const clienteBuscable = computed(
  () => (esNuevo.value && pasoAlta.value === 'cliente') || (editando.value && !!detalle.value?.editable)
)

onMounted(() => {
  void cargarTiendas()
})

// KeepAlive + :key=fullPath: cada URL es una instancia. activated cubre alta y reentrada.
onDeactivated(() => {
  cerrarPreviewPedido()
})

onActivated(() => {
  void cargar()
})
</script>

<template>
  <section class="pedido-ficha" tabindex="-1" @keydown.enter="onKeyEnter">
    <VentaToolbar
      :puede-crear="puedeCrear"
      :puede-editar="puedeModificarPedido"
      :puede-guardar="editando && !esNuevo && (puedeEditar || puedeCrear)"
      :puede-imprimir="!!detalle && (puedeEditar || puedeCrear)"
      :puede-generar-albaran="puedeGenerarAlbaranCliente"
      generar-albaran-label="Albarán"
      :puede-buscar="true"
      :puede-navegar="!esNuevo && !editando && totalNav > 0"
      :modo-edicion="editando"
      :hay-documento="!!detalle || esNuevo"
      :loading="loading || saving"
      :indice="indice"
      :total="totalNav"
      @nuevo="onNuevo"
      @modificar="empezarEditar"
      @buscar="irListado"
      @guardar="onGuardar"
      @cancelar="cancelarEditar"
      @primero="primero"
      @anterior="anterior"
      @siguiente="siguiente"
      @ultimo="ultimo"
      @imprimir="onImpreso"
      @generar-albaran="pedirConvertir(false)"
    />

    <ol v-if="esNuevo" class="pasos-alta" :aria-label="traducir('Pasos alta pedido')">
      <li :class="{ activo: pasoAlta === 'tienda', hecho: pasoAlta !== 'tienda' }">{{ traducir('1. Tienda') }}</li>
      <li :class="{ activo: pasoAlta === 'cliente', hecho: pasoAlta === 'listo' }">{{ traducir('2. Cliente') }}</li>
      <li :class="{ activo: false, hecho: pasoAlta === 'listo' }">{{ traducir('3. Líneas') }}</li>
    </ol>

    <div class="head">
      <div>
        <h2>{{ esNuevo ? 'Nuevo pedido' : `Pedido ${detalle?.pedido ?? pedidoNum ?? ''}` }}</h2>
        <p v-if="detalle" class="hint">
          {{ detalle.actualizado ? 'CERRADO' : 'ABIERTO' }}
          — Impreso: {{ detalle.impreso ? 'Sí' : 'No' }}
          <template v-if="!editando && puedeGenerarAlbaranCliente">
            — Tras guardar, use <strong>{{ traducir('Albarán') }}</strong> para pasar a venta al cliente.
          </template>
          <template v-else-if="editando && !esNuevo">
            — Guarde el pedido para habilitar <strong>{{ traducir('Albarán') }}</strong>.
          </template>
          <template v-if="detalle.ventaAsociada">
            — Última venta:
            <button type="button" class="linkish" @click="irVenta">
              {{ detalle.ventaAsociada.tipo }}-{{ detalle.ventaAsociada.albaran }}
            </button>
            <span v-if="detalle.ventaAsociada.empresa && detalle.ventaAsociada.empresa !== String(detalle.empresa).trim()">
              ({{ traducir('empresa') }} {{ detalle.ventaAsociada.empresa }})
            </span>
          </template>
        </p>
      </div>
      <div class="head-acciones">
        <button type="button" class="btn-listado" :disabled="loading || saving" @click="irListado">
          {{ traducir('Volver al listado') }}
        </button>
        <div v-if="puedeConvertir" class="acciones-conv">
          <button
            type="button"
            class="convert"
            :disabled="saving"
            :title="traducir('Usa las cantidades de la columna A servir')"
            @click="pedirConvertir(false)"
          >
            {{ traducir('Generar albarán') }}
          </button>
          <button
            type="button"
            class="convert secondary"
            :disabled="saving"
            :title="traducir('Sirve todo lo pendiente del pedido')"
            @click="pedirConvertir(true)"
          >
            {{ traducir('Todo pendiente') }}
          </button>
        </div>
      </div>
    </div>

    <p v-if="esNuevo && pasoAlta === 'tienda'" class="ok">
      Elija la <strong>{{ traducir('tienda') }}</strong> y pulse <strong>{{ traducir('Intro') }}</strong> para reservar el número de pedido.
    </p>
    <p v-else-if="esNuevo && pasoAlta === 'cliente'" class="ok">
      {{ traducir('Pedido') }} <strong>{{ pedidoNum }}</strong> reservado. Pulse <strong>{{ traducir('Intro') }}</strong> o
      <strong>{{ traducir('Buscar') }}</strong> para elegir el cliente.
    </p>
    <p v-if="msg && !(esNuevo && (pasoAlta === 'tienda' || pasoAlta === 'cliente'))" class="ok">
      {{ msg }}
    </p>
    <p v-if="error" class="error">{{ error }}</p>
    <p v-if="loading" class="hint">{{ traducir('Cargando...') }}</p>

    <div v-if="detalle || esNuevo" class="layout">
      <aside class="totales">
        <div class="tot-box">
          <div class="row"><span>{{ traducir('Bruto') }}</span><strong>{{ bruto.toFixed(2) }}</strong></div>
          <div class="row"><span>{{ traducir('IVA') }}</span><strong>{{ iva.toFixed(2) }}</strong></div>
          <div class="row importe">
            <span>{{ traducir('Importe') }}</span><strong>{{ importe.toFixed(2) }}</strong>
          </div>
          <div v-if="!esNuevo && detalle" class="row">
            <span>A cuenta</span><strong>{{ totalACuenta.toFixed(2) }}</strong>
          </div>
          <div v-if="!esNuevo && detalle" class="row">
            <span>Pendiente cobro</span><strong>{{ pendienteCobro.toFixed(2) }}</strong>
          </div>
        </div>

        <div v-if="!esNuevo && detalle" class="servir-box">
          <p class="radio-title">{{ traducir('Pasar a venta') }}</p>
          <div class="row"><span>{{ traducir('Pendiente') }}</span><strong>{{ totalPendiente.toFixed(2) }}</strong></div>
          <div class="row"><span>{{ traducir('A servir') }}</span><strong>{{ totalAServir.toFixed(2) }}</strong></div>
          <p v-if="!detalle.editable" class="hint-mini">{{ traducir('Pedido cerrado: no se puede generar albarán.') }}</p>
          <p v-else-if="totalPendiente <= 0" class="hint-mini">{{ traducir('Todo servido. No queda pendiente.') }}</p>
          <template v-else-if="puedeConvertirBase">
            <button
              v-if="editando"
              type="button"
              class="btn-servir"
              :disabled="saving"
              @click="servirTodoPendiente"
            >
              {{ traducir('Rellenar a servir') }}
            </button>
            <template v-if="puedeGenerarAlbaranCliente">
            <button
              type="button"
              class="convert"
              :disabled="saving"
              @click="pedirConvertir(false)"
            >
              {{ traducir('Generar albarán') }}
            </button>
            <button
              type="button"
              class="convert secondary"
              :disabled="saving"
              @click="pedirConvertir(true)"
            >
              {{ traducir('Todo pendiente') }}
            </button>
            <p class="hint-mini">
              <strong>{{ traducir('Generar albarán') }}</strong> usa la columna «A servir».
              <strong> {{ traducir('Todo pendiente') }}</strong> sirve el resto de golpe.
            </p>
            </template>
          </template>
        </div>

        <div v-if="editando" class="radio-box">
          <p class="radio-title">{{ traducir('Opciones') }}</p>
          <button
            v-if="esNuevo && pasoAlta === 'tienda'"
            type="button"
            class="primary"
            :disabled="loading"
            @click="onIntroCabecera"
          >
            {{ traducir('Reservar nº') }}
          </button>
          <button
            v-else-if="esNuevo && pasoAlta === 'cliente'"
            type="button"
            class="primary"
            :disabled="loading"
            @click="abrirBuscarCliente(editForm.cliente)"
          >
            {{ traducir('Buscar cliente') }}
          </button>
          <button
            v-else
            type="button"
            class="primary"
            :disabled="saving || esNuevo"
            @click="onGuardar"
          >
            {{ traducir('Grabar pedido') }}
          </button>
          <button type="button" :disabled="saving" @click="cancelarEditar">{{ traducir('Cancelar') }}</button>
        </div>
      </aside>

      <div class="principal">
      <div class="cab" :class="{ 'cab-min': cabeceraRecogida && !cabeceraExpandida }">
        <div v-if="cabeceraRecogida && !cabeceraExpandida" class="cabecera-resumen">
          <span class="cabecera-resumen-text">{{ textoResumenCabecera }}</span>
          <button type="button" class="btn-cabecera-toggle" @click="cabeceraExpandida = true">
            {{ t('pedido.verCabecera') }}
          </button>
        </div>
        <template v-else>
        <div class="cabecera-barra">
          <div class="cabecera-pestanas" role="tablist">
            <button
              type="button"
              role="tab"
              :aria-selected="pestanaCabecera === 'datos'"
              :class="{ activa: pestanaCabecera === 'datos' }"
              @click="pestanaCabecera = 'datos'"
            >
              {{ t('pedido.datos') }}
            </button>
            <button
              type="button"
              role="tab"
              :aria-selected="pestanaCabecera === 'comisiones'"
              :class="{ activa: pestanaCabecera === 'comisiones' }"
              @click="pestanaCabecera = 'comisiones'"
            >
              {{ t('pedido.comisiones') }}
            </button>
          </div>
          <button
            v-if="cabeceraRecogida"
            type="button"
            class="btn-cabecera-toggle"
            @click="cabeceraExpandida = false"
          >
            {{ t('pedido.ocultarCabecera') }}
          </button>
        </div>
        <div v-show="pestanaCabecera === 'datos'" class="grid-cab">
          <label class="field-tienda">
            {{ traducir('Tienda') }}
            <select ref="tiendaSelect" v-model="editForm.empresa" :disabled="!tiendaEditable">
              <option value="">--</option>
              <option v-for="t in tiendas" :key="t.value" :value="t.value">{{ t.label }}</option>
            </select>
          </label>
          <label>
            {{ traducir('Pedido') }}
            <input :value="pedidoNum ?? detalle?.pedido ?? ''" disabled />
          </label>
          <label>
            {{ traducir('Fecha') }}
            <input :value="detalle?.fecha?.slice(0, 10) || ''" disabled />
          </label>
          <label>
            {{ traducir('Situación') }}
            <input :value="detalle?.actualizado ? 'CERRADO' : 'ABIERTO'" disabled />
          </label>

          <label class="cliente-field">
            {{ traducir('Cliente') }}
            <div class="cliente-row">
              <input
                ref="clienteInput"
                v-model="editForm.cliente"
                :disabled="!clienteEditable"
                :placeholder="traducir('Código')"
                @keydown="onClienteKeydown"
              />
              <button
                type="button"
                class="btn-buscar"
                :disabled="!clienteBuscable || loading"
                :title="traducir('Buscar cliente')"
                @click="abrirBuscarCliente(editForm.cliente)"
              >
                ...
              </button>
            </div>
          </label>
          <label>
            {{ traducir('N.I.F.') }}
            <input :value="nifVista || detalle?.nif || ''" disabled />
          </label>
          <label class="span2">
            {{ traducir('Razón social') }}
            <input :value="razonVista || detalle?.razonSocial || ''" disabled />
          </label>

          <label>
            {{ traducir('Transportista') }}
            <input
              v-model="editForm.transporte"
              :disabled="!editando || (esNuevo && pasoAlta !== 'listo')"
            />
          </label>
          <label class="span2">
            {{ traducir('Dirección envío') }}
            <input
              v-model="editForm.direccionEnvio"
              :disabled="!editando || (esNuevo && pasoAlta !== 'listo')"
            />
          </label>
          <label>
            {{ traducir('C.P.') }}
            <input
              :value="editForm.codigoPostalEnvio"
              :disabled="!editando || (esNuevo && pasoAlta !== 'listo')"
              maxlength="8"
              inputmode="numeric"
              @input="onCodigoPostalEnvio(($event.target as HTMLInputElement).value)"
              @blur="onCodigoPostalEnvio(($event.target as HTMLInputElement).value)"
            />
          </label>
          <label>
            {{ traducir('Población') }}
            <input
              v-model="editForm.poblacionEnvio"
              :disabled="!editando || (esNuevo && pasoAlta !== 'listo')"
            />
          </label>
          <label>
            {{ traducir('Provincia') }}
            <input
              v-model="editForm.provinciaEnvio"
              :disabled="!editando || (esNuevo && pasoAlta !== 'listo')"
            />
          </label>
          <label>
            {{ traducir('País') }}
            <input
              v-model="editForm.paisEnvio"
              :disabled="!editando || (esNuevo && pasoAlta !== 'listo')"
            />
          </label>
          <label class="span2">
            {{ traducir('E-Mail') }}
            <input
              v-model="editForm.email"
              maxlength="1000"
              :disabled="!editando || (esNuevo && pasoAlta !== 'listo')"
            />
          </label>
          <label class="vendedor-field">
            {{ traducir('Vendedor') }}
            <div class="cliente-row">
              <input
                v-model="editForm.vendedor"
                :disabled="!editando"
                maxlength="4"
                :placeholder="traducir('Código')"
                :title="vendedorNombre || 'Código de vendedor'"
                @keydown="onVendedorKeydown"
                @blur="resolverNombreVendedor(editForm.vendedor)"
              />
              <button
                type="button"
                class="btn-buscar"
                :disabled="!editando || loading"
                :title="vendedorNombre ? `Buscar vendedor — ${vendedorNombre}` : 'Buscar vendedor (Intro / F4)'"
                @click="abrirBuscarVendedor"
              >
                ...
              </button>
            </div>
          </label>
          <label>
            {{ traducir('Puesto') }}
            <input v-model="editForm.puesto" :disabled="!editando" maxlength="2" />
          </label>
          <label>
            {{ traducir('Referencia del cliente') }}
            <input
              v-model="editForm.suPedido"
              maxlength="20"
              :disabled="!editando || (esNuevo && pasoAlta !== 'listo')"
            />
          </label>
          <label>
            {{ traducir('Marca de etiqueta') }}
            <input
              v-model="editForm.marcaEtiqueta"
              maxlength="40"
              :disabled="!editando || (esNuevo && pasoAlta !== 'listo')"
            />
          </label>
          <label>
            {{ traducir('Aseguradora') }}
            <AseguradoraSelect
              v-model="editForm.aseguradoraCodigo"
              :disabled="!editando || (esNuevo && pasoAlta !== 'listo')"
            />
          </label>
        </div>
        <ClienteCreditoPanel
          v-if="pestanaCabecera === 'datos' && (contextoCliente?.credito || cargandoContexto)"
          :contexto="contextoCliente"
          :cargando="cargandoContexto"
          class="credito-cliente"
        />

        <label v-show="pestanaCabecera === 'datos'" class="obs">
          <span class="obs-cab">
            {{ traducir('Observaciones / Pie de presupuesto') }}
            <span v-if="editando && (!esNuevo || pasoAlta === 'listo')" class="pies-bar">
              <select v-model="pieSeleccionado" class="pies-select">
                <option value="">-- Pies guardados --</option>
                <option v-for="p in piesPresupuesto" :key="p.id" :value="p.id">{{ p.titulo }}</option>
              </select>
              <button type="button" class="btn-pie" :disabled="!pieSeleccionado" @click="insertarPieSeleccionado">
                Insertar
              </button>
              <button type="button" class="btn-pie" @click="abrirGuardarPie">
                Guardar pie
              </button>
              <button type="button" class="btn-pie btn-pie-del" :disabled="!pieSeleccionado" @click="eliminarPieSeleccionado">
                Eliminar
              </button>
            </span>
          </span>
          <span v-if="guardandoPieNombre" class="pies-guardar-inline">
            <input
              v-model="nuevoPieNombre"
              type="text"
              class="pies-input"
              placeholder="Nombre del pie (ej. Validez 30 días)"
              @keydown.enter.prevent="confirmarGuardarPie"
              @keydown.escape.prevent="cancelarGuardarPie"
            />
            <button type="button" class="btn-pie" @click="confirmarGuardarPie">Aceptar</button>
            <button type="button" class="btn-pie" @click="cancelarGuardarPie">Cancelar</button>
          </span>
          <span v-if="avisoPie" class="pies-aviso">{{ avisoPie }}</span>
          <textarea
            v-model="editForm.observaciones"
            :disabled="!editando || (esNuevo && pasoAlta !== 'listo')"
            rows="3"
          />
        </label>
        <PagosACuentaPanel
          v-if="!esNuevo && detalle && pestanaCabecera === 'datos'"
          :pagos="pagosACuenta"
          :pagos-error="pagosError"
          :pagos-ocupado="pagosOcupado"
          :total-conocido="totalACuenta"
          @guardar-pago="guardarPagoPedido"
          @borrar-pago="borrarPagoPedido"
        />
        <section v-show="pestanaCabecera === 'comisiones'" class="comisiones">
        <p class="hint-comision">
          {{ t('pedido.hintComision') }}
        </p>
        <div class="comision-fila">
          <label>
            {{ t('pedido.proveedor') }}
            <EntidadLookupField
              v-model="editForm.proveedorComision"
              entidad="proveedores"
              :titulo-modal="t('pedido.buscarProveedor')"
              :readonly="!editando"
              @update:model-value="onProveedorComision(String($event ?? ''))"
            />
          </label>
          <span class="comision-nombre">{{ proveedorComisionNombre }}</span>
          <label>
            {{ t('pedido.importe') }}
            <DecimalInput v-model="editForm.importeComisionProveedor" :disabled="!editando" />
          </label>
        </div>
        <div class="comision-fila">
          <label>
            {{ t('pedido.trabajador1') }}
            <EntidadLookupField
              v-model="editForm.trabajadorComision1"
              entidad="trabajadores"
              :titulo-modal="t('pedido.buscarTrabajador')"
              :readonly="!editando"
              @update:model-value="alElegirTrabajador(1, String($event ?? ''))"
            />
          </label>
          <span class="comision-nombre">{{ trabajadorComisionNombre1 }}</span>
          <label>
            %
            <DecimalInput v-model="editForm.pjeComision1" :disabled="!editando" />
          </label>
          <label>
            {{ t('pedido.importe') }}
            <DecimalInput
              :model-value="importeComisionTrabajador(editForm.pjeComision1)"
              :disabled="!editando"
              @update:model-value="fijarImporteComisionTrabajador(1, $event)"
            />
          </label>
        </div>
        <div class="comision-fila">
          <label>
            {{ t('pedido.trabajador2') }}
            <EntidadLookupField
              v-model="editForm.trabajadorComision2"
              entidad="trabajadores"
              :titulo-modal="t('pedido.buscarTrabajador')"
              :readonly="!editando"
              @update:model-value="alElegirTrabajador(2, String($event ?? ''))"
            />
          </label>
          <span class="comision-nombre">{{ trabajadorComisionNombre2 }}</span>
          <label>
            %
            <DecimalInput v-model="editForm.pjeComision2" :disabled="!editando" />
          </label>
          <label>
            {{ t('pedido.importe') }}
            <DecimalInput
              :model-value="importeComisionTrabajador(editForm.pjeComision2)"
              :disabled="!editando"
              @update:model-value="fijarImporteComisionTrabajador(2, $event)"
            />
          </label>
        </div>
        </section>
        </template>
      </div>

    <div
      v-if="(detalle || esNuevo) && (!esNuevo || pasoAlta === 'listo')"
      ref="lineasEl"
      class="lineas"
      @keydown="onLineasKeydown"
    >
      <div v-if="editando" class="lin-toolbar">
        <button type="button" @click="servirTodoPendiente">{{ t('pedido.rellenarServir') }}</button>
        <button type="button" @click="addLinea">{{ t('pedido.nuevaLinea') }}</button>
        <button type="button" @click="ordenarLineasPorZona">{{ t('pedido.ordenarZona') }}</button>
        <button type="button" @click="descargarExcel">{{ t('pedido.excel') }}</button>
      </div>
      <div v-else class="lin-toolbar">
        <button type="button" @click="descargarExcel">{{ t('pedido.excel') }}</button>
      </div>
      <p v-if="editando" class="hint-lin">{{ t('pedido.hintLineas') }}</p>
      <div class="grid-wrap">
        <table class="tabla-lineas">
          <thead>
            <tr>
              <th class="col-art">{{ traducir('Artículo') }}</th>
              <th class="col-desc">{{ traducir('Descripción') }}</th>
              <th>{{ traducir('Anotación') }}</th>
              <th>{{ traducir('Transportista') }}</th>
              <th>{{ traducir('Zona') }}</th>
              <th>{{ traducir('Lote venta') }}</th>
              <th class="num col-num" :title="traducir('Cantidad pedida')">{{ traducir('Pedida') }}</th>
              <th class="num col-num" :title="traducir('Cantidad ya entregada')">{{ traducir('Entreg.') }}</th>
              <th class="num col-num" :title="traducir('Pendiente de servir')">{{ traducir('Pend.') }}</th>
              <th class="num col-num" :title="traducir('Cantidad a servir en el próximo albarán')">{{ traducir('A servir') }}</th>
              <th class="num col-num">{{ traducir('Precio') }}</th>
              <th class="num col-dto">{{ traducir('Dto %') }}</th>
              <th class="num">{{ traducir('Importe') }}</th>
              <th v-if="editando"></th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="(l, i) in editForm.lineas"
              :key="l.clave || i"
              :data-linea-idx="i"
              :class="{ comentario: esLineaComentario(l) }"
            >
              <td class="col-art" data-linea-field="articulo">
                <div v-if="editando" class="celda-articulo">
                  <input
                    :ref="(el) => setArticuloInputRef(el, i)"
                    v-model="l.articulo"
                    maxlength="18"
                    :placeholder="esLineaComentario(l) ? 'NO' : 'Código / buscar...'"
                    @input="onArticuloInput(i)"
                    @keydown="onArticuloKeydown($event, i)"
                    @dblclick="abrirBuscarArticulo(i)"
                  />
                  <button
                    v-if="!esLineaComentario(l)"
                    type="button"
                    class="btn-buscar-art"
                    :title="traducir('Buscar artículo (Intro / F4)')"
                    @click="abrirBuscarArticulo(i)"
                  >
                    ...
                  </button>
                </div>
                <span v-else>{{ l.articulo }}</span>
              </td>
              <td class="col-desc" data-linea-field="descripcion">
                <input
                  v-if="editando"
                  v-model="l.descripcion"
                  :placeholder="esLineaComentario(l) ? 'Texto explicativo…' : ''"
                />
                <span v-else>{{ l.descripcion }}</span>
              </td>
              <td data-linea-field="anotacion">
                <input v-if="editando" v-model="l.anotacion" maxlength="80" />
                <span v-else>{{ l.anotacion || '' }}</span>
              </td>
              <td data-linea-field="transportista">
                <input v-if="editando" v-model="l.transportista" maxlength="25" />
                <span v-else>{{ l.transportista || '' }}</span>
              </td>
              <td data-linea-field="zona">
                <input v-if="editando" v-model="l.zona" />
                <span v-else>{{ l.zona || '' }}</span>
              </td>
              <td data-linea-field="lote">
                <input v-if="editando" v-model="l.loteVenta" />
                <span v-else>{{ l.loteVenta || '' }}</span>
              </td>
              <td class="num col-num" data-linea-field="cantidadPedida">
                <DecimalInput
                  v-if="editando"
                  v-model="l.cantidadPedida"
                  :empty-as-null="false"
                  :readonly="esLineaComentario(l)"
                />
                <span v-else>{{ Number(l.cantidadPedida).toFixed(2) }}</span>
              </td>
              <td class="num">{{ Number(l.cantidadServida || 0).toFixed(2) }}</td>
              <td class="num pend">{{ pendienteDe(l).toFixed(2) }}</td>
              <td class="num" data-linea-field="cantidadAServir">
                <DecimalInput
                  v-if="editando"
                  v-model="l.cantidadAServir"
                  :empty-as-null="false"
                  class="input-servir"
                  :readonly="esLineaComentario(l)"
                />
                <span v-else>{{ Number(l.cantidadAServir || 0).toFixed(2) }}</span>
              </td>
              <td class="num col-num" data-linea-field="precio">
                <DecimalInput
                  v-if="editando"
                  v-model="l.precio"
                  :empty-as-null="false"
                  :readonly="esLineaComentario(l)"
                />
                <span v-else>{{ Number(l.precio).toFixed(4) }}</span>
              </td>
              <td class="num col-dto" data-linea-field="pjeDto">
                <DecimalInput
                  v-if="editando"
                  v-model="l.pjeDto"
                  :empty-as-null="false"
                  :readonly="esLineaComentario(l)"
                />
                <span v-else>{{ Number(l.pjeDto || 0).toFixed(2) }}</span>
              </td>
              <td class="num">
                {{
                  esLineaComentario(l)
                    ? '—'
                    : (
                        (Number(l.cantidadPedida) || 0) *
                        (Number(l.precio) || 0) *
                        (1 - (Number(l.pjeDto) || 0) / 100)
                      ).toFixed(2)
                }}
              </td>
              <td v-if="editando" class="col-mover">
                <div class="acciones-linea">
                  <button type="button" :title="traducir('Subir línea')" :disabled="i === 0" @click="moverLinea(i, -1)">↑</button>
                  <button
                    type="button"
                    :title="traducir('Bajar línea')"
                    :disabled="i === editForm.lineas.length - 1"
                    @click="moverLinea(i, 1)"
                  >↓</button>
                  <button type="button" :title="traducir('Insertar línea debajo')" @click="insertarLinea(i)">+</button>
                  <button type="button" :title="traducir('Quitar línea')" @click="removeLinea(i)">×</button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
      </div>
    </div>

    <EntidadBuscarModal
      :open="buscarClienteOpen"
      entidad="clientes"
      titulo="Buscar cliente"
      :busqueda-inicial="clienteBusquedaInicial"
      @seleccionar="onClienteSeleccionado"
      @cerrar="buscarClienteOpen = false"
    />

    <EntidadBuscarModal
      :open="buscarArticuloOpen"
      entidad="articulos"
      titulo="Buscar artículo"
      :busqueda-inicial="articuloBusquedaInicial"
      @seleccionar="onArticuloSeleccionado"
      @cerrar="buscarArticuloOpen = false"
    />

    <EntidadBuscarModal
      :open="buscarVendedorOpen"
      entidad="trabajadores"
      titulo="Buscar vendedor"
      :busqueda-inicial="editForm.vendedor"
      @seleccionar="onVendedorSeleccionado"
      @cerrar="buscarVendedorOpen = false"
    />

    <ConfirmDialog
      :open="confirmConvertirOpen"
      :title="traducir('Generar albarán')"
      :message="mensajeConfirmConvertir"
      confirm-label="Generar"
      cancel-label="Cancelar"
      :danger="false"
      @confirm="confirmarConvertir"
      @cancel="confirmConvertirOpen = false"
    >
      <label class="emisora-conv">
        <span>{{ traducir('Empresa emisora del albarán') }}</span>
        <select v-model="empresaEmisora">
          <option v-for="t in tiendas" :key="t.value" :value="t.value">{{ t.label }}</option>
          <option v-if="!tiendas.some((t) => t.value === empresaEmisora) && empresaEmisora" :value="empresaEmisora">
            {{ empresaEmisora }}
          </option>
        </select>
        <small v-if="detalle && empresaEmisora !== String(detalle.empresa).trim()">
          {{ traducir('El pedido sigue siendo de la empresa') }} {{ detalle.empresa }}.
          {{ traducir('El albarán se numera y se emite con los datos de la empresa elegida.') }}
        </small>
      </label>
    </ConfirmDialog>

    <VentaImpresionA4Modal
      ref="a4ModalRef"
      :open="a4Open"
      :titulo="a4Prep?.titulo || 'Pedido'"
      :plantilla="a4Prep?.plantilla ?? null"
      :datos="a4Prep?.datos ?? null"
      :datos-segundos="a4Prep?.datosSegundos ?? null"
      :impresora-nombre="a4Prep?.impresoraNombre || ''"
      :imprimiendo="a4Imprimiendo"
      oculto
      @cerrar="a4Open = false"
      @imprimir="confirmarImpresionPedido"
    />

    <OpcionesImpresionModal
      :open="opcionesImpresionOpen"
      @elegir="resolverOpcionesImpresion"
      @cancelar="resolverOpcionesImpresion(null)"
    />

    <VentaVistaPreviewHtml
      :open="previewAbierta"
      :titulo="a4Prep?.titulo || 'Pedido'"
      :html="previewHtml"
      :impresora-nombre="a4Prep?.impresoraNombre || ''"
      :imprimiendo="a4Imprimiendo"
      :error="previewError"
      @cerrar="cerrarPreviewPedido"
      @imprimir="confirmarImpresionPedido"
    />

    <ConfirmDialog
      :open="ventaCreadaOpen"
      :title="traducir('Albarán generado')"
      :message="mensajeVentaCreada"
      confirm-label="Abrir venta"
      cancel-label="Seguir en pedido"
      :danger="false"
      @confirm="abrirVentaCreada"
      @cancel="cerrarVentaCreada"
    />
  </section>
</template>

<style scoped>
.emisora-conv {
  display: grid;
  gap: 0.3rem;
  font-size: 0.85rem;
  color: #334155;
}

.emisora-conv small {
  color: #92400e;
}

.pedido-ficha {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}
.pedido-ficha h2 {
  margin: 0 0 0.25rem;
}
.head {
  display: flex;
  justify-content: space-between;
  gap: 1rem;
  align-items: flex-start;
  margin-bottom: 0.25rem;
  max-width: 960px;
}
.head-acciones {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 0.4rem;
}
.btn-listado {
  padding: 0.4rem 0.75rem;
  border-radius: 6px;
  border: 1px solid #64748b;
  background: #fff;
  color: #334155;
  cursor: pointer;
  font: inherit;
  white-space: nowrap;
}
.btn-listado:hover:not(:disabled) {
  background: #f1f5f9;
  border-color: #2563eb;
  color: #1d4ed8;
}
.btn-listado:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}
.hint {
  color: #64748b;
  font-size: 0.85rem;
  margin: 0;
}
.acciones-conv {
  display: flex;
  gap: 0.4rem;
  flex-wrap: wrap;
  justify-content: flex-end;
}
.convert {
  padding: 0.4rem 0.75rem;
  border-radius: 6px;
  border: 1px solid #14532d;
  background: #166534;
  color: #fff;
  cursor: pointer;
}
.convert.secondary {
  background: #fff;
  color: #166534;
  border-color: #166534;
}
.convert.secondary:hover:not(:disabled) {
  background: #ecfdf5;
}
.convert:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}
.servir-box {
  border: 2px solid #166534;
  border-radius: 4px;
  background: #fff;
  padding: 0.6rem;
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
}
.servir-box .row {
  display: flex;
  justify-content: space-between;
  font-size: 0.85rem;
}
.hint-mini {
  margin: 0.15rem 0 0;
  font-size: 0.72rem;
  color: #64748b;
  line-height: 1.35;
}
.btn-servir {
  padding: 0.35rem 0.55rem;
  border-radius: 4px;
  border: 1px solid #64748b;
  background: #f8fafc;
  cursor: pointer;
  font: inherit;
  font-size: 0.8rem;
}
.td.pend,
.num.pend {
  color: #b45309;
  font-weight: 600;
}
.input-servir {
  border-color: #166534 !important;
  background: #ecfdf5 !important;
}
.primary {
  padding: 0.4rem 0.75rem;
  border-radius: 6px;
  border: 1px solid #1d4ed8;
  background: #2563eb;
  color: #fff;
  cursor: pointer;
}
.layout {
  display: grid;
  grid-template-columns: 11rem minmax(0, 1fr);
  gap: 1rem;
  margin-bottom: 1rem;
  width: 100%;
  align-items: start;
  box-sizing: border-box;
}
.principal {
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}
.totales {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
}
.tot-box,
.radio-box {
  border: 2px solid #b91c1c;
  border-radius: 4px;
  background: #fff;
  padding: 0.6rem;
}
.tot-box .row {
  display: flex;
  justify-content: space-between;
  font-size: 0.85rem;
  margin-bottom: 0.25rem;
}
.tot-box .importe strong {
  color: #b91c1c;
  font-size: 1.25rem;
}
.radio-box {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
}
.radio-title {
  margin: 0 0 0.25rem;
  font-size: 0.8rem;
  font-weight: 700;
}
.cab {
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  padding: 0.75rem;
  background: #f8fafc;
  max-width: 960px;
}
.cab-min {
  padding: 0.35rem 0.65rem;
  max-width: none;
}
.grid-cab {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 0.45rem 0.65rem;
}
.grid-cab label,
.obs {
  display: flex;
  flex-direction: column;
  font-size: 0.72rem;
  gap: 0.12rem;
  color: #475569;
}
.span2 {
  grid-column: span 2;
}
.obs {
  margin-top: 0.65rem;
}
.comisiones {
  margin-top: 0.35rem;
}
.hint-comision {
  margin: 0 0 0.55rem;
  color: #64748b;
  font-size: 0.78rem;
}
.comision-fila {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  justify-content: flex-start;
  gap: 0.45rem 0.65rem;
  margin-bottom: 0.45rem;
}
.comision-fila > label:first-child {
  width: 14rem;
  flex: 0 0 14rem;
}
.comision-fila > label:not(:first-child) {
  width: 6.5rem;
  flex: 0 0 6.5rem;
}
.comision-fila label {
  display: flex;
  flex-direction: column;
  gap: 0.12rem;
  font-size: 0.72rem;
  color: #475569;
}
.comision-nombre {
  flex: 0 1 auto;
  max-width: 16rem;
  padding-bottom: 0.35rem;
  font-size: 0.82rem;
  color: #0f172a;
}
.comision-nombre:empty {
  display: none;
}
.cabecera-barra {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  margin-bottom: 0.55rem;
  border-bottom: 1px solid #e2e8f0;
}
.cabecera-pestanas {
  display: flex;
  gap: 0.15rem;
}
.cabecera-pestanas button {
  border: none;
  border-bottom: 2px solid transparent;
  background: transparent;
  padding: 0.35rem 0.7rem;
  cursor: pointer;
  font-size: 0.82rem;
  color: #475569;
}
.cabecera-pestanas button.activa {
  border-bottom-color: #0f172a;
  color: #0f172a;
  font-weight: 600;
}
input,
textarea,
select {
  padding: 0.28rem 0.4rem;
  border: 1px solid #94a3b8;
  border-radius: 4px;
  font: inherit;
}
input:disabled,
textarea:disabled {
  background: #e2e8f0;
  color: #334155;
}
.lineas {
  width: 100%;
  box-sizing: border-box;
}
.tabla-lineas {
  width: 100%;
  min-width: 72rem;
  border-collapse: collapse;
  font-size: 0.8rem;
}
.tabla-lineas .col-art {
  width: 11rem;
  min-width: 11rem;
}
.tabla-lineas .col-desc {
  width: 18rem;
  min-width: 18rem;
}
.tabla-lineas .col-num {
  width: 5.5rem;
  min-width: 5.5rem;
}
.tabla-lineas .col-dto {
  width: 4.2rem;
  min-width: 4.2rem;
}
.lin-toolbar {
  display: flex;
  gap: 0.4rem;
  margin-bottom: 0.4rem;
}
.col-mover {
  width: 6.5rem;
  white-space: nowrap;
}
.acciones-linea {
  display: flex;
  gap: 0.15rem;
}
.acciones-linea button {
  border: 1px solid #cbd5e1;
  background: #f8fafc;
  border-radius: 4px;
  padding: 0 0.3rem;
  min-width: 1.35rem;
  cursor: pointer;
  line-height: 1.3;
}
.acciones-linea button:disabled {
  opacity: 0.35;
  cursor: default;
}
tr.comentario td {
  background: #f8fafc;
}
tr.comentario td input {
  font-style: italic;
  color: #475569;
}
.grid-wrap {
  overflow: auto;
  border: 1px solid #94a3b8;
  border-radius: 4px;
  background: #fff;
}
table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.8rem;
}
th,
td {
  border-bottom: 1px solid #e2e8f0;
  padding: 0.3rem 0.4rem;
  text-align: left;
  vertical-align: middle;
}
th {
  background: #f1f5f9;
  white-space: nowrap;
}
.num {
  text-align: right;
  font-variant-numeric: tabular-nums;
}
td input {
  width: 100%;
  box-sizing: border-box;
  min-width: 3.5rem;
}
.tabla-lineas th,
.tabla-lineas td {
  padding: 0.08rem 0.25rem;
}
.tabla-lineas td input {
  padding: 0.1rem 0.25rem;
  min-height: 0;
  line-height: 1.2;
}
.linkish {
  background: none;
  border: none;
  color: #0369a1;
  text-decoration: underline;
  cursor: pointer;
  padding: 0;
  font: inherit;
}
.error {
  color: #b91c1c;
}
.ok {
  color: #166534;
}
.pasos-alta {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
  list-style: none;
  margin: 0;
  padding: 0;
  max-width: 960px;
}
.pasos-alta li {
  padding: 0.25rem 0.65rem;
  border-radius: 999px;
  border: 1px solid #cbd5e1;
  background: #f8fafc;
  color: #64748b;
  font-size: 0.75rem;
  font-weight: 600;
}
.pasos-alta li.activo {
  border-color: #2563eb;
  background: #eff6ff;
  color: #1d4ed8;
}
.pasos-alta li.hecho {
  border-color: #86efac;
  background: #dcfce7;
  color: #166534;
}
.field-tienda select:not(:disabled) {
  border-color: #2563eb;
  background: #eff6ff;
  font-weight: 600;
}
.cliente-row {
  display: flex;
  gap: 0.25rem;
}
.cliente-row input {
  flex: 1;
  min-width: 0;
}
.btn-buscar {
  padding: 0.28rem 0.55rem;
  border: 1px solid #64748b;
  border-radius: 4px;
  background: #fff;
  cursor: pointer;
  font-weight: 700;
}
.btn-buscar:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}
.celda-articulo {
  display: flex;
  gap: 0.25rem;
  align-items: center;
}
.celda-articulo input {
  flex: 1;
  min-width: 7rem;
}
.cabecera-resumen {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
}
.cabecera-resumen-text {
  font-weight: 600;
  color: #0f172a;
}
.btn-cabecera-toggle {
  border: 1px solid #64748b;
  background: #fff;
  border-radius: 4px;
  padding: 0.25rem 0.55rem;
  cursor: pointer;
  font-size: 0.78rem;
  flex-shrink: 0;
}
.btn-buscar-art {
  padding: 0.2rem 0.45rem;
  border: 1px solid #64748b;
  border-radius: 4px;
  background: #fff;
  cursor: pointer;
  font-weight: 700;
  flex-shrink: 0;
}
.hint-lin {
  margin: 0 0 0.35rem;
  font-size: 0.78rem;
  color: #64748b;
}
select:disabled {
  background: #e2e8f0;
  color: #334155;
}
@media (max-width: 960px) {
  .layout {
    grid-template-columns: 1fr;
  }
  .grid-cab {
    grid-template-columns: 1fr 1fr;
  }
  .comision-fila > label:first-child,
  .comision-fila > label:not(:first-child) {
    width: auto;
    flex: 1 1 8rem;
  }
}
.obs-cab {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 0.4rem;
  margin-bottom: 0.25rem;
}
.pies-bar {
  display: inline-flex;
  gap: 0.3rem;
  align-items: center;
}
.pies-select {
  padding: 0.15rem 0.4rem;
  font-size: 0.78rem;
  border: 1px solid #cbd5e1;
  border-radius: 4px;
}
.btn-pie {
  padding: 0.15rem 0.5rem;
  font-size: 0.75rem;
  border: 1px solid #cbd5e1;
  border-radius: 4px;
  background: #f8fafc;
  cursor: pointer;
}
.btn-pie:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}
.btn-pie-del {
  color: #b91c1c;
}
.pies-guardar-inline {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.35rem;
  margin-bottom: 0.35rem;
}
.pies-input {
  flex: 1;
  min-width: 12rem;
  font-size: 0.8rem;
  padding: 0.25rem 0.45rem;
  border: 1px solid #cbd5e1;
  border-radius: 4px;
}
.pies-aviso {
  display: block;
  font-size: 0.78rem;
  color: #0f766e;
  margin-bottom: 0.25rem;
}
</style>
