<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed, nextTick, onActivated, onDeactivated, onMounted, onUnmounted, ref, watch } from 'vue'
import { onBeforeRouteLeave, RouterLink, useRoute, useRouter } from 'vue-router'
import {
  bloquearCuentaRestaurante,
  enviarComandaCuenta,
  liberarCuentaRestaurante,
  liberarMesaRestaurante,
  listarMensajesCocina,
  obtenerMapaRestaurante,
} from '@/api/restaurante'
import { buscarClientesTpv, obtenerNivelTeclado } from '@/api/tpv'
import { enviarVentaPorEmail } from '@/api/ventas'
import ConfirmDialog from '@/components/common/ConfirmDialog.vue'
import TpvArticuloBuscarModal from '@/components/tpv/TpvArticuloBuscarModal.vue'
import TpvClienteModal from '@/components/tpv/TpvClienteModal.vue'
import TpvCobroModal from '@/components/tpv/TpvCobroModal.vue'
import TpvDescuentoModal from '@/components/tpv/TpvDescuentoModal.vue'
import TpvPrecioModal from '@/components/tpv/TpvPrecioModal.vue'
import TpvTecladoGrid from '@/components/tpv/TpvTecladoGrid.vue'
import RestauranteClienteAltaModal from '@/components/restaurante/RestauranteClienteAltaModal.vue'
import RestauranteMensajeCocinaModal from '@/components/restaurante/RestauranteMensajeCocinaModal.vue'
import RestauranteNotaLineaModal from '@/components/restaurante/RestauranteNotaLineaModal.vue'
import VentaImpresionA4Modal from '@/components/ventas/VentaImpresionA4Modal.vue'
import VentaPostFinalizacionModal from '@/components/ventas/VentaPostFinalizacionModal.vue'
import { abrirCajonPuesto } from '@/composables/abrirCajonPuesto'
import { useVisorCliente } from '@/composables/useVisorCliente'
import { extractApiError } from '@/composables/extractApiError'
import { APARTADOS_RAPIDOS, dividirNotas, esLineaMensaje } from '@/composables/restauranteNotas'
import RestauranteApartadoModal from '@/components/restaurante/RestauranteApartadoModal.vue'
import RestauranteDividirCuenta from '@/components/restaurante/RestauranteDividirCuenta.vue'
import RestauranteMesaFigura from '@/components/restaurante/RestauranteMesaFigura.vue'
import { useVentanaPreviewDocumento } from '@/composables/previewDocumentoVentana'
import {
  imprimirA4Preparado,
  pdfBase64DesdeHtmlPlantilla,
  pdfBase64TicketVenta,
  prepararOImprimirVenta,
  type PrepImpresionA4,
} from '@/composables/useImpresionVentaDocumento'
import { useAuthStore } from '@/stores/auth'
import { usePuestoContextoStore } from '@/stores/puestoContexto'
import { useRestauranteCuentaStore } from '@/stores/restauranteCuenta'
import { useSkinTiendaStore } from '@/stores/skinTienda'
import type { RestMesa } from '@/types/restaurante'
import type { TpvArticuloPrecio, TpvBoton, TpvCliente, TpvNivel, TpvZonaTeclado } from '@/types/tpv'
import { TPV_NIVEL_INICIAL } from '@/types/tpv'
import type { VentaDetalle } from '@/types/ventas'

const route = useRoute()
const router = useRouter()
const puestoStore = usePuestoContextoStore()
const auth = useAuthStore()
const cuenta = useRestauranteCuentaStore()
const skinTienda = useSkinTiendaStore()

const empresa = computed(() => puestoStore.empresaCodigo?.trim() ?? '')
const codigoPuesto = computed(() => puestoStore.puestoCodigo?.trim() ?? '')
const mesaNumero = computed(() => Number(route.params.mesa))

const mesa = ref<RestMesa | null>(null)
const errorInicial = ref<string | null>(null)
const vista = ref<'carta' | 'cuenta'>('carta')

/* ---------- Carta (misma botonera táctil del puesto) ---------- */
const nivelData = ref<TpvNivel | null>(null)
const cargandoCarta = ref(false)
const pila = ref<{ nivel: string; etiqueta: string }[]>([])
const cantidad = ref('1')
const codigo = ref('')
const inputCodigo = ref<HTMLInputElement | null>(null)
const buscarAbierto = ref(false)
const buscarInicial = ref('')
const precioPendiente = ref<{ articulo: string; descripcion: string; cantidad: number } | null>(null)
const cantidadNumero = computed(() => {
  const n = Number(cantidad.value)
  return Number.isFinite(n) && n > 0 ? n : 1
})

function etiquetaBoton(b: TpvBoton, por: string): string {
  return [b.etiqueta1, b.etiqueta2].filter(Boolean).join(' ') || por
}

async function cargarNivel(nivel: string): Promise<boolean> {
  const general = cuenta.contexto?.tecladoGeneral
  if (!general) return false
  cargandoCarta.value = true
  try {
    nivelData.value = await obtenerNivelTeclado(general, nivel)
    return true
  } catch (e: unknown) {
    cuenta.error = extractApiError(e, traducir('No se pudo cargar la carta'))
    return false
  } finally {
    cargandoCarta.value = false
  }
}

async function abrirGrupo(g: TpvBoton) {
  const nivel = g.nivelDestino ?? String(g.posicion + 1).padStart(3, traducir('0'))
  if (await cargarNivel(nivel)) pila.value = [{ nivel, etiqueta: etiquetaBoton(g, `Grupo ${g.posicion + 1}`) }]
}

async function abrirSubnivel(b: TpvBoton) {
  if (!b.nivelDestino) return
  if (await cargarNivel(b.nivelDestino)) {
    pila.value.push({ nivel: b.nivelDestino, etiqueta: etiquetaBoton(b, 'Grupo') })
  }
}

async function volverNivel() {
  if (pila.value.length < 2) return
  pila.value.pop()
  await cargarNivel(pila.value[pila.value.length - 1].nivel)
}

async function iniciarCarta() {
  pila.value = [{ nivel: TPV_NIVEL_INICIAL, etiqueta: 'Carta' }]
  if (!(await cargarNivel(TPV_NIVEL_INICIAL))) return
  const g = nivelData.value?.grupos.find((x) => x.posicion === 0 && x.visible)
  if (g) pila.value = [{ nivel: TPV_NIVEL_INICIAL, etiqueta: etiquetaBoton(g, 'Carta') }]
}

async function onBoton(b: TpvBoton, zona: TpvZonaTeclado) {
  if (cerrada.value) return
  if (zona === 'grupo') {
    await abrirGrupo(b)
    return
  }
  // Anterior / siguiente de una familia o subfamilia con muchos productos: cambia de página sin apilar niveles.
  if (b.tipo === 'pagina' && b.nivelDestino) {
    await cargarNivel(b.nivelDestino)
    return
  }
  if ((b.tipo === 'grupo' || b.tipo === 'grupoVuelta') && b.nivelDestino) {
    await abrirSubnivel(b)
    return
  }
  if (b.tipo !== 'articulo' || !b.articulo) return
  if (b.pedirPrecio) {
    precioPendiente.value = {
      articulo: b.articulo,
      descripcion: etiquetaBoton(b, b.articulo),
      cantidad: cantidadNumero.value,
    }
    return
  }
  const ok = await cuenta.anadirArticulo(b.articulo, cantidadNumero.value)
  if (ok) cantidad.value = '1'
}

async function onPrecioConfirmado(precio: number) {
  const p = precioPendiente.value
  precioPendiente.value = null
  if (!p) return
  if (await cuenta.anadirArticulo(p.articulo, p.cantidad, precio)) cantidad.value = '1'
}

async function anadirCodigo() {
  const q = codigo.value.trim()
  if (!q || cerrada.value) return
  const res = await cuenta.anadirPorCodigo(q, cantidadNumero.value)
  if (res === 'anadido') {
    codigo.value = ''
    cantidad.value = '1'
  } else if (res === 'elegir') {
    buscarInicial.value = q
    buscarAbierto.value = true
  }
  await nextTick()
  inputCodigo.value?.focus()
}

function abrirBuscador() {
  buscarInicial.value = codigo.value.trim()
  buscarAbierto.value = true
}

async function onArticuloBuscado(art: TpvArticuloPrecio) {
  buscarAbierto.value = false
  if (await cuenta.anadirResultado(art, cantidadNumero.value)) {
    codigo.value = ''
    cantidad.value = '1'
  }
}

/* ---------- Líneas de la cuenta ---------- */
const seleccion = ref(-1)
const editandoPrecio = ref(-1)
const editandoDescuento = ref(-1)
const editandoNota = ref(-1)

/* ---------- Mensaje en el ticket (apartados: ENTRANTES, PRIMEROS…) ---------- */
const apartadoAbierto = ref(false)
/** Apartados configurados en la tienda; si no hay ninguno, los habituales. */
const apartadosOpciones = ref<string[]>([...APARTADOS_RAPIDOS])

async function abrirApartado() {
  apartadoAbierto.value = true
  if (!empresa.value) return
  try {
    const items = await listarMensajesCocina(empresa.value, 'apartado')
    apartadosOpciones.value = items.length ? items.map((m) => m.texto) : [...APARTADOS_RAPIDOS]
  } catch {
    apartadosOpciones.value = [...APARTADOS_RAPIDOS]
  }
}

async function onApartado(texto: string) {
  apartadoAbierto.value = false
  await cuenta.anadirMensaje(texto)
}

/** Los mensajes del ticket no se editan (precio, nota…): solo se quitan. */
function seleccionarLinea(i: number) {
  if (esLineaMensaje(cuenta.lineas[i])) return
  seleccion.value = seleccion.value === i ? -1 : i
}

async function onNotaLinea(texto: string) {
  const i = editandoNota.value
  editandoNota.value = -1
  if (i >= 0) await cuenta.cambiarAnotacion(i, texto)
}

function euros(n: number): string {
  return n.toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €'
}

async function quitar(i: number) {
  if (cerrada.value) return
  if (await cuenta.quitarLinea(i)) seleccion.value = -1
}

/* ---------- Anular todo: pide confirmación y el foco queda en «No» ---------- */
const confirmAnularTodoOpen = ref(false)
const anulandoTodo = ref(false)
const lineasEnCocina = computed(() => cuenta.lineas.filter((l) => l.impresaCocina && !esLineaMensaje(l)).length)

const mensajeAnularTodo = computed(() => {
  const n = cuenta.lineas.length
  const cocina = lineasEnCocina.value
  const mesa = titulo.value.toLowerCase()
  let texto =
    n === 1
      ? traducir('¿Anular TODA la cuenta de la {mesa}?\nSe quitará {n} línea.', { mesa, n })
      : traducir('¿Anular TODA la cuenta de la {mesa}?\nSe quitarán {n} líneas.', { mesa, n })
  if (cocina > 0) {
    texto +=
      cocina === 1
        ? traducir('\n{cocina} ya está en cocina: también se anularán allí y se imprimirá la anulación.', { cocina })
        : traducir('\n{cocina} ya están en cocina: también se anularán allí y se imprimirá la anulación.', { cocina })
  }
  return texto
})

function pedirAnularTodo() {
  if (cerrada.value || anulandoTodo.value || !cuenta.lineas.length) return
  confirmAnularTodoOpen.value = true
}

async function confirmarAnularTodo() {
  confirmAnularTodoOpen.value = false
  if (cerrada.value || anulandoTodo.value) return
  anulandoTodo.value = true
  try {
    if (await cuenta.anularTodo()) seleccion.value = -1
  } finally {
    anulandoTodo.value = false
  }
}

async function onPrecioLinea(precio: number) {
  const i = editandoPrecio.value
  editandoPrecio.value = -1
  if (i >= 0) await cuenta.cambiarPrecio(i, precio)
}

async function onDescuentoLinea(valor: number) {
  const i = editandoDescuento.value
  editandoDescuento.value = -1
  if (i >= 0) await cuenta.cambiarDescuento(i, valor)
}

/* ---------- Comensal (solo si la tienda lo pide) ---------- */
const comensalesOpciones = computed(() => Array.from({ length: cuenta.comensalesMesa }, (_, i) => i + 1))

/** Comensales que ya tienen algún producto: su silla se marca en la mesa. */
const comensalesConPedido = computed(() => {
  const con = new Set<number>()
  for (const l of cuenta.lineas) {
    if (!esLineaMensaje(l) && l.comensal) con.add(l.comensal)
  }
  return [...con]
})

/** Proporción de la mesa dibujada, la misma que tiene en el plano (redonda: cuadrada). */
const figuraEstilo = computed(() => {
  const m = mesa.value
  const ratio = m && m.forma !== 'redonda' && m.ancho > 0 && m.alto > 0 ? Math.min(Math.max(m.ancho / m.alto, 0.7), 2.2) : 1
  return { '--ratio': String(ratio) }
})

/** Pasa la línea seleccionada al comensal siguiente (cíclico: 1 → 2 → … → 1). */
async function comensalSiguiente(i: number) {
  const lin = cuenta.lineas[i]
  if (!lin) return
  const actual = lin.comensal ?? 1
  await cuenta.cambiarComensal(i, actual >= cuenta.comensalesMesa ? 1 : actual + 1)
}

/* ---------- Cliente ---------- */
const clienteAbierto = ref(false)
const altaClienteAbierta = ref(false)

async function onClienteSeleccionado(c: TpvCliente) {
  clienteAbierto.value = false
  await cuenta.asignarCliente(c)
}

async function onClienteQuitado() {
  clienteAbierto.value = false
  await cuenta.asignarCliente(null)
}

async function onClienteCreado(codigoCliente: string) {
  altaClienteAbierta.value = false
  try {
    const encontrados = await buscarClientesTpv(codigoCliente)
    const c = encontrados.find((x) => x.codigo.trim() === codigoCliente) ?? encontrados[0]
    if (!c) {
      cuenta.error = traducir('El cliente se creó, pero no se pudo recuperar para asignarlo.')
      return
    }
    await cuenta.asignarCliente(c)
  } catch (e: unknown) {
    cuenta.error = extractApiError(e, traducir('No se pudo asignar el cliente creado'))
  }
}

/* ---------- Cocina: comandas y mensajes ---------- */
const enviandoCocina = ref(false)
const cocinaAviso = ref<string | null>(null)
const cocinaError = ref<string | null>(null)
const mensajeCocinaAbierto = ref(false)

async function enviarACocina() {
  const v = cuenta.venta
  if (!v || enviandoCocina.value || cerrada.value) return
  enviandoCocina.value = true
  cocinaAviso.value = null
  cocinaError.value = null
  try {
    const r = await enviarComandaCuenta(v.empresa, v.tipo || 'A', v.albaran, codigoPuesto.value || v.puesto || '')
    const lineas = r.comandas.reduce((n, c) => n + c.lineas, 0)
    const partes = [traducir('Enviado a cocina: {lineas} línea(s) en {comandas} comanda(s).', { lineas, comandas: r.comandas.length })]
    if (r.sinImpresora.length) {
      partes.push(traducir('Sin impresora en este puesto para: {destinos} (queda en la pantalla de cocina).', { destinos: r.sinImpresora.join(', traducir(') }))
    }
    if (r.sinCocina.length) {
      partes.push(traducir(')Sin cocina asignada, no enviadas: {destinos}.', { destinos: r.sinCocina.map((l) => l.descripcion).join(', ') }))
    }
    cocinaAviso.value = partes.join(' ')
    // El envío marca las líneas como enviadas: se relee la cuenta para tener ese estado (y la huella).
    await cuenta.recargar()
  } catch (e: unknown) {
    cocinaError.value = extractApiError(e, traducir('No se pudo enviar a cocina'))
  } finally {
    enviandoCocina.value = false
  }
}

function onMensajeCocinaEnviado(r: { envios: { cocinaDescripcion: string }[]; sinImpresora: string[] }) {
  mensajeCocinaAbierto.value = false
  const destinos = r.envios.map((e) => e.cocinaDescripcion).join(', ')
  cocinaAviso.value = traducir('Mensaje enviado a {destinos}.', { destinos: destinos })
  if (r.sinImpresora.length) {
    cocinaAviso.value += traducir(' Sin impresora en este puesto para: {destinos}.', { destinos: r.sinImpresora.join(', ') })
  }
}

/* ---------- Cobro, impresión y email ---------- */
const cobroAbierto = ref(false)
const cerrada = ref<VentaDetalle | null>(null)
const tipoCerrado = ref('T')
const documentoCerrado = ref('')
const mensajeCobro = ref<string | null>(null)
const postVentaOpen = ref(false)
const postVentaEnviando = ref(false)
const postVentaError = ref<string | null>(null)
const errorImpresion = ref<string | null>(null)
const imprimiendo = ref(false)
const a4Open = ref(false)
const a4Prep = ref<PrepImpresionA4 | null>(null)
const a4ModalRef = ref<{ capturarHtmlFolio: () => Promise<string> } | null>(null)
const abrirCajonPendiente = ref(false)
/** Importe entregado y cambio del cobro: el ticket los imprime. */
const cambioCobro = ref<{ entregado: number; cambio: number } | null>(null)

const preview = useVentanaPreviewDocumento({ imprimir: () => imprimirDocumentoA4() })

const formasPagoCobro = computed(() =>
  // El datáfono integrado exige el circuito del TPV; aquí van efectivo, vales y datáfono externo.
  (cuenta.contexto?.formasPago ?? []).filter((f) => !(f.datafono && f.chipAcumuladoMenu))
)

function formaAbreCajon(codigoForma?: string): boolean {
  const c = String(codigoForma ?? '').trim()
  if (!c) return false
  return Boolean(cuenta.contexto?.formasPago.find((f) => f.codigo === c)?.abrirCajon)
}

function abrirCobro() {
  if (!cuenta.puedeCobrar) return
  cuenta.error = null
  cobroComensal.value = null
  cobroAbierto.value = true
}

/* ---------- Dividir cuenta por comensal ---------- */
/** Modo «Dividir cuenta»: se asignan líneas a comensales y cada uno se cobra con su ticket o factura. */
const dividiendo = ref(false)
/** Comensal que se está cobrando (null = cobro normal de toda la cuenta). */
const cobroComensal = ref<number | null>(null)
/** Ticket o factura de un comensal cobrado con la cuenta todavía abierta. */
const cobroParcial = ref(false)

/** Importe que se cobra en el modal: el del comensal o, en el cobro normal, el total de la cuenta. */
const totalCobro = computed(() => {
  const n = cobroComensal.value
  if (n == null) return cuenta.total
  return cuenta.totalesPorComensal.find((t) => t.comensal === n)?.importe ?? 0
})

/**
 * Asigna lo marcado: las líneas enteras en un solo guardado y las que tienen unidades repartidas una a una.
 * Los índices no cambian al repartir (la parte nueva se añade al final), así que se pueden usar todos.
 */
async function onAsignarDividir(p: { indices: number[]; comensal: number; unidades: Record<number, number> }) {
  const enteras: number[] = []
  const partidas: { indice: number; unidades: number }[] = []
  for (const i of p.indices) {
    const lin = cuenta.lineas[i]
    if (!lin) continue
    const u = p.unidades[i] ?? lin.cantidad
    if (u < lin.cantidad) partidas.push({ indice: i, unidades: u })
    else enteras.push(i)
  }
  if (enteras.length && !(await cuenta.asignarComensal(enteras, p.comensal))) return
  for (const x of partidas) {
    if (!(await cuenta.repartirLinea(x.indice, x.unidades, p.comensal))) return
  }
}

/** Cobra el comensal n. Si se llevan todos los productos que quedan, es el cobro normal de la cuenta. */
function cobrarComensalDividir(n: number) {
  if (!cuenta.puedeCobrar) return
  const suyos = cuenta.lineas.filter((l) => !esLineaMensaje(l) && l.comensal === n).length
  if (suyos === 0) return
  if (suyos === cuenta.productos) {
    abrirCobro()
    return
  }
  cuenta.error = null
  cobroComensal.value = n
  cobroAbierto.value = true
}

/** Tras cobrar un comensal, vuelve a la cuenta abierta (la mesa sigue ocupada). */
function seguirCuenta() {
  cerrada.value = null
  cobroParcial.value = false
  mensajeCobro.value = null
  errorImpresion.value = null
  cambioCobro.value = null
  postVentaOpen.value = false
}

/**
 * Visor de cliente del puesto: solo sigue lo que se entra desde este puesto
 * (`cambiosLocales`); lo que otro terminal, como el móvil, añade a la mesa no se muestra.
 */
const visor = useVisorCliente(() => codigoPuesto.value)
visor.seguirVenta(
  () => cuenta.cambiosLocales,
  () => cuenta.lineas,
  () => cuenta.total,
  () => !cerrada.value
)
watch(cobroAbierto, (abierto) => {
  if (abierto) visor.mostrarCobro(totalCobro.value)
})

async function onCobroConfirmado(datos: {
  tipoDocumento: string
  formaPago: string
  entregado: number
  valeCodigo?: number
  valeImporte?: number
  formaPago2?: string
  importePrimera?: number
  cambio?: number
}) {
  const comensalCobrando = cobroComensal.value
  const total = totalCobro.value

  // Antes de cerrar la cuenta se envía a cocina lo que quede pendiente: una vez cobrada ya no se
  // puede enviar. Si el envío falla no se cobra, para no cerrar una cuenta con platos sin comandar.
  const v = cuenta.venta
  let enviadasACocina = 0
  if (v) {
    enviandoCocina.value = true
    cocinaAviso.value = null
    cocinaError.value = null
    try {
      const r = await enviarComandaCuenta(v.empresa, v.tipo || 'A', v.albaran, codigoPuesto.value || v.puesto || '', true)
      enviadasACocina = r.comandas.reduce((n, c) => n + c.lineas, 0)
      // El envío marca las líneas: se relee la cuenta para que el cobro parta de su estado actual.
      if (!(await cuenta.recargar())) throw new Error(traducir('No se pudo actualizar la cuenta'))
    } catch (e: unknown) {
      cobroAbierto.value = false
      cocinaError.value = traducir('{error} No se ha cobrado: revise la cuenta e inténtelo de nuevo.', { error: extractApiError(e, traducir('No se pudo enviar a cocina')) })
      await cuenta.recargar()
      return
    } finally {
      enviandoCocina.value = false
    }
  }

  const opcionesCobro = {
    ...(datos.valeCodigo ? { valeCodigo: datos.valeCodigo } : {}),
    ...(datos.formaPago2 ? { fpago2: datos.formaPago2 } : {}),
    ...(datos.importePrimera != null ? { impFpago1: datos.importePrimera } : {}),
  }
  const res =
    comensalCobrando != null
      ? await cuenta.cobrarComensal(comensalCobrando, datos.tipoDocumento, datos.formaPago, opcionesCobro)
      : await cuenta.cobrar(datos.tipoDocumento, datos.formaPago, opcionesCobro)
  cobroAbierto.value = false
  if (!res) {
    cobroComensal.value = null
    return
  }
  // Un cobro parcial deja la cuenta abierta: no se suelta el bloqueo (ver watch de cerrada).
  cobroParcial.value = comensalCobrando != null
  cobroComensal.value = null
  cerrada.value = res
  tipoCerrado.value = datos.tipoDocumento
  const etiqueta = datos.tipoDocumento === 'F' ? traducir('Factura') : traducir('Ticket')
  documentoCerrado.value = `${etiqueta} ${res.factura ?? res.albaran}`
  abrirCajonPendiente.value = formaAbreCajon(datos.formaPago) || formaAbreCajon(datos.formaPago2)
  const cobradoCaja = datos.valeCodigo ? Math.max(0, total - Number(datos.valeImporte ?? 0)) : total
  // El modal ya calcula el cambio (con dos formas de pago solo cuenta la segunda).
  const cambio = datos.cambio ?? (datos.entregado > 0 ? datos.entregado - cobradoCaja : 0)
  cambioCobro.value = cambio > 0.005 ? { entregado: datos.entregado, cambio: Math.round(cambio * 100) / 100 } : null
  // Visor de cliente: lo entregado y el cambio a devolver (o el total pagado si no hay cambio).
  if (cambio > 0.005) visor.mostrarCambio(datos.entregado, cambio)
  else visor.mostrarPagado(cobradoCaja)
  mensajeCobro.value =
    cambio > 0.005 ? traducir('{documento} finalizado. Cambio {cambio}', { documento: documentoCerrado.value, cambio: euros(cambio) }) : traducir('{documento} finalizado', { documento: documentoCerrado.value })
  if (enviadasACocina > 0) {
    mensajeCobro.value += enviadasACocina === 1 ? traducir('. Enviado a cocina: {n} línea pendiente.', { n: enviadasACocina }) : traducir('. Enviado a cocina: {n} líneas pendientes.', { n: enviadasACocina })
  }
  if (comensalCobrando != null) {
    const quedan = cuenta.productos
    mensajeCobro.value += quedan === 1 ? traducir('. Cuenta de C{comensal} cobrada: queda {quedan} producto en la mesa.', { comensal: comensalCobrando, quedan }) : traducir('. Cuenta de C{comensal} cobrada: quedan {quedan} productos en la mesa.', { comensal: comensalCobrando, quedan })
  }
  errorImpresion.value = null
  postVentaError.value = null
  postVentaOpen.value = true
}

async function abrirCajonSiProcede() {
  if (!abrirCajonPendiente.value) return
  abrirCajonPendiente.value = false
  await abrirCajonPuesto(codigoPuesto.value)
}

async function imprimirTicket() {
  const venta = cerrada.value
  if (!venta || imprimiendo.value) return
  imprimiendo.value = true
  errorImpresion.value = null
  try {
    const res = await prepararOImprimirVenta(venta, {
      puestoCodigo: codigoPuesto.value,
      abrirCajon: abrirCajonPendiente.value,
      ...(cambioCobro.value ? cambioCobro.value : {}),
    })
    if (res.kind !== 'ticket') {
      errorImpresion.value = traducir('El documento no salió como ticket térmico; revise la plantilla')
    } else {
      abrirCajonPendiente.value = false
    }
  } catch (e: unknown) {
    errorImpresion.value = extractApiError(e, traducir('No se pudo imprimir el ticket'))
  } finally {
    imprimiendo.value = false
  }
}

async function mostrarPreviewA4(prep: PrepImpresionA4) {
  if (!preview.abrir(prep.titulo)) {
    throw new Error(traducir('Permita las ventanas emergentes para previsualizar el documento'))
  }
  a4Prep.value = prep
  a4Open.value = true
  await nextTick()
  const html = (await a4ModalRef.value?.capturarHtmlFolio()) || ''
  if (!html) {
    preview.cerrar()
    throw new Error(traducir('No hay plantilla configurada para este documento en el puesto'))
  }
  preview.mostrar(html, { impresoraNombre: prep.impresoraNombre })
}

async function prepararDocumentoA4(venta: VentaDetalle) {
  imprimiendo.value = true
  errorImpresion.value = null
  try {
    const res = await prepararOImprimirVenta(venta, { puestoCodigo: codigoPuesto.value })
    if (res.kind === 'a4') await mostrarPreviewA4(res.prep)
  } catch (e: unknown) {
    errorImpresion.value = extractApiError(e, traducir('No se pudo preparar el documento'))
  } finally {
    imprimiendo.value = false
  }
}

async function imprimirDocumentoA4() {
  const venta = cerrada.value
  if (!venta || !a4Prep.value || imprimiendo.value) return
  imprimiendo.value = true
  try {
    const html = (await a4ModalRef.value?.capturarHtmlFolio()) || ''
    await imprimirA4Preparado(a4Prep.value, html, venta)
    await abrirCajonSiProcede()
    preview.cerrar()
    a4Open.value = false
  } catch (e: unknown) {
    const msg = extractApiError(e, traducir('No se pudo imprimir el documento'))
    errorImpresion.value = msg
    preview.notificarError(msg)
  } finally {
    imprimiendo.value = false
  }
}

async function imprimirCerrada() {
  const venta = cerrada.value
  if (!venta) return
  if (tipoCerrado.value === 'T') await imprimirTicket()
  else await prepararDocumentoA4(venta)
}

async function imprimirTrasCobro() {
  postVentaOpen.value = false
  await imprimirCerrada()
}

async function omitirTrasCobro() {
  postVentaOpen.value = false
  try {
    await abrirCajonSiProcede()
  } catch (e: unknown) {
    errorImpresion.value = extractApiError(e, traducir('La venta está hecha, pero no se pudo abrir el cajón'))
  }
}

async function pdfParaEmail(venta: VentaDetalle): Promise<string | undefined> {
  const ft = String(venta.facturaTipo ?? '').trim().toUpperCase()
  if (ft === 'T' && Number(venta.factura) > 0) {
    return pdfBase64TicketVenta(venta, { puestoCodigo: codigoPuesto.value })
  }
  const res = await prepararOImprimirVenta(venta, { puestoCodigo: codigoPuesto.value, formato: 'a4' })
  if (res.kind !== 'a4') throw new Error(traducir('No se pudo preparar la plantilla del documento'))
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

async function enviarTrasCobro(email: string) {
  const venta = cerrada.value
  if (!venta || postVentaEnviando.value) return
  postVentaEnviando.value = true
  postVentaError.value = null
  try {
    const pdf = await pdfParaEmail(venta)
    const res = await enviarVentaPorEmail(venta.empresa, venta.tipo, venta.albaran, email, 'tpv', pdf)
    postVentaOpen.value = false
    mensajeCobro.value = traducir('{documento} enviado a {destinatario}', { documento: res.documento, destinatario: res.destinatario })
    try {
      await abrirCajonSiProcede()
    } catch (e: unknown) {
      errorImpresion.value = extractApiError(e, traducir('El documento se envió, pero no se pudo abrir el cajón'))
    }
  } catch (e: unknown) {
    postVentaError.value = extractApiError(e, traducir('No se pudo enviar el documento por email'))
  } finally {
    postVentaEnviando.value = false
  }
}

function volverAlMapa() {
  cuenta.cerrar()
  void router.push('/restaurante')
}

/** Tras un fallo de envío al salir, el siguiente intento deja salir sin enviar (lo pendiente sigue pendiente). */
let envioSalidaFallido = false

/**
 * Envía a cocina todo lo pendiente de la cuenta antes de salir de ella. Devuelve true si se puede
 * salir: se envió, no había nada pendiente, o ya falló una vez y el usuario insiste en salir.
 * Si el envío falla no se sale a la primera, para que no se pierda de vista el aviso.
 */
async function enviarPendienteAlSalir(): Promise<boolean> {
  // Un producto que se está guardando todavía no está en la cuenta del servidor.
  for (let i = 0; i < 30 && cuenta.guardando; i++) {
    await new Promise((r) => setTimeout(r, 100))
  }
  const v = cuenta.venta
  // Cuenta cerrada/cobrada o tomada por otro terminal: no hay nada que enviar desde aquí.
  if (!v || cerrada.value || bloqueo.value) return true
  if (envioSalidaFallido) {
    envioSalidaFallido = false
    return true
  }
  if (enviandoCocina.value) return false
  enviandoCocina.value = true
  cocinaAviso.value = null
  cocinaError.value = null
  try {
    const r = await enviarComandaCuenta(v.empresa, v.tipo || 'A', v.albaran, codigoPuesto.value || v.puesto || '', true)
    const lineasEnviadas = r.comandas.reduce((n, c) => n + c.lineas, 0)
    if (lineasEnviadas > 0) {
      cuenta.avisoMapa =
        lineasEnviadas === 1
          ? traducir('Mesa {mesa}: enviado a cocina ({n} línea).', {
              mesa: mesa.value?.nombre || mesaNumero.value,
              n: lineasEnviadas,
            })
          : traducir('Mesa {mesa}: enviado a cocina ({n} líneas).', {
              mesa: mesa.value?.nombre || mesaNumero.value,
              n: lineasEnviadas,
            })
    }
    return true
  } catch (e: unknown) {
    cocinaError.value = traducir('{error} Pulse otra vez para salir sin enviar.', { error: extractApiError(e, traducir('No se pudo enviar a cocina')) })
    envioSalidaFallido = true
    // El envío puede haber fallado porque otro terminal cambió la cuenta: se muestra lo que hay ahora.
    await cuenta.recargar()
    return false
  } finally {
    enviandoCocina.value = false
  }
}

/**
 * Los productos ya se guardan al añadirlos. Al guardar o al pulsar «← Mapa» se envía a cocina todo
 * lo pendiente de la cuenta y después se vuelve al mapa.
 */
/**
 * Una cuenta que se queda sin productos deja la mesa libre al grabarla. El servidor borra el ticket vacío,
 * así que la mesa deja de figurar como ocupada. Devuelve false si no se pudo liberar.
 */
async function liberarSiSinProductos(): Promise<boolean> {
  const v = cuenta.venta
  if (!v || cerrada.value || cuenta.productos > 0) return true
  try {
    await liberarMesaRestaurante(empresa.value, codigoPuesto.value, v.tipo, v.albaran)
    cuenta.avisoMapa = traducir('Mesa {mesa} libre: la cuenta no tenía productos.', { mesa: mesa.value?.nombre || mesaNumero.value })
    return true
  } catch (e: unknown) {
    cocinaError.value = extractApiError(e, traducir('No se pudo liberar la mesa'))
    return false
  }
}

async function guardarYVolver() {
  if (cuenta.guardando || enviandoCocina.value) return
  if (!(await enviarPendienteAlSalir())) return
  if (await liberarSiSinProductos()) volverAlMapa()
}

// Cualquier otra salida de la cuenta (menú lateral, pestañas, botón atrás) también envía lo pendiente
// y libera la mesa si queda vacía. volverAlMapa() vacía antes la cuenta, así que ese camino no repite nada.
onBeforeRouteLeave(async () => {
  if (!(await enviarPendienteAlSalir())) return false
  return liberarSiSinProductos()
})

/* ---------- Uso exclusivo: un solo terminal por cuenta ---------- */
type CuentaReservada = { empresa: string; tipo: string; albaran: number }

/** Cuenta que este terminal tiene reservada (se renueva con el latido). */
let reservada: CuentaReservada | null = null
/** Si no es null, otro terminal está usando la cuenta y esta pantalla queda bloqueada. */
const bloqueo = ref<{ mensaje: string; cuenta: CuentaReservada; perdido: boolean } | null>(null)
const tomandoControl = ref(false)

const usuarioActual = computed(() => {
  const u = auth.usuario as { nombre?: string; codigo?: string; usuario?: string } | null
  return (u?.nombre || u?.codigo || u?.usuario || '').toString()
})

function esConflicto(e: unknown): boolean {
  return (e as { response?: { status?: number } })?.response?.status === 409
}

/** Reserva la cuenta. Devuelve false (y deja el panel de bloqueo) si la usa otro terminal. */
async function reservarCuenta(c: CuentaReservada, forzar = false): Promise<boolean> {
  try {
    await bloquearCuentaRestaurante(c.empresa, c.tipo, c.albaran, codigoPuesto.value, usuarioActual.value, forzar)
    reservada = c
    bloqueo.value = null
    return true
  } catch (e: unknown) {
    if (!esConflicto(e)) throw e
    reservada = null
    bloqueo.value = { mensaje: extractApiError(e, traducir('La cuenta la está usando otro terminal.')), cuenta: c, perdido: false }
    return false
  }
}

async function soltarCuenta() {
  const c = reservada
  reservada = null
  if (!c) return
  try {
    await liberarCuentaRestaurante(c.empresa, c.tipo, c.albaran)
  } catch {
    // Si no se pudo avisar, la reserva caduca sola en menos de un minuto.
  }
}

/** Renueva la reserva. Si otro terminal tomó el control mientras tanto, bloquea esta pantalla. */
async function latido() {
  const c = reservada
  if (!c || (cerrada.value && !cobroParcial.value) || bloqueo.value) return
  try {
    await bloquearCuentaRestaurante(c.empresa, c.tipo, c.albaran, codigoPuesto.value, usuarioActual.value)
  } catch (e: unknown) {
    if (!esConflicto(e)) return
    reservada = null
    bloqueo.value = {
      mensaje: extractApiError(e, traducir('Otro terminal ha tomado el control de esta cuenta.')),
      cuenta: c,
      perdido: true,
    }
  }
}

async function tomarControl() {
  const b = bloqueo.value
  if (!b || tomandoControl.value) return
  tomandoControl.value = true
  try {
    if (await reservarCuenta(b.cuenta, true)) await cargar()
  } catch (e: unknown) {
    cuenta.error = extractApiError(e, traducir('No se pudo tomar el control de la cuenta'))
  } finally {
    tomandoControl.value = false
  }
}

/* ---------- Cambios hechos desde otro terminal ---------- */
const INTERVALO_SONDEO_MS = 15000
let sondeo: number | undefined

function alVolverVisible() {
  if (!document.hidden) void latido()
}

function pararSondeo() {
  if (sondeo !== undefined) window.clearInterval(sondeo)
  sondeo = undefined
  document.removeEventListener('visibilitychange', alVolverVisible)
}

function arrancarSondeo() {
  pararSondeo()
  document.addEventListener('visibilitychange', alVolverVisible)
  sondeo = window.setInterval(async () => {
    // La reserva se renueva siempre (también con la pantalla en segundo plano).
    await latido()
    const ocupado = !cuenta.venta || !!cerrada.value || bloqueo.value || enviandoCocina.value || cobroAbierto.value
    if (ocupado || document.hidden) return
    if (await cuenta.comprobarCambios()) {
      cuenta.aviso = traducir('La cuenta se ha actualizado: otro terminal ha hecho cambios.')
    }
  }, INTERVALO_SONDEO_MS)
}

/** Si la cuenta es larga, al añadir una línea la lista baja sola hasta ella. */
const listaLineas = ref<HTMLElement | null>(null)
watch(
  () => cuenta.lineas.length,
  async (nuevo, antes) => {
    if (nuevo <= antes) return
    await nextTick()
    const el = listaLineas.value
    if (el) el.scrollTop = el.scrollHeight
  }
)

/** Una cuenta sin productos se puede descartar para dejar la mesa libre (antes se hacía desde el mapa). */
const liberando = ref(false)
const puedeLiberar = computed(() => !!cuenta.venta && cuenta.productos === 0 && !cerrada.value)

async function liberarMesa() {
  const v = cuenta.venta
  if (!v || liberando.value) return
  liberando.value = true
  cocinaError.value = null
  try {
    await liberarMesaRestaurante(empresa.value, codigoPuesto.value, v.tipo, v.albaran)
    volverAlMapa()
  } catch (e: unknown) {
    cocinaError.value = extractApiError(e, traducir('No se pudo liberar la mesa'))
  } finally {
    liberando.value = false
  }
}

/* ---------- Carga inicial ---------- */
const titulo = computed(() => traducir('Mesa {mesa}', { mesa: mesa.value?.nombre || mesaNumero.value }))
const comensales = computed(() => mesa.value?.cuenta?.comensales ?? 0)

async function cargar() {
  errorInicial.value = null
  bloqueo.value = null
  envioSalidaFallido = false
  cerrada.value = null
  if (!empresa.value || !codigoPuesto.value) {
    errorInicial.value = traducir('Configure la tienda y el puesto del equipo para usar el restaurante.')
    return
  }
  try {
    const mapa = await obtenerMapaRestaurante(empresa.value)
    mesa.value = mapa.mesas.find((m) => m.mesa === mesaNumero.value) ?? null
    if (!mesa.value) {
      errorInicial.value = traducir('La mesa no existe.')
      return
    }
    if (!mesa.value.ocupada || !mesa.value.cuenta) {
      errorInicial.value = traducir('Esta mesa no tiene una cuenta abierta. Ábrala desde el mapa.')
      return
    }
    const c = mesa.value.cuenta
    // Cualquier terminal puede abrir la cuenta, pero solo uno a la vez trabaja con ella.
    const reservaOk = await reservarCuenta({ empresa: empresa.value, tipo: c.tipo, albaran: c.albaran })
    if (!reservaOk) {
      cuenta.cerrar()
      return
    }
    const sala = mapa.salas.find((s) => s.sala === mesa.value?.sala)
    await cuenta.abrir(empresa.value, codigoPuesto.value, c.tipo, c.albaran, sala?.tarifa)
    await iniciarCarta()
  } catch (e: unknown) {
    errorInicial.value = extractApiError(e, traducir('No se pudo abrir la cuenta de la mesa'))
  }
}

// AppLayout cachea las vistas (KeepAlive). Al volver a una mesa ya visitada la instancia
// se reactiva sin montarse: hay que releer la cuenta de la BD, si no se ve en blanco
// (el botón «← Mapa» vacía el store) o las líneas de otra mesa.
let primeraActivacion = true
onMounted(() => {
  void cargar()
})
onActivated(() => {
  arrancarSondeo()
  // La primera activación coincide con el montaje (ya carga onMounted).
  if (primeraActivacion) {
    primeraActivacion = false
    return
  }
  void cargar()
})
onDeactivated(() => {
  pararSondeo()
  void soltarCuenta()
})
onUnmounted(() => {
  pararSondeo()
  void soltarCuenta()
})
// Una cuenta cobrada ya no se edita: se suelta para que la mesa quede libre de bloqueos.
watch(cerrada, (c) => {
  if (c && !cobroParcial.value) void soltarCuenta()
})
</script>

<template>
  <div class="cta" :class="`cta--${vista}`" :style="skinTienda.skin.vars">
    <header class="cta-cab">
      <button type="button" class="cta-btn cta-btn--sec" :disabled="enviandoCocina" @click="guardarYVolver">{{ traducir('← Mapa') }}</button>
      <div class="cta-titulo">
        <strong>{{ titulo }}</strong>
        <span v-if="cuenta.venta">{{ traducir('Cuenta') }} {{ cuenta.venta.albaran }} · {{ comensales }} {{ traducir('comensales') }}</span>
      </div>
      <div class="cta-pestanas" role="tablist">
        <button type="button" role="tab" :class="{ activa: vista === 'carta' }" @click="vista = 'carta'">{{ traducir('Carta') }}</button>
        <button type="button" role="tab" :class="{ activa: vista === 'cuenta' }" @click="vista = 'cuenta'">
          {{ traducir('Cuenta ·') }} {{ euros(cuenta.total) }}
        </button>
      </div>
    </header>

    <p v-if="errorInicial" class="cta-error" role="alert">
      {{ errorInicial }}
      <RouterLink to="/restaurante">{{ traducir('Volver al mapa') }}</RouterLink>
    </p>
    <p v-else-if="cuenta.cargando" class="cta-info">{{ traducir('Abriendo la cuenta…') }}</p>

    <p v-if="cuenta.error" class="cta-error" role="alert" @click="cuenta.error = null">{{ cuenta.error }}</p>
    <p v-if="cuenta.aviso" class="cta-info" role="status" @click="cuenta.aviso = null">{{ cuenta.aviso }}</p>

    <div v-if="bloqueo" class="cta-bloqueo" role="alertdialog" aria-modal="true" :aria-labelledby="traducir('cta-bloqueo-titulo')">
      <div class="cta-bloqueo-caja">
        <h2 id="cta-bloqueo-titulo">{{ bloqueo.perdido ? traducir('Cuenta en uso en otro terminal') : traducir('Cuenta en uso') }}</h2>
        <p>{{ traducir(bloqueo.mensaje) }}</p>
        <p v-if="bloqueo.perdido" class="cta-bloqueo-nota">
          {{ traducir('Los cambios de esta pantalla que no se hubieran guardado se perderán si toma el control.') }}
        </p>
        <p v-else class="cta-bloqueo-nota">
          {{ traducir('Si ese terminal se ha quedado colgado, puede tomar el control; el otro dejará de poder editar la cuenta.') }}
        </p>
        <div class="cta-bloqueo-acciones">
          <button type="button" class="cta-btn" :disabled="tomandoControl" @click="tomarControl">
            {{ tomandoControl ? traducir('Tomando el control…') : traducir('Tomar el control') }}
          </button>
          <RouterLink class="cta-btn cta-btn--sec" to="/restaurante" @click="cuenta.cerrar()">{{ traducir('Volver al mapa') }}</RouterLink>
        </div>
      </div>
    </div>

    <div v-if="cuenta.venta" class="cta-cuerpo">
      <!-- Carta -->
      <section class="cta-panel cta-carta" :aria-label="traducir('Carta')">
        <div class="cta-entrada">
          <label class="cta-cant">
            <span>{{ traducir('Cant.') }}</span>
            <input v-model="cantidad" inputmode="decimal" :disabled="!!cerrada" />
          </label>
          <input
            ref="inputCodigo"
            v-model="codigo"
            class="cta-codigo"
            type="text"
            autocomplete="off"
            :placeholder="traducir('Código, EAN o nombre')"
            :disabled="!!cerrada"
            @keydown.enter.prevent="anadirCodigo"
          />
          <button type="button" class="cta-btn" :disabled="!!cerrada || !codigo.trim()" @click="anadirCodigo">
            {{ traducir('Añadir') }}
          </button>
          <button type="button" class="cta-btn cta-btn--sec" :disabled="!!cerrada" @click="abrirBuscador">
            {{ traducir('Buscar') }}
          </button>
          <button
            type="button"
            class="cta-btn cta-btn--sec"
            :disabled="!!cerrada || cuenta.guardando"
            :title="traducir('Mensaje en el ticket (ENTRANTES, PRIMEROS…) que separa los productos por apartados')"
            @click="abrirApartado"
          >
            {{ traducir('Apartado') }}
          </button>
        </div>

        <!-- Mesa con una silla por comensal: tocar una silla fija el comensal al que van los productos. -->
        <div
          v-if="cuenta.pideComensal && cuenta.comensalesMesa <= 12"
          class="cta-mesa-figura"
          :style="figuraEstilo"
          role="group"
          :aria-label="traducir('Comensal que pide los productos')"
        >
          <RestauranteMesaFigura
            :forma="mesa?.forma || 'cuadrada'"
            :asientos="cuenta.comensalesMesa"
            estado="ocupada"
            numeradas
            interactiva
            :deshabilitada="!!cerrada"
            :activa="cuenta.comensalActivo"
            :con-pedido="comensalesConPedido"
            @silla="cuenta.fijarComensal"
          >
            {{ mesa?.nombre || mesaNumero }}
          </RestauranteMesaFigura>
        </div>
        <!-- Botones C1, C2…: siempre disponibles (además de las sillas) para elegir el comensal sin depender del dibujo. -->
        <div v-if="cuenta.pideComensal" class="cta-comensales" role="group" :aria-label="traducir('Comensal que pide los productos')">
          <span class="cta-etq">{{ traducir('Comensal') }}</span>
          <button
            v-for="n in comensalesOpciones"
            :key="n"
            type="button"
            class="cta-btn cta-btn--sec cta-comensal"
            :class="{ activa: cuenta.comensalActivo === n }"
            :disabled="!!cerrada"
            :aria-pressed="cuenta.comensalActivo === n"
            @click="cuenta.fijarComensal(n)"
          >
            {{ traducir('C') }}{{ n }}
          </button>
        </div>

        <div class="cta-niveles">
          <button type="button" class="cta-btn cta-btn--sec" :disabled="pila.length < 2" @click="volverNivel">
            {{ traducir('← Atrás') }}
          </button>
          <span class="cta-ruta">{{ pila.map((p) => p.etiqueta).join(' › ') }}</span>
        </div>

        <!-- Con la cuenta en otra pestaña (móvil), se ven siempre las últimas líneas para comprobar lo que se acaba de entrar. -->
        <button
          v-if="cuenta.ultimasLineas.length"
          type="button"
          class="cta-ultimas"
          :aria-label="traducir('Últimas líneas de la cuenta. Pulse para ver la cuenta completa')"
          @click="vista = 'cuenta'"
        >
          <span
            v-for="(l, i) in cuenta.ultimasLineas"
            :key="i"
            class="cta-ultima"
            :class="{ reciente: i === 0 }"
          >
            <span class="cta-ultima-cant">{{ l.cantidad }} ×</span>
            <span class="cta-ultima-nombre">
              {{ l.descripcion || l.articulo }}<em v-if="l.anotacion" class="cta-ultima-nota"> » {{ l.anotacion }}</em>
            </span>
            <span class="cta-ultima-imp">{{ euros(l.importe) }}</span>
          </span>
        </button>

        <div class="cta-teclado" :class="{ bloqueado: !!cerrada }">
          <TpvTecladoGrid :nivel="nivelData" :cargando="cargandoCarta" @boton="onBoton" />
        </div>
      </section>

      <!-- Cuenta -->
      <section class="cta-panel cta-lista" :aria-label="traducir('Cuenta')">
        <div class="cta-cliente">
          <div class="cta-cliente-dato">
            <span class="cta-etq">{{ traducir('Cliente') }}</span>
            <strong>{{ cuenta.cliente?.razonSocial || cuenta.cliente?.codigo || traducir('Sin cliente (ticket anónimo)') }}</strong>
            <small v-if="cuenta.cliente">{{ cuenta.cliente.nif }} {{ cuenta.cliente.email }}</small>
          </div>
          <div class="cta-cliente-acc">
            <button type="button" class="cta-btn cta-btn--sec" :disabled="!!cerrada" @click="clienteAbierto = true">
              {{ cuenta.cliente ? traducir('Cambiar') : traducir('Cliente') }}
            </button>
            <button type="button" class="cta-btn cta-btn--sec" :disabled="!!cerrada" @click="altaClienteAbierta = true">
              {{ traducir('Nuevo') }}
            </button>
          </div>
        </div>

        <RestauranteDividirCuenta
          v-if="dividiendo && !cerrada && cuenta.venta"
          :lineas="cuenta.lineas"
          :totales="cuenta.totalesPorComensal"
          :puede-cobrar="cuenta.puedeCobrar"
          :ocupado="cuenta.guardando || enviandoCocina"
          @cerrar="dividiendo = false"
          @asignar="onAsignarDividir"
          @cobrar="cobrarComensalDividir"
        />

        <ul v-show="!(dividiendo && !cerrada)" ref="listaLineas" class="cta-lineas">
          <li v-if="!cuenta.lineas.length" class="cta-vacia">{{ traducir('Aún no hay productos. Elíjalos en la carta.') }}</li>
          <template v-for="(l, i) in cuenta.lineas" :key="`${l.articulo}-${l.precio}-${i}`">
          <li v-if="esLineaMensaje(l)" class="cta-linea-mensaje" @click="seleccionarLinea(i)">
            <span class="cta-linea-mensaje-texto">{{ l.descripcion }}</span>
            <small v-if="l.impresaCocina" class="cta-en-cocina">{{ traducir('✓ en cocina') }}</small>
            <button
              type="button"
              class="cta-linea-del"
              :disabled="!!cerrada || cuenta.guardando"
              :aria-label="traducir('Quitar mensaje')"
              @click.stop="quitar(i)"
            >
              ×
            </button>
          </li>
          <li
            v-else
            :class="{ sel: seleccion === i, 'cta-linea--enviada': l.impresaCocina }"
            @click="seleccionarLinea(i)"
          >
            <div class="cta-linea-desc">
              <span v-if="l.impresaCocina" class="cta-badge-cocina">{{ traducir('✓ Ya en cocina') }}</span>
              <span class="cta-linea-nombre"><span v-if="cuenta.pideComensal && l.comensal" class="cta-linea-com">{{ traducir('C') }}{{ l.comensal }}</span> {{ l.descripcion || l.articulo }}</span>
              <small>
                {{ euros(l.precio) }}
                <template v-if="l.pjeDto > 0"> {{ traducir('· dto') }} {{ l.pjeDto }}%</template>
              </small>
              <small v-for="(nota, n) in dividirNotas(l.anotacion)" :key="n" class="cta-linea-nota">» {{ nota }}</small>
            </div>
            <div class="cta-linea-cant" @click.stop>
              <button type="button" :disabled="!!cerrada || cuenta.guardando" :aria-label="traducir('Quitar una unidad')" @click="cuenta.cambiarCantidad(i, -1)">−</button>
              <span>{{ l.cantidad }}</span>
              <button type="button" :disabled="!!cerrada || cuenta.guardando" :aria-label="traducir('Añadir una unidad')" @click="cuenta.cambiarCantidad(i, 1)">+</button>
            </div>
            <span class="cta-linea-imp">{{ euros(l.importe) }}</span>
            <button
              type="button"
              class="cta-linea-del"
              :disabled="!!cerrada || cuenta.guardando"
              :aria-label="traducir('Quitar producto')"
              @click.stop="quitar(i)"
            >
              ×
            </button>
          </li>
          </template>
        </ul>

        <div v-if="seleccion >= 0 && cuenta.lineas[seleccion] && !cerrada" class="cta-edicion">
          <button type="button" class="cta-btn cta-btn--sec" @click="editandoPrecio = seleccion">{{ traducir('Precio') }}</button>
          <button type="button" class="cta-btn cta-btn--sec" @click="editandoDescuento = seleccion">{{ traducir('Descuento') }}</button>
          <button
            v-if="cuenta.pideComensal"
            type="button"
            class="cta-btn cta-btn--sec"
            :title="traducir('Pasar al comensal siguiente')"
            @click="comensalSiguiente(seleccion)"
          >
            {{ traducir('Comensal C') }}{{ cuenta.lineas[seleccion]?.comensal ?? 1 }}
          </button>
          <button
            type="button"
            class="cta-btn cta-btn--sec"
            :disabled="cuenta.lineas[seleccion]?.impresaCocina"
            :title="cuenta.lineas[seleccion]?.impresaCocina ? traducir('Ya está en cocina: use Mensaje') : traducir('Nota para cocina sobre este producto')"
            @click="editandoNota = seleccion"
          >
            {{ traducir('Nota') }}
          </button>
        </div>

        <footer class="cta-pie">
          <div class="cta-total">
            <span>{{ traducir('TOTAL') }}</span>
            <strong>{{ euros(cuenta.total) }}</strong>
          </div>

          <template v-if="!cerrada">
            <p v-if="cocinaAviso" class="cta-info" role="status">{{ cocinaAviso }}</p>
            <p v-if="cocinaError" class="cta-error" role="alert">{{ cocinaError }}</p>
            <div class="cta-pie-acc">
              <button
                v-if="puedeLiberar"
                type="button"
                class="cta-btn cta-btn--sec"
                :disabled="liberando"
                @click="liberarMesa"
              >
                {{ liberando ? traducir('Liberando…') : traducir('Liberar mesa') }}
              </button>
              <button
                v-if="cuenta.lineas.length > 0"
                type="button"
                class="cta-btn cta-btn--sec cta-btn--anular"
                :disabled="anulandoTodo || cuenta.guardando"
                @click="pedirAnularTodo"
              >
                {{ anulandoTodo ? traducir('Anulando…') : traducir('Anular todo') }}
              </button>
              <button
                type="button"
                class="cta-btn cta-btn--sec"
                :disabled="!cuenta.venta"
                @click="mensajeCocinaAbierto = true"
              >
                {{ traducir('Mensaje') }}
              </button>
              <button
                type="button"
                class="cta-btn cta-btn--sec"
                :disabled="!cuenta.venta || enviandoCocina"
                @click="enviarACocina"
              >
                {{ enviandoCocina ? traducir('Enviando…') : traducir('A cocina') }}
              </button>
              <button
                type="button"
                class="cta-btn cta-btn--guardar"
                :disabled="cuenta.guardando"
                @click="guardarYVolver"
              >
                {{ cuenta.guardando ? traducir('Guardando…') : traducir('Guardar') }}
              </button>
              <button
                v-if="cuenta.lineas.length > 0"
                type="button"
                class="cta-btn cta-btn--sec"
                :disabled="cuenta.guardando"
                @click="dividiendo = !dividiendo"
              >
                {{ dividiendo ? traducir('Ocultar división') : traducir('Dividir cuenta') }}
              </button>
              <button type="button" class="cta-btn cta-btn--cobrar" :disabled="!cuenta.puedeCobrar" @click="abrirCobro">
                {{ traducir('Cobrar') }}
              </button>
            </div>
          </template>
          <template v-else>
            <p class="cta-ok" role="status">{{ mensajeCobro }}</p>
            <p v-if="errorImpresion" class="cta-error" role="alert">{{ errorImpresion }}</p>
            <div class="cta-cerrada-acc">
              <button type="button" class="cta-btn" :disabled="imprimiendo" @click="imprimirCerrada">
                {{ imprimiendo ? traducir('Imprimiendo…') : traducir('Imprimir') }}
              </button>
              <button type="button" class="cta-btn cta-btn--sec" @click="postVentaOpen = true">{{ traducir('Enviar por email') }}</button>
              <button v-if="cobroParcial" type="button" class="cta-btn cta-btn--cobrar" @click="seguirCuenta">
                {{ traducir('Seguir con la cuenta') }}
              </button>
              <button v-else type="button" class="cta-btn cta-btn--cobrar" @click="volverAlMapa">{{ traducir('Volver al mapa') }}</button>
            </div>
          </template>
        </footer>
      </section>
    </div>

    <TpvArticuloBuscarModal
      :open="buscarAbierto"
      :tarifa="cuenta.contexto?.tarifa || 1"
      :inicial="buscarInicial"
      @seleccionar="onArticuloBuscado"
      @cancelar="buscarAbierto = false"
    />

    <RestauranteApartadoModal
      :open="apartadoAbierto"
      :apartados="apartadosOpciones"
      @cerrar="apartadoAbierto = false"
      @anadir="onApartado"
    />

    <TpvClienteModal
      :open="clienteAbierto"
      :actual="cuenta.cliente"
      @seleccionar="onClienteSeleccionado"
      @quitar="onClienteQuitado"
      @cancelar="clienteAbierto = false"
    />

    <RestauranteMensajeCocinaModal
      :open="mensajeCocinaAbierto"
      :empresa="empresa"
      :puesto="codigoPuesto || cuenta.venta?.puesto || ''"
      :tipo="cuenta.venta?.tipo || 'A'"
      :albaran="cuenta.venta?.albaran ?? 0"
      :mesa-nombre="mesa?.nombre || traducir('Mesa {mesa}', { mesa: mesaNumero })"
      @cerrar="mensajeCocinaAbierto = false"
      @enviado="onMensajeCocinaEnviado"
    />

    <ConfirmDialog
      :open="confirmAnularTodoOpen"
      :title="traducir('Anular todo')"
      :message="mensajeAnularTodo"
      :confirm-label="traducir('Sí, anular todo')"
      :cancel-label="traducir('No')"
      focus-cancel
      @confirm="confirmarAnularTodo"
      @cancel="confirmAnularTodoOpen = false"
    />

    <RestauranteClienteAltaModal
      :open="altaClienteAbierta"
      :empresa="empresa"
      @cerrar="altaClienteAbierta = false"
      @creado="onClienteCreado"
    />

    <TpvPrecioModal
      :open="!!precioPendiente"
      :titulo="traducir('PRECIO DEL ARTÍCULO')"
      :articulo="precioPendiente?.articulo ?? ''"
      :descripcion="precioPendiente?.descripcion ?? ''"
      :cantidad="precioPendiente?.cantidad ?? 1"
      @confirmar="onPrecioConfirmado"
      @cancelar="precioPendiente = null"
    />

    <TpvPrecioModal
      :open="editandoPrecio >= 0"
      :titulo="traducir('CAMBIAR PRECIO')"
      :articulo="cuenta.lineas[editandoPrecio]?.articulo ?? ''"
      :descripcion="cuenta.lineas[editandoPrecio]?.descripcion ?? ''"
      :cantidad="cuenta.lineas[editandoPrecio]?.cantidad ?? 1"
      :precio-inicial="cuenta.lineas[editandoPrecio]?.precio"
      @confirmar="onPrecioLinea"
      @cancelar="editandoPrecio = -1"
    />

    <RestauranteNotaLineaModal
      :open="editandoNota >= 0"
      :empresa="empresa"
      :producto="cuenta.lineas[editandoNota]?.descripcion || cuenta.lineas[editandoNota]?.articulo || ''"
      :inicial="cuenta.lineas[editandoNota]?.anotacion ?? ''"
      @cerrar="editandoNota = -1"
      @guardar="onNotaLinea"
    />

    <TpvDescuentoModal
      :open="editandoDescuento >= 0"
      :articulo="cuenta.lineas[editandoDescuento]?.articulo ?? ''"
      :descripcion="cuenta.lineas[editandoDescuento]?.descripcion ?? ''"
      :descuento-inicial="cuenta.lineas[editandoDescuento]?.pjeDto ?? 0"
      @confirmar="onDescuentoLinea"
      @cancelar="editandoDescuento = -1"
    />

    <TpvCobroModal
      :open="cobroAbierto"
      :total="totalCobro"
      :formas-pago="formasPagoCobro"
      :empresa="cuenta.contexto?.empresa"
      :permite-factura="cuenta.permiteFactura"
      :tipos-permitidos="['T', 'F']"
      :guardando="cuenta.guardando || enviandoCocina"
      @confirmar="onCobroConfirmado"
      @cancelar="cobroAbierto = false; cobroComensal = null"
    />

    <VentaImpresionA4Modal
      ref="a4ModalRef"
      :open="a4Open"
      :titulo="a4Prep?.titulo || traducir('Documento')"
      :plantilla="a4Prep?.plantilla ?? null"
      :datos="a4Prep?.datos ?? null"
      :impresora-nombre="a4Prep?.impresoraNombre || ''"
      :imprimiendo="imprimiendo"
      oculto
      @cerrar="a4Open = false"
      @imprimir="imprimirDocumentoA4"
    />

    <VentaPostFinalizacionModal
      :open="postVentaOpen"
      :documento="documentoCerrado"
      :email-inicial="cerrada?.email || cuenta.cliente?.email"
      :procesando="postVentaEnviando"
      :error="postVentaError"
      @imprimir="imprimirTrasCobro"
      @email="enviarTrasCobro"
      @omitir="omitirTrasCobro"
    />
  </div>
</template>

<style scoped>
.cta {
  display: flex;
  flex-direction: column;
  gap: 0.6rem;
  padding: 0.6rem;
  height: 100%;
  min-height: 0;
  box-sizing: border-box;
}
.cta-cab {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.6rem;
}
.cta-titulo {
  display: flex;
  flex-direction: column;
  flex: 1;
  min-width: 8rem;
}
.cta-titulo span {
  font-size: 0.85rem;
  color: #475569;
}
.cta-pestanas {
  display: none;
  gap: 0.3rem;
}
.cta-pestanas button {
  min-height: 44px;
  padding: 0 0.9rem;
  border: 1px solid #cbd5e1;
  background: #fff;
  border-radius: 8px;
  font-weight: 600;
  cursor: pointer;
}
.cta-pestanas button.activa {
  background: var(--color-primario, #2563eb);
  color: #fff;
  border-color: transparent;
}
.cta-btn {
  min-height: 44px;
  padding: 0 1rem;
  border: none;
  border-radius: 8px;
  background: var(--color-primario, #2563eb);
  color: #fff;
  font-weight: 600;
  cursor: pointer;
  text-decoration: none;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}
.cta-btn:disabled {
  opacity: 0.5;
  cursor: default;
}
.cta-btn--sec {
  background: #e5e7eb;
  color: #111827;
}
/* Acción destructiva: se distingue de las demás teclas secundarias. */
.cta-btn--anular {
  background: #fee2e2;
  color: #991b1b;
}
.cta-pie-acc {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}
.cta-pie-acc .cta-btn {
  flex: 1 1 6.5rem;
}
.cta-btn--guardar {
  background: #475569;
  font-size: 1.1rem;
}
.cta-btn--cobrar {
  background: #16a34a;
  font-size: 1.1rem;
}
.cta-error {
  margin: 0;
  color: #b91c1c;
}
.cta-bloqueo {
  position: fixed;
  inset: 0;
  z-index: 5300;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
  background: rgba(15, 23, 42, 0.7);
}
.cta-bloqueo-caja {
  width: min(28rem, 100%);
  padding: 1.25rem;
  border-radius: 12px;
  background: #fff;
  color: #0f172a;
  display: flex;
  flex-direction: column;
  gap: 0.6rem;
}
.cta-bloqueo-caja h2 {
  margin: 0;
  font-size: 1.15rem;
}
.cta-bloqueo-caja p {
  margin: 0;
}
.cta-bloqueo-nota {
  color: #475569;
  font-size: 0.9rem;
}
.cta-bloqueo-acciones {
  display: flex;
  flex-wrap: wrap;
  gap: 0.6rem;
  margin-top: 0.4rem;
}
.cta-info {
  margin: 0;
  padding: 0.4rem 0.7rem;
  border-radius: 8px;
  background: #eff6ff;
  color: #1e3a8a;
}
.cta-ok {
  margin: 0;
  padding: 0.5rem 0.7rem;
  border-radius: 8px;
  background: #ecfdf5;
  color: #065f46;
  font-weight: 600;
}
.cta-cuerpo {
  display: grid;
  grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr);
  gap: 0.6rem;
  flex: 1;
  min-height: 0;
}
.cta-panel {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  min-height: 0;
  /* Con la ventana baja, el panel se desplaza en vez de apretar sus elementos. */
  overflow-y: auto;
  padding: 0.6rem;
  border: 1px solid #cbd5e1;
  border-radius: 12px;
  background: #fff;
  box-sizing: border-box;
}
.cta-entrada {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
  align-items: flex-end;
}
.cta-cant {
  display: flex;
  flex-direction: column;
  font-size: 0.75rem;
  width: 4rem;
}
.cta-cant input,
.cta-codigo {
  min-height: 44px;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  padding: 0 0.6rem;
  font: inherit;
  /* 16 px como mínimo: con menos, Safari/iOS amplía la página al enfocar el campo. */
  font-size: 16px;
  box-sizing: border-box;
}
.cta-codigo {
  flex: 1;
  min-width: 9rem;
}
.cta-niveles {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}
.cta-ruta {
  color: #475569;
  font-size: 0.9rem;
}
.cta-teclado {
  flex: 1;
  min-height: 14rem;
  overflow: auto;
}
/* Tira «últimas líneas»: solo en el diseño de una columna, donde la cuenta queda en otra pestaña. */
.cta-ultimas {
  display: none;
  flex-direction: column;
  gap: 0.15rem;
  width: 100%;
  padding: 0.35rem 0.6rem;
  border: 1px solid #bfdbfe;
  border-radius: 8px;
  background: #eff6ff;
  color: #1e3a8a;
  font: inherit;
  text-align: left;
  cursor: pointer;
}
.cta-ultima {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  gap: 0.5rem;
  align-items: baseline;
  font-size: 0.85rem;
  opacity: 0.75;
}
.cta-ultima.reciente {
  font-size: 1rem;
  font-weight: 700;
  opacity: 1;
}
.cta-ultima-nombre {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.cta-ultima-cant,
.cta-ultima-imp {
  font-weight: 700;
}
.cta-teclado.bloqueado {
  opacity: 0.5;
  pointer-events: none;
}
.cta-cliente {
  display: flex;
  justify-content: space-between;
  gap: 0.5rem;
  align-items: center;
  flex-wrap: wrap;
}
.cta-cliente-dato {
  display: flex;
  flex-direction: column;
  min-width: 0;
}
.cta-etq {
  font-size: 0.75rem;
  color: #64748b;
}
.cta-cliente-acc {
  display: flex;
  gap: 0.4rem;
}
.cta-lineas {
  list-style: none;
  margin: 0;
  padding: 0;
  flex: 1;
  min-height: 8rem;
  overflow: auto;
  border-top: 1px solid #e2e8f0;
}
.cta-lineas li {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto auto auto;
  gap: 0.5rem;
  align-items: center;
  padding: 0.45rem 0.2rem;
  border-bottom: 1px solid #e2e8f0;
  cursor: pointer;
}
.cta-lineas li.sel {
  background: #eff6ff;
}
/* Producto ya enviado a cocina: se distingue de lo pendiente. Las unidades nuevas van en otra línea. */
.cta-lineas li.cta-linea--enviada {
  background: #f0fdf4;
  border-left: 4px solid #16a34a;
}
.cta-lineas li.cta-linea--enviada.sel {
  background: #dcfce7;
}
.cta-badge-cocina {
  display: inline-block;
  margin-bottom: 2px;
  padding: 0 6px;
  border-radius: 4px;
  background: #16a34a;
  color: #fff;
  font-size: 0.72rem;
  font-weight: 700;
  line-height: 1.5;
}
.cta-lineas li.cta-vacia {
  display: block;
  color: #64748b;
  cursor: default;
}
/* Mensaje del ticket («ENTRANTES»): franja que separa los apartados de la cuenta. */
.cta-lineas li.cta-linea-mensaje {
  grid-template-columns: minmax(0, 1fr) auto auto;
  background: #fef3c7;
  border-left: 4px solid #d97706;
  cursor: default;
}
.cta-linea-mensaje-texto {
  font-weight: 800;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: #92400e;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.cta-linea-desc {
  display: flex;
  flex-direction: column;
  min-width: 0;
}
.cta-linea-nombre {
  font-weight: 600;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.cta-linea-nota {
  display: block;
  color: #b45309;
  font-weight: 600;
  overflow-wrap: anywhere;
}
/* Mesa con sillas numeradas: elegir el comensal tocando su silla. */
.cta-mesa-figura {
  position: relative;
  /* Está en una columna flex y todo su contenido es absoluto (mínimo 0): sin esto se encoge hasta desaparecer. */
  flex: 0 0 auto;
  height: 128px;
  width: min(100%, calc(128px * var(--ratio, 1)));
  margin: 10px auto 12px;
  font-size: 0.9rem;
  --silla: 30px;
}
/* Comensal: fila de selección en la carta y etiqueta C# en cada producto. */
.cta-comensales {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  margin: 4px 0 8px;
}
.cta-comensal {
  min-width: 48px;
}
.cta-comensal.activa {
  background: var(--skin-activa, #1d4ed8);
  border-color: var(--skin-activa, #1d4ed8);
  color: #fff;
}
.cta-linea-com {
  display: inline-block;
  margin-right: 4px;
  padding: 0 5px;
  border-radius: 4px;
  background: #e0e7ff;
  color: #1e3a8a;
  font-size: 0.85em;
  font-weight: 700;
}
.cta-ultima-nota {
  color: #b45309;
  font-style: normal;
}
.cta-en-cocina {
  color: #15803d;
  font-weight: 600;
}
.cta-linea-desc small {
  color: #64748b;
}
.cta-linea-cant {
  display: flex;
  align-items: center;
  gap: 0.35rem;
}
.cta-linea-cant button,
.cta-linea-del {
  width: 40px;
  height: 40px;
  border: 1px solid #cbd5e1;
  background: #f8fafc;
  border-radius: 8px;
  font-size: 1.2rem;
  cursor: pointer;
}
.cta-linea-del {
  color: #b91c1c;
}
.cta-linea-cant span {
  min-width: 1.5rem;
  text-align: center;
  font-weight: 700;
}
.cta-linea-imp {
  min-width: 5rem;
  text-align: right;
  font-weight: 700;
}
.cta-edicion {
  display: flex;
  gap: 0.4rem;
}
.cta-pie {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}
.cta-total {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  font-size: 1.4rem;
}
.cta-cerrada-acc {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
}
.cta-cerrada-acc .cta-btn {
  flex: 1;
}

@media (max-width: 900px) {
  .cta-pestanas {
    display: flex;
  }
  .cta-cuerpo {
    grid-template-columns: 1fr;
  }
  .cta--carta .cta-lista,
  .cta--cuenta .cta-carta {
    display: none;
  }
  .cta-ultimas {
    display: flex;
  }
}
</style>
