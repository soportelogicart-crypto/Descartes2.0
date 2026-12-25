<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import {
  crearAdornoRestaurante,
  crearSalaRestaurante,
  crearCocinaRestaurante,
  eliminarAdornoRestaurante,
  eliminarCocinaRestaurante,
  eliminarMesaRestaurante,
  eliminarSalaRestaurante,
  guardarAdornoRestaurante,
  guardarCocinaRestaurante,
  guardarMesaRestaurante,
  guardarSalaRestaurante,
  listarCocinasRestaurante,
  obtenerMapaRestaurante,
} from '@/api/restaurante'
import RestauranteAdorno from '@/components/restaurante/RestauranteAdorno.vue'
import RestauranteMesaFigura from '@/components/restaurante/RestauranteMesaFigura.vue'
import { ADORNOS_PLANO } from '@/config/restaurante-adornos'
import {
  buscarArticulosCocina,
  crearMensajeCocina,
  eliminarMensajeCocina,
  guardarCocinasArticulo as guardarCocinasArticuloRest,
  guardarImpresorasCocinaPuesto,
  listarImpresorasCocinaPuesto,
  listarMensajesCocina,
} from '@/api/restaurante'
import { getDescartesBridge } from '@/bridge/electron'
import { extractApiError } from '@/composables/extractApiError'
import { usePuestoContextoStore } from '@/stores/puestoContexto'
import { useSkinTiendaStore } from '@/stores/skinTienda'
import type {
  RestArticuloCocina,
  RestCocina,
  RestImpresoraCocinaPuesto,
  RestAdorno,
  RestMapa,
  RestMensajePredefinido,
  RestMesa,
  RestSala,
  RestTipoAdorno,
} from '@/types/restaurante'

const puesto = usePuestoContextoStore()
const skinTienda = useSkinTiendaStore()
const empresa = computed(() => puesto.empresaCodigo?.trim() ?? '')

const mapa = ref<RestMapa | null>(null)
const salaSel = ref<number | null>(null)
const error = ref<string | null>(null)
const aviso = ref<string | null>(null)
const guardando = ref(false)

const nuevaSala = reactive({ nombre: '', tarifa: 1 })
const TARIFAS = [1, 2, 3, 4, 5, 6, 7, 8, 9]
const formaOpciones = [
  { valor: 'cuadrada', etiqueta: 'Cuadrada' },
  { valor: 'redonda', etiqueta: 'Redonda' },
  { valor: 'rectangular', etiqueta: 'Rectangular' },
]

const borrador = reactive({
  mesa: null as number | null,
  esNueva: false,
  nombre: '',
  asientos: 4,
  forma: 'cuadrada',
  x: 0,
  y: 0,
  ancho: 80,
  alto: 80,
})

const salas = computed<RestSala[]>(() => mapa.value?.salas ?? [])
const salaActual = computed(() => salas.value.find((s) => s.sala === salaSel.value) ?? null)
const mesasDeSala = computed<RestMesa[]>(() =>
  (mapa.value?.mesas ?? []).filter((m) => m.sala === salaSel.value)
)
const adornosDeSala = computed<RestAdorno[]>(() =>
  (mapa.value?.adornos ?? []).filter((a) => a.sala === salaSel.value)
)

async function cargar() {
  if (!empresa.value) {
    error.value = traducir('Configure la tienda del equipo para editar las salas.')
    return
  }
  try {
    mapa.value = await obtenerMapaRestaurante(empresa.value)
    error.value = null
    if (salaSel.value === null || !salas.value.some((s) => s.sala === salaSel.value)) {
      salaSel.value = salas.value[0]?.sala ?? null
    }
  } catch (e: unknown) {
    error.value = extractApiError(e, traducir('No se pudo cargar las salas'))
  }
  // Los artículos se cargan solo la primera vez: cada guardado vuelve a pasar por aquí y no debe
  // descartar los cambios aún sin guardar de otras filas de la matriz.
  await Promise.all([
    cargarCocinas(),
    cargarImpresorasPuesto(),
    cargarMensajes(),
    busquedaArticuloHecha.value ? Promise.resolve() : buscarArticulos(),
  ])
}

/* ---------- Cocinas ---------- */
const cocinas = ref<RestCocina[]>([])
const cocinaBorrador = reactive({
  codigo: null as number | null,
  descripcion: '',
  impresora: '',
  impresora2: '',
  lineasSalto: 0,
  cortePorPlato: false,
})

async function cargarCocinas() {
  try {
    cocinas.value = await listarCocinasRestaurante(empresa.value)
  } catch (e: unknown) {
    error.value = extractApiError(e, traducir('No se pudieron cargar las cocinas'))
  }
}

function editarCocina(c: RestCocina) {
  cocinaBorrador.codigo = c.codigo
  cocinaBorrador.descripcion = c.descripcion
  cocinaBorrador.impresora = c.impresora
  cocinaBorrador.impresora2 = c.impresora2
  cocinaBorrador.lineasSalto = c.lineasSalto
  cocinaBorrador.cortePorPlato = c.cortePorPlato
}

function nuevaCocina() {
  cocinaBorrador.codigo = 0
  cocinaBorrador.descripcion = ''
  cocinaBorrador.impresora = ''
  cocinaBorrador.impresora2 = ''
  cocinaBorrador.lineasSalto = 0
  cocinaBorrador.cortePorPlato = false
}

async function guardarCocina() {
  const b = cocinaBorrador
  if (b.codigo === null) return
  const datos = {
    descripcion: b.descripcion,
    impresora: b.impresora,
    impresora2: b.impresora2,
    lineasSalto: b.lineasSalto,
    cortePorPlato: b.cortePorPlato,
  }
  const nueva = b.codigo === 0
  const ok = await ejecutar(
    () =>
      nueva
        ? crearCocinaRestaurante(empresa.value, datos)
        : guardarCocinaRestaurante(empresa.value, b.codigo!, datos),
    traducir('Cocina guardada.')
  )
  if (ok) cocinaBorrador.codigo = null
}

async function borrarCocina(c: RestCocina) {
  if (!window.confirm(traducir('¿Eliminar la cocina {cocina}?', { cocina: c.descripcion || c.codigo }))) return
  await ejecutar(() => eliminarCocinaRestaurante(empresa.value, c.codigo), traducir('Cocina eliminada.'))
  if (cocinaBorrador.codigo === c.codigo) cocinaBorrador.codigo = null
}

/* ---------- Artículos → cocina ---------- */
const busquedaArticulo = ref('')
const articulos = ref<RestArticuloCocina[]>([])
const buscandoArticulos = ref(false)
const busquedaArticuloHecha = ref(false)

/** Sin texto lista los primeros artículos; con texto filtra por código o descripción. */
async function buscarArticulos() {
  const q = busquedaArticulo.value.trim()
  if (!empresa.value) {
    articulos.value = []
    return
  }
  buscandoArticulos.value = true
  try {
    articulos.value = await buscarArticulosCocina(empresa.value, q)
    guardadas.value = Object.fromEntries(
      articulos.value.map((a) => [a.codigo, { cocina: a.cocina, cocina2: a.cocina2 }])
    )
    busquedaArticuloHecha.value = true
  } catch (e: unknown) {
    error.value = extractApiError(e, traducir('No se pudieron buscar los artículos'))
  } finally {
    buscandoArticulos.value = false
  }
}

async function guardarCocinasArticulo(a: RestArticuloCocina) {
  const ok = await ejecutar(
    () => guardarCocinasArticuloRest(empresa.value, a.codigo, a.cocina, a.cocina2),
    traducir('Cocinas de {cocina} guardadas.', { cocina: a.descripcion || a.codigo })
  )
  if (ok) guardadas.value = { ...guardadas.value, [a.codigo]: { cocina: a.cocina, cocina2: a.cocina2 } }
}

/* Orden y filtro de la matriz. Se aplican sobre el valor ya guardado de cada fila: así, al cambiar una
   cocina con el desplegable la fila no salta de sitio ni desaparece hasta que se pulsa Guardar. */
type ColArticulo = 'codigo' | 'descripcion' | 'familia' | 'subfamilia' | 'cocina' | 'cocina2'
const guardadas = ref<Record<string, { cocina: number; cocina2: number }>>({})
const orden = reactive<{ col: ColArticulo | null; asc: boolean }>({ col: null, asc: true })
/** Familia y subfamilia: 'sin' = el artículo no tiene. La subfamilia se guarda como «familia|subfamilia». */
const filtroArt = reactive({ codigo: '', descripcion: '', familia: '', subfamilia: '', cocina: '', cocina2: '' })

function etiquetaFamilia(a: RestArticuloCocina): string {
  if (!a.familia) return ''
  return a.familiaDescripcion ? `${a.familia} · ${a.familiaDescripcion}` : a.familia
}

function etiquetaSubfamilia(a: RestArticuloCocina): string {
  if (!a.subfamilia) return ''
  return a.subfamiliaDescripcion ? `${a.subfamilia} · ${a.subfamiliaDescripcion}` : a.subfamilia
}

function claveSubfamilia(a: RestArticuloCocina): string {
  return a.subfamilia ? `${a.familia}|${a.subfamilia}` : ''
}

/** Familias presentes en los artículos cargados. */
const familiasFiltro = computed(() => {
  const mapa = new Map<string, string>()
  for (const a of articulos.value) {
    if (a.familia && !mapa.has(a.familia)) mapa.set(a.familia, etiquetaFamilia(a))
  }
  return [...mapa.entries()]
    .map(([codigo, etiqueta]) => ({ codigo, etiqueta }))
    .sort((x, y) => x.etiqueta.localeCompare(y.etiqueta, 'es', { numeric: true }))
})

/** Subfamilias presentes en los artículos cargados; si hay familia elegida, solo las de esa familia. */
const subfamiliasFiltro = computed(() => {
  const mapa = new Map<string, string>()
  for (const a of articulos.value) {
    if (!a.subfamilia) continue
    if (filtroArt.familia && filtroArt.familia !== 'sin' && a.familia !== filtroArt.familia) continue
    const clave = claveSubfamilia(a)
    if (!mapa.has(clave)) mapa.set(clave, etiquetaSubfamilia(a))
  }
  return [...mapa.entries()]
    .map(([clave, etiqueta]) => ({ clave, etiqueta }))
    .sort((x, y) => x.etiqueta.localeCompare(y.etiqueta, 'es', { numeric: true }))
})

watch(
  () => filtroArt.familia,
  () => {
    // Una subfamilia de otra familia no puede seguir filtrando: se quita al cambiar la familia.
    filtroArt.subfamilia = ''
  }
)

function norm(texto: string): string {
  return texto
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
}

function cocinaGuardada(a: RestArticuloCocina, col: 'cocina' | 'cocina2'): number {
  return guardadas.value[a.codigo]?.[col] ?? a[col]
}

function etiquetaCocina(codigo: number): string {
  if (!codigo) return ''
  const c = cocinas.value.find((x) => x.codigo === codigo)
  return c ? `${c.codigo} ${c.descripcion}` : String(codigo)
}

function ordenarPor(col: ColArticulo) {
  if (orden.col === col) orden.asc = !orden.asc
  else {
    orden.col = col
    orden.asc = true
  }
}

function ariaOrden(col: ColArticulo): 'ascending' | 'descending' | 'none' {
  if (orden.col !== col) return 'none'
  return orden.asc ? 'ascending' : 'descending'
}

const hayFiltroArt = computed(() => Object.values(filtroArt).some((v) => v !== ''))

function limpiarFiltrosArt() {
  filtroArt.codigo = ''
  filtroArt.descripcion = ''
  filtroArt.familia = ''
  filtroArt.subfamilia = ''
  filtroArt.cocina = ''
  filtroArt.cocina2 = ''
}

const articulosVisibles = computed<RestArticuloCocina[]>(() => {
  const fCod = norm(filtroArt.codigo.trim())
  const fDes = norm(filtroArt.descripcion.trim())
  const lista = articulos.value.filter((a) => {
    if (fCod && !norm(a.codigo).includes(fCod)) return false
    if (fDes && !norm(a.descripcion).includes(fDes)) return false
    if (filtroArt.familia === 'sin' ? a.familia !== '' : filtroArt.familia && a.familia !== filtroArt.familia) {
      return false
    }
    if (filtroArt.subfamilia === 'sin' ? a.subfamilia !== '' : filtroArt.subfamilia && claveSubfamilia(a) !== filtroArt.subfamilia) {
      return false
    }
    for (const col of ['cocina', 'cocina2'] as const) {
      const f = filtroArt[col]
      if (f === '') continue
      const v = cocinaGuardada(a, col)
      if (f === 'sin' ? v !== 0 : v !== Number(f)) return false
    }
    return true
  })
  const col = orden.col
  if (!col) return lista
  const dir = orden.asc ? 1 : -1
  const clave = (a: RestArticuloCocina): string => {
    if (col === 'cocina' || col === 'cocina2') return etiquetaCocina(cocinaGuardada(a, col))
    if (col === 'familia') return etiquetaFamilia(a)
    if (col === 'subfamilia') return etiquetaSubfamilia(a)
    return a[col]
  }
  return [...lista].sort(
    (x, y) => dir * clave(x).localeCompare(clave(y), 'es', { numeric: true, sensitivity: 'base' })
  )
})

/* ---------- Impresoras de cocina del puesto ---------- */
const puestoCodigo = computed(() => puesto.puestoCodigo?.trim() ?? '')
const impresorasPuesto = ref<RestImpresoraCocinaPuesto[]>([])
const impresorasSistema = ref<string[]>([])

async function cargarImpresorasSistema() {
  const bridge = getDescartesBridge()
  if (!bridge) return
  try {
    const res = await bridge.listPrinters()
    impresorasSistema.value = (res.printers ?? []).map((p) => p.name).filter(Boolean)
  } catch {
    impresorasSistema.value = []
  }
}

async function cargarImpresorasPuesto() {
  if (!empresa.value || !puestoCodigo.value) {
    impresorasPuesto.value = []
    return
  }
  try {
    impresorasPuesto.value = await listarImpresorasCocinaPuesto(empresa.value, puestoCodigo.value)
  } catch (e: unknown) {
    error.value = extractApiError(e, traducir('No se pudieron cargar las impresoras de cocina'))
  }
  void cargarImpresorasSistema()
}

async function guardarImpresorasPuesto(f: RestImpresoraCocinaPuesto) {
  await ejecutar(
    () =>
      guardarImpresorasCocinaPuesto(empresa.value, puestoCodigo.value, f.cocina, {
        impresora: f.impresora,
        impresora2: f.impresora2,
      }),
    traducir('Impresoras de {cocina} guardadas en el puesto {puesto}.', { cocina: f.descripcion || traducir('cocina {codigo}', { codigo: f.cocina }), puesto: puestoCodigo.value })
  )
}

/* ---------- Mensajes predefinidos ---------- */
/** Dos usos: `mesa` (mensaje general: «marchen segundos») y `producto` (nota de una línea: «sin cebolla»). */
const todosMensajes = ref<RestMensajePredefinido[]>([])
const mensajes = computed(() => todosMensajes.value.filter((m) => (m.tipo ?? 'mesa') === 'mesa'))
const notasProducto = computed(() => todosMensajes.value.filter((m) => m.tipo === 'producto'))
/** Apartados del ticket (ENTRANTES, PRIMEROS…): el orden es el de alta. */
const apartados = computed(() => todosMensajes.value.filter((m) => m.tipo === 'apartado'))
const nuevoApartado = ref('')
const nuevoMensaje = ref('')
const nuevaNota = ref('')

async function anadirApartado() {
  const t = nuevoApartado.value.trim()
  if (!t) return
  const ok = await ejecutar(() => crearMensajeCocina(empresa.value, t, 'apartado'), traducir('Apartado añadido.'))
  if (ok) nuevoApartado.value = ''
}

async function cargarMensajes() {
  if (!empresa.value) return
  try {
    todosMensajes.value = await listarMensajesCocina(empresa.value)
  } catch (e: unknown) {
    error.value = extractApiError(e, traducir('No se pudieron cargar los mensajes'))
  }
}

async function anadirMensaje() {
  const t = nuevoMensaje.value.trim()
  if (!t) return
  const ok = await ejecutar(() => crearMensajeCocina(empresa.value, t, 'mesa'), traducir('Mensaje añadido.'))
  if (ok) nuevoMensaje.value = ''
}

async function anadirNota() {
  const t = nuevaNota.value.trim()
  if (!t) return
  const ok = await ejecutar(() => crearMensajeCocina(empresa.value, t, 'producto'), traducir('Nota añadida.'))
  if (ok) nuevaNota.value = ''
}

async function borrarMensaje(m: RestMensajePredefinido) {
  if (!window.confirm(traducir('¿Eliminar el mensaje «{texto}»?', { texto: m.texto }))) return
  await ejecutar(() => eliminarMensajeCocina(empresa.value, m.id), traducir('Mensaje eliminado.'))
}

async function ejecutar(accion: () => Promise<unknown>, mensajeOk: string): Promise<boolean> {
  guardando.value = true
  aviso.value = null
  try {
    await accion()
    aviso.value = mensajeOk
    await cargar()
    return true
  } catch (e: unknown) {
    aviso.value = extractApiError(e, traducir('No se pudo guardar'))
    return false
  } finally {
    guardando.value = false
  }
}

async function crearSala() {
  const nombre = nuevaSala.nombre.trim()
  if (!nombre) {
    aviso.value = traducir('Escriba el nombre de la sala.')
    return
  }
  await ejecutar(async () => {
    const sala = await crearSalaRestaurante(empresa.value, {
      nombre,
      orden: salas.value.length + 1,
      tarifa: nuevaSala.tarifa,
    })
    salaSel.value = sala.sala
    nuevaSala.nombre = ''
  }, traducir('Sala creada.'))
}

async function borrarSala(s: RestSala) {
  if (!window.confirm(traducir('¿Eliminar la sala {sala}?', { sala: s.nombre || s.sala }))) return
  await ejecutar(() => eliminarSalaRestaurante(empresa.value, s.sala), traducir('Sala eliminada.'))
}

async function renombrarSala(s: RestSala, nombre: string) {
  const limpio = nombre.trim()
  if (!limpio || limpio === s.nombre) return
  await ejecutar(
    () =>
      guardarSalaRestaurante(empresa.value, s.sala, {
        nombre: limpio,
        orden: s.orden,
        ancho: s.ancho,
        alto: s.alto,
        tarifa: s.tarifa,
      }),
    'Sala guardada.'
  )
}

/** Tarifa de precios de la sala: las mesas de la sala venden con ella. */
async function cambiarTarifaSala(s: RestSala, valor: string) {
  const tarifa = Number(valor)
  if (!Number.isInteger(tarifa) || tarifa < 1 || tarifa > 9 || tarifa === s.tarifa) return
  await ejecutar(
    () =>
      guardarSalaRestaurante(empresa.value, s.sala, {
        nombre: s.nombre,
        orden: s.orden,
        ancho: s.ancho,
        alto: s.alto,
        tarifa,
      }),
    traducir('Tarifa {tarifa} guardada para {sala}.', { tarifa, sala: s.nombre || traducir('la sala {sala}', { sala: s.sala }) })
  )
}

/* ---------- Arrastrar mesas en el plano ---------- */
const TAMANO_REJILLA = 10
const TAMANO_MIN = 40
const TAMANO_MAX = 1000
const planoRef = ref<HTMLElement | null>(null)

/** Caja de una mesa en unidades de la sala. */
type Caja = { x: number; y: number; ancho: number; alto: number }

/**
 * Arrastre en curso (aún no guardado): mover la mesa o redimensionarla desde la esquina.
 * Si la caja choca con otra mesa, se queda en la última posición libre.
 */
const arrastre = reactive<Caja & { mesa: number | null; modo: 'mover' | 'redimensionar'; movida: boolean }>({
  mesa: null,
  modo: 'mover',
  x: 0,
  y: 0,
  ancho: 0,
  alto: 0,
  movida: false,
})
let arrastreInicio = { px: 0, py: 0, x: 0, y: 0, ancho: 0, alto: 0 }

function cajaMostrada(m: RestMesa): Caja {
  if (arrastre.mesa === m.mesa) return { x: arrastre.x, y: arrastre.y, ancho: arrastre.ancho, alto: arrastre.alto }
  return { x: m.x, y: m.y, ancho: m.ancho, alto: m.alto }
}

function estiloMesa(m: RestMesa, sala: RestSala): Record<string, string> {
  const c = cajaMostrada(m)
  return {
    left: `${(c.x / sala.ancho) * 100}%`,
    top: `${(c.y / sala.alto) * 100}%`,
    width: `${(c.ancho / sala.ancho) * 100}%`,
    height: `${(c.alto / sala.alto) * 100}%`,
  }
}

const ajustarRejilla = (v: number) => Math.round(v / TAMANO_REJILLA) * TAMANO_REJILLA
const acotar = (v: number, min: number, max: number) => Math.min(Math.max(v, min), Math.max(min, max))

/** Mesa de la misma sala con la que choca la caja, o null si queda libre. */
function mesaQueSolapa(mesa: number, sala: number, c: Caja): RestMesa | null {
  for (const o of mapa.value?.mesas ?? []) {
    if (o.mesa === mesa || o.sala !== sala) continue
    if (c.x < o.x + o.ancho && o.x < c.x + c.ancho && c.y < o.y + o.alto && o.y < c.y + c.alto) return o
  }
  return null
}

/** Primer hueco libre de la sala (rejilla de 10) para una mesa de ese tamaño. */
function huecoLibre(ancho: number, alto: number): { x: number; y: number } | null {
  const sala = salaActual.value
  if (!sala) return null
  for (let y = 0; y + alto <= sala.alto; y += TAMANO_REJILLA) {
    for (let x = 0; x + ancho <= sala.ancho; x += TAMANO_REJILLA) {
      if (!mesaQueSolapa(-1, sala.sala, { x, y, ancho, alto })) return { x, y }
    }
  }
  return null
}

function alPulsarMesa(m: RestMesa, e: PointerEvent) {
  if (guardando.value || !planoRef.value) return
  adornoSel.value = null
  iniciarArrastre(m, e, 'mover')
  ;(e.currentTarget as HTMLElement).setPointerCapture(e.pointerId)
}

function alPulsarAsa(m: RestMesa, e: PointerEvent) {
  // Solo la esquina: que no arranque también el arrastre de la mesa.
  e.stopPropagation()
  if (guardando.value || !planoRef.value) return
  iniciarArrastre(m, e, 'redimensionar')
  ;(e.currentTarget as HTMLElement).setPointerCapture(e.pointerId)
}

function iniciarArrastre(m: RestMesa, e: PointerEvent, modo: 'mover' | 'redimensionar') {
  arrastreInicio = { px: e.clientX, py: e.clientY, x: m.x, y: m.y, ancho: m.ancho, alto: m.alto }
  arrastre.mesa = m.mesa
  arrastre.modo = modo
  arrastre.x = m.x
  arrastre.y = m.y
  arrastre.ancho = m.ancho
  arrastre.alto = m.alto
  arrastre.movida = false
}

function alMoverMesa(m: RestMesa, e: PointerEvent) {
  if (arrastre.mesa !== m.mesa || !planoRef.value || !salaActual.value) return
  const rect = planoRef.value.getBoundingClientRect()
  const sala = salaActual.value
  const dx = ((e.clientX - arrastreInicio.px) / rect.width) * sala.ancho
  const dy = ((e.clientY - arrastreInicio.py) / rect.height) * sala.alto
  if (!arrastre.movida && Math.hypot(dx, dy) < 4) return
  arrastre.movida = true

  let caja: Caja
  if (arrastre.modo === 'mover') {
    caja = {
      x: acotar(ajustarRejilla(arrastreInicio.x + dx), 0, sala.ancho - m.ancho),
      y: acotar(ajustarRejilla(arrastreInicio.y + dy), 0, sala.alto - m.alto),
      ancho: m.ancho,
      alto: m.alto,
    }
  } else {
    caja = {
      x: m.x,
      y: m.y,
      ancho: acotar(ajustarRejilla(arrastreInicio.ancho + dx), TAMANO_MIN, Math.min(TAMANO_MAX, sala.ancho - m.x)),
      alto: acotar(ajustarRejilla(arrastreInicio.alto + dy), TAMANO_MIN, Math.min(TAMANO_MAX, sala.alto - m.y)),
    }
  }
  if (mesaQueSolapa(m.mesa, sala.sala, caja)) return
  Object.assign(arrastre, caja)
}

async function alSoltarMesa(m: RestMesa) {
  if (arrastre.mesa !== m.mesa) return
  const movida = arrastre.movida
  const modo = arrastre.modo
  const caja: Caja = { x: arrastre.x, y: arrastre.y, ancho: arrastre.ancho, alto: arrastre.alto }
  arrastre.mesa = null
  arrastre.movida = false
  if (!movida) {
    editarMesa(m)
    return
  }
  if (caja.x === m.x && caja.y === m.y && caja.ancho === m.ancho && caja.alto === m.alto) return
  await guardarCaja(m, caja, modo === 'mover' ? 'Mesa colocada.' : 'Mesa redimensionada.')
}

/** Guarda solo la geometría de una mesa (posición y tamaño), sin tocar nombre ni forma. */
function guardarCaja(m: RestMesa, c: Caja, mensajeOk: string): Promise<boolean> {
  return ejecutar(
    () =>
      guardarMesaRestaurante(empresa.value, m.mesa, {
        sala: m.sala,
        nombre: m.nombre,
        asientos: m.asientos,
        forma: m.forma,
        x: c.x,
        y: c.y,
        ancho: c.ancho,
        alto: c.alto,
      }),
    mensajeOk
  )
}

/* ---------- Adornos del plano (plantas, muros, barra…) ---------- */
const ADORNO_MIN = 12
const adornoSel = ref<number | null>(null)
const arrastreA = reactive<Caja & { id: number | null; modo: 'mover' | 'redimensionar'; movida: boolean }>({
  id: null,
  modo: 'mover',
  x: 0,
  y: 0,
  ancho: 0,
  alto: 0,
  movida: false,
})
let arrastreAInicio = { px: 0, py: 0, x: 0, y: 0, ancho: 0, alto: 0 }

function cajaAdorno(a: RestAdorno): Caja {
  if (arrastreA.id === a.id) return { x: arrastreA.x, y: arrastreA.y, ancho: arrastreA.ancho, alto: arrastreA.alto }
  return { x: a.x, y: a.y, ancho: a.ancho, alto: a.alto }
}

function estiloAdorno(a: RestAdorno): Record<string, string> {
  const sala = salaActual.value
  if (!sala) return {}
  const c = cajaAdorno(a)
  return {
    left: `${(c.x / sala.ancho) * 100}%`,
    top: `${(c.y / sala.alto) * 100}%`,
    width: `${(c.ancho / sala.ancho) * 100}%`,
    height: `${(c.alto / sala.alto) * 100}%`,
  }
}

function iniciarArrastreAdorno(a: RestAdorno, e: PointerEvent, modo: 'mover' | 'redimensionar') {
  arrastreAInicio = { px: e.clientX, py: e.clientY, x: a.x, y: a.y, ancho: a.ancho, alto: a.alto }
  arrastreA.id = a.id
  arrastreA.modo = modo
  arrastreA.x = a.x
  arrastreA.y = a.y
  arrastreA.ancho = a.ancho
  arrastreA.alto = a.alto
  arrastreA.movida = false
}

function alPulsarAdorno(a: RestAdorno, e: PointerEvent) {
  if (guardando.value || !planoRef.value) return
  iniciarArrastreAdorno(a, e, 'mover')
  ;(e.currentTarget as HTMLElement).setPointerCapture(e.pointerId)
}

function alPulsarAsaAdorno(a: RestAdorno, e: PointerEvent) {
  e.stopPropagation()
  if (guardando.value || !planoRef.value) return
  iniciarArrastreAdorno(a, e, 'redimensionar')
  ;(e.currentTarget as HTMLElement).setPointerCapture(e.pointerId)
}

function alMoverAdorno(a: RestAdorno, e: PointerEvent) {
  if (arrastreA.id !== a.id || !planoRef.value || !salaActual.value) return
  const sala = salaActual.value
  const rect = planoRef.value.getBoundingClientRect()
  const dx = ((e.clientX - arrastreAInicio.px) / rect.width) * sala.ancho
  const dy = ((e.clientY - arrastreAInicio.py) / rect.height) * sala.alto
  if (!arrastreA.movida && Math.hypot(dx, dy) < 4) return
  arrastreA.movida = true
  if (arrastreA.modo === 'mover') {
    arrastreA.x = acotar(ajustarRejilla(arrastreAInicio.x + dx), 0, sala.ancho - a.ancho)
    arrastreA.y = acotar(ajustarRejilla(arrastreAInicio.y + dy), 0, sala.alto - a.alto)
    return
  }
  arrastreA.ancho = acotar(ajustarRejilla(arrastreAInicio.ancho + dx), ADORNO_MIN, Math.min(TAMANO_MAX, sala.ancho - a.x))
  arrastreA.alto = acotar(ajustarRejilla(arrastreAInicio.alto + dy), ADORNO_MIN, Math.min(TAMANO_MAX, sala.alto - a.y))
}

async function alSoltarAdorno(a: RestAdorno) {
  if (arrastreA.id !== a.id) return
  const movida = arrastreA.movida
  const caja: Caja = { x: arrastreA.x, y: arrastreA.y, ancho: arrastreA.ancho, alto: arrastreA.alto }
  arrastreA.id = null
  arrastreA.movida = false
  adornoSel.value = a.id
  if (!movida || (caja.x === a.x && caja.y === a.y && caja.ancho === a.ancho && caja.alto === a.alto)) return
  await ejecutar(
    () => guardarAdornoRestaurante(empresa.value, a.id, caja),
    'Adorno colocado.'
  )
}

async function anadirAdorno(tipo: RestTipoAdorno) {
  const sala = salaActual.value
  const def = ADORNOS_PLANO.find((a) => a.tipo === tipo)
  if (!sala || !def || guardando.value) return
  const ancho = Math.min(def.ancho, sala.ancho)
  const alto = Math.min(def.alto, sala.alto)
  const n = adornosDeSala.value.length
  const x = Math.min(20 + (n % 6) * 24, Math.max(0, sala.ancho - ancho))
  const y = Math.min(20 + Math.floor(n / 6) * 24, Math.max(0, sala.alto - alto))
  let creado = 0
  const ok = await ejecutar(async () => {
    const a = await crearAdornoRestaurante(empresa.value, { sala: sala.sala, tipo, x, y, ancho, alto })
    creado = a.id
  }, traducir('Adorno añadido.'))
  if (ok) adornoSel.value = creado
}

async function borrarAdorno() {
  const id = adornoSel.value
  if (id === null) return
  adornoSel.value = null
  await ejecutar(() => eliminarAdornoRestaurante(empresa.value, id), traducir('Adorno eliminado.'))
}

async function girarAdorno() {
  const sala = salaActual.value
  const a = adornosDeSala.value.find((x) => x.id === adornoSel.value)
  if (!sala || !a || guardando.value) return
  const ancho = a.alto
  const alto = a.ancho
  if (ancho > sala.ancho || alto > sala.alto) {
    aviso.value = traducir('Girado no cabe en la sala.')
    return
  }
  const x = acotar(a.x, 0, sala.ancho - ancho)
  const y = acotar(a.y, 0, sala.alto - alto)
  await ejecutar(() => guardarAdornoRestaurante(empresa.value, a.id, { x, y, ancho, alto }), 'Adorno girado.')
}

/** Gira 90° una mesa rectangular: intercambia ancho y alto manteniendo su centro. */
async function girarMesa(m: RestMesa) {
  const sala = salaActual.value
  if (!sala || guardando.value) return
  const ancho = m.alto
  const alto = m.ancho
  const cx = m.x + m.ancho / 2
  const cy = m.y + m.alto / 2
  const caja: Caja = {
    x: acotar(ajustarRejilla(cx - ancho / 2), 0, sala.ancho - ancho),
    y: acotar(ajustarRejilla(cy - alto / 2), 0, sala.alto - alto),
    ancho,
    alto,
  }
  const choca = mesaQueSolapa(m.mesa, sala.sala, caja)
  if (choca) {
    aviso.value = traducir('No se puede girar: la mesa chocaría con la mesa {mesa}.', { mesa: choca.mesa })
    return
  }
  const ok = await guardarCaja(m, caja, 'Mesa girada.')
  if (ok && borrador.mesa === m.mesa) Object.assign(borrador, { x: caja.x, y: caja.y, ancho: caja.ancho, alto: caja.alto })
}

const mesaEditada = computed<RestMesa | null>(() =>
  borrador.mesa === null ? null : mesasDeSala.value.find((m) => m.mesa === borrador.mesa) ?? null
)
const puedeGirar = computed(() => {
  const m = mesaEditada.value
  return m !== null && m.forma !== 'redonda' && m.ancho !== m.alto
})

// La mesa que se está editando se dibuja con lo que hay en el formulario (sillas, forma, nombre) sin
// esperar a guardar, para ver enseguida cuántas sillas quedan alrededor.
const enEdicion = (m: RestMesa) => borrador.mesa === m.mesa && !borrador.esNueva
function asientosDe(m: RestMesa): number {
  if (!enEdicion(m)) return m.asientos
  const n = Math.floor(Number(borrador.asientos))
  return Number.isFinite(n) && n > 0 ? n : m.asientos
}
const formaDe = (m: RestMesa) => (enEdicion(m) ? borrador.forma : m.forma)
const nombreDe = (m: RestMesa) => (enEdicion(m) ? borrador.nombre : m.nombre).trim()

function editarMesa(m: RestMesa) {
  borrador.esNueva = false
  borrador.mesa = m.mesa
  borrador.nombre = m.nombre
  borrador.asientos = m.asientos
  borrador.forma = m.forma
  borrador.x = m.x
  borrador.y = m.y
  borrador.ancho = m.ancho
  borrador.alto = m.alto
}

function nuevaMesa() {
  const usados = (mapa.value?.mesas ?? []).map((m) => m.mesa)
  borrador.esNueva = true
  borrador.mesa = usados.length ? Math.max(...usados) + 1 : 1
  borrador.nombre = ''
  borrador.asientos = 4
  borrador.forma = 'cuadrada'
  borrador.ancho = 80
  borrador.alto = 80
  // Primer hueco libre del plano; si no cabe, 20/20 y el servidor avisará del choque.
  const hueco = huecoLibre(borrador.ancho, borrador.alto)
  borrador.x = hueco?.x ?? 20
  borrador.y = hueco?.y ?? 20
}

async function guardarMesa() {
  if (borrador.mesa === null || salaSel.value === null) return
  const mesa = borrador.mesa
  const ok = await ejecutar(
    () =>
      guardarMesaRestaurante(empresa.value, mesa, {
        sala: salaSel.value!,
        nombre: borrador.nombre,
        asientos: borrador.asientos,
        forma: borrador.forma,
        x: borrador.x,
        y: borrador.y,
        ancho: borrador.ancho,
        alto: borrador.alto,
      }),
    'Mesa guardada.'
  )
  // Si el servidor rechaza (p. ej. solape), el formulario se queda con los datos para corregirlos.
  if (ok) borrador.mesa = null
}

async function borrarMesa(m: RestMesa) {
  if (!window.confirm(traducir('¿Eliminar la mesa {mesa}?', { mesa: m.nombre || m.mesa }))) return
  await ejecutar(() => eliminarMesaRestaurante(empresa.value, m.mesa), traducir('Mesa eliminada.'))
  if (borrador.mesa === m.mesa) borrador.mesa = null
}

onMounted(() => {
  void cargar()
})
</script>

<template>
  <div class="conf" :style="skinTienda.skin.vars">
    <header class="conf-cabecera">
      <h1>{{ traducir('Salas y mesas') }}</h1>
      <RouterLink class="conf-enlace" to="/restaurante">{{ traducir('Volver al restaurante') }}</RouterLink>
    </header>

    <p v-if="error" class="conf-error" role="alert">{{ error }}</p>
    <p v-if="aviso" class="conf-aviso" role="status" @click="aviso = null">{{ aviso }}</p>

    <section class="conf-bloque">
      <h2>{{ traducir('Salas') }}</h2>
      <ul class="conf-salas">
        <li v-for="s in salas" :key="s.sala" :class="{ activa: salaSel === s.sala }">
          <button type="button" class="conf-sala-sel" @click="salaSel = s.sala">
            {{ traducir('Sala') }} {{ s.sala }}
          </button>
          <input
            class="conf-input"
            :value="s.nombre"
            :disabled="guardando"
            maxlength="50"
            :aria-label="traducir('Nombre de la sala')"
            @change="renombrarSala(s, ($event.target as HTMLInputElement).value)"
          />
          <label class="conf-tarifa">
            {{ traducir('Tarifa') }}
            <select
              class="conf-input"
              :value="s.tarifa"
              :disabled="guardando"
              :aria-label="traducir('Tarifa de precios de la sala')"
              @change="cambiarTarifaSala(s, ($event.target as HTMLSelectElement).value)"
            >
              <option v-for="t in TARIFAS" :key="t" :value="t">{{ t }}</option>
            </select>
          </label>
          <button type="button" class="conf-btn conf-btn--peligro" :disabled="guardando" @click="borrarSala(s)">
            {{ traducir('Eliminar') }}
          </button>
        </li>
      </ul>
      <form class="conf-fila" @submit.prevent="crearSala">
        <input v-model="nuevaSala.nombre" class="conf-input" maxlength="50" :placeholder="traducir('Nombre de la nueva sala')" />
        <label class="conf-tarifa">
          {{ traducir('Tarifa') }}
          <select v-model.number="nuevaSala.tarifa" class="conf-input" :aria-label="traducir('Tarifa de la nueva sala')">
            <option v-for="t in TARIFAS" :key="t" :value="t">{{ t }}</option>
          </select>
        </label>
        <button type="submit" class="conf-btn" :disabled="guardando">{{ traducir('Añadir sala') }}</button>
      </form>
    </section>

    <section v-if="salaActual" class="conf-bloque">
      <h2>{{ traducir('Mesas de') }} {{ salaActual.nombre || traducir('la sala ') + salaActual.sala }}</h2>

      <div class="conf-paleta" :aria-label="traducir('Adornos del plano')">
        <button
          v-for="a in ADORNOS_PLANO"
          :key="a.tipo"
          type="button"
          class="conf-btn conf-btn--sec"
          :disabled="guardando"
          @click="anadirAdorno(a.tipo)"
        >
          {{ traducir(a.etiqueta) }}
        </button>
        <button
          v-if="adornoSel !== null"
          type="button"
          class="conf-btn conf-btn--sec"
          :disabled="guardando"
          @click="girarAdorno"
        >
          {{ traducir('Girar') }}
        </button>
        <button
          v-if="adornoSel !== null"
          type="button"
          class="conf-btn conf-btn--peligro"
          :disabled="guardando"
          @click="borrarAdorno"
        >
          {{ traducir('Quitar adorno') }}
        </button>
      </div>

      <div class="conf-plano-wrap">
        <div
          ref="planoRef"
          class="conf-plano"
          :style="{ aspectRatio: `${salaActual.ancho} / ${salaActual.alto}` }"
        >
          <button
            v-for="a in adornosDeSala"
            :key="`adorno-${a.id}`"
            type="button"
            class="conf-adorno"
            :class="{ seleccionada: adornoSel === a.id, arrastrando: arrastreA.id === a.id && arrastreA.movida }"
            :style="estiloAdorno(a)"
            :title="a.tipo"
            @pointerdown="alPulsarAdorno(a, $event)"
            @pointermove="alMoverAdorno(a, $event)"
            @pointerup="alSoltarAdorno(a)"
            @pointercancel="arrastreA.id = null"
          >
            <RestauranteAdorno :tipo="a.tipo" />
            <span
              v-if="adornoSel === a.id"
              class="conf-asa"
              :title="traducir('Arrastre la esquina para cambiar el tamaño')"
              aria-hidden="true"
              @pointerdown="alPulsarAsaAdorno(a, $event)"
            ></span>
          </button>
          <button
            v-for="m in mesasDeSala"
            :key="m.mesa"
            type="button"
            class="conf-mesa"
            :class="{ seleccionada: borrador.mesa === m.mesa, arrastrando: arrastre.mesa === m.mesa && arrastre.movida }"
            :style="estiloMesa(m, salaActual)"
            :title="traducir('Arrastre para colocar. Toque para editar.')"
            @pointerdown="alPulsarMesa(m, $event)"
            @pointermove="alMoverMesa(m, $event)"
            @pointerup="alSoltarMesa(m)"
            @pointercancel="arrastre.mesa = null"
          >
            <RestauranteMesaFigura :forma="formaDe(m)" :asientos="asientosDe(m)">
              <span class="conf-mesa-num">{{ m.mesa }}</span>
              <span v-if="nombreDe(m)" class="conf-mesa-nombre">{{ nombreDe(m) }}</span>
            </RestauranteMesaFigura>
            <span
              v-if="borrador.mesa === m.mesa"
              class="conf-asa"
              :title="traducir('Arrastre la esquina para cambiar el tamaño')"
              aria-hidden="true"
              @pointerdown="alPulsarAsa(m, $event)"
            ></span>
          </button>
        </div>
        <p class="conf-nota">
          {{ traducir('Arrastre las mesas para colocarlas. Toque una mesa para editarla y arrastre su esquina para cambiar el tamaño. Se alinean a una rejilla de 10 y no pueden solaparse con otra mesa de la sala. Los adornos (planta, muro, barra, puerta, ventana, columna) sí pueden quedar junto a las mesas: selecciónelo para girarlo o quitarlo.') }}
        </p>
      </div>

      <table class="conf-tabla">
        <thead>
          <tr>
            <th>{{ traducir('Mesa') }}</th>
            <th>{{ traducir('Nombre') }}</th>
            <th>{{ traducir('Asientos') }}</th>
            <th>{{ traducir('Forma') }}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="m in mesasDeSala" :key="m.mesa">
            <td>{{ m.mesa }}</td>
            <td>{{ m.nombre }}</td>
            <td>{{ m.asientos }}</td>
            <td>{{ m.forma }}</td>
            <td class="conf-acciones">
              <button type="button" class="conf-btn conf-btn--sec" @click="editarMesa(m)">{{ traducir('Editar') }}</button>
              <button type="button" class="conf-btn conf-btn--peligro" :disabled="guardando" @click="borrarMesa(m)">
                {{ traducir('Eliminar') }}
              </button>
            </td>
          </tr>
        </tbody>
      </table>

      <button type="button" class="conf-btn" @click="nuevaMesa">{{ traducir('Nueva mesa') }}</button>

      <form v-if="borrador.mesa !== null" class="conf-form" @submit.prevent="guardarMesa">
        <h3>{{ traducir('Mesa') }} {{ borrador.mesa }}</h3>
        <label>{{ traducir('Número') }} <input v-model.number="borrador.mesa" type="number" min="1" max="32767" class="conf-input" :disabled="!borrador.esNueva" /></label>
        <label>{{ traducir('Nombre (opcional)') }} <input v-model="borrador.nombre" class="conf-input" maxlength="20" /></label>
        <label>{{ traducir('Asientos') }} <input v-model.number="borrador.asientos" type="number" min="1" max="50" class="conf-input" /></label>
        <label>
          {{ traducir('Forma') }}
          <select v-model="borrador.forma" class="conf-input">
            <option v-for="f in formaOpciones" :key="f.valor" :value="f.valor">{{ traducir(f.etiqueta) }}</option>
          </select>
        </label>
        <label>{{ traducir('Posición X') }} <input v-model.number="borrador.x" type="number" min="0" class="conf-input" /></label>
        <label>{{ traducir('Posición Y') }} <input v-model.number="borrador.y" type="number" min="0" class="conf-input" /></label>
        <label>{{ traducir('Ancho') }} <input v-model.number="borrador.ancho" type="number" min="40" class="conf-input" /></label>
        <label>{{ traducir('Alto') }} <input v-model.number="borrador.alto" type="number" min="40" class="conf-input" /></label>
        <div class="conf-fila">
          <button type="submit" class="conf-btn" :disabled="guardando">{{ traducir('Guardar mesa') }}</button>
          <button
            v-if="puedeGirar && mesaEditada"
            type="button"
            class="conf-btn conf-btn--sec"
            :disabled="guardando"
            @click="girarMesa(mesaEditada)"
          >
            {{ traducir('Girar 90°') }}
          </button>
          <button type="button" class="conf-btn conf-btn--sec" @click="borrador.mesa = null">{{ traducir('Cancelar') }}</button>
        </div>
      </form>
      <p class="conf-nota">
        {{ traducir('Las coordenadas están en las mismas unidades que el ancho y alto de la sala.') }}
      </p>
    </section>

    <section class="conf-bloque">
      <h2>{{ traducir('Cocinas') }}</h2>
      <p class="conf-nota">
        {{ traducir('Cada cocina imprime sus comandas en su impresora. Las cocinas son comunes a todas las tiendas.') }}
      </p>
      <table class="conf-tabla">
        <thead>
          <tr>
            <th>{{ traducir('Código') }}</th>
            <th>{{ traducir('Descripción') }}</th>
            <th>{{ traducir('Impresora') }}</th>
            <th>{{ traducir('Impresora 2') }}</th>
            <th>{{ traducir('Líneas de salto') }}</th>
            <th>{{ traducir('Corte por plato') }}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="c in cocinas" :key="c.codigo">
            <td>{{ c.codigo }}</td>
            <td>{{ c.descripcion }}</td>
            <td>{{ c.impresora }}</td>
            <td>{{ c.impresora2 }}</td>
            <td>{{ c.lineasSalto }}</td>
            <td>{{ c.cortePorPlato ? traducir('Sí') : traducir('No') }}</td>
            <td class="conf-acciones">
              <button type="button" class="conf-btn conf-btn--sec" @click="editarCocina(c)">{{ traducir('Editar') }}</button>
              <button type="button" class="conf-btn conf-btn--peligro" :disabled="guardando" @click="borrarCocina(c)">
                {{ traducir('Eliminar') }}
              </button>
            </td>
          </tr>
          <tr v-if="!cocinas.length">
            <td colspan="7" class="conf-nota">{{ traducir('No hay cocinas configuradas.') }}</td>
          </tr>
        </tbody>
      </table>

      <button type="button" class="conf-btn" @click="nuevaCocina">{{ traducir('Nueva cocina') }}</button>

      <form v-if="cocinaBorrador.codigo !== null" class="conf-form" @submit.prevent="guardarCocina">
        <h3>{{ cocinaBorrador.codigo === 0 ? traducir('Nueva cocina') : traducir('Cocina ') + cocinaBorrador.codigo }}</h3>
        <label>{{ traducir('Descripción') }} <input v-model="cocinaBorrador.descripcion" class="conf-input" maxlength="50" required /></label>
        <label>{{ traducir('Impresora') }} <input v-model="cocinaBorrador.impresora" class="conf-input" maxlength="30" /></label>
        <label>{{ traducir('Impresora 2 (opcional)') }} <input v-model="cocinaBorrador.impresora2" class="conf-input" maxlength="30" /></label>
        <label>{{ traducir('Líneas de salto') }} <input v-model.number="cocinaBorrador.lineasSalto" type="number" min="0" max="99" class="conf-input" /></label>
        <label class="conf-check">
          <input v-model="cocinaBorrador.cortePorPlato" type="checkbox" />
          {{ traducir('Corte de papel por plato') }}
        </label>
        <div class="conf-fila">
          <button type="submit" class="conf-btn" :disabled="guardando">{{ traducir('Guardar cocina') }}</button>
          <button type="button" class="conf-btn conf-btn--sec" @click="cocinaBorrador.codigo = null">{{ traducir('Cancelar') }}</button>
        </div>
      </form>
    </section>

    <section class="conf-bloque">
      <h2>{{ traducir('Pantallas de cocina') }}</h2>
      <p class="conf-nota">
        {{ traducir('Abra cada pantalla en el monitor de la cocina. Muestra las comandas abiertas y permite marcarlas como preparando, listo o servido. Se actualiza sola cada pocos segundos.') }}
      </p>
      <div class="conf-linea">
        <RouterLink
          v-for="c in cocinas"
          :key="c.codigo"
          class="conf-btn conf-btn--sec"
          :to="`/restaurante/cocina/${c.codigo}`"
        >
          {{ c.descripcion || traducir('Cocina ') + c.codigo }}
        </RouterLink>
        <span v-if="!cocinas.length" class="conf-nota">{{ traducir('Cree primero una cocina.') }}</span>
      </div>
    </section>

    <section class="conf-bloque">
      <h2>{{ traducir('Artículos por cocina') }}</h2>
      <p class="conf-nota">
        {{ traducir('Cada línea se envía a la cocina principal del artículo y, si tiene, también a la secundaria. Los artículos sin cocina no se envían a cocina.') }}
      </p>
      <form class="conf-linea" @submit.prevent="buscarArticulos">
        <input
          v-model="busquedaArticulo"
          class="conf-input"
          :placeholder="traducir('Código o descripción del artículo')"
          :aria-label="traducir('Buscar artículo')"
        />
        <button type="submit" class="conf-btn" :disabled="buscandoArticulos">{{ traducir('Buscar') }}</button>
      </form>
      <p v-if="articulos.length" class="conf-nota">
        {{ traducir('Mostrando') }} {{ articulosVisibles.length }} {{ traducir('de') }} {{ articulos.length }} {{ traducir('artículos.') }}
        <template v-if="articulos.length >= 1000"> {{ traducir('Hay más de 1000: afine la búsqueda para ver el resto.') }}</template>
        <button v-if="hayFiltroArt" type="button" class="conf-btn conf-btn--sec conf-btn--mini" @click="limpiarFiltrosArt">
          {{ traducir('Quitar filtros') }}
        </button>
      </p>
      <table v-if="articulos.length" class="conf-tabla">
        <thead>
          <tr>
            <th v-for="col in ([['codigo', 'Código'], ['descripcion', 'Descripción'], ['familia', 'Familia'], ['subfamilia', 'Subfamilia'], ['cocina', 'Cocina'], ['cocina2', 'Cocina 2']] as const)" :key="col[0]" :aria-sort="ariaOrden(col[0])">
              <button type="button" class="conf-th-orden" @click="ordenarPor(col[0])">
                {{ col[1] }}
                <span class="conf-th-flecha" aria-hidden="true">{{ orden.col === col[0] ? (orden.asc ? '▲' : '▼') : '↕' }}</span>
              </button>
            </th>
            <th></th>
          </tr>
          <tr class="conf-filtros">
            <th>
              <input v-model="filtroArt.codigo" class="conf-input conf-input--filtro" :placeholder="traducir('Filtrar')" :aria-label="traducir('Filtrar por código')" />
            </th>
            <th>
              <input v-model="filtroArt.descripcion" class="conf-input conf-input--filtro" :placeholder="traducir('Filtrar')" :aria-label="traducir('Filtrar por descripción')" />
            </th>
            <th>
              <select v-model="filtroArt.familia" class="conf-input conf-input--filtro" :aria-label="traducir('Filtrar por familia')">
                <option value="">{{ traducir('Todas') }}</option>
                <option value="sin">{{ traducir('— Sin familia —') }}</option>
                <option v-for="f in familiasFiltro" :key="f.codigo" :value="f.codigo">{{ traducir(f.etiqueta) }}</option>
              </select>
            </th>
            <th>
              <select v-model="filtroArt.subfamilia" class="conf-input conf-input--filtro" :aria-label="traducir('Filtrar por subfamilia')">
                <option value="">{{ traducir('Todas') }}</option>
                <option value="sin">{{ traducir('— Sin subfamilia —') }}</option>
                <option v-for="s in subfamiliasFiltro" :key="s.clave" :value="s.clave">{{ traducir(s.etiqueta) }}</option>
              </select>
            </th>
            <th>
              <select v-model="filtroArt.cocina" class="conf-input conf-input--filtro" :aria-label="traducir('Filtrar por cocina')">
                <option value="">{{ traducir('Todas') }}</option>
                <option value="sin">{{ traducir('— Sin cocina —') }}</option>
                <option v-for="c in cocinas" :key="c.codigo" :value="String(c.codigo)">{{ c.codigo }} · {{ c.descripcion }}</option>
              </select>
            </th>
            <th>
              <select v-model="filtroArt.cocina2" class="conf-input conf-input--filtro" :aria-label="traducir('Filtrar por cocina 2')">
                <option value="">{{ traducir('Todas') }}</option>
                <option value="sin">{{ traducir('— Ninguna —') }}</option>
                <option v-for="c in cocinas" :key="c.codigo" :value="String(c.codigo)">{{ c.codigo }} · {{ c.descripcion }}</option>
              </select>
            </th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="!articulosVisibles.length">
            <td colspan="7" class="conf-nota">{{ traducir('Ningún artículo coincide con los filtros.') }}</td>
          </tr>
          <tr v-for="a in articulosVisibles" :key="a.codigo">
            <td>{{ a.codigo }}</td>
            <td>{{ a.descripcion }}</td>
            <td>{{ etiquetaFamilia(a) }}</td>
            <td>{{ etiquetaSubfamilia(a) }}</td>
            <td>
              <select v-model.number="a.cocina" class="conf-input" :aria-label="traducir('Cocina de ') + a.codigo">
                <option :value="0">{{ traducir('— Sin cocina —') }}</option>
                <option v-for="c in cocinas" :key="c.codigo" :value="c.codigo">{{ c.codigo }} · {{ c.descripcion }}</option>
              </select>
            </td>
            <td>
              <select v-model.number="a.cocina2" class="conf-input" :aria-label="traducir('Cocina 2 de ') + a.codigo">
                <option :value="0">{{ traducir('— Ninguna —') }}</option>
                <option v-for="c in cocinas" :key="c.codigo" :value="c.codigo">{{ c.codigo }} · {{ c.descripcion }}</option>
              </select>
            </td>
            <td>
              <button type="button" class="conf-btn" :disabled="guardando" @click="guardarCocinasArticulo(a)">
                {{ traducir('Guardar') }}
              </button>
            </td>
          </tr>
        </tbody>
      </table>
      <p v-else-if="busquedaArticuloHecha && !buscandoArticulos" class="conf-nota">
        {{ busquedaArticulo.trim() ? traducir('No hay artículos con ese texto.') : traducir('No hay artículos.') }}
      </p>
    </section>

    <section class="conf-bloque">
      <h2>{{ traducir('Impresoras de cocina de este puesto') }}</h2>
      <p class="conf-nota">
        {{ traducir('Puesto') }} {{ puestoCodigo || '—' }}{{ traducir('. Indique la impresora térmica de cada cocina conectada a este equipo. Si una cocina no tiene impresora en el puesto, se usa la impresora general de la cocina.') }}
      </p>
      <datalist id="impresoras-sistema">
        <option v-for="n in impresorasSistema" :key="n" :value="n" />
      </datalist>
      <table v-if="impresorasPuesto.length" class="conf-tabla">
        <thead>
          <tr>
            <th>{{ traducir('Cocina') }}</th>
            <th>{{ traducir('Impresora') }}</th>
            <th>{{ traducir('Impresora 2') }}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="f in impresorasPuesto" :key="f.cocina">
            <td>{{ f.cocina }} · {{ f.descripcion }}</td>
            <td>
              <input v-model="f.impresora" class="conf-input" maxlength="30" list="impresoras-sistema" />
            </td>
            <td>
              <input v-model="f.impresora2" class="conf-input" maxlength="30" list="impresoras-sistema" />
            </td>
            <td>
              <button type="button" class="conf-btn" :disabled="guardando" @click="guardarImpresorasPuesto(f)">
                {{ traducir('Guardar') }}
              </button>
            </td>
          </tr>
        </tbody>
      </table>
      <p v-else class="conf-nota">{{ traducir('No hay cocinas configuradas.') }}</p>
    </section>

    <section class="conf-bloque">
      <h2>{{ traducir('Apartados del ticket') }}</h2>
      <p class="conf-nota">
        {{ traducir('Botones de «Apartado» en la cuenta. Cada uno separa los productos que se añaden detrás en la comanda (ENTRANTES, PRIMEROS, SEGUNDOS…). Si no hay ninguno, se usan ENTRANTES, PRIMEROS, SEGUNDOS, POSTRES y BEBIDAS.') }}
      </p>
      <ul class="conf-lista">
        <li v-for="m in apartados" :key="m.id">
          <span>{{ m.texto }}</span>
          <button type="button" class="conf-btn conf-btn--peligro" :disabled="guardando" @click="borrarMensaje(m)">
            {{ traducir('Eliminar') }}
          </button>
        </li>
        <li v-if="!apartados.length" class="conf-nota">{{ traducir('Se usan los apartados habituales.') }}</li>
      </ul>
      <form class="conf-linea" @submit.prevent="anadirApartado">
        <input v-model="nuevoApartado" class="conf-input" maxlength="50" :placeholder="traducir('Nuevo apartado')" :aria-label="traducir('Nuevo apartado')" />
        <button type="submit" class="conf-btn" :disabled="guardando || !nuevoApartado.trim()">{{ traducir('Añadir') }}</button>
      </form>
    </section>

    <section class="conf-bloque">
      <h2>{{ traducir('Mensajes de mesa para cocina') }}</h2>
      <p class="conf-nota">
        {{ traducir('Mensaje general de la cuenta, no ligado a un producto: «marchen segundos», «urgente», «mesa con prisa».') }}
      </p>
      <ul class="conf-lista">
        <li v-for="m in mensajes" :key="m.id">
          <span>{{ m.texto }}</span>
          <button type="button" class="conf-btn conf-btn--peligro" :disabled="guardando" @click="borrarMensaje(m)">
            {{ traducir('Eliminar') }}
          </button>
        </li>
        <li v-if="!mensajes.length" class="conf-nota">{{ traducir('No hay mensajes predefinidos.') }}</li>
      </ul>
      <form class="conf-linea" @submit.prevent="anadirMensaje">
        <input v-model="nuevoMensaje" class="conf-input" maxlength="200" :placeholder="traducir('Nuevo mensaje')" :aria-label="traducir('Nuevo mensaje')" />
        <button type="submit" class="conf-btn" :disabled="guardando || !nuevoMensaje.trim()">{{ traducir('Añadir') }}</button>
      </form>
    </section>

    <section class="conf-bloque">
      <h2>{{ traducir('Notas rápidas para productos') }}</h2>
      <p class="conf-nota">
        {{ traducir('Se ofrecen al añadir una nota a un producto de la cuenta y salen impresas bajo ese producto en la comanda: «sin cebolla», «poco hecho», «para compartir».') }}
      </p>
      <ul class="conf-lista">
        <li v-for="m in notasProducto" :key="m.id">
          <span>{{ m.texto }}</span>
          <button type="button" class="conf-btn conf-btn--peligro" :disabled="guardando" @click="borrarMensaje(m)">
            {{ traducir('Eliminar') }}
          </button>
        </li>
        <li v-if="!notasProducto.length" class="conf-nota">{{ traducir('No hay notas rápidas.') }}</li>
      </ul>
      <form class="conf-linea" @submit.prevent="anadirNota">
        <input v-model="nuevaNota" class="conf-input" maxlength="80" :placeholder="traducir('Nueva nota')" :aria-label="traducir('Nueva nota de producto')" />
        <button type="submit" class="conf-btn" :disabled="guardando || !nuevaNota.trim()">{{ traducir('Añadir') }}</button>
      </form>
    </section>
  </div>
</template>

<style scoped>
.conf {
  display: flex;
  flex-direction: column;
  gap: 1rem;
  padding: 0.75rem;
  box-sizing: border-box;
}
.conf-cabecera {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 0.5rem;
}
.conf-cabecera h1 {
  margin: 0;
  font-size: 1.4rem;
}
.conf-bloque {
  display: flex;
  flex-direction: column;
  gap: 0.6rem;
  background: #fff;
  border: 1px solid #e2e8f0;
  border-radius: 12px;
  padding: 0.75rem;
}
.conf-bloque h2 {
  margin: 0;
  font-size: 1.1rem;
}
.conf-salas {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 0.4rem;
}
.conf-salas li {
  display: flex;
  gap: 0.4rem;
  align-items: center;
  flex-wrap: wrap;
}
.conf-salas li.activa .conf-sala-sel {
  font-weight: 700;
}
.conf-tarifa {
  display: flex;
  align-items: center;
  gap: 0.35rem;
  font-size: 0.9rem;
  color: #475569;
}
.conf-sala-sel {
  min-height: 44px;
  min-width: 90px;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  background: #fff;
  cursor: pointer;
}
.conf-input {
  min-height: 44px;
  padding: 0 0.6rem;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  font-size: 1rem;
  box-sizing: border-box;
  max-width: 100%;
}
.conf-fila {
  display: flex;
  gap: 0.5rem;
  flex-wrap: wrap;
  align-items: center;
}
.conf-btn {
  min-height: 44px;
  padding: 0 1rem;
  border: none;
  border-radius: 8px;
  background: #2563eb;
  color: #fff;
  font-weight: 600;
  cursor: pointer;
}
.conf-btn:disabled {
  opacity: 0.5;
  cursor: default;
}
.conf-btn--sec {
  background: #e5e7eb;
  color: #111827;
}
.conf-btn--peligro {
  background: #fee2e2;
  color: #991b1b;
}
.conf-enlace {
  min-height: 44px;
  display: inline-flex;
  align-items: center;
}
.conf-plano-wrap {
  width: 100%;
  overflow: auto;
}
.conf-paleta {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
}
.conf-plano {
  position: relative;
  width: 100%;
  max-width: 900px;
  background-color: var(--skin-suelo-color, #d9c4a0);
  background-image: var(
    --skin-suelo-imagen,
    repeating-linear-gradient(180deg, rgba(255, 255, 255, 0.16) 0 2px, transparent 2px 22px)
  );
  background-size: var(--skin-suelo-tamano, auto);
  border: 14px solid var(--skin-marco, #6b5e53);
  border-radius: 8px;
  box-shadow: inset 0 0 0 3px var(--skin-marco-interior, #a89888);
  box-sizing: border-box;
}
.conf-plano::before {
  content: '';
  position: absolute;
  inset: 0;
  background: var(--skin-marca-url, none) center / min(46%, 420px) auto no-repeat;
  opacity: var(--skin-marca-opacidad, 0);
  pointer-events: none;
}
.conf-adorno,
.conf-mesa {
  position: absolute;
  padding: 0;
  border: none;
  background: transparent;
  cursor: pointer;
  box-sizing: border-box;
  touch-action: none;
  user-select: none;
}
.conf-adorno {
  z-index: 1;
}
.conf-mesa {
  z-index: 2;
  min-width: 44px;
  min-height: 44px;
  font-size: 0.8rem;
}
.conf-mesa-num,
.conf-mesa-nombre {
  display: block;
}
.conf-mesa-nombre {
  font-size: 0.7em;
  font-weight: 600;
  overflow: hidden;
  text-overflow: ellipsis;
}
.conf-mesa.arrastrando,
.conf-adorno.arrastrando {
  opacity: 0.75;
  z-index: 4;
}
.conf-mesa.seleccionada,
.conf-adorno.seleccionada {
  outline: 2px solid #2563eb;
  outline-offset: 2px;
  z-index: 3;
}
/* Asa de la esquina inferior derecha: cambia el tamaño de la mesa seleccionada. */
.conf-asa {
  position: absolute;
  right: -11px;
  bottom: -11px;
  width: 22px;
  height: 22px;
  border: 2px solid #fff;
  border-radius: 6px;
  background: #2563eb;
  box-shadow: 0 1px 4px rgba(15, 23, 42, 0.4);
  cursor: nwse-resize;
  touch-action: none;
}
.conf-tabla {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.95rem;
}
.conf-tabla th,
.conf-tabla td {
  text-align: left;
  padding: 0.35rem 0.5rem;
  border-bottom: 1px solid #e2e8f0;
}
.conf-th-orden {
  display: inline-flex;
  align-items: center;
  gap: 0.3rem;
  padding: 0;
  border: none;
  background: none;
  font: inherit;
  font-weight: 700;
  color: inherit;
  cursor: pointer;
}
.conf-th-flecha {
  font-size: 0.75em;
  opacity: 0.6;
}
.conf-filtros th {
  padding-top: 0;
  font-weight: 400;
}
.conf-input--filtro {
  width: 100%;
  min-height: 34px;
  font-size: 0.9rem;
}
.conf-btn--mini {
  min-height: 30px;
  padding: 0 0.7rem;
  margin-left: 0.5rem;
  font-size: 0.85rem;
}
.conf-acciones {
  display: flex;
  gap: 0.35rem;
  justify-content: flex-end;
}
.conf-linea {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
  margin: 0.5rem 0;
}
.conf-linea .conf-input {
  flex: 1 1 14rem;
  min-width: 0;
}
.conf-lista {
  list-style: none;
  margin: 0.5rem 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
}
.conf-lista li {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 0.5rem;
}
.conf-form {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: 0.6rem;
  border-top: 1px solid #e2e8f0;
  padding-top: 0.75rem;
}
.conf-form h3 {
  grid-column: 1 / -1;
  margin: 0;
}
.conf-form label {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
  font-size: 0.9rem;
}
.conf-form .conf-fila {
  grid-column: 1 / -1;
}
.conf-error {
  color: #b91c1c;
  margin: 0;
}
.conf-aviso {
  margin: 0;
  padding: 0.5rem 0.75rem;
  border-radius: 8px;
  background: #ecfdf5;
  color: #065f46;
  cursor: pointer;
}
.conf-nota {
  color: #64748b;
  font-size: 0.85rem;
  margin: 0;
}
</style>
