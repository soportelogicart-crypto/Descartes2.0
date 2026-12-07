<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed, nextTick, onActivated, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import {
  actualizarVenta,
  crearAbonoDesdeVenta,
  crearVenta,
  eliminarVenta,
  enviarVentaPorEmail,
  actualizarPagoACuenta,
  consultarValeCobro,
  crearPagoACuenta,
  eliminarPagoACuenta,
  finalizarVenta,
  listarPagosACuenta,
  obtenerVenta,
  obtenerVendedorPuesto,
  ofertasLinea,
  porcentajesOfertaLinea,
  puntosCanjeDisponible,
  type OfertaLinea,
  type PagosACuentaRespuesta,
} from '@/api/ventas'
import { crearAlbaranPeriodico, eliminarAlbaranPeriodico } from '@/api/facturacion'
import { buscarArticulos, resolverArticulo } from '@/api/articulos'
import { createBarcodeScanWatcher } from '@/composables/useBarcodeScanWatcher'
import { api } from '@/api/client'
import EncargoEnAlbaran from '@/components/ventas/EncargoEnAlbaran.vue'
import ClienteAltaVentaModal from '@/components/ventas/ClienteAltaVentaModal.vue'
import type {
  VentaAlbaranFacturaResumen,
  VentaDetalle,
  VentaLinea,
  VentaPayload,
  VentaResumen,
} from '@/types/ventas'
import { imprimirValesDeCierre } from '@/composables/comprobanteVale'
import { idiomaDePais, paisDesdeCodigoPostal } from '@/utils/paisIdioma'
import { confirmarArticuloSinPrecio } from '@/utils/articuloSinPrecio'
import { esAbonoVenta } from '@/utils/abono'
import { extractApiError } from '@/composables/useMantenimiento'
import { usePermisos } from '@/composables/usePermisos'
import { usePuestoContextoStore } from '@/stores/puestoContexto'
import { useVentasBusquedaStore } from '@/stores/ventasBusqueda'
import { usePlantillaPeriodicaStore } from '@/stores/plantillaPeriodica'
import { useVentasCopiaOtraVentaStore } from '@/stores/ventasCopiaOtraVenta'
import {
  imprimirA4Preparado,
  pdfBase64DesdeHtmlPlantilla,
  pdfBase64TicketVenta,
  prepararOImprimirVenta,
  type PrepImpresionA4,
} from '@/composables/useImpresionVentaDocumento'
import {
  preciosAfectadosPorTarifa,
  type ModoImpresionPrecios,
} from '@/composables/impresionDocumentoA4Shared'
import { etiquetaA4ImpresionRecuperado } from '@/composables/ventaDocumentoPreview'
import { useVentanaPreviewDocumento } from '@/composables/previewDocumentoVentana'
import ConfirmDialog from '@/components/common/ConfirmDialog.vue'
import ElegirFormatoImpresionModal from '@/components/common/ElegirFormatoImpresionModal.vue'
import OpcionesImpresionModal from '@/components/common/OpcionesImpresionModal.vue'
import EntidadBuscarModal from '@/components/common/EntidadBuscarModal.vue'
import DecimalInput from '@/components/common/DecimalInput.vue'
import EntidadLookupField from '@/components/common/EntidadLookupField.vue'
import VentaToolbar from '@/components/ventas/VentaToolbar.vue'
import VentaCabeceraForm from '@/components/ventas/VentaCabeceraForm.vue'
import DatosFacturaTicketForm, {
  type DatosFacturaTicket,
} from '@/components/ventas/DatosFacturaTicketForm.vue'
import VentaImpresionA4Modal from '@/components/ventas/VentaImpresionA4Modal.vue'
import VentaPostFinalizacionModal from '@/components/ventas/VentaPostFinalizacionModal.vue'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const { puede } = usePermisos()
const puesto = usePuestoContextoStore()
const busqueda = useVentasBusquedaStore()
const plantillaPeriodica = usePlantillaPeriodicaStore()
const copiaOtraVenta = useVentasCopiaOtraVentaStore()
/** Ventana aparte con la previsualización A4 (sustituye al modal). */
const preview = useVentanaPreviewDocumento({ imprimir: () => onImprimirA4Confirmado() })

const PERIODICIDAD_PRESETS = [
  { value: 7, label: 'Semanal (7 días)' },
  { value: 30, label: 'Mensual' },
  { value: 60, label: 'Bimestral' },
  { value: 90, label: 'Trimestral' },
  { value: 365, label: 'Anual' },
  { value: 0, label: 'Personalizado…' },
] as const

const esPlantillaAlta = computed(
  () => plantillaPeriodica.esAlta || route.query.plantillaPeriodica === '1'
)
const esPlantillaConsulta = computed(
  () => plantillaPeriodica.esConsulta || route.query.plantillaConsulta === '1'
)

function destinoVenta(empresa: string, tipo: string, albaran: number) {
  const path = `/ventas/${encodeURIComponent(empresa)}/${encodeURIComponent(tipo)}/${albaran}`
  if (esPlantillaConsulta.value) {
    return { path, query: { plantillaConsulta: '1' } }
  }
  return path
}

/**
 * KeepAlive cachea por fullPath. Al cambiar de /nuevo a /empresa/tipo/nº la instancia
 * antigua sigue recibiendo el cambio de route y puede consumir abrirEnEdicion.
 */
const pathInstancia = route.fullPath

function esEstaInstanciaActiva(): boolean {
  return route.fullPath === pathInstancia
}

const puedeCrear = computed(() => puede('ventas', 'crear'))
const puedeEditar = computed(() => puede('ventas', 'editar'))
const puedeEliminar = computed(() => puede('ventas', 'eliminar'))

const loading = ref(false)
const error = ref<string | null>(null)
const mensaje = ref<string | null>(null)
const modoEdicion = ref(false)
/** Venta abierta desde encargos: Finalizar sigue disponible aunque se salga de edición. */
const abiertoDesdeEncargo = ref(false)
/** El albarán tiene un encargo (lo informa la API, no depende de cómo se abrió la pantalla). */
const albaranEsEncargo = ref(false)
/** Entrega del encargo elegida antes de que exista (el alta la graba con el albarán). */
const modalidadEncargo = ref<'recogida' | 'envio'>('recogida')
const bannerEncargo = ref<{
  recargar: () => Promise<void>
  etiquetasDisponibles: number
  imprimirEtiquetas: () => Promise<void>
  error: string | null
} | null>(null)
/** Albarán de encargo: Finalizar/cobrar disponible tras Guardar, igual que en la edición. */
const docDeEncargo = computed(() => abiertoDesdeEncargo.value || albaranEsEncargo.value)
let cargaSeq = 0
const esNuevo = ref(false)
const ficha = ref<VentaDetalle | null>(null)
const lineas = ref<VentaLinea[]>([])
const hayLineaSobre = computed(() => lineas.value.some((l) => l.llevaSobre === true))
const elegirModalidadAntes = computed(() => hayLineaSobre.value && !albaranEsEncargo.value)
const confirmBorrar = ref(false)
const confirmCancelarAlta = ref(false)
const otraVentaOpen = ref(false)
const otraVentaElegirAlbaranOpen = ref(false)
const otraVentaAlbaranSeleccionado = ref<VentaAlbaranFacturaResumen | null>(null)
const finalizarOpen = ref(false)
/** Ticket cerrado → factura: datos fiscales que se completan en el mismo diálogo. */
const datosFacturaFinal = ref<DatosFacturaTicket>({
  cliente: '',
  razonSocial: '',
  nif: '',
  direccion: '',
  codigoPostal: '',
  poblacion: '',
  provincia: '',
})
const buscarClienteFacturaOpen = ref(false)
const aplicarPuntosFinal = ref(false)
const puntosCanjeFinal = ref<{ puntos: number; puntosUsables: number; euros: number } | null>(null)
const abonoOpen = ref(false)
const abonoNroLins = ref<number[]>([])
const abonoObservacion = ref('')
const tipoFinal = ref('A')
const a4Open = ref(false)
const a4Prep = ref<PrepImpresionA4 | null>(null)
const formatoImpresionOpen = ref(false)
const opcionesImpresionOpen = ref(false)
const opcionesImpresionSinValorar = ref(false)
const opcionesImpresionConTarifa = ref(true)
let resolverModoImpresion: ((modo: ModoImpresionPrecios | null) => void) | null = null
const etiquetaA4Impresion = computed(() =>
  ficha.value ? etiquetaA4ImpresionRecuperado(ficha.value) : 'Albarán'
)
const a4Imprimiendo = ref(false)
const a4ModalRef = ref<{ capturarHtmlFolio: () => Promise<string> } | null>(null)
const postVentaOpen = ref(false)
const postVentaDocumento = ref('')
const postVentaEnviando = ref(false)
const postVentaError = ref<string | null>(null)
const plantillaPeriodicaOpen = ref(false)
const plantillaPeriodicaSaving = ref(false)
const plantillaPeriodicaForm = reactive({
  presetPeriodicidad: 30,
  periodicidadCustom: 30,
  ultimaGeneracion: new Date().toISOString().slice(0, 10),
  marcarReferenciaPeriodico: true,
})
const periodicidadPlantilla = computed(() =>
  plantillaPeriodicaForm.presetPeriodicidad === 0
    ? plantillaPeriodicaForm.periodicidadCustom
    : plantillaPeriodicaForm.presetPeriodicidad
)
/** Flujo legacy: tienda → reservar albaran → buscar cliente → grabar cabecera */
const pasoAlta = ref<'tienda' | 'cliente' | 'listo'>('listo')
/** Evita que el watch de tienda dispare busqueda antes de terminar iniciarNuevaVenta. */
const iniciandoAltaVenta = ref(false)
const buscarClienteOpen = ref(false)
const altaClienteOpen = ref(false)
const buscarArticuloOpen = ref(false)
const buscarVendedorOpen = ref(false)
const finalizarTrasVendedor = ref(false)
const lineaArticuloIdx = ref(0)
const articuloBusquedaInicial = ref('')
const clienteBusquedaInicial = ref('')
/** Tras alta de cabecera: no recargar (ya tenemos la ficha) y quedar en edicion. */
const omitirProximaCarga = ref(false)
const cabeceraForm = ref<{
  focusTienda: () => Promise<void>
  focusCliente: () => Promise<void>
  focusRazonSocial: () => Promise<void>
  cargarDirecciones: () => Promise<void>
} | null>(null)
const articuloInputRefs = ref<HTMLInputElement[]>([])
const descripcionInputRefs = ref<HTMLInputElement[]>([])
const vendedorNombre = ref('')
/** Agente del cliente: se guarda al grabar la venta nueva (legacy Agente). */
const agenteCliente = ref('')

function setArticuloInputRef(el: unknown, index: number) {
  if (el instanceof HTMLInputElement) {
    articuloInputRefs.value[index] = el
  }
}

function setDescripcionInputRef(el: unknown, index: number) {
  if (el instanceof HTMLInputElement) {
    descripcionInputRefs.value[index] = el
  }
}

function esLineaComentario(l: VentaLinea | null | undefined): boolean {
  return String(l?.articulo ?? '').trim().toUpperCase() === 'NO'
}

function redondear2(n: number): number {
  return Math.round((Number(n) || 0) * 100) / 100
}

function redondearCampoLinea(l: VentaLinea, campo: 'cantidad' | 'precio' | 'pjeDto') {
  if (esLineaComentario(l)) return
  l[campo] = redondear2(l[campo])
}

async function focusDescripcionLinea(index: number) {
  await nextTick()
  const el = descripcionInputRefs.value[index]
  if (el) {
    el.focus()
    el.select()
  }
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

const tieneVendedor = computed(() => Boolean(String(ficha.value?.vendedor ?? '').trim()))

function avisoPuestoInexistente(codigo: string): string {
  return `El puesto ${codigo} no existe. Créelo en Mantenimiento → Puestos o reconfigure este equipo.`
}

/** Vendedor por defecto = trabajador del puesto (Mantenimiento → Puestos → Vendedor). */
async function precargarVendedorDelPuesto() {
  if (!ficha.value) return
  const codigoPuesto = String(ficha.value.puesto || puesto.puestoCodigo || '').trim()
  if (!codigoPuesto) {
    error.value = 'No hay puesto configurado en este equipo.'
    return
  }
  if (codigoPuesto === (puesto.puestoCodigo || '').trim() && puesto.puestoAviso) {
    error.value = puesto.puestoAviso
  }
  const aplicarAviso = (existe: boolean | undefined) => {
    if (existe === false) {
      error.value = avisoPuestoInexistente(codigoPuesto)
    }
  }
  const yaHay = String(ficha.value.vendedor ?? '').trim()
  if (yaHay) {
    if (puesto.puestoExiste === false && codigoPuesto === (puesto.puestoCodigo || '').trim()) {
      aplicarAviso(false)
    }
    if (!vendedorNombre.value) {
      if (yaHay === (puesto.vendedorCodigo || '') && puesto.vendedorNombre) {
        vendedorNombre.value = puesto.vendedorNombre
      } else {
        await resolverNombreVendedor(yaHay)
      }
    }
    return
  }
  const delStore = (puesto.vendedorCodigo || '').trim()
  if (delStore && codigoPuesto === (puesto.puestoCodigo || '').trim()) {
    aplicarAviso(puesto.puestoExiste === false ? false : undefined)
    ficha.value = { ...ficha.value, vendedor: delStore }
    vendedorNombre.value = puesto.vendedorNombre || ''
    if (!vendedorNombre.value) await resolverNombreVendedor(delStore)
    return
  }
  try {
    const data = await obtenerVendedorPuesto(codigoPuesto)
    aplicarAviso(data.existe)
    const vendedor = String(data.vendedor ?? '').trim()
    if (!vendedor || !ficha.value || String(ficha.value.vendedor ?? '').trim()) return
    ficha.value = { ...ficha.value, vendedor }
    vendedorNombre.value = String(data.vendedorNombre ?? '').trim()
    if (!vendedorNombre.value) await resolverNombreVendedor(vendedor)
  } catch {
    error.value = `No se pudo comprobar el puesto ${codigoPuesto}.`
  }
}

function abrirBuscarVendedor() {
  if (soloLectura.value) {
    if (!puedeEditar.value || bloqueado.value) return
    modoEdicion.value = true
  }
  buscarVendedorOpen.value = true
}

function onVendedorSeleccionado(sel: { codigo: string; etiqueta: string }) {
  buscarVendedorOpen.value = false
  if (!ficha.value) return
  ficha.value = { ...ficha.value, vendedor: sel.codigo }
  vendedorNombre.value = sel.etiqueta
  if (finalizarTrasVendedor.value) {
    finalizarTrasVendedor.value = false
    void onFinalizar()
  }
}

async function onVendedorKeydown(e: KeyboardEvent) {
  if (soloLectura.value) return
  if (e.key === 'F4') {
    e.preventDefault()
    abrirBuscarVendedor()
    return
  }
  if (e.key !== 'Enter') return
  e.preventDefault()
  const codigo = String(ficha.value?.vendedor ?? '').trim()
  if (!codigo) {
    abrirBuscarVendedor()
    return
  }
  await resolverNombreVendedor(codigo)
  if (!vendedorNombre.value) {
    abrirBuscarVendedor()
  }
}

async function focusArticuloLinea(index = 0) {
  const tryFocus = () => {
    const el = articuloInputRefs.value[index]
    if (!el || el.readOnly) return false
    el.focus({ preventScroll: false })
    el.select()
    return document.activeElement === el
  }

  await nextTick()
  if (tryFocus()) return

  // Tras cerrar modal de cliente el overlay puede devolver el foco; reintentar.
  await new Promise<void>((r) => requestAnimationFrame(() => requestAnimationFrame(() => r())))
  if (tryFocus()) return

  for (let i = 0; i < 8; i++) {
    await new Promise((r) => setTimeout(r, 40))
    if (tryFocus()) return
  }
}

function abrirBuscarArticulo(index: number) {
  if (!puedeEditarLineas.value) {
    if (!tieneCliente.value) {
      error.value = 'Seleccione el cliente antes de introducir artículos'
      abrirBuscarCliente()
    }
    return
  }
  lineaArticuloIdx.value = index
  articuloBusquedaInicial.value = String(lineas.value[index]?.articulo ?? '').trim()
  buscarArticuloOpen.value = true
}

const TIPOS_FINAL = [
  { codigo: 'T', label: 'Ticket' },
  { codigo: 'A', label: 'Albaran' },
  { codigo: 'P', label: 'Presupuesto' },
  { codigo: 'F', label: 'Factura' },
]

/** Contado = forma de pago con CobroDeArqueo. Un encargo sí puede quedar como albarán. */
const clienteContado = ref(false)
const formaPagoCliente = ref('')
/** Formas de pago de contado: la regla de negocio es CobroDeArqueo. */
const formasPagoContado = ref<{ codigo: string; descripcion: string; vales: boolean }[]>([])
const fpagoFinal = ref('')
const fpago2Final = ref('')
const importeParteFinal = ref('')
const valeNumeroFinal = ref('')
const valeCodigoFinal = ref(0)
const valeSaldoFinal = ref(0)
const valeAvisoFinal = ref('')
const valeBuscandoFinal = ref(false)
const valeInputFinal = ref<HTMLInputElement | null>(null)
/** Empresas.SW_IVA: precios de linea con IVA incluido (yIVA). */
const preciosIvaIncluido = ref(false)

/** Legacy: cliente anónimo / venta rápida sin datos fiscales. */
const CLIENTE_SIN_NOMBRE = 'ZZZZZZZZZ'

/** Datos fiscales mínimos para tipificar Factura (contado ZZZZZZZZZ o ticket→factura). */
function nifValidoParaFactura(nif: string | null | undefined): boolean {
  const n = String(nif ?? '')
    .trim()
    .toUpperCase()
    .replace(/[\s.\-]/g, '')
  if (n.length < 7) return false
  // Placeholders habituales (00000000T, XXXXXXXX, etc.)
  if (/^[0X]+$/.test(n)) return false
  return true
}

function faltanteDatosFactura(): string | null {
  const f = ficha.value
  if (!f) return 'No hay documento'
  if (!nifValidoParaFactura(f.nif)) {
    return 'El NIF no es válido para factura (mínimo 7 caracteres, sin ceros o X de relleno).'
  }
  if (!String(f.razonSocial ?? '').trim()) {
    return 'Falta la razón social para facturar.'
  }
  return null
}

const tieneDatosFactura = computed(() => faltanteDatosFactura() === null)

const tiposFinalDisponibles = computed(() => {
  if (esPlantillaAlta.value) {
    return TIPOS_FINAL.filter((t) => {
      if (t.codigo !== 'P' && t.codigo !== 'A') return false
      if (clienteContado.value && t.codigo === 'A' && !docDeEncargo.value && !hayLineaSobre.value) return false
      return true
    })
  }
  if (esTicketCerrado.value) {
    return TIPOS_FINAL.filter((t) => t.codigo === 'F')
  }
  return TIPOS_FINAL.filter((t) => {
    if (clienteContado.value && t.codigo === 'A' && !docDeEncargo.value && !hayLineaSobre.value) return false
    // Sin NIF/razón: solo Ticket o Presupuesto (no Factura). ZZZZZZZZZ sí vale si hay datos.
    if (t.codigo === 'F' && !tieneDatosFactura.value) return false
    return true
  })
})

const mostrarSelectorFpago = computed(
  () =>
    !esTicketCerrado.value &&
    !adelantoParcial.value &&
    (tipoFinal.value === 'T' || tipoFinal.value === 'F')
)

const formaFinalEsVale = computed(
  () => Boolean(formasPagoContado.value.find((f) => f.codigo === fpagoFinal.value)?.vales)
)

const pedirNumeroValeFinal = computed(
  () =>
    mostrarSelectorFpago.value &&
    formaFinalEsVale.value &&
    Number(totales.value.importe ?? ficha.value?.importe ?? 0) > 0.005
)

const diferenciaValeFinal = computed(() => {
  if (!pedirNumeroValeFinal.value || valeCodigoFinal.value <= 0) return 0
  const venta = Math.max(0, Number(totales.value.importe ?? ficha.value?.importe ?? 0))
  const aplicado = Math.min(valeSaldoFinal.value, venta)
  return Math.round((venta - aplicado) * 100) / 100
})

const formasDiferenciaFinal = computed(() => formasPagoContado.value.filter((f) => !f.vales))

const faltaFormaDiferencia = computed(
  () => diferenciaValeFinal.value > 0.005 && !fpago2Final.value
)

const importeDocumentoFinal = computed(() =>
  Math.max(0, Number(totales.value.importe ?? ficha.value?.importe ?? 0))
)

const adelantoFinal = computed(() => Math.max(0, Number(ficha.value?.pagoACuenta ?? 0)))
const cobraAhoraFinal = computed(() =>
  Math.max(0, Math.round((importeDocumentoFinal.value - adelantoFinal.value) * 100) / 100)
)
const importeAdelantoFinal = ref('')
const importeAdelantoNumero = computed(() => {
  const n = Number(String(importeAdelantoFinal.value).replace(',', '.'))
  return Number.isFinite(n) ? Math.round(n * 100) / 100 : 0
})
/** Encargo de contado con dinero aún pendiente: el adelanto se anota en esta ventana. */
const puedeDejarAdelanto = computed(
  () =>
    !esTicketCerrado.value &&
    !esPlantillaAlta.value &&
    (docDeEncargo.value || hayLineaSobre.value) &&
    cobraAhoraFinal.value > 0.004
)
const adelantoParcial = computed(
  () =>
    puedeDejarAdelanto.value &&
    importeAdelantoNumero.value > 0.004 &&
    importeAdelantoNumero.value < cobraAhoraFinal.value - 0.004
)
const adelantoExcede = computed(
  () => puedeDejarAdelanto.value && importeAdelantoNumero.value > cobraAhoraFinal.value + 0.004
)
const adelantoCubrePendiente = computed(
  () =>
    puedeDejarAdelanto.value &&
    importeAdelantoNumero.value > 0.004 &&
    Math.abs(importeAdelantoNumero.value - cobraAhoraFinal.value) <= 0.009
)
/**
 * El ticket liquida lo que falta. Solo se bloquea si en esta ventana se está
 * dejando otro adelanto parcial: un ticket no puede quedar a medias.
 * Si el albarán ya tiene dinero a cuenta, Ticket cobra el pendiente al entregar.
 */
const ticketDeshabilitado = computed(() => adelantoParcial.value)
const eurosFinal = (n: number) => n.toFixed(2).replace('.', ',')

const importeParteNumero = computed(() => {
  const n = Number(String(importeParteFinal.value).replace(',', '.'))
  return Number.isFinite(n) ? n : 0
})

const restoPagoFinal = computed(() => {
  if (pedirNumeroValeFinal.value) return 0
  const total = importeDocumentoFinal.value
  if (importeParteNumero.value <= 0.005 || importeParteNumero.value >= total - 0.005) return 0
  return Math.round((total - importeParteNumero.value) * 100) / 100
})

const formasSegundaFinal = computed(() =>
  formasPagoContado.value.filter((f) => f.codigo !== fpagoFinal.value && !f.vales)
)

const faltaSegundaForma = computed(() => restoPagoFinal.value > 0.005 && !fpago2Final.value)

watch(fpagoFinal, async () => {
  fpago2Final.value = ''
  if (!pedirNumeroValeFinal.value) {
    valeNumeroFinal.value = ''
    valeCodigoFinal.value = 0
    valeSaldoFinal.value = 0
    valeAvisoFinal.value = ''
    return
  }
  await nextTick()
  valeInputFinal.value?.focus()
})

let lineaClaveSeq = 1
function claveLinea() {
  return `vl${lineaClaveSeq++}`
}

function lineaVacia(): VentaLinea {
  return {
    clave: claveLinea(),
    articulo: '',
    descripcion: '',
    loteVenta: '',
    cantidad: 1,
    precio: 0,
    pjeDto: 0,
    importe: 0,
    pjeIva: 21,
  }
}

function vacia(): VentaDetalle {
  const hoy = new Date().toISOString()
  return {
    empresa: puesto.empresaCodigo || '',
    tipo: 'A',
    albaran: 0,
    fecha: hoy,
    cliente: '',
    razonSocial: '',
    razonSocial2: '',
    nif: '',
    puesto: puesto.puestoCodigo || '',
    vendedor: puesto.vendedorCodigo || '',
    representante: '',
    transporte: '',
    direccionEnvio: '',
    poblacionEnvio: '',
    codigoPostalEnvio: '',
    provinciaEnvio: '',
    paisEnvio: '',
    telefono: '',
    telefono2: '',
    fax: '',
    email: '',
    almacen: null,
    pedido: null,
    referencia1: '',
    referencia2: '',
    numeroDeSerie: '',
    observaciones: '',
    pagoACuenta: 0,
    idioma: 0,
    clienteFinal: '',
    comisionista: '',
    pjeComision: 0,
    sujetoPasivo: false,
    portes: '',
    fechaEntrega: null,
    estado: null,
    importe: 0,
    bruto: 0,
    descuento: 0,
    iva: 0,
    pjeIva1: 21,
    pjeDto: 0,
    facturada: false,
    bloqueado: false,
    factura: null,
    facturaTipo: null,
    sesion: null,
    formasPago: [],
    importesIva: [],
    lineas: [],
  }
}

const bloqueado = computed(() => {
  const f = ficha.value
  if (!f) return false
  const ft = String(f.facturaTipo ?? '').trim().toUpperCase()
  // Factura/abono: bloqueo total. Ticket cerrado: no editar, pero se puede pasar a factura.
  if (ft === 'F' || ft === 'A' || Boolean(f.bloqueado)) return true
  return false
})
/** Ticket tipificado (FacturaTipo=T y numero asignado): legacy TransformacionTicketaFactura. */
const esTicketCerrado = computed(() => {
  const f = ficha.value
  if (!f) return false
  if (f.esTicket) return true
  const ft = String(f.facturaTipo ?? '').trim().toUpperCase()
  return ft === 'T' && Number(f.factura ?? 0) > 0
})
// Después de esTicketCerrado: el watch lee el computed al registrarse y ese
// computed llega hasta aquí. Antes de esta línea, la pantalla del albarán quedaba en blanco.
watch(ticketDeshabilitado, (bloqueado) => {
  if (bloqueado && tipoFinal.value === 'T') tipoFinal.value = 'A'
})
const ticketNoEditable = computed(() => esTicketCerrado.value)
const soloLectura = computed(
  () => !(modoEdicion.value || esNuevo.value) || bloqueado.value
)
const tieneLineas = computed(() =>
  lineas.value.some((l) => {
    const art = String(l.articulo ?? '').trim()
    return art !== '' && art.toUpperCase() !== 'NO'
  })
)
const tieneCliente = computed(() => Boolean(String(ficha.value?.cliente ?? '').trim()))
const esVentaRapida = computed(
  () => String(ficha.value?.cliente ?? '').trim().toUpperCase() === CLIENTE_SIN_NOMBRE
)
/** Líneas solo tras tener cliente. Un ticket cerrado no cambia artículos. */
const puedeEditarLineas = computed(
  () => !soloLectura.value && tieneCliente.value && !esTicketCerrado.value
)
const puedeGuardar = computed(
  () =>
    (esNuevo.value ? puedeCrear.value : puedeEditar.value) &&
    !bloqueado.value &&
    tieneCliente.value &&
    (esTicketCerrado.value || tieneLineas.value)
)
/** Albaran listo: cabecera creada + al menos una linea de articulo. */
const albaranCompleto = computed(() => Boolean(ficha.value) && !esNuevo.value && tieneLineas.value)
/** Venta nueva aun sin grabar: lista para Guardar y finalizar. */
const ventaNuevaLista = computed(
  () => esNuevo.value && puedeCrear.value && tieneCliente.value && tieneLineas.value
)
/** Imprimir en cualquier documento recuperado con líneas (también albarán periódico, sin sesión). */
const puedeImprimir = computed(() => !modoEdicion.value && albaranCompleto.value)

type DocKind = 'ticket' | 'albaran' | 'factura' | 'presupuesto'

const esConsultaRecuperada = computed(
  () => Boolean(ficha.value) && !esNuevo.value && !esPlantillaConsulta.value && !esPlantillaAlta.value
)

/** Cabecera plegada: alta en líneas o documento recuperado (p. ej. desde buscar venta). */
const cabeceraRecogida = computed(
  () =>
    (esNuevo.value && pasoAlta.value === 'listo') ||
    (esConsultaRecuperada.value && !modoEdicion.value),
)

const docKind = computed<DocKind | null>(() => {
  const f = ficha.value
  if (!f || esNuevo.value) return null
  if (esTicketCerrado.value) return 'ticket'
  const ft = String(f.facturaTipo ?? '').trim().toUpperCase()
  if (ft === 'R') return 'presupuesto'
  if ((ft === 'F' || ft === 'A') && (Number(f.factura) || 0) > 0) return 'factura'
  return 'albaran'
})

const docAviso = computed(() => {
  const kind = docKind.value
  if (kind === 'ticket') {
    const convertida = Number(ficha.value?.facturaConversion) || 0
    if (convertida > 0) {
      return `Este ticket ya se pasó a la factura ${convertida}. Puede imprimirlo.`
    }
    return tieneDatosFactura.value
      ? 'Las líneas no se pueden cambiar. Puede pasarlo a factura o imprimirlo.'
      : `${faltanteDatosFactura() ?? 'Faltan datos fiscales.'} Pulse A factura para completarlos.`
  }
  if (kind === 'factura') {
    return esFacturaContado.value
      ? 'Solo consulta. Puede imprimir o generar un abono.'
      : 'Solo consulta. Puede imprimir el documento.'
  }
  if (docDeEncargo.value && (kind === 'albaran' || kind === 'presupuesto') && !bloqueado.value) {
    return 'Albarán de encargo pendiente de cobro. Pulse Finalizar para cobrarlo como ticket o factura.'
  }
  if (kind === 'presupuesto') {
    return 'Presupuesto. Puede modificar las líneas. Imprimir permite pasarlo a ticket, albarán o factura.'
  }
  if (esAbono.value && ficha.value) {
    const origen = ficha.value.origenDocumento?.etiqueta || `albarán ${ficha.value.albaranOrigenAbono}`
    return `Albarán de abono de ${origen}. Pendiente de facturar.`
  }
  return 'Albarán de venta, pendiente de facturar. Imprimir saca el albarán. Imprimir permite elegir ticket, albarán o factura.'
})

const mostrarModificarToolbar = computed(() => {
  if (!esConsultaRecuperada.value || modoEdicion.value) return true
  return docKind.value === 'albaran' || docKind.value === 'presupuesto' || docKind.value === 'ticket'
})

const mostrarFinalizarToolbar = computed(() => {
  if (esPlantillaConsulta.value) return false
  if (modoEdicion.value && esTicketCerrado.value) return false
  if (!esConsultaRecuperada.value || modoEdicion.value) return true
  if (
    docDeEncargo.value &&
    !bloqueado.value &&
    (docKind.value === 'albaran' || docKind.value === 'presupuesto')
  ) {
    return true
  }
  if (esTicketCerrado.value && (Number(ficha.value?.facturaConversion) || 0) > 0) return false
  // Albarán y presupuesto recuperados: el tipo se elige desde Imprimir.
  return docKind.value === 'ticket'
})

/** Albarán o presupuesto recuperado: Imprimir abre primero la elección de tipo. */
const imprimirEligeTipo = computed(
  () =>
    !esPlantillaConsulta.value &&
    !esTicketCerrado.value &&
    !bloqueado.value &&
    (docKind.value === 'albaran' || docKind.value === 'presupuesto')
)

const etiquetaFinalizarToolbar = computed(() => {
  if (esTicketCerrado.value) return 'A factura'
  return ''
})
const puedePasarAFactura = computed(() => {
  if (!esTicketCerrado.value || !puedeEditar.value || modoEdicion.value) return false
  return (Number(ficha.value?.facturaConversion) || 0) <= 0
})

const datosFacturaFinalOk = computed(() => {
  const d = datosFacturaFinal.value
  const nif = d.nif.toUpperCase().replace(/[\s.\-]/g, '')
  return (
    d.cliente.trim() !== '' &&
    d.razonSocial.trim() !== '' &&
    nif.length >= 7 &&
    !/^[0X]+$/.test(nif)
  )
})

function rellenarDatosFacturaFinal() {
  const f = ficha.value
  const t = (v: unknown) => String(v ?? '').trim()
  const cliente = t(f?.cliente)
  datosFacturaFinal.value = {
    cliente: cliente.toUpperCase() === CLIENTE_SIN_NOMBRE ? '' : cliente,
    razonSocial: t(f?.razonSocial),
    nif: t(f?.nif),
    direccion: t(f?.direccionEnvio),
    codigoPostal: t(f?.codigoPostalEnvio),
    poblacion: t(f?.poblacionEnvio),
    provincia: t(f?.provinciaEnvio),
  }
}

async function onClienteFacturaSeleccionado(sel: { codigo: string; etiqueta: string }) {
  buscarClienteFacturaOpen.value = false
  try {
    const { cli } = await cargarDatosCliente(sel.codigo)
    const t = (v: unknown) => String(v ?? '').trim()
    datosFacturaFinal.value = {
      cliente: t(cli.codigo ?? sel.codigo),
      razonSocial: t(cli.nombre ?? sel.etiqueta),
      nif: t(cli.nif),
      direccion: t(cli.direccion),
      codigoPostal: t(cli.codigoPostal),
      poblacion: t(cli.poblacion),
      provincia: t(cli.provincia),
    }
  } catch (e: unknown) {
    error.value = extractApiError(e, 'No se pudo cargar el cliente')
  }
}
const puedeFinalizar = computed(
  () =>
    !esPlantillaConsulta.value &&
    (ventaNuevaLista.value ||
      ((tieneVendedor.value || modoEdicion.value || docDeEncargo.value) &&
        albaranCompleto.value &&
        !bloqueado.value &&
        !ticketNoEditable.value &&
        puedeEditar.value) ||
      puedePasarAFactura.value)
)
const esAbono = computed(() => {
  return esAbonoVenta(ficha.value)
})
/** Tras Finalizar → Albarán: Sesion asignada, sin tipificar F/T/A. */
const albaranFinalizado = computed(() => {
  const f = ficha.value
  if (!f || esNuevo.value) return false
  const ft = String(f.facturaTipo ?? '').trim().toUpperCase()
  if (ft === 'F' || ft === 'A' || ft === 'T' || ft === 'R') return false
  if ((Number(f.factura) || 0) > 0) return false
  return (Number(f.sesion) || 0) > 0
})
/** Factura tipificada de contado (Estado F). Crédito G → rectificativa. */
const esFacturaContado = computed(() => {
  const f = ficha.value
  if (!f || esNuevo.value) return false
  const ft = String(f.facturaTipo ?? '').trim().toUpperCase()
  if (ft !== 'F' || (Number(f.factura) || 0) <= 0) return false
  if (f.facturaContadoDiferida) return false
  const fe = String(f.facturaEstado ?? '').trim().toUpperCase()
  return fe === 'F'
})
const documentoAbonable = computed(() => {
  const f = ficha.value
  if (f && typeof f.permiteAbonoParcial === 'boolean') {
    return f.permiteAbonoParcial
  }
  return albaranFinalizado.value || esTicketCerrado.value || esFacturaContado.value
})
const puedeAbonar = computed(
  () =>
    !esPlantillaConsulta.value &&
    puedeCrear.value &&
    albaranCompleto.value &&
    documentoAbonable.value &&
    !modoEdicion.value &&
    !esAbono.value &&
    lineasAbonables().length > 0
)
const nroLinsAbonados = computed(() => ficha.value?.nroLinsAbonados ?? [])
const abonosExistentes = computed(() => ficha.value?.abonosExistentes ?? [])
/** Durante alta/edicion no salir al listado ni navegar entre documentos. */
const enTrabajo = computed(() => esNuevo.value || modoEdicion.value)
const puedeBuscar = computed(() => !enTrabajo.value)
const puedeNavegar = computed(() => !enTrabajo.value)

/** Albaranes de la factura/ticket abierto (API o el documento actual). */
const albaranesFacturaOtraVenta = computed((): VentaAlbaranFacturaResumen[] => {
  const lista = ficha.value?.albaranesFactura ?? []
  if (lista.length > 0) return lista
  const f = ficha.value
  if (!f || (docKind.value !== 'factura' && docKind.value !== 'ticket')) return []
  if (!(Number(f.factura) > 0)) return []
  return [
    {
      empresa: f.empresa,
      tipo: f.tipo,
      albaran: f.albaran,
      fecha: f.fecha,
      cliente: f.cliente,
      importe: f.importe,
    },
  ]
})

/** Copiar albarán/presupuesto/ticket/factura recuperada a venta nueva. */
/** Albarán o presupuesto: fecha editable en alta o modificación. Factura/ticket no. */
const puedeEditarFechaCabecera = computed(() => {
  if (bloqueado.value || esTicketCerrado.value) return false
  if (docKind.value === 'factura') return false
  if (esNuevo.value || modoEdicion.value) return true
  return false
})

const puedeOtraVenta = computed(() => {
  const kind = docKind.value
  const docCopiable =
    kind === 'albaran' || kind === 'presupuesto' || kind === 'ticket' || kind === 'factura'
  return (
    !esPlantillaConsulta.value &&
    !esPlantillaAlta.value &&
    esConsultaRecuperada.value &&
    !modoEdicion.value &&
    puedeCrear.value &&
    docCopiable &&
    (tieneLineas.value || albaranesFacturaOtraVenta.value.length > 0) &&
    !esAbono.value
  )
})

function importeLinea(l: VentaLinea): number {
  const lineaBruto = Number(l.cantidad || 0) * Number(l.precio || 0)
  const lineaDto = lineaBruto * (Number(l.pjeDto || 0) / 100)
  return Math.round((lineaBruto - lineaDto) * 100) / 100
}

const totales = computed(() => {
  let bruto = 0
  const acumPorIva = new Map<number, number>()
  for (const l of lineas.value) {
    const art = String(l.articulo ?? '').trim()
    if (!art || art.toUpperCase() === 'NO') continue
    const lineaBruto = Number(l.cantidad || 0) * Number(l.precio || 0)
    const lineaDto = lineaBruto * (Number(l.pjeDto || 0) / 100)
    const neto = Math.round((lineaBruto - lineaDto) * 100) / 100
    bruto += lineaBruto
    const pje =
      Number(l.pjeIva) > 0
        ? Number(l.pjeIva)
        : Number(ficha.value?.pjeIva1) > 0
          ? Number(ficha.value?.pjeIva1)
          : 21
    acumPorIva.set(pje, (acumPorIva.get(pje) ?? 0) + neto)
  }
  let iva = 0
  let importe = 0
  let baseTotal = 0
  let descuentoCabecera = 0
  const pjeDtoCabecera = Number(ficha.value?.pjeDto ?? 0)
  for (const [pje, acum] of acumPorIva) {
    const total = Math.round(acum * 100) / 100
    const baseInicial = preciosIvaIncluido.value && pje > 0
      ? Math.round((total / (1 + pje / 100)) * 100) / 100
      : total
    const dtoBase = Math.round(baseInicial * (pjeDtoCabecera / 100) * 100) / 100
    const base = Math.round((baseInicial - dtoBase) * 100) / 100
    const cuota = pjeDtoCabecera !== 0 || !preciosIvaIncluido.value
      ? Math.round(base * (pje / 100) * 100) / 100
      : Math.round((total - baseInicial) * 100) / 100
    descuentoCabecera += dtoBase
    baseTotal += base
    iva += cuota
    importe += preciosIvaIncluido.value && pjeDtoCabecera === 0 ? total : base + cuota
  }
  const descuentoFidelizacion = Math.round(Number(ficha.value?.descuentoFidelizacion ?? 0) * 100) / 100
  return {
    bruto: Math.round(bruto * 100) / 100,
    descuento: Math.round(descuentoCabecera * 100) / 100,
    descuentoFidelizacion,
    iva: Math.round(iva * 100) / 100,
    importe:
      docKind.value === 'factura' && ficha.value?.importeFactura != null
        ? Number(ficha.value.importeFactura)
        : Math.round(Math.max(0, importe - descuentoFidelizacion) * 100) / 100,
    base: Math.round(baseTotal * 100) / 100,
    pjeRetIrpf: Number(ficha.value?.pjeRetIrpf ?? 0),
    basRetIrpf: Number(ficha.value?.basRetIrpf ?? 0),
    impRetIrpf: Number(ficha.value?.impRetIrpf ?? 0),
    importeLiquido: ficha.value?.importeLiquido ?? null,
  }
})

async function cargarPreciosIvaIncluido(empresa: string, opts?: { aplicarAlmacen?: boolean }) {
  const cod = String(empresa ?? '').trim()
  if (!cod) {
    preciosIvaIncluido.value = false
    return
  }
  try {
    const { data } = await api.get(`/api/mantenimiento/tiendas/${encodeURIComponent(cod)}`)
    preciosIvaIncluido.value = Boolean(data.swIva)
    if (opts?.aplicarAlmacen && ficha.value) {
      const alm = data.almacenCodigo
      ficha.value = {
        ...ficha.value,
        almacen: alm === null || alm === undefined || alm === '' ? null : Number(alm),
      }
    }
  } catch {
    preciosIvaIncluido.value = false
  }
}

async function cargarFormasPagoContado() {
  try {
    const { data } = await api.get('/api/mantenimiento/formas-pago', {
      params: { pageSize: 500, activo: true },
    })
    const items = Array.isArray(data?.items) ? data.items : Array.isArray(data) ? data : []
    formasPagoContado.value = items
      .filter((f: { cobroDeArqueo?: boolean; codigo?: string }) =>
        Boolean(f.cobroDeArqueo && String(f.codigo ?? '').trim())
      )
      .map((f: { codigo: string; descripcion?: string; vales?: boolean }) => ({
        codigo: String(f.codigo).trim(),
        descripcion: String(f.descripcion ?? f.codigo).trim(),
        vales: Boolean(f.vales),
      }))
  } catch {
    formasPagoContado.value = []
  }
}

const navItems = computed(() => busqueda.items)

const indiceNav = computed(() => {
  if (!ficha.value || esNuevo.value) return -1
  return busqueda.indiceDe(ficha.value)
})

function resumenDesdeDetalle(d: VentaDetalle): VentaResumen {
  return {
    empresa: d.empresa,
    tipo: d.tipo,
    albaran: d.albaran,
    fecha: d.fecha,
    cliente: d.cliente,
    razonSocial: d.razonSocial,
    puesto: d.puesto,
    vendedor: d.vendedor,
    estado: d.estado,
    importe: d.importe,
    facturada: d.facturada,
    bloqueado: d.bloqueado,
    factura: d.factura,
    facturaTipo: d.facturaTipo,
    sesion: d.sesion,
    albaranOrigenAbono: d.albaranOrigenAbono ?? null,
  }
}

/** Alta: cabecera completa (legacy PreGrabacion) para el INSERT; el nº lo asigna la API. */
function payloadAltaCompleto(): VentaPayload {
  const f = ficha.value!
  const vendedorPuesto = String(f.vendedor ?? '').trim()
  return {
    ...payloadDesdeFicha(),
    albaran: undefined,
    representante: String(f.representante ?? '').trim() || ' ',
    transporte: String(f.transporte ?? '').trim() || ' ',
    fpago1: String(f.formasPago?.[0]?.codigo ?? '').trim() || ' ',
    fpago2: '',
    actividad: 0,
    agente: agenteCliente.value || ' ',
    facturaTipo: 'R',
    empresaFacturacion: f.empresa,
    vendedor: vendedorPuesto || null,
    vendedorApertura: vendedorPuesto || null,
    tarifa: f.tarifa ?? 0,
    tipo: 'A',
  }
}

/** Las comisiones solo se envían si el usuario las ha tocado: así guardar no revalida las del pedido. */
const comisionesDocTocadas = ref(false)

type CampoComisionDoc =
  | 'proveedorComision'
  | 'importeComisionProveedor'
  | 'trabajadorComision1'
  | 'pjeComision1'
  | 'trabajadorComision2'
  | 'pjeComision2'

const tieneComisionesDoc = computed(() => {
  const f = ficha.value
  if (!f) return false
  return Boolean(
    String(f.proveedorComision ?? '').trim() ||
      Number(f.importeComisionProveedor) > 0 ||
      String(f.trabajadorComision1 ?? '').trim() ||
      String(f.trabajadorComision2 ?? '').trim()
  )
})

function cambiarComisionDoc(campo: CampoComisionDoc, valor: string | number) {
  const f = ficha.value
  if (!f) return
  if (String(f[campo] ?? '') === String(valor)) return
  ;(f as Record<string, unknown>)[campo] = valor
  comisionesDocTocadas.value = true
}

function payloadComisionesDoc(f: VentaDetalle): Partial<VentaPayload> {
  if (!comisionesDocTocadas.value) return {}
  return {
    proveedorComision: String(f.proveedorComision ?? '').trim(),
    importeComisionProveedor: Number(f.importeComisionProveedor) || 0,
    trabajadorComision1: String(f.trabajadorComision1 ?? '').trim(),
    pjeComision1: Number(f.pjeComision1) || 0,
    trabajadorComision2: String(f.trabajadorComision2 ?? '').trim(),
    pjeComision2: Number(f.pjeComision2) || 0,
  }
}

function payloadDesdeFicha(): VentaPayload {
  const f = ficha.value!
  return {
    ...payloadComisionesDoc(f),
    empresa: f.empresa,
    tipo: f.tipo || 'A',
    albaran: f.albaran > 0 ? f.albaran : undefined,
    puesto: f.puesto,
    cliente: f.cliente,
    razonSocial: f.razonSocial,
    razonSocial2: f.razonSocial2,
    nif: f.nif,
    fecha: f.fecha || undefined,
    vendedor: f.vendedor,
    vendedorApertura: f.vendedor,
    representante: f.representante,
    transporte: f.transporte,
    direccionEnvio: f.direccionEnvio,
    poblacionEnvio: f.poblacionEnvio,
    codigoPostalEnvio: f.codigoPostalEnvio,
    provinciaEnvio: f.provinciaEnvio,
    paisEnvio: f.paisEnvio,
    telefono: f.telefono,
    telefono2: f.telefono2,
    fax: f.fax,
    email: f.email,
    almacen: f.almacen,
    pedido: f.pedido,
    referencia1: f.referencia1,
    referencia2: f.referencia2,
    numeroDeSerie: f.numeroDeSerie,
    observaciones: f.observaciones,
    idioma: Number(f.idioma) || 0,
    clienteFinal: f.clienteFinal,
    // Ausente (undefined) = el servidor propone la aseguradora al crear; con valor o null se respeta.
    ...(f.aseguradoraCodigo !== undefined ? { aseguradoraCodigo: f.aseguradoraCodigo } : {}),
    comisionista: f.comisionista,
    pjeComision: Number(f.pjeComision) || 0,
    sujetoPasivo: !!f.sujetoPasivo,
    portes: f.portes,
    pjeIva1: Number(f.pjeIva1) > 0 ? Number(f.pjeIva1) : 21,
    fpago1: f.formasPago?.[0]?.codigo ?? '',
    fpago2: f.formasPago?.[1]?.codigo ?? '',
    impFpago1: Number(f.formasPago?.[0]?.importe ?? 0),
    impFpago2: Number(f.formasPago?.[1]?.importe ?? 0),
    ...(elegirModalidadAntes.value ? { modalidadEncargo: modalidadEncargo.value } : {}),
    lineas: lineas.value
      .filter((l) => String(l.articulo ?? '').trim())
      .map((l, i) => {
        const { clave: _clave, ...resto } = l
        if (String(resto.articulo ?? '').trim().toUpperCase() === 'NO') {
          return {
            ...resto,
            nroLin: i + 1,
            articulo: 'NO',
            cantidad: 0,
            precio: 0,
            pjeDto: 0,
            importe: 0,
            pjeIva: 0,
          }
        }
        return { ...resto, nroLin: i + 1, importe: importeLinea(l) }
      }),
  }
}

async function cargar() {
  if (!esEstaInstanciaActiva()) return

  if (route.query.plantillaConsulta === '1') {
    plantillaPeriodica.iniciarConsulta()
  } else if (route.query.plantillaPeriodica === '1') {
    plantillaPeriodica.iniciarAlta()
  }

  const esRutaNuevo = route.name === 'ventas-nuevo'
  if (esRutaNuevo) {
    // KeepAlive: al volver de otra pestaña no borrar borrador (cliente, líneas…).
    // Con una copia pendiente («Otra venta») se aplica siempre: si ya había un borrador de
    // nueva venta abierto, antes se ignoraba la copia y parecía que el botón no hacía nada.
    if (!esNuevo.value || copiaOtraVenta.pendiente) {
      iniciarNuevaVenta()
    } else {
      error.value = null
    }
    return
  }

  if (omitirProximaCarga.value) {
    omitirProximaCarga.value = false
    esNuevo.value = false
    modoEdicion.value = true
    pasoAlta.value = 'listo'
    if (!lineas.value.length) lineas.value = [lineaVacia()]
    mensaje.value = 'Introduzca articulos (Intro en codigo para buscar)'
    await focusArticuloLinea(0)
    return
  }

  const empresaRuta = String(route.params.empresa ?? '').trim()
  const tipoRuta = String(route.params.tipo ?? '').trim()
  const albaranRuta = Number(route.params.albaran)
  if (
    ficha.value &&
    (modoEdicion.value || esNuevo.value) &&
    String(ficha.value.empresa ?? '').trim() === empresaRuta &&
    String(ficha.value.tipo ?? '').trim() === tipoRuta &&
    Number(ficha.value.albaran) === albaranRuta
  ) {
    error.value = null
    return
  }

  const seq = ++cargaSeq
  loading.value = true
  error.value = null
  try {
    const data = await obtenerVenta(
      empresaRuta,
      tipoRuta,
      albaranRuta
    )
    // onMounted y onActivated disparan cargar a la vez. La respuesta vieja no debe
    // consumir «abrir en edición» ni apagar el modo edición de la respuesta nueva.
    if (!esEstaInstanciaActiva() || seq !== cargaSeq) return
    const prevEmpresa = String(ficha.value?.empresa ?? '').trim()
    const prevTipo = String(ficha.value?.tipo ?? '').trim()
    const prevAlbaran = Number(ficha.value?.albaran ?? 0)
    const mismaAbierta =
      abiertoDesdeEncargo.value &&
      prevEmpresa === String(data.empresa ?? '').trim() &&
      prevTipo === String(data.tipo ?? '').trim() &&
      prevAlbaran === Number(data.albaran)
    const bannerYaVisible = ficha.value != null && !esNuevo.value
    aplicarDetalle(data)
    esNuevo.value = false
    pasoAlta.value = 'listo'
    const forzarEdicion = busqueda.consumirAbrirEnEdicion({
      empresa: String(data.empresa ?? '').trim(),
      tipo: String(data.tipo ?? '').trim(),
      albaran: Number(data.albaran),
    })
    abiertoDesdeEncargo.value = forzarEdicion || mismaAbierta
    const bloqueadoDoc = Boolean(data.bloqueado || data.facturada)
    const sinArticulos = !(data.lineas ?? []).some((l) => {
      const art = String(l.articulo ?? '').trim()
      return art !== '' && art.toUpperCase() !== 'NO'
    })
    const sinCliente = !String(data.cliente ?? '').trim()
    // Tras alta de cabecera el layout remonta (:key=path). Tambien reabrir borradores sin lineas
    // o documentos sin cliente (estado inconsistente).
    modoEdicion.value = !bloqueadoDoc && (forzarEdicion || sinArticulos || sinCliente)
    if (abiertoDesdeEncargo.value && ficha.value && !bloqueadoDoc) {
      const puestoDoc = String(ficha.value.puesto ?? '').trim()
      const puestoPc = String(puesto.puestoCodigo ?? '').trim()
      if (puestoPc && (puestoDoc === '' || puestoDoc === '99')) {
        ficha.value = { ...ficha.value, puesto: puestoPc }
      }
      if (!String(ficha.value.vendedor ?? '').trim()) {
        await precargarVendedorDelPuesto()
      }
    }
    consumirPostVentaPendiente(data)
    if (modoEdicion.value) {
      const anadirLinea = forzarEdicion && !sinArticulos && !sinCliente
      if (!lineas.value.length || anadirLinea) lineas.value = [...lineas.value, lineaVacia()]
      if (sinCliente) {
        mensaje.value =
          'Falta el cliente. Intro vacío en Código = venta rápida; F4 o … para buscar.'
      } else {
        mensaje.value = sinArticulos
          ? 'Puede completar cabecera (p. ej. Referencia) e introducir articulos. Luego Guardar y finalizar.'
          : 'Albarán abierto. Puede cambiar las líneas o añadir otra. Luego Guardar y finalizar.'
        await focusArticuloLinea(anadirLinea ? lineas.value.length - 1 : 0)
      }
    }
    if (bannerYaVisible) {
      await nextTick()
      await bannerEncargo.value?.recargar()
    }
  } catch (e: unknown) {
    if (!esEstaInstanciaActiva() || seq !== cargaSeq) return
    error.value = extractApiError(e, 'No se pudo cargar la venta')
    ficha.value = null
  } finally {
    if (esEstaInstanciaActiva() && seq === cargaSeq) {
      loading.value = false
    }
  }
}

const pagosACuenta = ref<PagosACuentaRespuesta | null>(null)
const pagosError = ref<string | null>(null)
const pagosOcupado = ref(false)
/** Una carga antigua no debe tapar el pago que acaba de grabarse. */
let pagosCargaSeq = 0

async function cargarPagosACuenta(data: VentaDetalle) {
  if (!data.albaran || data.albaran <= 0) {
    pagosACuenta.value = null
    return
  }
  const seq = ++pagosCargaSeq
  try {
    const lista = await listarPagosACuenta(data.empresa, data.tipo, data.albaran)
    if (seq !== pagosCargaSeq) return
    if (
      !ficha.value ||
      ficha.value.albaran !== data.albaran ||
      ficha.value.empresa !== data.empresa ||
      ficha.value.tipo !== data.tipo
    ) {
      return
    }
    pagosACuenta.value = lista
    pagosError.value = null
    ficha.value = { ...ficha.value, pagoACuenta: lista.total }
  } catch (e: unknown) {
    if (seq !== pagosCargaSeq) return
    pagosError.value = extractApiError(e, 'No se pudieron cargar los pagos a cuenta')
  }
}

async function guardarPagoACuenta(payload: { nro: number | null; importe: number; formaPago: string }): Promise<boolean> {
  const venta = ficha.value
  if (!venta || pagosOcupado.value) return false
  pagosOcupado.value = true
  pagosError.value = null
  try {
    if (!String(venta.cliente ?? '').trim()) {
      pagosError.value = 'Indique el cliente antes del adelanto'
      return false
    }
    let empresa = venta.empresa
    let tipo = venta.tipo || 'A'
    let albaran = Number(venta.albaran)
    let altaDesdeAdelanto = false
    if (!(albaran > 0)) {
      if (!String(empresa).trim()) {
        pagosError.value = 'Seleccione la tienda'
        return false
      }
      // Sin artículos el albarán nacería con importe 0: primero las líneas.
      if (!tieneLineas.value) {
        pagosError.value = 'Introduzca al menos un artículo antes de anotar el adelanto'
        return false
      }
      const creada = await crearVenta(payloadAltaCompleto())
      aplicarDetalle(creada)
      busqueda.upsertResumen(resumenDesdeDetalle(creada))
      empresa = creada.empresa
      tipo = creada.tipo || 'A'
      albaran = creada.albaran
      altaDesdeAdelanto = true
    }
    pagosCargaSeq++
    const cuerpo = {
      importe: payload.importe,
      formaPago: payload.formaPago,
      puesto: String(ficha.value?.puesto || venta.puesto || ''),
    }
    const lista = payload.nro
      ? await actualizarPagoACuenta(empresa, tipo, albaran, payload.nro, cuerpo)
      : await crearPagoACuenta(empresa, tipo, albaran, cuerpo)
    pagosACuenta.value = lista
    if (
      ficha.value &&
      ficha.value.empresa === empresa &&
      ficha.value.tipo === tipo &&
      ficha.value.albaran === albaran
    ) {
      ficha.value = { ...ficha.value, pagoACuenta: lista.total }
    }
    if (altaDesdeAdelanto) {
      // Igual que Guardar en alta: el albarán ya existe; se abre por su ruta con datos de servidor.
      esNuevo.value = false
      modoEdicion.value = false
      pasoAlta.value = 'listo'
      mensaje.value = `Albarán ${albaran} grabado con el adelanto.`
      if (
        route.params.empresa !== empresa ||
        route.params.tipo !== tipo ||
        Number(route.params.albaran) !== albaran
      ) {
        void router.replace(destinoVenta(empresa, tipo, albaran))
      }
    }
    return true
  } catch (e: unknown) {
    pagosError.value = extractApiError(e, 'No se pudo guardar el pago a cuenta')
    return false
  } finally {
    pagosOcupado.value = false
  }
}

async function borrarPagoACuenta(nro: number) {
  const venta = ficha.value
  if (!venta || pagosOcupado.value) return
  pagosOcupado.value = true
  pagosError.value = null
  try {
    const lista = await eliminarPagoACuenta(venta.empresa, venta.tipo, venta.albaran, nro, venta.puesto)
    pagosACuenta.value = lista
    if (ficha.value) ficha.value = { ...ficha.value, pagoACuenta: lista.total }
  } catch (e: unknown) {
    pagosError.value = extractApiError(e, 'No se pudo borrar el pago a cuenta')
  } finally {
    pagosOcupado.value = false
  }
}

function aplicarDetalle(data: VentaDetalle) {
  const prevLineas = lineas.value
  comisionesDocTocadas.value = false
  ficha.value = data
  // La ficha del servidor no trae llevaSobre. Si se pierde aquí, el adelanto
  // escrito en el diálogo deja de contar y no se anota ni entra en caja.
  lineas.value = data.lineas?.length
    ? data.lineas.map((l, i) => {
        const anterior =
          prevLineas.find((p) => Number(p.nroLin) > 0 && Number(p.nroLin) === Number(l.nroLin)) ??
          prevLineas[i]
        return {
          ...l,
          clave: l.clave || claveLinea(),
          llevaSobre: l.llevaSobre === true || anterior?.llevaSobre === true,
        }
      })
    : [lineaVacia()]
  void cargarPreciosIvaIncluido(data.empresa)
  void resolverNombreVendedor(String(data.vendedor ?? ''))
  void cargarPagosACuenta(data)
}

function irA(v: VentaResumen) {
  // Misma pestaña al recorrer resultados (no apilar pestañas por albaran).
  router.replace(`/ventas/${encodeURIComponent(v.empresa)}/${encodeURIComponent(v.tipo)}/${v.albaran}`)
}

function claveAlbaranVenta(a: {
  empresa: string
  tipo: string
  albaran: number
}): string {
  return `${a.empresa}|${a.tipo}|${a.albaran}`
}

function clonarDetalleParaOtraVenta(
  orig: VentaDetalle,
  lineasOrigen: VentaLinea[]
): { ficha: VentaDetalle; lineas: VentaLinea[] } | null {
  const hoy = new Date().toISOString()
  const lineasCopia = lineasOrigen
    .filter((l) => {
      const art = String(l.articulo ?? '').trim()
      if (art.toUpperCase() === 'NO') {
        return String(l.descripcion ?? '').trim() !== ''
      }
      return art !== ''
    })
    .map((l) => {
      if (String(l.articulo ?? '').trim().toUpperCase() === 'NO') {
        return {
          articulo: 'NO',
          descripcion: l.descripcion,
          loteVenta: '',
          cantidad: 0,
          precio: 0,
          pjeDto: 0,
          pjeIva: 0,
          importe: 0,
        }
      }
      return {
        articulo: l.articulo,
        descripcion: l.descripcion,
        loteVenta: l.loteVenta ?? '',
        cantidad: l.cantidad,
        precio: l.precio,
        pjeDto: l.pjeDto,
        pjeIva: l.pjeIva,
        importe: importeLinea(l),
      }
    })
  if (!lineasCopia.length) return null

  const base = vacia()
  const fichaCopia: VentaDetalle = {
    ...base,
    empresa: orig.empresa,
    tipo: 'A',
    albaran: 0,
    fecha: hoy,
    cliente: orig.cliente,
    razonSocial: orig.razonSocial,
    razonSocial2: orig.razonSocial2,
    nif: orig.nif,
    puesto: orig.puesto,
    vendedor: orig.vendedor,
    representante: orig.representante,
    transporte: orig.transporte,
    direccionEnvio: orig.direccionEnvio,
    poblacionEnvio: orig.poblacionEnvio,
    codigoPostalEnvio: orig.codigoPostalEnvio,
    provinciaEnvio: orig.provinciaEnvio,
    paisEnvio: orig.paisEnvio,
    telefono: orig.telefono,
    telefono2: orig.telefono2,
    fax: orig.fax,
    email: orig.email,
    almacen: orig.almacen,
    referencia1: orig.referencia1,
    referencia2: orig.referencia2,
    numeroDeSerie: orig.numeroDeSerie,
    observaciones: orig.observaciones,
    pagoACuenta: 0,
    idioma: orig.idioma,
    clienteFinal: orig.clienteFinal,
    comisionista: orig.comisionista,
    pjeComision: orig.pjeComision,
    sujetoPasivo: orig.sujetoPasivo,
    portes: orig.portes,
    fechaEntrega: orig.fechaEntrega,
    tarifa: orig.tarifa ?? null,
    pjeIva1: orig.pjeIva1,
    pjeDto: orig.pjeDto,
    formasPago: orig.formasPago?.map((fp) => ({ ...fp })) ?? base.formasPago,
    lineas: [],
  }
  return { ficha: fichaCopia, lineas: lineasCopia }
}

function limpiarClienteEnFichaCopia() {
  if (!ficha.value) return
  ficha.value = {
    ...ficha.value,
    cliente: '',
    razonSocial: '',
    razonSocial2: '',
    nif: '',
    telefono: '',
    telefono2: '',
    fax: '',
    email: '',
    representante: '',
    transporte: '',
    portes: '',
    pjeDto: 0,
    tarifa: null,
    formasPago: [
      { codigo: '', importe: 0 },
      { codigo: '', importe: 0 },
    ],
  }
  clienteContado.value = false
  formaPagoCliente.value = ''
  agenteCliente.value = ''
}

async function aplicarAltaDesdeCopiaOtraVenta(copiaPendiente: {
  ficha: VentaDetalle
  lineas: VentaLinea[]
  elegirCliente: boolean
}) {
  pasoAlta.value = copiaPendiente.elegirCliente ? 'cliente' : 'listo'
  ficha.value = copiaPendiente.ficha
  lineas.value = copiaPendiente.lineas.map((l) => ({ ...l }))
  if (!lineas.value.length) lineas.value = [lineaVacia()]
  vendedorNombre.value = puesto.vendedorNombre || ''
  await puesto.cargarVendedorPuesto()
  await cargarPreciosIvaIncluido(ficha.value.empresa)
  await precargarVendedorDelPuesto()
  void resolverNombreVendedor(String(ficha.value.vendedor ?? ''))
  if (copiaPendiente.elegirCliente) {
    limpiarClienteEnFichaCopia()
    mensaje.value = 'Copia del albarán: elija otro cliente (Intro, F4 o … para buscar).'
    await nextTick()
    buscarClienteOpen.value = true
    await cabeceraForm.value?.focusCliente()
    return
  }
  const fp = String(ficha.value.formasPago?.[0]?.codigo ?? '').trim()
  if (fp) await resolverFormaPagoContado(fp)
  mensaje.value = 'Nueva venta copiada del albarán. Revise líneas y use Guardar y finalizar.'
  await focusArticuloLinea(0)
}

function iniciarNuevaVenta() {
  comisionesDocTocadas.value = false
  const copiaPendiente = copiaOtraVenta.consumir()
  iniciandoAltaVenta.value = true
  error.value = null
  mensaje.value = null
  esNuevo.value = true
  modoEdicion.value = true
  omitirProximaCarga.value = false
  // El banner del encargo se desmonta en el alta y no vuelve a avisar: el de la venta anterior no vale.
  albaranEsEncargo.value = false
  modalidadEncargo.value = 'recogida'
  buscarClienteOpen.value = false
  buscarArticuloOpen.value = false
  buscarVendedorOpen.value = false

  if (copiaPendiente) {
    void (async () => {
      try {
        await aplicarAltaDesdeCopiaOtraVenta(copiaPendiente)
      } finally {
        iniciandoAltaVenta.value = false
      }
    })()
    return
  }

  pasoAlta.value = 'tienda'
  clienteContado.value = false
  formaPagoCliente.value = ''
  agenteCliente.value = ''
  pagosACuenta.value = null
  pagosError.value = null
  ficha.value = vacia()
  lineas.value = [lineaVacia()]
  vendedorNombre.value = puesto.vendedorNombre || ''
  void (async () => {
    await puesto.cargarVendedorPuesto()
    await precargarVendedorDelPuesto()
    if (esPlantillaAlta.value) {
      mensaje.value =
        'Nueva plantilla periódica: elija cliente y líneas. Guarde y Finalice como Presupuesto.'
    }
    try {
      await intentarAvanzarAlPasoCliente()
    } finally {
      iniciandoAltaVenta.value = false
    }
  })()
}

/** Abre la ficha del cliente de la venta en su pestaña de Clientes; la venta queda como está. */
function abrirFichaCliente() {
  const codigo = String(ficha.value?.cliente ?? '').trim()
  if (!codigo || codigo.toUpperCase() === CLIENTE_SIN_NOMBRE) return
  void router.push({ path: '/mantenimiento/clientes', query: { ficha: codigo } })
}

function onNuevo() {
  if (route.name === 'ventas-nuevo') {
    iniciarNuevaVenta()
    return
  }
  router.push({ name: 'ventas-nuevo' })
}

function abrirOtraVenta() {
  if (!puedeOtraVenta.value || !ficha.value) return
  const lista = albaranesFacturaOtraVenta.value
  const necesitaElegirAlbaran =
    (docKind.value === 'factura' || docKind.value === 'ticket') && lista.length > 1
  if (necesitaElegirAlbaran) {
    const actual = lista.find(
      (a) =>
        a.empresa === ficha.value!.empresa &&
        a.tipo === ficha.value!.tipo &&
        a.albaran === ficha.value!.albaran
    )
    otraVentaAlbaranSeleccionado.value = actual ?? lista[0] ?? null
    otraVentaElegirAlbaranOpen.value = true
    return
  }
  otraVentaOpen.value = true
}

function continuarOtraVentaTrasElegirAlbaran() {
  if (!otraVentaAlbaranSeleccionado.value) return
  otraVentaElegirAlbaranOpen.value = false
  otraVentaOpen.value = true
}

async function resolverDetalleParaOtraVenta(): Promise<{
  orig: VentaDetalle
  lineasOrigen: VentaLinea[]
} | null> {
  const f = ficha.value
  if (!f) return null
  const sel = otraVentaAlbaranSeleccionado.value
  if (sel && claveAlbaranVenta(sel) !== claveAlbaranVenta(f)) {
    try {
      const data = await obtenerVenta(sel.empresa, sel.tipo, sel.albaran)
      return { orig: data, lineasOrigen: data.lineas ?? [] }
    } catch (e: unknown) {
      error.value = extractApiError(e, 'No se pudo cargar el albarán seleccionado')
      return null
    }
  }
  return { orig: f, lineasOrigen: lineas.value }
}

async function confirmarOtraVenta(elegirCliente: boolean) {
  otraVentaOpen.value = false
  loading.value = true
  error.value = null
  try {
    const det = await resolverDetalleParaOtraVenta()
    if (!det) return
    const copia = clonarDetalleParaOtraVenta(det.orig, det.lineasOrigen)
    if (!copia) {
      error.value = 'No hay líneas de artículo para copiar'
      return
    }
    copiaOtraVenta.preparar({
      ficha: copia.ficha,
      lineas: copia.lineas,
      elegirCliente,
    })
    otraVentaAlbaranSeleccionado.value = null
    if (route.name === 'ventas-nuevo') {
      iniciarNuevaVenta()
      return
    }
    router.push({ name: 'ventas-nuevo' })
  } catch (e: unknown) {
    copiaOtraVenta.cancelar()
    error.value = extractApiError(e, 'No se pudo copiar el albarán')
  } finally {
    loading.value = false
  }
}

/** Paso tienda → cliente (sin reservar número; solo prepara empresa/puesto/vendedor). */
async function avanzarDesdeTienda(): Promise<boolean> {
  if (!esNuevo.value || !ficha.value || loading.value) return false
  if (pasoAlta.value !== 'tienda') {
    return pasoAlta.value === 'cliente' || pasoAlta.value === 'listo'
  }
  if (!ficha.value.empresa.trim()) {
    error.value = 'Seleccione la tienda'
    return false
  }
  if (!puedeCrear.value) {
    error.value = 'No tiene permiso para crear ventas (rol sin accion Crear en Ventas)'
    return false
  }
  loading.value = true
  error.value = null
  try {
    ficha.value = {
      ...ficha.value,
      tipo: 'A',
      albaran: 0,
      puesto: ficha.value.puesto || puesto.puestoCodigo || '',
    }
    await cargarPreciosIvaIncluido(ficha.value.empresa, { aplicarAlmacen: true })
    await precargarVendedorDelPuesto()
    pasoAlta.value = 'cliente'
    mensaje.value = null
    return true
  } catch (e: unknown) {
    error.value = extractApiError(e, 'No se pudo preparar la venta')
    return false
  } finally {
    loading.value = false
  }
}

async function intentarAvanzarAlPasoCliente() {
  if (!esNuevo.value || pasoAlta.value !== 'tienda') return
  if (!ficha.value?.empresa.trim()) {
    await cabeceraForm.value?.focusTienda()
    return
  }
  const ok = await avanzarDesdeTienda()
  if (!ok || pasoAlta.value !== 'cliente') return
  await nextTick()
  await cabeceraForm.value?.focusCliente()
}

watch(
  () => (esNuevo.value && pasoAlta.value === 'tienda' ? String(ficha.value?.empresa ?? '').trim() : ''),
  (empresa, prev) => {
    if (iniciandoAltaVenta.value || !empresa || empresa === prev) return
    void intentarAvanzarAlPasoCliente()
  }
)

function onKeyEnter(e: KeyboardEvent) {
  // Solo captura Intro durante el alta de cabecera; no interferir con lineas/modales.
  if (!esNuevo.value || pasoAlta.value === 'listo') return
  if (buscarClienteOpen.value || buscarArticuloOpen.value) return
  const t = e.target
  if (t instanceof HTMLElement) {
    const tag = t.tagName
    if (tag === 'TEXTAREA' || (tag === 'INPUT' && t.closest('.lineas-panel'))) return
  }
  e.preventDefault()
  void onIntroCabecera()
}

function precioCampo(art: Record<string, unknown>, key: string): number {
  const raw = art[key]
  if (raw == null || raw === '') return 0
  return Number(raw) || 0
}

function precioSegunTarifa(art: Record<string, unknown>, tarifa: number | null | undefined): number {
  const n = tarifa && tarifa >= 1 && tarifa <= 9 ? tarifa : 1
  const deTarifa =
    n === 1
      ? precioCampo(art, 'precioVen1') || Number(art.precioVenta) || 0
      : precioCampo(art, `precioVen${n}`)
  if (deTarifa > 0 || n === 1) return deTarifa
  return precioCampo(art, 'precioVen1') || Number(art.precioVenta) || 0
}

async function resolverFormaPagoContado(codigoFpago: string): Promise<boolean> {
  const codigo = codigoFpago.trim()
  formaPagoCliente.value = codigo
  if (!codigo) {
    clienteContado.value = false
    return false
  }
  try {
    const { data } = await api.get(`/api/mantenimiento/formas-pago/${encodeURIComponent(codigo)}`)
    const contado = Boolean(data.cobroDeArqueo)
    clienteContado.value = contado
    return contado
  } catch {
    clienteContado.value = false
    return false
  }
}

async function aplicarComentarioEnLinea(index: number) {
  const linea = lineas.value[index]
  if (!linea) return
  linea.articulo = 'NO'
  linea.cantidad = 0
  linea.precio = 0
  linea.pjeDto = 0
  linea.importe = 0
  linea.pjeIva = 0
  if (!String(linea.descripcion ?? '').trim()) {
    linea.descripcion = ''
  }
  if (index === lineas.value.length - 1) {
    lineas.value.push(lineaVacia())
  }
  await focusDescripcionLinea(index)
}

async function aplicarArticuloEnLinea(
  index: number,
  art: Record<string, unknown>,
  fallbackCodigo: string,
  opts?: { unidadesPaquete?: number }
) {
  const linea = lineas.value[index]
  if (!linea) return
  const codigo = String(art.codigo ?? fallbackCodigo).trim()
  if (codigo.toUpperCase() === 'NO') {
    await aplicarComentarioEnLinea(index)
    return
  }
  const tarifaDoc = ficha.value?.tarifa
  const tarifa = tarifaDoc && tarifaDoc >= 1 && tarifaDoc <= 9 ? tarifaDoc : 1
  const precio = redondear2(precioSegunTarifa(art, tarifaDoc))
  if (!(precio > 0) && !confirmarArticuloSinPrecio({ codigo, descripcion: String(art.descripcion ?? '') }, tarifa)) {
    return
  }
  linea.articulo = codigo
  linea.descripcion = String(art.descripcion ?? '').trim()
  linea.precio = precio
  const uds = Number(opts?.unidadesPaquete)
  if (uds > 0 && (!linea.cantidad || linea.cantidad === 1)) {
    linea.cantidad = redondear2(uds)
  } else if (!linea.cantidad) {
    linea.cantidad = 1
  } else {
    linea.cantidad = redondear2(linea.cantidad)
  }
  linea.pjeIva = await pjeIvaArticulo(art, Number(linea.pjeIva) > 0 ? Number(linea.pjeIva) : 21)
  linea.pasaporteFitosanitario = Boolean(art.pasaporteFitosanitario)
  linea.lotePasaporte = Boolean(art.lotePasaporte)
  linea.registroSanitario =
    art.registroSanitario != null ? String(art.registroSanitario).trim() : null
  linea.llevaSobre = art.llevaSobre === true || art.llevaSobre === 1 || art.llevaSobre === '1'
  linea.regalo = false
  const oferta = await ofertaDeLinea(codigo)
  linea.pjeDto = oferta.pjeDto
  linea.importe = importeLinea(linea)
  if (index === lineas.value.length - 1) {
    lineas.value.push(lineaVacia())
  }
  if (oferta.regalo) {
    await insertarLineaRegalo(index + 1, oferta.regalo.articulo, oferta.regalo.cantidad)
  }
  enfocarTrasResolverArticulo(index)
}

async function pjeIvaArticulo(art: Record<string, unknown>, porDefecto: number): Promise<number> {
  const impuestoCodigo = String(art.impuestoCodigo ?? '').trim()
  if (!impuestoCodigo) return porDefecto
  try {
    const { data: imp } = await api.get(
      `/api/mantenimiento/impuestos/${encodeURIComponent(impuestoCodigo)}`
    )
    const pct = Number(imp.porcentajeIVA ?? imp.pjeIva ?? 0)
    return pct > 0 ? pct : porDefecto
  } catch {
    return porDefecto
  }
}

/** Artículo regalo de la oferta: va al precio de tarifa con el 100 % de descuento. */
async function insertarLineaRegalo(posicion: number, articulo: string, cantidad: number) {
  try {
    const { data: art } = await api.get<Record<string, unknown>>(
      `/api/mantenimiento/articulos/${encodeURIComponent(articulo)}`
    )
    const linea: VentaLinea = {
      articulo: String(art.codigo ?? articulo).trim(),
      descripcion: String(art.descripcion ?? '').trim(),
      cantidad: redondear2(cantidad),
      precio: redondear2(precioSegunTarifa(art, ficha.value?.tarifa)),
      pjeDto: 100,
      importe: 0,
      pjeIva: await pjeIvaArticulo(art, 21),
      llevaSobre: art.llevaSobre === true || art.llevaSobre === 1 || art.llevaSobre === '1',
      regalo: true,
    }
    lineas.value.splice(posicion, 0, linea)
  } catch (e: unknown) {
    error.value = extractApiError(e, `No se pudo añadir el artículo regalo ${articulo}`)
  }
}

async function ofertaDeLinea(articulo: string): Promise<OfertaLinea> {
  const sinOferta: OfertaLinea = { pjeDto: 0, regalo: null }
  const cliente = String(ficha.value?.cliente ?? '').trim()
  const empresa = String(ficha.value?.empresa ?? '').trim()
  if (!cliente || !empresa || cliente.toUpperCase() === 'ZZZZZZZZZ') return sinOferta
  try {
    const map = await ofertasLinea({
      cliente,
      empresa,
      fecha: String(ficha.value?.fecha ?? ''),
      articulos: [articulo],
    })
    return map[articulo.trim()] ?? sinOferta
  } catch {
    return sinOferta
  }
}

async function aplicarOfertasEnLineasVenta() {
  const cliente = String(ficha.value?.cliente ?? '').trim()
  const empresa = String(ficha.value?.empresa ?? '').trim()
  const arts = lineas.value
    .map((l) => String(l.articulo ?? '').trim())
    .filter((c) => c !== '' && c.toUpperCase() !== 'NO')
  if (!empresa || arts.length === 0) return
  try {
    const map = await porcentajesOfertaLinea({
      cliente,
      empresa,
      fecha: String(ficha.value?.fecha ?? ''),
      articulos: arts,
    })
    for (const linea of lineas.value) {
      const codigo = String(linea.articulo ?? '').trim()
      // pjeDto 100: regalo de una venta ya grabada (la marca regalo no se guarda).
      if (!codigo || codigo.toUpperCase() === 'NO' || linea.regalo || linea.pjeDto >= 100) continue
      if (!(codigo in map)) continue
      linea.pjeDto = map[codigo]
      linea.importe = importeLinea(linea)
    }
  } catch {
    /* se conserva el descuento que ya tenía la línea */
  }
}

function enfocarTrasResolverArticulo(index: number) {
  const linea = lineas.value[index]
  if (!linea) return
  if (esLineaComentario(linea)) {
    focusLineaCampo(index, 'descripcion')
    return
  }
  if (String(linea.descripcion ?? '').trim()) {
    focusLineaCampo(index, 'cantidad')
  } else {
    focusLineaCampo(index, 'descripcion')
  }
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
    const linea = lineas.value[idx]
    if (!linea) return
    linea.articulo = sel.codigo
    linea.descripcion = sel.etiqueta
    if (idx === lineas.value.length - 1) {
      lineas.value.push(lineaVacia())
    }
    enfocarTrasResolverArticulo(idx)
  }
}

/** Índice de la línea que está recibiendo la ráfaga del escáner. */
let barcodeLineaIdx = 0
const barcodeWatcher = createBarcodeScanWatcher(async (codigo) => {
  if (!puedeEditarLineas.value) return
  await resolverArticuloEnLinea(barcodeLineaIdx, codigo)
})

async function resolverArticuloEnLinea(index: number, codigo: string) {
  const q = String(codigo ?? '').trim()
  if (!q) {
    abrirBuscarArticulo(index)
    return
  }
  if (q.toUpperCase() === 'NO') {
    await aplicarComentarioEnLinea(index)
    return
  }
  try {
    const art = await resolverArticulo(q)
    await aplicarArticuloEnLinea(index, art, art.codigo, {
      unidadesPaquete: art.unidadesPaquete,
    })
    return
  } catch {
    /* búsqueda parcial */
  }
  try {
    const candidatos = await buscarArticulos(q, 50)
    if (candidatos.length === 1) {
      const cod = candidatos[0].codigo
      const { data: art } = await api.get<Record<string, unknown>>(
        `/api/mantenimiento/articulos/${encodeURIComponent(cod)}`,
      )
      await aplicarArticuloEnLinea(index, art, cod)
      return
    }
    if (candidatos.length > 1) {
      abrirBuscarArticulo(index)
      return
    }
  } catch {
    /* abrir modal */
  }
  abrirBuscarArticulo(index)
}

function onArticuloInput(index: number) {
  if (!puedeEditarLineas.value) return
  barcodeLineaIdx = index
  barcodeWatcher.onInput(String(lineas.value[index]?.articulo ?? ''))
}

const VENTA_LINEA_CAMPOS = [
  'articulo',
  'descripcion',
  'lote',
  'cantidad',
  'precio',
  'pjeDto',
] as const

type VentaLineaCampo = (typeof VENTA_LINEA_CAMPOS)[number]

function esTeclaIntroLinea(e: KeyboardEvent): boolean {
  return e.key === 'Enter' || e.key === 'NumpadEnter'
}

function lineaIdxDesdeTarget(target: EventTarget | null): number {
  const row = (target as HTMLElement | null)?.closest?.('tr[data-linea-idx]')
  if (!row) return -1
  const idx = Number(row.getAttribute('data-linea-idx'))
  return Number.isFinite(idx) ? idx : -1
}

function campoLineaDesdeTarget(target: EventTarget | null): VentaLineaCampo | null {
  if (!(target instanceof HTMLElement)) return null
  if (target.closest('.col-art')) return 'articulo'
  const td = target.closest('td[data-linea-field]')
  if (!td) return null
  const f = td.getAttribute('data-linea-field')
  if (!f || !VENTA_LINEA_CAMPOS.includes(f as VentaLineaCampo)) return null
  return f as VentaLineaCampo
}

function camposNavegablesLinea(l: VentaLinea): VentaLineaCampo[] {
  if (esLineaComentario(l)) return ['articulo', 'descripcion']
  return [...VENTA_LINEA_CAMPOS]
}

function focusLineaCampo(idx: number, field: VentaLineaCampo) {
  void nextTick(() => {
    const row = document.querySelector(`tr[data-linea-idx="${idx}"]`)
    if (!row) return
    if (field === 'articulo') {
      const el = row.querySelector<HTMLInputElement>('.col-art input')
      if (el && !el.readOnly) {
        el.focus()
        el.select()
      }
      return
    }
    const td = row.querySelector(`td[data-linea-field="${field}"]`)
    const el = td?.querySelector('input')
    if (el && !el.readOnly && !el.disabled) {
      el.focus()
      el.select()
    }
  })
}

async function onArticuloIntroVenta(idx: number) {
  barcodeWatcher.cancel()
  const linea = lineas.value[idx]
  const codigo = String(linea?.articulo ?? '').trim()
  if (!codigo) {
    abrirBuscarArticulo(idx)
    return
  }
  if (codigo.toUpperCase() === 'NO') {
    await aplicarComentarioEnLinea(idx)
    return
  }
  const desc = String(linea?.descripcion ?? '').trim()
  if (desc && String(linea?.articulo ?? '').trim() === codigo) {
    focusLineaCampo(idx, 'cantidad')
    return
  }
  await resolverArticuloEnLinea(idx, codigo)
}

async function avanzarSiguienteLineaVenta(idx: number) {
  const linea = lineas.value[idx]
  if (linea && !esLineaComentario(linea)) {
    linea.importe = importeLinea(linea)
  }
  if (idx === lineas.value.length - 1) {
    lineas.value.push(lineaVacia())
  }
  await nextTick()
  focusLineaCampo(idx + 1, 'articulo')
}

function onLineasPanelKeydown(e: KeyboardEvent) {
  if (!puedeEditarLineas.value) {
    if (
      (esTeclaIntroLinea(e) || e.key === 'F4') &&
      !tieneCliente.value
    ) {
      error.value = 'Seleccione el cliente antes de introducir artículos'
      abrirBuscarCliente()
    } else if (soloLectura.value && puedeEditar.value && !bloqueado.value) {
      modoEdicion.value = true
    }
    return
  }

  const target = e.target
  if (!(target instanceof HTMLInputElement) || target.readOnly || target.disabled) return

  const idx = lineaIdxDesdeTarget(target)
  if (idx < 0) return

  if (e.key === 'F4' && target.closest('.col-art')) {
    e.preventDefault()
    e.stopPropagation()
    barcodeWatcher.cancel()
    abrirBuscarArticulo(idx)
    return
  }

  if (e.key === 'ArrowUp') {
    e.preventDefault()
    e.stopPropagation()
    const field = campoLineaDesdeTarget(target)
    if (field && idx > 0) focusLineaCampo(idx - 1, field)
    return
  }

  if (e.key === 'ArrowDown') {
    e.preventDefault()
    e.stopPropagation()
    const field = campoLineaDesdeTarget(target)
    if (field && idx < lineas.value.length - 1) focusLineaCampo(idx + 1, field)
    return
  }

  if (e.key === 'Delete') {
    e.preventDefault()
    e.stopPropagation()
    removeLinea(idx)
    const nextIdx = Math.min(idx, lineas.value.length - 1)
    focusLineaCampo(nextIdx, 'articulo')
    return
  }

  if (!esTeclaIntroLinea(e)) return

  if (target.closest('.col-art')) {
    e.preventDefault()
    e.stopPropagation()
    void onArticuloIntroVenta(idx)
    return
  }

  const field = campoLineaDesdeTarget(target)
  if (!field || field === 'articulo') return
  const linea = lineas.value[idx]
  if (!linea) return
  const nav = camposNavegablesLinea(linea)
  const pos = nav.indexOf(field)
  if (pos < 0) return

  e.preventDefault()
  e.stopPropagation()
  target.blur()

  if (pos < nav.length - 1) {
    focusLineaCampo(idx, nav[pos + 1])
    return
  }
  void avanzarSiguienteLineaVenta(idx)
}

async function onArticuloKeydown(e: KeyboardEvent, index: number) {
  if (!puedeEditarLineas.value) return
  if (e.key === 'F4') {
    e.preventDefault()
    e.stopPropagation()
    barcodeWatcher.cancel()
    abrirBuscarArticulo(index)
    return
  }
  if (esTeclaIntroLinea(e)) {
    e.preventDefault()
    e.stopPropagation()
    barcodeWatcher.cancel()
    void onArticuloIntroVenta(index)
  }
}

async function onIntroCabecera() {
  if (!esNuevo.value || !ficha.value || loading.value) return
  error.value = null

  if (pasoAlta.value === 'tienda') {
    const ok = await avanzarDesdeTienda()
    if (ok) {
      await nextTick()
      await cabeceraForm.value?.focusCliente()
    }
    return
  }

  if (pasoAlta.value === 'cliente') {
    const codigo = String(ficha.value.cliente ?? '').trim()
    await confirmarCliente(codigo || CLIENTE_SIN_NOMBRE, { abrirBusquedaSiNoExiste: Boolean(codigo) })
  }
}

async function abrirBuscarCliente(codigoSugerido?: string) {
  if (esNuevo.value && pasoAlta.value === 'tienda') {
    await intentarAvanzarAlPasoCliente()
  }
  if (soloLectura.value) {
    if (!puedeEditar.value || bloqueado.value) return
    modoEdicion.value = true
  }
  const desdeCampo = String(codigoSugerido ?? ficha.value?.cliente ?? '').trim()
  clienteBusquedaInicial.value = desdeCampo
  buscarClienteOpen.value = true
}

async function onClienteKeydown(e: KeyboardEvent) {
  if (esNuevo.value && pasoAlta.value === 'tienda') {
    if (e.key === 'Enter' || e.key === 'F4') {
      e.preventDefault()
      e.stopPropagation()
      await intentarAvanzarAlPasoCliente()
      if (e.key === 'F4' && pasoAlta.value === 'cliente') {
        buscarClienteOpen.value = true
      }
    }
    return
  }
  if (soloLectura.value) {
    if (!puedeEditar.value || bloqueado.value) return
    modoEdicion.value = true
  }
  if (e.key === 'F4') {
    e.preventDefault()
    e.stopPropagation()
    abrirBuscarCliente()
    return
  }
  if (e.key !== 'Enter') return
  e.preventDefault()
  e.stopPropagation()
  const codigo = String(ficha.value?.cliente ?? '').trim()
  if (!codigo) {
    await confirmarCliente(CLIENTE_SIN_NOMBRE)
    return
  }
  await confirmarCliente(codigo, { abrirBusquedaSiNoExiste: true })
}

async function cargarDatosCliente(codigo: string): Promise<{
  sel: { codigo: string; etiqueta: string }
  cli: Record<string, unknown>
}> {
  const cod = codigo.trim()
  if (!cod) {
    throw new Error('Codigo de cliente vacio')
  }
  try {
    // El listado responde 200 aunque no coincida. El GET por código responde 404
    // y la consola se llena al confirmar un texto que no es un código.
    const { data: lista } = await api.get('/api/mantenimiento/clientes', {
      params: { q: cod, page: 1, pageSize: 20 },
    })
    const items = (lista.items ?? []) as { codigo?: string }[]
    const exacto = items.find(
      (i) => String(i.codigo ?? '').trim().toUpperCase() === cod.toUpperCase()
    )
    const elegido = exacto ?? (items.length === 1 ? items[0] : null)
    if (!elegido) {
      throw new Error('Cliente no encontrado')
    }
    const codigoReal = String(elegido.codigo ?? cod).trim()
    const { data: cli } = await api.get(
      `/api/mantenimiento/clientes/${encodeURIComponent(codigoReal)}`
    )
    return {
      sel: { codigo: String(cli.codigo ?? codigoReal), etiqueta: String(cli.nombre ?? '') },
      cli: cli as Record<string, unknown>,
    }
  } catch (e: unknown) {
    if (cod.toUpperCase() === CLIENTE_SIN_NOMBRE) {
      return {
        sel: { codigo: CLIENTE_SIN_NOMBRE, etiqueta: '' },
        cli: { codigo: CLIENTE_SIN_NOMBRE, nombre: '', nif: '' },
      }
    }
    throw e
  }
}

async function confirmarCliente(
  codigo: string,
  opts?: { abrirBusquedaSiNoExiste?: boolean; ventaRapida?: boolean }
) {
  await onClienteSeleccionado({ codigo, etiqueta: '' }, opts)
}

function correoDelCliente(cli: Record<string, unknown>, facturaTipo: string): string {
  const general = String(cli.email ?? '').trim()
  const facturas = String(cli.emailFacturacion ?? '').trim()
  const albaranes = String(cli.emailAlbaranes ?? '').trim()
  const esFactura = ['F', 'A'].includes(facturaTipo.trim().toUpperCase())
  if (esFactura) return facturas || general
  return albaranes || general
}

function paisPropuesto(cli: Record<string, unknown>, actual: string): string {
  const pais = String(cli.paisEnvio ?? cli.pais ?? actual ?? '').trim()
  if (pais) return pais
  const cp = String(cli.codigoPostalEnvio ?? cli.codigoPostal ?? '').trim()
  return paisDesdeCodigoPostal(cp)?.pais || actual
}

function idiomaPropuesto(cli: Record<string, unknown>, actual: string): number {
  // El idioma de la ficha del cliente manda sobre el del país (vacío = automático).
  const propio = cli.idioma
  if (propio !== null && propio !== undefined && String(propio).trim() !== '') {
    const n = Number(propio)
    if (n === 0 || n === 1 || n === 2 || n === 3) return n
  }
  const pais = paisPropuesto(cli, actual)
  const porCp = paisDesdeCodigoPostal(String(cli.codigoPostalEnvio ?? cli.codigoPostal ?? ''))
  if (porCp && !String(cli.pais ?? '').trim() && !String(cli.paisEnvio ?? '').trim()) return porCp.idioma
  return idiomaDePais(pais)
}

async function aplicarClienteEnFicha(
  sel: { codigo: string; etiqueta: string },
  cli: Record<string, unknown>
) {
  if (!ficha.value) return
  const vendedorPuesto = String(ficha.value.vendedor ?? '').trim()
  const representanteCli = (() => {
    const v = cli.vendedor
    if (v === true || v === false || v == null) return ''
    const s = String(v).trim()
    if (!s || s.toLowerCase() === 'true' || s.toLowerCase() === 'false') return ''
    return s
  })()
  const transporteCli = String(cli.transportista ?? cli.transporte ?? '').trim()
  const fpagoCli = String(cli.formaPago ?? '').trim()
  ficha.value = {
    ...ficha.value,
    cliente: String(cli.codigo ?? sel.codigo).trim(),
    razonSocial: String(cli.nombre ?? sel.etiqueta ?? '').trim(),
    razonSocial2: cli.razonSocial2 != null ? String(cli.razonSocial2) : '',
    nif: cli.nif != null ? String(cli.nif) : '',
    telefono: String(cli.telefono1 ?? '').trim() || String(ficha.value.telefono ?? ''),
    direccionEnvio:
      String(cli.direccionEnvio ?? cli.direccion ?? '').trim() ||
      String(ficha.value.direccionEnvio ?? ''),
    poblacionEnvio:
      String(cli.poblacionEnvio ?? cli.poblacion ?? '').trim() ||
      String(ficha.value.poblacionEnvio ?? ''),
    codigoPostalEnvio:
      String(cli.codigoPostalEnvio ?? cli.codigoPostal ?? '').trim() ||
      String(ficha.value.codigoPostalEnvio ?? ''),
    provinciaEnvio:
      String(cli.provinciaEnvio ?? cli.provincia ?? '').trim() ||
      String(ficha.value.provinciaEnvio ?? ''),
    telefono2: cli.telefono2 != null ? String(cli.telefono2) : '',
    fax: cli.fax != null ? String(cli.fax) : '',
    email: correoDelCliente(cli, String(ficha.value.facturaTipo ?? '')),
    representante: representanteCli,
    transporte: transporteCli,
    portes: '',
    vendedor: vendedorPuesto,
    pjeDto: Number(cli.dto1 ?? 0),
    // La forma de pago pertenece al cliente seleccionado. Si el nuevo cliente
    // no tiene ninguna, no conservar la del cliente anterior.
    formasPago: [{ codigo: fpagoCli, importe: 0 }, { codigo: '', importe: 0 }],
    tarifa: cli.tarifa != null && cli.tarifa !== '' ? Number(cli.tarifa) : null,
    paisEnvio: paisPropuesto(cli, String(ficha.value.paisEnvio ?? '')),
    idioma: idiomaPropuesto(cli, String(ficha.value.paisEnvio ?? '')),
  }
  // Albarán nuevo: los comisionistas del cliente se proponen en el panel de comisiones. No se tocan
  // si ya se han escrito a mano antes de elegir el cliente.
  if (esNuevo.value && !comisionesDocTocadas.value) {
    proponerComisionesDesdeCliente(cli)
  }
  await resolverFormaPagoContado(fpagoCli)
  await aplicarOfertasEnLineasVenta()
  await cabeceraForm.value?.cargarDirecciones()
}

/** Copia los comisionistas de la ficha del cliente al albarán nuevo (solo los que tienen porcentaje). */
function proponerComisionesDesdeCliente(cli: Record<string, unknown>) {
  const f = ficha.value
  if (!f) return
  const t1 = String(cli.trabajadorComision1 ?? '').trim()
  const p1 = Number(cli.pjeComision1) || 0
  const t2 = String(cli.trabajadorComision2 ?? '').trim()
  const p2 = Number(cli.pjeComision2) || 0
  if (!((t1 && p1 > 0) || (t2 && p2 > 0))) return
  f.trabajadorComision1 = t1 && p1 > 0 ? t1 : ''
  f.pjeComision1 = t1 && p1 > 0 ? p1 : 0
  f.trabajadorComision2 = t2 && p2 > 0 ? t2 : ''
  f.pjeComision2 = t2 && p2 > 0 ? p2 : 0
  comisionesDocTocadas.value = true
}

async function onClienteSeleccionado(
  sel: { codigo: string; etiqueta: string },
  opts?: { abrirBusquedaSiNoExiste?: boolean; ventaRapida?: boolean }
) {
  buscarClienteOpen.value = false
  if (!ficha.value) return
  if (esNuevo.value && pasoAlta.value === 'tienda') {
    const ok = await avanzarDesdeTienda()
    if (!ok) return
  }
  loading.value = true
  error.value = null
  try {
    const { sel: resolved, cli } = await cargarDatosCliente(sel.codigo)
    await aplicarClienteEnFicha(resolved, cli)
    agenteCliente.value = String(cli.agenteOrigen ?? cli.agente ?? '').trim()

    // Alta: la venta vive en memoria hasta Guardar y finalizar (no consume numeracion).
    if (esNuevo.value) {
      pasoAlta.value = 'listo'
      mensaje.value = null
      if (opts?.ventaRapida) {
        await cabeceraForm.value?.focusRazonSocial()
      } else {
        await focusArticuloLinea(0)
      }
      return
    }

    modoEdicion.value = true
    const saved = await actualizarVenta(
      ficha.value.empresa,
      ficha.value.tipo,
      ficha.value.albaran,
      payloadDesdeFicha()
    )
    aplicarDetalle(saved)
    if (esTicketCerrado.value) {
      if (tieneDatosFactura.value) {
        modoEdicion.value = false
        mensaje.value = 'Datos fiscales guardados. Ya puede pasarlo a factura.'
      } else {
        modoEdicion.value = true
        mensaje.value = faltanteDatosFactura()
          ? `Cliente asignado. ${faltanteDatosFactura()}`
          : 'Cliente asignado. Pulse Guardar.'
      }
      busqueda.upsertResumen(resumenDesdeDetalle(saved))
      return
    }
    modoEdicion.value = true
    mensaje.value = 'Cliente asignado. Puede editar líneas y Guardar.'
    busqueda.upsertResumen(resumenDesdeDetalle(saved))
    await focusArticuloLinea(0)
  } catch (e: unknown) {
    if (opts?.abrirBusquedaSiNoExiste) {
      error.value = 'Cliente no encontrado. Selecciónelo en la búsqueda.'
      await abrirBuscarCliente(sel.codigo)
    } else {
      error.value = extractApiError(e, 'No se pudo asignar el cliente')
    }
  } finally {
    loading.value = false
  }
}

async function usarVentaRapida() {
  if (!esNuevo.value || pasoAlta.value !== 'cliente' || loading.value) return
  await confirmarCliente(CLIENTE_SIN_NOMBRE, { ventaRapida: true })
}

async function abrirAltaCliente() {
  if (loading.value) return
  if (esNuevo.value && pasoAlta.value === 'tienda') {
    const ok = await avanzarDesdeTienda()
    if (!ok) return
  }
  if (soloLectura.value) {
    if (!puedeEditar.value || bloqueado.value) return
    modoEdicion.value = true
  }
  altaClienteOpen.value = true
}

async function onClienteCreado(codigo: string) {
  altaClienteOpen.value = false
  await confirmarCliente(codigo)
}

function onModificar() {
  if (bloqueado.value) {
    error.value = 'Documento facturado: no se puede modificar'
    return
  }
  modoEdicion.value = true
}

function onCancelar() {
  if (esPlantillaConsulta.value && modoEdicion.value) {
    modoEdicion.value = false
    void cargar()
    return
  }
  if (esPlantillaAlta.value && (esNuevo.value || !ficha.value?.albaran)) {
    plantillaPeriodica.cancelar()
    router.push({ name: 'albaranes-periodicos' })
    return
  }
  if (esNuevo.value) {
    // Nada grabado todavia: solo confirmar si hay datos escritos que se perderian.
    if (tieneCliente.value || tieneLineas.value) {
      confirmCancelarAlta.value = true
      return
    }
    router.push('/ventas')
    return
  }
  modoEdicion.value = false
  cargar()
}

function confirmarCancelarVentaNueva() {
  confirmCancelarAlta.value = false
  // KeepAlive conserva esta vista al volver al grid. Si esNuevo sigue a true,
  // la siguiente «Nueva venta» reabre el borrador descartado.
  esNuevo.value = false
  modoEdicion.value = false
  pasoAlta.value = 'tienda'
  ficha.value = null
  lineas.value = []
  clienteContado.value = false
  formaPagoCliente.value = ''
  agenteCliente.value = ''
  error.value = null
  mensaje.value = null
  router.push('/ventas')
}

async function onGuardar() {
  if (!ficha.value || !puedeGuardar.value) return
  if (pagosOcupado.value) {
    error.value = 'Espere a que se anote el adelanto'
    return
  }
  if (!ficha.value.empresa.trim()) {
    error.value = 'Seleccione la tienda'
    return
  }
  if (!tieneCliente.value) {
    error.value = 'Indique el cliente antes de guardar'
    abrirBuscarCliente()
    return
  }
  if (!tieneLineas.value && !esTicketCerrado.value) {
    error.value = 'Introduzca al menos un articulo antes de guardar'
    return
  }
  loading.value = true
  error.value = null
  mensaje.value = null
  try {
    const yaGrabado = Number(ficha.value.albaran) > 0
    const saved =
      esNuevo.value && !yaGrabado
        ? await crearVenta(payloadAltaCompleto())
        : await actualizarVenta(
            ficha.value.empresa,
            ficha.value.tipo,
            ficha.value.albaran,
            payloadDesdeFicha()
          )
    aplicarDetalle(saved)
    esNuevo.value = false
    modoEdicion.value = false
    mensaje.value = esPlantillaConsulta.value
      ? 'Plantilla actualizada.'
      : esPlantillaAlta.value
        ? 'Documento guardado. Finalice como Presupuesto para registrar la plantilla periódica.'
        : esTicketCerrado.value
          ? tieneDatosFactura.value
            ? 'Datos fiscales guardados. Ya puede pasarlo a factura.'
            : `Datos guardados. ${faltanteDatosFactura()}`
          : tieneLineas.value
            ? 'Albarán guardado. Ya puede finalizarlo.'
            : 'Venta guardada'
    busqueda.upsertResumen(resumenDesdeDetalle(saved))
    if (
      route.params.empresa !== saved.empresa ||
      route.params.tipo !== saved.tipo ||
      Number(route.params.albaran) !== saved.albaran
    ) {
      router.replace(destinoVenta(saved.empresa, saved.tipo, saved.albaran))
    }
  } catch (e: unknown) {
    error.value = extractApiError(e, 'No se pudo guardar')
  } finally {
    loading.value = false
  }
}

function onBorrar() {
  if (!ficha.value || bloqueado.value || esTicketCerrado.value) return
  confirmBorrar.value = true
}

async function confirmarBorrar() {
  confirmBorrar.value = false
  if (!ficha.value) return
  loading.value = true
  try {
    const key = {
      empresa: ficha.value.empresa,
      tipo: ficha.value.tipo,
      albaran: ficha.value.albaran,
    }
    if (esPlantillaConsulta.value) {
      try {
        await eliminarAlbaranPeriodico(key.empresa, key.tipo, key.albaran)
      } catch (e: unknown) {
        const status = (e as { response?: { status?: number } })?.response?.status
        if (status !== 404) throw e
      }
    }
    await eliminarVenta(key.empresa, key.tipo, key.albaran)
    busqueda.quitar(key)
    if (esPlantillaConsulta.value) {
      plantillaPeriodica.cancelar()
      router.push({ name: 'albaranes-periodicos' })
    } else {
      router.push('/ventas')
    }
  } catch (e: unknown) {
    error.value = extractApiError(e, 'No se pudo borrar')
  } finally {
    loading.value = false
  }
}

async function onFinalizar() {
  if (!ficha.value || esPlantillaConsulta.value) return
  if (bloqueado.value && !esTicketCerrado.value) return
  // Encargos antiguos quedaron en el puesto 99: el cobro debe entrar en la sesión de este puesto.
  if (docDeEncargo.value && !esNuevo.value && !modoEdicion.value && !esTicketCerrado.value) {
    const puestoDoc = String(ficha.value.puesto ?? '').trim()
    const puestoPc = String(puesto.puestoCodigo ?? '').trim()
    if (puestoPc && (puestoDoc === '' || puestoDoc === '99')) {
      loading.value = true
      try {
        ficha.value = { ...ficha.value, puesto: puestoPc }
        const saved = await actualizarVenta(
          ficha.value.empresa,
          ficha.value.tipo,
          ficha.value.albaran,
          payloadDesdeFicha()
        )
        aplicarDetalle(saved)
      } catch (e: unknown) {
        error.value = extractApiError(e, 'No se pudo asignar el puesto al albarán')
        return
      } finally {
        loading.value = false
      }
    }
  }
  if (!tieneVendedor.value) {
    await precargarVendedorDelPuesto()
  }
  if (!tieneVendedor.value) {
    error.value = 'Seleccione el vendedor en la cabecera para finalizar.'
    finalizarTrasVendedor.value = true
    abrirBuscarVendedor()
    return
  }
  const fpago =
    String(ficha.value.formasPago?.[0]?.codigo ?? '').trim() || formaPagoCliente.value
  if (fpago) {
    await resolverFormaPagoContado(fpago)
  } else if (ficha.value.cliente) {
    try {
      const { data: cli } = await api.get(
        `/api/mantenimiento/clientes/${encodeURIComponent(ficha.value.cliente)}`
      )
      await resolverFormaPagoContado(String(cli.formaPago ?? ''))
    } catch {
      clienteContado.value = false
    }
  }
  if (esTicketCerrado.value) {
    tipoFinal.value = 'F'
    rellenarDatosFacturaFinal()
  } else if (esPlantillaAlta.value) {
    tipoFinal.value = 'P'
  } else {
    tipoFinal.value = clienteContado.value ? 'T' : 'A'
  }
  if (!tiposFinalDisponibles.value.some((t) => t.codigo === tipoFinal.value)) {
    tipoFinal.value = tiposFinalDisponibles.value[0]?.codigo ?? (esPlantillaAlta.value ? 'P' : 'T')
  }
  await cargarFormasPagoContado()
  const preferida =
    fpago ||
    formaPagoCliente.value ||
    String(ficha.value.formasPago?.[0]?.codigo ?? '').trim()
  if (preferida && formasPagoContado.value.some((f) => f.codigo === preferida)) {
    fpagoFinal.value = preferida
  } else {
    fpagoFinal.value = formasPagoContado.value[0]?.codigo ?? preferida ?? ''
  }
  aplicarPuntosFinal.value = false
  valeNumeroFinal.value = ''
  valeCodigoFinal.value = 0
  valeSaldoFinal.value = 0
  valeAvisoFinal.value = ''
  fpago2Final.value = ''
  importeParteFinal.value = ''
  importeAdelantoFinal.value = ''
  if (ticketDeshabilitado.value && tipoFinal.value === 'T') tipoFinal.value = 'A'
  puntosCanjeFinal.value = null
  const clienteFinal = String(ficha.value.cliente ?? '').trim()
  const importeFinal = Number(totales.value.importe ?? ficha.value.importe ?? 0)
  if (clienteFinal && importeFinal > 0 && !esPlantillaAlta.value) {
    try {
      const canje = await puntosCanjeDisponible(ficha.value.empresa, clienteFinal, importeFinal)
      puntosCanjeFinal.value = canje.aplica ? canje : null
      aplicarPuntosFinal.value = canje.aplica
    } catch {
      puntosCanjeFinal.value = null
    }
  }
  finalizarOpen.value = true
  await nextTick()
  if (pedirNumeroValeFinal.value) valeInputFinal.value?.focus()
}

function onImprimir() {
  if (!puedeImprimir.value || !ficha.value) return
  error.value = null
  mensaje.value = null
  postVentaError.value = null
  // Albarán o presupuesto: primero la ventana de tipo (ticket, albarán, factura).
  if (imprimirEligeTipo.value && !modoEdicion.value) {
    void onFinalizar()
    return
  }
  formatoImpresionOpen.value = true
}

function resolverOpcionesImpresion(modo: ModoImpresionPrecios | null) {
  opcionesImpresionOpen.value = false
  const resolver = resolverModoImpresion
  resolverModoImpresion = null
  resolver?.(modo)
}

/**
 * Albarán de crédito y factura de contado: pregunta con qué precios imprimir
 * (tarifa del cliente, PVP, ambas o, en albaranes, sin valorar). Lo guardado no cambia.
 * Devuelve null si el usuario cancela.
 */
async function elegirModoImpresion(
  formato?: 'ticket' | 'a4' | 'albaran' | 'auto'
): Promise<ModoImpresionPrecios | null> {
  if (formato === 'ticket') return 'cliente'
  const esAlbaran = docKind.value === 'albaran' || formato === 'albaran'
  if (!esAlbaran && !esFacturaContado.value) return 'cliente'
  // Sin precios de tarifa las versiones con/sin tarifa serían iguales: solo se pregunta en albaranes (sin valorar).
  const conTarifa = preciosAfectadosPorTarifa(ficha.value?.lineas)
  if (!conTarifa && !esAlbaran) return 'cliente'
  opcionesImpresionConTarifa.value = conTarifa
  opcionesImpresionSinValorar.value = esAlbaran
  opcionesImpresionOpen.value = true
  return new Promise((resolve) => {
    resolverModoImpresion = resolve
  })
}

async function onElegirFormatoImpresion(formato: 'ticket' | 'a4' | 'albaran') {
  formatoImpresionOpen.value = false
  if (!puedeImprimir.value || !ficha.value) return
  error.value = null
  mensaje.value = null
  let modoPrecios: ModoImpresionPrecios = 'cliente'
  if (formato === 'a4' || formato === 'albaran') {
    const elegido = await elegirModoImpresion(formato)
    if (!elegido) return
    modoPrecios = elegido
    const titulo =
      formato === 'albaran'
        ? `Albarán · Alb. ${ficha.value.albaran}`
        : `${etiquetaA4Impresion.value} · Alb. ${ficha.value.albaran}`
    if (!preview.abrir(titulo)) {
      error.value = 'Permita las ventanas emergentes para previsualizar el documento'
      return
    }
  }
  loading.value = true
  try {
    const res = await prepararOImprimirVenta(ficha.value, {
      puestoCodigo: String(puesto.puestoCodigo || ficha.value.puesto || ''),
      formato,
      modoPrecios,
    })
    if (res.kind === 'ticket') {
      const updated = await obtenerVenta(ficha.value.empresa, ficha.value.tipo, ficha.value.albaran)
      aplicarDetalle(updated)
      mensaje.value = res.message
      return
    }
    await completarPreviewA4(res.prep)
  } catch (e: unknown) {
    preview.cerrar()
    error.value = extractApiError(e, 'No se pudo imprimir')
  } finally {
    loading.value = false
  }
}

/** Previsualización en ventana aparte: el modal solo renderiza el folio oculto. */
async function mostrarPreviewA4(prep: PrepImpresionA4) {
  if (!preview.abrir(prep.titulo)) {
    throw new Error('Permita las ventanas emergentes para previsualizar el documento')
  }
  await completarPreviewA4(prep)
}

async function completarPreviewA4(prep: PrepImpresionA4) {
  a4Prep.value = prep
  a4Open.value = true
  await nextTick()
  const html = (await a4ModalRef.value?.capturarHtmlFolio()) || ''
  if (!html) {
    preview.cerrar()
    throw new Error('No hay plantilla configurada para este documento en el puesto')
  }
  preview.mostrar(html, { impresoraNombre: prep.impresoraNombre })
}

async function onImprimirA4Confirmado() {
  if (!ficha.value || !a4Prep.value) return
  a4Imprimiendo.value = true
  error.value = null
  try {
    const html = (await a4ModalRef.value?.capturarHtmlFolio()) || ''
    const msg = await imprimirA4Preparado(a4Prep.value, html, ficha.value)
    const updated = await obtenerVenta(ficha.value.empresa, ficha.value.tipo, ficha.value.albaran)
    aplicarDetalle(updated)
    mensaje.value = msg
    preview.cerrar()
    a4Open.value = false
  } catch (e: unknown) {
    const msg = extractApiError(e, 'No se pudo imprimir el documento A4')
    error.value = msg
    preview.notificarError(msg)
  } finally {
    a4Imprimiendo.value = false
  }
}

function consumirPostVentaPendiente(venta: VentaDetalle) {
  const raw = sessionStorage.getItem('descartes-post-venta')
  if (!raw) return
  try {
    const pendiente = JSON.parse(raw) as {
      empresa?: string
      tipo?: string
      albaran?: number
      mensaje?: string
      opcion?: string
      ts?: number
    }
    const reciente = Date.now() - Number(pendiente.ts || 0) < 30_000
    const misma =
      pendiente.empresa === venta.empresa &&
      pendiente.tipo === venta.tipo &&
      Number(pendiente.albaran) === venta.albaran
    if (!reciente || !misma) {
      if (!reciente) sessionStorage.removeItem('descartes-post-venta')
      return
    }
    sessionStorage.removeItem('descartes-post-venta')
    mensaje.value = String(pendiente.mensaje || '')
    abrirAccionesPostVenta(venta, String(pendiente.opcion || 'F'))
  } catch {
    sessionStorage.removeItem('descartes-post-venta')
  }
}

function abrirAccionesPostVenta(venta: VentaDetalle, opcionElegida: string) {
  const op = String(opcionElegida).toUpperCase()
  const etiqueta = TIPOS_FINAL.find((t) => t.codigo === op)?.label ?? 'Documento'
  const numero = ['T', 'F', 'A'].includes(op) && Number(venta.factura) > 0
    ? venta.factura
    : venta.albaran
  postVentaDocumento.value = `${etiqueta} ${numero ?? ''}`.trim()
  postVentaError.value = null
  postVentaOpen.value = true
}

async function imprimirEtiquetasDesdePostVenta() {
  // El diálogo se queda abierto: tras las etiquetas aún puede imprimir el ticket.
  postVentaError.value = null
  await bannerEncargo.value?.imprimirEtiquetas()
  postVentaError.value = bannerEncargo.value?.error ?? null
}

async function imprimirTrasFinalizar() {
  const venta = ficha.value
  if (!venta) return
  postVentaOpen.value = false
  const pue = String(puesto.puestoCodigo || venta.puesto || '').trim()
  try {
    const modoPrecios = await elegirModoImpresion()
    if (!modoPrecios) return
    const res = await prepararOImprimirVenta(venta, { puestoCodigo: pue, modoPrecios })
    if (res.kind === 'ticket') {
      mensaje.value = `${mensaje.value ? mensaje.value + ' · ' : ''}${res.message}`
    } else {
      await mostrarPreviewA4(res.prep)
    }
  } catch (e: unknown) {
    error.value = extractApiError(e, 'Documento finalizado, pero no se pudo imprimir')
  }
}

/** Ticket, factura, albarán y presupuesto salen con la plantilla del puesto. */
async function pdfPlantillaParaEmail(venta: VentaDetalle): Promise<string | undefined> {
  const ft = String(venta.facturaTipo ?? '').trim().toUpperCase()
  const pue = String(puesto.puestoCodigo || venta.puesto || '').trim()
  if (ft === 'T' && Number(venta.factura) > 0) {
    return pdfBase64TicketVenta(venta, { puestoCodigo: pue })
  }
  const res = await prepararOImprimirVenta(venta, { puestoCodigo: pue, formato: 'a4' })
  if (res.kind !== 'a4') {
    throw new Error('No se pudo preparar la plantilla del documento')
  }
  const abierto = a4Open.value
  const prep = a4Prep.value
  try {
    a4Prep.value = res.prep
    a4Open.value = true
    await nextTick()
    const html = (await a4ModalRef.value?.capturarHtmlFolio()) || ''
    return await pdfBase64DesdeHtmlPlantilla(html)
  } finally {
    a4Open.value = abierto
    a4Prep.value = prep
  }
}

async function enviarTrasFinalizar(email: string) {
  const venta = ficha.value
  if (!venta || postVentaEnviando.value) return
  postVentaEnviando.value = true
  postVentaError.value = null
  try {
    const pdf = await pdfPlantillaParaEmail(venta)
    const res = await enviarVentaPorEmail(venta.empresa, venta.tipo, venta.albaran, email, 'ventas', pdf)
    postVentaOpen.value = false
    mensaje.value = `${res.documento} enviado a ${res.destinatario}`
  } catch (e: unknown) {
    postVentaError.value = extractApiError(e, 'No se pudo enviar el documento por email')
  } finally {
    postVentaEnviando.value = false
  }
}

async function enviarDesdeImpresion(email: string) {
  const venta = ficha.value
  if (!venta || postVentaEnviando.value) return
  postVentaEnviando.value = true
  postVentaError.value = null
  try {
    const pdf = await pdfPlantillaParaEmail(venta)
    const res = await enviarVentaPorEmail(
      venta.empresa,
      venta.tipo,
      venta.albaran,
      email,
      'ventas',
      pdf
    )
    formatoImpresionOpen.value = false
    mensaje.value = `${res.documento} enviado a ${res.destinatario}`
  } catch (e: unknown) {
    postVentaError.value = extractApiError(e, 'No se pudo enviar el documento por email')
  } finally {
    postVentaEnviando.value = false
  }
}

async function buscarValeFinal() {
  const codigo = Number(String(valeNumeroFinal.value).replace(/\D/g, ''))
  valeCodigoFinal.value = 0
  valeAvisoFinal.value = ''
  if (!codigo || !ficha.value) return
  valeBuscandoFinal.value = true
  try {
    const vale = await consultarValeCobro(ficha.value.empresa, codigo)
    valeCodigoFinal.value = vale.codigo
    valeSaldoFinal.value = Number(vale.saldo) || 0
    fpago2Final.value = ''
    const venta = Math.max(0, Number(totales.value.importe ?? ficha.value.importe ?? 0))
    const aplicable = Math.min(valeSaldoFinal.value, venta)
    const sobraVale = Math.round((valeSaldoFinal.value - aplicable) * 100) / 100
    const faltaCompra = Math.round((venta - aplicable) * 100) / 100
    const fmt = (n: number) => n.toFixed(2).replace('.', ',')
    if (faltaCompra > 0.005) {
      valeAvisoFinal.value = `Vale ${vale.codigo}: se aplican ${fmt(aplicable)} €. Faltan ${fmt(faltaCompra)} €.`
    } else if (sobraVale > 0.005) {
      valeAvisoFinal.value = `Vale ${vale.codigo}: se aplican ${fmt(aplicable)} € y se imprime otro de ${fmt(sobraVale)} €.`
    } else {
      valeAvisoFinal.value = `Vale ${vale.codigo}: se aplican ${fmt(aplicable)} €.`
    }
  } catch (e: unknown) {
    valeAvisoFinal.value = extractApiError(e, 'Vale no encontrado')
  } finally {
    valeBuscandoFinal.value = false
  }
}

async function confirmarFinalizar() {
  if (!ficha.value) return
  if (!String(ficha.value.vendedor ?? '').trim()) {
    finalizarOpen.value = false
    error.value = 'No se puede finalizar la venta sin vendedor. Selecciónelo en la cabecera.'
    return
  }
  if ((mostrarSelectorFpago.value || adelantoParcial.value) && !String(fpagoFinal.value).trim()) {
    error.value = adelantoParcial.value
      ? 'Seleccione la forma de pago del adelanto'
      : 'Seleccione una forma de pago de contado'
    return
  }
  if (ticketDeshabilitado.value && tipoFinal.value === 'T') {
    error.value = 'Con un adelanto parcial no se puede hacer ticket. Deje el importe vacío y elija Ticket para cobrar lo pendiente.'
    return
  }
  if (adelantoExcede.value) {
    error.value = 'El importe no puede superar lo pendiente'
    return
  }
  if (adelantoCubrePendiente.value && tipoFinal.value === 'A') {
    error.value = 'Ese importe es todo lo pendiente. Elija Ticket para liquidarlo, sin dejarlo como adelanto.'
    return
  }
  if (pedirNumeroValeFinal.value && valeCodigoFinal.value <= 0) {
    error.value = 'Compruebe el número del vale'
    return
  }
  if (faltaFormaDiferencia.value) {
    error.value = 'Seleccione la forma de pago de la diferencia'
    return
  }
  if (faltaSegundaForma.value) {
    error.value = 'Seleccione la segunda forma de pago'
    return
  }
  if (esTicketCerrado.value && !datosFacturaFinalOk.value) {
    return
  }
  if (pagosOcupado.value) {
    error.value = 'Espere a que se anote el adelanto'
    return
  }
  // Se congela antes de grabar: al volver la ficha, llevaSobre puede desaparecer
  // y adelantoParcial pasaría a falso. El importe y la forma ya no se anotarían.
  const adelantoAlConfirmar = adelantoParcial.value
    ? { importe: importeAdelantoNumero.value, formaPago: String(fpagoFinal.value).trim() }
    : null
  const opcion = adelantoAlConfirmar ? 'A' : tipoFinal.value
  finalizarOpen.value = false
  loading.value = true
  error.value = null
  const prev = {
    empresa: ficha.value.empresa,
    tipo: ficha.value.tipo,
    albaran: ficha.value.albaran,
  }
  const eraNueva = esNuevo.value
  const ticketOrigen = Number(ficha.value.factura) || 0
  try {
    if (eraNueva && !(Number(ficha.value.albaran) > 0)) {
      // Aqui se graba por primera vez: la API asigna el numero de albaran.
      const payload = payloadAltaCompleto()
      if (mostrarSelectorFpago.value && fpagoFinal.value) {
        payload.fpago1 = fpagoFinal.value
        payload.impFpago1 = totales.value.importe
      }
      const creada = await crearVenta(payload)
      aplicarDetalle(creada)
      esNuevo.value = false
      pasoAlta.value = 'listo'
      busqueda.upsertResumen(resumenDesdeDetalle(creada))
    } else if (modoEdicion.value || eraNueva) {
      const payload = payloadDesdeFicha()
      if (mostrarSelectorFpago.value && fpagoFinal.value) {
        payload.fpago1 = fpagoFinal.value
        payload.impFpago1 = totales.value.importe
      }
      const saved = await actualizarVenta(
        ficha.value.empresa,
        ficha.value.tipo,
        ficha.value.albaran,
        payload
      )
      aplicarDetalle(saved)
      if (eraNueva) {
        esNuevo.value = false
        pasoAlta.value = 'listo'
      }
    } else if (esTicketCerrado.value) {
      const d = datosFacturaFinal.value
      const saved = await actualizarVenta(ficha.value.empresa, ficha.value.tipo, ficha.value.albaran, {
        ...payloadDesdeFicha(),
        cliente: d.cliente.trim(),
        razonSocial: d.razonSocial.trim(),
        nif: d.nif.trim(),
        direccionEnvio: d.direccion.trim(),
        codigoPostalEnvio: d.codigoPostal.trim(),
        poblacionEnvio: d.poblacion.trim(),
        provinciaEnvio: d.provincia.trim(),
      })
      aplicarDetalle(saved)
    }
    if (adelantoAlConfirmar) {
      const anotado = await guardarPagoACuenta({
        nro: null,
        importe: adelantoAlConfirmar.importe,
        formaPago: adelantoAlConfirmar.formaPago,
      })
      if (!anotado) {
        error.value = pagosError.value || 'No se pudo anotar el adelanto'
        return
      }
    }
    const done = await finalizarVenta(
      ficha.value.empresa,
      ficha.value.tipo,
      ficha.value.albaran,
      opcion,
      mostrarSelectorFpago.value ? fpagoFinal.value : undefined,
      {
        aplicarPuntosFidelizacion: aplicarPuntosFinal.value,
        ...(valeCodigoFinal.value > 0 ? { valeCodigo: valeCodigoFinal.value } : {}),
        ...(restoPagoFinal.value > 0.005
          ? { fpago2: fpago2Final.value, impFpago1: importeParteNumero.value }
          : fpago2Final.value
            ? { fpago2: fpago2Final.value }
            : {}),
      }
    )
    aplicarDetalle(done)
    modoEdicion.value = false
    await nextTick()
    await bannerEncargo.value?.recargar()
    if (done.ticketNegativo) {
      mensaje.value =
        `Ticket ${ticketOrigen} compensado con el ticket negativo ${done.ticketNegativo}. ` +
        `Factura ${done.factura ?? ''}.`
    } else {
      mensaje.value = `Documento tipificado como ${
        TIPOS_FINAL.find((t) => t.codigo === (done.facturaTipo || opcion))?.label ??
        done.facturaTipo ??
        opcion
      }`
    }
    if (done.fidelizacionPuntos && !done.fidelizacionPuntos.fechaInicio) {
      mensaje.value +=
        `. Puntos de esta venta: ${done.fidelizacionPuntos.compra}. ` +
        `Acumulados: ${done.fidelizacionPuntos.acumulados}.`
    }
    if (done.valeAplicado?.aplicado) {
      mensaje.value +=
        ` Vale ${done.valeAplicado.codigo} aplicado: ` +
        `${done.valeAplicado.aplicado.toFixed(2).replace('.', ',')} €.`
      if (done.valeAplicado.valeResto?.codigo) {
        mensaje.value +=
          ` Resto en el vale ${done.valeAplicado.valeResto.codigo}: ` +
          `${Number(done.valeAplicado.valeResto.importe).toFixed(2).replace('.', ',')} €.`
      }
    }
    if (done.valeEmitido?.codigo) {
      mensaje.value +=
        ` Vale ${done.valeEmitido.codigo} emitido por ` +
        `${Number(done.valeEmitido.importe).toFixed(2).replace('.', ',')} €.`
    }
    const puestoVale = String(puesto.puestoCodigo || done.puesto || '').trim()
    if (puestoVale && (done.valeEmitido?.codigo || done.valeAplicado?.valeResto?.codigo)) {
      try {
        await imprimirValesDeCierre(puestoVale, done, done.empresa)
      } catch (e: unknown) {
        error.value = extractApiError(e, 'El documento está hecho, pero no se pudo imprimir el vale')
      }
    }
    if (done.puntosCanje) {
      mensaje.value +=
        ` Descuento por puntos: ${done.puntosCanje.euros.toFixed(2).replace('.', ',')} € ` +
        `(${done.puntosCanje.puntosUsables} puntos).`
    }
    if (
      prev.albaran > 0 &&
      !done.ticketNegativo &&
      (prev.empresa !== done.empresa || prev.tipo !== done.tipo || prev.albaran !== done.albaran)
    ) {
      busqueda.quitar(prev)
    }
    busqueda.upsertResumen(resumenDesdeDetalle(done))
    // Venta recien creada: no navegar. La ruta /ventas/nuevo cambiaria de instancia
    // (KeepAlive va por fullPath) y se perderia el dialogo de impresion / email.
    if (!eraNueva) {
      if (done.ticketNegativo) {
        sessionStorage.setItem(
          'descartes-post-venta',
          JSON.stringify({
            empresa: done.empresa,
            tipo: done.tipo,
            albaran: done.albaran,
            mensaje: mensaje.value,
            opcion: 'F',
            ts: Date.now(),
          })
        )
      }
      router.replace(destinoVenta(done.empresa, done.tipo, done.albaran))
    }
    if (esPlantillaAlta.value) {
      plantillaPeriodicaForm.ultimaGeneracion = new Date().toISOString().slice(0, 10)
      plantillaPeriodicaOpen.value = true
      mensaje.value = 'Documento listo. Indique la periodicidad y pulse Crear plantilla.'
    } else if (!done.ticketNegativo) {
      abrirAccionesPostVenta(done, opcion)
    }
  } catch (e: unknown) {
    error.value = extractApiError(e, 'No se pudo finalizar')
  } finally {
    loading.value = false
  }
}

async function confirmarPlantillaPeriodica() {
  if (!ficha.value || plantillaPeriodicaSaving.value) return
  if (periodicidadPlantilla.value <= 0) {
    error.value = 'La periodicidad debe ser mayor que 0'
    return
  }
  plantillaPeriodicaSaving.value = true
  error.value = null
  try {
    await crearAlbaranPeriodico({
      empresa: ficha.value.empresa,
      tipo: ficha.value.tipo,
      albaran: ficha.value.albaran,
      periodicidad: periodicidadPlantilla.value,
      ultimaGeneracion: plantillaPeriodicaForm.ultimaGeneracion,
      marcarReferenciaPeriodico: plantillaPeriodicaForm.marcarReferenciaPeriodico,
    })
    plantillaPeriodicaOpen.value = false
    plantillaPeriodica.cancelar()
    router.push({ name: 'albaranes-periodicos' })
  } catch (e: unknown) {
    error.value = extractApiError(e, 'No se pudo registrar la plantilla periódica')
  } finally {
    plantillaPeriodicaSaving.value = false
  }
}

function cancelarPlantillaPeriodica() {
  plantillaPeriodicaOpen.value = false
  mensaje.value =
    'Documento guardado en Ventas. Puede volver a Albaranes periódicos o registrarlo más tarde.'
}

function onBuscarListado() {
  if (esPlantillaConsulta.value || esPlantillaAlta.value) {
    plantillaPeriodica.cancelar()
    router.push({ name: 'albaranes-periodicos' })
    return
  }
  router.push('/ventas')
}

function lineaYaAbonada(l: VentaLinea): boolean {
  const nro = Number(l.nroLin) || 0
  return nro > 0 && nroLinsAbonados.value.includes(nro)
}

function lineasAbonables(): VentaLinea[] {
  return lineas.value.filter((l) => {
    const art = String(l.articulo ?? '').trim()
    if (!art || art.toUpperCase() === 'NO') return false
    if (Math.abs(Number(l.cantidad) || 0) < 0.0001) return false
    if (lineaYaAbonada(l)) return false
    return (Number(l.nroLin) || 0) > 0
  })
}

function lineasConEstadoAbono(): VentaLinea[] {
  return lineas.value.filter((l) => {
    const art = String(l.articulo ?? '').trim()
    if (!art || art.toUpperCase() === 'NO') return false
    if (Math.abs(Number(l.cantidad) || 0) < 0.0001) return false
    return (Number(l.nroLin) || 0) > 0
  })
}

function abrirAbono() {
  if (!puedeAbonar.value || !ficha.value) return
  const abonables = lineasAbonables()
  if (!abonables.length) {
    error.value = 'No hay líneas abonables en este albarán'
    return
  }
  abonoNroLins.value = abonables.map((l) => Number(l.nroLin))
  abonoObservacion.value = ''
  error.value = null
  abonoOpen.value = true
}

function toggleAbonoLinea(nroLin: number, checked: boolean) {
  if (checked) {
    if (!abonoNroLins.value.includes(nroLin)) {
      abonoNroLins.value = [...abonoNroLins.value, nroLin]
    }
    return
  }
  abonoNroLins.value = abonoNroLins.value.filter((n) => n !== nroLin)
}

function seleccionarTodasAbono(todas: boolean) {
  abonoNroLins.value = todas ? lineasAbonables().map((l) => Number(l.nroLin)) : []
}

async function confirmarAbono() {
  if (!ficha.value) return
  if (!abonoNroLins.value.length) {
    error.value = 'Seleccione al menos una línea para abonar'
    return
  }
  abonoOpen.value = false
  loading.value = true
  error.value = null
  try {
    const done = await crearAbonoDesdeVenta(
      ficha.value.empresa,
      ficha.value.tipo,
      ficha.value.albaran,
      {
        nroLins: abonoNroLins.value,
        observacion: abonoObservacion.value.trim() || undefined,
      }
    )
    busqueda.upsertResumen(resumenDesdeDetalle(done))
    mensaje.value = `Albarán de abono ${done.albaran} creado (origen ${ficha.value.albaran})`
    await router.push(
      `/ventas/${encodeURIComponent(done.empresa)}/${encodeURIComponent(done.tipo)}/${done.albaran}`
    )
  } catch (e: unknown) {
    error.value = extractApiError(e, 'No se pudo crear el abono')
  } finally {
    loading.value = false
  }
}

function addLinea() {
  lineas.value.push(lineaVacia())
}

function insertarLinea(i: number) {
  lineas.value.splice(i + 1, 0, lineaVacia())
  void nextTick(() => focusArticuloLinea(i + 1))
}

function moverLinea(i: number, dir: -1 | 1) {
  const j = i + dir
  if (j < 0 || j >= lineas.value.length) return
  const [fila] = lineas.value.splice(i, 1)
  if (fila) lineas.value.splice(j, 0, fila)
}

function esLineaProductoAlbaran(l: VentaLinea): boolean {
  return String(l.articulo ?? '').trim() !== '' && !esLineaComentario(l)
}

/**
 * Agrupa las líneas por zona conservando el orden de entrada dentro de cada zona; las líneas sin zona
 * quedan al final y los comentarios siguen al producto que los precede. Solo reordena la pantalla:
 * no cambia precios, descuentos, cantidades ni la zona de ningún artículo, y se conserva al guardar.
 */
function ordenarLineasPorZona() {
  type Bloque = { zona: string; lineas: VentaLinea[]; suelto: boolean }
  const bloques: Bloque[] = []
  for (const linea of lineas.value) {
    if (esLineaComentario(linea)) {
      let producto: Bloque | undefined
      for (let i = bloques.length - 1; i >= 0; i--) {
        const bloque = bloques[i]
        if (bloque && bloque.lineas.some(esLineaProductoAlbaran)) {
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
      zona: esLineaProductoAlbaran(linea) ? String(linea.zona ?? '').trim() : '',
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
  lineas.value = bloques.flatMap((b) => b.lineas)
  mensaje.value = 'Líneas ordenadas por zona. Pulse Guardar para conservarlo.'
}

function removeLinea(i: number) {
  lineas.value.splice(i, 1)
  if (!lineas.value.length) lineas.value.push(lineaVacia())
}

function nav(dir: 'primero' | 'anterior' | 'siguiente' | 'ultimo') {
  if (!navItems.value.length) return
  let i = indiceNav.value
  if (dir === 'primero') i = 0
  else if (dir === 'ultimo') i = navItems.value.length - 1
  else if (dir === 'anterior') i = Math.max(0, i - 1)
  else i = Math.min(navItems.value.length - 1, i + 1)
  const v = navItems.value[i]
  if (v) irA(v)
}

watch(
  () => [route.params.empresa, route.params.tipo, route.params.albaran, route.name] as const,
  (next, prev) => {
    if (!esEstaInstanciaActiva()) return
    if (prev && next[0] === prev[0] && next[1] === prev[1] && next[2] === prev[2] && next[3] === prev[3]) {
      return
    }
    void cargar()
  }
)

onMounted(() => {
  void cargar()
})

onActivated(() => {
  if (!esEstaInstanciaActiva()) return
  void cargar()
})
</script>

<template>
  <section class="ficha-venta" tabindex="-1" @keydown.enter="onKeyEnter">
    <VentaToolbar
      :modo-plantilla-consulta="esPlantillaConsulta"
      :modo-alta="esNuevo && !esPlantillaConsulta"
      :puede-crear="puedeCrear"
      :puede-editar="puedeEditar"
      :puede-eliminar="puedeEliminar"
      :puede-guardar="puedeGuardar"
      :puede-imprimir="puedeImprimir"
      :puede-finalizar="puedeFinalizar"
      :puede-abonar="puedeAbonar"
      :mostrar-modificar="mostrarModificarToolbar"
      :mostrar-finalizar="mostrarFinalizarToolbar"
      :etiqueta-finalizar="etiquetaFinalizarToolbar"
      :puede-buscar="esPlantillaConsulta || puedeBuscar"
      :puede-navegar="puedeNavegar"
      :modo-edicion="modoEdicion || esNuevo"
      :bloqueado="bloqueado"
      :es-ticket-cerrado="esTicketCerrado"
      :hay-documento="!!ficha && !esNuevo"
      :loading="loading"
      :indice="indiceNav"
      :total="navItems.length"
      :puede-otra-venta="puedeOtraVenta"
      @nuevo="onNuevo"
      @otra-venta="abrirOtraVenta"
      @modificar="onModificar"
      @borrar="onBorrar"
      @buscar="onBuscarListado"
      @guardar="onGuardar"
      @cancelar="onCancelar"
      @finalizar="onFinalizar"
      @abonar="abrirAbono"
      @primero="nav('primero')"
      @anterior="nav('anterior')"
      @siguiente="nav('siguiente')"
      @ultimo="nav('ultimo')"
      @imprimir="onImprimir"
    />

    <ol v-if="esNuevo && !esPlantillaConsulta" class="pasos-alta" :aria-label="traducir('Pasos alta albaran')">
      <li :class="{ activo: pasoAlta === 'tienda', hecho: pasoAlta !== 'tienda' }">{{ traducir('1. Tienda') }}</li>
      <li :class="{ activo: pasoAlta === 'cliente', hecho: pasoAlta === 'listo' }">{{ traducir('2. Cliente') }}</li>
      <li :class="{ activo: pasoAlta === 'listo', hecho: false }">{{ traducir('3. Artículos') }}</li>
    </ol>
    <ol
      v-else-if="modoEdicion && ficha && !esPlantillaConsulta"
      class="pasos-alta"
      :aria-label="traducir('Pasos albaran')"
    >
      <li class="hecho">{{ traducir('1. Tienda') }}</li>
      <li class="hecho">{{ traducir('2. Cliente') }}</li>
      <li class="activo">{{ traducir('3. Articulos · Guardar') }}</li>
    </ol>

    <p v-if="esPlantillaConsulta" class="banner-plantilla">
      <strong>{{ traducir('Plantilla periódica') }}</strong> — consulta o edición de líneas. Use
      <strong>{{ traducir('Modificar') }}</strong> / <strong>{{ traducir('Guardar') }}</strong> para cambios; <strong>{{ traducir('Volver') }}</strong> al grid.
    </p>
    <p v-else-if="esPlantillaAlta" class="banner-plantilla">
      {{ traducir('Creando') }} <strong>{{ traducir('plantilla periódica') }}</strong>: complete cliente y líneas, guarde el documento y
      <strong>{{ traducir('Finalice') }}</strong> como Presupuesto (recomendado) o Albarán. Después indicará la periodicidad.
      <button type="button" class="link-inline" @click="onCancelar">{{ traducir('Volver a Albaranes periódicos') }}</button>
    </p>

    <p v-if="esConsultaRecuperada && !modoEdicion && docKind" class="banner-doc">{{ docAviso }}</p>
    <div
      v-if="esNuevo && pasoAlta === 'cliente'"
      class="paso-accion"
    >
      <span>{{ traducir('¿A quién se realiza la venta?') }}</span>
      <div class="paso-botones">
        <button type="button" class="btn-paso" :disabled="loading" @click="abrirBuscarCliente">
          {{ traducir('Buscar cliente') }}
        </button>
        <button type="button" class="btn-paso" :disabled="loading" @click="abrirAltaCliente">
          {{ traducir('Nuevo cliente') }}
        </button>
        <button type="button" class="btn-paso primary" :disabled="loading" @click="usarVentaRapida">
          {{ traducir('Venta rápida') }}
        </button>
      </div>
      <p class="paso-nota">
        Venta rápida usa el cliente ZZZZZZZZZ. Después puede escribir nombre, NIF, teléfono y dirección en la cabecera: se guardan en el documento.
      </p>
    </div>
    <p v-if="esNuevo && pasoAlta === 'listo' && !tieneVendedor" class="error">
      Falta vendedor. Si el puesto no lo tiene asignado, selecciónelo en cabecera (F4) o al pulsar
      Guardar y finalizar.
    </p>
    <p v-else-if="modoEdicion && !esNuevo && !tieneLineas" class="ok">
      Introduzca articulos: codigo + <strong>{{ traducir('Intro') }}</strong> (o F4 / … para buscar). Luego <strong>{{ traducir('Guardar') }}</strong>.
    </p>
    <p v-else-if="modoEdicion && !esNuevo && tieneLineas && !esPlantillaConsulta" class="ok">
      Líneas listas. Puede <strong>{{ traducir('Guardar') }}</strong> el borrador o <strong>{{ traducir('Guardar y finalizar') }}</strong>.
    </p>
    <p v-else-if="modoEdicion && esTicketCerrado" class="ok">
      {{ traducir('Complete') }} <strong>cliente, NIF y razón social</strong> y pulse <strong>{{ traducir('Guardar') }}</strong>. Las
      líneas del ticket no se pueden cambiar.
    </p>
    <p
      v-else-if="
        !esConsultaRecuperada &&
        !modoEdicion &&
        albaranCompleto &&
        !bloqueado &&
        !esTicketCerrado &&
        !esPlantillaConsulta
      "
      class="ok"
    >
      Albaran listo. Puede <strong>{{ traducir('Finalizar') }}</strong> (tipificar) o <strong>{{ traducir('Imprimir') }}</strong>.
    </p>
    <p v-if="error" class="error">{{ error }}</p>
    <p v-if="mensaje && !esNuevo" class="ok">{{ mensaje }}</p>
    <p v-if="loading && !ficha">{{ traducir('Cargando...') }}</p>

    <template v-if="ficha">
      <aside v-if="elegirModalidadAntes" class="encargo-previo">
        <strong>{{ traducir('Este albarán lleva sobre.') }}</strong>
        <label>
          {{ traducir('Entrega') }}
          <select v-model="modalidadEncargo">
            <option value="recogida">{{ traducir('Recogida') }}</option>
            <option value="envio">{{ traducir('Mensajero') }}</option>
          </select>
        </label>
        <span>{{ traducir('Se guarda al finalizar. Después podrá imprimir las etiquetas.') }}</span>
      </aside>
      <EncargoEnAlbaran
        v-if="!esNuevo"
        ref="bannerEncargo"
        :empresa="String(ficha.empresa ?? '')"
        :tipo="String(ficha.tipo ?? '')"
        :albaran="Number(ficha.albaran ?? 0)"
        :importe="Number(ficha.importe ?? 0)"
        :pago-a-cuenta="Number(ficha.pagoACuenta ?? 0)"
        @encargo="albaranEsEncargo = $event"
      />
      <VentaCabeceraForm
        ref="cabeceraForm"
        v-model="ficha"
        :readonly="soloLectura"
        :solo-datos-fiscales="esTicketCerrado && modoEdicion"
        :es-nuevo="esNuevo"
        :paso-alta="pasoAlta"
        :compacto="modoEdicion && !esPlantillaConsulta"
        :modo-lineas="cabeceraRecogida"
        :puede-editar-fecha="puedeEditarFechaCabecera"
        :vendedor-nombre="vendedorNombre"
        :pagos-a-cuenta="pagosACuenta"
        :pagos-error="pagosError"
        :pagos-ocupado="pagosOcupado"
        :totales="totales"
        @guardar-pago="guardarPagoACuenta"
        @borrar-pago="borrarPagoACuenta"
        @buscar-vendedor="abrirBuscarVendedor"
        @vendedor-keydown="onVendedorKeydown"
        @vendedor-blur="resolverNombreVendedor(ficha?.vendedor || '')"
        @buscar-cliente="abrirBuscarCliente"
        @cliente-keydown="onClienteKeydown"
        @abrir-ficha-cliente="abrirFichaCliente"
      />

      <details
        v-if="(!esNuevo || pasoAlta === 'listo') && !esTicketCerrado && !esPlantillaConsulta"
        class="comisiones-doc"
        :open="tieneComisionesDoc"
      >
        <summary>{{ traducir('Comisiones del documento') }}</summary>
        <p class="hint">
          {{ traducir('Vienen del pedido. Cambiarlas aquí no modifica el pedido ni otros albaranes.') }}
        </p>
        <div class="comision-fila">
          <label>
            {{ traducir('Proveedor') }}
            <EntidadLookupField
              :model-value="ficha.proveedorComision ?? ''"
              entidad="proveedores"
              :readonly="soloLectura"
              @update:model-value="cambiarComisionDoc('proveedorComision', String($event ?? ''))"
            />
          </label>
          <label>
            {{ traducir('Importe fijo') }}
            <DecimalInput
              :model-value="ficha.importeComisionProveedor ?? null"
              :disabled="soloLectura"
              @update:model-value="cambiarComisionDoc('importeComisionProveedor', Number($event) || 0)"
            />
          </label>
        </div>
        <div class="comision-fila">
          <label>
            {{ traducir('Comisionista 1') }}
            <EntidadLookupField
              :model-value="ficha.trabajadorComision1 ?? ''"
              entidad="trabajadores"
              :readonly="soloLectura"
              @update:model-value="cambiarComisionDoc('trabajadorComision1', String($event ?? ''))"
            />
          </label>
          <label>
            %
            <DecimalInput
              :model-value="ficha.pjeComision1 ?? null"
              :disabled="soloLectura"
              @update:model-value="cambiarComisionDoc('pjeComision1', Number($event) || 0)"
            />
          </label>
        </div>
        <div class="comision-fila">
          <label>
            {{ traducir('Comisionista 2') }}
            <EntidadLookupField
              :model-value="ficha.trabajadorComision2 ?? ''"
              entidad="trabajadores"
              :readonly="soloLectura"
              @update:model-value="cambiarComisionDoc('trabajadorComision2', String($event ?? ''))"
            />
          </label>
          <label>
            %
            <DecimalInput
              :model-value="ficha.pjeComision2 ?? null"
              :disabled="soloLectura"
              @update:model-value="cambiarComisionDoc('pjeComision2', Number($event) || 0)"
            />
          </label>
        </div>
      </details>

      <div v-if="!esNuevo || pasoAlta === 'listo'" class="lineas-panel">
        <div class="lineas-head">
          <h3>{{ traducir('Lineas') }}</h3>
          <button v-if="puedeEditarLineas" type="button" class="btn-add" @click="addLinea">{{ traducir('+ Linea') }}</button>
          <button
            v-if="puedeEditarLineas"
            type="button"
            class="btn-add"
            :title="traducir('Agrupa las líneas por zona sin cambiar precios ni cantidades')"
            @click="ordenarLineasPorZona"
          >
            {{ traducir('Ordenar por zona') }}
          </button>
        </div>
        <p v-if="!tieneCliente && !soloLectura" class="hint">
          Confirme el <strong>{{ traducir('cliente') }}</strong> (Intro vacío = venta rápida, F4 / … para buscar, o Nuevo cliente) antes de añadir artículos.
        </p>
        <p v-else-if="esVentaRapida && !soloLectura" class="hint">
          Venta rápida (ZZZZZZZZZ). Nombre, NIF, teléfono y dirección de la cabecera se guardan en este documento, sin ficha de cliente.
        </p>
        <div class="grid-wrap">
          <table class="tabla-lineas">
            <colgroup>
              <col class="col-art" />
              <col class="col-desc" />
              <col class="col-lote" />
              <col class="col-zona" />
              <col class="col-cant" />
              <col class="col-precio" />
              <col class="col-dto" />
              <col class="col-imp" />
              <col v-if="puedeEditarLineas" class="col-mover" />
            </colgroup>
            <thead>
              <tr>
                <th>{{ traducir('Articulo') }}</th>
                <th>{{ traducir('Descripcion') }}</th>
                <th>{{ traducir('Lote') }}</th>
                <th>{{ traducir('Zona') }}</th>
                <th class="num">{{ traducir('Cant.') }}</th>
                <th class="num">{{ traducir('Precio') }}</th>
                <th class="num">{{ traducir('%Dto') }}</th>
                <th class="num">{{ traducir('Importe') }}</th>
                <th v-if="puedeEditarLineas"></th>
              </tr>
            </thead>
            <tbody @keydown="onLineasPanelKeydown">
              <tr
                v-for="(l, i) in lineas"
                :key="l.clave || i"
                :data-linea-idx="i"
                :class="{ comentario: esLineaComentario(l) }"
              >
                <td class="col-art">
                  <div class="celda-articulo">
                    <input
                      :ref="(el) => setArticuloInputRef(el, i)"
                      v-model="l.articulo"
                      maxlength="18"
                      :readonly="!puedeEditarLineas"
                      :placeholder="esLineaComentario(l) ? 'NO' : 'Codigo / buscar...'"
                      @input="onArticuloInput(i)"
                      @keydown="onArticuloKeydown($event, i)"
                      @dblclick="puedeEditarLineas && abrirBuscarArticulo(i)"
                    />
                    <button
                      v-if="puedeEditarLineas && !esLineaComentario(l)"
                      type="button"
                      class="btn-buscar-art"
                      :title="traducir('Buscar articulo (Intro / F4)')"
                      @click="abrirBuscarArticulo(i)"
                    >
                      ...
                    </button>
                  </div>
                </td>
                <td data-linea-field="descripcion">
                  <input
                    :ref="(el) => setDescripcionInputRef(el, i)"
                    v-model="l.descripcion"
                    maxlength="80"
                    :readonly="!puedeEditarLineas"
                    :placeholder="esLineaComentario(l) ? 'Texto del comentario…' : ''"
                  />
                </td>
                <td data-linea-field="lote">
                  <input
                    v-model="l.loteVenta"
                    maxlength="30"
                    :readonly="!puedeEditarLineas || esLineaComentario(l)"
                  />
                </td>
                <td data-linea-field="zona">
                  <input
                    v-model="l.zona"
                    maxlength="12"
                    :readonly="!puedeEditarLineas || esLineaComentario(l)"
                  />
                </td>
                <td class="num" data-linea-field="cantidad">
                  <DecimalInput
                    v-model="l.cantidad"
                    :empty-as-null="false"
                    :readonly="!puedeEditarLineas || esLineaComentario(l)"
                    @blur="redondearCampoLinea(l, 'cantidad')"
                  />
                </td>
                <td class="num" data-linea-field="precio">
                  <DecimalInput
                    v-model="l.precio"
                    :empty-as-null="false"
                    :readonly="!puedeEditarLineas || esLineaComentario(l)"
                    @blur="redondearCampoLinea(l, 'precio')"
                  />
                </td>
                <td class="num" data-linea-field="pjeDto">
                  <DecimalInput
                    v-model="l.pjeDto"
                    :empty-as-null="false"
                    :readonly="!puedeEditarLineas || esLineaComentario(l)"
                    @blur="redondearCampoLinea(l, 'pjeDto')"
                  />
                </td>
                <td class="num importe">
                  {{ esLineaComentario(l) ? '—' : importeLinea(l).toFixed(2) }}
                </td>
                <td v-if="puedeEditarLineas" class="col-mover">
                  <div class="acciones-linea">
                    <button type="button" :title="t('albaran.subir')" :disabled="i === 0" @click="moverLinea(i, -1)">↑</button>
                    <button
                      type="button"
                      :title="t('albaran.bajar')"
                      :disabled="i === lineas.length - 1"
                      @click="moverLinea(i, 1)"
                    >↓</button>
                    <button type="button" :title="t('albaran.insertar')" @click="insertarLinea(i)">+</button>
                    <button type="button" class="btn-x" :title="t('albaran.quitar')" @click="removeLinea(i)">×</button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <p class="hint">
          {{ t('albaran.hintLineas') }}
          {{ t('albaran.tipoActual', { tipo: ficha.tipo }) }}
          <span v-if="ficha.impreso"> · {{ t('albaran.impreso') }}</span>
        </p>
      </div>
    </template>

    <ConfirmDialog
      :open="confirmBorrar"
      :title="esPlantillaConsulta ? 'Borrar plantilla periódica' : 'Borrar venta'"
      :message="
        esPlantillaConsulta
          ? 'Eliminar la base periódica del grid y el documento en Ventas con sus líneas?'
          : 'Eliminar este albaran y sus lineas?'
      "
      confirm-label="Borrar"
      @confirm="confirmarBorrar"
      @cancel="confirmBorrar = false"
    />

    <ConfirmDialog
      :open="confirmCancelarAlta"
      :title="traducir('Descartar la venta')"
      message="La venta no se ha grabado. Se perderán el cliente y las líneas introducidas. ¿Desea descartarla?"
      confirm-label="Descartar"
      @confirm="confirmarCancelarVentaNueva"
      @cancel="confirmCancelarAlta = false"
    />

    <Teleport to="body">
      <div
        v-if="otraVentaElegirAlbaranOpen"
        class="overlay"
        @click.self="otraVentaElegirAlbaranOpen = false"
      >
        <div class="modal-abono modal-otra-venta">
          <h3>{{ traducir('Albarán a copiar') }}</h3>
          <p>
            Esta factura incluye <strong>{{ albaranesFacturaOtraVenta.length }}</strong> albaranes.
            Elija cuál desea replicar en la nueva venta.
          </p>
          <div class="otra-venta-alb-tabla-wrap">
            <table class="abono-tabla otra-venta-alb-tabla">
              <thead>
                <tr>
                  <th></th>
                  <th>{{ traducir('Albarán') }}</th>
                  <th>{{ traducir('Fecha') }}</th>
                  <th>{{ traducir('Cliente') }}</th>
                  <th class="num">{{ traducir('Importe') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="a in albaranesFacturaOtraVenta"
                  :key="claveAlbaranVenta(a)"
                  :class="{
                    'fila-alb-seleccionada':
                      otraVentaAlbaranSeleccionado &&
                      claveAlbaranVenta(otraVentaAlbaranSeleccionado) === claveAlbaranVenta(a),
                  }"
                >
                  <td>
                    <input
                      type="radio"
                      name="otra-venta-alb"
                      :checked="
                        !!otraVentaAlbaranSeleccionado &&
                        claveAlbaranVenta(otraVentaAlbaranSeleccionado) === claveAlbaranVenta(a)
                      "
                      @change="otraVentaAlbaranSeleccionado = a"
                    />
                  </td>
                  <td>{{ a.albaran }}</td>
                  <td>{{ a.fecha ? a.fecha.slice(0, 10) : '' }}</td>
                  <td>{{ a.cliente }}</td>
                  <td class="num">{{ (a.importe ?? 0).toFixed(2) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <footer class="modal-otra-venta-footer">
            <button type="button" @click="otraVentaElegirAlbaranOpen = false">{{ traducir('Cancelar') }}</button>
            <button
              type="button"
              class="primary"
              :disabled="!otraVentaAlbaranSeleccionado"
              @click="continuarOtraVentaTrasElegirAlbaran"
            >
              {{ traducir('Continuar') }}
            </button>
          </footer>
        </div>
      </div>

      <div v-if="otraVentaOpen" class="overlay" @click.self="otraVentaOpen = false">
        <div class="modal-abono modal-otra-venta">
          <h3>{{ traducir('Otra venta') }}</h3>
          <p>
            Se creará un <strong>{{ traducir('albarán nuevo') }}</strong> con la misma tienda, cabecera (referencias, envío…)
            y las mismas líneas de artículo.
          </p>
          <p v-if="otraVentaAlbaranSeleccionado" class="hint">
            {{ traducir('Albarán origen:') }} <strong>{{ otraVentaAlbaranSeleccionado.albaran }}</strong>
          </p>
          <p v-if="ficha?.cliente" class="hint">
            {{ traducir('Cliente actual:') }}
            <strong>{{ ficha.cliente }}</strong>
            <span v-if="ficha.razonSocial"> — {{ ficha.razonSocial }}</span>
          </p>
          <footer class="modal-otra-venta-footer">
            <button type="button" @click="otraVentaOpen = false">{{ traducir('Cancelar') }}</button>
            <button type="button" class="primary" @click="confirmarOtraVenta(false)">
              {{ traducir('Mismo cliente') }}
            </button>
            <button type="button" class="primary" @click="confirmarOtraVenta(true)">
              {{ traducir('Cambiar cliente') }}
            </button>
          </footer>
        </div>
      </div>
    </Teleport>

    <ClienteAltaVentaModal
      :open="altaClienteOpen"
      :empresa="String(ficha?.empresa || '')"
      @cerrar="altaClienteOpen = false"
      @creado="onClienteCreado"
    />

    <EntidadBuscarModal
      :open="buscarClienteOpen"
      entidad="clientes"
      titulo="Buscar cliente"
      :busqueda-inicial="clienteBusquedaInicial"
      :codigo-actual="ficha?.cliente || ''"
      @seleccionar="onClienteSeleccionado"
      @cerrar="buscarClienteOpen = false"
    />

    <EntidadBuscarModal
      :open="buscarClienteFacturaOpen"
      entidad="clientes"
      titulo="Buscar cliente para la factura"
      :codigo-actual="datosFacturaFinal.cliente"
      @seleccionar="onClienteFacturaSeleccionado"
      @cerrar="buscarClienteFacturaOpen = false"
    />

    <EntidadBuscarModal
      :open="buscarArticuloOpen"
      entidad="articulos"
      titulo="Buscar articulo"
      :busqueda-inicial="articuloBusquedaInicial"
      @seleccionar="onArticuloSeleccionado"
      @cerrar="buscarArticuloOpen = false"
    />

    <EntidadBuscarModal
      :open="buscarVendedorOpen"
      entidad="trabajadores"
      titulo="Buscar vendedor"
      :busqueda-inicial="ficha?.vendedor || ''"
      @seleccionar="onVendedorSeleccionado"
      @cerrar="buscarVendedorOpen = false; finalizarTrasVendedor = false"
    />

    <Teleport to="body">
      <div v-if="finalizarOpen" class="overlay" @click.self="finalizarOpen = false">
        <div class="modal-tipo" :class="{ 'modal-ticket-factura': esTicketCerrado }">
          <h3>
            {{
              esTicketCerrado
                ? 'Pasar ticket a factura'
                : esPlantillaAlta
                  ? 'Finalizar plantilla'
                  : 'Finalizar documento'
            }}
          </h3>
          <p v-if="esPlantillaAlta && !esTicketCerrado" class="ok">
            Elija Presupuesto (recomendado) o Albarán. A continuación registrará la periodicidad.
          </p>
          <template v-else-if="esTicketCerrado">
            <p>
              El ticket {{ ficha?.factura }} se conserva. Se creará un ticket negativo que lo compensa
              y una factura de contado con la misma forma de pago. No se vuelve a cobrar ni se mueve el stock.
            </p>
            <DatosFacturaTicketForm
              v-model="datosFacturaFinal"
              @buscar-cliente="buscarClienteFacturaOpen = true"
            />
          </template>
          <p v-else>{{ traducir('Que tipo de documento es?') }}</p>
          <p v-if="clienteContado && !esTicketCerrado && !docDeEncargo && !hayLineaSobre" class="ok">
            Cliente de contado (forma de pago
            <strong>{{ formaPagoCliente || '—' }}</strong>
            con cobro de arqueo): no se puede cerrar como albaran.
          </p>
          <p v-if="!tieneDatosFactura && !esTicketCerrado" class="warn">
            {{ faltanteDatosFactura() }} Solo Ticket o Presupuesto.
          </p>
          <div class="tipos">
            <label
              v-for="t in tiposFinalDisponibles"
              :key="t.codigo"
              class="tipo-opt"
              :class="{ 'tipo-off': t.codigo === 'T' && ticketDeshabilitado }"
            >
              <input
                type="checkbox"
                :checked="tipoFinal === t.codigo"
                :disabled="t.codigo === 'T' && ticketDeshabilitado"
                @change="tipoFinal = t.codigo"
              />
              {{ t.label }} ({{ t.codigo }})
            </label>
          </div>
          <div v-if="puedeDejarAdelanto" class="fpago-final">
            <p class="vale-dif-detalle">
              Ya a cuenta {{ eurosFinal(adelantoFinal) }} € · Pendiente {{ eurosFinal(cobraAhoraFinal) }} €
            </p>
            <label>
              {{ traducir('Adelanto') }}
              <input
                v-model="importeAdelantoFinal"
                inputmode="decimal"
                :placeholder="traducir('Vacío = no dejar adelanto')"
                :disabled="pagosOcupado"
              />
            </label>
            <p v-if="adelantoParcial" class="ok">
              Se anotan {{ eurosFinal(importeAdelantoNumero) }} € y el albarán queda pendiente.
              El ticket está deshabilitado mientras deja un adelanto parcial.
            </p>
            <p v-else-if="adelantoExcede" class="warn">
              El importe supera lo pendiente ({{ eurosFinal(cobraAhoraFinal) }} €).
            </p>
            <p v-else-if="adelantoCubrePendiente" class="warn">
              Ese importe es todo lo pendiente. Elija Ticket para liquidarlo.
            </p>
            <p v-else-if="adelantoFinal > 0.004 && cobraAhoraFinal > 0.004" class="ok">
              Al entregar, elija Ticket: se cobran {{ eurosFinal(cobraAhoraFinal) }} €
              y lo ya a cuenta no vuelve a entrar en la caja.
            </p>
          </div>
          <div v-if="mostrarSelectorFpago || adelantoParcial" class="fpago-final">
            <label>
              {{ traducir('Forma de pago') }}
              <select v-model="fpagoFinal">
                <option disabled value="">{{ traducir('Seleccione…') }}</option>
                <option v-for="f in formasPagoContado" :key="f.codigo" :value="f.codigo">
                  {{ f.codigo }} — {{ f.descripcion }}
                </option>
              </select>
            </label>
            <p v-if="!formasPagoContado.length" class="warn">
              No hay formas de pago configuradas con cobro de arqueo.
            </p>

            <div v-if="pedirNumeroValeFinal" class="vale-bloque">
              <label class="vale-cobro">
                {{ traducir('Nº vale') }}
                <span class="vale-linea">
                  <input
                    ref="valeInputFinal"
                    v-model="valeNumeroFinal"
                    inputmode="numeric"
                    :placeholder="traducir('Número o código de barras')"
                    :disabled="valeBuscandoFinal"
                    @input="valeCodigoFinal = 0; valeSaldoFinal = 0; fpago2Final = ''"
                    @keydown.enter.prevent="buscarValeFinal"
                  />
                  <button type="button" :disabled="valeBuscandoFinal" @click="buscarValeFinal">
                    {{ traducir('Comprobar') }}
                  </button>
                </span>
              </label>
              <p v-if="valeAvisoFinal && valeCodigoFinal <= 0" class="warn">{{ valeAvisoFinal }}</p>

              <div v-if="valeCodigoFinal > 0 && diferenciaValeFinal <= 0.005" class="vale-ok">
                Vale {{ valeCodigoFinal }} cubre toda la compra
                ({{ Math.min(valeSaldoFinal, Number(totales.importe)).toFixed(2).replace('.', ',') }} €).
              </div>

              <div v-if="diferenciaValeFinal > 0.005" class="vale-diferencia">
                <div class="vale-diferencia-cab">
                  <span class="vale-dif-titulo">{{ traducir('Falta por cobrar') }}</span>
                  <strong class="vale-dif-importe">
                    {{ diferenciaValeFinal.toFixed(2).replace('.', ',') }} €
                  </strong>
                </div>
                <p class="vale-dif-detalle">
                  Vale {{ valeCodigoFinal }}:
                  {{ Math.min(valeSaldoFinal, Number(totales.importe)).toFixed(2).replace('.', ',') }} €
                  · Total
                  {{ Number(totales.importe).toFixed(2).replace('.', ',') }} €
                </p>
                <label>
                  {{ traducir('Forma de pago de la diferencia') }}
                  <select v-model="fpago2Final" class="select-diferencia">
                    <option disabled value="">{{ traducir('Seleccione…') }}</option>
                    <option
                      v-for="f in formasDiferenciaFinal"
                      :key="'dif-' + f.codigo"
                      :value="f.codigo"
                    >
                      {{ f.codigo }} — {{ f.descripcion }}
                    </option>
                  </select>
                </label>
              </div>
            </div>

            <div v-else-if="fpagoFinal && importeDocumentoFinal > 0.005 && !puedeDejarAdelanto" class="vale-bloque">
              <label>
                Cuánto con esta forma
                <span class="vale-dif-detalle">
                  Total {{ importeDocumentoFinal.toFixed(2).replace('.', ',') }} €
                </span>
                <input
                  v-model="importeParteFinal"
                  inputmode="decimal"
                  :placeholder="traducir('Vacío = todo el total')"
                />
              </label>
              <div v-if="restoPagoFinal > 0.005" class="vale-diferencia">
                <div class="vale-diferencia-cab">
                  <span class="vale-dif-titulo">{{ traducir('Resto') }}</span>
                  <strong class="vale-dif-importe">
                    {{ restoPagoFinal.toFixed(2).replace('.', ',') }} €
                  </strong>
                </div>
                <label>
                  {{ traducir('Segunda forma de pago') }}
                  <select v-model="fpago2Final" class="select-diferencia">
                    <option disabled value="">{{ traducir('Seleccione…') }}</option>
                    <option
                      v-for="f in formasSegundaFinal"
                      :key="'seg-' + f.codigo"
                      :value="f.codigo"
                    >
                      {{ f.codigo }} — {{ f.descripcion }}
                    </option>
                  </select>
                </label>
              </div>
            </div>
          </div>
          <p v-if="tipoFinal === 'A' && !esTicketCerrado && !puedeDejarAdelanto" class="ok">
            El adelanto ya está en la caja. El resto queda pendiente hasta que se haga el ticket.
          </p>
          <p v-if="tipoFinal === 'T' && adelantoFinal > 0.004" class="ok">
            Total {{ eurosFinal(importeDocumentoFinal) }} € · A cuenta {{ eurosFinal(adelantoFinal) }} €
            · Se cobra ahora {{ eurosFinal(cobraAhoraFinal) }} €
          </p>
          <p v-if="tipoFinal === 'F' && !esTicketCerrado" class="warn">{{ traducir('Factura: el documento quedara bloqueado.') }}</p>
          <div v-if="puntosCanjeFinal && tipoFinal !== 'P' && !esTicketCerrado" class="vale-puntos">
            <strong>{{ traducir('Vale descuento por puntos') }}</strong>
            <span>
              El cliente tiene {{ puntosCanjeFinal.puntos }} puntos. Puede descontar
              {{ puntosCanjeFinal.euros.toFixed(2).replace('.', ',') }} €
              ({{ puntosCanjeFinal.puntosUsables }} puntos) en esta venta.
            </span>
            <label>
              <input v-model="aplicarPuntosFinal" type="checkbox" />
              {{ traducir('Aplicar el descuento') }}
            </label>
          </div>
          <p v-if="tipoFinal === 'T'" class="ok">
            Al finalizar podrá imprimir el ticket o enviarlo por email.
          </p>
          <p v-else-if="!esTicketCerrado" class="ok">
            Al finalizar podrá imprimir el documento o enviarlo por email.
          </p>
          <footer>
            <button type="button" @click="finalizarOpen = false">{{ traducir('Cancelar') }}</button>
            <button
              type="button"
              class="primary"
              :disabled="((mostrarSelectorFpago || adelantoParcial) && !fpagoFinal) || (pedirNumeroValeFinal && !valeCodigoFinal) || faltaFormaDiferencia || faltaSegundaForma || (esTicketCerrado && !datosFacturaFinalOk) || (ticketDeshabilitado && tipoFinal === 'T')"
              @click="confirmarFinalizar"
            >
              {{ traducir('Aceptar') }}
            </button>
          </footer>
        </div>
      </div>

      <div v-if="plantillaPeriodicaOpen" class="overlay" @click.self="cancelarPlantillaPeriodica">
        <div class="modal-tipo modal-plantilla">
          <h3>{{ traducir('Crear plantilla periódica') }}</h3>
          <p class="ok">
            Documento {{ ficha?.tipo }}/{{ ficha?.albaran }} — {{ ficha?.razonSocial || ficha?.cliente }}
          </p>
          <label>
            {{ traducir('Periodicidad') }}
            <select v-model.number="plantillaPeriodicaForm.presetPeriodicidad">
              <option v-for="p in PERIODICIDAD_PRESETS" :key="p.value" :value="p.value">
                {{ p.label }}
              </option>
            </select>
          </label>
          <label v-if="plantillaPeriodicaForm.presetPeriodicidad === 0">
            {{ traducir('Días') }}
            <input
              v-model.number="plantillaPeriodicaForm.periodicidadCustom"
              type="number"
              min="1"
            />
          </label>
          <label>
            {{ traducir('Fecha base (última generación)') }}
            <input v-model="plantillaPeriodicaForm.ultimaGeneracion" type="date" />
          </label>
          <label class="check-plantilla">
            <input v-model="plantillaPeriodicaForm.marcarReferenciaPeriodico" type="checkbox" />
            Marcar Referencia1 = PERIODICO si está vacía
          </label>
          <footer>
            <button type="button" @click="cancelarPlantillaPeriodica">{{ traducir('Más tarde') }}</button>
            <button
              type="button"
              class="primary"
              :disabled="plantillaPeriodicaSaving"
              @click="confirmarPlantillaPeriodica"
            >
              {{ plantillaPeriodicaSaving ? 'Guardando…' : 'Crear plantilla' }}
            </button>
          </footer>
        </div>
      </div>
    </Teleport>

    <ElegirFormatoImpresionModal
      :open="formatoImpresionOpen"
      :etiqueta-a4="docKind === 'factura' ? 'Factura' : etiquetaA4Impresion"
      :etiqueta-secundaria="docKind === 'factura' ? 'Albarán' : 'Ticket'"
      :valor-secundario="docKind === 'factura' ? 'albaran' : 'ticket'"
      :mostrar-secundaria="docKind !== 'presupuesto' && docKind !== 'albaran'"
      :email-inicial="ficha?.email"
      :procesando="postVentaEnviando"
      :error="postVentaError"
      @elegir="onElegirFormatoImpresion"
      @email="enviarDesdeImpresion"
      @cancelar="formatoImpresionOpen = false"
    />

    <OpcionesImpresionModal
      :open="opcionesImpresionOpen"
      :permitir-sin-valorar="opcionesImpresionSinValorar"
      :con-tarifa="opcionesImpresionConTarifa"
      @elegir="resolverOpcionesImpresion"
      @cancelar="resolverOpcionesImpresion(null)"
    />

    <VentaImpresionA4Modal
      ref="a4ModalRef"
      :open="a4Open"
      :titulo="a4Prep?.titulo || 'Documento'"
      :plantilla="a4Prep?.plantilla ?? null"
      :datos="a4Prep?.datos ?? null"
      :datos-segundos="a4Prep?.datosSegundos ?? null"
      :impresora-nombre="a4Prep?.impresoraNombre || ''"
      :imprimiendo="a4Imprimiendo"
      oculto
      @cerrar="a4Open = false"
      @imprimir="onImprimirA4Confirmado"
    />

    <VentaPostFinalizacionModal
      :open="postVentaOpen"
      :documento="postVentaDocumento"
      :email-inicial="ficha?.email"
      :procesando="postVentaEnviando"
      :error="postVentaError"
      :etiquetas="bannerEncargo?.etiquetasDisponibles ?? 0"
      @etiquetas="imprimirEtiquetasDesdePostVenta"
      @imprimir="imprimirTrasFinalizar"
      @email="enviarTrasFinalizar"
      @omitir="postVentaOpen = false"
    />

    <Teleport to="body">
      <div v-if="abonoOpen" class="overlay" @click.self="abonoOpen = false">
        <div class="modal-abono">
          <h3>{{ traducir('Generar abono') }}</h3>
          <p>
            Desmarque las líneas que <strong>no</strong> quiera abonar. Se creará un albarán nuevo con
            cantidades negativas, listo para pendientes de facturación.
          </p>
          <p v-if="abonosExistentes.length" class="hint abono-aviso">
            Este documento ya tiene
            {{ abonosExistentes.length === 1 ? 'un abono' : `${abonosExistentes.length} abonos` }}
            ({{ abonosExistentes.map((a) => a.albaran).join(', ') }}).
            Las líneas ya abonadas no se pueden volver a seleccionar.
          </p>
          <div class="abono-acciones">
            <button type="button" class="linkish" @click="seleccionarTodasAbono(true)">{{ traducir('Todas') }}</button>
            <button type="button" class="linkish" @click="seleccionarTodasAbono(false)">{{ traducir('Ninguna') }}</button>
          </div>
          <div class="abono-tabla-wrap">
            <table class="abono-tabla">
              <thead>
                <tr>
                  <th></th>
                  <th>{{ traducir('Artículo') }}</th>
                  <th>{{ traducir('Descripción') }}</th>
                  <th class="num">{{ traducir('Cant.') }}</th>
                  <th class="num">{{ traducir('Importe') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="l in lineasConEstadoAbono()"
                  :key="l.nroLin"
                  :class="{ 'fila-abonada': lineaYaAbonada(l) }"
                >
                  <td>
                    <input
                      type="checkbox"
                      :checked="abonoNroLins.includes(Number(l.nroLin))"
                      :disabled="lineaYaAbonada(l)"
                      @change="
                        toggleAbonoLinea(
                          Number(l.nroLin),
                          ($event.target as HTMLInputElement).checked
                        )
                      "
                    />
                  </td>
                  <td>{{ l.articulo }}</td>
                  <td>
                    {{ l.descripcion }}
                    <span v-if="lineaYaAbonada(l)" class="badge-abonada">{{ traducir('Ya abonada') }}</span>
                  </td>
                  <td class="num">{{ l.cantidad }}</td>
                  <td class="num">{{ Number(l.importe).toFixed(2) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <label class="abono-obs">
            {{ traducir('Observación (opcional)') }}
            <input v-model="abonoObservacion" type="text" maxlength="200" />
          </label>
          <p class="hint">Seleccionadas: {{ abonoNroLins.length }}</p>
          <footer>
            <button type="button" @click="abonoOpen = false">{{ traducir('Cancelar') }}</button>
            <button
              type="button"
              class="primary"
              :disabled="!abonoNroLins.length"
              @click="confirmarAbono"
            >
              {{ traducir('Crear abono') }}
            </button>
          </footer>
        </div>
      </div>
    </Teleport>
  </section>
</template>

<style scoped>
.ficha-venta {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}
.encargo-previo {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.45rem 1rem;
  margin: 0;
  padding: 0.55rem 0.85rem;
  border: 1px solid #e2e8f0;
  border-left: 4px solid #f59e0b;
  border-radius: 8px;
  background: #fff;
  box-shadow: 0 1px 2px rgb(15 23 42 / 6%);
  font-size: 0.88rem;
  color: #1e293b;
}
.encargo-previo label {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  font-weight: 600;
  color: #475569;
}
.encargo-previo select {
  padding: 0.2rem 0.4rem;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  background: #fff;
  font-size: 0.85rem;
}
.encargo-previo span {
  color: #64748b;
  font-size: 0.8rem;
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
.paso-accion {
  max-width: 960px;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  padding: 0.65rem 0.75rem;
  border: 1px solid #bfdbfe;
  border-radius: 6px;
  background: #eff6ff;
  color: #1e3a8a;
}
.paso-botones {
  display: flex;
  gap: 0.4rem;
  flex-wrap: wrap;
}
.paso-nota {
  flex-basis: 100%;
  margin: 0.45rem 0 0;
  font-size: 0.85rem;
  color: #1e3a8a;
}
.btn-paso {
  border: 1px solid #64748b;
  border-radius: 5px;
  background: #fff;
  color: #1e293b;
  padding: 0.4rem 0.7rem;
  cursor: pointer;
  font-weight: 600;
}
.btn-paso.primary {
  border-color: #1d4ed8;
  background: #2563eb;
  color: #fff;
}
.btn-paso:disabled {
  cursor: wait;
  opacity: 0.55;
}
.banner-lock {
  background: #fef3c7;
  border: 1px solid #f59e0b;
  color: #92400e;
  padding: 0.45rem 0.75rem;
  border-radius: 6px;
  margin: 0;
  font-size: 0.85rem;
}
.banner-doc {
  max-width: 960px;
  margin: 0;
  padding: 0.25rem 0.5rem;
  border: 1px solid #e2e8f0;
  border-radius: 4px;
  background: #fff;
  color: #334155;
  font-size: 0.78rem;
}
.banner-plantilla {
  margin: 0.5rem 0;
  padding: 0.6rem 0.85rem;
  background: #e8f4fd;
  border: 1px solid #90caf9;
  border-radius: 6px;
  font-size: 0.85rem;
}
.link-inline {
  margin-left: 0.5rem;
  padding: 0;
  border: none;
  background: none;
  color: #1565c0;
  text-decoration: underline;
  cursor: pointer;
  font: inherit;
}
.modal-plantilla label {
  display: block;
  margin: 0.75rem 0 0.25rem;
}
.modal-plantilla select,
.modal-plantilla input[type='date'],
.modal-plantilla input[type='number'] {
  width: 100%;
  max-width: 20rem;
}
.check-plantilla {
  display: flex !important;
  align-items: center;
  gap: 0.5rem;
  margin-top: 1rem !important;
}
.error {
  color: #b91c1c;
  margin: 0;
}
.ok {
  color: #166534;
  margin: 0;
}
.lineas-panel {
  max-width: 960px;
  background: #f8fafc;
  border: 1px solid #c5cdd8;
  border-radius: 6px;
  padding: 0.4rem;
}
.lineas-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 0.4rem;
}
.lineas-head h3 {
  margin: 0;
  font-size: 0.78rem;
  font-weight: 700;
  color: #334155;
}
.btn-add {
  border: 1px solid #64748b;
  background: #fff;
  border-radius: 6px;
  padding: 0.25rem 0.6rem;
  cursor: pointer;
  font-size: 0.78rem;
}
.grid-wrap {
  overflow: auto;
  border: 1px solid #94a3b8;
  border-radius: 4px;
  background: #fff;
}
.tabla-lineas {
  width: 100%;
  table-layout: fixed;
  border-collapse: collapse;
  font-size: 0.82rem;
}
.tabla-lineas .col-art {
  width: 9.5rem;
}
.tabla-lineas .col-desc {
  width: auto;
}
.tabla-lineas .col-lote {
  width: 5.5rem;
}
.tabla-lineas .col-zona {
  width: 4.5rem;
}
.comisiones-doc {
  margin: 0.5rem 0;
  padding: 0.4rem 0.6rem;
  border: 1px solid #e2e8f0;
  border-radius: 6px;
  background: #fff;
}
.comisiones-doc summary {
  cursor: pointer;
  font-weight: 600;
  font-size: 0.85rem;
}
.comisiones-doc .comision-fila {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 0.45rem 0.65rem;
  margin: 0.4rem 0;
}
.comisiones-doc .comision-fila label {
  display: flex;
  flex-direction: column;
  gap: 0.12rem;
  width: 14rem;
  font-size: 0.72rem;
  color: #475569;
}
.comisiones-doc .comision-fila label:not(:first-child) {
  width: 7rem;
}
.tabla-lineas .col-cant {
  width: 4.2rem;
}
.tabla-lineas .col-precio {
  width: 5rem;
}
.tabla-lineas .col-dto {
  width: 3.8rem;
}
.tabla-lineas .col-imp {
  width: 5rem;
}
.tabla-lineas .col-x,
.tabla-lineas .col-mover {
  width: 6.5rem;
}
.acciones-linea {
  display: flex;
  gap: 0.1rem;
}
.acciones-linea button {
  border: 1px solid #cbd5e1;
  background: #f8fafc;
  border-radius: 4px;
  padding: 0 0.28rem;
  min-width: 1.3rem;
  cursor: pointer;
  line-height: 1.3;
  font: inherit;
}
.acciones-linea button:disabled {
  opacity: 0.35;
  cursor: default;
}
th,
td {
  border-bottom: 1px solid #e2e8f0;
  padding: 0.2rem 0.3rem;
}
th {
  background: #f1f5f9;
  text-align: left;
  font-weight: 600;
}
th.num {
  text-align: right;
}
td input {
  width: 100%;
  box-sizing: border-box;
  border: 1px solid transparent;
  background: transparent;
  padding: 0.2rem;
  font: inherit;
}
td input:focus {
  border-color: #94a3b8;
  background: #fff;
  outline: none;
}
td input:read-only {
  cursor: default;
}
tr.comentario td {
  background: #f8fafc;
}
tr.comentario td input {
  font-style: italic;
  color: #475569;
}
.num {
  text-align: right;
}
.num input {
  text-align: right;
  font-variant-numeric: tabular-nums;
}
.celda-articulo {
  display: flex;
  align-items: center;
  gap: 0.15rem;
  min-width: 0;
}
.celda-articulo input {
  flex: 1;
  min-width: 0;
}
.btn-buscar-art {
  border: 1px solid #94a3b8;
  background: #f1f5f9;
  border-radius: 4px;
  padding: 0.1rem 0.35rem;
  cursor: pointer;
  font-size: 0.75rem;
  line-height: 1.2;
}
.importe {
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}
.acciones-linea {
  white-space: nowrap;
}
.btn-mover {
  border: none;
  background: transparent;
  color: #334155;
  cursor: pointer;
  font-size: 0.85rem;
  padding: 0 0.15rem;
}
.btn-mover:disabled {
  opacity: 0.35;
  cursor: default;
}
.btn-x {
  border: none;
  background: transparent;
  color: #b91c1c;
  cursor: pointer;
  font-size: 1rem;
}
.hint {
  color: #64748b;
  font-size: 0.8rem;
  margin: 0.35rem 0 0;
}
.overlay {
  position: fixed;
  inset: 0;
  background: rgba(15, 23, 42, 0.45);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 50;
}
.modal-tipo {
  background: #fff;
  border-radius: 10px;
  padding: 1.25rem;
  min-width: 18rem;
  box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
}
.modal-ticket-factura {
  width: min(42rem, 94vw);
}
.modal-ticket-factura p {
  margin: 0 0 0.6rem;
  font-size: 0.85rem;
  color: #475569;
}
.modal-abono {
  background: #fff;
  border-radius: 10px;
  padding: 1.25rem;
  width: min(40rem, 94vw);
  max-height: 90vh;
  overflow: auto;
  box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
}
.modal-abono h3,
.modal-tipo h3 {
  margin: 0 0 0.5rem;
}
.abono-acciones {
  display: flex;
  gap: 0.75rem;
  margin: 0.5rem 0;
}
.abono-aviso {
  color: #b45309;
  margin: 0.35rem 0 0.5rem;
}
.fila-abonada {
  opacity: 0.65;
  background: #f8fafc;
}
.badge-abonada {
  display: inline-block;
  margin-left: 0.35rem;
  padding: 0.05rem 0.35rem;
  border-radius: 4px;
  font-size: 0.72rem;
  background: #e2e8f0;
  color: #475569;
}
.linkish {
  border: none;
  background: transparent;
  color: #1d4ed8;
  cursor: pointer;
  padding: 0;
  font-size: 0.85rem;
  text-decoration: underline;
}
.abono-tabla-wrap {
  max-height: 16rem;
  overflow: auto;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  margin-bottom: 0.75rem;
}
.abono-tabla {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.82rem;
}
.abono-tabla th,
.abono-tabla td {
  border-bottom: 1px solid #e2e8f0;
  padding: 0.35rem 0.4rem;
}
.abono-tabla th {
  background: #f1f5f9;
  position: sticky;
  top: 0;
}
.abono-obs {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
  font-size: 0.9rem;
  margin-bottom: 0.5rem;
}
.abono-obs input {
  padding: 0.4rem 0.5rem;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  font: inherit;
}
.tipos {
  display: flex;
  flex-direction: column;
  gap: 0.4rem;
  margin: 0.75rem 0;
}
.tipo-opt {
  display: flex;
  gap: 0.5rem;
  align-items: center;
}
.tipo-off {
  opacity: 0.45;
}
.vale-puntos {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
  margin: 0.75rem 0;
  padding: 0.6rem 0.75rem;
  border: 1px solid #16a34a;
  border-radius: 6px;
  background: #f0fdf4;
  color: #14532d;
}
.vale-puntos label {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  font-weight: 600;
}
.fpago-final {
  margin: 0.5rem 0 0.75rem;
  display: flex;
  flex-direction: column;
  gap: 0.65rem;
}
.fpago-final label {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
  font-size: 0.9rem;
}
.fpago-final select {
  padding: 0.4rem 0.5rem;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  font-size: 0.9rem;
}
.vale-bloque {
  display: flex;
  flex-direction: column;
  gap: 0.55rem;
  padding: 0.7rem 0.8rem;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  background: #f8fafc;
}
.vale-linea {
  display: flex;
  gap: 0.4rem;
}
.vale-linea input {
  flex: 1;
  min-width: 0;
  padding: 0.4rem 0.5rem;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  font-size: 0.9rem;
}
.vale-ok {
  margin: 0;
  padding: 0.55rem 0.7rem;
  border-radius: 6px;
  background: #f0fdf4;
  border: 1px solid #86efac;
  color: #14532d;
  font-size: 0.88rem;
  font-weight: 600;
}
.vale-diferencia {
  display: flex;
  flex-direction: column;
  gap: 0.45rem;
  padding: 0.75rem 0.8rem;
  border-radius: 8px;
  border: 2px solid #d97706;
  background: #fffbeb;
}
.vale-diferencia-cab {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 0.75rem;
}
.vale-dif-titulo {
  font-size: 0.95rem;
  font-weight: 700;
  color: #92400e;
  text-transform: uppercase;
  letter-spacing: 0.02em;
}
.vale-dif-importe {
  font-size: 1.45rem;
  font-weight: 800;
  color: #9a3412;
  font-variant-numeric: tabular-nums;
}
.vale-dif-detalle {
  margin: 0;
  font-size: 0.82rem;
  color: #78350f;
}
.vale-diferencia label {
  font-weight: 600;
  color: #78350f;
}
.select-diferencia {
  border-color: #d97706 !important;
  background: #fff;
  font-weight: 600;
}
.warn {
  color: #92400e;
  font-size: 0.85rem;
}
.modal-tipo footer,
.modal-abono footer,
.modal-otra-venta-footer {
  display: flex;
  justify-content: flex-end;
  flex-wrap: wrap;
  gap: 0.5rem;
  margin-top: 1rem;
}
.otra-venta-alb-tabla-wrap {
  max-height: 16rem;
  overflow: auto;
  margin: 0.75rem 0;
}
.otra-venta-alb-tabla td.num,
.otra-venta-alb-tabla th.num {
  text-align: right;
}
.fila-alb-seleccionada {
  background: #eff6ff;
}
.modal-tipo button,
.modal-abono button:not(.linkish) {
  padding: 0.35rem 0.85rem;
  border-radius: 6px;
  border: 1px solid #94a3b8;
  background: #fff;
  cursor: pointer;
}
.modal-tipo button.primary,
.modal-abono button.primary {
  background: #2563eb;
  border-color: #1d4ed8;
  color: #fff;
}

@media print {
  :global(.app-layout),
  :global(aside),
  :global(nav) {
    display: none !important;
  }

  .ficha-venta :deep(.toolbar),
  .banner-lock,
  .banner-doc,
  .ok,
  .error,
  .hint,
  .btn-add,
  .btn-mover,
  .btn-x,
  .btn-buscar-art,
  .overlay {
    display: none !important;
  }

  .ficha-venta {
    padding: 0;
  }

  .lineas-panel,
  .ficha-venta :deep(.tab-form) {
    border: none;
    background: #fff;
  }
}
</style>
