<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import {
  actualizarRecuento,
  aplicarLoteRecuento,
  corregirRecuento,
  obtenerHojaRecuento,
  obtenerPreviaRecuento,
  obtenerRecuento,
  type InventarioEstado,
  type InventarioHojaLinea,
  type InventarioLinea,
  type InventarioPrevia,
} from '@/api/inventario'
import { extractApiError } from '@/composables/extractApiError'
import { usePuestoContextoStore } from '@/stores/puestoContexto'

type FiltroEstado = 'pendientes' | 'todos'

type ProductoLista = {
  articulo: string
  descripcion: string
  ean: string
  familia: string
  familiaDescripcion: string
  unidad: string
  stockActual: number
  contado: number
  enRecuento: boolean
  inventariado: boolean
}

const puesto = usePuestoContextoStore()
const empresa = computed(() => puesto.empresaCodigo || '001')

const almacen = ref(0)
const almacenes = ref<{ codigo: number; descripcion: string }[]>([])
const hojaLineas = ref<InventarioHojaLinea[]>([])
const recuentoLineas = ref<InventarioLinea[]>([])

const cargando = ref(false)
const guardandoCodigo = ref<string | null>(null)
const actualizandoStock = ref(false)
const previaAbierta = ref(false)
const cargandoPrevia = ref(false)
const previa = ref<InventarioPrevia | null>(null)
const error = ref<string | null>(null)
const aviso = ref<string | null>(null)

const filtroEstado = ref<FiltroEstado>('pendientes')
const filtroFamilia = ref('')
const busqueda = ref('')

/** Borradores de cantidad por código de artículo (texto para permitir coma/punto). */
const borradores = ref<Record<string, string>>({})
/** Artículos que el usuario ha confirmado explícitamente con cantidad 0 en esta sesión. */
const confirmadosCero = ref<Set<string>>(new Set())

const inputRefs = new Map<string, HTMLInputElement>()
const buscadorInput = ref<HTMLInputElement | null>(null)

let avisoTimer: ReturnType<typeof setTimeout> | null = null
function mostrarAviso(texto: string) {
  aviso.value = texto
  if (avisoTimer) clearTimeout(avisoTimer)
  avisoTimer = setTimeout(() => {
    aviso.value = null
  }, 3000)
}

function setInputRef(codigo: string, el: unknown) {
  if (el instanceof HTMLInputElement) {
    inputRefs.set(codigo, el)
  } else {
    inputRefs.delete(codigo)
  }
}

function formatearNumero(n: number): string {
  return Number.isInteger(n) ? String(n) : n.toFixed(2).replace(/\.?0+$/, '')
}

function aplicarEstadoRecuento(data: InventarioEstado) {
  almacen.value = data.almacen
  if (data.almacenes?.length) almacenes.value = data.almacenes
  recuentoLineas.value = data.lineas
}

async function cargarDatos(almacenObjetivo?: number) {
  cargando.value = true
  error.value = null
  try {
    const estado = await obtenerRecuento(empresa.value, almacenObjetivo ?? almacen.value)
    aplicarEstadoRecuento(estado)
    if (estado.almacen > 0) {
      const hoja = await obtenerHojaRecuento(empresa.value, estado.almacen)
      hojaLineas.value = hoja.lineas
    } else {
      hojaLineas.value = []
    }
  } catch (e) {
    error.value = extractApiError(e, traducir('No se pudo cargar el inventario'))
  } finally {
    cargando.value = false
  }
}

onMounted(() => {
  void cargarDatos()
})

watch(empresa, () => {
  confirmadosCero.value = new Set()
  borradores.value = {}
  void cargarDatos(0)
})

function onCambiarAlmacen() {
  confirmadosCero.value = new Set()
  borradores.value = {}
  void cargarDatos(almacen.value)
}

const productos = computed<ProductoLista[]>(() => {
  const porCodigo = new Map<string, InventarioLinea>()
  for (const l of recuentoLineas.value) {
    porCodigo.set(l.articulo, l)
  }

  const lista: ProductoLista[] = []
  const vistos = new Set<string>()

  for (const h of hojaLineas.value) {
    vistos.add(h.articulo)
    const rec = porCodigo.get(h.articulo)
    const contado = rec ? rec.contado : 0
    const inventariado = contado > 0 || confirmadosCero.value.has(h.articulo)
    lista.push({
      articulo: h.articulo,
      descripcion: h.descripcion,
      ean: h.ean ?? '',
      familia: h.familia ?? '',
      familiaDescripcion: h.familiaDescripcion ?? '',
      unidad: h.unidad ?? '',
      stockActual: rec ? rec.congelado : h.stockTeorico,
      contado,
      enRecuento: Boolean(rec),
      inventariado,
    })
  }

  // Si hay algún artículo en el recuento que no viniera en la hoja, también lo mostramos.
  for (const rec of recuentoLineas.value) {
    if (vistos.has(rec.articulo)) continue
    const inventariado = rec.contado > 0 || confirmadosCero.value.has(rec.articulo)
    lista.push({
      articulo: rec.articulo,
      descripcion: rec.descripcion,
      ean: rec.ean ?? '',
      familia: rec.familia ?? '',
      familiaDescripcion: rec.familiaDescripcion ?? '',
      unidad: rec.unidad ?? '',
      stockActual: rec.congelado,
      contado: rec.contado,
      enRecuento: true,
      inventariado,
    })
  }

  return lista
})

const familias = computed(() => {
  const mapa = new Map<string, { codigo: string; nombre: string; pendientes: number; total: number }>()
  for (const p of productos.value) {
    const cod = p.familia || '__SIN__'
    const nombre = p.familia ? traducir('{codigo} — {nombre}', { codigo: p.familia, nombre: p.familiaDescripcion || traducir('Sin nombre') }) : traducir('Sin familia')
    const actual = mapa.get(cod) ?? { codigo: cod, nombre, pendientes: 0, total: 0 }
    actual.total += 1
    if (!p.inventariado) actual.pendientes += 1
    mapa.set(cod, actual)
  }
  return [...mapa.values()].sort((a, b) => a.codigo.localeCompare(b.codigo, 'es', { numeric: true }))
})

const totalProductos = computed(() => productos.value.length)
const totalInventariados = computed(() => productos.value.filter((p) => p.inventariado).length)
const totalPendientes = computed(() => totalProductos.value - totalInventariados.value)
const porcentajeProgreso = computed(() =>
  totalProductos.value > 0 ? Math.round((totalInventariados.value / totalProductos.value) * 100) : 0
)

const productosFiltrados = computed(() => {
  const q = busqueda.value.trim().toLowerCase()
  return productos.value.filter((p) => {
    if (filtroEstado.value === 'pendientes' && p.inventariado) return false
    if (filtroFamilia.value) {
      const codFam = p.familia || '__SIN__'
      if (codFam !== filtroFamilia.value) return false
    }
    if (!q) return true
    return (
      p.articulo.toLowerCase().includes(q) ||
      p.descripcion.toLowerCase().includes(q) ||
      p.ean.toLowerCase().includes(q)
    )
  })
})

function valorBorrador(p: ProductoLista): string {
  if (p.articulo in borradores.value) return borradores.value[p.articulo]
  return p.contado > 0 ? formatearNumero(p.contado) : ''
}

function setBorrador(codigo: string, valor: string) {
  borradores.value = { ...borradores.value, [codigo]: valor }
}

function ajustarPaso(p: ProductoLista, delta: number) {
  const actualRaw = valorBorrador(p).replace(',', '.').trim()
  const base = actualRaw === '' ? p.contado : Number(actualRaw)
  const siguiente = Math.max(0, Number.isFinite(base) ? base + delta : Math.max(0, delta))
  setBorrador(p.articulo, formatearNumero(siguiente))
}

function copiarStock(p: ProductoLista) {
  const val = Math.max(0, p.stockActual)
  setBorrador(p.articulo, formatearNumero(val))
}

async function guardarProducto(p: ProductoLista) {
  if (!almacen.value || guardandoCodigo.value) return
  const raw = valorBorrador(p).replace(',', '.').trim()
  const num = raw === '' ? 0 : Number(raw)
  if (!Number.isFinite(num) || num < 0) {
    error.value = traducir('Cantidad no válida para {articulo}', { articulo: p.articulo })
    return
  }

  guardandoCodigo.value = p.articulo
  error.value = null
  try {
    let estado: InventarioEstado
    if (num === 0 && p.enRecuento) {
      estado = await corregirRecuento(empresa.value, almacen.value, p.articulo, '0')
    } else {
      estado = await aplicarLoteRecuento(empresa.value, almacen.value, 'fijar', [
        { articulo: p.articulo, cantidad: num },
      ])
    }
    aplicarEstadoRecuento(estado)

    const siguienteSet = new Set(confirmadosCero.value)
    if (num === 0) {
      siguienteSet.add(p.articulo)
    } else {
      siguienteSet.delete(p.articulo)
    }
    confirmadosCero.value = siguienteSet

    const copia = { ...borradores.value }
    delete copia[p.articulo]
    borradores.value = copia

    mostrarAviso(traducir('{articulo}: guardado {cantidad}', { articulo: p.articulo, cantidad: formatearNumero(num) }))
  } catch (e) {
    error.value = extractApiError(e, traducir('No se pudo guardar {articulo}', { articulo: p.articulo }))
  } finally {
    guardandoCodigo.value = null
  }
}

async function onBuscarEnter() {
  const q = busqueda.value.trim().toLowerCase()
  if (!q) return
  const exacto =
    productosFiltrados.value.find(
      (p) => p.articulo.toLowerCase() === q || (p.ean && p.ean.toLowerCase() === q)
    ) ?? productosFiltrados.value[0]
  if (!exacto) return
  await nextTick()
  const input = inputRefs.get(exacto.articulo)
  if (input) {
    input.focus()
    input.select()
  }
}

async function abrirPreviaActualizacion() {
  if (!almacen.value || !recuentoLineas.value.length) return
  previaAbierta.value = true
  cargandoPrevia.value = true
  previa.value = null
  error.value = null
  try {
    previa.value = await obtenerPreviaRecuento(empresa.value, almacen.value)
  } catch (e) {
    previaAbierta.value = false
    error.value = extractApiError(e, traducir('No se pudo calcular la regularización de stock'))
  } finally {
    cargandoPrevia.value = false
  }
}

async function confirmarActualizacionStock() {
  if (!almacen.value || actualizandoStock.value) return
  actualizandoStock.value = true
  error.value = null
  try {
    const res = await actualizarRecuento(empresa.value, almacen.value)
    previaAbierta.value = false
    previa.value = null
    confirmadosCero.value = new Set()
    borradores.value = {}
    await cargarDatos(almacen.value)
    mostrarAviso(res.mensaje || traducir('Stock actualizado y movimiento de regularización generado'))
  } catch (e) {
    error.value = extractApiError(e, traducir('No se pudo actualizar el stock'))
  } finally {
    actualizandoStock.value = false
  }
}
</script>

<template>
  <div class="entrada-inv">
    <header class="entrada-cabecera">
      <div class="cabecera-top">
        <div>
          <h1 class="titulo">{{ traducir('Entrada rápida de inventario') }}</h1>
          <p class="subtitulo">
            {{ traducir('Introduce el recuento desde el terminal o el móvil.') }}
            {{ totalInventariados }} {{ traducir('de') }} {{ totalProductos }} {{ traducir('inventariados (') }}{{ porcentajeProgreso }}%).
          </p>
        </div>
        <div class="almacen-wrap">
          <label for="inv-almacen" class="campo-lbl">{{ traducir('Almacén') }}</label>
          <select id="inv-almacen" v-model.number="almacen" class="campo-select" @change="onCambiarAlmacen">
            <option v-for="a in almacenes" :key="a.codigo" :value="a.codigo">
              {{ a.codigo }} — {{ a.descripcion }}
            </option>
          </select>
          <button
            type="button"
            class="btn-actualizar"
            :disabled="!almacen || !recuentoLineas.length || actualizandoStock"
            @click="abrirPreviaActualizacion"
          >
            {{ traducir('Actualizar stock') }}
          </button>
        </div>
      </div>

      <div class="progreso-barra" role="progressbar" :aria-valuenow="porcentajeProgreso" aria-valuemin="0" aria-valuemax="100">
        <div class="progreso-relleno" :style="{ width: `${porcentajeProgreso}%` }" />
      </div>

      <div class="controles-fila">
        <div class="filtro-tabs" role="tablist" :aria-label="traducir('Mostrar productos')">
          <button
            type="button"
            role="tab"
            :aria-selected="filtroEstado === 'pendientes'"
            class="tab-btn"
            :class="{ activo: filtroEstado === 'pendientes' }"
            @click="filtroEstado = 'pendientes'"
          >
            {{ traducir('Pendientes (') }}{{ totalPendientes }})
          </button>
          <button
            type="button"
            role="tab"
            :aria-selected="filtroEstado === 'todos'"
            class="tab-btn"
            :class="{ activo: filtroEstado === 'todos' }"
            @click="filtroEstado = 'todos'"
          >
            {{ traducir('Todos (') }}{{ totalProductos }})
          </button>
        </div>

        <select v-model="filtroFamilia" class="campo-select familia-select" :aria-label="traducir('Filtrar por familia')">
          <option value="">{{ traducir('Todas las familias') }}</option>
          <option v-for="f in familias" :key="f.codigo" :value="f.codigo">
            {{ f.nombre }} ({{ f.pendientes }} {{ traducir('pend.)') }}
          </option>
        </select>

        <div class="buscador-wrap">
          <input
            ref="buscadorInput"
            v-model="busqueda"
            type="search"
            class="campo-input buscador-input"
            :placeholder="traducir('Buscar código, EAN o descripción…')"
            @keydown.enter.prevent="onBuscarEnter"
          />
          <button v-if="busqueda" type="button" class="btn-limpiar" @click="busqueda = ''">×</button>
        </div>
      </div>

      <p v-if="error" class="banner banner-error">{{ error }}</p>
      <p v-else-if="aviso" class="banner banner-ok">{{ aviso }}</p>
    </header>

    <div v-if="cargando" class="estado-vacio">{{ traducir('Cargando productos del almacén…') }}</div>

    <div v-else-if="!productosFiltrados.length" class="estado-vacio">
      <template v-if="filtroEstado === 'pendientes' && totalProductos > 0 && !busqueda && !filtroFamilia">
        {{ traducir('Todos los productos de este almacén están inventariados.') }}
      </template>
      <template v-else>
        {{ traducir('No hay productos que coincidan con el filtro actual.') }}
      </template>
    </div>

    <div v-else class="lista-productos">
      <article
        v-for="p in productosFiltrados"
        :key="p.articulo"
        class="tarjeta-producto"
        :class="{ inventariado: p.inventariado }"
      >
        <div class="producto-info">
          <div class="producto-meta">
            <span class="codigo-badge">{{ p.articulo }}</span>
            <span v-if="p.ean" class="ean-txt">{{ p.ean }}</span>
            <span v-if="p.familia" class="fam-badge">{{ p.familia }}</span>
            <span v-if="p.inventariado" class="estado-badge">{{ traducir('Inventariado') }}</span>
          </div>
          <div class="producto-desc">{{ p.descripcion }}</div>
          <div class="producto-cifras">
            <span class="cifra">
              {{ traducir('Stock actual:') }} <strong>{{ formatearNumero(p.stockActual) }}</strong>
              <span v-if="p.unidad" class="unidad-txt">{{ p.unidad }}</span>
            </span>
            <span class="cifra" :class="{ 'cifra-contado': p.inventariado }">
              {{ traducir('Entrado:') }} <strong>{{ formatearNumero(p.contado) }}</strong>
            </span>
            <span
              v-if="p.inventariado"
              class="cifra"
              :class="{
                'dif-pos': p.contado - p.stockActual > 0,
                'dif-neg': p.contado - p.stockActual < 0,
              }"
            >
              {{ traducir('Dif:') }}
              <strong>
                {{ p.contado - p.stockActual > 0 ? '+' : '' }}{{ formatearNumero(p.contado - p.stockActual) }}
              </strong>
            </span>
          </div>
        </div>

        <form class="producto-controles" @submit.prevent="guardarProducto(p)">
          <div class="stepper">
            <button type="button" class="btn-step" :aria-label="traducir('Restar 1')" @click="ajustarPaso(p, -1)">−</button>
            <input
              :ref="(el) => setInputRef(p.articulo, el)"
              :value="valorBorrador(p)"
              type="text"
              inputmode="decimal"
              class="input-cant"
              placeholder="0"
              :disabled="guardandoCodigo === p.articulo"
              @input="setBorrador(p.articulo, ($event.target as HTMLInputElement).value)"
            />
            <button type="button" class="btn-step" :aria-label="traducir('Sumar 1')" @click="ajustarPaso(p, 1)">+</button>
          </div>

          <button
            type="button"
            class="btn-sec"
            :title="traducir('Copiar el stock actual')"
            :disabled="guardandoCodigo === p.articulo"
            @click="copiarStock(p)"
          >
            {{ traducir('= Stock') }}
          </button>

          <button
            type="submit"
            class="btn-guardar"
            :disabled="guardandoCodigo === p.articulo"
          >
            {{ guardandoCodigo === p.articulo ? '…' : traducir('Guardar') }}
          </button>
        </form>
      </article>
    </div>

    <div v-if="previaAbierta" class="modal-fondo" @click.self="previaAbierta = false">
      <div class="modal-caja" role="dialog" aria-modal="true" :aria-label="traducir('Regularización de stock')">
        <h2 class="modal-titulo">{{ traducir('Actualizar stock (regularización)') }}</h2>
        <p v-if="cargandoPrevia" class="modal-texto">{{ traducir('Calculando diferencias de stock…') }}</p>
        <template v-else-if="previa">
          <p class="modal-texto">
            {{ traducir('Se generará un movimiento de regularización de stock con los artículos inventariados:') }}
            <strong>{{ previa.resumen.conDiferencia }}</strong> {{ traducir('con diferencia (') }}{{ formatearNumero(previa.resumen.unidades) }} {{ traducir('uds.,') }} {{ previa.resumen.importe.toFixed(2) }} €).
          </p>
          <div v-if="previa.lineas.length" class="previa-lista">
            <div v-for="l in previa.lineas.slice(0, 50)" :key="l.articulo" class="previa-item">
              <span class="previa-art">{{ l.articulo }} — {{ l.descripcion }}</span>
              <span class="previa-nums">
                {{ traducir('Stock') }} {{ formatearNumero(l.stockReal) }} → {{ formatearNumero(l.contado) }}
                <strong :class="l.diferencia >= 0 ? 'dif-pos-txt' : 'dif-neg-txt'">
                  ({{ l.diferencia > 0 ? '+' : '' }}{{ formatearNumero(l.diferencia) }})
                </strong>
              </span>
            </div>
            <p v-if="previa.lineas.length > 50" class="previa-mas">
              {{ traducir('…y') }} {{ previa.lineas.length - 50 }} {{ traducir('artículos más.') }}
            </p>
          </div>
          <p v-else class="modal-texto">{{ traducir('No hay diferencias respecto al stock actual.') }}</p>
          <div class="modal-acciones">
            <button type="button" class="btn-sec" :disabled="actualizandoStock" @click="previaAbierta = false">
              {{ traducir('Cancelar') }}
            </button>
            <button
              type="button"
              class="btn-actualizar"
              :disabled="actualizandoStock"
              @click="confirmarActualizacionStock"
            >
              {{ actualizandoStock ? traducir('Actualizando…') : traducir('Confirmar y regularizar stock') }}
            </button>
          </div>
        </template>
      </div>
    </div>
  </div>
</template>

<style scoped>
.entrada-inv {
  display: flex;
  flex-direction: column;
  gap: 12px;
  padding: 12px;
  max-width: 1100px;
  margin: 0 auto;
}

.entrada-cabecera {
  position: sticky;
  top: 0;
  z-index: 10;
  background: #f8fafc;
  border: 1px solid #e2e8f0;
  border-radius: 10px;
  padding: 12px;
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.cabecera-top {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: flex-end;
  gap: 10px;
}

.titulo {
  margin: 0;
  font-size: 1.15rem;
  font-weight: 700;
  color: #0f172a;
}

.subtitulo {
  margin: 2px 0 0;
  font-size: 0.85rem;
  color: #475569;
}

.almacen-wrap {
  display: flex;
  align-items: center;
  gap: 8px;
}

.campo-lbl {
  font-size: 0.82rem;
  font-weight: 600;
  color: #334155;
}

.progreso-barra {
  height: 6px;
  background: #e2e8f0;
  border-radius: 999px;
  overflow: hidden;
}

.progreso-relleno {
  height: 100%;
  background: #16a34a;
  transition: width 0.2s ease;
}

.controles-fila {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
}

.filtro-tabs {
  display: inline-flex;
  background: #e2e8f0;
  border-radius: 8px;
  padding: 3px;
  gap: 2px;
}

.tab-btn {
  border: 0;
  background: transparent;
  padding: 8px 12px;
  border-radius: 6px;
  font-size: 0.86rem;
  font-weight: 600;
  color: #334155;
  cursor: pointer;
}

.tab-btn.activo {
  background: #ffffff;
  color: #0f172a;
  box-shadow: 0 1px 2px rgba(15, 23, 42, 0.12);
}

.campo-select,
.campo-input {
  height: 38px;
  padding: 0 10px;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  background: #ffffff;
  font-size: 0.9rem;
  color: #0f172a;
}

.familia-select {
  max-width: 240px;
}

.buscador-wrap {
  position: relative;
  flex: 1 1 220px;
  min-width: 180px;
}

.buscador-input {
  width: 100%;
  padding-right: 30px;
}

.btn-limpiar {
  position: absolute;
  right: 6px;
  top: 50%;
  transform: translateY(-50%);
  border: 0;
  background: transparent;
  font-size: 1.1rem;
  color: #64748b;
  cursor: pointer;
}

.banner {
  margin: 0;
  padding: 8px 10px;
  border-radius: 8px;
  font-size: 0.86rem;
  font-weight: 500;
}

.banner-error {
  background: #fef2f2;
  color: #b91c1c;
  border: 1px solid #fecaca;
}

.banner-ok {
  background: #f0fdf4;
  color: #15803d;
  border: 1px solid #bbf7d0;
}

.estado-vacio {
  text-align: center;
  padding: 36px 16px;
  color: #64748b;
  background: #ffffff;
  border: 1px dashed #cbd5e1;
  border-radius: 10px;
}

.lista-productos {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.tarjeta-producto {
  background: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 10px;
  padding: 12px;
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
}

.tarjeta-producto.inventariado {
  border-left: 4px solid #16a34a;
  background: #f8fff9;
}

.producto-info {
  flex: 1 1 280px;
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.producto-meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  font-size: 0.78rem;
}

.codigo-badge {
  font-weight: 700;
  color: #0f172a;
  background: #f1f5f9;
  padding: 2px 6px;
  border-radius: 4px;
}

.ean-txt {
  color: #64748b;
  font-family: monospace;
}

.fam-badge {
  color: #475569;
  background: #eef2ff;
  padding: 2px 6px;
  border-radius: 4px;
}

.estado-badge {
  color: #15803d;
  background: #dcfce7;
  padding: 2px 6px;
  border-radius: 4px;
  font-weight: 600;
}

.producto-desc {
  font-size: 0.96rem;
  font-weight: 600;
  color: #0f172a;
  word-break: break-word;
}

.producto-cifras {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  font-size: 0.85rem;
  color: #475569;
}

.unidad-txt {
  font-size: 0.78rem;
  color: #64748b;
  margin-left: 2px;
}

.cifra-contado strong {
  color: #15803d;
}

.dif-pos strong {
  color: #15803d;
}

.dif-neg strong {
  color: #b91c1c;
}

.producto-controles {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.stepper {
  display: inline-flex;
  align-items: center;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  overflow: hidden;
  background: #ffffff;
}

.btn-step {
  width: 38px;
  height: 40px;
  border: 0;
  background: #f1f5f9;
  font-size: 1.15rem;
  font-weight: 700;
  color: #0f172a;
  cursor: pointer;
}

.btn-step:active {
  background: #e2e8f0;
}

.input-cant {
  width: 76px;
  height: 40px;
  border: 0;
  text-align: center;
  font-size: 1rem;
  font-weight: 700;
  color: #0f172a;
  outline: none;
}

.btn-sec {
  height: 40px;
  padding: 0 10px;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  background: #ffffff;
  color: #334155;
  font-size: 0.84rem;
  font-weight: 600;
  cursor: pointer;
}

.btn-guardar {
  height: 40px;
  padding: 0 16px;
  border: 0;
  border-radius: 8px;
  background: #2563eb;
  color: #ffffff;
  font-size: 0.9rem;
  font-weight: 600;
  cursor: pointer;
}

.btn-guardar:disabled {
  opacity: 0.6;
  cursor: default;
}

.btn-actualizar {
  height: 38px;
  padding: 0 14px;
  border: 0;
  border-radius: 8px;
  background: #16a34a;
  color: #ffffff;
  font-size: 0.88rem;
  font-weight: 600;
  cursor: pointer;
}

.btn-actualizar:disabled {
  opacity: 0.5;
  cursor: default;
}

.modal-fondo {
  position: fixed;
  inset: 0;
  z-index: 50;
  background: rgba(15, 23, 42, 0.45);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 16px;
}

.modal-caja {
  width: 100%;
  max-width: 560px;
  max-height: 85vh;
  overflow: auto;
  background: #ffffff;
  border-radius: 12px;
  padding: 18px;
  display: flex;
  flex-direction: column;
  gap: 12px;
  box-shadow: 0 10px 30px rgba(15, 23, 42, 0.2);
}

.modal-titulo {
  margin: 0;
  font-size: 1.05rem;
  font-weight: 700;
  color: #0f172a;
}

.modal-texto {
  margin: 0;
  font-size: 0.9rem;
  color: #334155;
}

.previa-lista {
  max-height: 280px;
  overflow: auto;
  border: 1px solid #e2e8f0;
  border-radius: 8px;
  padding: 8px;
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.previa-item {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: 6px;
  font-size: 0.84rem;
  border-bottom: 1px solid #f1f5f9;
  padding-bottom: 4px;
}

.previa-art {
  font-weight: 600;
  color: #0f172a;
}

.previa-nums {
  color: #475569;
}

.dif-pos-txt {
  color: #15803d;
}

.dif-neg-txt {
  color: #b91c1c;
}

.previa-mas {
  margin: 4px 0 0;
  font-size: 0.8rem;
  color: #64748b;
}

.modal-acciones {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}

@media (max-width: 640px) {
  .entrada-inv {
    padding: 8px;
  }

  .filtro-tabs {
    width: 100%;
  }

  .tab-btn {
    flex: 1;
  }

  .familia-select {
    max-width: none;
    width: 100%;
  }

  .producto-controles {
    width: 100%;
    justify-content: space-between;
  }

  .btn-guardar {
    flex: 1;
  }
}
</style>
